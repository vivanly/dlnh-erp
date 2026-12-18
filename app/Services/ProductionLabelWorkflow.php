<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\ProductionLabelPrint;
use App\Models\ProductionLabelRequest;
use App\Models\ProductionLabelRequestLine;
use App\Models\ProductionOrder;
use App\Models\Product;
use DomainException;
use Illuminate\Support\Str;

class ProductionLabelWorkflow
{
    public static function labelType(Product $product): string
    {
        $classification = Str::upper(Str::ascii(trim((string) $product->classification)));
        if (str_contains($classification, 'VT') || str_contains($classification, 'VI THUOC')) {
            return 'vt';
        }

        $origin = Str::lower(Str::ascii((string) $product->origin));

        return str_contains($origin, 'china') || str_contains($origin, 'trung quoc') ? 'dl_b' : 'dl_n';
    }

    public static function isTraditionalMedicine(Product $product): bool
    {
        return self::labelType($product) === 'vt';
    }

    public static function packagingSpecs(ProductionOrder $productionOrder): array
    {
        $productionOrder->loadMissing([
            'orderItem',
            'makeupPlanLine.demands.orderItem',
        ]);

        $items = collect([$productionOrder->orderItem])
            ->filter()
            ->merge($productionOrder->makeupPlanLine?->demands->map(fn ($demand) => $demand->orderItem)->filter() ?? collect());

        return $items
            ->map(fn (OrderItem $item) => ManualLabelOrders::normalizeWeight($item->packaging_spec))
            ->filter(fn ($spec) => $spec !== null && ManualLabelOrders::weight($spec) > 0)
            ->unique(fn ($spec) => ManualLabelOrders::weight($spec))
            ->values()
            ->all();
    }

    public static function weightInMicrograms(float|string|int $quantity, string $unit = 'kg'): ?int
    {
        return ManualLabelOrders::weight(trim((string) $quantity . ' ' . $unit));
    }

    public static function requestedWeight(ProductionOrder $productionOrder): int
    {
        $lines = ProductionLabelRequestLine::query()
            ->whereHas('request', fn ($query) => $query->where('production_order_id', $productionOrder->id))
            ->get(['pack_spec', 'labels_requested']);

        return $lines->sum(
            fn (ProductionLabelRequestLine $line) => (ManualLabelOrders::weight($line->pack_spec) ?? 0)
                * (int) $line->labels_requested
        );
    }

    public static function hasPendingPackaging(ProductionOrder $productionOrder): bool
    {
        return $productionOrder->labelRequests
            ->flatMap(fn ($request) => $request->lines)
            ->contains(fn (ProductionLabelRequestLine $line) => self::lineStats($line)['packaged'] < (int) $line->labels_requested);
    }

    public static function packagingProgress(ProductionOrder $productionOrder): array
    {
        $requestedWeight = 0;
        $packagedWeight = 0;
        $lines = $productionOrder->labelRequests->flatMap(fn ($request) => $request->lines);

        foreach ($lines as $line) {
            $weight = ManualLabelOrders::weight($line->pack_spec) ?? 0;
            $stats = self::lineStats($line);
            $requestedWeight += $weight * (int) $line->labels_requested;
            $packagedWeight += $weight * $stats['packaged'];
        }

        return [
            'requested_weight' => $requestedWeight,
            'packaged_weight' => $packagedWeight,
            'percentage' => $requestedWeight > 0
                ? min(100, (int) round($packagedWeight / $requestedWeight * 100))
                : 0,
        ];
    }

    public static function lineStats(ProductionLabelRequestLine $line): array
    {
        $prints = $line->relationLoaded('prints')
            ? $line->prints
            : ProductionLabelPrint::query()
                ->with('deliveries')
                ->where('production_label_request_line_id', $line->id)
                ->get();
        $prints->loadMissing('deliveries');
        $deliveries = $prints->flatMap(fn ($print) => $print->deliveries);

        return [
            'printed' => (int) $prints->sum('copies_count'),
            'issued' => (int) $deliveries->where('kind', 'out')->sum('quantity')
                - (int) $deliveries->where('kind', 'return')->sum('quantity'),
            'packaged' => $line->relationLoaded('packagings')
                ? (int) $line->packagings->sum('quantity')
                : (int) $line->packagings()->sum('quantity'),
        ];
    }

    public static function requestNeedsPrinting(ProductionLabelRequest $request): bool
    {
        return $request->lines->contains(function (ProductionLabelRequestLine $line): bool {
            $stats = self::lineStats($line);

            return $stats['printed'] < (int) $line->labels_requested;
        });
    }

    public static function requestNeedsDelivery(ProductionLabelRequest $request): bool
    {
        return $request->lines->contains(function (ProductionLabelRequestLine $line): bool {
            $stats = self::lineStats($line);

            return $stats['issued'] < $stats['printed'];
        });
    }

    public static function readyForPackaging(ProductionOrder $productionOrder): bool
    {
        $lines = $productionOrder->labelRequests->flatMap(fn ($request) => $request->lines);
        if ($lines->isEmpty()) {
            return false;
        }

        return $lines->contains(function (ProductionLabelRequestLine $line): bool {
            $stats = self::lineStats($line);

            return $stats['issued'] > $stats['packaged'];
        });
    }

    public static function readyForOutputReport(ProductionOrder $productionOrder): bool
    {
        $lines = $productionOrder->labelRequests->flatMap(fn ($request) => $request->lines);
        if ($lines->isEmpty()) {
            return ! self::requiresLabelRequest($productionOrder);
        }

        foreach ($lines as $line) {
            $stats = self::lineStats($line);
            if ($stats['printed'] < (int) $line->labels_requested
                || $stats['issued'] < (int) $line->labels_requested
                || $stats['packaged'] < (int) $line->labels_requested) {
                return false;
            }
        }

        return true;
    }

    private static function requiresLabelRequest(ProductionOrder $productionOrder): bool
    {
        return $productionOrder->production_monthly_plan_line_id !== null
            || self::packagingSpecs($productionOrder) !== [];
    }

    public static function printStock(ProductionLabelPrint $print): array
    {
        $line = $print->requestLine()->with('prints.deliveries')->firstOrFail();
        $printDeliveries = $print->deliveries;
        $issued = (int) $printDeliveries->where('kind', 'out')->sum('quantity');
        $returned = (int) $printDeliveries->where('kind', 'return')->sum('quantity');
        $lineDeliveries = $line->prints->flatMap(fn ($linePrint) => $linePrint->deliveries);
        $lineIssued = (int) $lineDeliveries->where('kind', 'out')->sum('quantity')
            - (int) $lineDeliveries->where('kind', 'return')->sum('quantity');
        $linePackaged = (int) $line->packagings()->sum('quantity');

        return [
            'issued' => $issued,
            'returned' => $returned,
            'stock' => max(0, (int) $print->copies_count - $issued + $returned),
            'returnable' => max(0, min($issued - $returned, $lineIssued - $linePackaged)),
        ];
    }

    public static function assertReadyForCompletion(
        ProductionOrder $productionOrder,
        float $actualQuantity,
        float $lossQuantity,
        ?string $lossReason,
    ): void {
        $requests = ProductionLabelRequest::query()
            ->with('lines')
            ->where('production_order_id', $productionOrder->id)
            ->get();
        $lines = $requests->flatMap(fn ($request) => $request->lines);
        if ($lines->isEmpty()) {
            if (self::requiresLabelRequest($productionOrder)) {
                throw new DomainException('Cần tạo yêu cầu nhãn và xác nhận đóng gói trước khi kết thúc lệnh.');
            }

            return;
        }

        $packagedWeight = 0;
        foreach ($lines as $line) {
            $stats = self::lineStats($line);
            if ($stats['printed'] !== (int) $line->labels_requested) {
                throw new DomainException("Nhãn QCĐG {$line->pack_spec} chưa in đủ theo yêu cầu.");
            }
            if ($stats['issued'] !== (int) $line->labels_requested) {
                throw new DomainException("Nhãn QCĐG {$line->pack_spec} chưa được cấp phát đủ cho Sản xuất.");
            }
            if ($stats['packaged'] !== (int) $line->labels_requested) {
                throw new DomainException("Số nhãn QCĐG {$line->pack_spec} đã cấp chưa được xác nhận đóng gói đủ.");
            }

            $packWeight = ManualLabelOrders::weight($line->pack_spec);
            if ($packWeight === null) {
                throw new DomainException("QCĐG {$line->pack_spec} không hợp lệ.");
            }
            $packagedWeight += $packWeight * $stats['packaged'];
        }

        $actualWeight = self::weightInMicrograms($actualQuantity, $productionOrder->unit);
        $lossWeight = self::weightInMicrograms($lossQuantity, $productionOrder->unit);
        if ($actualWeight === null || $lossWeight === null) {
            throw new DomainException('Sản lượng và hao hụt phải có đơn vị khối lượng kg hoặc g.');
        }
        if ($packagedWeight > $actualWeight) {
            throw new DomainException('Tổng khối lượng đã đóng gói vượt sản lượng thực tế của lô.');
        }

        $unaccountedWeight = $actualWeight - $packagedWeight;
        $tolerance = 100000;
        if (abs($unaccountedWeight - $lossWeight) > $tolerance) {
            throw new DomainException('Sản lượng phải khớp tổng khối lượng đóng gói; phần chênh cần khai báo đúng là hao hụt.');
        }
        if ($unaccountedWeight > $tolerance && trim((string) $lossReason) === '') {
            throw new DomainException('Cần ghi lý do khi có hao hụt sản lượng.');
        }
        if ($unaccountedWeight <= $tolerance && $lossWeight > $tolerance) {
            throw new DomainException('Không thể khai báo hao hụt lớn hơn phần sản lượng chưa đóng gói.');
        }
    }
}

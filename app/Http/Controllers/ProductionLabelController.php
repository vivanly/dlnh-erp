<?php

namespace App\Http\Controllers;

use App\Models\ProductionFinishedBatch;
use App\Models\ProductionLabelDelivery;
use App\Models\ProductionLabelPackaging;
use App\Models\ProductionLabelPrint;
use App\Models\ProductionLabelRequest;
use App\Models\ProductionLabelRequestLine;
use App\Models\ProductionOrder;
use App\Models\Product;
use App\Models\TraceabilityLotCode;
use App\Models\TraceabilitySetting;
use App\Services\ProductionLabelWorkflow;
use App\Services\ManualLabelOrders;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ProductionLabelController extends Controller
{
    private function ensureProductionUser(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->isProductionDepartment() || $user->isITDepartment()), 403);
    }

    private function ensureLabelUser(): void
    {
        abort_unless(auth()->user()?->canPrintLabels(), 403);
    }

    private function labelRequests(bool $pendingPrintsOnly, ?string $search = null)
    {
        $query = ProductionLabelRequest::with([
            'productionOrder.product.qualityStandards',
            'productionOrder.product.storageMethods',
            'requestedBy',
            'lines.prints.deliveries.deliveredBy',
            'lines.packagings',
        ]);
        if ($pendingPrintsOnly) {
            $query->whereHas('productionOrder', fn ($order) => $order->where('status', 'production_started'))
                ->whereHas('lines', fn ($line) => $line->whereRaw(
                    'production_label_request_lines.labels_requested > (select coalesce(sum(production_label_prints.copies_count), 0) from production_label_prints where production_label_prints.production_label_request_line_id = production_label_request_lines.id)'
                ));
        }
        if ($search !== null && $search !== '') {
            $query->where(function ($requestQuery) use ($search) {
                $requestQuery
                    ->whereHas('productionOrder', function ($orderQuery) use ($search) {
                        $term = "%{$search}%";
                        $orderQuery->where('production_code', 'like', $term)
                            ->orWhereHas('product', fn ($productQuery) => $productQuery
                                ->where('name', 'like', $term)
                                ->orWhere('sku', 'like', $term))
                            ->orWhereHas('order', fn ($salesOrderQuery) => $salesOrderQuery->where('order_code', 'like', $term));
                    })
                    ->orWhereHas('requestedBy', fn ($userQuery) => $userQuery->where('name', 'like', "%{$search}%"));
            });
        }

        $requests = $query->latest()->paginate($this->perPage(request()))->withQueryString();

        $requests->getCollection()->each(function (ProductionLabelRequest $labelRequest): void {
            $labelRequest->lines->each(function (ProductionLabelRequestLine $line): void {
                $line->setAttribute('label_stats', ProductionLabelWorkflow::lineStats($line));
                $line->prints->each(fn (ProductionLabelPrint $print) => $print->setAttribute('stock_stats', ProductionLabelWorkflow::printStock($print)));
            });
            $labelRequest->setAttribute(
                'pending_print_lines',
                $labelRequest->lines
                    ->filter(fn (ProductionLabelRequestLine $line) => $line->label_stats['printed'] < (int) $line->labels_requested)
                    ->values(),
            );
        });

        return $requests;
    }

    public function index(Request $request)
    {
        $requests = $this->labelRequests(true, trim((string) $request->query('search', '')));
        $canPrintLabels = (bool) auth()->user()?->canPrintLabels();

        return view('production-labels.index', compact('requests', 'canPrintLabels'));
    }

    public function management(Request $request)
    {
        $requests = $this->labelRequests(false, trim((string) $request->query('search', '')));
        $canPrintLabels = (bool) auth()->user()?->canPrintLabels();

        return view('production-labels.management', compact('requests', 'canPrintLabels'));
    }

    public function create(ProductionOrder $productionOrder)
    {
        $this->ensureProductionUser();

        if ($productionOrder->status !== 'production_started') {
            return redirect()->route('production.work-orders.show', $productionOrder)
                ->with('error', 'Chỉ yêu cầu nhãn khi lệnh đang sản xuất.');
        }

        $productionOrder->loadMissing('product');
        $packagingSpecs = ProductionLabelWorkflow::packagingSpecs($productionOrder);
        $plannedWeight = ProductionLabelWorkflow::weightInMicrograms(
            (float) $productionOrder->planned_quantity,
            $productionOrder->unit,
        );
        $estimatedLabelsBySpec = collect($packagingSpecs)
            ->mapWithKeys(function (string $spec) use ($plannedWeight): array {
                $packWeight = ManualLabelOrders::weight($spec);

                return [$spec => $plannedWeight !== null && $packWeight !== null && $packWeight > 0
                    ? intdiv($plannedWeight, $packWeight)
                    : null];
            })
            ->all();

        return view('production-labels.create', compact('productionOrder', 'packagingSpecs', 'estimatedLabelsBySpec'));
    }

    public function packagingQueue(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $query = ProductionOrder::with([
            'order',
            'product',
            'labelRequests.requestedBy',
            'labelRequests.lines.prints.deliveries',
            'labelRequests.lines.packagings',
        ])->where('status', 'production_started')
            ->whereHas('labelRequests.lines')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('production_code', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('order_code', 'like', "%{$search}%"))
                        ->orWhereHas('product', fn ($productQuery) => $productQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%"));
                });
            });

        $pendingOrders = $query->latest()->get()
            ->filter(fn (ProductionOrder $order) => ProductionLabelWorkflow::hasPendingPackaging($order))
            ->values();
        $pendingOrders->each(function (ProductionOrder $productionOrder): void {
            $productionOrder->labelRequests->each(function (ProductionLabelRequest $labelRequest): void {
                $labelRequest->lines->each(function (ProductionLabelRequestLine $line): void {
                    $line->setAttribute('label_stats', ProductionLabelWorkflow::lineStats($line));
                });
            });
            $productionOrder->setAttribute('can_confirm_packaging', ProductionLabelWorkflow::readyForPackaging($productionOrder));
            $productionOrder->setAttribute('packaging_progress', ProductionLabelWorkflow::packagingProgress($productionOrder));
        });

        $perPage = $this->perPage($request);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $productionOrders = new LengthAwarePaginator(
            $pendingOrders->forPage($page, $perPage)->values(),
            $pendingOrders->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
        $user = auth()->user();
        $canWorkInProduction = $user->isProductionDepartment() || $user->isITDepartment();

        return view('production.packaging-queue', compact('productionOrders', 'canWorkInProduction'));
    }

    public function request(Request $request, ProductionOrder $productionOrder)
    {
        $this->ensureProductionUser();
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.pack_spec' => ['nullable', 'string', 'max:64'],
            'lines.*.copies' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($productionOrder, $data) {
                $lockedOrder = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'production_started') {
                    throw new DomainException('Chỉ được yêu cầu nhãn khi lệnh đang sản xuất.');
                }

                $requestedLines = collect($data['lines'])
                    ->filter(fn ($line) => (int) $line['copies'] > 0)
                    ->map(function (array $line) {
                        $normalizedSpec = ManualLabelOrders::normalizeWeight($line['pack_spec'] ?? null);
                        $weight = $normalizedSpec ? ManualLabelOrders::weight($normalizedSpec) : null;
                        if ($normalizedSpec === null || $weight === null || $weight <= 0) {
                            throw new DomainException('Mỗi QCĐG có số nhãn lớn hơn 0 phải là khối lượng dương theo kg hoặc g (ví dụ 500 g).');
                        }

                        return [...$line, 'normalized_pack_spec' => $normalizedSpec, 'weight' => $weight];
                    });
                if ($requestedLines->isEmpty()) {
                    throw new DomainException('Nhập ít nhất một số lượng nhãn lớn hơn 0.');
                }

                $batch = $lockedOrder->finishedBatches()
                    ->where('status', 'planned')
                    ->where('batch_number', $lockedOrder->provisional_batch_number)
                    ->lockForUpdate()
                    ->first();
                if (! $batch) {
                    throw new DomainException('Lệnh chưa có lô thành phẩm được QA gán trước sản xuất.');
                }
                $availableWeight = ProductionLabelWorkflow::weightInMicrograms((float) $batch->planned_quantity, $batch->unit);
                if ($availableWeight === null) {
                    throw new DomainException('QCĐG nhãn chỉ hỗ trợ lô có đơn vị kg hoặc g.');
                }

                $newWeight = 0;
                $requestedWeights = [];
                foreach ($requestedLines as $line) {
                    $weight = $line['weight'];
                    if (isset($requestedWeights[$weight])) {
                        throw new DomainException("QCĐG {$line['pack_spec']} bị nhập lặp.");
                    }
                    $requestedWeights[$weight] = true;
                    $newWeight += $weight * (int) $line['copies'];
                }

                if (ProductionLabelWorkflow::requestedWeight($lockedOrder) + $newWeight > $availableWeight) {
                    throw new DomainException('Tổng khối lượng nhãn đã yêu cầu và yêu cầu mới vượt khối lượng lô.');
                }

                $labelRequest = ProductionLabelRequest::create([
                    'production_order_id' => $lockedOrder->id,
                    'requested_by' => auth()->id(),
                ]);
                foreach ($requestedLines as $line) {
                    ProductionLabelRequestLine::create([
                        'production_label_request_id' => $labelRequest->id,
                        'pack_spec' => $line['normalized_pack_spec'],
                        'labels_requested' => (int) $line['copies'],
                    ]);
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã gửi yêu cầu nhãn đến kho nhãn riêng.');
    }

    public function print(Request $request, ProductionLabelRequestLine $line)
    {
        $this->ensureLabelUser();
        $data = $request->validate([
            'copies_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'standard' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'max:255'],
            'traditional_medicine_name' => ['nullable', 'boolean'],
            'watermark' => ['nullable', 'boolean'],
        ]);

        try {
            $print = DB::transaction(function () use ($line, $data) {
                $lockedLine = ProductionLabelRequestLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
                $labelRequest = ProductionLabelRequest::with([
                    'productionOrder.product.regulatoryDocuments',
                    'productionOrder.finishedBatches',
                ])->whereKey($lockedLine->production_label_request_id)->lockForUpdate()->firstOrFail();
                $productionOrder = $labelRequest->productionOrder;
                if ($productionOrder->status !== 'production_started') {
                    throw new DomainException('Chỉ in nhãn cho lệnh đang sản xuất.');
                }
                $printedCount = (int) $lockedLine->prints()->sum('copies_count');
                $copies = (int) $data['copies_count'];
                $remaining = (int) $lockedLine->labels_requested - $printedCount;
                if ($copies > $remaining) {
                    throw new DomainException("Số nhãn in vượt yêu cầu còn lại ({$remaining}).");
                }

                $batch = $productionOrder->finishedBatches
                    ->first(fn (ProductionFinishedBatch $candidate) => $candidate->status === 'planned'
                        && $candidate->batch_number === $productionOrder->provisional_batch_number);
                if (! $batch) {
                    throw new DomainException('Không tìm thấy lô thành phẩm đang sản xuất.');
                }
                $labelData = $this->labelData($productionOrder, $batch, $lockedLine->pack_spec, $data);
                return ProductionLabelPrint::create([
                    'production_label_request_line_id' => $lockedLine->id,
                    'copies_count' => $copies,
                    'label_data' => $labelData,
                    'printed_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return response()->view('labels.print', [
            'printTitle' => 'In nhãn sản xuất ' . $print->requestLine->request->productionOrder->production_code,
            'labels' => array_fill(0, $print->copies_count, $print->label_data),
            'watermark' => $print->label_data['watermark'] ?? false,
            'autoPrint' => true,
        ]);
    }

    public function deliver(Request $request, ProductionLabelPrint $print)
    {
        $this->ensureLabelUser();
        $data = $request->validate([
            'kind' => ['required', 'in:out,return'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'received_by' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $labelRequestId = ProductionLabelRequestLine::whereKey($print->production_label_request_line_id)
            ->value('production_label_request_id');
        $labelLineId = $print->production_label_request_line_id;

        try {
            DB::transaction(function () use ($print, $data) {
                $lockedPrint = ProductionLabelPrint::whereKey($print->id)->lockForUpdate()->firstOrFail();
                $line = ProductionLabelRequestLine::whereKey($lockedPrint->production_label_request_line_id)->lockForUpdate()->firstOrFail();
                $stats = ProductionLabelWorkflow::printStock($lockedPrint);
                $limit = $data['kind'] === 'out' ? $stats['stock'] : $stats['returnable'];
                if ((int) $data['quantity'] > $limit) {
                    throw new DomainException($data['kind'] === 'out'
                        ? "Số lượng cấp vượt tồn kho nhãn ({$limit})."
                        : "Số lượng trả vượt nhãn chưa sử dụng ({$limit}).");
                }

                ProductionLabelDelivery::create([
                    'production_label_print_id' => $lockedPrint->id,
                    'quantity' => (int) $data['quantity'],
                    'kind' => $data['kind'],
                    'received_by' => $data['received_by'] ?? null,
                    'note' => $data['note'] ?? null,
                    'delivered_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()
                ->with('error', $exception->getMessage())
                ->with('open_label_request_id', $labelRequestId)
                ->with('open_label_line_id', $labelLineId)
                ->with('open_print_id', $print->id);
        }

        return back()
            ->with('success', $data['kind'] === 'out' ? 'Đã cấp nhãn từ kho nhãn riêng.' : 'Đã nhận nhãn trả về kho nhãn.')
            ->with('open_label_request_id', $labelRequestId)
            ->with('open_label_line_id', $labelLineId)
            ->with('open_print_id', $print->id);
    }

    public function confirmPackaging(Request $request, ProductionOrder $productionOrder)
    {
        $this->ensureProductionUser();
        $data = $request->validate([
            'counts' => ['required', 'array', 'min:1'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($productionOrder, $data) {
                $lockedOrder = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'production_started') {
                    throw new DomainException('Chỉ được xác nhận đóng gói khi lệnh đang sản xuất.');
                }
                $lockedOrder->load([
                    'labelRequests.lines.prints.deliveries',
                    'labelRequests.lines.packagings',
                ]);
                if (! ProductionLabelWorkflow::readyForPackaging($lockedOrder)) {
                    throw new DomainException('Chưa có nhãn đã cấp còn lại để xác nhận đóng gói.');
                }

                $ownedIds = ProductionLabelRequestLine::whereHas('request', fn ($query) => $query->where('production_order_id', $lockedOrder->id))
                    ->lockForUpdate()
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $submittedIds = array_map('intval', array_keys($data['counts']));
                if (array_diff($submittedIds, $ownedIds)) {
                    throw new DomainException('Có dòng nhãn không thuộc lệnh sản xuất này.');
                }
                $changed = false;
                foreach ($data['counts'] as $id => $count) {
                    $count = (int) ($count ?? 0);
                    if ($count === 0) {
                        continue;
                    }
                    $line = ProductionLabelRequestLine::whereKey($id)->lockForUpdate()->firstOrFail();
                    $stats = ProductionLabelWorkflow::lineStats($line);
                    $available = $stats['issued'] - $stats['packaged'];
                    if ($count > $available) {
                        throw new DomainException("Số nhãn QCĐG {$line->pack_spec} vượt số nhãn đã cấp còn lại ({$available}).");
                    }
                    ProductionLabelPackaging::create([
                        'production_label_request_line_id' => $line->id,
                        'quantity' => $count,
                        'packaged_by' => auth()->id(),
                    ]);
                    $changed = true;
                }
                if (! $changed) {
                    throw new DomainException('Nhập số lượng đóng gói lớn hơn 0 cho ít nhất một QCĐG.');
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận số lượng đóng gói theo nhãn đã nhận từ kho nhãn.');
    }

    private function labelData(ProductionOrder $productionOrder, ProductionFinishedBatch $batch, string $packSpec, array $options = []): array
    {
        $product = $productionOrder->product;
        $registration = $product->regulatoryDocuments
            ->whereIn('document_type', ['cong_bo', 'dang_ky'])
            ->sortByDesc('document_date')
            ->first()
            ?? $product->regulatoryDocuments
                ->where('document_type', 'gpnk')
                ->sortByDesc('document_date')
                ->first();
        $traceabilityCode = TraceabilityLotCode::query()->firstOrCreate(
            ['production_finished_batch_id' => $batch->id],
            ['trace_code' => 'TP-' . $batch->id]
        );
        $baseUrl = TraceabilitySetting::query()->firstOrCreate(
            [],
            ['base_url' => 'http://localhost/code=']
        )->base_url;
        $type = ProductionLabelWorkflow::labelType($product);
        $standard = $product->qualityStandards()->orderBy('id')->value('standard_type');
        $storage = $product->storageMethods()->orderBy('id')->value('storage_method');

        return [
            'label_type' => $type,
            'traditional_medicine_name' => $type === 'vt' && (bool) ($options['traditional_medicine_name'] ?? false),
            'product' => $product->name,
            'batch' => $batch->batch_number,
            'scientific' => $product->scientific_name ?? '',
            'mfg' => ($batch->mfg_date ?? $productionOrder->production_started_at)?->format('d/m/Y') ?? today()->format('d/m/Y'),
            'part' => $product->part_used ?? '',
            'exp' => $batch->exp_date?->format('d/m/Y') ?? '',
            'origin' => $product->origin ?? '',
            'weight' => mb_strtoupper($packSpec),
            'registration' => $registration?->document_number ?? '',
            'standard' => trim((string) ($options['standard'] ?? '')) ?: ($standard ?? ''),
            'storage' => trim((string) ($options['storage'] ?? '')) ?: ($storage ?? ''),
            'watermark' => (bool) ($options['watermark'] ?? false),
            'qr_url' => $baseUrl && $traceabilityCode->trace_code ? $baseUrl . $traceabilityCode->trace_code : null,
        ];
    }
}

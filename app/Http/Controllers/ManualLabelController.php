<?php

namespace App\Http\Controllers;

use App\Models\ManualLabelDelivery;
use App\Models\ManualLabelPrint;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualLabelController extends Controller
{
    public const LABEL_TYPES = [
        'vt' => 'Vị thuốc cổ truyền',
        'dl_n' => 'Dược liệu trong nước',
        'dl_b' => 'Dược liệu nhập khẩu',
    ];

    private function authorizePrinting(): void
    {
        abort_unless(auth()->user()?->canPrintLabels(), 403);
    }

    public function pending()
    {
        $this->authorizePrinting();

        $pending = collect();
        $appendItem = function (Order $order, OrderItem $item) use ($pending): void {
            if (! $item->require_label_printing) {
                return;
            }

            $required = (int) $item->required_label_count;
            $printed = (int) $item->manualLabelPrints->sum('copies_count');
            $delivered = (int) $item->manualLabelPrints
                ->sum(fn ($print) => $print->delivered_count - $print->returned_count);
            $lots = collect($item->raw_material_packed_lots ?? []);
            $singleLot = $lots->count() === 1 ? $lots->first() : null;
            $stockLot = $singleLot && $item->raw_material_id
                ? \App\Models\MaterialStockMovement::lotBalances('raw_material', (int) $item->raw_material_id, false)
                    ->firstWhere('batch', (string) ($singleLot['batch'] ?? ''))
                : null;
            if ($required > 0 && $delivered >= $required) {
                return;
            }

            $pending->push([
                'order' => $order,
                'item' => $item,
                'required' => $required,
                'printed' => $printed,
                'delivered' => $delivered,
                'remaining_to_print' => $required > 0 ? max(0, $required - $printed) : 0,
                'remaining_to_deliver' => $required > 0 ? max(0, $required - $delivered) : 0,
                'batch' => $lots->count() === 1 ? (string) $lots->first()['batch'] : '',
                'lots' => $lots,
                'scientific_name' => $item->rawMaterial?->scientific_name,
                'part_used' => $item->rawMaterial?->part_used,
                'origin' => $item->rawMaterial?->origin,
                'mfg_date' => $singleLot['mfg_date'] ?? $stockLot?->mfg_date,
                'exp_date' => $singleLot['exp_date'] ?? $stockLot?->exp_date,
            ]);
        };

        $standaloneOrders = Order::with(['customer', 'items.rawMaterial', 'items.manualLabelPrints'])
            ->where('order_type', 'DLT')
            ->where('require_label_printing', true)
            ->where('status', 'ready_to_ship')
            ->whereNotNull('material_exported_at')
            ->whereNull('production_packaged_at')
            ->get();
        foreach ($standaloneOrders as $order) {
            foreach ($order->items as $item) {
                $appendItem($order, $item);
            }
        }

        $mixItems = OrderItem::with(['order.customer', 'rawMaterial', 'manualLabelPrints'])
            ->where('line_type', 'DLT')
            ->where('require_label_printing', true)
            ->where('material_export_status', 'exported')
            ->whereHas('order', fn ($query) => $query
                ->where('order_type', 'MIX')
                ->whereNotNull('sales_approved_at')
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->whereNull('production_packaged_at'))
            ->get();
        foreach ($mixItems as $item) {
            $appendItem($item->order, $item);
        }

        return view('manual-labels.pending', [
            'pending' => $pending->sortBy(fn ($row) => $row['order']->order_code)->values(),
        ]);
    }

    public function printPending(Request $request, Order $order, OrderItem $orderItem)
    {
        $this->authorizePrinting();

        $lineKey = 'labels.' . $orderItem->id;
        $validated = $request->validate([
            'labels' => ['required', 'array'],
            $lineKey => ['required', 'array'],
            $lineKey . '.label_type' => ['required', 'in:' . implode(',', array_keys(self::LABEL_TYPES))],
            $lineKey . '.batch' => ['required', 'string', 'max:100'],
            $lineKey . '.net_weight' => ['required', 'string', 'max:64'],
            $lineKey . '.copies_count' => ['required', 'integer', 'min:1', 'max:1000'],
            $lineKey . '.scientific_name' => ['nullable', 'string', 'max:255'],
            $lineKey . '.mfg_date' => ['nullable', 'string', 'max:32'],
            $lineKey . '.part_used' => ['nullable', 'string', 'max:255'],
            $lineKey . '.exp_date' => ['nullable', 'string', 'max:32'],
            $lineKey . '.origin' => ['nullable', 'string', 'max:255'],
            $lineKey . '.registration' => ['nullable', 'string', 'max:255'],
            $lineKey . '.qr_content' => ['nullable', 'string', 'max:1000'],
            $lineKey . '.standard' => ['nullable', 'string', 'max:255'],
            $lineKey . '.storage' => ['nullable', 'string', 'max:255'],
        ]);
        $labelData = $validated['labels'][$orderItem->id];
        $item = $order->items()->with('rawMaterial')->whereKey($orderItem->id)->firstOrFail();
        $isLabelledDlt = $item->require_label_printing && (
            ($order->order_type === 'DLT' && $order->require_label_printing)
            || ($order->isMixOrder() && $item->line_type === 'DLT')
        );
        if (! $isLabelledDlt || $item->material_export_status !== 'exported'
            || in_array($order->status, ['cancelled', 'completed'], true)
            || $order->production_packaged_at || $item->production_packing_status === 'packed') {
            abort(404);
        }

        $weight = \App\Services\ManualLabelOrders::normalizeWeight($labelData['net_weight']);
        if (! $weight || \App\Services\ManualLabelOrders::weight($weight) <= 0) {
            throw ValidationException::withMessages([
                $lineKey . '.net_weight' => 'QCĐG phải là khối lượng dương, ví dụ 1 kg hoặc 500 g.',
            ]);
        }
        $lots = collect($item->raw_material_packed_lots ?? []);
        if ($lots->isNotEmpty() && ! $lots->contains(fn ($lot) => (string) ($lot['batch'] ?? '') === $labelData['batch'])) {
            throw ValidationException::withMessages([
                $lineKey . '.batch' => 'Số lô phải thuộc lô dược liệu đã xuất cho dòng này.',
            ]);
        }

        $printed = (int) ManualLabelPrint::where('order_item_id', $item->id)->sum('copies_count');
        $remaining = max(0, (int) $item->required_label_count - $printed);
        if ((int) $item->required_label_count > 0 && (int) $labelData['copies_count'] > $remaining) {
            throw ValidationException::withMessages([
                $lineKey . '.copies_count' => "Chỉ còn cần in {$remaining} nhãn cho dòng DLT này.",
            ]);
        }

        $request->merge([
            'label_type' => $labelData['label_type'],
            'product_name' => $item->rawMaterial->name ?? '',
            'batch' => $labelData['batch'],
            'scientific_name' => $labelData['scientific_name'] ?? null,
            'mfg_date' => $labelData['mfg_date'] ?? null,
            'part_used' => $labelData['part_used'] ?? null,
            'exp_date' => $labelData['exp_date'] ?? null,
            'origin' => $labelData['origin'] ?? null,
            'net_weight' => $weight,
            'registration' => $labelData['registration'] ?? null,
            'copies_count' => $labelData['copies_count'],
            'qr_content' => $labelData['qr_content'] ?? null,
            'standard' => $labelData['standard'] ?? null,
            'storage' => $labelData['storage'] ?? null,
            'sales_order_id' => $order->id,
            'order_item_id' => $item->id,
        ]);

        try {
            return $this->store($request);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[$lineKey . '.' . $field] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    public function create()
    {
        $this->authorizePrinting();

        return view('manual-labels.create', [
            'labelTypes' => self::LABEL_TYPES,
            'hasSources' => \App\Models\ManualLabelProductionOrder::exists(),
            'prefill' => array_merge($this->prefillFromProductionOrder(), $this->prefillFromSalesOrder()),
        ]);
    }

    private function prefillFromProductionOrder(): array
    {
        if (! request()->filled('order')) {
            return [];
        }

        return \App\Models\ManualLabelProductionOrder::findOrFail(request()->query('order'))->toFormArray();
    }

    private function prefillFromSalesOrder(): array
    {
        if (! request()->filled('sales_order') || ! request()->filled('order_item')) {
            return [];
        }

        $order = Order::with('items.rawMaterial')
            ->findOrFail(request()->query('sales_order'));
        $item = $order->items->firstWhere('id', (int) request()->query('order_item'));
        abort_unless($item && $item->require_label_printing
            && $item->material_export_status === 'exported'
            && (int) $item->required_label_count > 0, 404);
        $printed = (int) ManualLabelPrint::where('order_item_id', $item->id)->sum('copies_count');
        $lots = collect($item->raw_material_packed_lots ?? []);

        return [
            'sales_order_id' => $order->id,
            'order_item_id' => $item->id,
            'order_code' => $order->order_code,
            'product_name' => $item->rawMaterial->name ?? '',
            'batch' => $lots->count() === 1 ? (string) $lots->first()['batch'] : '',
            'copies_count' => min(1000, max(1, (int) $item->required_label_count - $printed)),
        ];
    }

    public function store(Request $request)
    {
        $this->authorizePrinting();
        $data = $request->validate([
            'label_type' => ['required', 'in:' . implode(',', array_keys(self::LABEL_TYPES))],
            'traditional_medicine_name' => ['nullable', 'boolean'],
            'product_name' => ['required', 'string', 'max:255'],
            'batch' => ['required', 'string', 'max:100'],
            'scientific_name' => ['nullable', 'string', 'max:255'],
            'mfg_date' => ['nullable', 'string', 'max:32'],
            'part_used' => ['nullable', 'string', 'max:255'],
            'exp_date' => ['nullable', 'string', 'max:32'],
            'origin' => ['nullable', 'string', 'max:255'],
            'net_weight' => ['nullable', 'string', 'max:64'],
            'hide_net_weight' => ['nullable', 'boolean'],
            'registration' => ['nullable', 'string', 'max:255'],
            'standard' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'max:255'],
            'qr_content' => ['nullable', 'string', 'max:1000'],
            'copies_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'note' => ['nullable', 'string', 'max:255'],
            'order_code' => ['nullable', 'string', 'max:32'],
            'label_code' => ['nullable', 'string', 'max:32'],
            'sales_order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'order_item_id' => ['nullable', 'integer', 'exists:order_items,id'],
        ]);

        $data['traditional_medicine_name'] = $data['label_type'] === 'vt' && $request->boolean('traditional_medicine_name');
        $data['hide_net_weight'] = $request->boolean('hide_net_weight');
        $data['watermark'] = false;
        $data['printed_by'] = auth()->id();

        $print = DB::transaction(function () use ($data) {
            if (! empty($data['sales_order_id']) || ! empty($data['order_item_id'])) {
                if (empty($data['sales_order_id']) || empty($data['order_item_id'])) {
                    throw ValidationException::withMessages(['order_item_id' => 'Thiếu liên kết đơn hàng hoặc dòng DLT.']);
                }

                $order = Order::whereKey($data['sales_order_id'])->lockForUpdate()->firstOrFail();
                $item = OrderItem::with('rawMaterial')->whereKey($data['order_item_id'])
                    ->where('order_id', $order->id)
                    ->lockForUpdate()
                    ->first();
                $isLabelledDlt = $item && (
                    ($order->order_type === 'DLT' && $order->require_label_printing)
                    || ($order->isMixOrder() && $item->line_type === 'DLT' && $item->require_label_printing)
                );
                if (! $isLabelledDlt || $item->material_export_status !== 'exported'
                    || in_array($order->status, ['cancelled', 'completed'], true)
                    || $order->production_packaged_at || $item->production_packing_status === 'packed') {
                    throw ValidationException::withMessages(['order_item_id' => 'Dòng DLT chưa xuất kho, không yêu cầu nhãn hoặc đã đóng gói.']);
                }

                $netWeight = \App\Services\ManualLabelOrders::normalizeWeight($data['net_weight'] ?? null);
                if (! $netWeight || \App\Services\ManualLabelOrders::weight($netWeight) <= 0) {
                    throw ValidationException::withMessages(['net_weight' => 'QCĐG phải là khối lượng dương, ví dụ 1 kg hoặc 500 g.']);
                }
                if (! $item->rawMaterial) {
                    throw ValidationException::withMessages(['order_item_id' => 'Không tìm thấy dược liệu của dòng đơn hàng.']);
                }
                $lots = collect($item->raw_material_packed_lots ?? []);
                if ($lots->isNotEmpty() && ! $lots->contains(fn ($lot) => (string) ($lot['batch'] ?? '') === $data['batch'])) {
                    throw ValidationException::withMessages(['batch' => 'Số lô phải thuộc lô dược liệu đã xuất cho dòng này.']);
                }
                $data['net_weight'] = $netWeight;
                $data['product_name'] = $item->rawMaterial->name;

                $alreadyPrinted = (int) ManualLabelPrint::where('order_item_id', $item->id)->sum('copies_count');
                if ((int) $item->required_label_count < 1 && $alreadyPrinted === 0) {
                    // Commit the first declared quantity with the first successful print record.
                    $item->update(['required_label_count' => (int) $data['copies_count']]);
                    $item->refresh();
                }
                if ($alreadyPrinted + (int) $data['copies_count'] > (int) $item->required_label_count) {
                    $remaining = max(0, (int) $item->required_label_count - $alreadyPrinted);
                    throw ValidationException::withMessages(['copies_count' => "Chỉ còn cần in {$remaining} nhãn cho dòng DLT này."]);
                }

                $data['order_id'] = $order->id;
                $data['order_code'] = $order->order_code;
                $data['order_item_id'] = $item->id;
                unset($data['sales_order_id']);
            }

            if (! empty($data['label_code'])) {
                \App\Services\ManualLabelOrders::ensureReady();
                $order = \App\Models\ManualLabelProductionOrder::where('label_code', $data['label_code'])->lockForUpdate()->first();
                if (! $order || $order->production_order !== ($data['order_code'] ?? null)
                    || $order->name !== $data['product_name'] || $order->batch !== $data['batch']
                    || ! \App\Services\ManualLabelOrders::weight($order->pack_spec)
                    || \App\Services\ManualLabelOrders::weight($order->pack_spec) !== \App\Services\ManualLabelOrders::weight($data['net_weight'] ?? null)
                    || ($order->label_type && ($order->label_type !== $data['label_type']
                        || $order->traditional_medicine_name !== $data['traditional_medicine_name']))) {
                    throw ValidationException::withMessages(['label_code' => 'Thông tin nhãn không khớp lệnh sản xuất. Hãy chọn lại lệnh.']);
                }
            }

            $print = ManualLabelPrint::create($data);
            if (! empty($data['order_item_id'])) {
                app(\App\Services\ManualLabelWorkflow::class)->syncPrintedStatus($item);
            }

            return $print;
        });

        return $this->renderPrint($print, true);
    }

    public function reprint(ManualLabelPrint $manualLabel)
    {
        $this->authorizePrinting();
        abort_if($manualLabel->order_item_id, 403, 'Đơn hàng liên kết nhãn cần ghi nhận lần in mới để đối soát số lượng.');

        return $this->renderPrint($manualLabel, true);
    }

    public function history(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $orderCode = trim((string) $request->query('order_code'));
        $orderItemId = (int) $request->query('order_item_id', 0);
        $labelCode = trim((string) $request->query('label_code'));
        $like = '%' . addcslashes($q, '%_\\') . '%';

        $query = ManualLabelPrint::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('product_name', 'like', $like)->orWhere('batch', 'like', $like)
                ->orWhere('order_code', 'like', $like)->orWhere('label_code', 'like', $like)->orWhere('customer', 'like', $like)))
            ->when($orderCode !== '', fn ($w) => $w->where('order_code', $orderCode))
            ->when($orderItemId > 0, fn ($w) => $w->where('order_item_id', $orderItemId))
            ->when($labelCode !== '', fn ($w) => $w->where('label_code', $labelCode))
            ->when($status === 'stock', fn ($w) => $w->whereRaw('copies_count - delivered_count + returned_count > 0'))
            ->when($status === 'empty', fn ($w) => $w->whereRaw('copies_count - delivered_count + returned_count <= 0'));
        $prints = (clone $query)->with(['printedBy', 'deliveries.deliveredBy'])
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        $totals = (clone $query)->selectRaw('COALESCE(SUM(copies_count), 0) as printed, COALESCE(SUM(delivered_count), 0) as delivered, COALESCE(SUM(returned_count), 0) as returned')->first();
        $printed = (int) $totals->printed;
        $delivered = (int) $totals->delivered;
        $returned = (int) $totals->returned;

        return view('manual-labels.history', [
            'prints' => $prints,
            'labelTypes' => self::LABEL_TYPES,
            'q' => $q,
            'status' => $status,
            'orderCode' => $orderCode,
            'orderItemId' => $orderItemId,
            'labelCode' => $labelCode,
            'canPrintLabels' => (bool) auth()->user()?->canPrintLabels(),
            'orderCodes' => ManualLabelPrint::whereNotNull('order_code')->where('order_code', '<>', '')->distinct()->orderByDesc('order_code')->pluck('order_code'),
            'totals' => ['printed' => $printed, 'delivered' => $delivered, 'returned' => $returned, 'stock' => max(0, $printed - $delivered + $returned)],
        ]);
    }

    public function deliver(Request $request, ManualLabelPrint $manualLabel)
    {
        $this->authorizePrinting();
        $data = $request->validate([
            'kind' => ['nullable', 'in:out,return'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'customer' => ['nullable', 'string', 'max:255'],
            'received_by' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $kind = $data['kind'] ?? 'out';

        DB::transaction(function () use ($manualLabel, $data, $kind) {
            $linkedOrder = null;
            $linkedItem = null;
            if ($manualLabel->order_id) {
                $linkedOrder = Order::whereKey($manualLabel->order_id)->lockForUpdate()->firstOrFail();
            }
            if ($manualLabel->order_item_id) {
                $linkedItem = OrderItem::whereKey($manualLabel->order_item_id)->lockForUpdate()->firstOrFail();
            }
            if ($linkedOrder?->production_packaged_at || $linkedItem?->production_packing_status === 'packed') {
                throw ValidationException::withMessages([
                    'quantity' => 'Không thể thay đổi bàn giao nhãn sau khi Sản xuất đã xác nhận đóng gói.',
                ]);
            }
            $locked = ManualLabelPrint::whereKey($manualLabel->id)->lockForUpdate()->firstOrFail();
            $limit = $kind === 'out' ? $locked->remaining_count : $locked->returnable_count;
            if ($data['quantity'] > $limit) {
                throw ValidationException::withMessages([
                    'quantity' => $kind === 'out'
                        ? "Số lượng xuất vượt số nhãn tồn ({$limit})."
                        : "Số lượng trả vượt số nhãn đã xuất chưa trả ({$limit}).",
                ]);
            }
            ManualLabelDelivery::create([
                'manual_label_print_id' => $locked->id,
                'quantity' => $data['quantity'],
                'kind' => $kind,
                'received_by' => $data['received_by'] ?? null,
                'note' => $data['note'] ?? null,
                'delivered_by' => auth()->id(),
                'delivered_at' => now(),
            ]);
            $locked->increment($kind === 'out' ? 'delivered_count' : 'returned_count', $data['quantity']);
            if (! empty($data['customer'])) {
                $locked->update(['customer' => $data['customer']]);
            }
        });

        return redirect()->route('manual-labels.history')->with('success', $kind === 'out' ? 'Đã ghi nhận xuất nhãn.' : 'Đã ghi nhận nhãn trả.');
    }
    public function destroy(ManualLabelPrint $manualLabel)
    {
        $this->authorizePrinting();
        abort_if($manualLabel->order_item_id, 403, 'Không thể xóa nhãn đã liên kết với quy trình DLT; hãy ghi nhận nhãn trả để điều chỉnh số lượng.');
        $manualLabel->delete();

        return redirect()->route('manual-labels.history')->with('success', 'Đã xóa lịch sử in nhãn.');
    }

    private function renderPrint(ManualLabelPrint $print, bool $autoPrint)
    {
        return response()->view('labels.print', [
            'printTitle' => 'In nhãn tay #' . $print->id,
            'labels' => array_fill(0, $print->copies_count, $print->toLabelArray()),
            'watermark' => false,
            'autoPrint' => $autoPrint,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\CatalogItem;
use App\Models\MaterialLot;
use App\Models\MaterialLotInspection;
use App\Models\MaterialStockMovement;
use App\Models\MaterialStockReceipt;
use App\Models\PurchaseOrder;
use App\Models\SupplierReturnOrder;
use App\Services\PurchaseOrderWorkflow;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class MaterialLotController extends Controller
{
    private function canQc(): bool
    {
        $user = auth()->user();

        return $user && ($user->isQCDepartment() || $user->isITDepartment());
    }

    private function canWarehouse(): bool
    {
        $user = auth()->user();

        return $user && ($user->isWarehouseDepartment() || $user->isWarehouseManager() || $user->isITDepartment());
    }

    public function qcIndex(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $validated = $request->validate([
            'type' => ['nullable', 'in:raw_material,ingredient,accessory,excipient,packaging'],
            'status' => ['nullable', 'in:pending_sensory_inspection,pending_lab_inspection,pending_purchase_decision,pending_supplier_return,returned_supplier,rejected,qc_passed_pending_receipt,active'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $type = $validated['type'] ?? 'raw_material';
        $materialTypes = [$type];
        $query = MaterialLot::query()
            ->whereIn('material_type', $materialTypes)
            ->whereIn('status', ['pending_sensory_inspection', 'pending_lab_inspection', 'pending_purchase_decision', 'pending_supplier_return', 'returned_supplier', 'rejected', 'qc_passed_pending_receipt', 'active'])
            ->when(!empty($validated['status']), function ($statusQuery) use ($validated) {
                if ($validated['status'] === 'pending_supplier_return') {
                    $statusQuery->whereIn('status', ['pending_supplier_return', 'rejected']);
                } else {
                    $statusQuery->where('status', $validated['status']);
                }
            })
            ->when(!empty($validated['search']), function ($query) use ($validated, $materialTypes) {
                $search = $validated['search'];
                $query->where(function ($q) use ($search, $materialTypes) {
                    $q->where('batch_number', 'like', "%{$search}%");
                    foreach ($materialTypes as $materialType) {
                        $catalogModel = \App\Models\CatalogItem::modelForType($materialType);
                        $q->orWhere(function ($itemQuery) use ($search, $materialType, $catalogModel) {
                            $itemQuery->where('material_type', $materialType)
                                ->whereIn('material_id', $catalogModel::where('name', 'like', "%{$search}%")
                                    ->orWhere('sku', 'like', "%{$search}%")
                                    ->select('id'));
                        });
                    }
                });
            });

        $relations = [
            'purchaseOrderItem.purchaseOrder.supplier',
            'materialReceipt.receiver',
            'stockReceipt',
            'inspections.checker',
            'supplierReturns',
        ];
        $statusOrder = "FIELD(status, 'pending_sensory_inspection', 'pending_lab_inspection', 'pending_purchase_decision', 'pending_supplier_return', 'rejected', 'qc_passed_pending_receipt', 'active', 'returned_supplier')";

        if ($request->input('menu') === 'warehouse') {
            $lots = (clone $query)
                ->selectRaw("status, CASE WHEN status = 'active' AND material_stock_receipt_id IS NOT NULL THEN material_stock_receipt_id END AS receipt_group_id")
                ->selectRaw("CASE WHEN status = 'active' AND material_stock_receipt_id IS NOT NULL THEN NULL ELSE id END AS lot_group_id")
                ->selectRaw('MAX(id) AS latest_id')
                ->groupBy('status', 'receipt_group_id', 'lot_group_id')
                ->orderByRaw($statusOrder)
                ->orderByDesc('latest_id')
                ->paginate(30)
                ->withQueryString();

            $receiptIds = $lots->getCollection()->pluck('receipt_group_id')->filter()->all();
            $lotIds = $lots->getCollection()->pluck('lot_group_id')->filter()->all();
            $matchingLots = (clone $query)
                ->with($relations)
                ->where(function ($groups) use ($receiptIds, $lotIds) {
                    $groups->whereIn('id', $lotIds)
                        ->orWhere(function ($receipts) use ($receiptIds) {
                            $receipts->where('status', 'active')->whereIn('material_stock_receipt_id', $receiptIds);
                        });
                })
                ->orderByDesc('id')
                ->get()
                ->groupBy(fn ($lot) => $lot->status === 'active' && $lot->material_stock_receipt_id
                    ? 'receipt-'.$lot->material_stock_receipt_id
                    : 'lot-'.$lot->id);

            $lots->setCollection($lots->getCollection()->map(function ($group) use ($matchingLots) {
                $key = $group->receipt_group_id ? 'receipt-'.$group->receipt_group_id : 'lot-'.$group->lot_group_id;

                return $matchingLots->get($key, collect());
            })->filter(fn ($group) => $group->isNotEmpty())->values());
        } else {
            $lots = $query->with($relations)
                ->orderByRaw($statusOrder)
                ->latest('id')
                ->paginate(30)
                ->withQueryString();
        }

        return view('material-lots.index', [
            'lots' => $lots,
            'type' => $type,
            'stage' => 'qc',
            'typeLabel' => \App\Models\CatalogItem::labelForType($type),
            'materialTypes' => $materialTypes,
            'canQc' => $this->canQc(),
        ]);
    }

    /**
     * Display temporary storage lots
     */
    public function temporaryStorage(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && (
            $user->isExecutiveBoardMember()
            || $user->isWarehouseDepartment()
            || $user->isWarehouseManager()
            || $user->isQCDepartment()
            || $user->isITDepartment()
        ), 403);

        $validated = $request->validate([
            'type' => ['nullable', 'in:raw_material,ingredient,accessory,excipient,packaging'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $type = $validated['type'] ?? null;
        $search = $validated['search'] ?? null;

        $query = MaterialLot::where('status', 'temporary_stored')
            ->with(['purchaseOrderItem.purchaseOrder.supplier', 'temporaryStoredBy', 'materialReceipt']);

        if ($type) {
            $query->where('material_type', $type);
        }

        if ($search) {
            $query->where(function ($searchQuery) use ($search) {
                foreach (['raw_material', 'ingredient', 'accessory', 'excipient', 'packaging'] as $materialType) {
                    $catalogModel = CatalogItem::modelForType($materialType);
                    $searchQuery->orWhere(function ($q) use ($materialType, $catalogModel, $search) {
                        $q->where('material_type', $materialType)
                            ->whereIn('material_id', $catalogModel::where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%")
                                ->select('id'));
                    });
                }
                $searchQuery->orWhereHas('purchaseOrderItem.purchaseOrder.supplier', function ($q) use ($search) {
                    $q->where('name', 'like', "%$search%");
                });
            });
        }

        $lots = $query->paginate(15)->withQueryString();
        $canMoveFromTemporary = $user->isWarehouseDepartment() || $user->isWarehouseManager();

        return view('material-lots.temporary-storage', compact('lots', 'canMoveFromTemporary'));
    }

    /**
     * Move lots from temporary storage into the applicable QC workflow.
     */
    public function moveFromTemporaryStorage(MaterialLot $materialLot)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isWarehouseDepartment() || $user->isWarehouseManager()), 403, 'Chỉ Kho mới được chuyển lô từ kho tạm.');

        try {
            DB::transaction(function () use ($materialLot) {
                $lot = MaterialLot::whereKey($materialLot->id)->lockForUpdate()->firstOrFail();
                
                if ($lot->status !== 'temporary_stored') {
                    throw new DomainException('Chỉ lô trong kho tạm mới có thể được chuyển sang kiểm tra.');
                }

                $lot->update(['status' => 'pending_sensory_inspection']);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã chuyển lô từ kho tạm sang QC kiểm tra cảm quan và kiểm nghiệm (nếu có).');
    }

    public function moveSelectedFromTemporaryStorage(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isWarehouseDepartment() || $user->isWarehouseManager()), 403, 'Chỉ Kho mới được chuyển lô từ kho tạm.');

        $validated = $request->validate([
            'lot_ids' => ['required', 'array', 'min:1', 'max:100'],
            'lot_ids.*' => ['required', 'integer', 'distinct', 'exists:material_lots,id'],
        ], [
            'lot_ids.required' => 'Hãy chọn ít nhất một lô để chuyển sang QC.',
            'lot_ids.min' => 'Hãy chọn ít nhất một lô để chuyển sang QC.',
            'lot_ids.max' => 'Mỗi lần chỉ có thể chuyển tối đa 100 lô.',
        ]);

        try {
            $movedCount = DB::transaction(function () use ($validated) {
                $lots = MaterialLot::whereIn('id', $validated['lot_ids'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($lots->count() !== count($validated['lot_ids'])
                    || $lots->contains(fn (MaterialLot $lot) => $lot->status !== 'temporary_stored')) {
                    throw new DomainException('Một hoặc nhiều lô đã không còn ở kho tạm. Không có lô nào được chuyển.');
                }

                foreach ($lots as $lot) {
                    $lot->update(['status' => 'pending_sensory_inspection']);
                }

                return $lots->count();
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Đã chuyển {$movedCount} lô đã chọn sang QC kiểm tra.");
    }

    public function recordSensoryInspection(Request $request, MaterialLot $materialLot)
    {
        abort_unless($this->canQc(), 403, 'Chỉ QC mới được xác nhận chất lượng.');
        if ($materialLot->status !== 'pending_sensory_inspection') {
            return back()->with('error', 'Lô chưa ở trạng thái chờ QC kiểm tra cảm quan.');
        }

        $data = $request->validate([
            'sensory_result' => ['required', 'in:passed,failed'],
            'sensory_findings' => ['nullable', 'string', 'max:2000'],
            'qc_note' => ['nullable', 'string', 'max:1000'],
            'failed_quantity' => ['required_if:sensory_result,failed', 'nullable', 'numeric', 'min:0.0001', 'decimal:0,4'],
        ]);
        if ($data['sensory_result'] === 'failed' && empty(trim($data['qc_note'] ?? ''))) {
            return back()->withErrors(['qc_note' => 'Vui lòng nhập lý do cảm quan không đạt.'])->withInput();
        }

        try {
            DB::transaction(function () use ($materialLot, $data) {
                $lot = MaterialLot::whereKey($materialLot->id)->lockForUpdate()->firstOrFail();
                if ($lot->status !== 'pending_sensory_inspection') {
                    throw new DomainException('Lô không còn chờ QC kiểm tra cảm quan.');
                }

                $failedQuantity = $data['sensory_result'] === 'failed'
                    ? (float) $data['failed_quantity']
                    : 0;
                if ($failedQuantity > (float) $lot->quantity) {
                    throw new DomainException('Số lượng không đạt cảm quan không được vượt số lượng lô.');
                }
                if ($data['sensory_result'] === 'passed' && isset($data['failed_quantity'])) {
                    throw new DomainException('Chỉ nhập số lượng không đạt khi cảm quan không đạt.');
                }

                $failed = $data['sensory_result'] === 'failed';
                $lot->update([
                    'status' => $failed ? 'pending_purchase_decision' : 'pending_lab_inspection',
                    'qc_failure_stage' => $failed ? 'sensory_inspection' : null,
                    'qc_passed_quantity' => $failed ? (float) $lot->quantity - $failedQuantity : null,
                    'qc_by' => auth()->id(),
                    'qc_at' => now(),
                    'qc_note' => $data['qc_note'] ?? null,
                ]);
                MaterialLotInspection::create([
                    'material_lot_id' => $lot->id,
                    'checked_by' => auth()->id(),
                    'result' => $data['sensory_result'],
                    'inspection_stage' => 'sensory_inspection',
                    'note' => $data['sensory_findings'] ?? null,
                    'detailed_findings' => $data['sensory_findings'] ?? ($failed ? $data['qc_note'] : null),
                    'checked_at' => now(),
                ]);

                if ($failed && $failedQuantity < (float) $lot->quantity) {
                    MaterialLotInspection::create([
                        'material_lot_id' => $lot->id,
                        'checked_by' => auth()->id(),
                        'result' => 'passed',
                        'inspection_stage' => 'passed_part_sensory',
                        'detailed_findings' => 'QC xác nhận phần này cảm quan đạt.',
                        'checked_at' => now(),
                    ]);
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', $data['sensory_result'] === 'passed'
            ? 'Cảm quan đạt. Lô đã chuyển sang hàng chờ QC kiểm nghiệm.'
            : 'Đã ghi nhận kết quả cảm quan; lô chờ Kinh doanh quyết định phần không đạt.');
    }

    public function recordLaboratoryInspection(Request $request, MaterialLot $materialLot)
    {
        abort_unless($this->canQc(), 403, 'Chỉ QC mới được xác nhận chất lượng.');
        if ($materialLot->status !== 'pending_lab_inspection') {
            return back()->with('error', 'Lô chưa ở trạng thái chờ QC kiểm nghiệm.');
        }

        $data = $request->validate([
            'lab_result' => ['required', 'in:not_required,passed,failed'],
            'lab_findings' => ['nullable', 'string', 'max:2000'],
            'qc_note' => ['nullable', 'string', 'max:1000'],
            'qc_test_report' => ['required_if:lab_result,passed,failed', 'nullable', 'string', 'max:255'],
            'qc_date' => ['required_if:lab_result,passed,failed', 'nullable', 'date'],
            'qc_test_report_file' => ['required_if:lab_result,passed,failed', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'failed_quantity' => ['required_if:lab_result,failed', 'nullable', 'numeric', 'min:0.0001', 'decimal:0,4'],
        ]);
        if ($data['lab_result'] === 'failed' && empty(trim($data['qc_note'] ?? ''))) {
            return back()->withErrors(['qc_note' => 'Vui lòng nhập lý do kiểm nghiệm không đạt.'])->withInput();
        }

        $reportPath = null;
        if (in_array($data['lab_result'], ['passed', 'failed'], true)) {
            $reportPath = $request->file('qc_test_report_file')->store('material-qc-reports', 'local');
            if (! $reportPath) {
                throw new RuntimeException('Không lưu được phiếu kiểm nghiệm QC.');
            }
        }

        try {
            DB::transaction(function () use ($materialLot, $data, $reportPath) {
                $lot = MaterialLot::whereKey($materialLot->id)->lockForUpdate()->firstOrFail();
                if ($lot->status !== 'pending_lab_inspection') {
                    throw new DomainException('Lô không còn chờ QC kiểm nghiệm.');
                }

                $failed = $data['lab_result'] === 'failed';
                $failedQuantity = $failed ? (float) $data['failed_quantity'] : 0;
                if ($failedQuantity > (float) $lot->quantity) {
                    throw new DomainException('Số lượng không đạt kiểm nghiệm không được vượt số lượng lô.');
                }
                if (! $failed && isset($data['failed_quantity'])) {
                    throw new DomainException('Chỉ nhập số lượng không đạt khi kiểm nghiệm không đạt.');
                }

                $lot->update([
                    'status' => $failed ? 'pending_purchase_decision' : 'qc_passed_pending_receipt',
                    'qc_failure_stage' => $failed ? 'laboratory_inspection' : null,
                    'qc_passed_quantity' => $failed ? (float) $lot->quantity - $failedQuantity : null,
                    'qc_by' => auth()->id(),
                    'qc_at' => now(),
                    'qc_note' => $data['qc_note'] ?? null,
                ]);
                MaterialLotInspection::create([
                    'material_lot_id' => $lot->id,
                    'checked_by' => auth()->id(),
                    'result' => $data['lab_result'],
                    'inspection_stage' => 'laboratory_inspection',
                    'note' => $data['lab_findings'] ?? null,
                    'detailed_findings' => $data['lab_findings'] ?? ($failed ? $data['qc_note'] : null),
                    'report_number' => $data['qc_test_report'] ?? null,
                    'report_date' => $data['qc_date'] ?? null,
                    'report_file' => $reportPath,
                    'checked_at' => now(),
                ]);

                if ($failed && $failedQuantity < (float) $lot->quantity) {
                    MaterialLotInspection::create([
                        'material_lot_id' => $lot->id,
                        'checked_by' => auth()->id(),
                        'result' => 'passed',
                        'inspection_stage' => 'passed_part_laboratory',
                        'report_number' => $data['qc_test_report'],
                        'report_date' => $data['qc_date'],
                        'report_file' => $reportPath,
                        'checked_at' => now(),
                    ]);
                }
            });
        } catch (DomainException $exception) {
            if ($reportPath) {
                Storage::disk('local')->delete($reportPath);
            }

            return back()->withInput()->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            if ($reportPath) {
                Storage::disk('local')->delete($reportPath);
            }

            throw $exception;
        }

        return back()->with('success', $data['lab_result'] === 'failed'
            ? 'Đã ghi nhận kiểm nghiệm không đạt; lô chờ Kinh doanh quyết định.'
            : 'QC đã hoàn tất. Lô chờ Kho nhập tồn chính thức.');
    }

    public function readyForStockReceipt()
    {
        $user = auth()->user();
        abort_unless($user && (
            $user->isExecutiveBoardMember()
            || $user->isWarehouseDepartment()
            || $user->isWarehouseManager()
            || $user->isITDepartment()
        ), 403);

        $orders = PurchaseOrder::whereHas('items.materialLots', function ($query) {
            $query->where('status', 'qc_passed_pending_receipt');
        })->with([
            'supplier',
            'items.materialLots' => function ($query) {
                $query->where('status', 'qc_passed_pending_receipt')->orderBy('id');
            },
            'items.materialLots.qcBy',
            'items.materialLots.inspections',
        ])->latest('id')->paginate(15);
        $canPostStockReceipt = $user->isWarehouseDepartment() || $user->isWarehouseManager();

        return view('material-lots.ready-for-receipt', compact('orders', 'canPostStockReceipt'));
    }

    public function postStockReceipt(MaterialLot $materialLot)
    {
        abort_unless($this->canWarehouse(), 403, 'Chỉ Kho mới được lập phiếu nhập kho chính thức.');

        return $this->storeStockReceipt($materialLot->purchaseOrderItem->purchase_order_id, [$materialLot->id]);
    }

    public function postSelectedStockReceipt(Request $request, PurchaseOrder $purchaseOrder)
    {
        abort_unless($this->canWarehouse(), 403, 'Chỉ Kho mới được lập phiếu nhập kho chính thức.');

        $data = $request->validate([
            'lot_ids' => ['required', 'array', 'min:1'],
            'lot_ids.*' => ['required', 'integer', 'distinct'],
        ], [
            'lot_ids.required' => 'Vui lòng chọn ít nhất một lô để lập phiếu nhập kho.',
            'lot_ids.min' => 'Vui lòng chọn ít nhất một lô để lập phiếu nhập kho.',
        ]);

        return $this->storeStockReceipt($purchaseOrder->id, $data['lot_ids']);
    }

    private function storeStockReceipt(int $orderId, array $lotIds)
    {
        try {
            $receipt = DB::transaction(function () use ($orderId, $lotIds) {
                $order = PurchaseOrder::whereKey($orderId)->lockForUpdate()->firstOrFail();
                $lots = MaterialLot::whereIn('id', $lotIds)
                    ->whereHas('purchaseOrderItem', fn ($query) => $query->where('purchase_order_id', $order->id))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($lots->count() !== count($lotIds) || $lots->contains(fn ($lot) => $lot->status !== 'qc_passed_pending_receipt')) {
                    throw new DomainException('Một hoặc nhiều lô không thuộc đơn này hoặc không còn chờ nhập kho. Không có lô nào được nhập.');
                }

                $receivedAt = now();
                $receipt = MaterialStockReceipt::create([
                    'receipt_code' => (string) Str::uuid(),
                    'purchase_order_id' => $order->id,
                    'received_by' => auth()->id(),
                    'received_at' => $receivedAt,
                ]);
                $receipt->update([
                    'receipt_code' => 'IN-MAT-'.$receivedAt->format('Ymd').'-G'.str_pad((string) $receipt->id, 6, '0', STR_PAD_LEFT),
                ]);

                foreach ($lots as $lot) {
                    MaterialStockMovement::create([
                        'material_type' => $lot->material_type,
                        'material_id' => $lot->material_id,
                        'movement_type' => 'RECEIVE_PURCHASE',
                        'direction' => 'in',
                        'quantity' => $lot->quantity,
                        'unit' => $lot->unit,
                        'batch_number' => $lot->material_type === 'raw_material' ? $lot->batch_number : null,
                        'mfg_date' => $lot->material_type === 'raw_material' ? $lot->mfg_date : null,
                        'exp_date' => $lot->material_type === 'raw_material' ? $lot->exp_date : null,
                        'purchase_order_item_id' => $lot->purchase_order_item_id,
                        'material_receipt_id' => $lot->material_receipt_id,
                        'material_lot_id' => $lot->id,
                        'user_id' => auth()->id(),
                    ]);
                    $lot->update([
                        'status' => 'active',
                        'material_stock_receipt_id' => $receipt->id,
                        'stock_received_by' => auth()->id(),
                        'stock_received_at' => $receivedAt,
                    ]);
                }
                app(PurchaseOrderWorkflow::class)->sync($order);

                return $receipt;
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã lập phiếu nhập kho chính thức và cộng tồn vật tư.')
            ->with('stock_receipt_lot_id', $receipt->lots()->orderBy('id')->value('id'))
            ->with('stock_receipt_code', $receipt->receipt_code);
    }

    public function inspectionReport(MaterialLotInspection $inspection)
    {
        abort_unless(auth()->check(), 403);
        abort_unless(
            $inspection->report_file
                && Storage::disk('local')->exists($inspection->report_file),
            404
        );

        return Storage::disk('local')->response($inspection->report_file);
    }

    public function stockReceipt(Request $request, MaterialLot $materialLot)
    {
        abort_unless(auth()->check(), 403);
        abort_unless($materialLot->status === 'active' && ($materialLot->material_stock_receipt_id || $materialLot->stock_receipt_code), 404);

        $original = $request->boolean('original');
        abort_if($original && ! $materialLot->stock_receipt_code, 404);
        $lots = $materialLot->material_stock_receipt_id && ! $original
            ? MaterialLot::where('material_stock_receipt_id', $materialLot->material_stock_receipt_id)->orderBy('id')->get()
            : $materialLot->newCollection([$materialLot]);
        $lots->load([
            'purchaseOrderItem.purchaseOrder.supplier',
            'materialReceipt.receiver',
            'inspections',
            'qcBy',
            'stockReceiver',
            'stockReceipt',
        ]);

        $receiptCode = $original ? $materialLot->stock_receipt_code : ($lots->first()->stockReceipt?->receipt_code ?? $materialLot->stock_receipt_code);
        $historicalGroup = ! $original && (bool) $lots->first()->stockReceipt?->is_historical_group;

        return view('material-lots.stock-receipt', compact('lots', 'receiptCode', 'historicalGroup'));
    }
}

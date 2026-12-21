<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Product;
use App\Models\CatalogItem;
use App\Models\MaterialLot;
use App\Models\MaterialReceipt;
use App\Models\SupplierReturnOrder;
use App\Services\PurchaseOrderWorkflow;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    private function isItOrAdminPermission(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    // Hàm phụ trợ kiểm tra quyền Sales hoặc IT hoặc Admin
    private function checkSalesOrItPermission()
    {
        $user = auth()->user();
        return $user && $user->canSubmitOrders();
    }

    // 1. Hiển thị danh sách đơn mua hàng kèm tìm kiếm và bộ lọc tối ưu
    public function searchItems(Request $request)
    {
        $controller = match ($request->get('type')) {
            'DLT', 'raw_material' => app(RawMaterialController::class),
            'NL', 'ingredient' => app(IngredientController::class),
            'PL', 'accessory' => app(AccessoryController::class),
            'TD', 'excipient' => app(ExcipientController::class),
            'BB', 'packaging' => app(PackagingMaterialController::class),
            default => abort(422, 'Loại hàng đặt mua không hợp lệ.'),
        };

        return $controller->searchAjax($request);
    }

    public function index(Request $request)
    {
        $query = PurchaseOrder::with([
            'supplier',
            'user',
            'items.product',
            'items.rawMaterial',
            'items.ingredient',
            'items.accessory',
            'items.excipient',
            'items.packagingMaterial',
            'items.materialLots.supplierReturns',
            'items.materialMovements',
            'items.goodsReceiptItems',
        ])->orderBy('id', 'desc');

        // Lọc theo từ khóa (Mã PO hoặc Tên Nhà cung cấp)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('po_number', 'LIKE', "%{$search}%")
                  ->orWhereHas('supplier', function($subQuery) use ($search) {
                      $subQuery->where('name', 'LIKE', "%{$search}%");
                  });
            });
        }

        // Lọc theo trạng thái
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('item_type') && in_array($request->input('item_type'), ['DLT', 'NL', 'PL', 'TD', 'BB', 'raw_material', 'ingredient', 'accessory', 'excipient', 'packaging'], true)) {
            $itemType = CatalogItem::codeForType($request->input('item_type'));
            $query->whereHas('items', fn ($itemQuery) => $itemQuery->where('material_type', $itemType));
        }

        // Giữ nguyên tham số bộ lọc khi phân trang
        $purchaseOrders = $query->paginate($this->perPage($request))->appends($request->query());
        $purchaseOrders->getCollection()->each(function (PurchaseOrder $order) {
            $order->setAttribute('workflow_state', app(\App\Services\PurchaseOrderWorkflow::class)->snapshot($order));
        });
            
        $canManageLockedPurchaseOrders = $this->isItOrAdminPermission();
        $canApprovePurchaseOrder = auth()->user()->canApprovePurchaseOrder();

        return view('purchase-orders.index', compact('purchaseOrders', 'canManageLockedPurchaseOrders', 'canApprovePurchaseOrder'));
    }

    // 2. Hiển thị form tạo đơn mua hàng
    public function create()
    {
        // Kiểm tra phân quyền: Chỉ nhân viên Kinh doanh hoặc IT mới được tạo đơn mua hàng
        if (!$this->checkSalesOrItPermission()) {
            return redirect()->route('purchase-orders.index')
                ->with('error', 'Chỉ bộ phận Kinh doanh hoặc IT mới có quyền tạo đơn mua hàng.');
        }

        return view('purchase-orders.create');
    }

    private function normalizeItems(Request $request): void
    {
        $orderType = $request->input('item_type');
        $items = collect($request->input('items', []))->map(function ($item) use ($orderType) {
            if (is_array($item) && in_array($orderType, ['DLT', 'NL', 'PL', 'TD', 'BB', 'raw_material', 'ingredient', 'accessory', 'excipient', 'packaging'], true)) {
                $item['item_type'] = CatalogItem::codeForType($orderType);
            }

            return $item;
        })->all();

        $request->merge(['items' => $items]);
    }

    // 5. Lưu đơn mua hàng mới xuống Database (Mặc định ở trạng thái draft - Nháp)
    public function store(Request $request)
    {
        // Kiểm tra phân quyền: Chỉ nhân viên Kinh doanh hoặc IT mới được lưu đơn mua hàng
        if (!$this->checkSalesOrItPermission()) {
            if ($request->boolean('_modal_create') && $request->expectsJson()) {
                return response()->json(['message' => 'Chỉ bộ phận Kinh doanh hoặc IT mới có quyền tạo đơn mua hàng.'], 403);
            }
            return redirect()->route('purchase-orders.index')
                ->with('error', 'Chỉ bộ phận Kinh doanh hoặc IT mới có quyền tạo đơn mua hàng.');
        }

        $this->normalizeItems($request);

        $request->validate([
            'po_number' => 'required|string|max:50|unique:purchase_orders,po_number',
            'supplier_id' => [
                'required',
                'exists:suppliers,id',
                function ($attribute, $value, $fail) {
                    if (! Supplier::whereKey($value)->where('is_active', true)->exists()) {
                        $fail('Không thể tạo đơn mua mới cho nhà cung cấp đang không hoạt động.');
                    }
                },
            ],
            'order_date' => 'required|date',
            'expected_delivery_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'tax_rate' => 'required|numeric|min:0|max:100|decimal:0,2',
            'items' => 'required|array|min:1',
            'items.*.item_type' => 'required|in:DLT,NL,PL,TD,BB,raw_material,ingredient,accessory,excipient,packaging',
            'items.*.item_id' => ['required', 'integer', function ($attribute, $value, $fail) use ($request) {
                $index = explode('.', $attribute)[1];
                if (!PurchaseOrderItem::catalogExists((string) $request->input("items.{$index}.item_type"), (int) $value)) {
                    $fail('Hàng hóa chọn trong đơn mua không tồn tại.');
                }
            }],
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
        ], [
            'po_number.required' => 'Vui lòng nhập mã đơn mua hàng.',
            'po_number.unique' => 'Mã đơn mua hàng này đã tồn tại trong hệ thống.',
            'supplier_id.required' => 'Vui lòng chọn nhà cung cấp.',
            'items.required' => 'Đơn mua hàng phải có ít nhất một vị thuốc.',
            'tax_rate.required' => 'Vui lòng nhập thuế suất VAT (%).',
            'tax_rate.numeric' => 'Thuế suất VAT phải là số.',
            'tax_rate.min' => 'Thuế suất VAT phải từ 0% đến 100%.',
            'tax_rate.max' => 'Thuế suất VAT phải từ 0% đến 100%.',
            'tax_rate.decimal' => 'Thuế suất VAT có tối đa 2 chữ số thập phân.',
        ]);

        try {
            DB::beginTransaction();

            $subtotal = 0;
            foreach ($request->items as $item) {
                $subtotal += $item['quantity'] * $item['unit_price'];
            }

            $subtotal = round($subtotal, 2);
            $taxAmount = round($subtotal * (float) $request->tax_rate / 100, 2);
            $poNumber = trim($request->po_number);

            $purchaseOrder = PurchaseOrder::create([
                'po_number' => $poNumber,
                'supplier_id' => $request->supplier_id,
                'user_id' => auth()->id() ?? 1,
                'order_date' => $request->order_date,
                'expected_delivery_date' => $request->expected_delivery_date,
                'status' => 'draft', // Khởi tạo ở trạng thái Nháp
                'subtotal' => $subtotal,
                'tax_rate' => $request->tax_rate,
                'tax_amount' => $taxAmount,
                'grand_total' => $subtotal + $taxAmount,
                'notes' => $request->notes,
            ]);

            foreach ($request->items as $item) {
                PurchaseOrderItem::create([
                    'purchase_order_id' => $purchaseOrder->id,
                    ...PurchaseOrderItem::catalogColumns($item['item_type'], (int) $item['item_id']),
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Kg',
                    'unit_price' => $item['unit_price'],
                    'total_price' => $item['quantity'] * $item['unit_price'],
                ]);
            }

            DB::commit();

            if ($request->boolean('_modal_create') && $request->expectsJson()) {
                return response()->json(['message' => 'Tạo đơn nháp mua dược liệu thành công! Mã PO: ' . $poNumber], 201);
            }
            return redirect()->route('purchase-orders.index')->with('success', 'Tạo đơn nháp mua dược liệu thành công! Mã PO: ' . $poNumber);

        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->boolean('_modal_create') && $request->expectsJson()) {
                report($e);
                return response()->json(['message' => 'Không thể tạo đơn mua hàng. Vui lòng thử lại.'], 500);
            }
            return back()->withErrors(['error' => 'Lỗi hệ thống: ' . $e->getMessage()])->withInput();
        }
    }

    // 6. Hiển thị form Sửa đơn hàng (Cho phép sửa khi ở trạng thái draft hoặc rejected)
    public function edit($id)
    { 
        // Kiểm tra phân quyền: Chỉ bộ phận Kinh doanh hoặc IT mới được sửa đơn hàng
        if (!$this->checkSalesOrItPermission()) {
            return redirect()->route('purchase-orders.index')->with('error', 'Chỉ bộ phận Kinh doanh hoặc IT mới có quyền chỉnh sửa đơn mua hàng.');
        }

        $purchaseOrder = PurchaseOrder::with([
            'supplier',
            'items.product',
            'items.rawMaterial',
            'items.ingredient',
            'items.accessory',
            'items.excipient',
            'items.packagingMaterial',
        ])->findOrFail($id);
        
        if (!in_array($purchaseOrder->status, ['draft', 'rejected'], true)) {
            return redirect()->route('purchase-orders.index')->with('error', 'Chỉ được chỉnh sửa đơn hàng đang ở trạng thái Nháp hoặc Bị từ chối.');
        }

        return view('purchase-orders.edit', compact('purchaseOrder'));
    }

    // 7. Cập nhật đơn hàng
    public function update(Request $request, $id)
    { 
        // Kiểm tra phân quyền: Chỉ bộ phận Kinh doanh hoặc IT mới được sửa đơn hàng
        if (!$this->checkSalesOrItPermission()) {
            return redirect()->route('purchase-orders.index')->with('error', 'Chỉ bộ phận Kinh doanh hoặc IT mới có quyền chỉnh sửa đơn mua hàng.');
        }
        
        $purchaseOrder = PurchaseOrder::findOrFail($id);
        if (!in_array($purchaseOrder->status, ['draft', 'rejected'], true)) {
            return redirect()->route('purchase-orders.index')->with('error', 'Purchase order has been submitted or approved and can no longer be edited.');
        }
        $this->normalizeItems($request);

        $request->validate([
            'po_number' => 'required|string|max:50|unique:purchase_orders,po_number,' . $id,
            'supplier_id' => [
                'required',
                'exists:suppliers,id',
                function ($attribute, $value, $fail) use ($purchaseOrder) {
                    $isSameSupplier = (int) $value === (int) $purchaseOrder->supplier_id;
                    if (! $isSameSupplier && ! Supplier::whereKey($value)->where('is_active', true)->exists()) {
                        $fail('Không thể đổi đơn sang nhà cung cấp đang không hoạt động.');
                    }
                },
            ],
            'order_date' => 'required|date',
            'expected_delivery_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'tax_rate' => 'required|numeric|min:0|max:100|decimal:0,2',
            'items' => 'required|array|min:1',
            'items.*.item_type' => 'required|in:DLT,NL,PL,TD,BB,raw_material,ingredient,accessory,excipient,packaging',
            'items.*.item_id' => ['required', 'integer', function ($attribute, $value, $fail) use ($request) {
                $index = explode('.', $attribute)[1];
                if (!PurchaseOrderItem::catalogExists((string) $request->input("items.{$index}.item_type"), (int) $value)) {
                    $fail('Hàng hóa chọn trong đơn mua không tồn tại.');
                }
            }],
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
        ], [
            'tax_rate.required' => 'Vui lòng nhập thuế suất VAT (%).',
            'tax_rate.numeric' => 'Thuế suất VAT phải là số.',
            'tax_rate.min' => 'Thuế suất VAT phải từ 0% đến 100%.',
            'tax_rate.max' => 'Thuế suất VAT phải từ 0% đến 100%.',
            'tax_rate.decimal' => 'Thuế suất VAT có tối đa 2 chữ số thập phân.',
        ]);

        try {
            DB::beginTransaction();

            $purchaseOrder = PurchaseOrder::whereKey($id)->lockForUpdate()->firstOrFail();
            if (!in_array($purchaseOrder->status, ['draft', 'rejected'], true)) {
                DB::rollBack();
                return redirect()->route('purchase-orders.index')->with('error', 'Đơn hàng này đã được gửi duyệt hoặc xử lý, không thể chỉnh sửa.');
            }

            $subtotal = 0;
            foreach ($request->items as $item) {
                $subtotal += $item['quantity'] * $item['unit_price'];
            }

            $subtotal = round($subtotal, 2);
            $taxAmount = round($subtotal * (float) $request->tax_rate / 100, 2);

            $purchaseOrder->update([
                'po_number' => trim($request->po_number),
                'supplier_id' => $request->supplier_id,
                'order_date' => $request->order_date,
                'expected_delivery_date' => $request->expected_delivery_date,
                'subtotal' => $subtotal,
                'tax_rate' => $request->tax_rate,
                'tax_amount' => $taxAmount,
                'grand_total' => $subtotal + $taxAmount,
                'notes' => $request->notes,
            ]);

            // Xóa các chi tiết cũ và tạo lại danh sách mới
            $purchaseOrder->items()->delete();

            foreach ($request->items as $item) {
                PurchaseOrderItem::create([
                    'purchase_order_id' => $purchaseOrder->id,
                    ...PurchaseOrderItem::catalogColumns($item['item_type'], (int) $item['item_id']),
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'] ?? 'Kg',
                    'unit_price' => $item['unit_price'],
                    'total_price' => $item['quantity'] * $item['unit_price'],
                ]);
            }

            DB::commit();

            return redirect()->route('purchase-orders.show', $purchaseOrder->id)->with('success', 'Cập nhật đơn mua hàng thành công!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Lỗi hệ thống: ' . $e->getMessage()])->withInput();
        }
    }

    // 8. Chức năng Gửi duyệt đơn hàng (Chuyển từ draft/rejected sang pending)
    public function submit($id)
    {
        if (! $this->checkSalesOrItPermission()) {
            return back()->with('error', 'Bạn không có quyền gửi duyệt đơn mua. Chỉ Kinh doanh và IT được thực hiện.');
        }

        try {
            $purchaseOrder = PurchaseOrder::findOrFail($id);

            if (!in_array($purchaseOrder->status, ['draft', 'rejected'])) {
                return back()->with('error', 'Đơn hàng không ở trạng thái có thể gửi duyệt.');
            }

            $purchaseOrder->update([
                'status' => 'pending',
                'rejection_reason' => null,
                'rejected_at' => null,
                'rejected_by' => null,
            ]);

            return back()->with('success', 'Đã gửi đơn mua dược liệu tới bộ phận Kinh doanh.');

        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Không thể gửi duyệt đơn hàng: ' . $e->getMessage()]);
        }
    }

    // Alias để tương thích nếu route cũ gọi submitForApproval
    public function submitForApproval($id)
    {
        return $this->submit($id);
    }

    // 9. Giám đốc Kinh doanh phê duyệt (Pending -> Approved)
    public function approve($id)
    {
        abort_unless(auth()->user()->canApprovePurchaseOrder(), 403);

        try {
            $purchaseOrder = PurchaseOrder::findOrFail($id);

            if ($purchaseOrder->status !== 'pending') {
                return back()->with('error', 'Đơn hàng này không ở trạng thái chờ duyệt.');
            }

            $purchaseOrder->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => auth()->id(),
                'rejection_reason' => null,
                'rejected_at' => null,
                'rejected_by' => null,
            ]);

            return back()->with('success', 'Đã phê duyệt đơn hàng thành công.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Lỗi phê duyệt: ' . $e->getMessage()]);
        }
    }

    // 10. Giám đốc Kinh doanh từ chối (Pending -> Rejected)
    public function reject(Request $request, $id)
    {
        $request->validate(['rejection_reason' => 'required|string|max:500']);
        abort_unless(auth()->user()->canApprovePurchaseOrder(), 403);

        try {
            $purchaseOrder = PurchaseOrder::findOrFail($id);

            if ($purchaseOrder->status !== 'pending') {
                return back()->with('error', 'Đơn hàng này không ở trạng thái chờ duyệt.');
            }

            $purchaseOrder->update([
                'status' => 'rejected',
                'rejection_reason' => $request->rejection_reason,
                'rejected_at' => now(),
                'rejected_by' => auth()->id(),
                'approved_at' => null,
                'approved_by' => null,
            ]);

            return back()->with('success', 'Đã từ chối đơn hàng.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Lỗi từ chối đơn hàng: ' . $e->getMessage()]);
        }
    }

    public function resolveQualityIssue(Request $request, PurchaseOrder $purchaseOrder, MaterialLot $materialLot)
    {
        abort_unless($this->checkSalesOrItPermission(), 403);
        $data = $request->validate(['decision' => ['required', 'in:close,replace']]);

        try {
            DB::transaction(function () use ($purchaseOrder, $materialLot, $data) {
                $order = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
                $lot = MaterialLot::whereKey($materialLot->id)
                    ->whereHas('purchaseOrderItem', fn ($query) => $query->where('purchase_order_id', $order->id))
                    ->lockForUpdate()->firstOrFail();
                if ($lot->status !== 'pending_purchase_decision') {
                    throw new DomainException('Lô không còn chờ Kinh doanh quyết định.');
                }
                $passedQuantity = (float) $lot->qc_passed_quantity;
                if ($data['decision'] === 'replace' && $passedQuantity > 0) {
                    $failureStage = $lot->qc_failure_stage;
                    if (! in_array($failureStage, ['sensory_inspection', 'laboratory_inspection'], true)) {
                        throw new DomainException('Lô thuộc luồng QC cũ đã ngừng; không thể tiếp tục xử lý phần đạt.');
                    }
                    $passed = $lot->replicate();
                    $passed->parent_lot_id = $lot->id;
                    $passed->quantity = $passedQuantity;
                    $passed->qc_passed_quantity = null;
                    $passed->qc_failure_stage = null;
                    $passed->qc_note = 'Phần QC đạt được Kinh doanh đồng ý tiếp nhận.';
                    $passed->status = match ($failureStage) {
                        'sensory_inspection' => 'pending_lab_inspection',
                        'laboratory_inspection' => 'qc_passed_pending_receipt',
                    };
                    $passed->save();
                    $inspectionStages = match ($failureStage) {
                        'sensory_inspection' => ['passed_part_sensory'],
                        'laboratory_inspection' => ['sensory_inspection', 'passed_part_laboratory'],
                    };
                    foreach ($lot->inspections()->whereIn('inspection_stage', $inspectionStages)->get() as $inspection) {
                        $copy = $inspection->replicate();
                        $copy->material_lot_id = $passed->id;
                        $copy->inspection_stage = match ($inspection->inspection_stage) {
                            'passed_part_sensory' => 'sensory_inspection',
                            'passed_part_laboratory' => 'laboratory_inspection',
                            default => $inspection->inspection_stage,
                        };
                        $copy->save();
                    }
                    $lot->quantity = (float) $lot->quantity - $passedQuantity;
                }
                $lot->update([
                    'quantity' => $lot->quantity,
                    'qc_passed_quantity' => 0,
                    'status' => 'pending_supplier_return',
                    'return_resolution' => $data['decision'],
                    'return_decided_by' => auth()->id(),
                    'return_decided_at' => now(),
                ]);
                app(PurchaseOrderWorkflow::class)->sync($order);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $data['decision'] === 'close'
            ? 'Đã chuyển toàn bộ lô sang Kho chờ trả NCC.'
            : 'Phần đạt tiếp tục quy trình nhập kho; phần không đạt chuyển Kho chờ trả và NCC giao bổ sung.');
    }

    // 12. Xóa đơn nháp hoặc bị từ chối; IT/Admin được xử lý các trạng thái khác trừ completed.
    public function destroy($id)
    {
        try {
            $purchaseOrder = PurchaseOrder::findOrFail($id);

            if ($purchaseOrder->status === 'completed') {
                return back()->with('error', 'Không thể xóa đơn mua hàng đã hoàn thành.');
            }

            $isItOrAdmin = $this->isItOrAdminPermission();
            $canDeleteEditableOrder = in_array($purchaseOrder->status, ['draft', 'rejected'], true)
                && $this->checkSalesOrItPermission();
            if (! $canDeleteEditableOrder && ! $isItOrAdmin) {
                return back()->with('error', 'Đơn mua đã duyệt, chỉ IT/Admin mới được xóa.');
            }

            $purchaseOrder->items()->delete();
            $purchaseOrder->delete();

            return redirect()->route('purchase-orders.index')->with('success', 'Đã xóa đơn mua hàng thành công!');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Không thể xóa đơn hàng: ' . $e->getMessage()]);
        }
    }

    public function print(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'items.product']);

        return view('orders.print', ['document' => $purchaseOrder, 'isPurchase' => true]);
    }

    // 13. Xem chi tiết đơn mua hàng (Đã tối ưu thêm relation goodsReceipts để thống kê kho/QC)
    public function show($id)
    {
        $purchaseOrder = PurchaseOrder::with([
            'supplier', 
            'user', 
            'items.product',
            'items.rawMaterial',
            'items.ingredient',
            'items.accessory', 
            'items.excipient',
            'items.packagingMaterial',
            'items.materialLots.supplierReturns',
            'items.materialLots.stockReceipt',
            'items.materialMovements',
            'items.goodsReceiptItems',
            'goodsReceipts.items'
        ])->findOrFail($id);

        $materialReceipts = MaterialReceipt::where('purchase_order_id', $purchaseOrder->id)->latest('received_at')->get();
        $stockReceiptLots = $purchaseOrder->items->flatMap->materialLots
            ->filter(fn ($lot) => $lot->status === 'active' && ($lot->material_stock_receipt_id || $lot->stock_receipt_code))
            ->unique(fn ($lot) => $lot->material_stock_receipt_id ? 'group-'.$lot->material_stock_receipt_id : 'lot-'.$lot->id)
            ->sortByDesc('stock_received_at');
        $returnOrders = SupplierReturnOrder::with('materialLot')
            ->where(function ($query) use ($purchaseOrder) {
                $query->where('purchase_order_id', $purchaseOrder->id)
                    ->orWhere(function ($legacy) use ($purchaseOrder) {
                        $legacy->whereNull('purchase_order_id')->whereIn('purchase_order_item_id', $purchaseOrder->items->modelKeys());
                    });
            })->latest('id')->get();

        $canManageLockedPurchaseOrders = $this->isItOrAdminPermission();

        $workflowState = app(\App\Services\PurchaseOrderWorkflow::class)->snapshot($purchaseOrder);

        return view('purchase-orders.show', compact('purchaseOrder', 'canManageLockedPurchaseOrders', 'workflowState', 'materialReceipts', 'stockReceiptLots', 'returnOrders'));
    }
}

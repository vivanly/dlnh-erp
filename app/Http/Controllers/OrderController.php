<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Customer;
use App\Models\Ppcb;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionMonthlyPlan;
use App\Models\ProductionMakeupPlan;
use App\Models\RawMaterial;
use App\Models\SalesOrderChangeRequest;
use App\Models\SalesOrderLotAllocation;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private function isItOrAdmin($user): bool
    {
        return $user && (
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Order::with('customer', 'items.lotAllocations')->latest();

        $query = Order::with(['customer', 'items.lotAllocations', 'productionOrders', 'salesApprover'])->latest();
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('order_code', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($sub) use ($search) {
                        $sub->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('items.lotAllocations.supplierBatch', function ($sub) use ($search) {
                        $sub->where('batch_number', 'like', "%{$search}%");
                    })
                    ->orWhereHas('items.lotAllocations.finishedBatch', function ($sub) use ($search) {
                        $sub->where('batch_number', 'like', "%{$search}%");
                    });
            });
        }

        // Lọc theo trạng thái
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('order_type') && in_array($request->input('order_type'), Order::TYPE_CODES, true)) {
            $query->where('order_type', $request->input('order_type'));
        }

        $orders = $query->paginate($this->perPage($request))->withQueryString();

        $canManageLockedOrders = $this->isItOrAdmin(auth()->user());
        $user = auth()->user();
        $canManageOrderDrafts = $user && (
            (method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment()) ||
            $this->isItOrAdmin($user)
        );
        $canSubmitOrders = $user && $user->canSubmitOrders();

        return view('orders.index', compact('orders', 'canManageLockedOrders', 'canManageOrderDrafts', 'canSubmitOrders'));
    }

    private function canApproveSalesOrder($user): bool
    {
        return $user && $user->canApproveSalesOrder();
    }

    private function salesApproverOptions(): array
    {
        $users = User::with('department')
            ->where(function ($query) {
                $query->whereIn('role', ['sales_director', 'bidding_director'])
                    ->orWhereHas('department', fn ($departmentQuery) => $departmentQuery->whereIn('code', ['KINH-DOANH', 'THAU']));
            })
            ->orderBy('id')
            ->get();

        return [
            'business' => $users->first(fn (User $user) => $this->salesChannelForApprover($user) === 'business'),
            'tender' => $users->first(fn (User $user) => $this->salesChannelForApprover($user) === 'tender'),
        ];
    }

    private function salesChannelForApprover(User $user): ?string
    {
        if ($user->isITDepartment()) {
            return null;
        }
        if ($user->isBiddingDirector()) {
            return 'tender';
        }
        if ($user->isSalesDirector()) {
            return 'business';
        }

        return null;
    }

    private function resolveSalesApprover(array $validated): array
    {
        $approver = User::with('department')->findOrFail((int) $validated['sales_approver_id']);
        $channel = $this->salesChannelForApprover($approver);
        if ($channel === null) {
            throw ValidationException::withMessages([
                'sales_approver_id' => 'Chọn Giám đốc Điều hành hoặc Giám đốc Chuyên môn làm người duyệt.',
            ]);
        }

        return [$approver, $channel];
    }

    private function canActOnSalesOrder(Order $order, $user): bool
    {
        return $this->canApproveSalesOrder($user)
            && ($this->isItOrAdmin($user)
                || $order->sales_approver_id === null
                || (int) $order->sales_approver_id === (int) $user->id);
    }

    private function canActOnSalesOrderChange(Order $order, $user): bool
    {
        return $user && (
            (int) $order->sales_approver_id === (int) $user->id
            || ($this->canApproveSalesOrder($user)
                && ($this->isItOrAdmin($user) || $order->sales_approver_id === null))
        );
    }

    public function salesApprovalQueue(Request $request)
    {
        $orders = Order::with(['customer', 'items.product.ppcb', 'items.rawMaterial', 'items.ppcb', 'salesApprover'])
            ->where('status', 'pending_sales_approval')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('order_type') && in_array($request->input('order_type'), Order::TYPE_CODES, true), function ($query) use ($request) {
                $query->where('order_type', $request->input('order_type'));
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        $canApproveSalesOrders = $this->canApproveSalesOrder(auth()->user());

        return view('orders.sales-approval-queue', compact('orders', 'canApproveSalesOrders'));
    }

    public function approveSalesOrder(Order $order)
    {
        abort_unless($this->canActOnSalesOrder($order, auth()->user()), 403);

        try {
            DB::transaction(function () use ($order) {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                abort_unless($this->canActOnSalesOrder($lockedOrder, auth()->user()), 403);
                if ($lockedOrder->status !== 'pending_sales_approval') {
                    throw new DomainException('Đơn hàng không còn chờ người duyệt được chọn.');
                }
                if ($lockedOrder->items()->count() === 0) {
                    throw new DomainException('Không thể duyệt đơn hàng chưa có dòng sản phẩm.');
                }
                if ($lockedOrder->isMixOrder()) {
                    foreach ($lockedOrder->items()->with('product')->get() as $item) {
                        if (! in_array($item->line_type, ['DLT', 'DLSC', 'VTCT', 'TPCN'], true)
                            || ($item->line_type === 'DLT' && (! $item->raw_material_id || $item->product_id || $item->ppcb_id))
                            || ($item->line_type !== 'DLT' && (! $item->product || $item->raw_material_id || $item->require_label_printing
                                || Product::classificationCode((string) $item->product->classification) !== $item->line_type))) {
                            throw new DomainException('Loại hàng hoặc thông tin dòng MIX không còn hợp lệ.');
                        }
                    }
                }

                $onlyRawMix = $lockedOrder->isMixOrder()
                    && ! $lockedOrder->items()->where(fn ($query) => $query->whereNull('line_type')->orWhere('line_type', '!=', 'DLT'))->exists();
                $lockedOrder->update([
                    'status' => $lockedOrder->order_type === 'DLT' ? 'pending_material_issue' : ($onlyRawMix ? 'ready_to_ship' : 'pending_warehouse_check'),
                    'sales_approved_at' => now(),
                    'sales_approved_by' => auth()->id(),
                    'sales_rejection_reason' => null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $order->order_type === 'DLT'
            ? 'Đã duyệt đơn dược liệu thô; đơn được chuyển sang Kho xuất hàng.'
            : ($order->isMixOrder()
                ? 'Đã duyệt đơn MIX; các dòng được chuyển tới công đoạn tương ứng.'
                : 'Đã duyệt '.$order->sales_channel_label.'; đơn được chuyển sang Kho xác nhận tồn.'));
    }

    public function submitSalesOrder(Order $order)
    {
        $user = auth()->user();
        if (! $user || ! $user->canSubmitOrders()) {
            return back()->with('error', 'Bạn không có quyền gửi duyệt đơn bán. Chỉ Kinh doanh và IT được thực hiện.');
        }

        try {
            DB::transaction(function () use ($order) {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! in_array($lockedOrder->status, ['draft', 'sales_rejected'], true)) {
                    throw new DomainException('Chỉ đơn nháp hoặc đơn bị từ chối mới có thể gửi duyệt.');
                }
                if (! $lockedOrder->items()->exists()) {
                    throw new DomainException('Không thể gửi duyệt đơn hàng chưa có sản phẩm.');
                }

                $lockedOrder->update([
                    'status' => 'pending_sales_approval',
                    'sales_rejection_reason' => null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $order->loadMissing('salesApprover');

        return back()->with('success', $order->salesApprover
            ? 'Đã gửi '.$order->sales_channel_label.' cho '.$order->salesApprover->name.' duyệt.'
            : 'Đã gửi đơn hàng cho người duyệt.');
    }

    public function rejectSalesOrder(Request $request, Order $order)
    {
        abort_unless($this->canActOnSalesOrder($order, auth()->user()), 403);
        $validated = $request->validate(['reason' => 'required|string|max:1000']);

        try {
            DB::transaction(function () use ($order, $validated) {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                abort_unless($this->canActOnSalesOrder($lockedOrder, auth()->user()), 403);
                if ($lockedOrder->status !== 'pending_sales_approval') {
                    throw new DomainException('Đơn hàng không còn chờ người duyệt được chọn.');
                }

                $lockedOrder->update([
                    'status' => 'sales_rejected',
                    'sales_rejection_reason' => trim($validated['reason']),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã từ chối đơn bán và lưu lý do.');
    }

    private function canRequestSalesOrderChange(Order $order, $user): bool
    {
        return $user
            && $order->sales_approved_at !== null
            && $order->status !== 'cancelled'
            && $order->status !== 'completed'
            && (method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment()
                || $this->isItOrAdmin($user));
    }

    private function salesOrderChangeSnapshot(Order $order): array
    {
        $order->loadMissing(['customer', 'items.product', 'items.rawMaterial', 'items.ppcb']);

        return [
            'header' => [
                'customer_id' => $order->customer_id,
                'order_type' => $order->order_type,
                'order_date' => $order->order_date,
                'delivery_date' => $order->delivery_date,
                'province_city' => $order->province_city,
                'contact_person' => $order->contact_person,
                'notes' => $order->notes,
                'status' => $order->status,
            ],
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'raw_material_id' => $item->raw_material_id,
                'quantity' => (float) $item->quantity,
                'packaging_spec' => $item->packaging_spec,
                'finished_quantity' => (float) $item->finished_quantity,
                'ppcb_id' => $item->ppcb_id,
                'notes' => $item->notes,
            ])->values()->all(),
        ];
    }

    public function requestSalesOrderChange(Request $request, Order $order)
    {
        $user = auth()->user();
        abort_unless($this->canRequestSalesOrderChange($order, $user), 403);

        $validated = $request->validate([
            'request_type' => ['required', 'in:adjust,cancel'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'delivery_date' => ['nullable', 'required_if:request_type,adjust', 'date'],
            'province_city' => ['nullable', 'required_if:request_type,adjust', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['required', 'numeric', 'min:0.01'],
            'packaging_specs' => ['nullable', 'array'],
            'packaging_specs.*' => ['nullable', 'numeric', 'min:0'],
            'finished_quantities' => ['nullable', 'array'],
            'finished_quantities.*' => ['nullable', 'numeric', 'min:0'],
            'item_notes' => ['nullable', 'array'],
            'item_notes.*' => ['nullable', 'string', 'max:500'],
            'removed_items' => ['nullable', 'array'],
            'removed_items.*' => ['required', 'integer', 'exists:order_items,id'],
            'new_items' => ['nullable', 'array'],
            'new_items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'new_items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'new_items.*.packaging_spec' => ['nullable', 'numeric', 'min:0'],
            'new_items.*.finished_quantity' => ['nullable', 'numeric', 'min:0'],
            'new_items.*.ppcb_id' => ['nullable', 'integer', 'exists:ppcb,id'],
            'new_items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($order->changeRequests()->where('status', 'pending')->exists()) {
            return back()->with('error', 'Đơn này đang có yêu cầu điều chỉnh/hủy chờ duyệt.');
        }

        $advancedStatuses = [
            'processing',
            'ready_to_ship',
            'completed',
            'cancelled',
            'waiting_finished_goods_receipt',
        ];
        if (in_array($order->status, $advancedStatuses, true)) {
            return back()->with('error', 'Đơn đã vào giai đoạn sản xuất/giao hàng hoặc đã kết thúc, không thể điều chỉnh bằng luồng này.');
        }

        if ($validated['request_type'] === 'adjust'
            && $order->isMixOrder()) {
            return back()->with('error', 'Chưa thể điều chỉnh đơn MIX đã duyệt bằng chức năng này.');
        }
        if ($validated['request_type'] === 'adjust'
            && $order->items()->whereHas('lotAllocations', fn ($query) => $query->where('status', 'reserved'))->exists()) {
            return back()->with('error', 'Đơn đã giữ lô/kho. Hãy giải phóng hàng giữ trước khi điều chỉnh số lượng.');
        }
        $original = $this->salesOrderChangeSnapshot($order);
        $proposed = null;
        if ($validated['request_type'] === 'adjust') {
            $proposed = $original;
            $proposed['header']['delivery_date'] = $validated['delivery_date'];
            $proposed['header']['province_city'] = $validated['province_city'];
            $proposed['header']['contact_person'] = $validated['contact_person'] ?? null;
            $proposed['header']['notes'] = $validated['notes'] ?? null;
            $removedIds = array_map('intval', $validated['removed_items'] ?? []);
            $validExistingIds = $original['items'] ? array_map(fn ($item) => (int) $item['id'], $original['items']) : [];
            if (array_diff($removedIds, $validExistingIds)) {
                return back()->with('error', 'Danh sách dòng sản phẩm xóa không thuộc đơn này.');
            }
            foreach ($proposed['items'] as &$item) {
                $itemId = (string) $item['id'];
                if (in_array((int) $itemId, $removedIds, true)) {
                    $item['_removed'] = true;
                    continue;
                }
                if (array_key_exists($itemId, $validated['quantities'] ?? [])) {
                    $item['quantity'] = (float) $validated['quantities'][$itemId];
                }
                if (array_key_exists($itemId, $validated['packaging_specs'] ?? [])) {
                    $item['packaging_spec'] = $validated['packaging_specs'][$itemId] === null
                        ? null
                        : (float) $validated['packaging_specs'][$itemId];
                }
                if (array_key_exists($itemId, $validated['finished_quantities'] ?? [])) {
                    $item['finished_quantity'] = $validated['finished_quantities'][$itemId] === null
                        ? null
                        : (float) $validated['finished_quantities'][$itemId];
                }
                if (array_key_exists($itemId, $validated['item_notes'] ?? [])) {
                    $item['notes'] = $validated['item_notes'][$itemId] ?: null;
                }
            }
            unset($item);
            $proposed['items'] = array_values(array_filter(
                $proposed['items'],
                fn (array $item) => empty($item['_removed']),
            ));
            foreach ($validated['new_items'] ?? [] as $newItem) {
                $proposed['items'][] = [
                    'id' => null,
                    'product_id' => (int) $newItem['product_id'],
                    'raw_material_id' => null,
                    'quantity' => (float) $newItem['quantity'],
                    'packaging_spec' => isset($newItem['packaging_spec']) ? (float) $newItem['packaging_spec'] : null,
                    'finished_quantity' => isset($newItem['finished_quantity']) ? (float) $newItem['finished_quantity'] : null,
                    'ppcb_id' => isset($newItem['ppcb_id']) ? (int) $newItem['ppcb_id'] : null,
                    'notes' => $newItem['notes'] ?? null,
                ];
            }
        }

        SalesOrderChangeRequest::create([
            'order_id' => $order->id,
            'change_code' => 'SOC-'.now()->format('YmdHis').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
            'request_type' => $validated['request_type'],
            'status' => 'pending',
            'reason' => trim($validated['reason']),
            'original_snapshot' => $original,
            'proposed_snapshot' => $proposed,
            'requested_by' => $user->id,
        ]);

        return back()->with('success', 'Đã gửi yêu cầu điều chỉnh/hủy đơn bán chờ duyệt.');
    }

    public function approveSalesOrderChange(SalesOrderChangeRequest $changeRequest)
    {
        $user = auth()->user();

        try {
            DB::transaction(function () use ($changeRequest, $user) {
                $request = SalesOrderChangeRequest::whereKey($changeRequest->id)->lockForUpdate()->firstOrFail();
                if ($request->status !== 'pending') {
                    throw new DomainException('Yêu cầu điều chỉnh/hủy không còn chờ duyệt.');
                }

                $order = Order::with('items.lotAllocations')->whereKey($request->order_id)->lockForUpdate()->firstOrFail();
                abort_unless($this->canActOnSalesOrderChange($order, $user), 403);
                abort_unless($order->sales_approved_at !== null, 403);

                $blockedStatuses = [
                    'processing',
                    'ready_to_ship',
                    'completed',
                    'cancelled',
                    'waiting_finished_goods_receipt',
                ];
                if (in_array($order->status, $blockedStatuses, true)) {
                    throw new DomainException('Đơn đã vào giai đoạn không thể điều chỉnh/hủy bằng luồng này.');
                }

                if ($request->request_type === 'cancel') {
                    $order->loadMissing(['items.makeupPlanDemands.line.plan', 'items.makeupPlanDemands.line.productionOrder']);
                    $lineIdsToCheck = [];
                    foreach ($order->items as $item) {
                        foreach ($item->makeupPlanDemands as $demand) {
                            $line = $demand->line;
                            if ($line && $line->productionOrder()->exists()) {
                                $productionOrder = $line->productionOrder;
                                if ($productionOrder->materials_issued_at
                                    || $productionOrder->production_started_at
                                    || $productionOrder->status === 'processing'
                                    || $productionOrder->finishedBatches()->exists()) {
                                    throw new DomainException('Lệnh sản xuất đã bắt đầu hoặc đã phát sinh thành phẩm; không thể hủy đơn bằng luồng này.');
                                }
                            }
                            $lineIdsToCheck[] = $demand->production_makeup_plan_line_id;
                            if ($line) {
                                $line->update([
                                    'planned_quantity' => max(
                                        0,
                                        (float) $line->planned_quantity - (float) $demand->planned_quantity
                                    ),
                                ]);
                            }
                            $demand->delete();
                        }
                    }

                    foreach (array_unique($lineIdsToCheck) as $lineId) {
                        $line = \App\Models\ProductionMakeupPlanLine::with('plan')->find($lineId);
                        if (! $line) {
                            continue;
                        }
                        if ($line->productionOrder()->exists()) {
                            throw new DomainException('Dòng kế hoạch sản xuất đã mở lệnh; không thể hủy đơn.');
                        }
                        if (! $line->demands()->exists()) {
                            $plan = $line->plan;
                            $productionOrder = $line->productionOrder;
                            if ($productionOrder) {
                                if ($productionOrder->materials_issued_at
                                    || $productionOrder->production_started_at
                                    || $productionOrder->status === 'processing'
                                    || $productionOrder->finishedBatches()->exists()) {
                                    throw new DomainException('Lệnh tham chiếu nhu cầu đã bắt đầu hoặc đã nhập thành phẩm; không thể hủy đơn.');
                                }
                                $productionOrder->delete();
                            }
                            $line->delete();
                            if ($plan && ! $plan->lines()->exists()) {
                                $plan->delete();
                            }
                        }
                    }

                    SalesOrderLotAllocation::whereIn('order_item_id', $order->items()->pluck('id'))
                        ->where('status', 'reserved')
                        ->update(['status' => 'cancelled']);
                    $order->update([
                        'status' => 'cancelled',
                        'warehouse_confirmed_at' => null,
                        'warehouse_stock_checked_at' => null,
                        'warehouse_stock_checked_by' => null,
                        'qa_confirmed_at' => null,
                    ]);
                } else {
                    if ($order->isMixOrder()) {
                        throw new DomainException('Chưa thể điều chỉnh đơn MIX đã duyệt bằng chức năng này.');
                    }
                    if ($order->items()->whereHas('lotAllocations', fn ($query) => $query->where('status', 'reserved'))->exists()) {
                        throw new DomainException('Đơn đã giữ lô/kho. Hãy giải phóng hàng giữ trước khi điều chỉnh số lượng.');
                    }
                    $proposed = $request->proposed_snapshot;
                    if (! is_array($proposed) || ! isset($proposed['header'], $proposed['items'])) {
                        throw new DomainException('Yêu cầu điều chỉnh không có dữ liệu thay đổi hợp lệ.');
                    }
                    $order->update([
                        'delivery_date' => $proposed['header']['delivery_date'] ?? $order->delivery_date,
                        'province_city' => $proposed['header']['province_city'] ?? $order->province_city,
                        'contact_person' => $proposed['header']['contact_person'] ?? null,
                        'notes' => $proposed['header']['notes'] ?? null,
                        'warehouse_confirmed_at' => null,
                        'warehouse_stock_checked_at' => null,
                        'warehouse_stock_checked_by' => null,
                        'qa_confirmed_at' => null,
                    ]);
                    $proposedExistingIds = collect($proposed['items'])
                        ->pluck('id')
                        ->filter()
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $originalSnapshotIds = collect($request->original_snapshot['items'] ?? [])
                        ->pluck('id')
                        ->filter()
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    foreach (array_diff($originalSnapshotIds, $proposedExistingIds) as $removedItemId) {
                        $removedItem = $order->items()->whereKey($removedItemId)->first();
                        if (! $removedItem) {
                            continue;
                        }
                        if ($removedItem->labelPrints()->exists()) {
                            throw new DomainException('Không thể xóa dòng đã có lịch sử in nhãn.');
                        }
                        if ($removedItem->lotAllocations()->where('status', 'reserved')->exists()) {
                            throw new DomainException('Không thể xóa dòng đã giữ lô/kho.');
                        }
                        $lineIdsToCheck = [];
                        foreach ($removedItem->makeupPlanDemands()->with('line.plan', 'line.productionOrder')->lockForUpdate()->get() as $demand) {
                            $line = $demand->line;
                            if ($line) {
                                if ($line->productionOrder && ($line->productionOrder->materials_issued_at
                                    || $line->productionOrder->production_started_at
                                    || $line->productionOrder->finishedBatches()->exists())) {
                                    throw new DomainException('Dòng sản phẩm đã vào kế hoạch/lệnh đã phát hành; không thể xóa bằng luồng này.');
                                }
                                $line->update([
                                    'planned_quantity' => max(0, (float) $line->planned_quantity - (float) $demand->planned_quantity),
                                ]);
                                $lineIdsToCheck[] = $line->id;
                            }
                            $demand->delete();
                        }
                        foreach (array_unique($lineIdsToCheck) as $lineId) {
                            $line = \App\Models\ProductionMakeupPlanLine::with('plan', 'productionOrder')->find($lineId);
                            if (! $line || $line->demands()->exists()) {
                                continue;
                            }
                            $productionOrder = $line->productionOrder;
                            if ($productionOrder) {
                                $productionOrder->delete();
                            }
                            $plan = $line->plan;
                            $line->delete();
                            if ($plan && ! $plan->lines()->exists()) {
                                $plan->delete();
                            }
                        }
                        $removedItem->delete();
                    }

                    foreach ($proposed['items'] as $proposedItem) {
                        $item = ! empty($proposedItem['id'])
                            ? $order->items()->whereKey($proposedItem['id'])->first()
                            : null;
                        $payload = [
                            'quantity' => (float) $proposedItem['quantity'],
                            'packaging_spec' => $proposedItem['packaging_spec'] ?? null,
                            'finished_quantity' => $proposedItem['finished_quantity'] ?? null,
                            'ppcb_id' => $proposedItem['ppcb_id'] ?? null,
                            'notes' => $proposedItem['notes'] ?? null,
                        ];
                        if (! $item && empty($proposedItem['id'])) {
                            $order->items()->create([
                                'product_id' => (int) $proposedItem['product_id'],
                                ...$payload,
                            ]);
                            continue;
                        }
                        if ($item) {
                            $oldQuantity = (float) $item->quantity;
                            $newQuantity = (float) $proposedItem['quantity'];
                            $quantityDelta = $newQuantity - $oldQuantity;
                            $item->update($payload);

                            if (abs($quantityDelta) > 0.0001) {
                                $lineIdsToCheck = [];
                                foreach ($item->makeupPlanDemands()->with('line')->lockForUpdate()->get() as $demand) {
                                    $line = $demand->line;
                                    if ($line && $line->productionOrder()->exists()) {
                                        $productionOrder = $line->productionOrder;
                                        if ($productionOrder->materials_issued_at
                                            || $productionOrder->production_started_at
                                            || $productionOrder->status === 'processing'
                                            || $productionOrder->finishedBatches()->exists()) {
                                            throw new DomainException('Lệnh đã bắt đầu hoặc đã phát sinh thành phẩm; không thể điều chỉnh lượng đơn bằng luồng này.');
                                        }
                                    }
                                    $oldDemand = (float) $demand->planned_quantity;
                                    $newDemand = max(0, $oldDemand + $quantityDelta);
                                    $lineIdsToCheck[] = $demand->production_makeup_plan_line_id;

                                    if ($line) {
                                        $line->update([
                                            'planned_quantity' => max(0, (float) $line->planned_quantity + ($newDemand - $oldDemand)),
                                        ]);
                                    }
                                    if ($newDemand <= 0.0001) {
                                        $demand->delete();
                                    } else {
                                        $demand->update([
                                            'planned_quantity' => $newDemand,
                                            'allocated_quantity' => min((float) $demand->allocated_quantity, $newDemand),
                                        ]);
                                    }
                                }

                                foreach (array_unique($lineIdsToCheck) as $lineId) {
                                    $line = \App\Models\ProductionMakeupPlanLine::with('plan')->find($lineId);
                                    if (! $line) {
                                        continue;
                                    }
                                    if (! $line->demands()->exists()) {
                                        $plan = $line->plan;
                                        $productionOrder = $line->productionOrder;
                                        if ($productionOrder) {
                                            if ($productionOrder->materials_issued_at
                                                || $productionOrder->production_started_at
                                                || $productionOrder->status === 'processing'
                                                || $productionOrder->finishedBatches()->exists()) {
                                                throw new DomainException('Lệnh đã bắt đầu hoặc đã phát sinh thành phẩm; không thể điều chỉnh lượng.');
                                            }
                                            $productionOrder->delete();
                                        }
                                        $line->delete();
                                        if ($plan && ! $plan->lines()->exists()) {
                                            $plan->delete();
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                $request->update([
                    'status' => 'approved',
                    'approved_by' => $user->id,
                    'approved_at' => now(),
                    'rejection_reason' => null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã duyệt yêu cầu điều chỉnh/hủy đơn bán.');
    }

    public function rejectSalesOrderChange(Request $request, SalesOrderChangeRequest $changeRequest)
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $user = auth()->user();

        try {
            DB::transaction(function () use ($changeRequest, $validated, $user) {
                $change = SalesOrderChangeRequest::whereKey($changeRequest->id)->lockForUpdate()->firstOrFail();
                if ($change->status !== 'pending') {
                    throw new DomainException('Yêu cầu điều chỉnh/hủy không còn chờ duyệt.');
                }
                $order = Order::whereKey($change->order_id)->lockForUpdate()->firstOrFail();
                abort_unless($this->canActOnSalesOrderChange($order, $user), 403);
                $change->update([
                    'status' => 'rejected',
                    'approved_by' => $user->id,
                    'rejected_at' => now(),
                    'rejection_reason' => trim($validated['rejection_reason']),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã từ chối yêu cầu điều chỉnh/hủy.');
    }

    public function productionPlanningHistory(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'string', 'max:50'],
            'plan_type' => ['nullable', 'in:makeup,monthly'],
        ]);
        $month = $validated['month'] ?? null;
        $status = $validated['status'] ?? null;
        $planType = $validated['plan_type'] ?? null;
        $start = $month ? Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay() : null;

        $monthlyPlans = $planType !== 'makeup' ? ProductionMonthlyPlan::with(['lines.product.ppcb', 'lines.ppcb'])
            ->when($start, fn ($query) => $query->whereDate('plan_month', $start->toDateString()))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('plan_month')
            ->paginate(20, ['*'], 'monthly_page')
            ->withQueryString() : null;

        $makeupPlans = $planType !== 'monthly' ? ProductionMakeupPlan::with(['lines.product', 'lines.ppcb', 'lines.demands.orderItem.order'])
            ->when($start, fn ($query) => $query->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20, ['*'], 'makeup_page')
            ->withQueryString() : null;

        return view('production-planning.history', compact('monthlyPlans', 'makeupPlans', 'month', 'status', 'planType'));
    }

    private function canApproveProductionPlan($user): bool
    {
        return $user && $user->canApproveProductionPlan();
    }

    public function productionApprovalQueue(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $orders = Order::with(['customer', 'items.product', 'productionOrders.product', 'productionOrders.materials.product'])
            ->where('status', 'pending_production_approval')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        $canApproveProductionPlan = $this->canApproveProductionPlan(auth()->user());
        $returnReworkOrders = ProductionOrder::with(['order.customer', 'orderItem.product'])
            ->where('status', 'pending_director_approval')
            ->whereHas('reworkReturnItems')
            ->latest()
            ->get();

        return view('production-planning.approval-queue', compact('orders', 'canApproveProductionPlan', 'returnReworkOrders'));
    }

    public function approveCustomerReturnRework(ProductionOrder $productionOrder)
    {
        abort_unless($this->canApproveProductionPlan(auth()->user()), 403);

        try {
            DB::transaction(function () use ($productionOrder) {
                $locked = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'pending_director_approval' || ! str_starts_with($locked->production_code, 'MO-RETURN-')) {
                    throw new DomainException('Lệnh tái sản xuất hàng trả không còn chờ Kế hoạch duyệt.');
                }
                $locked->update(['status' => 'released']);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã duyệt lệnh tái sản xuất hàng khách trả; đơn bán ban đầu vẫn giữ nguyên trạng thái đã giao/đã khóa.');
    }

    public function approveProductionPlan(Order $order)
    {
        abort_unless($this->canApproveProductionPlan(auth()->user()), 403);

        try {
            DB::transaction(function () use ($order) {
                $lockedOrder = Order::with('productionOrders')->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'pending_production_approval' || $lockedOrder->productionOrders->isEmpty()) {
                    throw new DomainException('Kế hoạch không còn chờ giám đốc duyệt hoặc chưa có lệnh sản xuất.');
                }
                $ordersToApprove = $lockedOrder->productionOrders
                    ->where('status', 'pending_director_approval');
                if ($ordersToApprove->isEmpty()) {
                    throw new DomainException('Không có lệnh sản xuất mới đang chờ duyệt.');
                }

                foreach ($ordersToApprove as $productionOrder) {
                    $productionOrder->update(['status' => 'released']);
                }
                $lockedOrder->update([
                    'status' => 'waiting_production',
                    'production_plan_approved_at' => now(),
                    'production_plan_approved_by' => auth()->id(),
                    'production_plan_rejection_reason' => null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã duyệt kế hoạch; Kho có thể lập phiếu xuất nguyên liệu FIFO.');
    }

    public function rejectProductionPlan(Request $request, Order $order)
    {
        abort_unless($this->canApproveProductionPlan(auth()->user()), 403);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'decision' => ['nullable', 'in:rework,cancel'],
        ]);
        $cancel = ($validated['decision'] ?? 'rework') === 'cancel';

        try {
            DB::transaction(function () use ($order, $validated, $cancel) {
                $lockedOrder = Order::with('productionOrders')->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'pending_production_approval') {
                    throw new DomainException('Kế hoạch không còn chờ duyệt.');
                }
                $lockedOrder->productionOrders()->where('status', 'pending_director_approval')->delete();

                if ($cancel) {
                    SalesOrderLotAllocation::whereIn('order_item_id', $lockedOrder->items()->pluck('id'))
                        ->where('status', 'reserved')
                        ->update(['status' => 'cancelled']);
                }

                $lockedOrder->update([
                    'status' => $cancel ? 'cancelled' : 'pending_planning',
                    'production_plan_approved_at' => null,
                    'production_plan_approved_by' => null,
                    'production_plan_rejection_reason' => trim($validated['reason']),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $cancel
            ? 'Đã hủy đơn hàng và giải phóng lượng tồn đã giữ.'
            : 'Đã trả kế hoạch về Kế hoạch để điều chỉnh.');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $user = auth()->user();
        abort_unless($user && $user->canSubmitOrders(), 403);

        // Gợi ý mã đơn hàng tự động theo định dạng ĐH-YYYYMMDD-XXXX
        $orderType = request('order_type', 'DLT');
        $orderDate = request('order_date', now()->toDateString());
        $suggestedCode = $this->suggestOrderCode($orderType, $orderDate);
        $salesApprovers = $this->salesApproverOptions();

        return view('orders.create', compact('suggestedCode', 'orderType', 'orderDate', 'salesApprovers'));
    }

    public function suggestedCode(Request $request)
    {
        $validated = $request->validate([
            'order_type' => ['required', 'in:'.implode(',', Order::TYPE_CODES)],
            'order_date' => ['required', 'date_format:Y-m-d'],
        ]);

        return response()->json(['code' => $this->suggestOrderCode($validated['order_type'], $validated['order_date'])]);
    }

    private function suggestOrderCode(string $orderType, string $orderDate): string
    {
        abort_unless(in_array($orderType, Order::TYPE_CODES, true), 422);
        $prefix = $orderType.Carbon::parse($orderDate)->format('ym');
        $next = Order::where('order_code', 'like', $prefix.'%')
            ->pluck('order_code')
            ->map(fn ($code) => preg_match('/^'.preg_quote($prefix, '/').'([0-9]{4})$/', $code, $matches) ? (int) $matches[1] : 0)
            ->max() + 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Store a newly created resource in storage.
     */
    private function normalizeSaleItems(Request $request): void
    {
        $items = collect($request->input('items', []))->map(function ($item) {
            if (is_array($item) && empty($item['item_id']) && !empty($item['product_id'])) {
                $item['item_id'] = $item['product_id'];
            }

            return $item;
        })->all();

        $request->merge(['items' => $items]);
    }

    private function validateMixedOrderItems(array $items, string $orderType, string $itemIdKey): void
    {
        $allowedClassifications = match ($orderType) {
            'DLSC' => ['DLSC'],
            'VTCT' => ['VTCT'],
            'TCT' => ['TCT'],
            'TPCN' => ['TPCN'],
            default => null,
        };
        if ($allowedClassifications === null) {
            return;
        }

        $productIds = collect($items)->pluck($itemIdKey)->filter()->unique();
        if ($productIds->isEmpty()) {
            return;
        }

        if (Product::whereIn('id', $productIds)
            ->where(fn ($query) => $query->whereNull('classification')->orWhereNotIn('classification', $allowedClassifications))
            ->exists()) {
            throw ValidationException::withMessages([
                'items' => 'Đơn này không được phép sử dụng loại sản phẩm này.',
            ]);
        }
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && $user->canSubmitOrders(), 403);

        $this->normalizeSaleItems($request);
        $orderType = $request->input('order_type');
        $isMixOrder = $orderType === 'MIX';
        $isRawMaterialOrder = $orderType === 'DLT';

        // Build validation rules based on order type
        $validationRules = [
            'order_code' => [
                'required',
                'string',
                $isMixOrder
                    ? 'regex:/^MIX[0-9]{6,}$/'
                    : 'regex:/^(DLT|DLSC|VTCT|TCT|TPCN)[0-9]{6,}$/',
                'unique:orders,order_code'
            ],
            'customer_id' => [
                'required',
                'exists:customers,id',
                function ($attribute, $value, $fail) {
                    if (! Customer::whereKey($value)->where('is_active', true)->exists()) {
                        $fail('Không thể tạo đơn mới cho khách hàng đang không hoạt động.');
                    }
                },
            ],
            'order_type' => 'required|in:'.implode(',', Order::TYPE_CODES),
            'sales_approver_id' => 'required|integer|exists:users,id',
            'order_date' => 'required|date',
            'delivery_date' => 'required|date',
            'province_city' => 'required|string',
            'contact_person' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
        ];

        if ($isMixOrder) {
            $validationRules = array_merge($validationRules, [
                'items.*.line_type' => 'required|in:DLT,DLSC,VTCT,TPCN',
                'items.*.item_id' => 'required|integer',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.packaging_spec' => 'nullable|string|max:255',
                'items.*.finished_quantity' => 'nullable|numeric|min:0',
                'items.*.ppcb_id' => 'nullable|exists:ppcb,id',
                'items.*.require_label_printing' => 'nullable|boolean',
                'items.*.notes' => 'nullable|string|max:500',
            ]);
        } else {
            $validationRules = array_merge($validationRules, [
                'require_label_printing' => 'nullable|boolean',
                'items.*.item_id' => [
                    'required',
                    'integer',
                    $isRawMaterialOrder ? 'exists:raw_materials,id' : 'exists:products,id'
                ],
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.packaging_spec' => 'nullable|string|max:255',
                'items.*.finished_quantity' => 'nullable|numeric|min:0',
                'items.*.ppcb_id' => 'nullable|exists:ppcb,id',
                'items.*.notes' => 'nullable|string|max:500',
            ]);
        }

        $validated = $request->validate($validationRules);
        [$salesApprover, $salesChannel] = $this->resolveSalesApprover($validated);

        // Validate MIX order specific rules
        if ($isMixOrder) {
            $this->validateMixOrderItems($validated['items']);
        } else {
            $this->validateMixedOrderItems($validated['items'], $validated['order_type'], 'item_id');
        }

        $expectedCodePrefix = $validated['order_type'].Carbon::parse($validated['order_date'])->format('ym');
        if (! preg_match('/^'.preg_quote($expectedCodePrefix, '/').'[0-9]{4,}$/', $validated['order_code'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'order_code' => 'Mã đơn phải đúng loại đơn và tháng nhận đơn (ví dụ: '.$expectedCodePrefix.'0001).',
            ]);
        }

        $validated['status'] = 'draft';

        DB::beginTransaction();
        try {
            // Create order
            $order = Order::create([
                'order_code' => $validated['order_code'],
                'customer_id' => $validated['customer_id'],
                'order_type' => $validated['order_type'],
                'sales_channel' => $salesChannel,
                'sales_approver_id' => $salesApprover->id,
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'],
                'province_city' => $validated['province_city'],
                'contact_person' => $validated['contact_person'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'require_label_printing' => !$isMixOrder && $isRawMaterialOrder && $request->boolean('require_label_printing'),
                'status' => $validated['status'],
            ]);

            // Create order items
            if ($isMixOrder) {
                // MIX order: each item has its own line_type, require_label_printing, etc.
                foreach ($validated['items'] as $itemData) {
                    $order->items()->create($this->mixItemPayload($itemData));
                }
            } else {
                // Non-MIX order: use original logic
                foreach ($validated['items'] as $itemData) {
                    $itemId = $itemData['item_id'];
                    unset($itemData['item_id']);
                    $order->items()->create($itemData + ($isRawMaterialOrder
                        ? ['raw_material_id' => $itemId, 'ppcb_id' => null]
                        : ['product_id' => $itemId]));
                }
            }

            DB::commit();

            if ($request->boolean('_modal_create') && $request->expectsJson()) {
                return response()->json(['message' => 'Đã lưu đơn ở trạng thái Nháp. Kiểm tra đơn rồi bấm Gửi duyệt trong danh sách.'], 201);
            }
            return redirect()->route('orders.index')->with('success', 'Đã lưu đơn ở trạng thái Nháp. Kiểm tra đơn rồi bấm Gửi duyệt trong danh sách.');
        } catch (DomainException $e) {
            DB::rollBack();

            if ($request->boolean('_modal_create') && $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->boolean('_modal_create') && $request->expectsJson()) {
                report($e);
                return response()->json(['message' => 'Không thể tạo đơn bán hàng. Vui lòng thử lại.'], 500);
            }
            return back()->withInput()->with('error', 'Có lỗi xảy ra khi tạo đơn hàng: '.$e->getMessage());
        }
    }

    private function mixItemPayload(array $item): array
    {
        $isRaw = $item['line_type'] === 'DLT';

        return [
            'line_type' => $item['line_type'],
            'raw_material_id' => $isRaw ? $item['item_id'] : null,
            'product_id' => $isRaw ? null : $item['item_id'],
            'quantity' => $item['quantity'],
            'packaging_spec' => $item['packaging_spec'] ?? null,
            'finished_quantity' => $item['finished_quantity'] ?? null,
            'ppcb_id' => $isRaw ? null : ($item['ppcb_id'] ?? null),
            'require_label_printing' => $isRaw && (bool) ($item['require_label_printing'] ?? false),
            'notes' => $item['notes'] ?? null,
        ];
    }

    private function validateMixOrderItems(array $items): void
    {
        // Validate each item's line_type matches its resource type
        foreach ($items as $index => $item) {
            $lineType = $item['line_type'] ?? null;
            $itemId = $item['item_id'] ?? null;

            if (!$lineType || !$itemId) {
                continue;
            }

            if ($lineType === 'DLT') {
                // DLT line must reference raw material
                if (!RawMaterial::where('id', $itemId)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "items.{$index}.item_id" => "Nguyên liệu ID {$itemId} không tồn tại hoặc không phù hợp với loại dòng {$lineType}",
                    ]);
                }
            } else {
                // DLSC/VTCT/TPCN lines must reference product
                $product = Product::find($itemId);
                if (! $product || Product::classificationCode((string) $product->classification) !== $lineType) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "items.{$index}.item_id" => "Sản phẩm ID {$itemId} không tồn tại hoặc không phù hợp với loại dòng {$lineType}",
                    ]);
                }
            }
        }
    }

    public function print(Order $order)
    {
        $order->load(['customer', 'items.product', 'items.rawMaterial', 'items.ppcb']);

        return view('orders.print', ['document' => $order, 'isPurchase' => false]);
    }

    /**
     * Display the specified resource.
     */
    public function show($id, \App\Services\OrderProgressTimeline $progressTimeline)
    {
        $order = Order::with([
            'items.product',
            'items.rawMaterial',
            'items.ppcb',
            'items.manualLabelPrints.deliveries',
            'items.lotAllocations.supplierBatch',
            'items.lotAllocations.finishedBatch',
            'items.makeupPlanDemands.line.plan.approver',
            'items.makeupPlanDemands.line.productionOrder.finishedBatches',
            'items.saleMovements',
            'customer',
            'salesApprovedBy',
            'productionPlanApprovedBy',
            'warehouseStockCheckedBy',
            'deliveryAssignments.assignedBy',
            'deliveryAssignments.driver',
            'stockIssues',
            'deliveryConfirmedBy',
            'deliveryItemOutcomes.orderItem.product',
            'deliveryItemOutcomes.orderItem.rawMaterial',
            'returns.items.orderItem.product',
            'returns.items.orderItem.rawMaterial',
            'returns.reportedBy',
            'returns.receivedBy',
            'lockedBy',
            'salesApprover',
            'productionOrders.finishedBatches',
            'changeRequests.requester',
            'changeRequests.approver',
        ])->findOrFail($id);
        $canManageLockedOrders = $this->isItOrAdmin(auth()->user());
        $canApproveChangeRequests = $this->canActOnSalesOrderChange($order, auth()->user());
        $orderProgress = $progressTimeline->build($order);

        $stockIssues = $order->stockIssues;
        $changeProducts = Product::query()
            ->where('classification', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'unit', 'classification', 'ppcb_id']);
        $changePpcbs = Ppcb::query()->orderBy('ten_ppcb')->get(['id', 'ma', 'ten_ppcb']);

        return view('orders.show', compact('order', 'canManageLockedOrders', 'canApproveChangeRequests', 'orderProgress', 'stockIssues', 'changeProducts', 'changePpcbs'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $order = Order::with('items.product', 'items.rawMaterial', 'customer', 'items.ppcb', 'items.lotAllocations', 'salesApprover')->findOrFail($id);
        if ($order->order_type === 'DLT') {
            return redirect()->route('orders.show', $order->id)->with('error', 'Đơn dược liệu thô chưa hỗ trợ chỉnh sửa; hãy xóa và tạo lại đơn.');
        }
        if ($order->isEditLockedAfterProgress()) {
            return redirect()->route('orders.show', $order->id)->with('error', 'Đơn đã chuyển sang công đoạn tiếp theo, không thể chỉnh sửa.');
        }
        $user = auth()->user();
        $isSales = $user && method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment();
        $canEditDraft = ($isSales || $this->isItOrAdmin($user))
            && in_array($order->status, ['draft', 'sales_rejected'], true);
        abort_unless($canEditDraft || $this->isItOrAdmin($user), 403);

        if (in_array($order->status, ['pending_sales_approval', 'pending_warehouse_check', 'pending_planning', 'waiting_finished_goods_receipt', 'waiting_production', 'processing', 'ready_to_ship', 'completed'], true) && ! $this->isItOrAdmin($user)) {
            return redirect()->route('orders.show', $order->id)->with('error', 'Đơn đã gửi sản xuất, chỉ IT mới được chỉnh sửa.');
        }

        // Lấy danh sách PPCB/YCBC để truyền sang form
        $ppcbList = Ppcb::all();
        $salesApprovers = $this->salesApproverOptions();

        if ($order->isMixOrder()) {
            if (! in_array($order->status, ['draft', 'sales_rejected'], true)) {
                return redirect()->route('orders.show', $order->id)->with('error', 'Chỉ có thể sửa đơn MIX ở trạng thái nháp hoặc bị từ chối.');
            }
            $editItems = old('items', $order->items->map(fn ($item) => [
                'id' => $item->id, 'line_type' => $item->line_type,
                'item_id' => $item->raw_material_id ?? $item->product_id,
                'quantity' => $item->quantity, 'packaging_spec' => $item->packaging_spec,
                'finished_quantity' => $item->finished_quantity, 'ppcb_id' => $item->ppcb_id,
                'require_label_printing' => $item->require_label_printing, 'notes' => $item->notes,
            ])->all());
            foreach ($editItems as &$editItem) {
                $editItem['catalog'] = ($editItem['line_type'] ?? '') === 'DLT'
                    ? RawMaterial::find($editItem['item_id'] ?? null)
                    : Product::find($editItem['item_id'] ?? null);
            }
            unset($editItem);
            $editCustomer = Customer::find(old('customer_id', $order->customer_id));
            return view('orders.edit-mix', compact('order', 'ppcbList', 'salesApprovers', 'editItems', 'editCustomer'));
        }

        return view('orders.edit', compact('order', 'ppcbList', 'salesApprovers'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $order = Order::findOrFail($id);
        if ($order->order_type === 'DLT') {
            return redirect()->route('orders.show', $order->id)->with('error', 'Đơn dược liệu thô chưa hỗ trợ chỉnh sửa; hãy xóa và tạo lại đơn.');
        }
        if ($order->isMixOrder()) {
            return $this->updateMixOrder($request, $order);
        }
        if ($request->input('order_type') === 'MIX') {
            return redirect()->route('orders.show', $order->id)->with('error', 'Chưa thể chỉnh sửa hoặc chuyển sang đơn MIX; chức năng này đang được hoàn thiện.');
        }
        if ($order->isEditLockedAfterProgress()) {
            return redirect()->route('orders.show', $order->id)->with('error', 'Đơn đã chuyển sang công đoạn tiếp theo, không thể chỉnh sửa.');
        }
        $user = auth()->user();

        $isItOrAdmin = $this->isItOrAdmin($user);
        $isSales = $user && method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment();
        $canEditDraft = ($isSales || $isItOrAdmin) && in_array($order->status, ['draft', 'sales_rejected'], true);
        abort_unless($canEditDraft || $isItOrAdmin, 403);

        if (in_array($order->status, ['pending_sales_approval', 'pending_warehouse_check', 'pending_planning', 'waiting_finished_goods_receipt', 'waiting_production', 'processing', 'ready_to_ship', 'completed'], true) && ! $isItOrAdmin) {
            return redirect()->route('orders.show', $order->id)->with('error', 'Đơn đã gửi sản xuất, chỉ IT mới được chỉnh sửa.');
        }

        $salesResubmission = $order->status === 'sales_rejected'
            && $user
            && (method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment());

        DB::beginTransaction();
        try {
            // ==========================================
            // LUỒNG 2: ADMIN / IT / SALES (Cập nhật toàn bộ)
            // ==========================================
            $validated = $request->validate([
                'order_code' => 'required|unique:orders,order_code,'.$order->id,
                'customer_id' => [
                    'required',
                    'exists:customers,id',
                    function ($attribute, $value, $fail) use ($order) {
                        $isSameCustomer = (int) $value === (int) $order->customer_id;
                        if (! $isSameCustomer && ! Customer::whereKey($value)->where('is_active', true)->exists()) {
                            $fail('Không thể chuyển đơn sang khách hàng đang không hoạt động.');
                        }
                    },
                ],
                'order_type' => 'required|in:'.implode(',', Order::TYPE_CODES),
                'sales_approver_id' => 'required|integer|exists:users,id',
                'order_date' => 'required|date',
                'delivery_date' => 'required|date',
                'province_city' => 'required|string',
                'contact_person' => 'nullable|string|max:255',
                'notes' => 'nullable|string',
                'status' => 'required|string|not_in:pending_qa',

                'items' => 'nullable|array',
                'items.*.id' => 'nullable|exists:order_items,id',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.packaging_spec' => 'required|numeric|min:0',
                'items.*.finished_quantity' => 'nullable|numeric|min:0',
                'items.*.ppcb_id' => 'nullable|exists:ppcb,id',
                'items.*.notes' => 'nullable|string|max:500',
            ]);
            [$salesApprover, $salesChannel] = $this->resolveSalesApprover($validated);
            $this->validateMixedOrderItems($validated['items'] ?? [], $validated['order_type'], 'product_id');

            // 1. Cập nhật thông tin chung đơn hàng
            $order->update([
                'order_code' => $validated['order_code'],
                'customer_id' => $validated['customer_id'],
                'order_type' => $validated['order_type'],
                'sales_channel' => $salesChannel,
                'sales_approver_id' => $salesApprover->id,
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'],
                'province_city' => $validated['province_city'],
                'contact_person' => $validated['contact_person'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => $salesResubmission ? 'sales_rejected' : $validated['status'],
                'sales_rejection_reason' => $order->sales_rejection_reason,
            ]);

            // 2. Xử lý cập nhật / thêm mới danh sách vị thuốc (items)
            $submittedItemIds = [];

            if (! empty($validated['items'])) {
                foreach ($validated['items'] as $itemData) {
                    $payload = [
                        'product_id' => $itemData['product_id'],
                        'quantity' => $itemData['quantity'],
                        'packaging_spec' => $itemData['packaging_spec'],
                        'finished_quantity' => $itemData['finished_quantity'],
                        'ppcb_id' => $itemData['ppcb_id'] ?? null,
                        'notes' => $itemData['notes'] ?? null,
                    ];

                    if (! empty($itemData['id'])) {
                        $item = $order->items()->where('id', $itemData['id'])->first();
                        if ($item) {
                            $item->update($payload);
                            $submittedItemIds[] = $item->id;
                        }
                    } else {
                        $newItem = $order->items()->create($payload);
                        $submittedItemIds[] = $newItem->id;
                    }
                }
            }

            // 3. Xóa các dòng item cũ bị loại bỏ trên giao diện
            $removedItems = $order->items()->whereNotIn('id', $submittedItemIds)->get();
            foreach ($removedItems as $removedItem) {
                if ($removedItem->labelPrints()->exists()) {
                    throw new DomainException('Không thể xóa dòng đơn đã có lịch sử in nhãn.');
                }
                $removedItem->delete();
            }
            $order->update(['qa_confirmed_at' => null]);

            DB::commit();

            return redirect()->route('orders.show', $order->id)
                ->with('success', 'Cập nhật thông tin đơn hàng thành công!');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Có lỗi xảy ra: '.$e->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    private function updateMixOrder(Request $request, Order $order)
    {
        $user = auth()->user();
        abort_unless($user && ((method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment()) || $this->isItOrAdmin($user)), 403);
        if (! in_array($order->status, ['draft', 'sales_rejected'], true) || $order->sales_approved_at) {
            return redirect()->route('orders.show', $order)->with('error', 'Chỉ có thể sửa đơn MIX ở trạng thái nháp hoặc bị từ chối.');
        }

        $validated = $request->validate([
            'order_code' => ['required', 'string', 'unique:orders,order_code,'.$order->id],
            'order_type' => ['required', 'in:MIX'],
            'customer_id' => ['required', 'exists:customers,id'],
            'sales_approver_id' => ['required', 'integer', 'exists:users,id'],
            'order_date' => ['required', 'date'],
            'delivery_date' => ['required', 'date'],
            'province_city' => ['required', 'string'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer', 'distinct'],
            'items.*.line_type' => ['required', 'in:DLT,DLSC,VTCT,TPCN'],
            'items.*.item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.packaging_spec' => ['nullable', 'string', 'max:255'],
            'items.*.finished_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.ppcb_id' => ['nullable', 'exists:ppcb,id'],
            'items.*.require_label_printing' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);
        if ((int) $validated['customer_id'] !== (int) $order->customer_id
            && ! Customer::whereKey($validated['customer_id'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'Không thể chuyển đơn sang khách hàng đang không hoạt động.']);
        }
        $prefix = 'MIX'.Carbon::parse($validated['order_date'])->format('ym');
        if (! preg_match('/^'.preg_quote($prefix, '/').'[0-9]{4,}$/', $validated['order_code'])) {
            throw ValidationException::withMessages(['order_code' => 'Mã đơn phải đúng loại đơn và tháng nhận đơn.']);
        }
        $this->validateMixOrderItems($validated['items']);
        [$approver, $channel] = $this->resolveSalesApprover($validated);

        try {
            DB::transaction(function () use ($order, $validated, $approver, $channel) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isMixOrder() || ! in_array($locked->status, ['draft', 'sales_rejected'], true) || $locked->sales_approved_at) {
                    throw new DomainException('Đơn không còn ở trạng thái có thể chỉnh sửa.');
                }
                $existing = $locked->items()->lockForUpdate()->get()->keyBy('id');
                $ids = collect($validated['items'])->pluck('id')->filter()->map(fn ($id) => (int) $id);
                if ($ids->diff($existing->keys())->isNotEmpty()) {
                    throw new DomainException('Dòng hàng không thuộc đơn MIX này.');
                }
                foreach ($existing->except($ids->all()) as $removed) {
                    if ($removed->labelPrints()->exists()) {
                        throw new DomainException('Không thể xóa dòng đã có lịch sử in nhãn.');
                    }
                    $removed->delete();
                }
                foreach ($validated['items'] as $item) {
                    $payload = $this->mixItemPayload($item);
                    if (! empty($item['id'])) {
                        $existing->get((int) $item['id'])->update($payload);
                    } else {
                        $locked->items()->create($payload);
                    }
                }
                $locked->update([
                    'order_code' => $validated['order_code'], 'customer_id' => $validated['customer_id'],
                    'sales_approver_id' => $approver->id, 'sales_channel' => $channel,
                    'order_date' => $validated['order_date'], 'delivery_date' => $validated['delivery_date'],
                    'province_city' => $validated['province_city'], 'contact_person' => $validated['contact_person'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('success', 'Đã cập nhật đơn MIX.');
    }

    public function destroy(string $id)
    {
        $order = Order::findOrFail($id);
        $user = auth()->user();
        $canManageDraftOrder = $user && (
            (method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment()) ||
            $this->isItOrAdmin($user)
        );
        abort_unless($canManageDraftOrder, 403);
        if ($order->isApproved()) {
            return redirect()->route('orders.index')->with('error', 'Đơn hàng đã được duyệt, không thể xóa.');
        }
        if ($order->items()->whereHas('labelPrints')->exists()) {
            return redirect()->route('orders.index')->with('error', 'Đơn đã có lịch sử in nhãn, không thể xóa để bảo toàn đối soát tem.');
        }
        if (in_array($order->status, ['pending_sales_approval', 'pending_warehouse_check', 'pending_planning', 'waiting_finished_goods_receipt', 'waiting_production', 'processing', 'ready_to_ship', 'completed'], true) && ! $this->isItOrAdmin(auth()->user())) {
            return redirect()->route('orders.index')->with('error', 'Đơn đã gửi sản xuất, chỉ IT mới được xóa.');
        }

        DB::beginTransaction();
        try {
            $order->items()->delete();
            $order->delete();

            DB::commit();

            return redirect()->route('orders.index')->with('success', 'Đã xóa đơn hàng thành công!');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Không thể xóa đơn hàng: '.$e->getMessage());
        }
    }

    public function markLabelPrinted(Request $request, Order $order)
    {
        abort_unless(auth()->user(), 403);
        abort_unless(auth()->user()->canPrintLabels(), 403);
        if ($order->isMixOrder()) {
            $validated = $request->validate(['item_id' => ['required', 'integer']]);
            $item = $order->items()->whereKey($validated['item_id'])->first();
            abort_unless($item && $item->line_type === 'DLT' && $item->require_label_printing, 404);
            if (! app(\App\Services\ManualLabelWorkflow::class)->labelsPrinted($item)) {
                return back()->with('error', 'Chưa ghi nhận đủ số nhãn đã in cho dòng DLT.');
            }

            return back()->with('success', 'Số nhãn in đã được đối soát từ sổ in tay.');
        }
        abort_unless($order->order_type === 'DLT', 404);
        abort_unless($order->require_label_printing, 404);
        $unprintedItem = $order->items()->where('require_label_printing', true)
            ->where('label_print_status', '!=', 'printed')
            ->first();
        if ($unprintedItem) {
            return back()->with('error', 'Chưa ghi nhận đủ số nhãn đã in cho tất cả dòng DLT.');
        }

        return back()->with('success', 'Số nhãn in đã được đối soát từ sổ in tay.');
    }
}

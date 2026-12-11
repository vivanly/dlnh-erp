<?php

namespace App\Http\Controllers;

use App\Models\DeliveryAssignment;
use App\Models\Order;
use App\Models\User;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryController extends Controller
{
    private function canViewPlanning(): bool
    {
        $user = auth()->user();

        return $user && (
            $user->isPlanningDepartment()
            || $user->isWarehouseDepartment()
            || $user->isExecutiveBoardMember()
            || $user->isITDepartment()
        );
    }

    private function canManagePlanning(): bool
    {
        $user = auth()->user();

        return $user && $user->canPlanDelivery();
    }

    private function canViewTracking(): bool
    {
        $user = auth()->user();

        return $user && ($user->canConfirmDelivery() || $user->isExecutiveBoardMember());
    }

    private function canManageTracking(): bool
    {
        $user = auth()->user();

        return $user && $user->canConfirmDelivery();
    }

    public function planning(Request $request)
    {
        abort_unless($this->canViewPlanning(), 403);

        $orders = Order::with(['customer', 'deliveryAssignments.driver'])
            ->where('status', 'ready_to_ship')
            ->whereNotNull('qa_confirmed_at')
            ->whereNull('warehouse_confirmed_at')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('delivery_date')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $drivers = User::where('position', 'Lái Xe')->orderBy('name')->get(['id', 'name']);
        $canManage = $this->canManagePlanning();

        return view('delivery.planning', compact('orders', 'drivers', 'canManage'));
    }

    public function assign(Request $request, Order $order)
    {
        abort_unless($this->canManagePlanning(), 403);

        $validated = $request->validate([
            'vehicle_plate' => ['required', 'string', 'max:30'],
            'driver_id' => ['nullable', 'exists:users,id'],
            'driver_name' => ['nullable', 'string', 'max:255'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
            'scheduled_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        if (empty($validated['driver_id']) && empty($validated['driver_name'])) {
            return back()->withInput()->withErrors(['driver_name' => 'Chọn lái xe hoặc nhập tên lái xe.']);
        }

        try {
            DB::transaction(function () use ($order, $validated) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'ready_to_ship' || $locked->warehouse_confirmed_at) {
                    throw new DomainException('Chỉ phân bổ xe cho đơn đang chờ đóng gói / giao.');
                }

                $locked->deliveryAssignments()->create([
                    'vehicle_plate' => strtoupper(trim($validated['vehicle_plate'])),
                    'driver_id' => $validated['driver_id'] ?? null,
                    'driver_name' => $validated['driver_name'] ?? null,
                    'driver_phone' => $validated['driver_phone'] ?? null,
                    'scheduled_date' => $validated['scheduled_date'],
                    'note' => $validated['note'] ?? null,
                    'assigned_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã phân bổ xe giao hàng cho đơn '.$order->order_code.'.');
    }

    public function unassign(DeliveryAssignment $assignment)
    {
        abort_unless($this->canManagePlanning(), 403);

        if ($assignment->shipped_at) {
            return back()->with('error', 'Chuyến xe đã được Kho xác nhận gửi hàng, không thể hủy.');
        }

        $assignment->delete();

        return back()->with('success', 'Đã hủy phân bổ xe.');
    }

    public function tracking(Request $request)
    {
        abort_unless($this->canViewTracking(), 403);

        $stage = in_array($request->input('stage'), ['pending', 'tracking', 'locked'], true) ? $request->input('stage') : 'pending';

        $orders = Order::with(['customer', 'deliveryAssignments.driver', 'deliveryConfirmedBy', 'lockedBy'])
            ->where('status', 'completed')
            ->when($stage === 'pending', fn ($query) => $query->whereNull('delivery_confirmed_at'))
            ->when($stage === 'tracking', fn ($query) => $query->whereNotNull('delivery_confirmed_at')->whereNull('locked_at'))
            ->when($stage === 'locked', fn ($query) => $query->whereNotNull('locked_at'))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('warehouse_confirmed_at')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $canManage = $this->canManageTracking();

        return view('delivery.tracking', compact('orders', 'stage', 'canManage'));
    }

    public function confirmDelivered(Order $order)
    {
        abort_unless($this->canManageTracking(), 403);

        try {
            DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'completed' || $locked->delivery_confirmed_at) {
                    throw new DomainException('Đơn chưa xuất kho xong hoặc đã được xác nhận giao thành công.');
                }

                $locked->update([
                    'delivery_confirmed_at' => now(),
                    'delivery_confirmed_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã xác nhận đơn '.$order->order_code.' giao thành công. Đơn chuyển sang theo dõi.');
    }

    public function reportIssue(Request $request, Order $order)
    {
        abort_unless($this->canManageTracking(), 403);
        $validated = $request->validate(['issue_note' => ['required', 'string', 'max:1000']]);

        try {
            DB::transaction(function () use ($order, $validated) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->delivery_confirmed_at || $locked->locked_at) {
                    throw new DomainException('Chỉ báo hàng không đạt cho đơn đang theo dõi và chưa khóa.');
                }

                $locked->update([
                    'delivery_issue_note' => trim($validated['issue_note']),
                    'delivery_issue_reported_at' => now(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã báo hàng không đạt; Kho sẽ nhận hàng trả về khu cách ly chờ xử lý.');
    }

    public function lock(Order $order)
    {
        abort_unless($this->canManageTracking(), 403);

        try {
            DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->delivery_confirmed_at || $locked->locked_at) {
                    throw new DomainException('Chỉ khóa đơn đã xác nhận giao thành công và chưa khóa.');
                }
                if ($locked->hasOpenDeliveryIssue()) {
                    throw new DomainException('Đơn còn hàng không đạt chưa được Kho tiếp nhận / QC xử lý xong nên chưa thể khóa.');
                }

                $locked->update([
                    'locked_at' => now(),
                    'locked_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã khóa đơn '.$order->order_code.'.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\DeliveryAssignment;
use App\Models\FleetVehicle;
use App\Models\Order;
use App\Models\User;
use App\Services\FleetSchedule;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
            ->awaitingShipment()
            ->packedForShipment()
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
        $vehicles = FleetVehicle::with('driver')->where('active', true)->orderBy('plate')->get();
        $canManage = $this->canManagePlanning();

        return view('delivery.planning', compact('orders', 'drivers', 'vehicles', 'canManage'));
    }

    public function assign(Request $request, Order $order)
    {
        abort_unless($this->canManagePlanning(), 403);

        $validated = $request->validate([
            'vehicle_id' => ['nullable', 'integer', Rule::exists('fleet_vehicles', 'id')->where('active', true)],
            'vehicle_plate' => ['nullable', 'required_without:vehicle_id', 'string', 'max:30'],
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
            $warnings = DB::transaction(function () use ($order, $validated) {
                $vehicle = null;
                if (! empty($validated['vehicle_id'])) {
                    $vehicle = FleetVehicle::with('driver')->whereKey($validated['vehicle_id'])->lockForUpdate()->first();
                    if (! $vehicle || ! $vehicle->active) {
                        throw new DomainException('Xe đã ngừng hoạt động hoặc không còn tồn tại.');
                    }
                }
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $packingTimestamp = $locked->current_packing_timestamp;
                if ($locked->status !== 'ready_to_ship' || ($locked->order_type !== 'DLT' && ! $locked->qa_confirmed_at)
                    || $locked->warehouse_confirmed_at || ! $packingTimestamp) {
                    throw new DomainException('Chỉ phân bổ xe sau khi Sản xuất đóng hàng theo đơn hoặc Kho đóng hàng DLT.');
                }
                if ($locked->deliveryAssignments()->whereNull('shipped_at')->exists()) {
                    throw new DomainException('Đơn đã có xe chưa gửi; hãy hủy xe cũ trước khi phân bổ lại.');
                }

                $driverId = $validated['driver_id'] ?? null;
                $driverName = $validated['driver_name'] ?? null;
                $driverPhone = $validated['driver_phone'] ?? null;

                $plate = $vehicle ? $vehicle->plate : strtoupper(trim($validated['vehicle_plate']));
                $vehicleId = $vehicle ? $vehicle->id : FleetVehicle::where('plate', $plate)->value('id');
                $date = Carbon::parse($validated['scheduled_date'])->startOfDay();
                $warnings = app(FleetSchedule::class)->conflicts(
                    $vehicleId, $plate, $driverId ? (int) $driverId : null,
                    $date->toDateTimeString(), $date->copy()->addDay()->toDateTimeString()
                );
                $locked->deliveryAssignments()->create([
                    'vehicle_plate' => $plate,
                    'driver_id' => $driverId,
                    'driver_name' => $driverName,
                    'driver_phone' => $driverPhone,
                    'scheduled_date' => $validated['scheduled_date'],
                    'note' => $validated['note'] ?? null,
                    'assigned_by' => auth()->id(),
                ]);

                return $warnings;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã phân bổ xe giao hàng cho đơn '.$order->order_code.'.')->with('warning', $warnings);
    }

    public function unassign(DeliveryAssignment $assignment)
    {
        abort_unless($this->canManagePlanning(), 403);

        try {
            DB::transaction(function () use ($assignment) {
                Order::whereKey($assignment->order_id)->lockForUpdate()->firstOrFail();
                $locked = DeliveryAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
                if ($locked->shipped_at) {
                    throw new DomainException('Chuyến xe đã được Kho xác nhận gửi hàng, không thể hủy.');
                }
                $locked->delete();
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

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

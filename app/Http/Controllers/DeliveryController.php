<?php

namespace App\Http\Controllers;

use App\Models\DeliveryAssignment;
use App\Models\FleetVehicle;
use App\Models\MaterialStockMovement;
use App\Models\Order;
use App\Models\SalesOrderReturnItem;
use App\Models\User;
use App\Services\FleetSchedule;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryController extends Controller
{
    private function canManagePlanning(): bool
    {
        $user = auth()->user();

        return $user && $user->canPlanDelivery();
    }

    private function canManageTracking(): bool
    {
        $user = auth()->user();

        return $user && $user->canConfirmDelivery();
    }

    public function planning(Request $request)
    {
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
                if (! $locked->hasPackedMixItemsForShipment()
                    || $locked->status !== 'ready_to_ship' || ! $locked->hasRequiredShipmentApproval()
                    || $locked->warehouse_confirmed_at || ! $packingTimestamp) {
                    throw new DomainException('Chỉ phân bổ xe sau khi Sản xuất xác nhận đóng hàng hoặc đóng gói DLT.');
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
        $stage = in_array($request->input('stage'), ['pending', 'tracking', 'locked'], true) ? $request->input('stage') : 'pending';

        $orders = Order::with(['customer', 'items.product', 'items.rawMaterial', 'items.lotAllocations.finishedBatch', 'items.lotAllocations.supplierBatch', 'deliveryItemOutcomes', 'returns.items.orderItem.product', 'returns.items.orderItem.rawMaterial', 'deliveryAssignments.driver', 'deliveryConfirmedBy', 'lockedBy'])
            ->where(fn ($query) => $query->where('status', 'completed')
                ->orWhere(fn ($partial) => $partial->where('status', 'ready_to_ship')
                    ->whereHas('items', fn ($items) => $items->where('actual_quantity', '>', 0))))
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

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                foreach ($item->lotAllocations->where('shipped_quantity', '>', 0) as $allocation) {
                    $reported = (float) SalesOrderReturnItem::where('sales_order_lot_allocation_id', $allocation->id)->where('status', '!=', 'not_received')->sum('reported_quantity');
                    $allocation->setAttribute('returnable_quantity', max(0, (float) $allocation->shipped_quantity - $reported));
                }
                $isDlt = $order->order_type === 'DLT' || ($order->isMixOrder() && $item->line_type === 'DLT');
                if (! $isDlt || ! $item->raw_material_id) {
                    $item->setAttribute('returnable_raw_lots', collect());
                    continue;
                }
                $shipped = MaterialStockMovement::query()->where('material_type', 'raw_material')->where('material_id', $item->raw_material_id)
                    ->where('order_item_id', $item->id)->where('movement_type', 'ISSUE_SALE')->where('direction', 'out')->get()
                    ->groupBy(fn (MaterialStockMovement $movement) => (string) ($movement->batch_number ?? ''));
                $item->setAttribute('returnable_raw_lots', $shipped->map(function ($movements, string $batch) use ($item) {
                    $reported = (float) SalesOrderReturnItem::where('order_item_id', $item->id)->where('raw_material_batch', $batch)->where('status', '!=', 'not_received')->sum('reported_quantity');
                    $shippedQuantity = (float) $movements->sum('quantity');
                    return (object) ['batch' => $batch, 'shipped_quantity' => $shippedQuantity,
                        'returnable_quantity' => max(0, $shippedQuantity - $reported)];
                })->filter(fn ($lot) => $lot->returnable_quantity > 0)->values());
            }
        }

        $canManage = $this->canManageTracking();

        return view('delivery.tracking', compact('orders', 'stage', 'canManage'));
    }

    public function confirmDelivered(Order $order)
    {
        abort_unless($this->canManageTracking(), 403);

        try {
            DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! in_array($locked->status, ['completed', 'ready_to_ship'], true) || ! $locked->hasShippedQuantity() || $locked->delivery_confirmed_at) {
                    throw new DomainException('Đơn chưa xuất kho xong hoặc đã được xác nhận giao thành công.');
                }

                foreach ($locked->items as $item) {
                    \App\Models\DeliveryItemOutcome::updateOrCreate(
                        ['order_id' => $locked->id, 'order_item_id' => $item->id],
                        ['accepted_quantity' => (float) $item->actual_quantity, 'returned_quantity' => 0,
                            'redelivery_quantity' => 0, 'next_order_quantity' => 0, 'recorded_by' => auth()->id()],
                    );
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

    public function confirmItemOutcomes(Request $request, Order $order)
    {
        abort_unless($this->canManageTracking(), 403);
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.accepted_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.redelivery_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.next_order_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated) {
                $locked = Order::with('items')->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! in_array($locked->status, ['completed', 'ready_to_ship'], true) || ! $locked->hasShippedQuantity() || $locked->delivery_confirmed_at) {
                    throw new DomainException('Đơn chưa xuất kho xong hoặc đã được xác nhận giao.');
                }
                $submittedIds = collect($validated['items'])->keys()->map(fn ($id) => (int) $id)->sort()->values();
                $orderItemIds = $locked->items->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
                if ($submittedIds->all() !== $orderItemIds->all()) {
                    throw new DomainException('Cần ghi nhận kết quả cho đủ tất cả mặt hàng trong đơn.');
                }

                foreach ($locked->items as $item) {
                    $outcome = $validated['items'][$item->id];
                    $total = round((float) $outcome['accepted_quantity']
                        + (float) $outcome['redelivery_quantity'] + (float) $outcome['next_order_quantity'], 4);
                    if (abs($total - (float) $item->actual_quantity) > 0.0001) {
                        throw new DomainException('Tổng số lượng các hướng xử lý phải bằng số đã xuất của từng mặt hàng.');
                    }
                    \App\Models\DeliveryItemOutcome::updateOrCreate(
                        ['order_id' => $locked->id, 'order_item_id' => $item->id],
                        [
                            'accepted_quantity' => $outcome['accepted_quantity'],
                            'returned_quantity' => 0,
                            'redelivery_quantity' => $outcome['redelivery_quantity'],
                            'next_order_quantity' => $outcome['next_order_quantity'],
                            'note' => $outcome['note'] ?? null,
                            'recorded_by' => auth()->id(),
                        ],
                    );
                }

                $locked->update([
                    'delivery_confirmed_at' => now(),
                    'delivery_confirmed_by' => auth()->id(),
                    'delivery_issue_note' => null,
                    'delivery_issue_reported_at' => null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận kết quả giao theo từng mặt hàng của đơn '.$order->order_code.'.');
    }

    public function confirmRedelivery(Request $request, Order $order)
    {
        abort_unless($this->canManageTracking(), 403);
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'note' => ['required', 'string', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->delivery_confirmed_at || $locked->locked_at) {
                    throw new DomainException('Chỉ xác nhận giao bù cho đơn đang theo dõi và chưa khóa.');
                }
                $pending = $locked->deliveryItemOutcomes()->whereRaw('redelivery_quantity > redelivery_fulfilled_quantity')->lockForUpdate()->get();
                if ($pending->isEmpty()) {
                    throw new DomainException('Đơn không còn mặt hàng thiếu chờ giao bù.');
                }
                $submittedIds = collect($validated['items'])->keys()->map(fn ($id) => (int) $id)->sort()->values();
                $pendingIds = $pending->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
                if ($submittedIds->all() !== $pendingIds->all()) {
                    throw new DomainException('Cần xác nhận số giao bù cho đúng các mặt hàng còn thiếu của đơn.');
                }

                $confirmedTotal = 0.0;
                foreach ($pending as $outcome) {
                    $quantity = round((float) $validated['items'][$outcome->id]['quantity'], 4);
                    $remaining = max(0, (float) $outcome->redelivery_quantity - (float) $outcome->redelivery_fulfilled_quantity);
                    if ($quantity > $remaining + 0.0001) {
                        throw new DomainException('Số giao bù không được vượt số lượng còn thiếu của từng mặt hàng.');
                    }
                    $confirmedTotal += $quantity;
                    if ($quantity > 0) {
                        $entry = 'Giao bù '.now()->format('d/m/Y H:i').': '.\App\Support\QuantityFormatter::format($quantity).' - '.trim($validated['note']);
                        $outcome->update([
                            'redelivery_fulfilled_quantity' => (float) $outcome->redelivery_fulfilled_quantity + $quantity,
                            'note' => trim(implode("\n", array_filter([$outcome->note, $entry]))),
                        ]);
                    }
                }
                if ($confirmedTotal <= 0) {
                    throw new DomainException('Nhập số lượng giao bù thực tế lớn hơn 0.');
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận số giao bù hàng thiếu thực tế cho đơn '.$order->order_code.'.');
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
                if ($locked->hasPendingDeliveryShortage()) {
                    throw new DomainException('Đơn còn mặt hàng giao thiếu chưa được giao bù đủ; chưa thể khóa đơn.');
                }
                if ($locked->hasUnshippedQuantity()) {
                    throw new DomainException('Đơn còn số lượng chưa được Kho xuất gửi; chưa thể khóa đơn.');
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

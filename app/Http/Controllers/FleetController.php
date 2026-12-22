<?php

namespace App\Http\Controllers;

use App\Models\FleetFuelEntry;
use App\Models\FleetService;
use App\Models\FleetTrip;
use App\Models\FleetVehicle;
use App\Models\DeliveryAssignment;
use App\Models\Order;
use App\Models\User;
use App\Services\FleetSchedule;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class FleetController extends Controller
{
    private function authorizeView(): void
    {
        abort_unless(auth()->user()->canPlanDelivery() || auth()->user()->isExecutiveBoardMember(), 403);
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()->canPlanDelivery() && ! auth()->user()->isExecutiveBoardMember(), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeView();
        $vehicles = FleetVehicle::with('driver')->orderBy('plate')->get();
        $drivers = User::where('position', 'Lái Xe')->orderBy('name')->get(['id', 'name']);
        $filter = $request->validate([
            'tab' => ['nullable', Rule::in(['vehicles', 'trips', 'legacy', 'services', 'fuel'])],
            'vehicle_id' => ['nullable', 'integer', 'exists:fleet_vehicles,id'],
        ]);
        $tab = $filter['tab'] ?? 'vehicles';
        $vehicleId = $filter['vehicle_id'] ?? null;
        $trips = FleetTrip::with(['vehicle', 'driver', 'assignments.order'])->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))->latest('starts_at')->paginate(20, ['*'], 'trips_page')->withQueryString();
        $services = FleetService::with('vehicle')->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))->latest('starts_at')->paginate(20, ['*'], 'services_page')->withQueryString();
        $fuelEntries = FleetFuelEntry::with('vehicle')->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))->latest('filled_on')->latest('id')->paginate(20, ['*'], 'fuel_page')->withQueryString();
        $selectedVehicle = $vehicleId ? $vehicles->firstWhere('id', (int) $vehicleId) : null;
        $legacyAssignments = DeliveryAssignment::with(['order.customer', 'driver'])
            ->whereNull('fleet_trip_id')
            ->when($selectedVehicle, fn ($query) => $query->where('vehicle_plate', $selectedVehicle->plate))
            ->latest('scheduled_date')->latest('id')->paginate(20, ['*'], 'legacy_page')->withQueryString();
        $orders = Order::with('customer')->awaitingShipment()->packedForShipment()
            ->whereDoesntHave('deliveryAssignments', fn ($query) => $query->whereNull('shipped_at'))
            ->orderBy('delivery_date')->get();
        $canManage = auth()->user()->canPlanDelivery() && ! auth()->user()->isExecutiveBoardMember();
        $fuelCost = FleetFuelEntry::when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))->sum('total_cost');
        $serviceCost = FleetService::where('status', 'completed')->when($vehicleId, fn ($query) => $query->where('vehicle_id', $vehicleId))->sum('cost');

        return view('fleet.index', compact('tab', 'vehicles', 'drivers', 'trips', 'services', 'fuelEntries', 'legacyAssignments', 'orders', 'canManage', 'fuelCost', 'serviceCost'));
    }

    public function storeVehicle(Request $request)
    {
        $this->authorizeManage();
        $data = $this->validateVehicle($request);
        $data['plate'] = strtoupper(trim($data['plate']));
        FleetVehicle::create($data + ['active' => true]);

        return back()->with('success', 'Đã thêm xe.');
    }

    public function updateVehicle(Request $request, FleetVehicle $vehicle)
    {
        $this->authorizeManage();
        $data = $this->validateVehicle($request, $vehicle);
        $data['plate'] = strtoupper(trim($data['plate']));
        $data['active'] = $request->boolean('active');

        try {
            DB::transaction(function () use ($vehicle, $data) {
                $locked = FleetVehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
                $recordedKm = max(
                    (int) $locked->fuelEntries()->max('odometer_km'),
                    (int) $locked->services()->where('status', 'completed')->max('odometer_km')
                );
                if ((int) $data['odometer_km'] < $recordedKm) {
                    throw new DomainException('Số km hiện tại không được thấp hơn số km trong lịch sử nhiên liệu và công việc đã hoàn tất.');
                }
                $locked->update($data);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['odometer_km' => $exception->getMessage()]);
        }

        return back()->with('success', 'Đã cập nhật xe và mốc nhắc hạn.');
    }

    private function validateVehicle(Request $request, ?FleetVehicle $vehicle = null): array
    {
        $request->merge(['plate' => strtoupper(trim((string) $request->input('plate')))]);

        return $request->validate([
            'plate' => ['required', 'string', 'max:30', Rule::unique('fleet_vehicles', 'plate')->ignore($vehicle?->id)],
            'name' => ['required', 'string', 'max:255'],
            'driver_id' => ['nullable', Rule::exists('users', 'id')->where('position', 'Lái Xe')],
            'odometer_km' => ['required', 'integer', 'min:0', 'max:999999999'],
            'inspection_due_date' => ['nullable', 'date'],
            'maintenance_due_date' => ['nullable', 'date'],
            'maintenance_due_km' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    public function storeTrip(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('fleet_vehicles', 'id')->where('active', true)],
            'driver_id' => ['required', Rule::exists('users', 'id')->where('position', 'Lái Xe')],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'stops' => ['required', 'string', 'max:4000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'order_ids' => ['nullable', 'array'],
            'order_ids.*' => ['integer', 'distinct', 'exists:orders,id'],
        ]);
        $data['starts_at'] = Carbon::parse($data['starts_at'])->toDateTimeString();
        $data['ends_at'] = Carbon::parse($data['ends_at'])->toDateTimeString();

        try {
            $warnings = DB::transaction(function () use ($data) {
                $vehicle = FleetVehicle::whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
                if (! $vehicle->active) {
                    throw new DomainException('Xe đã ngừng hoạt động.');
                }
                $driver = User::findOrFail($data['driver_id']);
                $orders = Order::whereIn('id', $data['order_ids'] ?? [])->orderBy('id')->lockForUpdate()->get();
                if ($orders->count() !== count($data['order_ids'] ?? [])) {
                    throw new DomainException('Một đơn đã chọn không còn tồn tại; vui lòng kiểm tra lại.');
                }
                foreach ($orders as $order) {
                    $packingTimestamp = $order->current_packing_timestamp;
                    if ($order->status !== 'ready_to_ship' || ($order->order_type !== 'DLT' && ! $order->qa_confirmed_at)
                        || $order->warehouse_confirmed_at || ! $packingTimestamp
                        || $order->deliveryAssignments()->whereNull('shipped_at')->exists()) {
                        throw new DomainException('Đơn '.$order->order_code.' chưa đóng hàng hoặc đã có xe chưa gửi.');
                    }
                }
                $warnings = app(FleetSchedule::class)->conflicts($vehicle->id, $vehicle->plate, $driver->id, $data['starts_at'], $data['ends_at']);
                $trip = FleetTrip::create(collect($data)->except('order_ids')->all() + ['created_by' => auth()->id()]);
                foreach ($orders as $order) {
                    $order->deliveryAssignments()->create([
                        'fleet_trip_id' => $trip->id,
                        'vehicle_plate' => $vehicle->plate,
                        'driver_id' => $driver->id,
                        'driver_name' => $driver->name,
                        'driver_phone' => $driver->phone,
                        'scheduled_date' => $trip->starts_at->toDateString(),
                        'note' => $trip->note,
                        'assigned_by' => auth()->id(),
                    ]);
                }

                return $warnings;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã lập chuyến và phân bổ các đơn đã chọn.')->with('warning', $warnings);
    }

    public function updateTrip(Request $request, FleetTrip $trip)
    {
        $this->authorizeManage();
        $data = $request->validate(['status' => ['required', Rule::in(['running', 'completed', 'cancelled'])]]);
        try {
            DB::transaction(function () use ($trip, $data) {
                $orderIds = $trip->assignments()->orderBy('order_id')->pluck('order_id');
                Order::whereIn('id', $orderIds)->orderBy('id')->lockForUpdate()->get();
                $locked = FleetTrip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
                $assignments = $locked->assignments()->lockForUpdate()->get();
                if ($data['status'] === 'running' && $locked->status === 'planned') {
                    if ($assignments->contains(fn ($assignment) => ! $assignment->shipped_at)) {
                        throw new DomainException('Kho cần xác nhận gửi tất cả đơn trên chuyến trước khi xe khởi hành.');
                    }
                } elseif ($data['status'] === 'cancelled' && $locked->status === 'planned') {
                    if ($assignments->contains(fn ($assignment) => (bool) $assignment->shipped_at)) {
                        throw new DomainException('Chuyến đã có đơn được Kho gửi, không thể hủy.');
                    }
                    $locked->assignments()->delete();
                } elseif ($data['status'] !== 'completed' || $locked->status !== 'running') {
                    throw new DomainException('Không thể chuyển trạng thái chuyến xe này.');
                }
                $locked->update(['status' => $data['status']]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã cập nhật trạng thái chuyến xe.');
    }

    public function storeService(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('fleet_vehicles', 'id')->where('active', true)],
            'type' => ['required', Rule::in(['maintenance', 'repair', 'inspection', 'fuel'])],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'description' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['starts_at'] = Carbon::parse($data['starts_at'])->toDateTimeString();
        $data['ends_at'] = Carbon::parse($data['ends_at'])->toDateTimeString();
        try {
            $warnings = DB::transaction(function () use ($data) {
                $vehicle = FleetVehicle::whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
                if (! $vehicle->active) {
                    throw new DomainException('Xe đã ngừng hoạt động.');
                }
                $warnings = app(FleetSchedule::class)->conflicts($vehicle->id, $vehicle->plate, null, $data['starts_at'], $data['ends_at']);
                FleetService::create($data + ['created_by' => auth()->id()]);

                return $warnings;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã lập lịch công việc xe.')->with('warning', $warnings);
    }

    public function updateService(Request $request, FleetService $service)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'status' => ['required', Rule::in(['completed', 'cancelled'])],
            'cost' => [Rule::requiredIf($request->input('status') === 'completed' && $service->type !== 'fuel'), 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'odometer_km' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ]);
        try {
            DB::transaction(function () use ($service, $data) {
                $vehicle = FleetVehicle::whereKey($service->vehicle_id)->lockForUpdate()->firstOrFail();
                $locked = FleetService::whereKey($service->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'planned' && ! ($locked->status === 'completed' && $data['status'] === 'completed')) {
                    throw new DomainException('Không thể thay đổi công việc đã hủy hoặc hủy công việc đã hoàn tất.');
                }
                $locked->update([
                    'status' => $data['status'],
                    'cost' => $data['status'] === 'completed' ? ($locked->type === 'fuel' ? 0 : $data['cost']) : null,
                    'odometer_km' => $data['status'] === 'completed' ? ($data['odometer_km'] ?? null) : null,
                ]);
                if ($data['status'] === 'completed' && isset($data['odometer_km']) && $data['odometer_km'] > $vehicle->odometer_km) {
                    $vehicle->update(['odometer_km' => $data['odometer_km']]);
                }
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã cập nhật công việc xe. Hãy cập nhật mốc nhắc hạn tiếp theo trong hồ sơ xe.');
    }

    public function storeFuel(Request $request)
    {
        $this->authorizeManage();
        $data = $this->validateFuel($request);
        DB::transaction(function () use ($data) {
            $vehicle = FleetVehicle::whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
            FleetFuelEntry::create($data + [
                'total_cost' => $this->fuelTotal($data['litres'], $data['unit_price']),
                'created_by' => auth()->id(),
            ]);
            if ($data['odometer_km'] > $vehicle->odometer_km) {
                $vehicle->update(['odometer_km' => $data['odometer_km']]);
            }
        });

        return back()->with('success', 'Đã ghi nhận lần đổ nhiên liệu.');
    }

    public function updateFuel(Request $request, FleetFuelEntry $entry)
    {
        $this->authorizeManage();
        $data = $this->validateFuel($request);
        if ((int) $data['vehicle_id'] !== (int) $entry->vehicle_id) {
            return back()->withInput()->withErrors(['vehicle_id' => 'Không thể chuyển bản ghi sang xe khác.']);
        }
        DB::transaction(function () use ($entry, $data) {
            $vehicle = FleetVehicle::whereKey($entry->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = FleetFuelEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $locked->update($data + ['total_cost' => $this->fuelTotal($data['litres'], $data['unit_price'])]);
            if ($data['odometer_km'] > $vehicle->odometer_km) {
                $vehicle->update(['odometer_km' => $data['odometer_km']]);
            }
        });

        return back()->with('success', 'Đã sửa bản ghi nhiên liệu. Nếu số km cũ nhập sai, kiểm tra và điều chỉnh lại hồ sơ xe.');
    }

    private function validateFuel(Request $request): array
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'exists:fleet_vehicles,id'],
            'filled_on' => ['required', 'date'],
            'odometer_km' => ['required', 'integer', 'min:0', 'max:999999999'],
            'litres' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'],
            'unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $data;
    }

    private function fuelTotal($litres, $unitPrice): string
    {
        $millilitres = (int) str_replace('.', '', number_format((float) $litres, 3, '.', ''));
        $priceInCents = (int) str_replace('.', '', number_format((float) $unitPrice, 2, '.', ''));
        $cents = intdiv($millilitres * $priceInCents + 500, 1000);

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

}

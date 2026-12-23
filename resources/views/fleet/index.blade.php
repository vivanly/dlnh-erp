<x-app-layout>
    <x-slot name="header"><h2 class="font-bold text-sm text-slate-800 uppercase">Quản lý xe và lịch chạy</h2></x-slot>

    @php
        $input = 'mt-1 w-full border-slate-300 text-xs rounded-none';
        $button = 'px-3 py-2 bg-blue-700 text-white text-xs font-semibold hover:bg-blue-800';
        $serviceTypes = ['maintenance' => 'Bảo dưỡng', 'repair' => 'Sửa chữa', 'inspection' => 'Đăng kiểm', 'fuel' => 'Đổ nhiên liệu'];
        $tripStatuses = ['planned' => 'Đã lên lịch', 'running' => 'Đang chạy', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'];
        $serviceStatuses = ['planned' => 'Đã lên lịch', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'];
    @endphp
    <div class="p-3 space-y-4 text-xs">
        @if(session('success'))<div class="p-3 bg-emerald-50 text-emerald-900 border-l-4 border-emerald-600">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="p-3 bg-rose-50 text-rose-900 border-l-4 border-rose-600">{{ session('error') }}</div>@endif
        @if(session('warning'))<div class="p-3 bg-amber-50 text-amber-900 border-l-4 border-amber-500"><strong>Cảnh báo lịch trùng (đã lưu):</strong><ul class="list-disc ml-5">@foreach(session('warning') as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>@endif
        @if($errors->any())<div class="p-3 bg-rose-50 text-rose-900 border-l-4 border-rose-600"><ul class="list-disc ml-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        <nav aria-label="Các mục quản lý xe" class="flex flex-wrap gap-2">
            @foreach(['vehicles' => 'Xe & hạn', 'trips' => 'Chuyến & tuyến', 'legacy' => 'Lịch sử điều xe', 'services' => 'Bảo dưỡng & đăng kiểm', 'fuel' => 'Nhiên liệu & chi phí'] as $key => $label)
                <a href="{{ route('fleet.index', array_filter(['tab' => $key, 'vehicle_id' => request('vehicle_id')])) }}"
                   @if($tab === $key) aria-current="page" @endif
                   class="border px-3 py-2 font-semibold transition {{ $tab === $key ? 'border-blue-600 bg-blue-50 text-blue-800' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="flex items-center justify-between gap-2 text-slate-600">
            <span>Chọn từng mục để xem và xử lý riêng.</span>
            <a class="font-semibold text-blue-700 hover:underline" href="{{ route('delivery-planning.index') }}">Điều xe theo đơn →</a>
        </div>

        @if($tab === 'vehicles')
        <section id="vehicles" class="bg-white border border-slate-300 p-4 space-y-3">
            <h3 class="font-bold text-sm uppercase">Xe công ty và cảnh báo</h3>
            <p class="text-slate-600">Cảnh báo từ 10 ngày trước hạn hoặc còn 1.000 km đến mốc bảo dưỡng. Số km cập nhật từ hồ sơ, công việc hoàn tất và lần đổ nhiên liệu.</p>
            @if($canManage)
                <details class="border border-slate-200 p-3">
                    <summary class="cursor-pointer font-bold text-blue-700">Thêm xe</summary>
                    <form method="POST" action="{{ route('fleet.vehicles.store') }}" class="grid md:grid-cols-4 gap-3 mt-3">
                        @csrf
                        <label>Biển số *<input class="{{ $input }}" name="plate" maxlength="30" required></label>
                        <label>Tên / loại xe *<input class="{{ $input }}" name="name" maxlength="255" required></label>
                        <label>Tài xế phụ trách<select class="{{ $input }}" name="driver_id"><option value="">Chưa gán</option>@foreach($drivers as $driver)<option value="{{ $driver->id }}">{{ $driver->name }}</option>@endforeach</select></label>
                        <label>Số km hiện tại *<input class="{{ $input }}" type="number" min="0" name="odometer_km" value="0" required></label>
                        <label>Hạn đăng kiểm<input class="{{ $input }}" type="date" name="inspection_due_date"></label>
                        <label>Hạn bảo dưỡng<input class="{{ $input }}" type="date" name="maintenance_due_date"></label>
                        <label>Mốc bảo dưỡng (km)<input class="{{ $input }}" type="number" min="0" name="maintenance_due_km"></label>
                        <label>Ghi chú<input class="{{ $input }}" name="note" maxlength="2000"></label>
                        <div><button class="{{ $button }}">Thêm xe</button></div>
                    </form>
                </details>
            @endif
            @forelse($vehicles as $vehicle)
                <details class="border border-slate-200 p-3">
                    <summary class="cursor-pointer"><strong class="text-blue-700">{{ $vehicle->plate }}</strong> · {{ $vehicle->name }} · {{ $vehicle->driver?->name ?? 'Chưa gán tài xế' }} · {{ number_format($vehicle->odometer_km, 0, ',', '.') }} km · {{ $vehicle->active ? 'Hoạt động' : 'Ngừng hoạt động' }}
                        @foreach($vehicle->reminders() as $reminder)<span class="ml-1 text-amber-800 font-bold">{{ $reminder }}</span>@endforeach
                    </summary>
                    @if($canManage)
                        <form method="POST" action="{{ route('fleet.vehicles.update', $vehicle) }}" class="grid md:grid-cols-4 gap-3 mt-3">
                            @csrf @method('PUT')
                            <label>Biển số *<input class="{{ $input }}" name="plate" value="{{ $vehicle->plate }}" maxlength="30" required></label>
                            <label>Tên / loại xe *<input class="{{ $input }}" name="name" value="{{ $vehicle->name }}" maxlength="255" required></label>
                            <label>Tài xế phụ trách<select class="{{ $input }}" name="driver_id"><option value="">Chưa gán</option>@foreach($drivers as $driver)<option value="{{ $driver->id }}" @selected($vehicle->driver_id === $driver->id)>{{ $driver->name }}</option>@endforeach</select></label>
                            <label>Số km hiện tại *<input class="{{ $input }}" type="number" min="0" name="odometer_km" value="{{ $vehicle->odometer_km }}" required></label>
                            <label>Hạn đăng kiểm<input class="{{ $input }}" type="date" name="inspection_due_date" value="{{ $vehicle->inspection_due_date?->format('Y-m-d') }}"></label>
                            <label>Hạn bảo dưỡng<input class="{{ $input }}" type="date" name="maintenance_due_date" value="{{ $vehicle->maintenance_due_date?->format('Y-m-d') }}"></label>
                            <label>Mốc bảo dưỡng (km)<input class="{{ $input }}" type="number" min="0" name="maintenance_due_km" value="{{ $vehicle->maintenance_due_km }}"></label>
                            <label>Ghi chú<input class="{{ $input }}" name="note" value="{{ $vehicle->note }}" maxlength="2000"></label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked($vehicle->active)> Xe hoạt động</label>
                            <div><button class="{{ $button }}">Lưu hồ sơ xe</button></div>
                        </form>
                    @else
                        <p class="mt-2 text-slate-600">Đăng kiểm: {{ $vehicle->inspection_due_date?->format('d/m/Y') ?? 'Chưa đặt' }} · Bảo dưỡng: {{ $vehicle->maintenance_due_date?->format('d/m/Y') ?? 'Chưa đặt' }} / {{ $vehicle->maintenance_due_km !== null ? number_format($vehicle->maintenance_due_km, 0, ',', '.').' km' : 'Chưa đặt' }} · {{ $vehicle->note }}</p>
                    @endif
                </details>
            @empty<p class="text-slate-500">Chưa có xe công ty.</p>@endforelse
        </section>
        @endif

        @if($tab !== 'vehicles')
        <form method="GET" action="{{ route('fleet.index') }}" class="bg-white border border-slate-300 p-3 flex flex-wrap items-end gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label>Lọc theo xe<select class="{{ $input }}" name="vehicle_id"><option value="">Tất cả xe</option>@foreach($vehicles as $vehicle)<option value="{{ $vehicle->id }}" @selected((string) request('vehicle_id') === (string) $vehicle->id)>{{ $vehicle->plate }}</option>@endforeach</select></label>
            <button class="{{ $button }}">Lọc</button><a href="{{ route('fleet.index', ['tab' => $tab]) }}" class="p-2 text-blue-700">Xóa lọc</a>
        </form>
        @endif

        @if($tab === 'trips')
        <section id="trips" class="bg-white border border-slate-300 p-4 space-y-3">
            <h3 class="font-bold text-sm uppercase">Lịch chuyến và tuyến chạy</h3>
            <p class="text-slate-600">Ghi các điểm dừng theo thứ tự, mỗi dòng một điểm. Có thể chọn nhiều đơn đã đóng hàng; Kho xác nhận gửi từng đơn trước khi khởi hành.</p>
            @if($canManage)
                <details class="border border-slate-200 p-3">
                    <summary class="cursor-pointer font-bold text-blue-700">Lập chuyến xe</summary>
                    <form method="POST" action="{{ route('fleet.trips.store') }}" class="grid md:grid-cols-4 gap-3 mt-3">
                        @csrf
                        <label>Xe *<select class="{{ $input }}" name="vehicle_id" required><option value="">Chọn xe</option>@foreach($vehicles->where('active', true) as $vehicle)<option value="{{ $vehicle->id }}">{{ $vehicle->plate }} · {{ $vehicle->name }}</option>@endforeach</select></label>
                        <label>Tài xế chuyến *<select class="{{ $input }}" name="driver_id" required><option value="">Chọn tài xế</option>@foreach($drivers as $driver)<option value="{{ $driver->id }}">{{ $driver->name }}</option>@endforeach</select></label>
                        <label>Khởi hành dự kiến *<input class="{{ $input }}" type="datetime-local" name="starts_at" required></label>
                        <label>Kết thúc dự kiến *<input class="{{ $input }}" type="datetime-local" name="ends_at" required></label>
                        <label class="md:col-span-2">Tuyến / điểm dừng theo thứ tự *<textarea class="{{ $input }}" name="stops" rows="4" maxlength="4000" required></textarea></label>
                        <label class="md:col-span-2">Đơn đã đóng hàng (giữ Ctrl để chọn nhiều)<select class="{{ $input }}" name="order_ids[]" multiple size="4">@foreach($orders as $order)<option value="{{ $order->id }}">{{ $order->order_code }} · {{ $order->customer?->name }} · {{ $order->province_city }}</option>@endforeach</select></label>
                        <label class="md:col-span-4">Ghi chú<input class="{{ $input }}" name="note" maxlength="2000"></label>
                        <div><button class="{{ $button }}">Lập chuyến</button></div>
                    </form>
                </details>
            @endif
            @forelse($trips as $trip)
                <div class="border border-slate-200 p-3 space-y-2">
                    <p><strong class="text-blue-700">#{{ $trip->id }} · {{ $trip->vehicle->plate }}</strong> · {{ $trip->driver->name }} · {{ $tripStatuses[$trip->status] }} · {{ $trip->starts_at->format('d/m/Y H:i') }} – {{ $trip->ends_at->format('d/m/Y H:i') }}</p>
                    <p class="whitespace-pre-line text-slate-700">{{ $trip->stops }}</p>
                    <p>Đơn: {{ $trip->assignments->map(fn ($assignment) => $assignment->order?->order_code)->filter()->join(', ') ?: 'Không gắn đơn' }} @if($trip->note) · {{ $trip->note }} @endif</p>
                    @if($canManage && in_array($trip->status, ['planned', 'running'], true))
                        <form method="POST" action="{{ route('fleet.trips.update', $trip) }}" class="flex flex-wrap gap-2">@csrf @method('PATCH')
                            @if($trip->status === 'planned')<button class="{{ $button }}" name="status" value="running">Khởi hành</button><button class="px-3 py-2 bg-rose-700 text-white" name="status" value="cancelled">Hủy chuyến</button>@else<button class="{{ $button }}" name="status" value="completed">Hoàn thành chuyến</button>@endif
                        </form>
                    @endif
                </div>
            @empty<p class="text-slate-500">Chưa có chuyến xe.</p>@endforelse
            {{ $trips->fragment('trips')->links() }}
        </section>
        @endif

        @if($tab === 'legacy')
        <section id="legacy" class="bg-white border border-slate-300 p-4 space-y-3">
            <h3 class="font-bold text-sm uppercase">Lịch sử điều xe cũ</h3>
            <p class="text-slate-600">Thông tin giữ nguyên theo từng đơn. Khi lọc xe, lịch sử cũ được đối chiếu theo biển số đã ghi tại thời điểm điều xe.</p>
            @forelse($legacyAssignments as $assignment)
                <p class="border-b border-slate-100 py-2">{{ $assignment->scheduled_date?->format('d/m/Y') }} · <strong>{{ $assignment->vehicle_plate }}</strong> · {{ $assignment->driver_label }} · {{ $assignment->order?->order_code ?? '---' }} · {{ $assignment->order?->customer?->name ?? '---' }} · {{ $assignment->shipped_at ? 'Kho đã gửi '.$assignment->shipped_at->format('d/m/Y H:i') : 'Chưa gửi' }} @if($assignment->note) · {{ $assignment->note }} @endif</p>
            @empty<p class="text-slate-500">Không có lịch sử điều xe phù hợp.</p>@endforelse
            {{ $legacyAssignments->fragment('legacy')->links() }}
        </section>
        @endif

        @if($tab === 'services')
        <section id="services" class="bg-white border border-slate-300 p-4 space-y-3">
            <h3 class="font-bold text-sm uppercase">Lịch bảo dưỡng, sửa chữa, đăng kiểm, đổ nhiên liệu</h3>
            <p class="text-slate-600">Chi phí của lịch đổ nhiên liệu được ghi ở mục <a class="font-semibold text-blue-700 underline" href="{{ route('fleet.index', array_filter(['tab' => 'fuel', 'vehicle_id' => request('vehicle_id')])) }}">Nhiên liệu &amp; chi phí</a> để tránh tính hai lần.</p>
            @if($canManage)
                <details class="border border-slate-200 p-3"><summary class="cursor-pointer font-bold text-blue-700">Lập lịch công việc</summary>
                    <form method="POST" action="{{ route('fleet.services.store') }}" class="grid md:grid-cols-4 gap-3 mt-3">@csrf
                        <label>Xe *<select class="{{ $input }}" name="vehicle_id" required><option value="">Chọn xe</option>@foreach($vehicles->where('active', true) as $vehicle)<option value="{{ $vehicle->id }}">{{ $vehicle->plate }}</option>@endforeach</select></label>
                        <label>Loại *<select class="{{ $input }}" name="type">@foreach($serviceTypes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                        <label>Bắt đầu *<input class="{{ $input }}" type="datetime-local" name="starts_at" required></label>
                        <label>Kết thúc *<input class="{{ $input }}" type="datetime-local" name="ends_at" required></label>
                        <label class="md:col-span-2">Nội dung *<input class="{{ $input }}" name="description" maxlength="255" required></label>
                        <label class="md:col-span-2">Ghi chú<input class="{{ $input }}" name="note" maxlength="2000"></label>
                        <div><button class="{{ $button }}">Lập lịch</button></div>
                    </form>
                </details>
            @endif
            @forelse($services as $service)
                <div class="border border-slate-200 p-3 space-y-2">
                    <p><strong>{{ $service->vehicle->plate }} · {{ $serviceTypes[$service->type] }}</strong> · {{ $serviceStatuses[$service->status] }} · {{ $service->starts_at->format('d/m/Y H:i') }} – {{ $service->ends_at->format('d/m/Y H:i') }} · {{ $service->description }}</p>
                    <p>{{ $service->note }} @if($service->cost !== null) · Chi phí: {{ number_format($service->cost, 2, ',', '.') }} đ @endif @if($service->odometer_km !== null) · {{ number_format($service->odometer_km, 0, ',', '.') }} km @endif</p>
                    @if($canManage && in_array($service->status, ['planned', 'completed'], true))
                        <form method="POST" action="{{ route('fleet.services.update', $service) }}" class="flex flex-wrap items-end gap-2">@csrf @method('PATCH')
                            @if($service->type !== 'fuel')<label>Chi phí thực tế (đ)<input class="{{ $input }}" type="number" min="0" step="0.01" name="cost" value="{{ $service->cost }}"></label>@endif
                            <label>Số km lúc hoàn tất<input class="{{ $input }}" type="number" min="0" name="odometer_km" value="{{ $service->odometer_km }}"></label>
                            <button class="{{ $button }}" name="status" value="completed">{{ $service->status === 'completed' ? 'Lưu điều chỉnh' : 'Hoàn thành' }}</button>
                            @if($service->status === 'planned')<button class="px-3 py-2 bg-rose-700 text-white" name="status" value="cancelled">Hủy lịch</button>@endif
                        </form>
                    @endif
                </div>
            @empty<p class="text-slate-500">Chưa có lịch công việc.</p>@endforelse
            {{ $services->fragment('services')->links() }}
        </section>
        @endif

        @if($tab === 'fuel')
        <section id="fuel" class="bg-white border border-slate-300 p-4 space-y-3">
            <h3 class="font-bold text-sm uppercase">Nhiên liệu và chi phí</h3>
            <p class="font-semibold">Tổng nhiên liệu: {{ number_format($fuelCost, 2, ',', '.') }} đ · Công việc hoàn thành: {{ number_format($serviceCost, 2, ',', '.') }} đ · Tổng: {{ number_format($fuelCost + $serviceCost, 2, ',', '.') }} đ</p>
            @if($canManage)
                <details class="border border-slate-200 p-3"><summary class="cursor-pointer font-bold text-blue-700">Ghi lần đổ nhiên liệu</summary>
                    <form method="POST" action="{{ route('fleet.fuel.store') }}" class="grid md:grid-cols-5 gap-3 mt-3">@csrf
                        <label>Xe *<select class="{{ $input }}" name="vehicle_id" required><option value="">Chọn xe</option>@foreach($vehicles as $vehicle)<option value="{{ $vehicle->id }}">{{ $vehicle->plate }}</option>@endforeach</select></label>
                        <label>Ngày đổ *<input class="{{ $input }}" type="date" name="filled_on" value="{{ today()->toDateString() }}" required></label>
                        <label>Số km *<input class="{{ $input }}" type="number" min="0" name="odometer_km" required></label>
                        <label>Số lít *<input class="{{ $input }}" type="number" min="0.001" step="0.001" name="litres" required></label>
                        <label>Đơn giá / lít (đ) *<input class="{{ $input }}" type="number" min="0" step="0.01" name="unit_price" required></label>
                        <label class="md:col-span-4">Ghi chú<input class="{{ $input }}" name="note" maxlength="2000"></label>
                        <div class="flex items-end"><button class="{{ $button }}">Ghi nhận</button></div>
                    </form>
                </details>
            @endif
            @forelse($fuelEntries as $entry)
                <details class="border-b border-slate-100 py-2">
                    <summary class="cursor-pointer">{{ $entry->filled_on->format('d/m/Y') }} · <strong>{{ $entry->vehicle->plate }}</strong> · {{ number_format($entry->odometer_km, 0, ',', '.') }} km · {{ \App\Support\QuantityFormatter::format($entry->litres) }} lít × {{ number_format($entry->unit_price, 2, ',', '.') }} đ = <strong>{{ number_format($entry->total_cost, 2, ',', '.') }} đ</strong> @if($entry->note) · {{ $entry->note }} @endif</summary>
                    @if($canManage)
                        <form method="POST" action="{{ route('fleet.fuel.update', $entry) }}" class="grid md:grid-cols-5 gap-3 mt-3">@csrf @method('PUT')
                            <input type="hidden" name="vehicle_id" value="{{ $entry->vehicle_id }}">
                            <label>Ngày đổ *<input class="{{ $input }}" type="date" name="filled_on" value="{{ $entry->filled_on->format('Y-m-d') }}" required></label>
                            <label>Số km *<input class="{{ $input }}" type="number" min="0" name="odometer_km" value="{{ $entry->odometer_km }}" required></label>
                            <label>Số lít *<input class="{{ $input }}" type="number" min="0.001" step="0.001" name="litres" value="{{ $entry->litres }}" required></label>
                            <label>Đơn giá / lít (đ) *<input class="{{ $input }}" type="number" min="0" step="0.01" name="unit_price" value="{{ $entry->unit_price }}" required></label>
                            <label>Ghi chú<input class="{{ $input }}" name="note" value="{{ $entry->note }}" maxlength="2000"></label>
                            <div><button class="{{ $button }}">Lưu điều chỉnh</button></div>
                        </form>
                    @endif
                </details>
            @empty<p class="text-slate-500">Chưa có lần đổ nhiên liệu.</p>@endforelse
            {{ $fuelEntries->fragment('fuel')->links() }}
        </section>
        @endif
    </div>
    @push('scripts')
        <script>
            (() => {
                const url = new URL(window.location.href);
                const section = url.hash.slice(1);
                if (!url.searchParams.has('tab') && ['vehicles', 'trips', 'legacy', 'services', 'fuel'].includes(section)) {
                    url.searchParams.set('tab', section);
                    window.location.replace(url.href);
                }
            })();
        </script>
    @endpush
</x-app-layout>

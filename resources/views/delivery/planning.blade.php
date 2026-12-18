<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">Phân bổ xe giao hàng</h2>
            <span class="px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">Đơn đã đóng hàng</span>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-2">
            @if(session('success'))<div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-emerald-900 text-xs">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-rose-900 text-xs">{{ session('error') }}</div>@endif
            @if(session('warning'))<div class="p-3 bg-amber-50 border-l-4 border-amber-600 text-amber-900 text-xs"><strong>Cảnh báo lịch trùng (đã lưu; điều xe theo đơn chỉ ghi ngày):</strong><ul class="list-disc pl-4">@foreach(session('warning') as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>@endif
            @if($errors->any())
                <div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-rose-900 text-xs">
                    <ul class="list-disc pl-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="GET" action="{{ route('delivery-planning.index') }}" class="bg-white border border-slate-300 p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã đơn hoặc khách hàng..." class="w-full sm:max-w-md text-xs border-slate-300 rounded-none py-1.5">
                <div class="flex items-center gap-2">
                    <button type="submit" class="px-3 py-1.5 bg-slate-800 text-white text-xs font-bold uppercase hover:bg-slate-700">Tìm kiếm</button>
                    @if(request('search'))
                        <a href="{{ route('delivery-planning.index') }}" class="px-3 py-1.5 bg-slate-200 text-slate-700 text-xs font-bold uppercase hover:bg-slate-300">Xóa lọc</a>
                    @endif
                </div>
            </form>

            @forelse($orders as $order)
                @php $openAssignments = $order->deliveryAssignments->whereNull('shipped_at'); @endphp
                <section class="bg-white border border-slate-300">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 p-3 text-xs">
                        <div>
                            <strong class="font-mono text-sm text-blue-700">{{ $order->order_code }}</strong>
                            <span class="ml-2 font-semibold">{{ $order->customer->name ?? '---' }}</span>
                            <span class="ml-2 text-slate-500">{{ $order->province_city }}{{ $order->contact_person ? ' · '.$order->contact_person : '' }}</span>
                        </div>
                        <span>Hẹn giao {{ $order->delivery_date ? date('d/m/Y', strtotime($order->delivery_date)) : '---' }}</span>
                    </div>

                    <div class="p-3 space-y-2 text-xs">
                        @forelse($order->deliveryAssignments->sortByDesc('id') as $assignment)
                            <div class="flex flex-wrap items-center justify-between gap-2 border border-slate-200 p-2 {{ $assignment->shipped_at ? 'bg-slate-50 text-slate-500' : 'bg-blue-50/40' }}">
                                <div>
                                    <strong class="font-mono">{{ $assignment->vehicle_plate }}</strong>
                                    · Lái xe: {{ $assignment->driver_label }}{{ $assignment->driver_phone ? ' · '.$assignment->driver_phone : '' }}
                                    · Ngày giao: {{ $assignment->scheduled_date->format('d/m/Y') }}
                                    @if($assignment->note)<span class="text-slate-500">· {{ $assignment->note }}</span>@endif
                                </div>
                                @if(!$assignment->shipped_at && !$assignment->belongsToCurrentPacking($order))
                                    <span class="text-rose-700">Xe được phân bổ trước lần đóng hàng này; cần hủy và phân bổ lại.</span>
                                @endif
                                @if($assignment->shipped_at)
                                    <span class="text-[10px] font-semibold uppercase text-emerald-700">Đã xuất hàng {{ $assignment->shipped_at->format('d/m/Y H:i') }}</span>
                                @elseif($canManage)
                                    <form method="POST" action="{{ route('delivery-planning.unassign', $assignment) }}" data-confirm="{{ 'Hủy phân bổ xe này?' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="px-2 py-1 bg-rose-600 text-white text-[10px] font-bold uppercase hover:bg-rose-700">Hủy xe</button>
                                    </form>
                                @elseif($assignment->belongsToCurrentPacking($order))
                                    <span class="text-[10px] font-semibold uppercase text-blue-700">Chờ Kho xuất hàng</span>
                                @endif
                            </div>
                        @empty
                            <p class="font-semibold text-rose-700">Chưa phân bổ xe, Kho chưa thể xác nhận xuất hàng.</p>
                        @endforelse

                        @if($canManage && $openAssignments->isEmpty())
                            @php $restoreAssignment = (string) old('assignment_order_id') === (string) $order->id; @endphp
                            <form method="POST" action="{{ route('delivery-planning.assign', $order) }}" data-delivery-assignment class="grid grid-cols-1 gap-2 border-t border-slate-200 pt-3 md:grid-cols-4">
                                @csrf
                                <input type="hidden" name="assignment_order_id" value="{{ $order->id }}">
                                <label class="text-[10px] font-semibold uppercase text-slate-600">Chọn xe công ty
                                    <select name="vehicle_id" class="mt-1 w-full border-slate-300 rounded-none text-xs normal-case">
                                        <option value="">-- Nhập xe khác bên cạnh --</option>
                                        @foreach($vehicles as $vehicle)
                                            <option value="{{ $vehicle->id }}" data-driver-id="{{ $vehicle->driver_id }}" data-driver-name="{{ $vehicle->driver?->name }}" @selected($restoreAssignment && (string) old('vehicle_id') === (string) $vehicle->id)>{{ $vehicle->plate }} · {{ $vehicle->name }}{{ $vehicle->driver ? ' · '.$vehicle->driver->name : ' · Chưa gán tài xế' }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="text-[10px] font-semibold uppercase text-slate-600">Biển số xe khác (nếu không chọn xe công ty)
                                    <input name="vehicle_plate" maxlength="30" value="{{ $restoreAssignment ? old('vehicle_plate') : '' }}" class="mt-1 w-full border-slate-300 rounded-none text-xs font-mono normal-case">
                                </label>
                                <label class="text-[10px] font-semibold uppercase text-slate-600">Lái xe (nhân viên)
                                    <select name="driver_id" class="mt-1 w-full border-slate-300 rounded-none text-xs normal-case">
                                        <option value="">-- Chọn lái xe --</option>
                                        @foreach($drivers as $driver)<option value="{{ $driver->id }}" @selected($restoreAssignment && (string) old('driver_id') === (string) $driver->id)>{{ $driver->name }}</option>@endforeach
                                    </select>
                                </label>
                                <label class="text-[10px] font-semibold uppercase text-slate-600">Hoặc tên lái xe ngoài
                                    <input name="driver_name" maxlength="255" value="{{ $restoreAssignment ? old('driver_name') : '' }}" class="mt-1 w-full border-slate-300 rounded-none text-xs normal-case">
                                </label>
                                <label class="text-[10px] font-semibold uppercase text-slate-600">SĐT lái xe
                                    <input name="driver_phone" maxlength="30" value="{{ $restoreAssignment ? old('driver_phone') : '' }}" class="mt-1 w-full border-slate-300 rounded-none text-xs normal-case">
                                </label>
                                <label class="text-[10px] font-semibold uppercase text-slate-600">Ngày giao
                                    <input type="date" name="scheduled_date" value="{{ $restoreAssignment ? old('scheduled_date') : ($order->delivery_date ? date('Y-m-d', strtotime($order->delivery_date)) : now()->toDateString()) }}" required class="mt-1 w-full border-slate-300 rounded-none text-xs">
                                </label>
                                <label class="text-[10px] font-semibold uppercase text-slate-600">Ghi chú
                                    <input name="note" maxlength="1000" value="{{ $restoreAssignment ? old('note') : '' }}" class="mt-1 w-full border-slate-300 rounded-none text-xs normal-case">
                                </label>
                                <div class="flex items-end">
                                    <button class="w-full px-3 py-2 bg-blue-600 text-white text-[10px] font-bold uppercase hover:bg-blue-700">Phân bổ xe</button>
                                </div>
                                <p class="text-slate-500 md:col-span-4"><span data-driver-suggestion>Chọn xe để gợi ý tài xế phụ trách; bạn có thể chọn người khác.</span> <a class="font-semibold text-blue-700 underline" href="{{ route('fleet.index') }}">Quản lý xe công ty</a></p>
                            </form>
                        @endif
                    </div>
                </section>
            @empty
                <div class="bg-white border border-slate-300 p-8 text-center text-xs text-slate-500">Không có đơn nào đang chờ phân bổ xe giao hàng.</div>
            @endforelse

            <div class="p-3 bg-slate-50 border border-slate-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <x-per-page-select />
                @if($orders->hasPages()){{ $orders->links() }}@endif
            </div>
        </div>
    </div>
    @push('scripts')
        <script>
            document.querySelectorAll('[data-delivery-assignment]').forEach((form) => {
                const vehicle = form.querySelector('[name="vehicle_id"]');
                const driver = form.querySelector('[name="driver_id"]');
                const externalDriver = form.querySelector('[name="driver_name"]');
                const hint = form.querySelector('[data-driver-suggestion]');
                let suggestedSelection = false;

                const updateHint = () => {
                    const selected = vehicle.selectedOptions[0];
                    const suggestedName = selected?.dataset.driverName || '';
                    hint.textContent = suggestedName
                        ? `Tài xế phụ trách gợi ý: ${suggestedName}. Có thể chọn người khác.`
                        : (vehicle.value ? 'Xe chưa có tài xế gợi ý; hãy chọn hoặc nhập lái xe.' : 'Chọn xe để gợi ý tài xế phụ trách; bạn có thể chọn người khác.');
                };
                vehicle.addEventListener('change', () => {
                    const suggestedId = vehicle.selectedOptions[0]?.dataset.driverId || '';
                    updateHint();
                    if (!externalDriver.value.trim() && (!driver.value || suggestedSelection)) {
                        driver.value = suggestedId;
                        suggestedSelection = Boolean(driver.value);
                    }
                });
                driver.addEventListener('change', () => {
                    suggestedSelection = false;
                    if (driver.value) externalDriver.value = '';
                });
                externalDriver.addEventListener('input', () => {
                    if (externalDriver.value.trim()) {
                        driver.value = '';
                        suggestedSelection = false;
                    }
                });
                updateHint();
            });
        </script>
    @endpush
</x-app-layout>

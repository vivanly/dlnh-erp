<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">Đơn bán chờ Kho xác nhận tồn</h2>
                <p class="mt-1 text-xs text-slate-500">Đơn hẹn giao sớm được xếp trước; chọn lô theo gợi ý FEFO. Lô hết hạn hoặc chưa đủ QC/COA bị chặn; ngoại lệ cần ghi lý do.</p>
            </div>
            <span class="px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">{{ $orders->total() }} đơn</span>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-xs text-rose-900">{{ session('error') }}</div>@endif

            <form method="GET" action="{{ route('warehouse.sales-order-stock-checks') }}" class="bg-white border border-slate-300 p-3 flex gap-2">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã đơn, khách hàng hoặc sản phẩm..." class="w-full sm:max-w-md text-xs border-slate-300 rounded-none py-1.5">
                <button class="px-3 py-1.5 bg-slate-800 text-xs font-bold uppercase text-white hover:bg-slate-700">Tìm</button>
            </form>

            <div class="bg-white border border-slate-300 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead><tr class="bg-slate-200/80 border-b border-slate-300 text-[10px] uppercase text-slate-700"><th class="p-2.5 border-r">Đơn / Khách hàng</th><th class="p-2.5 border-r">Ngày nhận / Hẹn giao</th><th class="p-2.5 border-r">Sản phẩm / Nhu cầu</th><th class="p-2.5 border-r">Tồn khả dụng theo FEFO</th><th class="p-2.5">Chọn lô xác nhận</th></tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($orders as $order)
                            <tr class="align-top hover:bg-blue-50/30">
                                <td class="p-2.5 border-r"><strong class="font-mono text-blue-700">{{ $order->order_code }}</strong><span class="block">{{ $order->customer->name ?? '---' }}</span><span class="block text-[10px] text-slate-500">{{ $order->province_city }} · {{ $order->contact_person ?: '---' }}</span></td>
                                <td class="p-2.5 border-r">{{ date('d/m/Y', strtotime($order->order_date)) }}<span class="block text-slate-500">Hẹn {{ date('d/m/Y', strtotime($order->delivery_date)) }}</span></td>
                                <td class="p-2.5 border-r">
                                    @foreach($order->items as $item)
                                        <div class="mb-2 last:mb-0"><strong>{{ $item->product->name ?? '---' }}</strong><span class="block text-[10px] text-slate-500">{{ $item->product->sku ?? '---' }} · Cần {{ number_format((float) $item->quantity, 4) }} {{ $item->product->unit ?? '' }}</span></div>
                                    @endforeach
                                </td>
                                <td class="p-2.5 border-r">
                                    @foreach($order->items as $item)
                                        @php($availableQuantity = (float) $item->stock_check_available)
                                        <div class="mb-2 last:mb-0"><strong>{{ $item->product->name ?? '---' }}</strong><span class="block text-[10px] {{ $availableQuantity >= (float) $item->quantity ? 'text-emerald-700' : 'text-amber-700' }}">Khả dụng {{ number_format($availableQuantity, 4) }} / {{ number_format((float) $item->quantity, 4) }} {{ $item->product->unit ?? '' }}</span>
                                            @forelse($item->stock_check_lots as $lot)
                                                <span class="block text-[10px] text-slate-500">{{ $lot['type'] }} {{ $lot['code'] }} · còn khả dụng {{ number_format($lot['available_quantity'], 4) }} · HSD {{ $lot['exp_date'] ? date('d/m/Y', strtotime($lot['exp_date'])) : '---' }}</span>
                                            @empty
                                                <span class="block text-[10px] text-rose-600">Chưa có lô khả dụng</span>
                                            @endforelse
                                        </div>
                                    @endforeach
                                </td>
                                <td class="p-2.5">
                                    @if($canManageWarehouse)
                                    <form id="stock-check-{{ $order->id }}" method="POST" action="{{ route('warehouse.sales-order-stock-checks.confirm', $order) }}" onsubmit="return confirm('Lưu số lượng Kho xác nhận và giữ hàng theo FEFO nếu có?');">
                                        @csrf
                                    </form>
                                    @else
                                        <span class="text-slate-400">Chỉ xem</span>
                                    @endif
                                    @foreach($order->items as $item)
                                        @php($availableQuantity = (float) $item->stock_check_available)
                                        @php($alreadyReserved = (float) $item->warehouse_stock_confirmed_quantity)
                                        @php($remainingNeed = max(0, (float) $item->quantity - (float) $item->actual_quantity - $alreadyReserved))
                                        @php($suggestedQuantity = min($remainingNeed, $availableQuantity))
                                        <div class="mb-3 last:mb-0" data-lot-selection-group="{{ $item->id }}" data-stock-required="{{ max(0, (float) $item->quantity - (float) $item->actual_quantity) }}" data-stock-already-reserved="{{ $alreadyReserved }}">
                                            <strong class="block">{{ $item->product->name ?? '---' }}</strong>
                                            <span class="block text-[10px] text-slate-500">Còn cần {{ number_format($remainingNeed, 4) }} {{ $item->product->unit ?? '' }} · đã giữ {{ number_format($alreadyReserved, 4) }}</span>
                                            @forelse($item->stock_check_lots as $lot)
                                                @php($selectedLotQuantity = old('lot_quantities.' . $item->id . '.' . $lot['allocation_column'] . '.' . $lot['id'], $lot['suggested_quantity']))
                                                <label class="mt-1 flex items-center gap-1.5 text-[10px]">
                                                    <input form="stock-check-{{ $order->id }}" type="number"
                                                        name="lot_quantities[{{ $item->id }}][{{ $lot['allocation_column'] }}][{{ $lot['id'] }}]"
                                                        min="0" max="{{ number_format($lot['available_quantity'], 4, '.', '') }}" step="0.0001"
                                                        value="{{ number_format((float) $selectedLotQuantity, 4, '.', '') }}"
                                                        data-lot-selection="{{ $item->id }}"
                                                        data-stock-available="{{ $lot['available_quantity'] }}"
                                                        class="w-28 text-xs border-slate-300 rounded-none py-1">
                                                    <span>{{ $lot['type'] }} {{ $lot['code'] }} · HSD {{ $lot['exp_date'] ? date('d/m/Y', strtotime($lot['exp_date'])) : 'không có thông tin' }} · tối đa {{ number_format($lot['available_quantity'], 4) }} · FEFO {{ number_format($lot['suggested_quantity'], 4) }}</span>
                                                </label>
                                            @empty
                                                <span class="block text-[10px] text-rose-600">Chưa có lô đạt điều kiện khả dụng</span>
                                            @endforelse
                                            <input form="stock-check-{{ $order->id }}" type="hidden" name="confirmed_quantities[{{ $item->id }}]" value="{{ number_format($suggestedQuantity, 4, '.', '') }}" data-stock-total="{{ $item->id }}">
                                            <label class="mt-1 block text-[10px] text-slate-600">Lý do chọn khác gợi ý FEFO (bắt buộc nếu có):
                                                <input form="stock-check-{{ $order->id }}" type="text" name="fefo_override_reasons[{{ $item->id }}]" maxlength="1000" value="{{ old('fefo_override_reasons.' . $item->id) }}" class="mt-1 w-full text-xs border-slate-300 rounded-none py-1">
                                            </label>
                                            @if($item->priority_override_required)
                                                <span class="mt-1 block text-[10px] font-semibold text-amber-700">Đang cạnh tranh với đơn có hạn giao sớm hơn (nhu cầu trước: {{ number_format($item->earlier_backorder_need, 4) }}). Nếu xác nhận đơn này, phải ghi lý do.</span>
                                            @endif
                                            <label class="mt-1 block text-[10px] text-slate-600">Lý do ưu tiên đơn này thay cho đơn giao sớm hơn (nếu cần):
                                                <input form="stock-check-{{ $order->id }}" type="text" name="order_priority_override_reasons[{{ $item->id }}]" maxlength="1000" value="{{ old('order_priority_override_reasons.' . $item->id) }}" class="mt-1 w-full text-xs border-slate-300 rounded-none py-1">
                                            </label>
                                            <span class="block text-[10px]">Kho xác nhận bổ sung: <strong data-stock-confirmed="{{ $item->id }}">{{ number_format($suggestedQuantity, 4) }}</strong> {{ $item->product->unit ?? '' }}</span>
                                            <span role="status" data-stock-shortage="{{ $item->id }}" class="block text-[10px] font-semibold"></span>
                                        </div>
                                    @endforeach
                                    <button form="stock-check-{{ $order->id }}" class="mt-2 px-3 py-1.5 bg-blue-600 text-[10px] font-bold uppercase text-white hover:bg-blue-700">Xác nhận lô / chuyển kế hoạch</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">Không có đơn nào chờ Kho xác nhận tồn.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3 bg-slate-50 border border-slate-300 flex flex-wrap items-center justify-between gap-2">
                <x-per-page-select />
                @if($orders->hasPages()){{ $orders->links() }}@endif
            </div>
        </div>
    </div>
</x-app-layout>

@push('scripts')
    <script>
        document.querySelectorAll('[data-lot-selection-group]').forEach((group) => {
            const itemId = group.dataset.lotSelectionGroup;
            const inputs = group.querySelectorAll(`[data-lot-selection="${itemId}"]`);
            const totalInput = group.querySelector(`[data-stock-total="${itemId}"]`);
            const totalOutput = group.querySelector(`[data-stock-confirmed="${itemId}"]`);
            const shortageOutput = group.querySelector(`[data-stock-shortage="${itemId}"]`);
            const required = Number(group.dataset.stockRequired || 0);
            const alreadyReserved = Number(group.dataset.stockAlreadyReserved || 0);

            const updateTotal = () => {
                let total = 0;
                inputs.forEach((input) => {
                    const quantity = Number(input.value || 0);
                    const available = Number(input.dataset.stockAvailable || 0);
                    if (quantity > available) {
                        input.setCustomValidity('Số lượng không được vượt tồn khả dụng của lô.');
                    } else {
                        input.setCustomValidity('');
                    }
                    total += quantity;
                });
                totalInput.value = total.toFixed(4);
                totalOutput.textContent = total.toFixed(4);
                const shortage = Math.max(0, required - alreadyReserved - total);
                shortageOutput.textContent = shortage > 0 ? `Sau xác nhận còn thiếu ${shortage.toFixed(4)}` : 'Đủ hàng';
                shortageOutput.className = `block text-[10px] font-semibold ${shortage > 0 ? 'text-amber-700' : 'text-emerald-700'}`;
            };

            inputs.forEach((input) => input.addEventListener('input', updateTotal));
            updateTotal();
        });
    </script>
@endpush
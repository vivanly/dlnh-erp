<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-slate-800">Phân bổ thành phẩm cho đơn bán</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Hạn giao → FEFO → giữ hàng → chuyển kế hoạch nếu thiếu</p>
            </div>
            <span class="border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">
                {{ $orders->total() }} đơn chờ xử lý
            </span>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none space-y-2 px-2">
            @if(session('success'))
                <div class="border-l-4 border-emerald-600 bg-emerald-50 p-2.5 text-xs text-emerald-900">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="border-l-4 border-rose-600 bg-rose-50 p-2.5 text-xs text-rose-900">{{ session('error') }}</div>
            @endif

            <form method="GET" action="{{ route('warehouse.sales-order-stock-checks') }}" class="flex items-center gap-2 border border-slate-300 bg-white p-2">
                <svg class="ml-1 h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15z"/>
                </svg>
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Mã đơn / khách hàng / sản phẩm" class="w-full border-0 py-1.5 text-xs focus:border-blue-600 focus:ring-0">
                <button type="submit" class="shrink-0 bg-slate-800 px-3 py-1.5 text-xs font-bold uppercase text-white hover:bg-slate-700">Tìm</button>
                @if(request('search'))
                    <a href="{{ route('warehouse.sales-order-stock-checks') }}" class="shrink-0 border border-slate-300 px-3 py-1.5 text-xs font-bold uppercase text-slate-600 hover:bg-slate-50">Xóa</a>
                @endif
            </form>

            @forelse($orders as $order)
                @if($canManageWarehouse)
                    <form id="stock-check-{{ $order->id }}" method="POST" action="{{ route('warehouse.sales-order-stock-checks.confirm', $order) }}" data-confirm="Xác nhận giữ hàng theo các lô đã chọn?">
                        @csrf
                    </form>
                @endif

                @php
                    $orderFull = true;
                    foreach ($order->items as $summaryItem) {
                        if ($order->isMixOrder() && $summaryItem->line_type === 'DLT') {
                            continue;
                        }
                        $remaining = max(0, (float) $summaryItem->quantity - (float) $summaryItem->actual_quantity - (float) $summaryItem->warehouse_stock_confirmed_quantity);
                        if ($remaining > (float) $summaryItem->stock_check_available + 0.0001) {
                            $orderFull = false;
                        }
                    }
                @endphp

                <section class="border border-slate-300 bg-white">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-300 bg-slate-100 px-3 py-2">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                            <div>
                                <span class="text-[9px] font-bold uppercase text-slate-500">Đơn</span>
                                <strong class="ml-1 font-mono text-blue-700">{{ $order->order_code }}</strong>
                            </div>
                            <div>
                                <span class="text-[9px] font-bold uppercase text-slate-500">Khách hàng</span>
                                <strong class="ml-1 text-slate-800">{{ $order->customer->name ?? '---' }}</strong>
                            </div>
                            <div>
                                <span class="text-[9px] font-bold uppercase text-slate-500">Hẹn giao</span>
                                <strong class="ml-1 text-rose-700">{{ date('d/m/Y', strtotime($order->delivery_date)) }}</strong>
                            </div>
                            <span class="{{ $orderFull ? 'border-emerald-300 bg-emerald-50 text-emerald-700' : 'border-amber-300 bg-amber-50 text-amber-700' }} border px-2 py-0.5 text-[10px] font-bold uppercase">
                                {{ $orderFull ? 'Đủ tồn' : 'Thiếu tồn' }}
                            </span>
                        </div>

                        @if($canManageWarehouse)
                            <button form="stock-check-{{ $order->id }}" type="submit" class="bg-blue-700 px-3 py-1.5 text-xs font-bold uppercase text-white hover:bg-blue-800">
                                Xác nhận giữ hàng
                            </button>
                        @else
                            <span class="text-xs text-slate-400">Chỉ xem</span>
                        @endif
                    </div>

                    <div class="divide-y divide-slate-200">
                        @foreach($order->items as $item)
                            @continue($order->isMixOrder() && $item->line_type === 'DLT')
                            @php
                                $availableQuantity = (float) $item->stock_check_available;
                                $alreadyReserved = (float) $item->warehouse_stock_confirmed_quantity;
                                $remainingNeed = max(0, (float) $item->quantity - (float) $item->actual_quantity - $alreadyReserved);
                                $suggestedQuantity = min($remainingNeed, $availableQuantity);
                                $shortage = max(0, $remainingNeed - $suggestedQuantity);
                            @endphp

                            <section data-lot-selection-group="{{ $item->id }}" data-stock-required="{{ max(0, (float) $item->quantity - (float) $item->actual_quantity) }}" data-stock-already-reserved="{{ $alreadyReserved }}">
                                <div class="flex min-h-[68px] items-stretch border-b border-slate-200">
                                    <div class="flex min-w-[240px] flex-1 flex-col justify-center border-r border-slate-200 px-3 py-2">
                                        <div class="text-xs font-bold text-slate-800">{{ $item->product->name ?? '---' }}</div>
                                        <div class="mt-0.5 font-mono text-[10px] text-slate-500">{{ $item->product->sku ?? '---' }} · {{ $item->product->unit ?? '' }}</div>
                                    </div>
                                    <div class="flex w-[110px] shrink-0 flex-col justify-center border-r border-slate-200 px-2 py-2 text-right">
                                        <span class="block text-[9px] font-bold uppercase text-slate-500">Cần</span>
                                        <strong class="font-mono text-sm">{{ \App\Support\QuantityFormatter::format($item->quantity) }}</strong>
                                    </div>
                                    <div class="flex w-[110px] shrink-0 flex-col justify-center border-r border-slate-200 bg-blue-50/40 px-2 py-2 text-right">
                                        <span class="block text-[9px] font-bold uppercase text-slate-500">Đã giữ</span>
                                        <strong class="font-mono text-sm text-blue-700">{{ \App\Support\QuantityFormatter::format($alreadyReserved) }}</strong>
                                    </div>
                                    <div class="flex w-[110px] shrink-0 flex-col justify-center {{ $shortage > 0 ? 'bg-amber-50' : 'bg-emerald-50' }} border-r border-slate-200 px-2 py-2 text-right">
                                        <span class="block text-[9px] font-bold uppercase text-slate-500">Thiếu</span>
                                        <strong class="font-mono text-sm {{ $shortage > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ \App\Support\QuantityFormatter::format($shortage) }}</strong>
                                    </div>
                                    <div class="flex w-[150px] shrink-0 flex-col justify-center px-2 py-2 text-right">
                                        <span class="block text-[9px] font-bold uppercase text-slate-500">Tổng xác nhận giữ</span>
                                        <strong class="font-mono text-base text-slate-900" data-stock-confirmed="{{ $item->id }}">{{ \App\Support\QuantityFormatter::format($suggestedQuantity) }}</strong>
                                        <span role="status" data-stock-shortage="{{ $item->id }}" class="block text-[9px] font-semibold"></span>
                                    </div>
                                </div>

                                @if(count($item->stock_check_lots))
                                <div class="overflow-x-auto">
                                    <table class="w-full border-collapse text-[11px]">
                                        <thead class="border-b border-slate-200 bg-slate-50 text-[9px] uppercase text-slate-500">
                                            <tr>
                                                <th class="w-10 px-2 py-1.5 text-center">Ưu tiên</th>
                                                <th class="px-2 py-1.5 text-left">Số lô / loại lô</th>
                                                <th class="px-2 py-1.5 text-left">NSX</th>
                                                <th class="px-2 py-1.5 text-left">HSD</th>
                                                <th class="px-2 py-1.5 text-right">Tồn khả dụng</th>
                                                <th class="px-2 py-1.5 text-right">Gợi ý FEFO</th>
                                                <th class="w-28 px-2 py-1.5 text-right">Giữ cho đơn</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach($item->stock_check_lots as $lot)
                                                @php($selectedLotQuantity = old('lot_quantities.' . $item->id . '.' . $lot['allocation_column'] . '.' . $lot['id'], $lot['suggested_quantity']))
                                                <tr class="{{ $loop->first ? 'bg-blue-50/50' : 'hover:bg-slate-50' }}">
                                                    <td class="px-2 py-1.5 text-center">
                                                        <span class="{{ $loop->first ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 text-slate-600' }} inline-flex min-w-7 justify-center border px-1 py-0.5 text-[9px] font-bold">
                                                            {{ $loop->first ? 'FEFO1' : $loop->iteration }}
                                                        </span>
                                                    </td>
                                                    <td class="px-2 py-1.5">
                                                        <strong class="font-mono text-slate-800">{{ $lot['code'] }}</strong>
                                                        <span class="ml-1 text-slate-500">{{ $lot['type'] }}</span>
                                                    </td>
                                                    <td class="px-2 py-1.5 text-slate-600">{{ $lot['mfg_date'] ? date('d/m/Y', strtotime($lot['mfg_date'])) : '---' }}</td>
                                                    <td class="px-2 py-1.5 {{ $lot['exp_date'] ? 'font-semibold text-slate-800' : 'text-slate-400' }}">{{ $lot['exp_date'] ? date('d/m/Y', strtotime($lot['exp_date'])) : '---' }}</td>
                                                    <td class="px-2 py-1.5 text-right font-mono">{{ \App\Support\QuantityFormatter::format($lot['available_quantity']) }}</td>
                                                    <td class="px-2 py-1.5 text-right font-mono font-semibold text-blue-700">{{ \App\Support\QuantityFormatter::format($lot['suggested_quantity']) }}</td>
                                                    <td class="px-2 py-1.5 text-right">
                                                        <input form="stock-check-{{ $order->id }}" type="number"
                                                            name="lot_quantities[{{ $item->id }}][{{ $lot['allocation_column'] }}][{{ $lot['id'] }}]"
                                                            min="0" max="{{ number_format($lot['available_quantity'], 4, '.', '') }}" step="0.0001"
                                                            value="{{ number_format((float) $selectedLotQuantity, 4, '.', '') }}"
                                                            data-lot-selection="{{ $item->id }}" data-stock-available="{{ $lot['available_quantity'] }}"
                                                            class="w-24 border-slate-300 py-1 text-right font-mono text-xs focus:border-blue-600 focus:ring-blue-600">
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @else
                                    <div class="border-t border-slate-100 px-3 py-2 text-[10px] text-rose-700">
                                        Không có lô QA ban hành cho đúng mã SKU {{ $item->product->sku ?? '' }} trong danh mục thành phẩm
                                    </div>
                                @endif

                                <input form="stock-check-{{ $order->id }}" type="hidden" name="confirmed_quantities[{{ $item->id }}]" value="{{ number_format($suggestedQuantity, 4, '.', '') }}" data-stock-total="{{ $item->id }}">

                                @if($item->stock_check_lots)
                                    <div class="grid gap-2 border-t border-slate-100 bg-slate-50/70 px-3 py-1.5 md:grid-cols-2">
                                        <label class="text-[10px] font-semibold text-slate-600">
                                            Lý do chọn khác FEFO
                                            <input form="stock-check-{{ $order->id }}" type="text" name="fefo_override_reasons[{{ $item->id }}]" maxlength="1000" value="{{ old('fefo_override_reasons.' . $item->id) }}" class="mt-1 w-full border-slate-300 py-1 text-xs" placeholder="Bắt buộc nếu đổi thứ tự gợi ý">
                                        </label>
                                        @if($item->priority_override_required)
                                            <label class="text-[10px] font-semibold text-amber-800">
                                                Lý do ưu tiên đơn này
                                                <input form="stock-check-{{ $order->id }}" type="text" name="order_priority_override_reasons[{{ $item->id }}]" maxlength="1000" value="{{ old('order_priority_override_reasons.' . $item->id) }}" class="mt-1 w-full border-amber-300 py-1 text-xs" placeholder="Đang cạnh tranh với đơn hẹn giao sớm hơn">
                                            </label>
                                        @endif
                                    </div>
                                @endif
                            </section>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="border border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Không có đơn nào chờ Kho xác nhận tồn.</div>
            @endforelse

            <div class="flex flex-wrap items-center justify-between gap-2 border border-slate-300 bg-slate-50 p-2">
                <x-per-page-select />
                @if($orders->hasPages())
                    {{ $orders->links() }}
                @endif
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
                    input.setCustomValidity(quantity > available ? 'Số lượng không được vượt tồn khả dụng của lô.' : '');
                    total += quantity;
                });
                totalInput.value = total.toFixed(4);
                totalOutput.textContent = total.toFixed(4);
                const shortage = Math.max(0, required - alreadyReserved - total);
                shortageOutput.textContent = shortage > 0 ? `Thiếu ${shortage.toFixed(4)}` : 'Đủ hàng';
                shortageOutput.className = `block text-[9px] font-semibold ${shortage > 0 ? 'text-amber-700' : 'text-emerald-700'}`;
            };

            inputs.forEach((input) => input.addEventListener('input', updateTotal));
            updateTotal();
        });
    </script>
@endpush

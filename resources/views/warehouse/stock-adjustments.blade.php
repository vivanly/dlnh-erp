<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-500">Kho vận</p>
            <h1 class="mt-0.5 text-lg font-bold tracking-tight text-slate-900">Phiếu điều chỉnh kho</h1>
        </div>
    </x-slot>

    <div class="space-y-3 px-2 py-2">
        @if(session('success'))
            <div class="border border-emerald-300 bg-emerald-50 p-3 text-xs font-semibold text-emerald-800" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="border border-rose-300 bg-rose-50 p-3 text-xs font-semibold text-rose-800" role="alert">{{ session('error') }}</div>
        @endif
        @if($reservationWarnings->isNotEmpty())
            <div class="border border-amber-400 bg-amber-50 p-3 text-xs text-amber-900" role="alert">
                <p class="font-bold">Cảnh báo: tồn lô sau điều chỉnh không đủ cho số lượng đang giữ.</p>
                @foreach($reservationWarnings as $warning)
                    <p class="mt-1">{{ $warning['product_name'] }} · Lô {{ $warning['batch_number'] }} · thiếu tổng cộng {{ \App\Support\QuantityFormatter::format($warning['shortage']) }} {{ $warning['unit'] }}.
                        @if($warning['orders']->isNotEmpty())
                            Đơn liên quan:
                            @foreach($warning['orders'] as $affectedOrder)
                                <a class="font-bold underline" href="{{ route('orders.show', $affectedOrder) }}">{{ $affectedOrder->order_code }}</a>{{ $loop->last ? '.' : ', ' }}
                            @endforeach
                        @endif
                        @if($warning['productionOrders']->isNotEmpty())
                            Lệnh sản xuất liên quan:
                            @foreach($warning['productionOrders'] as $productionOrder)
                                <span class="font-bold">{{ $productionOrder->production_code }}</span>{{ $loop->last ? '.' : ', ' }}
                            @endforeach
                        @endif
                    </p>
                @endforeach
                <p class="mt-1">Kiểm tra và xử lý các đơn liên quan; hệ thống không tự thay đổi số lượng đã giữ.</p>
            </div>
        @endif
        @if($errors->any())
            <div class="border border-rose-300 bg-rose-50 p-3 text-xs text-rose-800" role="alert">
                <p class="font-bold">Không thể lập phiếu:</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if($canManageWarehouse)
        <form id="stock-adjustment-form" method="POST" action="{{ route('warehouse.stock-adjustments.store') }}" class="space-y-3 border border-slate-300 bg-white p-3" onsubmit="event.preventDefault(); document.getElementById('confirm-stock-adjustment').showModal();">
            @csrf
            <div>
                <h2 class="text-sm font-bold text-slate-800">Lập phiếu hao hụt</h2>
                <p class="mt-1 text-xs text-slate-500">Áp dụng cho lô đã nhập kho thuộc DLT, NL, PL, TD, BB và thành phẩm; không gồm hàng chờ nhập hoặc kho tạm. Tồn lô được kiểm tra lại trước khi ghi nhận.</p>
                @if($stockOptions->isEmpty())
                    <p class="mt-2 text-xs font-semibold text-amber-700">Hiện chưa có lô nào còn số lượng để điều chỉnh.</p>
                @endif
            </div>

            <div class="grid gap-3 md:grid-cols-2">
                <label class="block text-xs font-semibold text-slate-700">
                    Lý do điều chỉnh
                    <input name="reason" value="{{ old('reason', 'Hao hụt trong quá trình bảo quản, lưu trữ') }}" required maxlength="500" class="mt-1 w-full border-slate-300 text-xs">
                </label>
                <label class="block text-xs font-semibold text-slate-700">
                    Ghi chú
                    <input name="note" value="{{ old('note') }}" maxlength="2000" class="mt-1 w-full border-slate-300 text-xs" placeholder="Thông tin kiểm kê, vị trí hoặc biên bản liên quan">
                </label>
            </div>

            <div id="adjustment-rows" class="space-y-2">
                @php($oldItems = old('items', [['stock_key' => '', 'quantity' => '']]))
                @foreach($oldItems as $index => $oldItem)
                    <div class="adjustment-row grid gap-2 rounded border border-slate-200 bg-slate-50 p-2 md:grid-cols-[minmax(0,1fr)_9rem_2rem]">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600">Kho / hàng hóa / lô</label>
                            <select name="items[{{ $index }}][stock_key]" required class="adjustment-stock mt-1 w-full border-slate-300 text-xs">
                                <option value="">-- Chọn lô tồn --</option>
                                @foreach($stockOptions->groupBy('category') as $category => $options)
                                    <optgroup label="{{ $category }}">
                                        @foreach($options as $option)
                                            <option value="{{ $option['key'] }}" data-balance="{{ $option['balance'] }}" data-unit="{{ $option['unit'] }}" @selected(($oldItem['stock_key'] ?? '') === $option['key'])>
                                                {{ $option['name'] }}{{ $option['sku'] ? ' · '.$option['sku'] : '' }} · {{ $option['lot'] }} · Còn {{ \App\Support\QuantityFormatter::format($option['balance']) }} {{ $option['unit'] }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <p class="adjustment-balance mt-1 text-[11px] text-slate-500">Tồn hiện tại: --</p>
                        </div>
                        <label class="block text-[11px] font-semibold text-slate-600">
                            Số lượng hao hụt
                            <input type="number" name="items[{{ $index }}][quantity]" value="{{ $oldItem['quantity'] ?? '' }}" min="0.0001" step="0.0001" required class="adjustment-quantity mt-1 w-full border-slate-300 text-right font-mono text-xs">
                        </label>
                        <button type="button" class="remove-adjustment-row inline-flex h-8 w-8 self-end justify-self-end items-center justify-center rounded border border-rose-200 bg-white text-xs font-bold text-rose-600 hover:bg-slate-100 hover:text-rose-700" aria-label="Xóa dòng này" title="Xóa dòng này">×</button>
                    </div>
                @endforeach
            </div>

            <template id="adjustment-row-template">
                <div class="adjustment-row grid gap-2 rounded border border-slate-200 bg-slate-50 p-2 md:grid-cols-[minmax(0,1fr)_9rem_2rem]">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600">Kho / hàng hóa / lô</label>
                        <select name="items[__INDEX__][stock_key]" required class="adjustment-stock mt-1 w-full border-slate-300 text-xs">
                            <option value="">-- Chọn lô tồn --</option>
                            @foreach($stockOptions->groupBy('category') as $category => $options)
                                <optgroup label="{{ $category }}">
                                    @foreach($options as $option)
                                        <option value="{{ $option['key'] }}" data-balance="{{ $option['balance'] }}" data-unit="{{ $option['unit'] }}">
                                            {{ $option['name'] }}{{ $option['sku'] ? ' · '.$option['sku'] : '' }} · {{ $option['lot'] }} · Còn {{ \App\Support\QuantityFormatter::format($option['balance']) }} {{ $option['unit'] }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <p class="adjustment-balance mt-1 text-[11px] text-slate-500">Tồn hiện tại: --</p>
                    </div>
                    <label class="block text-[11px] font-semibold text-slate-600">
                        Số lượng hao hụt
                        <input type="number" name="items[__INDEX__][quantity]" min="0.0001" step="0.0001" required class="adjustment-quantity mt-1 w-full border-slate-300 text-right font-mono text-xs">
                    </label>
                    <button type="button" class="remove-adjustment-row inline-flex h-8 w-8 self-end justify-self-end items-center justify-center rounded border border-rose-200 bg-white text-xs font-bold text-rose-600 hover:bg-slate-100 hover:text-rose-700" aria-label="Xóa dòng này" title="Xóa dòng này">×</button>
                </div>
            </template>

            <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3">
                <button type="button" id="add-adjustment-row" class="rounded border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">+ Thêm hàng hóa / lô</button>
                <button type="submit" class="rounded bg-blue-700 px-4 py-2 text-xs font-bold text-white hover:bg-blue-800">Lập phiếu và trừ tồn</button>
            </div>
        </form>

        <dialog id="confirm-stock-adjustment" class="erp-form-modal w-[min(32rem,calc(100%-2rem))] max-h-[90vh] p-0" aria-labelledby="confirm-stock-adjustment-title">
            <div class="space-y-3 p-4">
                <h3 id="confirm-stock-adjustment-title" class="text-sm font-bold text-slate-900">Xác nhận lập phiếu</h3>
                <p class="text-xs text-slate-600">Lập phiếu hao hụt và ghi giảm tồn kho theo các lô đã chọn?</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                    <button type="button" class="border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100" onclick="this.closest('dialog').close()">Hủy</button>
                    <button type="button" id="confirm-stock-adjustment-submit" class="border border-blue-700 bg-blue-600 px-3 py-2 text-xs font-bold text-white hover:bg-blue-700">Xác nhận trừ tồn</button>
                </div>
            </div>
        </dialog>
        @endif

        <section class="overflow-x-auto border border-slate-300 bg-white">
            <div class="border-b border-slate-300 bg-slate-100 p-3 text-xs font-bold uppercase text-slate-700">Lịch sử phiếu điều chỉnh kho</div>
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-300 bg-slate-50 font-bold uppercase text-slate-600">
                    <tr>
                        <th class="p-2">Số phiếu / ngày</th>
                        <th class="p-2">Lý do / người lập</th>
                        <th class="p-2">Chi tiết điều chỉnh</th>
                        <th class="p-2">Trạng thái / thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($adjustments as $adjustment)
                        <tr class="align-top">
                            <td class="whitespace-nowrap p-2 font-mono font-semibold text-blue-700">
                                {{ $adjustment->adjustment_number }}
                                <span class="block text-[10px] font-normal text-slate-500">{{ $adjustment->created_at?->format('d/m/Y H:i') }}</span>
                            </td>
                            <td class="p-2">
                                {{ $adjustment->reason }}
                                <span class="block text-[10px] text-slate-500">{{ $adjustment->user->name ?? '---' }}{{ $adjustment->note ? ' · '.$adjustment->note : '' }}</span>
                            </td>
                            <td class="space-y-1 p-2">
                                @foreach($adjustment->items as $item)
                                    <div>
                                        <span class="font-semibold">{{ $item->location_label }}</span> · {{ $item->item_name }}
                                        <span class="text-slate-500">{{ $item->lot_label }}</span>
                                        <span class="font-mono font-semibold text-rose-700">-{{ \App\Support\QuantityFormatter::format($item->quantity) }} {{ $item->unit }}</span>
                                        <span class="text-slate-500">(tồn trước {{ \App\Support\QuantityFormatter::format($item->balance_before) }})</span>
                                    </div>
                                @endforeach
                            </td>
                            <td class="min-w-52 p-2">
                                <a href="{{ route('warehouse.stock-adjustments.print', $adjustment) }}" target="_blank" rel="noopener" class="mr-2 inline-block border border-blue-200 bg-white px-2 py-1 text-[11px] font-semibold text-blue-700 hover:bg-blue-50">In phiếu</a>
                                @if($adjustment->cancelled_at)
                                    <span class="font-bold text-rose-700">Đã hủy</span>
                                    <span class="block text-[10px] text-slate-500">
                                        {{ $adjustment->cancelled_at->format('d/m/Y H:i') }} · {{ $adjustment->cancelledBy->name ?? '---' }}
                                    </span>
                                    <span class="mt-1 block text-slate-600">{{ $adjustment->cancellation_reason }}</span>
                                @elseif($canManageWarehouse)
                                    <button type="button" class="border border-rose-200 bg-white px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-slate-100" onclick="document.getElementById('cancel-adjustment-{{ $adjustment->id }}').showModal()">Hủy phiếu</button>
                                    <dialog id="cancel-adjustment-{{ $adjustment->id }}" class="erp-form-modal w-[min(32rem,calc(100%-2rem))] max-h-[90vh] p-0">
                                        <form method="POST" action="{{ route('warehouse.stock-adjustments.cancel', $adjustment) }}" class="space-y-3 p-4">
                                            @csrf
                                            <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-2">
                                                <div>
                                                    <h3 class="text-sm font-bold text-slate-900">Hủy phiếu {{ $adjustment->adjustment_number }}</h3>
                                                    <p class="mt-1 text-xs text-slate-600">Hệ thống sẽ hoàn lại tồn và lưu lý do hủy trong lịch sử.</p>
                                                </div>
                                                <button type="button" class="shrink-0 border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100" onclick="this.closest('dialog').close()">Đóng</button>
                                            </div>
                                            <label class="block text-xs font-semibold text-slate-700">
                                                Lý do hủy
                                                <textarea name="cancellation_reason" required maxlength="2000" rows="3" class="mt-1 w-full border-slate-300 text-xs" placeholder="Nhập lý do hủy phiếu"></textarea>
                                            </label>
                                            <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                                                <button type="button" class="border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100" onclick="this.closest('dialog').close()">Đóng</button>
                                                <button type="submit" class="border border-rose-700 bg-rose-600 px-3 py-2 text-xs font-bold text-white hover:bg-rose-700">Xác nhận hủy</button>
                                            </div>
                                        </form>
                                    </dialog>
                                @else
                                    <span class="text-slate-500">Đã ghi sổ</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-5 text-center text-slate-500">Chưa có phiếu điều chỉnh kho.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="border-t border-slate-200 p-2">{{ $adjustments->links() }}</div>
        </section>
    </div>

    <script>
        (function () {
            var rows = document.getElementById('adjustment-rows');
            if (!rows) return;
            var nextIndex = rows.querySelectorAll('.adjustment-row').length;
            var template = document.getElementById('adjustment-row-template');
            var form = document.getElementById('stock-adjustment-form');

            document.getElementById('confirm-stock-adjustment-submit').addEventListener('click', function () {
                if (!form.reportValidity()) {
                    document.getElementById('confirm-stock-adjustment').close();
                    return;
                }
                this.disabled = true;
                form.submit();
            });

            function updateRow(row) {
                var select = row.querySelector('.adjustment-stock');
                var option = select.options[select.selectedIndex];
                var quantity = row.querySelector('.adjustment-quantity');
                var balance = row.querySelector('.adjustment-balance');
                if (!option || !option.value) {
                    quantity.removeAttribute('max');
                    balance.textContent = 'Tồn hiện tại: --';
                    return;
                }
                quantity.max = option.dataset.balance;
                balance.textContent = 'Tồn hiện tại: ' + Number(option.dataset.balance).toLocaleString('vi-VN', { maximumFractionDigits: 4 }) + ' ' + option.dataset.unit;
            }

            rows.addEventListener('change', function (event) {
                if (event.target.classList.contains('adjustment-stock')) updateRow(event.target.closest('.adjustment-row'));
            });
            rows.addEventListener('click', function (event) {
                if (!event.target.classList.contains('remove-adjustment-row')) return;
                var row = event.target.closest('.adjustment-row');
                if (rows.querySelectorAll('.adjustment-row').length > 1) row.remove();
                else {
                    row.querySelector('.adjustment-stock').value = '';
                    row.querySelector('.adjustment-quantity').value = '';
                    updateRow(row);
                }
            });
            document.getElementById('add-adjustment-row').addEventListener('click', function () {
                var row = template.content.firstElementChild.cloneNode(true);
                row.querySelectorAll('[name]').forEach(function (field) {
                    field.name = field.name.replace('__INDEX__', nextIndex);
                });
                nextIndex += 1;
                rows.appendChild(row);
            });
            rows.querySelectorAll('.adjustment-row').forEach(updateRow);
        })();
    </script>
</x-app-layout>

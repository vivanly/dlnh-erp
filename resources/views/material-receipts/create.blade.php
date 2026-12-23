<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">
                Lập phiếu nhập tạm (PO: <span class="font-mono text-blue-600">{{ $purchaseOrder->po_number }}</span>)
            </h2>
            <a href="{{ route('warehouse.purchase-orders') }}" class="px-3 py-1.5 bg-slate-200 border border-slate-300 font-bold text-xs text-slate-700 uppercase hover:bg-slate-300 transition">Quay lại</a>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="mx-auto max-w-7xl space-y-3">
            @if(session('error'))<div class="border border-rose-300 bg-rose-50 p-2 text-xs font-semibold text-rose-700">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="border border-rose-300 bg-rose-50 p-2 text-xs font-semibold text-rose-700">{{ $errors->first() }}</div>@endif
            <form action="{{ route('material-receipts.store', $purchaseOrder) }}" method="POST" class="space-y-3">
                @csrf
                <div class="border border-blue-200 bg-blue-50 px-3 py-2 text-xs leading-relaxed text-blue-900">
                    Chỉ nhập hàng thực tế đã giao. Hàng tiếp nhận chuyển sang QC kiểm tra cảm quan; hàng không tiếp nhận được trả ngay và vẫn chờ NCC giao lại. Hàng chưa giao không cần nhập. Giảm số lượng tiếp nhận nếu đợt giao chưa đủ hoặc có hàng trả ngay.
                </div>
                <div class="space-y-3">
                    @foreach($items as $item)
                        @php
                            $isRaw = \App\Models\CatalogItem::normalizeType($item->material_type) === 'raw_material';
                            $oldLots = old('items.'.$item->id.'.lots');
                            $lotRows = is_array($oldLots) && $oldLots ? $oldLots : [[
                                'quantity' => $item->remaining_quantity,
                                'batch_number' => '',
                                'mfg_date' => '',
                                'exp_date' => '',
                            ]];
                            $initialReceived = $isRaw && $item->remaining_quantity > 0
                                ? array_sum(array_map(fn ($lot) => is_array($lot) ? (float) ($lot['quantity'] ?? 0) : 0, $lotRows))
                                : (float) old('items.'.$item->id.'.received_quantity', $item->remaining_quantity);
                        @endphp
                        <section class="border border-slate-300 bg-white" data-receipt-item data-remaining="{{ $item->remaining_quantity }}" data-unit="{{ $item->unit }}">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-3 py-2">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-800">{{ $item->catalog_item->name ?? '---' }}</h3>
                                    <p class="text-xs text-slate-500">{{ $item->item_type_label }} · <span class="font-mono">{{ $item->catalog_item->sku ?? '' }}</span></p>
                                </div>
                                <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600">
                                    <span>SL theo PO: <strong class="font-mono text-slate-800">{{ \App\Support\QuantityFormatter::format($item->quantity) }} {{ $item->unit }}</strong></span>
                                    <span>Còn xử lý: <strong class="font-mono text-blue-700">{{ \App\Support\QuantityFormatter::format($item->remaining_quantity) }} {{ $item->unit }}</strong></span>
                                </div>
                            </div>
                            <div class="space-y-3 p-3">
                                @if($isRaw)
                                    <div>
                                        <input type="hidden" name="items[{{ $item->id }}][received_quantity]" value="{{ number_format($initialReceived, 4, '.', '') }}" data-received-total data-accepted-quantity>
                                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <h4 class="font-bold uppercase tracking-wide text-slate-700">Lô tiếp nhận</h4>
                                            <span class="text-slate-600">Tổng tiếp nhận: <strong class="font-mono text-blue-700" data-total-label data-unit="{{ $item->unit }}">{{ \App\Support\QuantityFormatter::format($initialReceived) }} {{ $item->unit }}</strong></span>
                                        </div>
                                        @if($item->remaining_quantity > 0)
                                            <div class="space-y-2" data-lot-list data-next-index="{{ max(array_map('intval', array_keys($lotRows))) + 1 }}">
                                                @foreach($lotRows as $index => $lot)
                                                    <div class="border border-slate-200 bg-slate-50 p-2" data-lot-row>
                                                        <div class="mb-2 flex items-center justify-between text-xs font-bold text-slate-600">
                                                            <span data-lot-label>Lô {{ $loop->iteration }}</span>
                                                            <button type="button" class="text-rose-700 hover:underline" data-remove-lot>Xóa lô</button>
                                                        </div>
                                                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                                            <label class="block min-w-0 text-xs font-medium text-slate-600">Số lượng ({{ $item->unit }})
                                                                <input type="number" name="items[{{ $item->id }}][lots][{{ $index }}][quantity]" value="{{ $lot['quantity'] ?? '' }}" min="0" max="{{ $item->remaining_quantity }}" step="0.0001" class="mt-1 w-full border-slate-300 py-1 font-mono text-xs" data-lot-quantity>
                                                            </label>
                                                            <label class="block min-w-0 text-xs font-medium text-slate-600">Số lô nhà sản xuất
                                                                <input type="text" name="items[{{ $item->id }}][lots][{{ $index }}][batch_number]" value="{{ $lot['batch_number'] ?? '' }}" maxlength="255" required class="mt-1 w-full border-slate-300 py-1 font-mono text-xs" data-lot-field>
                                                            </label>
                                                            <label class="block min-w-0 text-xs font-medium text-slate-600">Ngày sản xuất
                                                                <input type="date" name="items[{{ $item->id }}][lots][{{ $index }}][mfg_date]" value="{{ $lot['mfg_date'] ?? '' }}" required class="mt-1 w-full border-slate-300 py-1 text-xs" data-lot-field data-mfg-date>
                                                            </label>
                                                            <label class="block min-w-0 text-xs font-medium text-slate-600">Hạn sử dụng
                                                                <input type="date" name="items[{{ $item->id }}][lots][{{ $index }}][exp_date]" value="{{ $lot['exp_date'] ?? '' }}" required class="mt-1 w-full border-slate-300 py-1 text-xs" data-lot-field data-exp-date>
                                                            </label>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                            <button type="button" class="mt-2 border border-blue-200 bg-blue-50 px-2 py-1 text-xs font-bold text-blue-700 hover:bg-blue-100" data-add-lot>+ Thêm lô thứ {{ count($lotRows) + 1 }}</button>
                                            <template data-lot-template>
                                                <div class="border border-slate-200 bg-slate-50 p-2" data-lot-row>
                                                    <div class="mb-2 flex items-center justify-between text-xs font-bold text-slate-600">
                                                        <span data-lot-label></span>
                                                        <button type="button" class="text-rose-700 hover:underline" data-remove-lot>Xóa lô</button>
                                                    </div>
                                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                                        <label class="block min-w-0 text-xs font-medium text-slate-600">Số lượng ({{ $item->unit }})
                                                            <input type="number" name="items[{{ $item->id }}][lots][__INDEX__][quantity]" value="0" min="0" max="{{ $item->remaining_quantity }}" step="0.0001" class="mt-1 w-full border-slate-300 py-1 font-mono text-xs" data-lot-quantity>
                                                        </label>
                                                        <label class="block min-w-0 text-xs font-medium text-slate-600">Số lô nhà sản xuất
                                                            <input type="text" name="items[{{ $item->id }}][lots][__INDEX__][batch_number]" maxlength="255" class="mt-1 w-full border-slate-300 py-1 font-mono text-xs" data-lot-field>
                                                        </label>
                                                        <label class="block min-w-0 text-xs font-medium text-slate-600">Ngày sản xuất
                                                            <input type="date" name="items[{{ $item->id }}][lots][__INDEX__][mfg_date]" class="mt-1 w-full border-slate-300 py-1 text-xs" data-lot-field data-mfg-date>
                                                        </label>
                                                        <label class="block min-w-0 text-xs font-medium text-slate-600">Hạn sử dụng
                                                            <input type="date" name="items[{{ $item->id }}][lots][__INDEX__][exp_date]" class="mt-1 w-full border-slate-300 py-1 text-xs" data-lot-field data-exp-date>
                                                        </label>
                                                    </div>
                                                </div>
                                            </template>
                                        @else
                                            <p class="text-xs text-slate-500">Không còn lượng cần xử lý.</p>
                                        @endif
                                    </div>
                                @endif
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                    @if(!$isRaw)
                                        <label class="block min-w-0 text-xs font-medium text-slate-600">SL tiếp nhận ({{ $item->unit }})
                                            <input type="number" min="0" max="{{ $item->remaining_quantity }}" step="0.01" name="items[{{ $item->id }}][received_quantity]" value="{{ old('items.'.$item->id.'.received_quantity', $item->remaining_quantity) }}" class="mt-1 w-full border-slate-300 py-1 font-mono text-xs" data-accepted-quantity required>
                                        </label>
                                    @endif
                                    <label class="block min-w-0 text-xs font-medium text-slate-600">SL không tiếp nhận · chờ giao lại ({{ $item->unit }})
                                        <input type="number" min="0" max="{{ $item->remaining_quantity }}" step="0.0001" name="items[{{ $item->id }}][returned_quantity]" value="{{ old('items.'.$item->id.'.returned_quantity', 0) }}" class="mt-1 w-full border-slate-300 py-1 font-mono text-xs text-rose-600" data-refused-quantity required>
                                    </label>
                                    <label class="block min-w-0 text-xs font-medium text-slate-600 sm:col-span-2">Ghi chú
                                        <input type="text" name="items[{{ $item->id }}][note]" value="{{ old('items.'.$item->id.'.note') }}" class="mt-1 w-full border-slate-300 py-1 text-xs">
                                    </label>
                                </div>
                                <div class="border-t border-slate-200 pt-2 text-xs text-slate-600">
                                    Còn chờ giao sau phiếu: <strong class="font-mono text-orange-800" data-remaining-label aria-live="polite">{{ \App\Support\QuantityFormatter::format(max(0, $item->remaining_quantity - $initialReceived)) }} {{ $item->unit }}</strong>
                                    <div class="text-rose-700" data-quantity-warning hidden>Tổng tiếp nhận và không tiếp nhận vượt số lượng còn xử lý.</div>
                                </div>
                            </div>
                        </section>
                    @endforeach
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="bg-emerald-600 px-4 py-2 text-xs font-bold uppercase tracking-wider text-white transition hover:bg-emerald-700">Lập phiếu tiếp nhận tạm</button>
                </div>
            </form>
        </div>
    </div>
@push('scripts')
    <script>
        const updateReceiptRemaining = (item) => {
            const remaining = Number(item.dataset.remaining);
            const accepted = Number(item.querySelector('[data-accepted-quantity]').value) || 0;
            const refused = Number(item.querySelector('[data-refused-quantity]').value) || 0;
            item.querySelector('[data-remaining-label]').textContent = `${Math.max(0, remaining - accepted).toFixed(4)} ${item.dataset.unit}`;
            item.querySelector('[data-quantity-warning]').hidden = accepted + refused <= remaining + 0.0001;
        };

        document.querySelectorAll('[data-receipt-item]').forEach((item) => {
            item.addEventListener('input', () => updateReceiptRemaining(item));
            updateReceiptRemaining(item);
        });

        document.querySelectorAll('[data-lot-list]').forEach((list) => {
            const cell = list.parentElement;
            const totalInput = cell.querySelector('[data-received-total]');
            const totalLabel = cell.querySelector('[data-total-label]');
            const addButton = cell.querySelector('[data-add-lot]');
            const template = cell.querySelector('[data-lot-template]');
            let nextIndex = Number(list.dataset.nextIndex);

            const update = () => {
                let total = 0;
                list.querySelectorAll('[data-lot-row]').forEach((row, index) => {
                    const quantity = row.querySelector('[data-lot-quantity]');
                    const rowQuantity = Number(quantity.value) || 0;
                    const active = rowQuantity > 0;
                    total += rowQuantity;
                    row.querySelectorAll('[data-lot-field]').forEach((field) => {
                        field.disabled = !active;
                        field.required = active;
                    });
                    quantity.required = active;
                    const remove = row.querySelector('[data-remove-lot]');
                    remove.hidden = list.querySelectorAll('[data-lot-row]').length < 2;
                    const lotLabel = row.querySelector('[data-lot-label]');
                    if (lotLabel) lotLabel.textContent = `Lô ${index + 1}`;
                    const mfgDate = row.querySelector('[data-mfg-date]');
                    const expDate = row.querySelector('[data-exp-date]');
                    if (mfgDate && expDate && expDate.min !== mfgDate.value) expDate.min = mfgDate.value;
                });
                totalInput.value = total.toFixed(4);
                totalLabel.textContent = `${total.toFixed(4)} ${totalLabel.dataset.unit}`;
                addButton.textContent = `+ Thêm lô thứ ${list.querySelectorAll('[data-lot-row]').length + 1}`;
                updateReceiptRemaining(cell.closest('[data-receipt-item]'));
            };

            list.addEventListener('input', update);
            list.addEventListener('change', update);
            list.addEventListener('click', (event) => {
                const remove = event.target.closest('[data-remove-lot]');
                if (!remove) return;
                remove.closest('[data-lot-row]').remove();
                update();
            });
            addButton.addEventListener('click', () => {
                const html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
                const wrapper = document.createElement('div');
                wrapper.innerHTML = html.trim();
                list.append(wrapper.firstElementChild);
                update();
            });
            update();
        });
    </script>
@endpush
</x-app-layout>

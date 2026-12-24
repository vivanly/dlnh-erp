<x-app-layout>
    <x-slot name="header">
        <h2 class="font-bold text-sm text-slate-800 uppercase">Chỉnh sửa đơn MIX {{ $order->order_code }}</h2>
    </x-slot>
    <div class="p-3">
        @if(session('error'))<div class="mb-2 bg-rose-50 p-2 text-xs text-rose-700">{{ session('error') }}</div>@endif
        @if($errors->any())<div class="mb-2 bg-rose-50 p-2 text-xs text-rose-700"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form action="{{ route('orders.update', $order) }}" method="POST" class="space-y-3">
            @csrf
            @method('PUT')
            <input type="hidden" name="order_type" value="MIX">
            <div class="grid grid-cols-1 gap-2 border bg-white p-3 text-xs md:grid-cols-3">
                <label>Mã đơn <input name="order_code" value="{{ old('order_code', $order->order_code) }}" required class="block w-full text-xs"></label>
                <label>Khách hàng
                    <select name="customer_id" id="mix-customer" required class="block w-full text-xs">
                        @if($editCustomer)<option value="{{ $editCustomer->id }}" selected>{{ $editCustomer->name }}</option>@endif
                    </select>
                </label>
                <label>Người duyệt
                    <select name="sales_approver_id" required class="block w-full text-xs">
                        @foreach(collect($salesApprovers)->filter()->push($order->salesApprover)->filter()->unique('id') as $approver)
                            <option value="{{ $approver->id }}" @selected((string) old('sales_approver_id', $order->sales_approver_id) === (string) $approver->id)>{{ $approver->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Ngày nhận <input type="date" name="order_date" value="{{ old('order_date', $order->order_date) }}" required class="block w-full text-xs"></label>
                <label>Ngày giao <input type="date" name="delivery_date" value="{{ old('delivery_date', $order->delivery_date) }}" required class="block w-full text-xs"></label>
                <label>Tỉnh / Thành phố <input name="province_city" value="{{ old('province_city', $order->province_city) }}" required class="block w-full text-xs"></label>
                <label>Liên hệ <input name="contact_person" value="{{ old('contact_person', $order->contact_person) }}" class="block w-full text-xs"></label>
                <label class="md:col-span-2">Ghi chú <input name="notes" value="{{ old('notes', $order->notes) }}" class="block w-full text-xs"></label>
            </div>
            <div class="border bg-white p-3">
                <div class="mb-2 flex justify-between text-xs font-bold"><span>Danh sách vị thuốc</span><button type="button" id="mix-add" class="text-blue-700">+ Thêm vị thuốc</button></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1000px] text-left text-xs">
                        <thead><tr><th>Loại</th><th>Vị thuốc</th><th>Số lượng</th><th>QCĐG</th><th>Thành phẩm</th><th>PPCB</th><th>In nhãn</th><th>Ghi chú</th><th></th></tr></thead>
                        <tbody id="mix-items">
                            @foreach($editItems as $index => $item)
                                <tr class="mix-row">
                                    <td>
                                        @if(!empty($item['id']))<input type="hidden" name="items[{{ $index }}][id]" value="{{ $item['id'] }}">@endif
                                        <select name="items[{{ $index }}][line_type]" class="mix-type w-full text-xs" required>
                                            <option value="">-- Chọn --</option>
                                            @foreach(['DLT', 'DLSC', 'VTCT', 'TPCN'] as $type)<option value="{{ $type }}" @selected(($item['line_type'] ?? '') === $type)>{{ $type }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td><select name="items[{{ $index }}][item_id]" class="mix-product w-full text-xs" required>@if($item['catalog'])<option value="{{ $item['catalog']->id }}" selected>{{ $item['catalog']->name }}</option>@endif</select></td>
                                    <td><input type="number" step="0.01" min="0.01" name="items[{{ $index }}][quantity]" value="{{ $item['quantity'] ?? '' }}" required class="w-24 text-xs"></td>
                                    <td><input name="items[{{ $index }}][packaging_spec]" value="{{ $item['packaging_spec'] ?? '' }}" class="w-24 text-xs"></td>
                                    <td><input type="number" step="any" min="0" name="items[{{ $index }}][finished_quantity]" value="{{ $item['finished_quantity'] ?? '' }}" class="w-24 text-xs"></td>
                                    <td><select name="items[{{ $index }}][ppcb_id]" class="mix-ppcb w-full text-xs">@if($selected = $ppcbList->firstWhere('id', $item['ppcb_id'] ?? null))<option value="{{ $selected->id }}" selected>{{ $selected->ma }} · {{ $selected->ten_ppcb }}</option>@endif</select></td>
                                    <td class="mix-label"><label><input type="checkbox" name="items[{{ $index }}][require_label_printing]" value="1" @checked($item['require_label_printing'] ?? false)> In nhãn</label></td>
                                    <td><input name="items[{{ $index }}][notes]" value="{{ $item['notes'] ?? '' }}" class="w-28 text-xs"></td>
                                    <td><button type="button" class="mix-remove text-rose-700">Xóa</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="flex justify-end gap-2 text-xs"><a href="{{ route('orders.show', $order) }}" class="p-2">Hủy</a><button class="bg-blue-700 px-4 py-2 font-bold text-white">Lưu đơn MIX</button></div>
        </form>
    </div>
    <template id="mix-row-template">
        <tr class="mix-row">
            <td><select name="items[__INDEX__][line_type]" class="mix-type w-full text-xs" required><option value="">-- Chọn --</option><option>DLT</option><option>DLSC</option><option>VTCT</option><option>TPCN</option></select></td>
            <td><select name="items[__INDEX__][item_id]" class="mix-product w-full text-xs" required></select></td>
            <td><input type="number" step="0.01" min="0.01" name="items[__INDEX__][quantity]" required class="w-24 text-xs"></td>
            <td><input name="items[__INDEX__][packaging_spec]" class="w-24 text-xs"></td>
            <td><input type="number" step="any" min="0" name="items[__INDEX__][finished_quantity]" class="w-24 text-xs"></td>
            <td><select name="items[__INDEX__][ppcb_id]" class="mix-ppcb w-full text-xs"></select></td>
            <td class="mix-label"><label><input type="checkbox" name="items[__INDEX__][require_label_printing]" value="1"> In nhãn</label></td>
            <td><input name="items[__INDEX__][notes]" class="w-28 text-xs"></td>
            <td><button type="button" class="mix-remove text-rose-700">Xóa</button></td>
        </tr>
    </template>
    @push('scripts')
    <script>
        $(function () {
            let nextIndex = {{ collect(array_keys($editItems))->map(fn ($key) => (int) $key)->max() + 1 }};
            $('#mix-customer').autocompleteSelect({placeholder: 'Tìm khách hàng', ajax: {url: @json(route('api.customers.search')), data: p => ({q: p.term})}});
            function updateType(row, clear) {
                const raw = row.find('.mix-type').val() === 'DLT';
                const hasType = Boolean(row.find('.mix-type').val());
                if (clear) row.find('.mix-product, .mix-ppcb').siblings('.ajax-autocomplete').find('.ajax-autocomplete-clear').trigger('click');
                row.find('.mix-product').prop('disabled', !hasType).siblings('.ajax-autocomplete').find('input').prop('disabled', !hasType).prop('required', hasType);
                row.find('.mix-label').toggle(raw);
                if (!raw) row.find('.mix-label input').prop('checked', false);
                row.find('.mix-ppcb').prop('disabled', raw || !hasType).siblings('.ajax-autocomplete').find('input').prop('disabled', raw || !hasType);
            }
            function initRow(row) {
                row.find('.mix-product').autocompleteSelect({placeholder: 'Tìm vị thuốc', ajax: {
                    url: () => row.find('.mix-type').val() === 'DLT' ? @json(route('api.raw-materials.search')) : @json(route('api.products.search')),
                    data: p => ({q: p.term, order_type: row.find('.mix-type').val()})
                }});
                row.find('.mix-ppcb').autocompleteSelect({placeholder: 'Tìm PPCB', ajax: {url: @json(route('api.ppcb.search')), data: p => ({q: p.term})}});
                updateType(row, false);
            }
            $('#mix-items .mix-row').each(function () { initRow($(this)); });
            $('#mix-items').on('change', '.mix-type', function () { updateType($(this).closest('tr'), true); });
            $('#mix-items').on('click', '.mix-remove', function () { $(this).closest('tr').remove(); });
            $('#mix-add').on('click', function () {
                const row = $($('#mix-row-template').html().replaceAll('__INDEX__', nextIndex++));
                $('#mix-items').append(row);
                initRow(row);
            });
        });
    </script>
    @endpush
</x-app-layout>

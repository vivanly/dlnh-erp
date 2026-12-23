<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-sm text-slate-900 tracking-tight">
                Lập Đơn Hàng Dược Liệu Mới (Kinh Doanh)
            </h2>
            <a href="{{ route('orders.index') }}" data-order-create-cancel class="erp-action-secondary inline-flex items-center px-2.5 py-1 text-xs font-semibold rounded shadow-sm transition">
                <svg class="w-3.5 h-3.5 mr-1 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Quay lại
            </a>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="w-full px-2 sm:px-3 lg:px-4">
            <form action="{{ route('orders.store') }}" method="POST" class="space-y-2">
                @csrf

                <!-- 1. THÔNG TIN CHUNG ĐƠN HÀNG -->
                <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-sm">
                    <div class="flex items-center justify-between mb-2 pb-1.5 border-b border-slate-100">
                        <h3 class="font-bold text-xs text-slate-900 flex items-center gap-2">
                            <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                            1. Thông tin chung đơn hàng
                        </h3>
                    </div>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-x-2.5 gap-y-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Mã Đơn Hàng <span class="text-rose-500">*</span></label>
                            <input type="text" id="order_code" name="order_code" value="{{ old('order_code', $suggestedCode ?? '') }}" required class="w-full text-xs border-slate-300 rounded-md focus:border-blue-500 focus:ring-blue-500 py-1 px-2 font-mono font-bold bg-slate-50 text-slate-900">
                            @error('order_code') <span class="text-rose-500 text-[11px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Khách Hàng <span class="text-rose-500">*</span></label>
                            <select name="customer_id" id="customer_select" required class="w-full text-xs">
                                <option value="">-- Chọn hoặc tìm khách hàng --</option>
                            </select>
                            @error('customer_id') <span class="text-rose-500 text-[11px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Mã Khách Hàng</label>
                            <input type="text" id="customer_code" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded-md py-1 px-2 font-mono">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Loại Đơn Hàng <span class="text-rose-500">*</span></label>
                            <select name="order_type" id="order_type" required class="w-full text-xs font-medium border-slate-300 rounded-md focus:border-blue-500 focus:ring-blue-500 py-1 px-2 text-slate-900 bg-white">
                                <option value="">-- Chọn loại đơn hàng --</option>
                                <option value="DLT" {{ old('order_type', $orderType ?? '') == 'DLT' ? 'selected' : '' }}>DLT · Dược Liệu Thô</option>
                                <option value="DLSC" {{ old('order_type', $orderType ?? '') == 'DLSC' ? 'selected' : '' }}>DLSC · Dược Liệu Sơ Chế</option>
                                <option value="VTCT" {{ old('order_type', $orderType ?? '') == 'VTCT' ? 'selected' : '' }}>VTCT · Vị Thuốc Cổ Truyền</option>
                                <option value="TCT" {{ old('order_type', $orderType ?? '') == 'TCT' ? 'selected' : '' }}>TCT · Thuốc Cổ Truyền</option>
                                <option value="TPCN" {{ old('order_type', $orderType ?? '') == 'TPCN' ? 'selected' : '' }}>TPCN · Thực Phẩm Chức Năng</option>
                                <option value="MIX" {{ old('order_type', $orderType ?? '') == 'MIX' ? 'selected' : '' }}>MIX · Đơn Hỗn Hợp (DLT + DLSC + VTCT + TPCN)</option>
                            </select>
                                @error('order_type') <span class="text-rose-500 text-[11px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Địa Chỉ Khách Hàng</label>
                            <input type="text" name="customer_address" id="customer_address" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-medium rounded-md py-1 px-2">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Ngày Nhận Đơn <span class="text-rose-500">*</span></label>
                            <input type="date" name="order_date" id="order_date" value="{{ old('order_date', $orderDate ?? date('Y-m-d')) }}" required class="w-full text-xs font-semibold border-slate-300 rounded-md focus:border-blue-500 focus:ring-blue-500 py-1 px-2 font-mono text-slate-900">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Dự Kiến Giao Hàng <span class="text-rose-500">*</span></label>
                            <input type="date" name="delivery_date" value="{{ old('delivery_date') }}" required class="w-full text-xs font-semibold border-slate-300 rounded-md focus:border-blue-500 focus:ring-blue-500 py-1 px-2 font-mono text-slate-900">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Người Thông Tin / Liên Hệ</label>
                            <input type="text" name="contact_person" value="{{ old('contact_person') }}" placeholder="Tên và số điện thoại người nhận thông tin" class="w-full text-xs font-medium border-slate-300 rounded-md focus:border-blue-500 focus:ring-blue-500 py-1 px-2 text-slate-900">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-800 mb-0.5">Tỉnh / Thành Phố <span class="text-rose-500">*</span></label>
                            <input type="text" name="province_city" value="{{ old('province_city') }}" required placeholder="Ví dụ: Hà Nội, TP.HCM..." class="w-full text-xs font-medium border-slate-300 rounded-md focus:border-blue-500 focus:ring-blue-500 py-1 px-2 text-slate-900">
                        </div>

                        <fieldset class="sm:col-span-2 lg:col-span-2">
                            <legend class="block text-xs font-semibold text-slate-800 mb-1">Người duyệt <span class="text-rose-500">*</span> <span class="font-normal text-[10px] text-slate-500">· Chọn một người, hệ thống tự phân loại đơn</span></legend>
                            <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                @foreach([
                                    'business' => ['title' => 'A Đại (Giám Đốc Điều Hành)', 'channel' => 'Đơn Kinh doanh'],
                                    'tender' => ['title' => 'A Thọ (Giám Đốc Chuyên Môn)', 'channel' => 'Đơn Thầu'],
                                ] as $channel => $choice)
                                    @php
                                        $approver = $salesApprovers[$channel] ?? null;
                                    @endphp
                                    @if($approver)
                                        <label class="flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-200 bg-slate-50 px-2 py-1.5 text-[11px] hover:border-blue-300">
                                            <input type="radio" name="sales_approver_id" value="{{ $approver->id }}" required {{ (string) old('sales_approver_id') === (string) $approver->id ? 'checked' : '' }} class="border-slate-300 text-blue-700 focus:ring-blue-600">
                                            <span class="min-w-0"><strong class="block truncate text-slate-800">{{ $choice['title'] }}</strong><span class="block truncate text-[10px] text-slate-500">{{ $approver->name }} · {{ $choice['channel'] }}</span></span>
                                        </label>
                                    @endif
                                @endforeach
                            </div>
                            @if(empty($salesApprovers['business']) && empty($salesApprovers['tender']))
                                <p class="mt-1 text-[11px] text-rose-600">Chưa cấu hình tài khoản Giám đốc Điều hành hoặc Giám đốc Chuyên môn để duyệt đơn.</p>
                            @endif
                            @error('sales_approver_id') <span class="mt-1 block text-[11px] text-rose-600">{{ $message }}</span> @enderror
                        </fieldset>

                        @php
                            $orderTypeValue = old('order_type', $orderType ?? '');
                        @endphp

                        <div id="require-label-printing-field" class="{{ $orderTypeValue === 'DLT' ? '' : 'hidden' }} lg:col-span-2">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="require_label_printing" value="1" {{ old('require_label_printing') ? 'checked' : '' }} class="border-slate-300 text-blue-700 rounded focus:ring-blue-500">
                                <span class="text-xs font-semibold text-slate-800">Yêu cầu in nhãn khi xuất nguyên liệu</span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- 2. DANH MỤC VỊ THUỐC DƯỢC LIỆU YÊU CẦU -->
                <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-sm">
                    <div class="flex items-center justify-between mb-2 pb-1.5 border-b border-slate-100">
                        <h3 class="font-bold text-xs text-slate-900 flex items-center gap-2">
                            <span class="w-1.5 h-1.5 bg-blue-600 rounded-full"></span>
                            2. Danh mục vị thuốc dược liệu yêu cầu
                        </h3>
                        <button type="button" id="addRowBtn" class="erp-action-create inline-flex items-center px-2.5 py-1 text-xs font-semibold rounded shadow-sm transition">
                            <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Thêm vị thuốc
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse" id="itemsTable">
                            <thead>
                                <tr class="bg-slate-50 border-y border-slate-200 text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                                    <th class="py-2 px-1.5 w-10 text-center">STT</th>
                                    <th id="line_type_header" class="py-2 px-1.5 w-24 text-center hidden">Loại Dòng</th>
                                    <th class="py-2 px-1.5 min-w-[220px]">Vị thuốc / Dược liệu</th>
                                    <th class="py-2 px-1.5 w-24 text-center">Mã SKU</th>
                                    <th class="py-2 px-1.5 w-16 text-center">ĐVT</th>
                                    <th class="py-2 px-1.5 w-24 text-center">Loại hàng</th>
                                    <th class="py-2 px-1.5 w-24 text-center">Nguồn gốc</th>
                                    <th class="py-2 px-1.5 w-20 text-center">Số lượng</th>
                                    <th class="py-2 px-1.5 w-20 text-center">QCĐG</th>
                                    <th class="py-2 px-1.5 w-20 text-center">SL thành phẩm</th>
                                    <th class="py-2 px-1.5 w-28 text-center">Yêu cầu PPCB</th>
                                    <th class="py-2 px-1.5 w-24 text-center">Mã PPCB</th>
                                    <th id="label_print_header" class="py-2 px-1.5 w-28 text-center hidden">In nhãn</th>
                                    <th class="py-2 px-1.5 w-32 text-center">Ghi chú</th>
                                    <th class="py-2 px-1.5 text-center w-10">Xóa</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-xs font-medium">
                                <tr>
                                    <td class="py-2 px-1.5 text-center font-bold text-slate-700 stt">1</td>
                                    <td class="py-2 px-1.5 line-type-cell hidden">
                                        <select name="items[0][line_type]" class="w-full text-xs line-type-select">
                                            <option value="">-- Chọn --</option>
                                            <option value="DLT">DLT</option>
                                            <option value="DLSC">DLSC</option>
                                            <option value="VTCT">VTCT</option>
                                            <option value="TPCN">TPCN</option>
                                        </select>
                                    </td>
                                    <td class="py-2 px-1.5">
                                        <select name="items[0][item_id]" required class="w-full text-xs product-select">
                                            <option value="">-- Chọn vị thuốc --</option>
                                        </select>
                                    </td>
                                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center font-mono product-sku"></td>
                                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-unit"></td>
                                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-classification" name="items[0][classification]"></td>
                                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-origin"></td>
                                    <td class="py-2 px-1.5"><input type="number" step="any" name="items[0][quantity]" placeholder="0" required class="w-full text-xs font-bold border-slate-300 rounded px-1 py-1 text-center font-mono qty-input focus:border-blue-500 focus:ring-blue-500"></td>
                                    <td class="py-2 px-1.5"><input type="text" name="items[0][packaging_spec]" placeholder="VD: 0.5 hoặc 1.5" class="w-full text-xs font-medium border-slate-300 rounded px-1 py-1 text-center font-mono qcdg-input focus:border-blue-500 focus:ring-blue-500"></td>
                                    <td class="py-2 px-1.5 text-center"><input type="number" step="any" name="items[0][finished_quantity]" readonly class="w-full text-xs font-bold border-slate-200 bg-slate-50 text-slate-700 rounded px-1 py-1 text-center font-mono finished-qty" value="0"></td>
                                    <td class="py-2 px-1.5">
                                        <select name="items[0][ppcb_id]" class="w-full text-xs ppcb-select">
                                            <option value="">-- Chọn PPCB --</option>
                                        </select>
                                    </td>
                                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center font-mono ppcb-code"></td>
                                    <td class="py-2 px-1.5 label-print-cell hidden">
                                        <label class="flex items-center justify-center gap-1.5 cursor-pointer">
                                            <input type="checkbox" name="items[0][require_label_printing]" value="1" class="border-slate-300 text-blue-600 rounded focus:ring-blue-500">
                                            <span class="text-[10px] text-slate-700">In nhãn</span>
                                        </label>
                                    </td>
                                    <td class="py-2 px-1.5"><input type="text" name="items[0][notes]" placeholder="Ghi chú..." class="w-full text-xs font-medium border-slate-300 rounded px-1 py-1 focus:border-blue-500 focus:ring-blue-500"></td>
                                    <td class="py-2 px-1.5 text-center">
                                        <button type="button" class="erp-action-delete remove-row p-1 rounded transition" aria-label="Xóa dòng sản phẩm">
                                            <svg class="w-4 h-4 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- NÚT LƯU -->
                <div class="flex justify-end gap-2 pt-1">
                    <a href="{{ route('orders.index') }}" data-order-create-cancel class="erp-action-secondary px-4 py-1.5 font-semibold text-xs rounded shadow-sm transition">
                        Hủy bỏ
                    </a>
                    <button type="submit" class="erp-action-create px-5 py-1.5 font-semibold text-xs rounded shadow-sm transition flex items-center gap-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Lưu Đơn Hàng Mới
                    </button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
    <script src="{{ asset('js/mix-order-handler.js') }}"></script>
    <script>
        $(document).ready(function() {
            let codeRequest = 0;
            function refreshSuggestedCode() {
                const orderType = $('#order_type').val();
                const orderDate = $('#order_date').val();
                if (!orderType || !orderDate) return;
                const requestId = ++codeRequest;
                $.get('{{ route("orders.suggested-code") }}', { order_type: orderType, order_date: orderDate })
                    .done(function (response) {
                        if (requestId === codeRequest) $('#order_code').val(response.code);
                    });
            }
            $('#order_type, #order_date').on('change', refreshSuggestedCode);

            const customerDetails = new Map();
            $('#customer_select').autocompleteSelect({
                theme: 'bootstrap-5',
                placeholder: '-- Chọn hoặc tìm khách hàng --',
                allowClear: true,
                ajax: {
                    url: '{{ route("api.customers.search") }}',
                    dataType: 'json',
                    delay: 250,
                    data: params => ({ q: params.term }),
                    cache: true
                }
            }).on('change', function() {
                const data = customerDetails.get(String(this.value));
                $('#customer_code').val(data?.code || '');
                $('#customer_address').val(data?.address || '');
            }).on('autocomplete:clear', function() {
                $('#customer_code').val('');
                $('#customer_address').val('');
            }).on('autocomplete:select', function(e) {
                const item = e.params.data;
                customerDetails.set(String(item.id), item);
                $('#customer_code').val(item.code || '');
                $('#customer_address').val(item.address || '');
            });

            // Hàm tính toán số lượng thành phẩm tự động
            function calculateFinishedQuantity(row) {
                let qty = parseFloat($(row).find('.qty-input').val()) || 0;
                let qcdgRaw = $(row).find('.qcdg-input').val();
                
                // Trích xuất số thập phân từ chuỗi QCĐG (hỗ trợ cả trường hợp người dùng nhập số có chứa chữ như "1.5 kg" hoặc chỉ nhập số thuần túy "0.5")
                let qcdgMatch = qcdgRaw ? qcdgRaw.match(/[\d.,]+/) : null;
                let qcdg = 0;
                if (qcdgMatch) {
                    // Thay thế dấu phẩy thành dấu chấm để chuẩn hóa dạng số thập phân JS
                    qcdg = parseFloat(qcdgMatch[0].replace(',', '.')) || 0;
                }

                let finishedQty = 0;
                if (qcdg > 0) {
                    finishedQty = qty / qcdg;
                }

                // Hiển thị kết quả (giữ tối đa 2 chữ số thập phân nếu có số lẻ, hoặc làm tròn tùy ý)
                $(row).find('.finished-qty').val(finishedQty % 1 !== 0 ? finishedQty.toFixed(2) : finishedQty);
            }

            // Lắng nghe sự kiện thay đổi trên ô số lượng hoặc QCĐG
            $(document).on('input', '.qty-input, .qcdg-input', function() {
                let row = $(this).closest('tr');
                calculateFinishedQuantity(row);
            });

            function getEffectiveType($tr) {
                const orderType = $('select[name=order_type]').val();
                const lineType = $tr.find('select.line-type-select').val();
                return (orderType === 'MIX' && lineType) ? lineType : orderType;
            }

            function initRowAutocomplete(tr) {
                const $tr = $(tr);
                const $productSelect = $tr.find('select.product-select');  // Find select specifically, not div

                $productSelect.autocompleteSelect({
                    theme: 'bootstrap-5',
                    placeholder: '-- Chọn vị thuốc --',
                    allowClear: true,
                    minimumInputLength: 1,
                    ajax: {
                        url: function() {
                            const orderType = $('select[name=order_type]').val();
                            const lineType = $tr.find('select.line-type-select').val();
                            const effectiveType = (orderType === 'MIX' && lineType) ? lineType : orderType;
                            return (effectiveType === 'DLT' ? '{{ route("api.raw-materials.search") }}' : '{{ route("api.products.search") }}');
                        },
                        dataType: 'json',
                        delay: 100,
                        data: function(params) {
                            const orderType = $('select[name=order_type]').val();
                            const lineType = $tr.find('select.line-type-select').val();
                            const effectiveType = (orderType === 'MIX' && lineType) ? lineType : orderType;
                            if (!effectiveType) return { q: '', order_type: '' };
                            return { q: params.term || '', order_type: effectiveType };
                        },
                        error: function() { console.warn('Autocomplete request failed'); }
                    }
                }).on('autocomplete:select', function(e) {
                    let data = e.params.data;
                    $tr.find('.product-sku').val(data.sku);
                    $tr.find('.product-unit').val(data.unit);
                    $tr.find('.product-classification').val(data.classification);
                    $tr.find('.product-origin').val(data.origin);
                }).on('autocomplete:clear', function() {
                    $tr.find('.product-sku, .product-unit, .product-classification, .product-origin').val('');
                });

                $tr.find('select.ppcb-select').autocompleteSelect({
                    theme: 'bootstrap-5',
                    placeholder: '-- Chọn PPCB --',
                    allowClear: true,
                    minimumInputLength: 1,
                    ajax: {
                        url: '{{ route("api.ppcb.search") }}',
                        dataType: 'json',
                        delay: 100,
                        data: function(params) { return { q: params.term || '' }; },
                        error: function() { console.warn('PPCB autocomplete request failed'); }
                    }
                }).on('autocomplete:select', function(e) {
                    let data = e.params.data;
                    $tr.find('.ppcb-code').val(data.ma);
                }).on('autocomplete:clear', function() {
                    $tr.find('.ppcb-code').val('');
                });
            }

            // Initialize autocomplete for all existing rows on page load
            $('#itemsTable tbody tr').each((i, tr) => {
                initRowAutocomplete(tr);
            });

            const labelPrintingField = $('#require-label-printing-field');
            function updateLabelPrintingVisibility() {
                const isRawMaterialOrder = $('#order_type').val() === 'DLT';
                labelPrintingField.toggleClass('hidden', !isRawMaterialOrder);
                if (!isRawMaterialOrder) {
                    labelPrintingField.find('input[type="checkbox"]').prop('checked', false);
                }
            }
            updateLabelPrintingVisibility();

            $('select[name=order_type]').on('change', function () {
                updateLabelPrintingVisibility();
                MixOrderHandler.updateUIForMixOrder();
                
                // Clear all rows and recreate the default row to avoid wrapper issues
                const tbody = $('#itemsTable tbody');
                
                // Store the default row HTML
                const defaultRowHTML = `<tr>
                    <td class="py-2 px-1.5 text-center font-bold text-slate-700 stt">1</td>
                    <td class="py-2 px-1.5 line-type-cell hidden">
                        <select name="items[0][line_type]" class="w-full text-xs line-type-select">
                            <option value="">-- Chọn --</option>
                            <option value="DLT">DLT</option>
                            <option value="DLSC">DLSC</option>
                            <option value="VTCT">VTCT</option>
                            <option value="TPCN">TPCN</option>
                        </select>
                    </td>
                    <td class="py-2 px-1.5">
                        <select name="items[0][item_id]" required class="w-full text-xs product-select">
                            <option value="">-- Chọn vị thuốc --</option>
                        </select>
                    </td>
                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center font-mono product-sku"></td>
                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-unit"></td>
                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-classification" name="items[0][classification]"></td>
                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-origin"></td>
                    <td class="py-2 px-1.5"><input type="number" step="any" name="items[0][quantity]" placeholder="0" required class="w-full text-xs font-bold border-slate-300 rounded px-1 py-1 text-center font-mono qty-input focus:border-blue-500 focus:ring-blue-500"></td>
                    <td class="py-2 px-1.5"><input type="text" name="items[0][packaging_spec]" placeholder="VD: 0.5 hoặc 1.5" class="w-full text-xs font-medium border-slate-300 rounded px-1 py-1 text-center font-mono qcdg-input focus:border-blue-500 focus:ring-blue-500"></td>
                    <td class="py-2 px-1.5 text-center"><input type="number" step="any" name="items[0][finished_quantity]" readonly class="w-full text-xs font-bold border-slate-200 bg-slate-50 text-slate-700 rounded px-1 py-1 text-center font-mono finished-qty" value="0"></td>
                    <td class="py-2 px-1.5">
                        <select name="items[0][ppcb_id]" class="w-full text-xs ppcb-select">
                            <option value="">-- Chọn PPCB --</option>
                        </select>
                    </td>
                    <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center font-mono ppcb-code"></td>
                    <td class="py-2 px-1.5 label-print-cell hidden">
                        <label class="flex items-center justify-center gap-1.5 cursor-pointer">
                            <input type="checkbox" name="items[0][require_label_printing]" value="1" class="border-slate-300 text-blue-600 rounded focus:ring-blue-500">
                            <span class="text-[10px] text-slate-700">In nhãn</span>
                        </label>
                    </td>
                    <td class="py-2 px-1.5"><input type="text" name="items[0][notes]" placeholder="Ghi chú..." class="w-full text-xs font-medium border-slate-300 rounded px-1 py-1 focus:border-blue-500 focus:ring-blue-500"></td>
                    <td class="py-2 px-1.5 text-center">
                        <button type="button" class="erp-action-delete remove-row p-1 rounded transition" aria-label="Xóa dòng sản phẩm">
                            <svg class="w-4 h-4 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </td>
                </tr>`;
                
                // Clear all rows
                tbody.empty();
                
                // Add the fresh default row
                tbody.append(defaultRowHTML);
                
                // Initialize autocomplete for the new row
                const $firstRow = tbody.find('tr:first');
                initRowAutocomplete($firstRow[0]);
                
                // Trigger line_type change to update visibility
                $firstRow.find('select.line-type-select').trigger('change');
            });

            // Handle line_type change in MIX orders
            $(document).on('change', '.line-type-select', function () {
                const $tr = $(this).closest('tr');
                MixOrderHandler.updateLineTypeVisibility($tr);
                
                // Reinitialize product select autocomplete with new line_type
                const $productSelect = $tr.find('select.product-select');  // Find select specifically
                $productSelect.val('').trigger('change');
                
                // Clear autocomplete init flag and wrapper for reinit
                $productSelect[0].dataset.autocompleteInitialized = '';  // Clear flag on DOM element
                $productSelect.siblings('.ajax-autocomplete-wrapper').remove();
                
                // Destroy old autocomplete and reinit with new URL based on line_type
                if ($productSelect.data('select2')) {
                    $productSelect.select2('destroy');
                }
                initRowAutocomplete($tr[0]);
            });

            // Initialize MIX order UI on page load
            $(document).ready(function() {
                MixOrderHandler.updateUIForMixOrder();
            });

            function updateSTT() {
                $('#itemsTable tbody tr').each(function(index, tr) {
                    $(tr).find('.stt').text(index + 1);
                    $(tr).find('input, select, textarea').each(function() {
                        let name = $(this).attr('name');
                        if (name) {
                            $(this).attr('name', name.replace(/\[\d+\]/, `[${index}]`));
                        }
                    });
                });
            }

            $('#addRowBtn').click(function() {
                let tbody = $('#itemsTable tbody');
                let rowIndex = tbody.find('tr').length;
                let trHtml = `
                    <tr>
                        <td class="py-2 px-1.5 text-center font-bold text-slate-700 stt"></td>
                        <td class="py-2 px-1.5">
                            <select name="items[${rowIndex}][item_id]" required class="w-full text-xs product-select">
                                <option value="">-- Chọn vị thuốc --</option>
                            </select>
                        </td>
                        <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center font-mono product-sku"></td>
                        <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-unit"></td>
                        <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-classification" name="items[${rowIndex}][classification]"></td>
                        <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center product-origin"></td>
                        <td class="py-2 px-1.5"><input type="number" step="any" name="items[${rowIndex}][quantity]" placeholder="0" required class="w-full text-xs font-bold border-slate-300 rounded px-1 py-1 text-center font-mono qty-input focus:border-blue-500 focus:ring-blue-500"></td>
                        <td class="py-2 px-1.5"><input type="text" name="items[${rowIndex}][packaging_spec]" placeholder="VD: 0.5 hoặc 1.5" class="w-full text-xs font-medium border-slate-300 rounded px-1 py-1 text-center font-mono qcdg-input focus:border-blue-500 focus:ring-blue-500"></td>
                        <td class="py-2 px-1.5 text-center"><input type="number" step="any" name="items[${rowIndex}][finished_quantity]" readonly class="w-full text-xs font-bold border-slate-200 bg-slate-50 text-slate-700 rounded px-1 py-1 text-center font-mono finished-qty" value="0"></td>
                        <td class="py-2 px-1.5">
                            <select name="items[${rowIndex}][ppcb_id]" class="w-full text-xs ppcb-select">
                                <option value="">-- Chọn PPCB --</option>
                            </select>
                        </td>
                        <td class="py-2 px-1.5 text-center"><input type="text" readonly class="w-full text-xs border-slate-200 bg-slate-50 text-slate-700 font-semibold rounded px-1 py-1 text-center font-mono ppcb-code"></td>
                        <td class="py-2 px-1.5 line-type-cell hidden">
                            <select name="items[${rowIndex}][line_type]" class="w-full text-xs line-type-select">
                                <option value="">-- Chọn loại dòng --</option>
                                <option value="DLT">DLT</option>
                                <option value="DLSC">DLSC</option>
                                <option value="VTCT">VTCT</option>
                                <option value="TPCN">TPCN</option>
                            </select>
                        </td>
                        <td class="py-2 px-1.5 label-print-cell hidden text-center">
                            <input type="checkbox" name="items[${rowIndex}][require_label_printing]" class="form-check-input">
                        </td>
                        <td class="py-2 px-1.5"><input type="text" name="items[${rowIndex}][notes]" placeholder="Ghi chú..." class="w-full text-xs font-medium border-slate-300 rounded px-1 py-1 focus:border-blue-500 focus:ring-blue-500"></td>
                        <td class="py-2 px-1.5 text-center">
                            <button type="button" class="erp-action-delete remove-row p-1 rounded transition" aria-label="Xóa dòng sản phẩm">
                                <svg class="w-4 h-4 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </td>
                    </tr>
                `;
                let newRow = $(trHtml);
                tbody.append(newRow);
                initRowAutocomplete(newRow[0]);
                
                // Apply MIX order UI logic to new row
                if (MixOrderHandler.isMixOrder()) {
                    newRow.find('.line-type-cell').removeClass('hidden');
                    newRow.find('.label-print-cell').removeClass('hidden');
                }
                
                updateSTT();
            });

            $(document).on('click', '.remove-row', function() {
                let row = $(this).closest('tr');
                if($('#itemsTable tbody tr').length > 1) {
                    row.remove();
                    updateSTT();
                } else {
                    window.alert('Đơn hàng phải có ít nhất một vị thuốc dược liệu!');
                }
            });
        });
    </script>
    @endpush
    @if(request()->boolean('modal'))
        @include('shared.order-create-embedded', ['storeUrl' => route('orders.store')])
    @endif
</x-app-layout>

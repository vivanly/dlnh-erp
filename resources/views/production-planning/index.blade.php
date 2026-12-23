<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">Kế hoạch sản xuất bù</h2>
                <p class="mt-1 text-xs text-slate-500">Tổng hợp nhu cầu còn thiếu theo sản phẩm; sản phẩm đã có kế hoạch đang chờ hoặc được sản xuất sẽ không bị lập trùng.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('production-makeup-plans.approvals') }}" class="px-3 py-1.5 bg-amber-100 text-xs font-bold uppercase text-amber-900 hover:bg-amber-200">Duyệt kế hoạch bù ({{ $pendingApprovalCount }})</a>
                <a href="{{ route('production-orders.index') }}" class="px-3 py-1.5 bg-slate-200 text-xs font-bold uppercase text-slate-700 hover:bg-slate-300">Lệnh sản xuất</a>
            </div>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-xs text-rose-900">{{ session('error') }}</div>@endif

            <form method="GET" action="{{ route('production-planning.index') }}" class="bg-white border border-slate-300 p-3 flex gap-2">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã đơn, khách hàng, sản phẩm..." class="w-full sm:max-w-md text-xs border-slate-300 rounded-none py-1.5">
                <button class="px-3 py-1.5 bg-slate-800 text-xs font-bold uppercase text-white hover:bg-slate-700">Tìm</button>
            </form>

            @if($canManagePlans)
                <form method="POST" action="{{ route('production-makeup-plans.store') }}" class="space-y-3" data-confirm="{{ 'Tạo kế hoạch sản xuất bù cho các dòng đã chọn và gửi Ban Giám Đốc duyệt?' }}">
                    @csrf
                    @if(request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
                    <section class="overflow-x-auto border border-slate-300 bg-white">
                        <table class="w-full text-left text-xs">
                            <thead><tr class="bg-slate-200/80 border-b border-slate-300 text-[10px] uppercase text-slate-700"><th class="p-2.5">Chọn</th><th class="p-2.5">Phân loại</th><th class="p-2.5">Sản phẩm</th><th class="p-2.5">Tổng còn thiếu chưa có kế hoạch</th><th class="p-2.5">Đơn hàng / hạn giao</th><th class="p-2.5">PPCB</th><th class="p-2.5">Sản lượng kế hoạch bù</th><th class="p-2.5">Lô dự kiến</th></tr></thead>
                            <tbody class="divide-y divide-slate-200">
                                @forelse($productGroups as $group)
                                    @php($product = $group['product'])
                                    <tr class="align-top hover:bg-blue-50/30">
                                        <td class="p-2.5"><input type="checkbox" name="include_shortages[]" value="{{ $product->id }}" checked class="border-slate-300"></td>
                                        <td class="p-2.5">{{ $product->classification ? $product->classification.' · '.\App\Models\Product::classificationLabel($product->classification) : 'Chưa phân loại' }}</td>
                                        <td class="p-2.5"><strong>{{ $product->name }}</strong><span class="block text-[10px] text-slate-500">{{ $product->sku }}</span></td>
                                        <td class="p-2.5 font-mono">{{ \App\Support\QuantityFormatter::format($group['quantity']) }} {{ $product->unit }}</td>
                                        <td class="p-2.5">
                                            @foreach($group['demands'] as $demand)
                                                <div class="mb-1 last:mb-0"><strong class="font-mono text-blue-700">{{ $demand['order']->order_code }}</strong> · {{ $demand['order']->customer->name ?? '---' }} · giao {{ date('d/m/Y', strtotime($demand['order']->delivery_date)) }}<span class="block text-[10px] text-slate-500">Thiếu {{ \App\Support\QuantityFormatter::format($demand['quantity']) }} {{ $product->unit }}</span></div>
                                            @endforeach
                                        </td>
                                        <td class="p-2.5 min-w-48">
                                            <select name="shortage_ppcbs[{{ $product->id }}]" class="w-48 text-xs border-slate-300 rounded-none">
                                                <option value="">Mặc định theo sản phẩm</option>
                                                @foreach($ppcbs as $ppcb)
                                                    <option value="{{ $ppcb->id }}" @selected((string) old('shortage_ppcbs.'.$product->id, $product->ppcb_id ?? '') === (string) $ppcb->id)>{{ $ppcb->ma ? $ppcb->ma.' · ' : '' }}{{ $ppcb->ten_ppcb }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="p-2.5 min-w-48">
                                            <input type="number" name="shortage_quantities[{{ $product->id }}]" value="{{ old('shortage_quantities.'.$product->id, number_format($group['quantity'], 4, '.', '')) }}" min="0.0001" step="0.0001" required class="w-36 text-right text-xs font-mono border-slate-300 rounded-none">
                                            <span class="ml-1">{{ $product->unit }}</span>
                                            <span class="block text-[10px] text-slate-500">Có thể giảm hoặc tăng lượng; lượng dư không gắn đơn và sẽ nhập kho khả dụng.</span>
                                        </td>
                                        <td class="p-2.5 min-w-56">
                                            <input type="text" name="shortage_batch_numbers[{{ $product->id }}]" maxlength="255" value="{{ old('shortage_batch_numbers.'.$product->id) }}" class="mb-1 w-44 border-slate-300 py-1 font-mono text-xs" placeholder="Số lô dự kiến">
                                            <input type="date" name="shortage_mfg_dates[{{ $product->id }}]" value="{{ old('shortage_mfg_dates.'.$product->id) }}" class="mb-1 w-44 border-slate-300 py-1 text-xs" title="Ngày sản xuất dự kiến">
                                            <input type="date" name="shortage_exp_dates[{{ $product->id }}]" value="{{ old('shortage_exp_dates.'.$product->id) }}" class="w-44 border-slate-300 py-1 text-xs" title="Hạn sử dụng dự kiến">
                                            <span class="block text-[10px] text-slate-500">Thông tin đề xuất; QA xác nhận lô chính thức.</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="p-4 text-center text-slate-500">Không còn nhu cầu thiếu chưa được đưa vào kế hoạch bù.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </section>

                    <section class="border border-slate-300 bg-white p-2">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-xs font-bold uppercase text-slate-700">Bổ sung sản phẩm sản xuất</h3>
                                <p class="mt-1 text-[10px] text-slate-500">Dùng cho sản phẩm chưa nằm trong danh sách thiếu hoặc sản xuất bổ sung; sản phẩm không gắn đơn sẽ nhập kho thành phẩm.</p>
                            </div>
                            <button type="button" id="add-makeup-line" class="shrink-0 px-3 py-1.5 bg-slate-700 text-[10px] font-bold uppercase text-white hover:bg-slate-600">Thêm sản phẩm</button>
                        </div>
                        <div id="makeup-extra-lines" class="mt-3 space-y-2"></div>
                    </section>

                    <button class="px-4 py-2 bg-emerald-600 text-xs font-bold uppercase text-white hover:bg-emerald-700">Tạo kế hoạch bù và gửi duyệt</button>
                </form>
            @elseif($productGroups->isEmpty())
                <div class="border border-slate-300 bg-white p-8 text-center text-xs text-slate-500">Không có sản phẩm thiếu chưa được lập kế hoạch.</div>
            @else
                <div class="border border-slate-300 bg-white p-3 text-xs text-slate-600">Bạn có quyền xem nhu cầu nhưng không có quyền lập kế hoạch bù.</div>
            @endif

            <section class="overflow-x-auto border border-slate-300 bg-white">
                <h3 class="border-b border-slate-300 bg-slate-100 p-2.5 text-[10px] font-bold uppercase text-slate-600">Kế hoạch bù gần đây</h3>
                <table class="w-full text-left text-xs">
                    <thead><tr class="border-b border-slate-200 text-[10px] uppercase text-slate-600"><th class="p-2.5">Mã / Ngày</th><th class="p-2.5">Sản phẩm / sản lượng</th><th class="p-2.5">Đơn thiếu liên quan</th><th class="p-2.5">Trạng thái</th></tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($plans as $plan)
                            <tr class="align-top">
                                <td class="p-2.5"><strong class="font-mono">{{ $plan->plan_code }}</strong><span class="block text-[10px] text-slate-500">{{ $plan->created_at->format('d/m/Y H:i') }}</span></td>
                                <td class="p-2.5">
                                    @foreach($plan->lines as $line)
                                        <div>{{ $line->product->name }} · {{ $line->ppcb?->ten_ppcb ?? 'PPCB mặc định' }} · {{ \App\Support\QuantityFormatter::format($line->planned_quantity) }} {{ $line->unit }}</div>
                                        @if($line->proposed_batch_number)
                                            <span class="block text-[10px] text-slate-500">Lô dự kiến {{ $line->proposed_batch_number }} · NSX {{ $line->proposed_mfg_date?->format('d/m/Y') ?? '---' }} · HSD {{ $line->proposed_exp_date?->format('d/m/Y') ?? '---' }}</span>
                                        @endif
                                    @endforeach
                                </td>
                                <td class="p-2.5">@foreach($plan->lines as $line)@foreach($line->demands as $demand)<span class="mr-1 inline-block font-mono">{{ $demand->orderItem->order->order_code ?? '---' }}</span>@endforeach @endforeach</td>
                                <td class="p-2.5">{{ ['pending_approval' => 'Chờ duyệt', 'approved' => 'Đã duyệt / đang sản xuất', 'rejected' => 'Đã trả chỉnh sửa'][$plan->status] ?? $plan->status }}@if($plan->rejection_reason)<span class="block text-[10px] text-rose-700">{{ $plan->rejection_reason }}</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-slate-500">Chưa có kế hoạch bù.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        </div>
    </div>

    <template id="makeup-extra-line-template">
        <div class="makeup-extra-line grid items-end gap-2 border border-slate-200 p-2" style="grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));">
            <select data-extra-classification required class="w-full min-w-0 text-[11px] border-slate-300 rounded-none">
                <option value="">Chọn phân loại</option>
                @foreach($classifications as $classification)
                    <option value="{{ $classification }}">{{ $classification }} · {{ \App\Models\Product::classificationLabel($classification) }}</option>
                @endforeach
                @if($hasUnclassifiedProducts)
                    <option value="__unclassified">Chưa phân loại</option>
                @endif
            </select>
            <select data-extra-product name="" required disabled class="w-full min-w-0 text-[11px] border-slate-300 rounded-none">
                <option value="">Chọn sản phẩm</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" data-classification="{{ $product->classification ?: '__unclassified' }}" data-ppcb-id="{{ $product->ppcb_id }}">{{ $product->name }} · {{ $product->sku }} · {{ $product->unit }}</option>
                @endforeach
            </select>
            <select data-extra-ppcb name="" aria-label="PPCB" title="Mặc định theo PPCB của sản phẩm" class="w-full min-w-0 text-[11px] border-slate-300 rounded-none">
                <option value="">Mặc định</option>
                @foreach($ppcbs as $ppcb)
                    <option value="{{ $ppcb->id }}">{{ $ppcb->ma ? $ppcb->ma.' · ' : '' }}{{ $ppcb->ten_ppcb }}</option>
                @endforeach
            </select>
            <input data-extra-batch name="" type="text" maxlength="255" placeholder="Số lô dự kiến" class="w-full min-w-0 text-[11px] font-mono border-slate-300 rounded-none">
            <input data-extra-mfg name="" type="date" title="Ngày sản xuất dự kiến" class="w-full min-w-0 text-[11px] border-slate-300 rounded-none">
            <input data-extra-exp name="" type="date" title="Hạn sử dụng dự kiến" class="w-full min-w-0 text-[11px] border-slate-300 rounded-none">
            <div class="flex min-w-0 items-center gap-1">
                <input data-extra-quantity name="" type="number" min="0.0001" step="0.0001" placeholder="Số lượng" required class="w-full min-w-0 text-right text-[11px] font-mono border-slate-300 rounded-none">
                <button type="button" data-remove-extra aria-label="Xóa sản phẩm" title="Xóa sản phẩm" class="shrink-0 px-2 py-1 text-[11px] font-bold text-rose-700 hover:bg-rose-50">X</button>
            </div>
        </div>
    </template>
@push('scripts')
    <script>
        (() => {
            const addButton = document.getElementById('add-makeup-line');
            const container = document.getElementById('makeup-extra-lines');
            const template = document.getElementById('makeup-extra-line-template');
            if (!addButton || !container || !template) return;

            const filterProducts = (row, resetInvalidSelection) => {
                const classification = row.querySelector('[data-extra-classification]');
                const product = row.querySelector('[data-extra-product]');
                const selectedClassification = classification.value;
                const previousValue = product.value;
                product.disabled = selectedClassification === '';
                Array.from(product.options).forEach((option) => {
                    if (!option.value) return;
                    const visible = selectedClassification !== '' && option.dataset.classification === selectedClassification;
                    option.hidden = !visible;
                    option.disabled = !visible;
                });
                if (resetInvalidSelection && previousValue && product.selectedOptions[0]?.disabled) {
                    product.value = '';
                    row.querySelector('[data-extra-ppcb]').value = '';
                }
            };

            let lineIndex = 0;
            addButton.addEventListener('click', () => {
                const row = template.content.firstElementChild.cloneNode(true);
                const classification = row.querySelector('[data-extra-classification]');
                const product = row.querySelector('[data-extra-product]');
                const ppcb = row.querySelector('[data-extra-ppcb]');
                product.name = `extra_lines[${lineIndex}][product_id]`;
                row.querySelector('[data-extra-ppcb]').name = `extra_lines[${lineIndex}][ppcb_id]`;
                row.querySelector('[data-extra-quantity]').name = `extra_lines[${lineIndex}][planned_quantity]`;
                row.querySelector('[data-extra-batch]').name = `extra_lines[${lineIndex}][proposed_batch_number]`;
                row.querySelector('[data-extra-mfg]').name = `extra_lines[${lineIndex}][proposed_mfg_date]`;
                row.querySelector('[data-extra-exp]').name = `extra_lines[${lineIndex}][proposed_exp_date]`;
                classification.addEventListener('change', () => filterProducts(row, true));
                product.addEventListener('change', () => {
                    ppcb.value = product.selectedOptions[0]?.dataset.ppcbId || '';
                });
                filterProducts(row, false);
                row.querySelector('[data-remove-extra]').addEventListener('click', () => row.remove());
                container.appendChild(row);
                lineIndex += 1;
            });
        })();
    </script>
@endpush
</x-app-layout>

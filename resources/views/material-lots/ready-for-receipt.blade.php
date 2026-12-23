<x-app-layout>
    <x-slot name="header">
        <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Vật tư QC đạt chờ Kho nhập tồn chính thức</h2>
    </x-slot>

    <div class="space-y-3 px-2 py-2">
        @if(session('success'))
            <div class="border border-emerald-300 bg-emerald-50 p-2 text-xs font-semibold text-emerald-700">
                {{ session('success') }}
                @if(session('stock_receipt_lot_id'))
                    <a href="{{ route('material-lots.stock-receipt', session('stock_receipt_lot_id')) }}" target="_blank" rel="noopener" class="ml-2 underline">Xem / in phiếu {{ session('stock_receipt_code') }}</a>
                @endif
            </div>
        @endif
        @if(session('error'))<div class="border border-rose-300 bg-rose-50 p-2 text-xs font-semibold text-rose-700">{{ session('error') }}</div>@endif
        @if($errors->any())<div class="border border-rose-300 bg-rose-50 p-2 text-xs font-semibold text-rose-700">{{ $errors->first() }}</div>@endif
        <p class="text-xs text-slate-600">Chọn các lô QC đạt của cùng một đơn mua để lập chung một phiếu. Những lô chưa chọn tiếp tục chờ nhập.</p>

        @forelse($orders as $order)
            @php($lots = $order->items->flatMap->materialLots)
            <section class="border border-slate-300 bg-white">
                <div class="border-b border-slate-300 bg-slate-100 p-3 text-xs">
                    <strong>Đơn mua {{ $order->po_number }}</strong> · {{ $order->supplier->name ?? '---' }}
                </div>
                @if($canPostStockReceipt)
                    <form method="POST" action="{{ route('material-lots.stock-receipt.selected', $order) }}" data-confirm="Xác nhận lập một phiếu nhập kho cho các lô đã chọn và cộng tồn?" data-stock-receipt-form>
                        @csrf
                @endif
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-300 bg-slate-50 font-bold uppercase text-slate-700">
                            <tr>
                                @if($canPostStockReceipt)<th class="p-2"><label><input type="checkbox" data-select-all> Chọn tất cả</label></th>@endif
                                <th class="p-2">Loại / hàng hóa</th>
                                <th class="p-2">Lô / kết quả kiểm nghiệm</th>
                                <th class="p-2 text-right">Số lượng</th>
                                <th class="p-2">QC kết luận</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($lots as $lot)
                                <tr>
                                    @if($canPostStockReceipt)<td class="p-2"><input type="checkbox" name="lot_ids[]" value="{{ $lot->id }}" aria-label="Chọn {{ $lot->catalog_item->name ?? 'vật tư' }} lô {{ $lot->batch_number ?: '#'.$lot->id }}"></td>@endif
                                    <td class="p-2">{{ \App\Models\CatalogItem::labelForType($lot->material_type) }} · {{ $lot->catalog_item->name ?? '---' }} <span class="block font-mono text-[10px] text-slate-500">{{ $lot->catalog_item->sku ?? '' }}</span></td>
                                    <td class="p-2">
                                        @if($lot->material_type === 'raw_material')
                                            {{ $lot->batch_number }}
                                            <span class="block text-[10px] text-slate-500">NSX {{ $lot->mfg_date?->format('d/m/Y') }} · HSD {{ $lot->exp_date?->format('d/m/Y') }}</span>
                                        @else
                                            FIFO theo từng lần nhập
                                        @endif
                                        @foreach($lot->inspections->whereIn('inspection_stage', ['sensory_inspection', 'laboratory_inspection', 'qc_inspection']) as $inspection)
                                            @php($inspectionLabel = ['sensory_inspection' => 'Cảm quan', 'laboratory_inspection' => 'Kiểm nghiệm', 'qc_inspection' => 'QC'][$inspection->inspection_stage] ?? 'QC')
                                            <span class="block text-[10px] text-slate-500">
                                                {{ $inspectionLabel }}: {{ $inspection->result === 'passed' ? 'Đạt' : ($inspection->result === 'not_required' ? 'Không yêu cầu' : 'Không đạt') }}
                                                @if($inspection->report_number)
                                                    · PKN {{ $inspection->report_number }} · {{ $inspection->report_date?->format('d/m/Y') }}
                                                    @if($inspection->report_file)
                                                        · <a href="{{ route('material-lots.inspection-report', $inspection) }}" target="_blank" rel="noopener" class="text-blue-700 underline">Xem phiếu</a>
                                                    @endif
                                                @endif
                                            </span>
                                        @endforeach
                                    </td>
                                    <td class="p-2 text-right font-mono font-bold">{{ \App\Support\QuantityFormatter::format($lot->quantity) }} {{ $lot->unit }}</td>
                                    <td class="p-2">QC: {{ $lot->qcBy->name ?? 'Đã kết luận đạt' }}<span class="block text-[10px] text-slate-500">{{ $lot->qc_at?->format('d/m/Y H:i') }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($canPostStockReceipt)
                        <div class="border-t border-slate-200 p-3">
                            <button type="submit" data-stock-receipt-submit class="bg-emerald-700 px-3 py-1.5 text-xs font-bold uppercase text-white hover:bg-emerald-800">Lập phiếu nhập kho các lô đã chọn</button>
                        </div>
                    </form>
                @else
                    <p class="p-3 text-xs text-slate-500">Chế độ chỉ xem</p>
                @endif
            </section>
        @empty
            <div class="border border-slate-300 bg-white p-5 text-center text-xs text-slate-500">Không có lô QC đạt đang chờ Kho nhập.</div>
        @endforelse
        {{ $orders->links() }}
    </div>

    @push('scripts')
        <script>
            document.querySelectorAll('[data-stock-receipt-form]').forEach((form) => {
                const selectAll = form.querySelector('[data-select-all]');
                const lots = Array.from(form.querySelectorAll('input[name="lot_ids[]"]'));
                const submit = form.querySelector('[data-stock-receipt-submit]');
                const update = () => {
                    const selected = lots.filter((input) => input.checked).length;
                    selectAll.checked = selected === lots.length;
                    selectAll.indeterminate = selected > 0 && selected < lots.length;
                    submit.disabled = selected === 0;
                };
                selectAll.addEventListener('change', () => {
                    lots.forEach((input) => { input.checked = selectAll.checked; });
                    update();
                });
                lots.forEach((input) => input.addEventListener('change', update));
                update();
            });
        </script>
    @endpush
</x-app-layout>

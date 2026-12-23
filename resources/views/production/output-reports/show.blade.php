<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Xác nhận sản lượng · <span class="font-mono text-blue-700">{{ $productionOrder->production_code }}</span></h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $productionOrder->product->name }}
                    <span class="font-mono font-semibold text-blue-700">· Mã SP: {{ $productionOrder->product->sku ?: '---' }}</span>
                    @if($productionOrder->order) · Đơn bán {{ $productionOrder->order->order_code }} @endif
                    · Kế hoạch {{ \App\Support\QuantityFormatter::format($productionOrder->planned_quantity) }} {{ $productionOrder->unit }}
                </p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('production.work-orders.show', $productionOrder) }}" class="bg-slate-200 px-3 py-1.5 text-xs font-bold uppercase text-slate-700 hover:bg-slate-300">Chi tiết lệnh</a>
                <a href="{{ route('production.output-reports.index') }}" class="bg-slate-200 px-3 py-1.5 text-xs font-bold uppercase text-slate-700 hover:bg-slate-300">Danh sách</a>
            </div>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none space-y-3 px-2">
            @if(session('success'))<div class="border-l-4 border-emerald-600 bg-emerald-50 p-3 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900"><ul class="list-disc pl-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

            <section class="border border-slate-300 bg-white">
                <div class="border-b border-slate-300 bg-slate-100 p-3">
                    <h3 class="text-xs font-bold uppercase text-slate-700">Tình trạng nhãn trước khi báo sản lượng</h3>
                    <p class="mt-1 text-[11px] text-slate-600">Cần in, cấp phát và xác nhận đóng gói đủ tất cả nhãn yêu cầu trước khi chốt sản lượng.</p>
                </div>
                @php
                    $hasLabelLines = $productionOrder->labelRequests->contains(fn ($request) => $request->lines->isNotEmpty());
                @endphp
                @if($hasLabelLines)
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[650px] border-collapse text-left text-xs">
                            <thead class="bg-slate-50 text-[10px] uppercase text-slate-600"><tr><th class="p-2">QCĐG</th><th class="p-2 text-right">Cần in</th><th class="p-2 text-right">Đã in</th><th class="p-2 text-right">Đã cấp</th><th class="p-2 text-right">Đã đóng gói</th></tr></thead>
                            <tbody class="divide-y divide-slate-200">
                                @foreach($productionOrder->labelRequests as $labelRequest)
                                    @foreach($labelRequest->lines as $line)
                                        <tr>
                                            <td class="p-2 font-mono">{{ $line->pack_spec }}</td>
                                            <td class="p-2 text-right font-mono">{{ number_format((int) $line->labels_requested, 0, ',', '.') }}</td>
                                            <td class="p-2 text-right font-mono">{{ number_format($line->label_stats['printed'], 0, ',', '.') }}</td>
                                            <td class="p-2 text-right font-mono">{{ number_format($line->label_stats['issued'], 0, ',', '.') }}</td>
                                            <td class="p-2 text-right font-mono">{{ number_format($line->label_stats['packaged'], 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="p-3 text-xs text-slate-500">Lệnh chưa có yêu cầu nhãn.</p>
                @endif
            </section>

            @if($canReportOutput)
            <form method="POST" action="{{ route('production-orders.report-output', $productionOrder) }}" class="space-y-3 border border-slate-300 bg-white p-4" data-confirm="{{ 'Xác nhận sản lượng thực tế và nguyên liệu dự kiến trả kho?' }}">
                @csrf
                <input type="hidden" name="issued_lot_snapshot_present" value="1">
                <div class="border-b border-slate-200 bg-emerald-50 p-3">
                    <h3 class="text-xs font-bold uppercase text-emerald-900">Sản xuất xác nhận sản lượng hoàn thành</h3>
                    <p class="mt-1 text-xs text-emerald-800">Nhập sản lượng thực tế và lượng nguyên liệu chưa sử dụng dự kiến trả kho. Kho sẽ kiểm tra lượng trả thực tế trước khi hoàn tất lệnh.</p>
                </div>
                <div class="grid grid-cols-1 gap-3 p-3 sm:grid-cols-2">
                    <label class="text-xs font-semibold">Sản lượng thực tế <span class="text-rose-600">*</span>
                        <input type="number" name="actual_quantity" min="0.0001" step="0.0001" value="{{ old('actual_quantity', $productionOrder->planned_quantity) }}" required class="mt-1 w-full border-slate-300 text-right font-mono text-sm">
                    </label>
                    <label class="text-xs font-semibold">Hao hụt đóng gói <span class="font-normal text-slate-500">({{ $productionOrder->unit }})</span>
                        <input type="number" name="packaging_loss_quantity" min="0" step="0.0001" value="{{ old('packaging_loss_quantity', 0) }}" class="mt-1 w-full border-slate-300 text-right font-mono text-sm">
                    </label>
                    <label class="text-xs font-semibold">Lý do hao hụt
                        <input type="text" name="packaging_loss_reason" maxlength="500" value="{{ old('packaging_loss_reason') }}" class="mt-1 w-full border-slate-300 text-sm">
                    </label>
                </div>
                <div class="border-t border-slate-200 pt-3">
                    <h3 class="text-xs font-bold uppercase text-slate-700">Nguyên liệu chưa sử dụng, dự kiến trả kho</h3>
                    <p class="mt-1 text-[11px] text-slate-500">Nhập lượng dự kiến trả theo từng lô. Lượng tiêu hao bằng lượng đã xuất trừ lượng kho xác nhận trả.</p>
                    <div class="mt-2 grid grid-cols-1 gap-2 md:grid-cols-2">
                        @foreach($productionOrder->materials as $material)
                            @foreach($material->lots as $allocation)
                                @if((float) $allocation->issued_quantity > 0)
                                    @php $sourceLotCode = $allocation->supplierBatch?->batch_number ?? $allocation->batch_number ?? 'Lô nhà cung cấp'; @endphp
                                    <input type="hidden" name="issued_lot_ids[]" value="{{ $allocation->id }}">
                                    <label class="flex items-center justify-between gap-3 border border-slate-200 p-2 text-xs">
                                        <span>{{ $material->display_name }} <span class="font-mono text-blue-700">· Mã SP: {{ $material->product?->sku ?? $material->catalog_item?->sku ?? '---' }}</span> - {{ $sourceLotCode }}<span class="block text-[10px] text-slate-500">Đã xuất {{ \App\Support\QuantityFormatter::format($allocation->issued_quantity) }} {{ $material->unit }}</span></span>
                                        <input type="number" name="reported_returned_materials[{{ $allocation->id }}]" value="{{ old('reported_returned_materials.'.$allocation->id, 0) }}" min="0" max="{{ $allocation->issued_quantity }}" step="0.0001" class="w-32 border-slate-300 text-right font-mono text-xs" aria-label="Lượng dự kiến trả của lô {{ $sourceLotCode }}">
                                    </label>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                </div>
                <div class="flex justify-end border-t border-slate-200 pt-3"><button class="bg-emerald-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-emerald-800">Gửi xác nhận sản lượng</button></div>
            </form>
            @else
                <div class="border-l-4 border-blue-600 bg-blue-50 p-3 text-xs text-blue-900">Bạn có quyền xem thông tin sản lượng. Chỉ bộ phận Sản xuất mới có thể gửi xác nhận sản lượng.</div>
            @endif
        </div>
    </div>
</x-app-layout>

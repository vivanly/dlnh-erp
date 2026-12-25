<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Xử lý hàng lỗi trả lại</h2>
            <p class="mt-1 text-xs text-slate-500">Kinh doanh ghi nhận số lượng, loại và lý do trả → Kho xác nhận thực nhận → QC → đạt nhập lại / NG hủy / cần làm lại chuyển Kế hoạch và Sản xuất.</p>
        </div>
    </x-slot>

    <div class="py-3">
        <div class="max-w-none space-y-4 px-2">
            <section class="grid gap-2 border border-slate-300 bg-white p-3 sm:grid-cols-2 xl:grid-cols-5">
                <a href="{{ route('delivery-tracking.index', ['stage' => 'tracking']) }}" class="border-l-4 border-blue-600 bg-blue-50 p-2 text-xs"><strong>1 · Kinh doanh báo trả</strong><span class="mt-1 block text-[10px] text-slate-600">Ghi số lượng, loại trả và lý do</span></a>
                <a href="{{ route('warehouse.customer-returns') }}" class="border-l-4 border-cyan-600 bg-cyan-50 p-2 text-xs"><strong>2 · Kho nhận trả</strong><span class="mt-1 block text-[10px] text-slate-600">Đối chiếu số thực nhận, đưa vào khu cách ly</span></a>
                <a href="{{ route('warehouse.customer-returns') }}#return-items" class="border-l-4 border-amber-500 bg-amber-50 p-2 text-xs"><strong>3 · QC hàng trả</strong><span class="mt-1 block text-[10px] text-slate-600">Đạt nhập lại · NG hủy · cần làm lại chuyển Kế hoạch</span></a>
                <a href="{{ route('production-planning.approvals') }}" class="border-l-4 border-indigo-500 bg-indigo-50 p-2 text-xs"><strong>4 · Kế hoạch / Sản xuất / QC / đóng gói</strong><span class="mt-1 block text-[10px] text-slate-600">Duyệt lệnh làm lại, sản xuất, QC lô và đóng gói</span></a>
                <a href="{{ route('warehouse.production-batches') }}" class="border-l-4 border-emerald-600 bg-emerald-50 p-2 text-xs"><strong>5 · Kho nhập lô</strong><span class="mt-1 block text-[10px] text-slate-600">Chỉ nhập sau QC đạt và đóng gói xác nhận</span></a>
            </section>
            @if(session('success'))<div class="border-l-4 border-emerald-600 bg-emerald-50 p-3 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900"><ul class="list-disc pl-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

            <section class="space-y-3">
                <h3 class="text-xs font-bold uppercase text-slate-700">Phiếu Kinh doanh báo trả · Kho chờ xác nhận thực nhận</h3>
                @forelse($pendingReturns as $return)
                    <form method="POST" action="{{ route('warehouse.customer-returns.receive', $return) }}" class="border border-slate-300 bg-white">
                        @csrf
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 p-3">
                            <div><strong class="font-mono text-blue-700">{{ $return->order->order_code }}</strong> · {{ $return->order->customer->name ?? '---' }}
                                <span class="ml-2 text-[10px] text-slate-500">Kinh doanh báo {{ $return->reported_at?->format('d/m/Y H:i') }} · {{ $return->reportedBy->name ?? '' }}</span>
                            </div>
                            <span class="text-[10px] font-semibold text-amber-800">Kho xác nhận số thực nhận · hàng vào khu cách ly, chưa cộng tồn</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[850px] text-left text-xs">
                                <thead><tr class="border-b border-slate-200 text-[10px] uppercase text-slate-500"><th class="p-2">Mặt hàng / lô</th><th class="p-2">Loại trả / lý do</th><th class="p-2 text-right">Kinh doanh báo</th><th class="p-2 text-right">Kho thực nhận</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($return->items as $item)
                                        @php
                                            $sourceBatch = $item->allocation?->finishedBatch ?? $item->allocation?->supplierBatch;
                                        @endphp
                                        <tr>
                                            <td class="p-2">{{ $item->orderItem->rawMaterial->name ?? $item->orderItem->product->name ?? 'Mặt hàng' }}<span class="block font-mono text-[10px] text-slate-500">{{ $item->raw_material_batch !== null ? 'DLT · '.($item->raw_material_batch !== '' ? $item->raw_material_batch : 'Không số lô NCC') : ($sourceBatch->batch_number ?? '---') }}</span></td>
                                            <td class="p-2">{{ ['quality_defect' => 'Lỗi chất lượng', 'damaged' => 'Hư hỏng', 'wrong_item' => 'Giao sai hàng', 'excess' => 'Giao thừa', 'customer_request' => 'Khách đổi/trả', 'other' => 'Khác'][$item->return_type] ?? $item->return_type }}<span class="block text-[10px] text-slate-500">{{ $item->return_reason }}</span></td>
                                            <td class="p-2 text-right font-mono">{{ \App\Support\QuantityFormatter::format($item->reported_quantity) }}</td>
                                            <td class="p-2 text-right"><input type="number" name="items[{{ $item->id }}][quantity]" min="0" max="{{ $item->reported_quantity }}" step="0.0001" value="{{ old('items.'.$item->id.'.quantity', $item->reported_quantity) }}" required class="w-36 border-slate-300 text-right font-mono text-xs"></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="flex flex-wrap items-end gap-3 p-3">
                            <label class="min-w-[240px] flex-1 text-[10px] font-semibold text-slate-600">Ghi chú thực nhận<textarea name="note" rows="2" maxlength="2000" required class="mt-1 w-full border-slate-300 text-xs"></textarea></label>
                            <button class="bg-amber-600 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-amber-700">Xác nhận nhận vào khu cách ly</button>
                        </div>
                    </form>
                @empty
                    <p class="border border-slate-300 bg-white p-4 text-xs text-slate-500">Chưa có phiếu khách trả nào chờ Kho tiếp nhận.</p>
                @endforelse
            </section>

            <section class="border border-slate-300 bg-white">
                <div id="return-items" class="border-b border-slate-200 bg-slate-50 p-3">
                    <h3 class="text-xs font-bold uppercase text-slate-700">Phiếu hàng trả / quyết định QC</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1000px] text-left text-xs">
                        <thead><tr class="border-b border-slate-200 text-[10px] uppercase text-slate-500"><th class="p-2">Phiếu / Đơn</th><th class="p-2">Sản phẩm / Lô</th><th class="p-2 text-right">SL</th><th class="p-2">Trạng thái</th><th class="p-2">Kết quả QC / xử lý</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @if($returnItems->isEmpty())
                                <tr><td colspan="5" class="p-8 text-center text-slate-500">Chưa có phiếu hàng khách trả.</td></tr>
                            @else
                            @foreach($returnItems as $item)
                                @php
                                    $batch = $item->productionFinishedBatch ?? $item->supplierBatch;
                                @endphp
                                @php
                                    $returnStatusLabel = match($item->status) {
                                        'pending_inspection' => 'QC hàng trả · chờ kiểm tra',
                                        'not_received' => 'Kho xác nhận không nhận được hàng',
                                        'qc_passed_pending_restock' => 'QC đạt · chờ Kho nhập lại lô',
                                        'qc_failed_pending_disposal' => 'QC NG · chờ Kho lập phiếu hủy',
                                        'restocked' => 'Đã nhập lại đúng lô',
                                        'rework' => 'Kế hoạch / Sản xuất',
                                        'rework_qc_passed_pending_packaging' => 'QC lô tái sản xuất đạt · chờ đóng gói',
                                        'rework_qc_failed_pending_plan' => 'QC lô tái sản xuất NG · chờ Kế hoạch',
                                        'rework_packaged_pending_receipt' => 'Đã đóng gói · chờ Kho nhập lô',
                                        'reworked_received' => 'Đã tái sản xuất, QC đạt và Kho nhập',
                                        'discarded' => 'Đã lập phiếu hủy',
                                        default => $item->status,
                                    };
                                @endphp
                                <tr class="align-top">
                                    <td class="p-2"><strong class="font-mono">{{ $item->salesOrderReturn->order->order_code ?? '---' }}</strong><span class="block text-[10px] text-slate-500">Phiếu #{{ $item->sales_order_return_id }} · {{ $item->salesOrderReturn->received_at?->format('d/m/Y H:i') }}</span></td>
                                    <td class="p-2">{{ $item->raw_material_batch !== null ? ($item->orderItem->rawMaterial->name ?? 'Dược liệu thô') : ($item->orderItem->product->name ?? '---') }}<span class="block font-mono text-[10px] text-slate-500">{{ $item->raw_material_batch !== null ? 'DLT · '.($item->raw_material_batch !== '' ? $item->raw_material_batch : 'Không số lô NCC') : ($batch->batch_number ?? '---') }}</span></td>
                                    <td class="p-2 text-right font-mono">{{ \App\Support\QuantityFormatter::format($item->quantity) }}</td>
                                    <td class="p-2">{{ $returnStatusLabel }}
                                        @if($item->status === 'rework' && $item->reworkProductionOrder)
                                            @php
                                                $reworkStage = match($item->reworkProductionOrder->status) {
                                                    'pending_director_approval' => 'Kế hoạch chờ duyệt',
                                                    'released' => 'Kế hoạch đã duyệt · chờ sản xuất',
                                                    'materials_issued' => 'Đã cấp nguyên liệu · chờ sản xuất',
                                                    'production_started' => 'Đang sản xuất / đóng gói',
                                                    'production_reported' => 'Đã báo cáo · chờ QC lô',
                                                    'completed' => 'Sản xuất hoàn tất · chờ Kho nhập lô',
                                                    default => $item->reworkProductionOrder->status,
                                                };
                                            @endphp
                                            <a class="mt-1 block font-mono text-[10px] text-blue-700 hover:underline" href="{{ route('production.work-orders.show', $item->reworkProductionOrder) }}">{{ $item->reworkProductionOrder->production_code }} · {{ $reworkStage }}</a>
                                        @endif
                                        @if($item->status === 'rework_packaged_pending_receipt' && $canReceiveReturns)
                                            <a class="mt-1 block text-[10px] font-semibold text-blue-700 hover:underline" href="{{ route('warehouse.production-batches') }}">Mở phiếu nhập lô thành phẩm</a>
                                        @endif
                                        @if($item->warehouseDisposition)<span class="mt-1 block font-mono text-[10px] text-emerald-700">{{ $item->warehouseDisposition->document_number }} · {{ \App\Support\QuantityFormatter::format($item->warehouseDisposition->quantity) }} {{ $item->orderItem->unit ?? $item->orderItem->product->unit ?? $item->orderItem->rawMaterial->unit ?? '' }}</span>@endif
                                    </td>
                                    <td class="p-2">
                                        @php
                                            $hasReturnAction = ($item->status === 'pending_inspection' && $canInspectReturns)
                                                || (in_array($item->status, ['qc_passed_pending_restock', 'qc_failed_pending_disposal'], true) && $canReceiveReturns)
                                                || ($item->status === 'rework' && $item->reworkProductionOrder?->status === 'completed' && $canInspectReturns)
                                                || ($item->status === 'rework_qc_passed_pending_packaging' && $item->reworkFinishedBatch && $canPackageRework)
                                                || ($item->status === 'rework_qc_failed_pending_plan' && $canPlanRework)
                                                || $item->status === 'rework_packaged_pending_receipt';
                                        @endphp
                                        @if($item->status === 'pending_inspection' && $canInspectReturns)
                                            <form method="POST" action="{{ route('warehouse.customer-returns.inspect', $item) }}" class="flex min-w-[440px] flex-wrap items-end gap-2">
                                                @csrf @method('PATCH')
                                                <label class="text-[10px]">Quyết định<select name="decision" required class="mt-1 block border-slate-300 text-xs"><option value="">-- Chọn --</option><option value="restock">Đạt · nhập lại tồn đúng lô</option>@if($item->raw_material_batch === null)<option value="rework">Tái sản xuất</option>@endif<option value="discard">Hủy</option></select></label>
                                                <label class="min-w-[170px] flex-1 text-[10px]">Ghi chú QC<input name="inspection_note" required maxlength="2000" class="mt-1 w-full border-slate-300 text-xs"></label>
                                                <button class="bg-emerald-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white">Lưu quyết định</button>
                                            </form>
                                        @endif
                                        @if(in_array($item->status, ['qc_passed_pending_restock', 'qc_failed_pending_disposal'], true) && $canReceiveReturns)
                                            <form method="POST" action="{{ route('warehouse.customer-returns.warehouse-disposition', $item) }}" class="flex min-w-[360px] flex-wrap items-end gap-2">
                                                @csrf
                                                <p class="w-full text-[10px] text-slate-600">QC đã chốt {{ $item->status === 'qc_passed_pending_restock' ? 'Đạt' : 'NG' }}. Kho xác nhận đúng {{ \App\Support\QuantityFormatter::format($item->quantity) }} {{ $item->orderItem->unit ?? $item->orderItem->product->unit ?? $item->orderItem->rawMaterial->unit ?? '' }} để lập {{ $item->status === 'qc_passed_pending_restock' ? 'phiếu nhập lại lô' : 'phiếu hủy hàng trả' }}.</p>
                                                <label class="min-w-[200px] flex-1 text-[10px]">Ghi chú kho<input name="note" required maxlength="1000" class="mt-1 w-full border-slate-300 text-xs"></label>
                                                <button class="bg-blue-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white">{{ $item->status === 'qc_passed_pending_restock' ? 'Lập phiếu nhập lại' : 'Lập phiếu hủy' }}</button>
                                            </form>
                                        @endif
                                        @if($item->status === 'rework' && $item->reworkProductionOrder?->status === 'completed' && $canInspectReturns)
                                            <form method="POST" enctype="multipart/form-data" action="{{ route('warehouse.customer-returns.rework-qc', $item) }}" class="flex min-w-[560px] flex-wrap items-end gap-2">
                                                @csrf
                                                <label class="text-[10px]">Kết quả QC<select name="qc_result" required class="mt-1 block border-slate-300 text-xs"><option value="passed">Đạt</option><option value="failed">NG</option></select></label>
                                                <label class="min-w-[170px] flex-1 text-[10px]">Số phiếu kiểm nghiệm<input name="qc_test_report" required maxlength="255" class="mt-1 w-full border-slate-300 text-xs"></label>
                                                <label class="text-[10px]">Ngày QC<input type="date" name="qc_date" required value="{{ today()->toDateString() }}" class="mt-1 block border-slate-300 text-xs"></label>
                                                <label class="text-[10px]">Tệp PKN<input type="file" name="qc_test_report_file" required accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block max-w-[180px] text-[10px]"></label>
                                                <label class="min-w-[180px] flex-1 text-[10px]">Ghi chú QC<input name="qc_note" required maxlength="2000" class="mt-1 w-full border-slate-300 text-xs"></label>
                                                <button class="bg-amber-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white">Lưu QC lô</button>
                                            </form>
                                        @endif
                                        @if($item->status === 'rework_qc_passed_pending_packaging' && $item->reworkFinishedBatch && $canPackageRework)
                                            <form method="POST" action="{{ route('warehouse.customer-returns.rework-packaging', $item) }}" class="flex min-w-[420px] flex-wrap items-end gap-2">
                                                @csrf
                                                <label class="text-[10px]">SL đóng gói<input type="number" name="packaged_quantity" min="0.0001" max="{{ $item->reworkFinishedBatch->initial_quantity }}" step="0.0001" value="{{ $item->reworkFinishedBatch->initial_quantity }}" required class="mt-1 block w-32 border-slate-300 text-right font-mono text-xs"></label>
                                                <label class="min-w-[180px] flex-1 text-[10px]">Ghi chú đóng gói<input name="packaging_note" required maxlength="1000" class="mt-1 w-full border-slate-300 text-xs"></label>
                                                <button class="bg-indigo-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white">Xác nhận đóng gói</button>
                                            </form>
                                        @endif
                                        @if($item->status === 'rework_qc_failed_pending_plan' && $canPlanRework)
                                            <form method="POST" action="{{ route('warehouse.customer-returns.rework-again', $item) }}" data-confirm="Tạo lệnh tái sản xuất lại và chuyển Kế hoạch duyệt?">
                                                @csrf
                                                <button class="bg-rose-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white">Kế hoạch · tạo lệnh làm lại</button>
                                            </form>
                                        @endif
                                        @if($item->status === 'rework_packaged_pending_receipt')
                                            <span class="text-[10px] text-emerald-700">QC đạt · đã xác nhận đóng gói · chưa cộng tồn</span>
                                        @endif
                                        @unless($hasReturnAction)
                                            <span>{{ $item->inspection_note ?: 'Chưa có kết luận' }}</span>
                                            @if($item->reworkProductionOrder)<span class="block font-mono text-[10px] text-blue-700">Lệnh tái sản xuất {{ $item->reworkProductionOrder->production_code }}</span>@endif
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                            @endif
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-200 p-3">{{ $returnItems->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>

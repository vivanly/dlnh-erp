<x-app-layout>
    <x-slot name="header">
        <div class="min-w-0">
            <h2 class="font-bold text-base text-slate-800 tracking-tight">
                {{ $typeLabel }} · Kiểm tra chất lượng
            </h2>
            <p class="mt-0.5 text-xs font-normal text-slate-500">
                Cảm quan trước, kiểm nghiệm sau cảm quan đạt; lô không đạt chờ Kinh doanh quyết định.
            </p>
        </div>
    </x-slot>

    <div class="material-lots-page">
        <div class="material-lots-content space-y-3 px-2 py-2">
            @if(session('success'))<div class="border border-emerald-300 bg-emerald-50 p-2 text-xs font-semibold text-emerald-700">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="border border-rose-300 bg-rose-50 p-2 text-xs font-semibold text-rose-700">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="border border-rose-300 bg-rose-50 p-2 text-xs font-semibold text-rose-700">{{ $errors->first() }}</div>@endif

            @unless($canQc)
                <div class="border border-blue-200 bg-blue-50 p-3 text-xs text-blue-900">Chế độ chỉ xem. Chỉ QC và IT được ghi nhận kết quả kiểm tra.</div>
            @endunless
            <div class="border-l-4 border-blue-500 bg-blue-50 px-3 py-2 text-xs text-blue-900">
                @if(request('menu') === 'warehouse')
                    <strong>Cách xem:</strong> Mỗi dòng bên dưới là một lô hoặc nhóm lô. Nhóm lô có nút “Mở chi tiết các lô”; nhấn mã phiếu nhập kho để xem hoặc in phiếu.
                @else
                    <strong>Cách xem:</strong> Mỗi dòng là một lô. Nhấn mã phiếu tiếp nhận tạm hoặc phiếu nhập kho để xem hoặc in chứng từ.
                @endif
            </div>

            @if($stage === 'qc')
            @php
                $menuContext = request('menu') === 'warehouse' ? ['menu' => 'warehouse'] : [];
            @endphp
            <div class="material-lots-tabs overflow-x-auto border border-slate-200 bg-white">
                <div class="flex min-w-max gap-1 p-1">
                    <a href="{{ route('qc.material-lots.index', ['type' => 'raw_material'] + $menuContext) }}" class="shrink-0 rounded px-3 py-1.5 text-xs font-semibold {{ $type === 'raw_material' ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-100' }}">Dược liệu thô</a>
                    <a href="{{ route('qc.material-lots.index', ['type' => 'ingredient'] + $menuContext) }}" class="shrink-0 rounded px-3 py-1.5 text-xs font-semibold {{ $type === 'ingredient' ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-100' }}">Nguyên liệu</a>
                    <a href="{{ route('qc.material-lots.index', ['type' => 'accessory'] + $menuContext) }}" class="shrink-0 rounded px-3 py-1.5 text-xs font-semibold {{ $type === 'accessory' ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-100' }}">Phụ liệu</a>
                    <a href="{{ route('qc.material-lots.index', ['type' => 'excipient'] + $menuContext) }}" class="shrink-0 rounded px-3 py-1.5 text-xs font-semibold {{ $type === 'excipient' ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-100' }}">Tá dược</a>
                    <a href="{{ route('qc.material-lots.index', ['type' => 'packaging'] + $menuContext) }}" class="shrink-0 rounded px-3 py-1.5 text-xs font-semibold {{ $type === 'packaging' ? 'bg-blue-700 text-white' : 'text-slate-600 hover:bg-slate-100' }}">Bao bì</a>
                </div>
            </div>
            @endif

            <form method="GET" action="{{ route('qc.material-lots.index') }}" class="material-lots-filter flex flex-wrap items-center gap-2 border border-slate-300 bg-white p-3">
                <input type="hidden" name="type" value="{{ $type }}">
                @if(request('menu') === 'warehouse')
                    <input type="hidden" name="menu" value="warehouse">
                @endif
                <label class="block w-full sm:w-72">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Tìm vật tư hoặc số lô</span>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Nhập tên, mã vật tư hoặc số lô..." class="w-full border-slate-300 py-1.5 text-xs">
                </label>
                <label class="block w-full sm:w-auto">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Trạng thái</span>
                    <select name="status" class="w-full border-slate-300 py-1.5 text-xs sm:min-w-56">
                        <option value="">Tất cả trạng thái</option>
                        <option value="pending_sensory_inspection" @selected(request('status') === 'pending_sensory_inspection')>Chờ kiểm tra cảm quan</option>
                        <option value="pending_lab_inspection" @selected(request('status') === 'pending_lab_inspection')>Chờ kiểm nghiệm</option>
                        <option value="pending_purchase_decision" @selected(request('status') === 'pending_purchase_decision')>Chờ quyết định giữ hoặc trả hàng</option>
                        <option value="pending_supplier_return" @selected(request('status') === 'pending_supplier_return')>Không đạt · Chờ trả nhà cung cấp</option>
                        <option value="returned_supplier" @selected(request('status') === 'returned_supplier')>Đã trả nhà cung cấp</option>
                        <option value="qc_passed_pending_receipt" @selected(request('status') === 'qc_passed_pending_receipt')>Đạt · Chờ nhập kho</option>
                        <option value="active" @selected(request('status') === 'active')>Đã nhập kho</option>
                    </select>
                </label>
                <button class="material-lots-filter-button px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold uppercase tracking-wider">Lọc danh sách</button>
            </form>

            <section class="material-lots-list bg-white border border-slate-300">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
                    <h3 class="text-sm font-semibold text-slate-800">Danh sách lô vật tư</h3>
                    <span class="text-xs text-slate-500">{{ $lots->total() }} {{ request('menu') === 'warehouse' ? 'dòng kết quả' : 'lô' }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="material-lots-table w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-200/80 font-bold uppercase text-[11px] text-slate-700 border-b border-slate-300">
                                <th class="p-3">Vật tư / sản phẩm</th>
                                <th class="p-3">Đơn mua / nhà cung cấp</th>
                                <th class="p-3 text-center">Số lượng</th>
                                <th class="p-3">Số lô &amp; hạn sử dụng</th>
                                <th class="p-3">Trạng thái kiểm tra</th>
                                <th class="p-3">Phiếu nhập kho</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                        @php
                            $lotGroups = request('menu') === 'warehouse'
                                ? $lots->getCollection()
                                : $lots->getCollection()->map(fn ($lot) => collect([$lot]));
                        @endphp
                        @forelse($lotGroups as $lotGroup)
                            @php
                                $groupedReceipt = $lotGroup->count() > 1;
                            @endphp
                            @if($groupedReceipt)
                                @php
                                    $firstGroupLot = $lotGroup->first();
                                @endphp
                                <tr class="material-lots-group-summary">
                                    <td colspan="6">
                                        <div class="material-lots-group-content">
                                            <div>
                                                <div class="material-lots-group-heading">
                                                    <span class="material-lots-group-badge">{{ $lotGroup->count() }} lô trong phiếu này</span>
                                                    <a href="{{ route('material-lots.stock-receipt', $firstGroupLot) }}" target="_blank" rel="noopener" class="material-lots-group-receipt">
                                                        Xem phiếu nhập kho: {{ $firstGroupLot->stockReceipt?->receipt_code ?? $firstGroupLot->stock_receipt_code }}
                                                    </a>
                                                </div>
                                                <p>Đơn mua: {{ $firstGroupLot->purchaseOrderItem->purchaseOrder->po_number ?? '---' }} · Nhà cung cấp: {{ $firstGroupLot->purchaseOrderItem->purchaseOrder->supplier->name ?? '---' }}</p>
                                                <p>Mặt hàng: {{ $lotGroup->take(2)->map(fn ($item) => $item->catalog_item->name ?? '---')->implode(' · ') }}@if($lotGroup->count() > 2) · ... @endif</p>
                                            </div>
                                            <button type="button" class="material-lots-group-toggle" data-lot-group-toggle="{{ $firstGroupLot->material_stock_receipt_id }}" aria-expanded="false" aria-controls="{{ $lotGroup->map(fn ($item) => 'lot-group-row-'.$item->id)->implode(' ') }}" hidden>
                                                Mở chi tiết {{ $lotGroup->count() }} lô
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                            @foreach($lotGroup as $lot)
                            @php 
                                $isRaw = $lot->material_type === 'raw_material'; 
                                $isSensory = $stage === 'qc' && $lot->status === 'pending_sensory_inspection' && $canQc;
                                $isLab = $stage === 'qc' && $lot->status === 'pending_lab_inspection' && $canQc;
                                $isCurrentForm = (string) old('_material_lot') === (string) $lot->id;
                                $statusColors = [
                                    'temporary_stored' => 'bg-slate-100 text-slate-800',
                                    'pending_sensory_inspection' => 'bg-blue-100 text-blue-800',
                                    'pending_lab_inspection' => 'bg-cyan-100 text-cyan-800',
                                    'pending_purchase_decision' => 'bg-amber-100 text-amber-800',
                                    'pending_supplier_return' => 'bg-rose-100 text-rose-800',
                                    'returned_supplier' => 'bg-slate-100 text-slate-700',
                                    'qc_passed_pending_receipt' => 'bg-lime-100 text-lime-800',
                                    'active' => 'bg-emerald-100 text-emerald-800',
                                    'rejected' => 'bg-rose-100 text-rose-800',
                                ];
                            @endphp
                            <tr class="align-top hover:bg-slate-50" @if($groupedReceipt) id="lot-group-row-{{ $lot->id }}" data-lot-group-row="{{ $firstGroupLot->material_stock_receipt_id }}" @endif>
                                <td class="p-3 font-medium" data-label="Vật tư / sản phẩm">
                                    <span class="inline-block mb-1 text-[10px] font-bold uppercase px-2 py-0.5 rounded {{ $isRaw ? 'bg-emerald-100 text-emerald-800' : 'bg-violet-100 text-violet-800' }}">
                                        {{ \App\Models\CatalogItem::labelForType($lot->material_type) }}
                                    </span>
                                    <div class="font-semibold">{{ $lot->catalog_item->name ?? '---' }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $lot->catalog_item->sku ?? '' }}</div>
                                </td>
                                <td class="p-3" data-label="Đơn mua / nhà cung cấp">
                                    <div class="font-semibold">{{ $lot->purchaseOrderItem->purchaseOrder->po_number ?? '---' }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $lot->purchaseOrderItem->purchaseOrder->supplier->name ?? '---' }}</div>
                                    @if($lot->materialReceipt)
                                        <div class="mt-1 text-[10px] text-slate-600">Tiếp nhận tạm <a href="{{ route('material-receipts.show', $lot->materialReceipt) }}" target="_blank" class="font-mono font-semibold text-blue-700 underline">{{ $lot->materialReceipt->receipt_code }}</a></div>
                                    @endif
                                    @if($lot->parent_lot_id)<div class="text-[10px] text-slate-500">Tách từ lô nhập #{{ $lot->parent_lot_id }}</div>@endif
                                </td>
                                <td class="p-3 text-center font-mono font-bold tabular-nums" data-label="Số lượng">{{ \App\Support\QuantityFormatter::format($lot->quantity) }}<br><span class="text-slate-500 text-[10px]">{{ $lot->unit }}</span></td>
                                <td class="p-3 text-sm" data-label="Số lô & hạn sử dụng">
                                    @if($isRaw)
                                        <div class="font-mono font-bold text-blue-700">{{ $lot->batch_number ?: 'Chưa có lô' }}</div>
                                        <div class="text-[10px] text-slate-500">Ngày sản xuất: {{ $lot->mfg_date?->format('d/m/Y') ?? '---' }}</div>
                                        <div class="text-[10px] text-slate-500">Hạn sử dụng: {{ $lot->exp_date?->format('d/m/Y') ?? '---' }}</div>
                                    @else
                                        <div class="text-[10px] text-slate-500">Không cần COA hoặc số lô nhà cung cấp</div>
                                    @endif
                                </td>
                                <td class="p-3" data-label="Trạng thái kiểm tra">
                                    <span class="inline-block border px-2 py-1 text-[10px] font-bold rounded {{ $statusColors[$lot->status] ?? 'bg-slate-100 text-slate-800' }}">{{ $lot->status_label }}</span>
                                    @if($lot->status === 'pending_purchase_decision')
                                        <div class="mt-1 text-[10px] text-slate-700">Đạt {{ \App\Support\QuantityFormatter::format($lot->qc_passed_quantity) }} · Không đạt {{ \App\Support\QuantityFormatter::format((float) $lot->quantity - (float) $lot->qc_passed_quantity) }} {{ $lot->unit }}</div>
                                    @endif
                                    @if($lot->qc_note)<div class="text-[10px] text-slate-600 mt-1 p-1 bg-slate-50">{{ $lot->qc_note }}</div>@endif
                                    @php($qcInspections = $lot->inspections->whereIn('inspection_stage', ['sensory_inspection', 'laboratory_inspection', 'passed_part_sensory', 'passed_part_laboratory', 'qc_inspection']))
                                    @if($qcInspections->isNotEmpty())
                                        <details class="material-lots-inspection-details">
                                            <summary>Chi tiết kiểm tra ({{ $qcInspections->count() }})</summary>
                                            <div class="mt-2 space-y-2">
                                                @foreach($qcInspections as $inspection)
                                                    @php($inspectionLabel = ['sensory_inspection' => 'Cảm quan', 'laboratory_inspection' => 'Kiểm nghiệm', 'passed_part_sensory' => 'Cảm quan phần đạt', 'passed_part_laboratory' => 'Kiểm nghiệm phần đạt', 'qc_inspection' => 'QC'][$inspection->inspection_stage] ?? 'QC')
                                                    <div class="border-t border-slate-200 pt-2 text-left text-[11px] leading-5">
                                                        <div class="font-semibold">{{ $inspectionLabel }}: {{ $inspection->result === 'passed' ? 'Đạt' : ($inspection->result === 'failed' ? 'Không đạt' : ($inspection->result === 'not_required' ? 'Không yêu cầu' : $inspection->result)) }}</div>
                                                        @if($inspection->report_number)
                                                            <div>Phiếu kiểm nghiệm: {{ $inspection->report_number }} · {{ $inspection->report_date?->format('d/m/Y') }}</div>
                                                            @if($inspection->report_file)
                                                                <a href="{{ route('material-lots.inspection-report', $inspection) }}" target="_blank" rel="noopener" class="text-blue-700 underline">Xem phiếu kiểm nghiệm</a>
                                                            @endif
                                                        @endif
                                                        <div class="text-slate-500">{{ $inspection->checker->name ?? '---' }} · {{ $inspection->checked_at?->format('d/m/Y H:i') }}</div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif
                                </td>
                                <td class="material-lots-actions p-3 space-y-2" data-label="Thao tác">
                                    @if($lot->status === 'active' && ($lot->stockReceipt || $lot->stock_receipt_code))
                                        @unless($groupedReceipt)
                                        <a href="{{ route('material-lots.stock-receipt', $lot) }}" target="_blank" rel="noopener" class="material-lots-receipt-link">
                                            <span class="text-[10px] font-semibold uppercase tracking-wide">Phiếu nhập kho</span>
                                            <span class="font-mono text-xs font-bold">{{ $lot->stockReceipt?->receipt_code ?? $lot->stock_receipt_code }}</span>
                                            <span class="text-[11px] font-medium">Mở phiếu chi tiết <span aria-hidden="true">→</span></span>
                                        </a>
                                        @else
                                            <span class="text-[10px] text-slate-500">Phiếu nhập ở nhóm phía trên</span>
                                        @endunless
                                        @if($lot->stockReceipt?->is_historical_group && $lot->stock_receipt_code)
                                            <a href="{{ route('material-lots.stock-receipt', ['materialLot' => $lot, 'original' => 1]) }}" target="_blank" rel="noopener" class="block text-[10px] text-blue-700 underline">Phiếu cũ {{ $lot->stock_receipt_code }}</a>
                                        @endif
                                    @elseif($isSensory || $isLab)
                                        <button type="button" class="material-lots-qc-open {{ $isSensory ? 'material-lots-qc-sensory' : 'material-lots-qc-lab' }}" data-qc-form-toggle aria-controls="qc-form-{{ $lot->id }}" aria-haspopup="dialog">
                                            {{ $isSensory ? 'Ghi nhận cảm quan' : 'Ghi nhận kiểm nghiệm' }}
                                        </button>
                                    @elseif($canQc && $stage === 'qc' && in_array($lot->status, ['pending_supplier_return', 'rejected'], true))
                                        <a href="{{ route('supplier-returns.index') }}" class="block w-full px-2 py-1 text-center text-[10px] font-bold uppercase text-rose-700 underline">Lô chờ trả NCC · Mở xử lý trả hàng</a>
                                    @elseif($canQc && $stage === 'qc' && $lot->status === 'pending_purchase_decision')
                                        <a href="{{ route('purchase-orders.show', $lot->purchaseOrderItem->purchase_order_id) }}" class="text-blue-700 underline text-[10px]">Chờ Kinh doanh quyết định</a>
                                    @endif
                                    @if($isSensory || $isLab)
                                        <dialog id="qc-form-{{ $lot->id }}" class="erp-form-modal material-lots-qc-dialog" aria-labelledby="qc-form-title-{{ $lot->id }}" @if($isCurrentForm) data-qc-reopen @endif>
                                        <div class="material-lots-qc-panel">
                                            <div class="material-lots-qc-panel-header">
                                                <div>
                                                    <h3 id="qc-form-title-{{ $lot->id }}">{{ $isSensory ? 'Ghi nhận cảm quan' : 'Ghi nhận kiểm nghiệm' }}</h3>
                                                    <p>{{ $lot->catalog_item->name ?? 'Vật tư' }} · Lô {{ $lot->batch_number ?: '#'.$lot->id }} · {{ \App\Support\QuantityFormatter::format($lot->quantity) }} {{ $lot->unit }}</p>
                                                </div>
                                                <button type="button" data-qc-form-close>Đóng</button>
                                            </div>
                                            @if($isCurrentForm && ($errors->any() || session('error')))
                                                <div class="border border-red-300 bg-red-50 p-2 text-xs text-red-800" role="alert">{{ $errors->first() ?: session('error') }}</div>
                                            @endif
                                            <form method="POST" action="{{ $isSensory ? route('material-lots.sensory-inspect', $lot) : route('material-lots.lab-inspect', $lot) }}" @if($isLab) enctype="multipart/form-data" @endif class="material-lots-qc-entry space-y-3">
                                                @csrf
                                                <input type="hidden" name="_material_lot" value="{{ $lot->id }}">
                                                @if($isSensory)
                                                    <label class="block text-xs font-semibold text-slate-700">Kết quả cảm quan
                                                        <select name="sensory_result" required class="mt-1 w-full text-sm border-slate-300" data-sensory-result>
                                                            <option value="" disabled @selected(!$isCurrentForm || !old('sensory_result'))>-- Chọn kết quả --</option>
                                                            <option value="passed" @selected($isCurrentForm && old('sensory_result') === 'passed')>Đạt</option>
                                                            <option value="failed" @selected($isCurrentForm && old('sensory_result') === 'failed')>Không đạt</option>
                                                        </select>
                                                    </label>
                                                    <label class="block text-xs font-semibold text-slate-700">Nhận xét cảm quan
                                                        <textarea name="sensory_findings" rows="2" maxlength="2000" class="mt-1 w-full text-sm border-slate-300">{{ $isCurrentForm ? old('sensory_findings') : '' }}</textarea>
                                                    </label>
                                                    <label class="block text-xs font-semibold text-slate-700" data-failed-quantity-label hidden>Số lượng không đạt cảm quan ({{ $lot->unit }})
                                                        <input type="number" name="failed_quantity" min="0.0001" max="{{ $lot->quantity }}" step="0.0001" value="{{ $isCurrentForm ? old('failed_quantity') : '' }}" class="mt-1 w-full text-sm border-slate-300" data-failed-quantity>
                                                    </label>
                                                @else
                                                    <label class="block text-xs font-semibold text-slate-700">Kết quả kiểm nghiệm
                                                        <select name="lab_result" required class="mt-1 w-full text-sm border-slate-300" data-lab-result>
                                                            <option value="" disabled @selected(!$isCurrentForm || !old('lab_result'))>-- Chọn kết quả --</option>
                                                            <option value="not_required" @selected($isCurrentForm && old('lab_result') === 'not_required')>Không yêu cầu kiểm nghiệm</option>
                                                            <option value="passed" @selected($isCurrentForm && old('lab_result') === 'passed')>Đạt</option>
                                                            <option value="failed" @selected($isCurrentForm && old('lab_result') === 'failed')>Không đạt</option>
                                                        </select>
                                                    </label>
                                                    <label class="block text-xs font-semibold text-slate-700">Số phiếu kiểm nghiệm
                                                        <input type="text" name="qc_test_report" value="{{ $isCurrentForm ? old('qc_test_report') : '' }}" maxlength="255" class="mt-1 w-full text-sm border-slate-300" data-report-field>
                                                    </label>
                                                    <label class="block text-xs font-semibold text-slate-700">Ngày phiếu kiểm nghiệm
                                                        <input type="date" name="qc_date" value="{{ $isCurrentForm ? old('qc_date') : '' }}" class="mt-1 w-full text-sm border-slate-300" data-report-field>
                                                    </label>
                                                    <label class="block text-xs font-semibold text-slate-700" data-report-file-label>Tệp phiếu kiểm nghiệm
                                                        <input type="file" name="qc_test_report_file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="mt-1 block w-full font-normal" data-report-file>
                                                    </label>
                                                    @if($isCurrentForm && ($errors->any() || session('error')))
                                                        <p class="text-xs text-slate-600">Nếu cần kiểm nghiệm, vui lòng chọn lại tệp phiếu kiểm nghiệm.</p>
                                                    @endif
                                                    <label class="block text-xs font-semibold text-slate-700">Nhận xét kiểm nghiệm
                                                        <textarea name="lab_findings" rows="2" maxlength="2000" class="mt-1 w-full text-sm border-slate-300">{{ $isCurrentForm ? old('lab_findings') : '' }}</textarea>
                                                    </label>
                                                    <label class="block text-xs font-semibold text-slate-700" data-lab-failed-label hidden>Số lượng không đạt kiểm nghiệm ({{ $lot->unit }})
                                                        <input type="number" name="failed_quantity" min="0.0001" max="{{ $lot->quantity }}" step="0.0001" value="{{ $isCurrentForm ? old('failed_quantity') : '' }}" class="mt-1 w-full text-sm border-slate-300" data-failed-quantity>
                                                    </label>
                                                @endif
                                                <label class="block text-xs font-semibold text-slate-700">Lý do không đạt
                                                    <textarea name="qc_note" rows="2" maxlength="1000" class="mt-1 w-full text-sm border-slate-300" placeholder="Bắt buộc nếu không đạt">{{ $isCurrentForm ? old('qc_note') : '' }}</textarea>
                                                </label>
                                                @if($isSensory)
                                                    <p class="text-xs text-slate-500">Nếu chỉ một phần không đạt, phần còn lại chờ Kinh doanh quyết định giữ hay trả.</p>
                                                @endif
                                                <div class="flex justify-end">
                                                    <button type="submit" class="bg-blue-700 px-4 py-2 text-xs font-bold text-white hover:bg-blue-800">{{ $isSensory ? 'Lưu kết quả cảm quan' : 'Lưu kết quả kiểm nghiệm' }}</button>
                                                </div>
                                            </form>
                                        </div>
                                        </dialog>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="6" class="p-8 text-center text-sm text-slate-500">Không có {{ strtolower($typeLabel) }} chờ xử lý.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="mt-4">
                {{ $lots->links() }}
            </div>
        </div>
    </div>
    <style>
        .erp-main-content .material-lots-table tr[data-lot-group-row][hidden] { display: none !important; }
        .erp-main-content .material-lots-table .material-lots-group-summary td { padding: .8rem 1rem; background: #f8fbff; }
        .material-lots-group-content { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .material-lots-group-content p { margin: .25rem 0 0; color: #64748b; font-size: .7rem; }
        .material-lots-group-heading { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .material-lots-group-badge { padding: .2rem .5rem; border-radius: .25rem; background: #dcfce7; color: #166534; font-size: .65rem; font-weight: 700; }
        .material-lots-group-receipt { color: #1d4ed8; font-family: ui-monospace, monospace; font-size: .75rem; font-weight: 700; }
        .material-lots-group-receipt:hover { text-decoration: underline; }
        .material-lots-group-toggle { flex-shrink: 0; padding: .45rem .7rem; border: 1px solid #bfdbfe; border-radius: .3rem; background: white; color: #1d4ed8; font-size: .7rem; font-weight: 700; }
        .material-lots-group-toggle:hover { background: #eff6ff; }
    </style>
@push('scripts')
    <script>
        document.querySelectorAll('[data-lot-group-toggle]').forEach((button) => {
            const rows = Array.from(document.querySelectorAll('[data-lot-group-row]'))
                .filter((row) => row.dataset.lotGroupRow === button.dataset.lotGroupToggle);
            const label = button.textContent.trim();
            rows.forEach((row) => { row.hidden = true; });
            button.hidden = false;
            button.addEventListener('click', () => {
                const expanded = button.getAttribute('aria-expanded') === 'true';
                rows.forEach((row) => { row.hidden = expanded; });
                button.setAttribute('aria-expanded', String(!expanded));
                button.textContent = expanded ? label : 'Thu gọn';
            });
        });

        document.querySelectorAll('[data-qc-form-toggle]').forEach((button) => {
            const dialog = document.getElementById(button.getAttribute('aria-controls'));
            const close = dialog.querySelector('[data-qc-form-close]');
            button.addEventListener('click', () => {
                dialog.showModal();
                dialog.querySelector('select').focus();
            });
            close.addEventListener('click', () => dialog.close());
            if (dialog.hasAttribute('data-qc-reopen')) dialog.showModal();
        });

        document.querySelectorAll('[data-sensory-result]').forEach((select) => {
            const form = select.form;
            const label = form.querySelector('[data-failed-quantity-label]');
            const input = label.querySelector('[data-failed-quantity]');
            const update = () => {
                const failed = select.value === 'failed';
                label.hidden = !failed;
                input.required = failed;
                input.disabled = !failed;
            };
            select.addEventListener('change', update);
            update();
        });

        document.querySelectorAll('[data-lab-result]').forEach((select) => {
            const form = select.form;
            const failedLabel = form.querySelector('[data-lab-failed-label]');
            const failedInput = failedLabel.querySelector('[data-failed-quantity]');
            const reportFile = form.querySelector('[data-report-file]');
            const reportFields = form.querySelectorAll('[data-report-field]');
            const update = () => {
                const needsReport = ['passed', 'failed'].includes(select.value);
                const failed = select.value === 'failed';
                failedLabel.hidden = !failed;
                failedInput.required = failed;
                failedInput.disabled = !failed;
                reportFields.forEach((field) => { field.required = needsReport; });
                reportFile.required = needsReport;
            };
            select.addEventListener('change', update);
            update();
        });
    </script>
@endpush
</x-app-layout>

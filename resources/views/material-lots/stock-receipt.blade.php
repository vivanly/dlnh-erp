<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-slate-800">Phiếu nhập kho</h2>
                <p class="mt-0.5 font-mono text-xs text-slate-500">{{ $receiptCode }}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('qc.material-lots.index', ['type' => \App\Models\CatalogItem::normalizeType($lots->first()->material_type), 'menu' => 'warehouse']) }}" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Danh sách vật tư</a>
                <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 rounded-md bg-blue-700 px-4 py-2 text-xs font-bold text-white hover:bg-blue-800">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V3h12v6M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v7H6v-7z"></path></svg>
                    In phiếu
                </button>
            </div>
        </div>
    </x-slot>

    @php
        $firstLot = $lots->first();
        $purchaseOrder = $firstLot->purchaseOrderItem?->purchaseOrder;
        $supplier = $purchaseOrder?->supplier;
    @endphp

    <div class="stock-receipt-page">
        <div class="stock-receipt-topline">
            <div>
                <p class="stock-receipt-eyebrow">Kho vận / Chứng từ nhập kho</p>
                <p class="stock-receipt-intro">Thông tin phiếu và chi tiết vật tư đã nhập kho chính thức.</p>
            </div>
            <span class="stock-receipt-status"><span aria-hidden="true"></span> Đã nhập kho chính thức</span>
        </div>

        <input type="checkbox" id="stock-receipt-print-trace" class="stock-receipt-print-check">
        <label for="stock-receipt-print-trace" class="stock-receipt-print-label">In kèm chi tiết QC &amp; truy xuất</label>
        <p class="stock-receipt-print-help">Mặc định in gọn thông tin chứng từ, bảng vật tư và chữ ký. Chọn thêm nếu cần in chi tiết QC.</p>

        <article class="stock-receipt-document">
            <div class="stock-receipt-document-head">
                <div class="stock-receipt-company">
                    <img src="{{ asset('images/logo.png') }}" alt="" class="stock-receipt-logo">
                    <div>
                        <strong>CÔNG TY CỔ PHẦN<br>DƯỢC LIỆU NINH HIỆP</strong>
                        <p>Chứng từ kho vật tư</p>
                    </div>
                </div>
                <div class="stock-receipt-title">
                    <p>CHỨNG TỪ NHẬP KHO</p>
                    <h1>PHIẾU NHẬP KHO</h1>
                    <span>Vật tư mua hàng</span>
                </div>
                <div class="stock-receipt-number">
                    <span>Số chứng từ</span>
                    <strong>{{ $receiptCode }}</strong>
                    <span>Ngày nhập kho</span>
                    <b>{{ $firstLot->stock_received_at?->format('d/m/Y') ?? '---' }}</b>
                </div>
            </div>

            @if($historicalGroup)
                <div class="stock-receipt-notice">Bản tổng hợp các phiếu cũ cùng đơn mua và ngày nhập; thời gian và người nhập được giữ riêng trong chi tiết truy xuất.</div>
            @endif

            <section class="stock-receipt-section" aria-labelledby="receipt-info-title">
                <div class="stock-receipt-section-heading">
                    <div><span class="stock-receipt-step">01</span><h2 id="receipt-info-title">Thông tin chứng từ</h2></div>
                    <span>THÔNG TIN CHUNG</span>
                </div>
                <dl class="stock-receipt-info">
                    <div><dt>Nhà cung cấp</dt><dd>{{ $supplier->name ?? '---' }}</dd></div>
                    <div><dt>Đơn mua hàng</dt><dd class="stock-receipt-mono">{{ $purchaseOrder->po_number ?? '---' }}</dd></div>
                    <div><dt>Địa chỉ nhà cung cấp</dt><dd>{{ $supplier?->address ?: '---' }}</dd></div>
                    <div><dt>Nội dung nhập</dt><dd>Nhập kho vật tư theo đơn mua</dd></div>
                </dl>
            </section>

            <section class="stock-receipt-section" aria-labelledby="receipt-items-title">
                <div class="stock-receipt-section-heading">
                    <div><span class="stock-receipt-step">02</span><h2 id="receipt-items-title">Chi tiết vật tư nhập kho</h2></div>
                    <span>{{ $lots->count() }} DÒNG VẬT TƯ</span>
                </div>
                <div class="stock-receipt-table-wrap" role="region" aria-label="Bảng vật tư nhập kho" tabindex="0">
                    <table class="stock-receipt-table">
                        <thead>
                            <tr>
                                <th scope="col" class="stock-receipt-center">STT</th>
                                <th scope="col">Mã / tên vật tư</th>
                                <th scope="col">Lô nhà cung cấp</th>
                                <th scope="col">NSX / HSD</th>
                                <th scope="col" class="stock-receipt-center">ĐVT</th>
                                <th scope="col" class="stock-receipt-right">SL thực nhập</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lots as $materialLot)
                                @php($catalogItem = $materialLot->catalog_item)
                                <tr>
                                    <td class="stock-receipt-center stock-receipt-muted">{{ $loop->iteration }}</td>
                                    <td>
                                        <strong>{{ $catalogItem->name ?? '---' }}</strong>
                                        <span class="stock-receipt-subline"><span class="stock-receipt-mono">{{ $catalogItem->sku ?? '---' }}</span> · {{ \App\Models\CatalogItem::labelForType($materialLot->material_type) }}</span>
                                    </td>
                                    <td class="stock-receipt-mono">{{ $materialLot->material_type === 'raw_material' ? ($materialLot->batch_number ?: '---') : '---' }}</td>
                                    <td>
                                        @if($materialLot->material_type === 'raw_material')
                                            <span class="stock-receipt-subline stock-receipt-date">NSX: {{ $materialLot->mfg_date?->format('d/m/Y') ?? '---' }}</span>
                                            <span class="stock-receipt-subline stock-receipt-date">HSD: {{ $materialLot->exp_date?->format('d/m/Y') ?? '---' }}</span>
                                        @else
                                            ---
                                        @endif
                                    </td>
                                    <td class="stock-receipt-center">{{ $materialLot->unit ?: '---' }}</td>
                                    <td class="stock-receipt-right stock-receipt-quantity">{{ \App\Support\QuantityFormatter::format($materialLot->quantity) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="stock-receipt-table-note">Số lượng được thể hiện riêng theo đơn vị tính của từng dòng vật tư.</p>
                <p class="stock-receipt-table-note stock-receipt-compact-note">Bản in gọn không bao gồm chi tiết QC và truy xuất.</p>
            </section>

            <section class="stock-receipt-section stock-receipt-trace-section" aria-labelledby="receipt-trace-title">
                <div class="stock-receipt-section-heading">
                    <div><span class="stock-receipt-step">03</span><h2 id="receipt-trace-title">Kiểm nghiệm &amp; truy xuất</h2></div>
                    <button type="button" class="stock-receipt-trace-toggle" aria-expanded="false" aria-controls="stock-receipt-trace-content" hidden>Xem chi tiết</button>
                </div>
                <div id="stock-receipt-trace-content" class="stock-receipt-table-wrap stock-receipt-trace-content" role="region" aria-label="Bảng kiểm nghiệm và truy xuất" tabindex="0">
                    <table class="stock-receipt-table stock-receipt-trace-table">
                        <thead>
                            <tr>
                                <th scope="col">Dòng</th>
                                <th scope="col">Nhập kho</th>
                                <th scope="col">Tiếp nhận tạm</th>
                                <th scope="col">Kết quả QC</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lots as $materialLot)
                                <tr>
                                    <td>
                                        <strong>{{ $loop->iteration }}</strong>
                                        @if($historicalGroup && $materialLot->stock_receipt_code)
                                            <span class="stock-receipt-subline">Phiếu cũ: <a href="{{ route('material-lots.stock-receipt', ['materialLot' => $materialLot, 'original' => 1]) }}">{{ $materialLot->stock_receipt_code }}</a></span>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $materialLot->stock_received_at?->format('d/m/Y H:i') ?? '---' }}
                                        <span class="stock-receipt-subline">Kho lập phiếu: {{ $materialLot->stockReceiver->name ?? '---' }}</span>
                                    </td>
                                    <td>
                                        @if($materialLot->materialReceipt)
                                            <a href="{{ route('material-receipts.show', $materialLot->materialReceipt) }}">{{ $materialLot->materialReceipt->receipt_code }}</a>
                                            <span class="stock-receipt-subline">Kho tiếp nhận: {{ $materialLot->materialReceipt->receiver->name ?? '---' }}</span>
                                        @else
                                            ---
                                        @endif
                                    </td>
                                    <td>
                                        <span class="stock-receipt-subline">QC kết luận: {{ $materialLot->qcBy->name ?? '---' }} · {{ $materialLot->qc_at?->format('d/m/Y H:i') ?? '---' }}</span>
                                        @php($qcInspections = $materialLot->inspections->whereIn('inspection_stage', ['sensory_inspection', 'laboratory_inspection', 'qc_inspection']))
                                        @forelse($qcInspections as $inspection)
                                            <span class="stock-receipt-inspection">
                                                {{ ['sensory_inspection' => 'Cảm quan', 'laboratory_inspection' => 'Kiểm nghiệm', 'qc_inspection' => 'QC'][$inspection->inspection_stage] ?? 'QC' }}:
                                                <strong>{{ $inspection->result === 'passed' ? 'Đạt' : ($inspection->result === 'not_required' ? 'Không yêu cầu' : 'Không đạt') }}</strong>
                                                @if($inspection->report_number)
                                                    · {{ $inspection->report_number }} · {{ $inspection->report_date?->format('d/m/Y') ?? '---' }}
                                                    @if($inspection->report_file)
                                                        · <a href="{{ route('material-lots.inspection-report', $inspection) }}">Xem phiếu</a>
                                                    @endif
                                                @endif
                                            </span>
                                        @empty
                                            ---
                                        @endforelse
                                        @if($materialLot->material_type !== 'raw_material')
                                            <span class="stock-receipt-subline">Quản lý tồn: FIFO theo số lượng từng lần nhập; không yêu cầu COA / số lô NCC</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="stock-receipt-signatures">
                <div><strong>Người giao hàng</strong><span>(Ký, ghi rõ họ tên)</span></div>
                <div><strong>Thủ kho</strong><span>(Ký, ghi rõ họ tên)</span></div>
                <div><strong>Người lập phiếu</strong><span>(Ký, ghi rõ họ tên)</span></div>
            </div>
            <p class="stock-receipt-footer">Chứng từ được in từ hệ thống ERP Dược Liệu Ninh Hiệp</p>
        </article>
    </div>

    <style>
        .stock-receipt-page { max-width: 1200px; margin: 0 auto; padding: 24px; color: #1e293b; }
        .stock-receipt-topline { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
        .stock-receipt-eyebrow { margin: 0; color: #2563eb; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .stock-receipt-intro { margin: 5px 0 0; color: #64748b; font-size: 12px; }
        .stock-receipt-status { display: inline-flex; align-items: center; gap: 7px; padding: 6px 10px; border: 1px solid #bbf7d0; border-radius: 999px; background: #f0fdf4; color: #15803d; font-size: 11px; font-weight: 700; }
        .stock-receipt-status span { width: 7px; height: 7px; border-radius: 50%; background: #22c55e; }
        .stock-receipt-print-check { vertical-align: middle; }
        .stock-receipt-print-label { margin-left: 5px; color: #1e3a8a; font-size: 12px; font-weight: 700; cursor: pointer; }
        .stock-receipt-print-help { margin: 5px 0 14px; color: #64748b; font-size: 11px; }
        .stock-receipt-document { padding: 32px 36px; border: 1px solid #dbe3ee; border-radius: 12px; background: #fff; box-shadow: 0 10px 28px rgb(15 23 42 / 6%); }
        .stock-receipt-document-head { display: grid; grid-template-columns: 1fr 1.15fr 1fr; gap: 16px; align-items: start; padding-bottom: 24px; border-bottom: 2px solid #1e40af; }
        .stock-receipt-company { display: flex; align-items: center; gap: 10px; font-size: 10px; line-height: 1.5; }
        .stock-receipt-company p { margin: 4px 0 0; color: #64748b; font-size: 10px; }
        .stock-receipt-logo { width: 44px; height: 44px; object-fit: contain; }
        .stock-receipt-title { text-align: center; }
        .stock-receipt-title p { margin: 0 0 5px; color: #64748b; font-size: 9px; font-weight: 700; letter-spacing: .13em; }
        .stock-receipt-title h1 { margin: 0; color: #0f172a; font-size: clamp(17px, 1.7vw, 24px); font-weight: 800; letter-spacing: .04em; line-height: 1.2; white-space: nowrap; }
        .stock-receipt-title > span { display: block; margin-top: 6px; color: #64748b; font-size: 11px; }
        .stock-receipt-number { display: grid; justify-items: end; gap: 3px; text-align: right; }
        .stock-receipt-number span { color: #64748b; font-size: 10px; }
        .stock-receipt-number strong { margin-bottom: 5px; color: #1d4ed8; font-family: monospace; font-size: 13px; overflow-wrap: anywhere; }
        .stock-receipt-number b { font-size: 12px; }
        .stock-receipt-notice { margin-top: 18px; padding: 10px 12px; border-left: 3px solid #d97706; background: #fffbeb; color: #92400e; font-size: 11px; line-height: 1.5; }
        .stock-receipt-section { margin-top: 24px; }
        .stock-receipt-section-heading, .stock-receipt-section-heading > div { display: flex; align-items: center; gap: 9px; }
        .stock-receipt-section-heading { justify-content: space-between; margin-bottom: 13px; }
        .stock-receipt-section-heading h2 { margin: 0; color: #0f172a; font-size: 13px; font-weight: 700; }
        .stock-receipt-section-heading > span { color: #94a3b8; font-size: 9px; font-weight: 700; letter-spacing: .08em; }
        .stock-receipt-step { display: inline-flex; width: 24px; height: 24px; align-items: center; justify-content: center; border-radius: 6px; background: #eff6ff; color: #2563eb; font-size: 10px; font-weight: 800; }
        .stock-receipt-info { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 28px; margin: 0; padding: 16px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; }
        .stock-receipt-info div { min-width: 0; }
        .stock-receipt-info dt { margin-bottom: 4px; color: #64748b; font-size: 10px; }
        .stock-receipt-info dd { margin: 0; color: #1e293b; font-size: 12px; font-weight: 600; overflow-wrap: anywhere; }
        .stock-receipt-mono, .stock-receipt-quantity { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
        .stock-receipt-table-wrap { overflow-x: auto; border: 1px solid #dbe3ee; border-radius: 8px; }
        .stock-receipt-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 11px; }
        .stock-receipt-table th { padding: 8px 10px; background: #f1f5f9; color: #475569; font-size: 9px; font-weight: 800; letter-spacing: .03em; text-transform: uppercase; }
        .stock-receipt-table td { padding: 7px 10px; border-top: 1px solid #e2e8f0; vertical-align: top; overflow-wrap: anywhere; }
        .stock-receipt-table tbody tr:nth-child(even) { background: #f8fafc; }
        .stock-receipt-table td strong { color: #0f172a; }
        .stock-receipt-table .stock-receipt-center { text-align: center; }
        .stock-receipt-table .stock-receipt-right { text-align: right; }
        .stock-receipt-muted { color: #94a3b8; }
        .stock-receipt-quantity { color: #1d4ed8; font-weight: 700; white-space: nowrap; }
        .stock-receipt-subline { display: block; margin-top: 4px; color: #64748b; font-size: 10px; font-weight: 400; }
        .stock-receipt-date { margin: 0 0 3px; white-space: nowrap; }
        .stock-receipt-table-note { margin: 8px 0 0; color: #64748b; font-size: 10px; }
        .stock-receipt-compact-note { display: none; }
        .stock-receipt-trace-content[hidden] { display: none; }
        .stock-receipt-trace-toggle { padding: 6px 10px; border: 1px solid #bfdbfe; border-radius: 6px; background: #fff; color: #1d4ed8; font-size: 11px; font-weight: 700; }
        .stock-receipt-trace-table a { color: #1d4ed8; text-decoration: underline; overflow-wrap: anywhere; }
        .stock-receipt-inspection { display: block; margin-top: 3px; font-weight: 400; }
        .stock-receipt-signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: 36px; text-align: center; font-size: 11px; }
        .stock-receipt-signatures span { display: block; margin-top: 4px; color: #64748b; font-size: 10px; font-style: italic; }
        .stock-receipt-footer { margin: 70px 0 0; padding-top: 10px; border-top: 1px solid #e2e8f0; color: #94a3b8; font-size: 9px; text-align: center; }
        @media (max-width: 1050px) {
            .stock-receipt-page { padding: 14px; }
            .stock-receipt-document { padding: 20px 16px; }
            .stock-receipt-document-head { grid-template-columns: 1fr 1fr; }
            .stock-receipt-title { grid-column: 1 / -1; grid-row: 2; padding-top: 10px; }
            .stock-receipt-info { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .stock-receipt-table { min-width: 700px; }
        }
        @media print {
            @page { size: A4; margin: 12mm; }
            body.erp-shell, .erp-app-frame, .erp-main-column, .erp-main-content { display: block !important; width: 100% !important; height: auto !important; min-height: 0 !important; overflow: visible !important; background: #fff !important; }
            .erp-sidebar, .erp-topbar, .stock-receipt-topline, .stock-receipt-print-check, .stock-receipt-print-label, .stock-receipt-print-help, .stock-receipt-trace-toggle, .page-notification-region { display: none !important; }
            .stock-receipt-trace-section { display: none; }
            #stock-receipt-print-trace:checked ~ .stock-receipt-document .stock-receipt-trace-section { display: block; }
            #stock-receipt-print-trace:checked ~ .stock-receipt-document .stock-receipt-trace-content[hidden] { display: block; }
            .stock-receipt-compact-note { display: block; }
            #stock-receipt-print-trace:checked ~ .stock-receipt-document .stock-receipt-compact-note { display: none; }
            .stock-receipt-page { max-width: none; margin: 0; padding: 0; }
            .stock-receipt-document { padding: 0; border: 0; border-radius: 0; box-shadow: none; }
            .stock-receipt-document-head { grid-template-columns: 1fr 1.15fr 1fr; padding-bottom: 14px; }
            .stock-receipt-title { grid-column: auto; grid-row: auto; padding: 0; }
            .stock-receipt-company { font-size: 10pt; }
            .stock-receipt-company p, .stock-receipt-title p, .stock-receipt-title > span,
            .stock-receipt-number span, .stock-receipt-notice, .stock-receipt-section-heading > span,
            .stock-receipt-step, .stock-receipt-info dt, .stock-receipt-subline,
            .stock-receipt-table-note, .stock-receipt-signatures span, .stock-receipt-footer { font-size: 9pt; }
            .stock-receipt-title h1 { font-size: 16pt; }
            .stock-receipt-number strong, .stock-receipt-number b,
            .stock-receipt-section-heading h2, .stock-receipt-info dd,
            .stock-receipt-signatures { font-size: 10pt; }
            .stock-receipt-section { margin-top: 12px; }
            .stock-receipt-info { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .stock-receipt-info { padding: 10px; }
            .stock-receipt-table-wrap { overflow: visible; border-radius: 0; }
            .erp-main-content .stock-receipt-table { min-width: 0; table-layout: fixed; font-size: 10pt; }
            .erp-main-content .stock-receipt-table thead th { font-size: 9pt; overflow-wrap: anywhere; }
            .stock-receipt-table:not(.stock-receipt-trace-table) th:nth-child(1) { width: 5%; }
            .stock-receipt-table:not(.stock-receipt-trace-table) th:nth-child(2) { width: 27%; }
            .stock-receipt-table:not(.stock-receipt-trace-table) th:nth-child(3) { width: 23%; }
            .stock-receipt-table:not(.stock-receipt-trace-table) th:nth-child(4) { width: 20%; }
            .stock-receipt-table:not(.stock-receipt-trace-table) th:nth-child(5) { width: 7%; }
            .stock-receipt-table:not(.stock-receipt-trace-table) th:nth-child(6) { width: 18%; }
            .stock-receipt-trace-table th:nth-child(1) { width: 10%; }
            .stock-receipt-trace-table th:nth-child(2) { width: 25%; }
            .stock-receipt-trace-table th:nth-child(3) { width: 25%; }
            .stock-receipt-trace-table th:nth-child(4) { width: 40%; }
            .stock-receipt-quantity { white-space: normal; }
            .stock-receipt-table thead { display: table-header-group; }
            .stock-receipt-table tr, .stock-receipt-signatures { break-inside: avoid; }
            .stock-receipt-table th, .stock-receipt-table td { padding: 5px; }
            .stock-receipt-footer { margin-top: 55px; }
        }
    </style>
    <script>
        const traceToggle = document.querySelector('.stock-receipt-trace-toggle');
        const traceContent = document.getElementById('stock-receipt-trace-content');
        traceContent.hidden = true;
        traceToggle.hidden = false;
        traceToggle.addEventListener('click', () => {
            const expanded = traceToggle.getAttribute('aria-expanded') === 'true';
            traceContent.hidden = expanded;
            traceToggle.setAttribute('aria-expanded', String(!expanded));
            traceToggle.textContent = expanded ? 'Xem chi tiết' : 'Thu gọn';
        });
    </script>
</x-app-layout>

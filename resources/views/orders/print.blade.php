@php
    $code = $isPurchase ? $document->po_number : $document->order_code;
    $party = $isPurchase ? $document->supplier : $document->customer;
    $date = $document->order_date ? \Illuminate\Support\Carbon::parse($document->order_date)->format('d/m/Y') : '—';
    $deliveryDate = $isPurchase ? $document->expected_delivery_date : $document->delivery_date;
    $purchaseTypes = $isPurchase ? $document->items->map(fn ($item) => $item->item_type_label)->unique()->join(' / ') : null;
    $title = $isPurchase ? 'ĐƠN MUA '.($purchaseTypes ?: 'HÀNG') : 'ĐƠN BÁN HÀNG '.$document->order_type_label;
    $formatNumber = fn ($value) => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
    $formatMoney = fn ($value) => $value === null ? '—' : number_format((float) $value, 2, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - {{ $code }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e8edf4; color: #17283e; font: 11pt/1.45 Arial, sans-serif; }
        .toolbar { max-width: 210mm; margin: 16px auto 10px; display: flex; justify-content: space-between; align-items: center; gap: 12px; color: #475569; font-size: 13px; }
        .toolbar button { border: 0; background: #2456a4; color: #fff; padding: 10px 20px; font-weight: bold; cursor: pointer; }
        .document { width: 210mm; max-width: 100%; margin: 0 auto 24px; padding: 14mm 15mm; background: #fff; box-shadow: 0 3px 20px #1e293b1c; }
        .header { padding-bottom: 14px; border-bottom: 3px solid #2456a4; }
        .brand { display: flex; align-items: stretch; gap: 12px; font-size: 10pt; }
        .brand-logo { position: relative; width: 125px; flex: 0 0 125px; }
        .brand img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; }
        .brand strong { display: block; font-size: 11pt; }
        .brand p { margin: 2px 0 0; overflow-wrap: anywhere; }
        .document-heading { margin-top: 18px; text-align: center; }
        .document-heading h1 { margin: 0; color: #173c75; font-size: 16pt; letter-spacing: .04em; text-transform: uppercase; }
        .meta { display: flex; flex-wrap: wrap; gap: 12px 24px; padding: 12px 0; border-bottom: 1px solid #cbd5e1; font-size: 10pt; }
        .meta strong { margin-left: 4px; color: #173c75; }
        .section-title { margin: 18px 0 8px; color: #2456a4; font-size: 10pt; font-weight: bold; letter-spacing: .06em; text-transform: uppercase; }
        .details { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 22px; font-size: 10pt; }
        .details .wide { grid-column: 1 / -1; }
        .label { color: #64748b; }
        .details strong { font-weight: 600; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10pt; }
        th, td { border: 1px solid #b8c5d5; padding: 7px 6px; vertical-align: top; overflow-wrap: anywhere; }
        th { background: #edf3fa; color: #274566; text-align: left; font-size: 9pt; text-transform: uppercase; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        .center { text-align: center; }
        .right { text-align: right; }
        .item-name { font-weight: bold; }
        .item-detail { display: block; margin-top: 3px; color: #52657a; font-size: 9pt; }
        .summary { width: 85mm; max-width: 100%; margin: 12px 0 0 auto; font-size: 10pt; }
        .summary div { display: flex; justify-content: space-between; gap: 14px; padding: 4px 0; }
        .summary .total { border-top: 1px solid #94a3b8; color: #173c75; font-weight: bold; font-size: 10pt; }
        .notes { margin-top: 16px; font-size: 10pt; white-space: pre-wrap; overflow-wrap: anywhere; }
        .signatures { display: flex; justify-content: space-around; gap: 20px; margin-top: 22px; text-align: center; font-size: 10pt; break-inside: avoid; page-break-inside: avoid; }
        .signatures div { flex: 1; min-height: 85px; }
        .signatures span { display: block; color: #64748b; font-size: 9pt; font-style: italic; }
        .footer { margin-top: 12px; border-top: 1px solid #cbd5e1; padding-top: 7px; color: #64748b; font-size: 9pt; }
        @page {
            size: A4;
            margin: 12mm 12mm 22mm;
            @bottom-center {
                content: "Bản in từ hệ thống ERP";
                width: 100%;
                border-top: 1px solid #cbd5e1;
                padding-top: 2mm;
                color: #64748b;
                font: 9pt Arial, sans-serif;
                text-align: left;
                vertical-align: top;
            }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .document { width: auto; max-width: none; margin: 0; padding: 0; box-shadow: none; }
            .page-margin-boxes .footer { display: none; }
            th { background: #edf3fa !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        }
        @media screen and (max-width: 700px) {
            .toolbar { padding: 0 12px; }
            .document { padding: 18px 12px; }
            .document-heading h1 { font-size: 16px; }
            .details { grid-template-columns: 1fr; }
            .details .wide { grid-column: auto; }
            .table-wrap { overflow-x: auto; }
            table { min-width: 620px; }
        }
    </style>
    <script>
        if ('CSSMarginRule' in window) {
            document.documentElement.classList.add('page-margin-boxes');
        }
    </script>
</head>
<body>
    <div class="toolbar">
        <span>Kiểm tra nội dung trước khi in hoặc lưu PDF.</span>
        <button type="button" onclick="window.print()">In / Lưu PDF</button>
    </div>
    <main class="document">
        <header class="header">
            <div class="brand">
                <div class="brand-logo"><img src="{{ asset('images/logo.png') }}" alt=""></div>
                <div>
                    <strong>CÔNG TY CỔ PHẦN DƯỢC LIỆU NINH HIỆP</strong>
                    <p>Địa chỉ: Số 34-35 Lô E Baza Long Vĩ, Phường Từ Sơn, Bắc Ninh</p>
                    <p>Nhà máy: Lô E4 CCN Đa nghề Đông Thọ - Văn Môn - Bắc Ninh</p>
                    <p>Điện thoại: 02223.883.356</p>
                    <p>Email: duoclieuninhhiep@gmail.com - Website: duoclieuninhhiep.com</p>
                </div>
            </div>
            <div class="document-heading">
                <h1>{{ $title }}</h1>
            </div>
        </header>

        <div class="meta">
            <div>Số đơn:<strong>{{ $code }}</strong></div>
            <div>Ngày lập:<strong>{{ $date }}</strong></div>
        </div>

        <h2 class="section-title">{{ $isPurchase ? 'Thông tin nhà cung cấp' : 'Thông tin khách hàng' }}</h2>
        <section class="details">
            <div><span class="label">Tên: </span><strong>{{ $party->name ?? '—' }}</strong></div>
            <div><span class="label">Mã đối tác: </span><strong>{{ $party->code ?? '—' }}</strong></div>
            <div><span class="label">Điện thoại: </span><strong>{{ $party?->phone ?: '—' }}</strong></div>
            <div><span class="label">Liên hệ: </span><strong>{{ ($isPurchase ? $party?->contact_person : $document->contact_person) ?: '—' }}</strong></div>
            <div class="wide"><span class="label">Địa chỉ: </span><strong>{{ $party?->address ?: '—' }}</strong></div>
            <div><span class="label">Dự kiến giao: </span><strong>{{ $deliveryDate ? \Illuminate\Support\Carbon::parse($deliveryDate)->format('d/m/Y') : '—' }}</strong></div>
            @if(!$isPurchase)
                <div><span class="label">Loại đơn: </span><strong>{{ $document->order_type_label }}</strong></div>
            @endif
        </section>

        <h2 class="section-title">Danh mục hàng hóa</h2>
        <div class="table-wrap">
            <table>
                <colgroup>
                    <col style="width: {{ $isPurchase ? '6%' : '7%' }}">
                    <col style="width: {{ $isPurchase ? '35%' : '65%' }}">
                    <col style="width: {{ $isPurchase ? '8%' : '10%' }}">
                    <col style="width: {{ $isPurchase ? '13%' : '18%' }}">
                    @if($isPurchase)<col style="width: 19%"><col style="width: 19%">@endif
                </colgroup>
                <thead><tr>
                    <th scope="col" class="center">STT</th>
                    <th scope="col">Mã / tên hàng</th>
                    <th scope="col" class="center">ĐVT</th>
                    <th scope="col" class="right">Số lượng</th>
                    @if($isPurchase)<th scope="col" class="right">Đơn giá (đ)</th><th scope="col" class="right">Thành tiền (đ)</th>@endif
                </tr></thead>
                <tbody>
                    @forelse($document->items as $item)
                        @php($catalog = $item->catalog_item)
                        <tr>
                            <td class="center">{{ $loop->iteration }}</td>
                            <td>
                                <span class="item-name">{{ $catalog->name ?? 'Không tìm thấy hàng hóa' }}</span>
                                <span class="item-detail">Mã: {{ $catalog->sku ?? '—' }}@if($catalog?->scientific_name) · <em>{{ $catalog->scientific_name }}</em>@endif @if($catalog?->origin) · Nguồn gốc: {{ $catalog->origin }}@endif</span>
                                @if(!$isPurchase && ($item->packaging_spec || $item->ppcb || $item->notes))
                                    <span class="item-detail">@if($item->packaging_spec)QCĐG: {{ $item->packaging_spec }} @endif @if($item->ppcb)· PPCB: {{ $item->ppcb->ten_ppcb }} @endif @if($item->notes)· {{ $item->notes }}@endif</span>
                                @endif
                            </td>
                            <td class="center">{{ $isPurchase ? ($item->unit ?: '—') : ($catalog->unit ?? '—') }}</td>
                            <td class="right number">{{ \App\Support\QuantityFormatter::format($item->quantity) }}</td>
                            @if($isPurchase)<td class="right number">{{ $formatMoney($item->unit_price) }}</td><td class="right number">{{ $formatMoney($item->total_price) }}</td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $isPurchase ? 6 : 4 }}" class="center">Chưa có hàng hóa.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($isPurchase)
            <div class="summary">
                <div><span>Cộng tiền hàng</span><strong>{{ $formatMoney($document->subtotal) }} đ</strong></div>
                <div><span>Thuế VAT @if($document->tax_rate !== null)({{ $formatNumber($document->tax_rate) }}%)@endif</span><strong>{{ $formatMoney($document->tax_amount) }} đ</strong></div>
                <div class="total"><span>Tổng thanh toán</span><strong>{{ $formatMoney($document->grand_total) }} đ</strong></div>
            </div>
        @endif
        @if($document->notes)
            <div class="notes"><strong>Ghi chú:</strong> {{ $document->notes }}</div>
        @endif
        <div class="signatures">
            <div><strong>{{ $isPurchase ? 'Đại diện nhà cung cấp' : 'Đại diện khách hàng' }}</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Đại diện Dược Liệu Ninh Hiệp</strong><span>(Ký, ghi rõ họ tên)</span></div>
        </div>
        <footer class="footer">Bản in từ hệ thống ERP</footer>
    </main>
</body>
</html>

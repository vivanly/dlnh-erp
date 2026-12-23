<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu nhập BTP / TP - {{ $receipt->document_number }}</title>
    @include('warehouse.partials.stock-document-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">In / Lưu PDF</button></div>
    <main class="document">
        <div class="brand">
            <img src="{{ asset('images/logo.png') }}" alt="">
            <strong>CÔNG TY CỔ PHẦN DƯỢC LIỆU NINH HIỆP</strong>
        </div>
        <h1>PHIẾU NHẬP KHO BÁN THÀNH PHẨM / THÀNH PHẨM</h1>
        <div class="meta">
            <p>Số phiếu: <strong>{{ $receipt->document_number }}</strong> · Ngày nhập: <strong>{{ $receipt->created_at->format('d/m/Y H:i') }}</strong></p>
            <p>Lệnh sản xuất: <strong>{{ $receipt->production_code }}</strong></p>
            <p>Người nhận: <strong>{{ $receipt->receiver->name ?? '---' }}</strong></p>
        </div>
        <table>
            <colgroup><col style="width: 34%"><col style="width: 22%"><col style="width: 19%"><col style="width: 9%"><col style="width: 16%"></colgroup>
            <thead><tr><th>Hàng hóa</th><th>Số lô</th><th>NSX / HSD</th><th>ĐVT</th><th class="right">SL thực nhập</th></tr></thead>
            <tbody><tr>
                <td><strong>{{ $receipt->item_name }}</strong><span class="subline">Mã: {{ $receipt->item_sku ?: '---' }} · {{ $receipt->classification }}</span></td>
                <td>{{ $receipt->batch_number }}</td>
                <td>NSX: {{ $receipt->mfg_date?->format('d/m/Y') ?? '---' }}<span class="subline">HSD: {{ $receipt->exp_date?->format('d/m/Y') ?? '---' }}</span></td>
                <td>{{ $receipt->unit }}</td>
                <td class="right">{{ \App\Support\QuantityFormatter::format($receipt->quantity) }}</td>
            </tr></tbody>
        </table>
        <div class="signatures">
            <div><strong>Người giao</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Thủ kho</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Người lập phiếu</strong><span>(Ký, ghi rõ họ tên)</span></div>
        </div>
    </main>
</body>
</html>

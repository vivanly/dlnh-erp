<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu nhập kho - {{ $goodsReceipt->receipt_code }}</title>
    @include('warehouse.partials.stock-document-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">In / Lưu PDF</button></div>
    <main class="document">
        <div class="brand"><img src="{{ asset('images/logo.png') }}" alt=""><strong>CÔNG TY CỔ PHẦN DƯỢC LIỆU NINH HIỆP</strong></div>
        <h1>PHIẾU NHẬP KHO SẢN PHẨM MUA NGOÀI</h1>
        <div class="meta">
            <p>Số phiếu: <strong>{{ $goodsReceipt->receipt_code }}</strong> · Ngày nhận: <strong>{{ \Illuminate\Support\Carbon::parse($goodsReceipt->receipt_date)->format('d/m/Y') }}</strong></p>
            <p>Đơn mua: <strong>{{ $goodsReceipt->purchaseOrder->po_number }}</strong> · Nhà cung cấp: <strong>{{ $goodsReceipt->purchaseOrder->supplier->name ?? '---' }}</strong></p>
            <p>Người nhận: <strong>{{ $goodsReceipt->receiver->name ?? '---' }}</strong></p>
            @if($goodsReceipt->notes)<p>Ghi chú: {{ $goodsReceipt->notes }}</p>@endif
        </div>
        <table>
            <colgroup><col style="width: 6%"><col style="width: 34%"><col style="width: 25%"><col style="width: 9%"><col style="width: 13%"><col style="width: 13%"></colgroup>
            <thead><tr><th>STT</th><th>Hàng hóa</th><th>Lô nhà cung cấp</th><th>ĐVT</th><th class="right">Thực nhận</th><th class="right">Trả ngay</th></tr></thead>
            <tbody>
                @foreach($goodsReceipt->items as $item)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td><strong>{{ $item->herb->name ?? '---' }}</strong><span class="subline">Mã: {{ $item->herb->sku ?? '---' }}</span></td>
                        <td>{{ $item->supplierBatches->pluck('batch_number')->join(', ') ?: '---' }}</td>
                        <td>{{ $item->purchaseOrderItem->unit ?? '---' }}</td>
                        <td class="right">{{ \App\Support\QuantityFormatter::format($item->received_quantity) }}</td>
                        <td class="right">{{ \App\Support\QuantityFormatter::format($item->returned_quantity) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p>Việc xuất hàng tuân theo trạng thái QC / QA của từng lô.</p>
        <div class="signatures">
            <div><strong>Người giao</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Thủ kho</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Người lập phiếu</strong><span>(Ký, ghi rõ họ tên)</span></div>
        </div>
    </main>
</body>
</html>

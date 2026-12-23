<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu xuất kho - {{ $issue->document_number }}</title>
    @include('warehouse.partials.stock-document-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">In / Lưu PDF</button></div>
    <main class="document">
        <div class="brand">
            <img src="{{ asset('images/logo.png') }}" alt="">
            <strong>CÔNG TY CỔ PHẦN DƯỢC LIỆU NINH HIỆP</strong>
        </div>
        <h1>{{ $issue->type === 'sales' && $issue->items->isNotEmpty() && $issue->items->every(fn ($item) => $item->source_type === \App\Models\SalesOrderLotAllocation::class) ? 'PHIẾU XUẤT KHO BÁN THÀNH PHẨM / THÀNH PHẨM' : 'PHIẾU XUẤT KHO' }}</h1>
        <div class="meta">
            <p>Số phiếu: <strong>{{ $issue->document_number }}</strong> · Ngày xuất: <strong>{{ $issue->created_at->format('d/m/Y H:i') }}</strong></p>
            <p>{{ $issue->type === 'production' ? 'Lệnh sản xuất' : 'Đơn bán hàng' }}: <strong>{{ $issue->reference_code }}</strong></p>
            <p>Nơi nhận: <strong>{{ $issue->recipient }}</strong></p>
            <p>Người xuất: <strong>{{ $issue->issuer->name ?? '---' }}</strong></p>
        </div>
        <table>
            <colgroup><col style="width: 6%"><col style="width: 40%"><col style="width: 27%"><col style="width: 9%"><col style="width: 18%"></colgroup>
            <thead><tr><th>STT</th><th>Hàng hóa</th><th>Lô / lần nhập</th><th>ĐVT</th><th class="right">Số lượng xuất</th></tr></thead>
            <tbody>
                @foreach($issue->items as $item)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td><strong>{{ $item->item_name }}</strong><span class="subline">Mã: {{ $item->item_sku ?: '---' }}</span></td>
                        <td>{{ $item->lot_label ?: '---' }}</td>
                        <td>{{ $item->unit ?: '---' }}</td>
                        <td class="right">{{ \App\Support\QuantityFormatter::format($item->quantity) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="signatures">
            <div><strong>Người nhận</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Thủ kho</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Người lập phiếu</strong><span>(Ký, ghi rõ họ tên)</span></div>
        </div>
    </main>
</body>
</html>

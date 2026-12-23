<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phiếu điều chỉnh kho - {{ $adjustment->adjustment_number }}</title>
    @include('warehouse.partials.stock-document-print-style')
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">In / Lưu PDF</button></div>
    <main class="document">
        <div class="brand">
            <img src="{{ asset('images/logo.png') }}" alt="">
            <strong>CÔNG TY CỔ PHẦN DƯỢC LIỆU NINH HIỆP</strong>
        </div>
        <h1>PHIẾU ĐIỀU CHỈNH KHO</h1>
        <div class="meta">
            <p>Số phiếu: <strong>{{ $adjustment->adjustment_number }}</strong> · Ngày lập: <strong>{{ $adjustment->created_at?->format('d/m/Y H:i') ?? '---' }}</strong></p>
            <p>Người lập: <strong>{{ $adjustment->user->name ?? '---' }}</strong></p>
            <p>Lý do: <strong>{{ $adjustment->reason }}</strong></p>
            @if($adjustment->note)<p>Ghi chú: {{ $adjustment->note }}</p>@endif
        </div>
        @if($adjustment->cancelled_at)
            <div class="cancelled">
                <strong>PHIẾU ĐÃ HỦY</strong> · {{ $adjustment->cancelled_at->format('d/m/Y H:i') }} · {{ $adjustment->cancelledBy->name ?? '---' }}
                <div>Lý do hủy: {{ $adjustment->cancellation_reason }}</div>
            </div>
        @endif
        <table>
            <colgroup><col style="width: 6%"><col style="width: 34%"><col style="width: 25%"><col style="width: 8%"><col style="width: 13%"><col style="width: 14%"></colgroup>
            <thead><tr><th>STT</th><th>Hàng hóa</th><th>Kho / lô</th><th>ĐVT</th><th class="right">Tồn trước</th><th class="right">Hao hụt</th></tr></thead>
            <tbody>
                @foreach($adjustment->items as $item)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td><strong>{{ $item->item_name }}</strong><span class="subline">Mã: {{ $item->item_sku ?: '---' }}</span></td>
                        <td>{{ $item->location_label }}<span class="subline">{{ $item->lot_label }}</span></td>
                        <td>{{ $item->unit ?: '---' }}</td>
                        <td class="right">{{ \App\Support\QuantityFormatter::format($item->balance_before) }}</td>
                        <td class="right">{{ \App\Support\QuantityFormatter::format($item->quantity) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="signatures">
            <div><strong>Người lập phiếu</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Thủ kho</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Người duyệt</strong><span>(Ký, ghi rõ họ tên)</span></div>
        </div>
    </main>
</body>
</html>

<x-app-layout>
    <x-slot name="header"><h2 class="text-sm font-bold uppercase text-slate-800">Phiếu nhập BTP / TP</h2></x-slot>
    <div class="space-y-3 px-2 py-2">
        <p class="text-xs text-slate-600">Mỗi lần nhập sản xuất mới có một phiếu riêng. Các lần nhập trước khi có chức năng này không tự tạo phiếu.</p>
        <div class="overflow-x-auto border border-slate-300 bg-white">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 font-bold uppercase text-slate-700">
                    <tr><th class="p-2">Số phiếu / ngày</th><th class="p-2">Lệnh / lô</th><th class="p-2">Hàng hóa</th><th class="p-2 text-right">Thực nhập</th><th class="p-2">Người nhận</th><th class="p-2">Thao tác</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($receipts as $receipt)
                        <tr>
                            <td class="p-2"><strong>{{ $receipt->document_number }}</strong><span class="block text-slate-500">{{ $receipt->created_at->format('d/m/Y H:i') }}</span></td>
                            <td class="p-2">{{ $receipt->production_code }}<span class="block font-mono">{{ $receipt->batch_number }}</span></td>
                            <td class="p-2">{{ $receipt->item_name }}<span class="block text-slate-500">{{ $receipt->classification }}</span></td>
                            <td class="p-2 text-right">{{ \App\Support\QuantityFormatter::format($receipt->quantity) }} {{ $receipt->unit }}</td>
                            <td class="p-2">{{ $receipt->receiver->name ?? '---' }}</td>
                            <td class="p-2"><a href="{{ route('warehouse.production-stock-receipts.print', $receipt) }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 underline">In phiếu</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-5 text-center text-slate-500">Chưa có phiếu nhập BTP / TP.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $receipts->links() }}
    </div>
</x-app-layout>

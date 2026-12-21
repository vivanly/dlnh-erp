<x-app-layout>
    <x-slot name="header">
        <h2 class="text-sm font-bold uppercase text-slate-800">Phiếu xuất kho</h2>
    </x-slot>

    <div class="space-y-3 px-2 py-2">
        <p class="text-xs text-slate-600">Phiếu được lưu theo từng lần xuất sản xuất hoặc xác nhận gửi hàng.</p>
        <div class="overflow-x-auto border border-slate-300 bg-white">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 font-bold uppercase text-slate-700">
                    <tr><th class="p-2">Số phiếu / ngày</th><th class="p-2">Nghiệp vụ / chứng từ</th><th class="p-2">Nơi nhận</th><th class="p-2">Người xuất</th><th class="p-2">Thao tác</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($issues as $issue)
                        <tr>
                            <td class="p-2"><strong>{{ $issue->document_number }}</strong><span class="block text-slate-500">{{ $issue->created_at->format('d/m/Y H:i') }}</span></td>
                            <td class="p-2">{{ $issue->type === 'production' ? 'Xuất sản xuất' : 'Xuất giao khách' }}<span class="block font-mono">{{ $issue->reference_code }}</span></td>
                            <td class="p-2">{{ $issue->recipient }}</td>
                            <td class="p-2">{{ $issue->issuer->name ?? '---' }}</td>
                            <td class="p-2"><a href="{{ route('warehouse.stock-issues.print', $issue) }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 underline">In phiếu</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-5 text-center text-slate-500">Chưa có phiếu xuất kho.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $issues->links() }}
    </div>
</x-app-layout>

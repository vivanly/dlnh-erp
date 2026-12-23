<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Xác nhận sản lượng</h2>
                <p class="mt-1 text-xs text-slate-500">Chỉ hiển thị lệnh đã in, cấp và xác nhận đóng gói đủ nhãn.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none space-y-3 px-2">
            @if(session('success'))<div class="border-l-4 border-emerald-600 bg-emerald-50 p-3 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900">{{ session('error') }}</div>@endif

            <form method="GET" action="{{ route('production.output-reports.index') }}" class="flex flex-wrap gap-2 border border-slate-300 bg-white p-3">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Mã lệnh, đơn bán, tên hoặc mã sản phẩm" class="min-w-64 flex-1 border-slate-300 text-xs">
                <button class="bg-blue-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-blue-800">Tìm</button>
            </form>

            <section class="overflow-x-auto border border-slate-300 bg-white">
                <table class="w-full min-w-[800px] border-collapse text-left text-xs">
                    <thead class="bg-slate-100 text-[10px] uppercase text-slate-600">
                        <tr>
                            <th class="p-2">Lệnh sản xuất</th>
                            <th class="p-2">Sản phẩm / mã</th>
                            <th class="p-2">Đơn bán</th>
                            <th class="p-2 text-right">Sản lượng kế hoạch</th>
                            <th class="p-2">Bắt đầu</th>
                            <th class="p-2 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($productionOrders as $productionOrder)
                            <tr>
                                <td class="p-2 font-mono font-semibold">{{ $productionOrder->production_code }}</td>
                                <td class="p-2">{{ $productionOrder->product->name }} <span class="font-mono text-blue-700">· {{ $productionOrder->product->sku ?: '---' }}</span></td>
                                <td class="p-2 font-mono">{{ $productionOrder->order?->order_code ?? '—' }}</td>
                                <td class="p-2 text-right font-mono">{{ \App\Support\QuantityFormatter::format($productionOrder->planned_quantity) }} {{ $productionOrder->unit }}</td>
                                <td class="p-2">{{ $productionOrder->production_started_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="p-2 text-right">
                                    <a href="{{ route('production.output-reports.show', $productionOrder) }}" class="inline-block bg-emerald-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white hover:bg-emerald-800">Xác nhận sản lượng</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-6 text-center text-slate-500">Không có lệnh nào đã đóng gói đủ nhãn và đang chờ xác nhận sản lượng.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            <div>{{ $productionOrders->links() }}</div>
        </div>
    </div>
</x-app-layout>

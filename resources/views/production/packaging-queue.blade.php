<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-slate-800">Lệnh sản xuất · chờ đóng gói nhãn</h2>
                <p class="mt-1 text-xs text-slate-500">Chỉ hiện lệnh đã in và cấp đủ nhãn. Xác nhận đủ nhãn trước khi báo sản lượng.</p>
            </div>
            <span class="border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $productionOrders->total() }} lệnh</span>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="mx-auto w-full max-w-none space-y-3 px-2">
            @if (session('success'))
                <div class="border-l-4 border-emerald-600 bg-emerald-50 p-3 text-xs text-emerald-900">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900">
                    <ul class="list-disc pl-4">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="GET" class="flex gap-2 border border-slate-300 bg-white p-3">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã lệnh, đơn bán hoặc sản phẩm" class="w-full max-w-md border-slate-300 py-1.5 text-xs">
                <button class="bg-slate-800 px-3 py-1.5 text-xs font-bold uppercase text-white">Tìm</button>
            </form>

            <div class="space-y-3">
                @forelse ($productionOrders as $productionOrder)
                    <section class="overflow-hidden border border-slate-300 bg-white">
                        <header class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 p-3">
                            <div class="min-w-0">
                                <a href="{{ route('production.work-orders.show', $productionOrder) }}" class="font-mono font-bold text-blue-700 hover:underline">{{ $productionOrder->production_code }}</a>
                                <span class="ml-2 text-xs font-semibold text-slate-800">{{ $productionOrder->product->name }}</span>
                                @if ($productionOrder->order)
                                    <span class="ml-2 text-[10px] text-slate-500">Đơn {{ $productionOrder->order->order_code }}</span>
                                @endif
                            </div>
                            <span class="text-[10px] text-slate-500">KH {{ number_format($productionOrder->planned_quantity, 3) }} {{ $productionOrder->unit }}</span>
                        </header>

                        <div class="space-y-3 p-3">
                            @if ($canWorkInProduction)
                                <form method="POST" action="{{ route('production.packaging.confirm', $productionOrder) }}" onsubmit="return confirm(@js('Xác nhận số nhãn đã đóng gói cho lệnh ' . $productionOrder->production_code . '?'));">
                                    @csrf
                                    <div class="space-y-3">
                                        @foreach ($productionOrder->labelRequests as $labelRequest)
                                            <div class="overflow-x-auto">
                                                <table class="w-full min-w-[620px] border-collapse text-xs">
                                                    <thead class="bg-slate-100 text-[10px] uppercase text-slate-600">
                                                        <tr>
                                                            <th class="p-2 text-left">Sản phẩm · QCĐG</th>
                                                            <th class="p-2 text-right">Yêu cầu</th>
                                                            <th class="p-2 text-right">Đã in</th>
                                                            <th class="p-2 text-right">Đã cấp</th>
                                                            <th class="p-2 text-right">Đã đóng gói</th>
                                                            <th class="p-2 text-right">Còn đóng gói</th>
                                                            <th class="p-2 text-right">Xác nhận thêm</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-200">
                                                        @foreach ($labelRequest->lines as $line)
                                                            @php
                                                                $stats = $line->label_stats;
                                                                $remaining = max(0, $stats['issued'] - $stats['packaged']);
                                                            @endphp
                                                            <tr>
                                                                <td class="p-2 font-medium text-slate-800">{{ $productionOrder->product->name }} · QCĐG {{ $line->pack_spec }}</td>
                                                                <td class="p-2 text-right font-mono">{{ number_format($line->labels_requested) }}</td>
                                                                <td class="p-2 text-right font-mono">{{ number_format($stats['printed']) }}</td>
                                                                <td class="p-2 text-right font-mono">{{ number_format($stats['issued']) }}</td>
                                                                <td class="p-2 text-right font-mono">{{ number_format($stats['packaged']) }}</td>
                                                                <td class="p-2 text-right font-mono font-semibold text-amber-700">{{ number_format($remaining) }}</td>
                                                                <td class="p-2 text-right">
                                                                    <input type="number" name="counts[{{ $line->id }}]" value="0" min="0" max="{{ $remaining }}" class="w-24 border-slate-300 text-right font-mono text-xs" aria-label="Số nhãn QCĐG {{ $line->pack_spec }} đóng gói bổ sung">
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                                        <a href="{{ route('production.work-orders.show', $productionOrder) }}" class="text-xs font-medium text-blue-700 hover:underline">Mở chi tiết lệnh</a>
                                        <button type="submit" class="bg-emerald-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-emerald-800">Ghi nhận đóng gói nhãn</button>
                                    </div>
                                </form>
                            @else
                                @foreach ($productionOrder->labelRequests as $labelRequest)
                                    <div class="overflow-x-auto">
                                        <table class="w-full min-w-[560px] border-collapse text-xs">
                                            <thead class="bg-slate-100 text-[10px] uppercase text-slate-600">
                                                <tr>
                                                    <th class="p-2 text-left">Sản phẩm · QCĐG</th>
                                                    <th class="p-2 text-right">Yêu cầu</th>
                                                    <th class="p-2 text-right">Đã in</th>
                                                    <th class="p-2 text-right">Đã cấp</th>
                                                    <th class="p-2 text-right">Đã đóng gói</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-200">
                                                @foreach ($labelRequest->lines as $line)
                                                    @php($stats = $line->label_stats)
                                                    <tr>
                                                        <td class="p-2 font-medium">{{ $productionOrder->product->name }} · QCĐG {{ $line->pack_spec }}</td>
                                                        <td class="p-2 text-right font-mono">{{ number_format($line->labels_requested) }}</td>
                                                        <td class="p-2 text-right font-mono">{{ number_format($stats['printed']) }}</td>
                                                        <td class="p-2 text-right font-mono">{{ number_format($stats['issued']) }}</td>
                                                        <td class="p-2 text-right font-mono">{{ number_format($stats['packaged']) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endforeach
                                <span class="text-xs text-slate-400">Chỉ xem</span>
                            @endif
                        </div>
                    </section>
                @empty
                    <div class="border border-slate-300 bg-white p-8 text-center text-xs text-slate-500">Chưa có lệnh nào đủ nhãn đã in và cấp phát để xác nhận đóng gói.</div>
                @endforelse
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-per-page-select />
                {{ $productionOrders->links() }}
            </div>
        </div>
    </div>
</x-app-layout>

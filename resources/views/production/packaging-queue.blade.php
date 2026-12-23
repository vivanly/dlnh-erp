<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-slate-800">Lệnh sản xuất · chờ đóng gói nhãn</h2>
                <p class="mt-1 text-xs text-slate-500">Theo dõi tiến độ từng lệnh; chỉ xác nhận số lượng nhãn đã cấp còn lại. Số thiếu vẫn hiển thị cho đến khi hoàn tất.</p>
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
                    @php
                        $progress = $productionOrder->packaging_progress;
                        $requestedKg = $progress['requested_weight'] / 1000000000;
                        $packagedKg = $progress['packaged_weight'] / 1000000000;
                        $specCount = $productionOrder->labelRequests->sum(fn ($labelRequest) => $labelRequest->lines->count());
                        $issuedLabelCount = $productionOrder->labelRequests->sum(
                            fn ($labelRequest) => $labelRequest->lines->sum(fn ($line) => $line->label_stats['issued']),
                        );
                    @endphp
                    <details class="group overflow-hidden border border-slate-300 bg-white">
                        <summary class="list-none cursor-pointer bg-slate-50 px-3 py-1.5 hover:bg-slate-100">
                            <div class="flex items-center gap-2">
                                <svg class="h-4 w-4 shrink-0 text-slate-500 transition-transform group-open:rotate-90" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="m7 4 6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <div class="min-w-0 flex-1 truncate">
                                    <a href="{{ route('production.work-orders.show', $productionOrder) }}" class="font-mono text-xs font-bold text-blue-700 hover:underline">{{ $productionOrder->production_code }}</a>
                                    <span class="ml-1 text-xs font-semibold text-slate-800">{{ $productionOrder->product->name }}</span>
                                </div>
                                <span class="hidden shrink-0 whitespace-nowrap text-xs text-slate-500 sm:inline">KH {{ \App\Support\QuantityFormatter::format($productionOrder->planned_quantity) }} {{ $productionOrder->unit }}</span>
                                <span class="shrink-0 whitespace-nowrap bg-blue-50 px-2 py-0.5 text-xs leading-4 font-medium text-blue-700">{{ $specCount }} QCĐG</span>
                                <span class="shrink-0 whitespace-nowrap bg-emerald-50 px-2 py-0.5 text-xs leading-4 font-semibold text-emerald-700">                                {{ number_format($issuedLabelCount, 0, ',', '.') }} nhãn đã cấp</span>
                                <span class="shrink-0 whitespace-nowrap bg-emerald-50 px-2 py-0.5 text-xs leading-4 font-semibold text-emerald-700">{{ $progress['percentage'] }}%</span>
                            </div>
                        </summary>

                        <div class="border-t border-slate-200">
                            <div class="border-b border-slate-200 px-3 py-1.5">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <span class="font-semibold text-slate-700">Tiến độ đóng gói theo khối lượng</span>
                                    <span class="font-mono">{{ \App\Support\QuantityFormatter::format($packagedKg) }} / {{ \App\Support\QuantityFormatter::format($requestedKg) }} kg · {{ $progress['percentage'] }}%</span>
                                </div>
                                <div class="mt-1 h-1.5 overflow-hidden bg-slate-200" role="progressbar" aria-label="Tiến độ đóng gói {{ $productionOrder->production_code }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['percentage'] }}">
                                    <div class="h-full bg-emerald-600" style="width: {{ $progress['percentage'] }}%"></div>
                                </div>
                            </div>

                            <div class="space-y-2 p-2">
                            @if ($canWorkInProduction)
                                <form method="POST" action="{{ route('production.packaging.confirm', $productionOrder) }}" data-confirm="{{ 'Xác nhận số nhãn đã đóng gói cho lệnh ' . $productionOrder->production_code . '?' }}">
                                    @csrf
                                    <div class="space-y-2">
                                        @foreach ($productionOrder->labelRequests as $labelRequest)
                                            <div class="overflow-x-auto">
                                                <table class="w-full min-w-[900px] border-collapse text-xs">
                                                    <thead class="bg-slate-100 text-[10px] uppercase text-slate-600">
                                                        <tr>
                                                            <th class="whitespace-nowrap px-2 py-1 text-left">Sản phẩm · QCĐG</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right">Yêu cầu</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right">Đã in</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right">Đã cấp</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right">Đã đóng gói</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right">Còn phải in</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right">Còn phải cấp</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right">Có thể đóng gói</th>
                                                            <th class="whitespace-nowrap px-2 py-1 text-right" title="Số lượng nhãn được đóng gói trong đợt này">Đóng gói đợt này</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-200">
                                                        @foreach ($labelRequest->lines as $line)
                                                            @php
                                                                $stats = $line->label_stats;
                                                                $remainingToPrint = max(0, (int) $line->labels_requested - $stats['printed']);
                                                                $remainingToIssue = max(0, (int) $line->labels_requested - $stats['issued']);
                                                                $availableToPackage = max(0, $stats['issued'] - $stats['packaged']);
                                                            @endphp
                                                            <tr>
                                                                <td class="whitespace-nowrap px-2 py-1 font-medium text-slate-800">{{ $productionOrder->product->name }} · QCĐG {{ $line->pack_spec }}</td>
                                                                <td class="px-2 py-1 text-right font-mono">{{ number_format($line->labels_requested, 0, ',', '.') }}</td>
                                                                <td class="px-2 py-1 text-right font-mono">{{ number_format($stats['printed'], 0, ',', '.') }}</td>
                                                                <td class="px-2 py-1 text-right font-mono">{{ number_format($stats['issued'], 0, ',', '.') }}</td>
                                                                <td class="px-2 py-1 text-right font-mono">{{ number_format($stats['packaged'], 0, ',', '.') }}</td>
                                                                <td class="px-2 py-1 text-right font-mono">{{ number_format($remainingToPrint, 0, ',', '.') }}</td>
                                                                <td class="px-2 py-1 text-right font-mono font-semibold text-amber-700">{{ number_format($remainingToIssue, 0, ',', '.') }}</td>
                                                                <td class="px-2 py-1 text-right font-mono font-semibold text-emerald-700">{{ number_format($availableToPackage, 0, ',', '.') }}</td>
                                                                <td class="px-2 py-1 text-right">
                                                                    <input type="number" name="counts[{{ $line->id }}]" value="0" min="0" max="{{ $availableToPackage }}" @disabled($availableToPackage === 0) class="h-7 w-20 border-slate-300 px-1 py-0 text-right font-mono text-xs" aria-label="Số nhãn QCĐG {{ $line->pack_spec }} đóng gói đợt này">
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @endforeach
                                    </div>
                                    @unless ($productionOrder->can_confirm_packaging)
                                        <p class="mt-1 text-xs text-amber-700">Chưa có nhãn đã cấp còn lại để đóng gói. Phần thiếu nhãn vẫn được theo dõi ở trên.</p>
                                    @endunless
                                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                        <a href="{{ route('production.work-orders.show', $productionOrder) }}" class="text-xs font-medium text-blue-700 hover:underline">Mở chi tiết lệnh</a>
                                        <button type="submit" @disabled(!$productionOrder->can_confirm_packaging) class="bg-emerald-700 px-3 py-1.5 text-xs font-bold uppercase text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:bg-slate-300">Ghi nhận đóng gói</button>
                                    </div>
                                </form>
                            @else
                                @foreach ($productionOrder->labelRequests as $labelRequest)
                                    <div class="overflow-x-auto">
                                        <table class="w-full min-w-[800px] border-collapse text-xs">
                                            <thead class="bg-slate-100 text-[10px] uppercase text-slate-600">
                                                <tr>
                                                    <th class="whitespace-nowrap px-2 py-1 text-left">Sản phẩm · QCĐG</th>
                                                    <th class="whitespace-nowrap px-2 py-1 text-right">Yêu cầu</th>
                                                    <th class="whitespace-nowrap px-2 py-1 text-right">Đã in</th>
                                                    <th class="whitespace-nowrap px-2 py-1 text-right">Đã cấp</th>
                                                    <th class="whitespace-nowrap px-2 py-1 text-right">Đã đóng gói</th>
                                                    <th class="whitespace-nowrap px-2 py-1 text-right">Còn phải in</th>
                                                    <th class="whitespace-nowrap px-2 py-1 text-right">Còn phải cấp</th>
                                                    <th class="whitespace-nowrap px-2 py-1 text-right">Có thể đóng gói</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-200">
                                                @foreach ($labelRequest->lines as $line)
                                                    @php
                                                        $stats = $line->label_stats;
                                                        $remainingToPrint = max(0, (int) $line->labels_requested - $stats['printed']);
                                                        $remainingToIssue = max(0, (int) $line->labels_requested - $stats['issued']);
                                                        $availableToPackage = max(0, $stats['issued'] - $stats['packaged']);
                                                    @endphp
                                                    <tr>
                                                        <td class="whitespace-nowrap px-2 py-1 font-medium">{{ $productionOrder->product->name }} · QCĐG {{ $line->pack_spec }}</td>
                                                        <td class="px-2 py-1 text-right font-mono">{{ number_format($line->labels_requested, 0, ',', '.') }}</td>
                                                        <td class="px-2 py-1 text-right font-mono">{{ number_format($stats['printed'], 0, ',', '.') }}</td>
                                                        <td class="px-2 py-1 text-right font-mono">{{ number_format($stats['issued'], 0, ',', '.') }}</td>
                                                        <td class="px-2 py-1 text-right font-mono">{{ number_format($stats['packaged'], 0, ',', '.') }}</td>
                                                        <td class="px-2 py-1 text-right font-mono">{{ number_format($remainingToPrint, 0, ',', '.') }}</td>
                                                        <td class="px-2 py-1 text-right font-mono">{{ number_format($remainingToIssue, 0, ',', '.') }}</td>
                                                        <td class="px-2 py-1 text-right font-mono">{{ number_format($availableToPackage, 0, ',', '.') }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endforeach
                                <span class="text-xs text-slate-400">Chỉ xem</span>
                            @endif
                            </div>
                        </div>
                    </details>
                @empty
                    <div class="border border-slate-300 bg-white p-8 text-center text-xs text-slate-500">Chưa có lệnh nào còn số lượng nhãn cần đóng gói.</div>
                @endforelse
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-per-page-select />
                {{ $productionOrders->links() }}
            </div>
        </div>
    </div>
</x-app-layout>

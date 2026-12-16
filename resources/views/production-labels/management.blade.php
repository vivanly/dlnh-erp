<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-slate-800">Quản lý nhãn sản xuất</h2>
                <p class="mt-1 text-sm text-slate-500">Theo dõi tồn, cấp/trả nhãn và lịch sử theo từng QCĐG.</p>
            </div>
            <a href="{{ route('production-labels.index') }}" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">In nhãn sản xuất</a>
        </div>
    </x-slot>

    <div class="py-4">
        <div class="mx-auto w-full max-w-none space-y-3 px-2">
            @if (session('success'))
                <div class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-800">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800">
                    <ul class="list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @forelse ($requests as $labelRequest)
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-slate-200 bg-slate-50 px-3 py-2">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-semibold text-slate-800" title="{{ $labelRequest->productionOrder->product->name }}">
                                {{ $labelRequest->productionOrder->production_code }} · {{ $labelRequest->productionOrder->product->name }}
                            </div>
                            <div class="text-xs text-slate-500">{{ $labelRequest->requestedBy->name ?? '—' }} · {{ $labelRequest->created_at?->format('d/m/Y H:i') }}</div>
                        </div>
                        <span class="shrink-0 text-xs text-slate-500">{{ $labelRequest->lines->count() }} QCĐG</span>
                    </div>

                    <div class="divide-y divide-slate-100">
                        @foreach ($labelRequest->lines as $line)
                            @php($stats = $line->label_stats)
                            <div class="flex flex-col gap-2 px-3 py-2 md:flex-row md:items-start">
                                <div class="min-w-0 md:w-1/5">
                                    <div class="truncate text-sm font-semibold text-blue-700" title="{{ $labelRequest->productionOrder->product->name }} · QCĐG {{ $line->pack_spec }}">
                                        QCĐG {{ $line->pack_spec }}
                                    </div>
                                </div>

                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex flex-wrap gap-x-3 gap-y-0.5 whitespace-nowrap text-[11px] text-slate-600">
                                        <span>Yêu cầu <strong class="text-slate-800">{{ number_format($line->labels_requested) }}</strong></span>
                                        <span>In <strong class="text-slate-800">{{ number_format($stats['printed']) }}</strong></span>
                                        <span>Đã cấp <strong class="text-slate-800">{{ number_format($stats['issued']) }}</strong></span>
                                        <span>Đóng gói <strong class="text-slate-800">{{ number_format($stats['packaged']) }}</strong></span>
                                    </div>

                                    @forelse ($line->prints as $print)
                                        @php($stock = $print->stock_stats)
                                        <details class="rounded border border-slate-200">
                                            <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-x-3 gap-y-1 px-2 py-1.5 text-xs">
                                                <span class="font-medium text-slate-700">Lượt in #{{ $print->id }} · {{ $print->created_at?->format('d/m/Y H:i') }}</span>
                                                <span class="whitespace-nowrap text-slate-600">SL {{ number_format($print->copies_count) }} · Tồn {{ number_format($stock['stock']) }} · Trả được {{ number_format($stock['returnable']) }}</span>
                                            </summary>
                                            <div class="space-y-2 border-t border-slate-200 p-2">
                                                <div class="grid gap-2 xl:grid-cols-2">
                                                    @if ($stock['stock'] > 0)
                                                        <form method="POST" action="{{ route('production-labels.deliver', $print) }}" class="flex flex-wrap items-end gap-2 rounded bg-slate-50 p-2">
                                                            @csrf
                                                            <input type="hidden" name="kind" value="out">
                                                            <span class="w-full text-[10px] font-semibold uppercase tracking-wide text-slate-500">Cấp cho sản xuất</span>
                                                            <label class="text-[10px] text-slate-600">Số lượng
                                                                <input type="number" name="quantity" min="1" max="{{ $stock['stock'] }}" value="{{ $stock['stock'] }}" required class="mt-0.5 block h-8 w-20 rounded border-slate-300 px-2 text-xs">
                                                            </label>
                                                            <label class="min-w-[100px] flex-1 text-[10px] text-slate-600">Người nhận
                                                                <input type="text" name="received_by" class="mt-0.5 block h-8 w-full rounded border-slate-300 px-2 text-xs">
                                                            </label>
                                                            <label class="min-w-[100px] flex-1 text-[10px] text-slate-600">Ghi chú
                                                                <input type="text" name="note" maxlength="255" class="mt-0.5 block h-8 w-full rounded border-slate-300 px-2 text-xs">
                                                            </label>
                                                            <button type="submit" class="h-8 rounded bg-blue-700 px-3 text-xs font-semibold text-white hover:bg-blue-800">Cấp</button>
                                                        </form>
                                                    @endif

                                                    @if ($stock['returnable'] > 0)
                                                        <form method="POST" action="{{ route('production-labels.deliver', $print) }}" class="flex flex-wrap items-end gap-2 rounded bg-slate-50 p-2">
                                                            @csrf
                                                            <input type="hidden" name="kind" value="return">
                                                            <span class="w-full text-[10px] font-semibold uppercase tracking-wide text-slate-500">Nhận nhãn trả về</span>
                                                            <label class="text-[10px] text-slate-600">Số lượng
                                                                <input type="number" name="quantity" min="1" max="{{ $stock['returnable'] }}" value="{{ $stock['returnable'] }}" required class="mt-0.5 block h-8 w-20 rounded border-slate-300 px-2 text-xs">
                                                            </label>
                                                            <label class="min-w-[100px] flex-1 text-[10px] text-slate-600">Người trả
                                                                <input type="text" name="received_by" class="mt-0.5 block h-8 w-full rounded border-slate-300 px-2 text-xs">
                                                            </label>
                                                            <label class="min-w-[100px] flex-1 text-[10px] text-slate-600">Ghi chú
                                                                <input type="text" name="note" maxlength="255" class="mt-0.5 block h-8 w-full rounded border-slate-300 px-2 text-xs">
                                                            </label>
                                                            <button type="submit" class="h-8 rounded bg-slate-700 px-3 text-xs font-semibold text-white hover:bg-slate-800">Nhận trả</button>
                                                        </form>
                                                    @endif
                                                </div>

                                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-100 pt-1.5 text-[10px] text-slate-500">
                                                    <span class="font-semibold uppercase tracking-wide">Lịch sử</span>
                                                    @forelse ($print->deliveries as $delivery)
                                                        <span>
                                                            {{ $delivery->kind === 'out' ? 'Cấp' : 'Trả' }} {{ number_format($delivery->quantity) }}
                                                            · {{ $delivery->received_by ?: 'Chưa ghi người nhận' }}
                                                            @if ($delivery->note) · {{ $delivery->note }} @endif
                                                            · {{ $delivery->deliveredBy->name ?? '—' }} · {{ $delivery->created_at?->format('d/m/Y H:i') }}
                                                        </span>
                                                    @empty
                                                        <span>Chưa có giao dịch.</span>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </details>
                                    @empty
                                        <p class="text-[11px] text-slate-500">Chưa có lượt in.</p>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="rounded-lg border border-slate-200 bg-white px-6 py-10 text-center shadow-sm">
                    <h3 class="font-semibold text-slate-800">Chưa có yêu cầu nhãn sản xuất</h3>
                    <p class="mt-1 text-sm text-slate-500">Các yêu cầu mới sẽ hiển thị sau khi Sản xuất gửi yêu cầu in.</p>
                </div>
            @endforelse

            <div>{{ $requests->links() }}</div>
        </div>
    </div>
</x-app-layout>

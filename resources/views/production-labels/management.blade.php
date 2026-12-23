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

            <form method="GET" action="{{ route('production-labels.management') }}" class="flex flex-col gap-2 rounded-lg border border-slate-200 bg-white p-3 shadow-sm sm:flex-row sm:items-end">
                <label class="min-w-0 flex-1 text-xs font-medium text-slate-600">
                    Tìm lệnh sản xuất, sản phẩm hoặc đơn bán
                    <input type="search" name="search" value="{{ request('search') }}" placeholder="Ví dụ: MO-2026-001 hoặc tên sản phẩm" class="mt-1 h-10 w-full rounded-md border-slate-300 text-sm">
                </label>
                <div class="flex gap-2">
                    <button type="submit" class="h-10 rounded-md bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800">Tìm kiếm</button>
                    @if (request()->filled('search'))
                        <a href="{{ route('production-labels.management') }}" class="inline-flex h-10 items-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">Xóa lọc</a>
                    @endif
                </div>
                <span class="text-xs text-slate-500 sm:pb-3">{{ number_format($requests->total(), 0, ',', '.') }} yêu cầu</span>
            </form>

            @forelse ($requests as $labelRequest)
                @php
                    $totalRequested = $labelRequest->lines->sum(fn ($line) => (int) $line->labels_requested);
                    $totalPrinted = $labelRequest->lines->sum(fn ($line) => $line->label_stats['printed']);
                    $totalIssued = $labelRequest->lines->sum(fn ($line) => $line->label_stats['issued']);
                    $totalPackaged = $labelRequest->lines->sum(fn ($line) => $line->label_stats['packaged']);
                    $hasAvailableLabels = $labelRequest->lines->contains(fn ($line) => $line->label_stats['issued'] > $line->label_stats['packaged']);
                    if ($totalPackaged >= $totalRequested) {
                        $requestStatus = ['Hoàn tất', 'bg-slate-100 text-slate-700'];
                    } elseif ($hasAvailableLabels) {
                        $requestStatus = ['Có nhãn chờ đóng gói', 'bg-emerald-50 text-emerald-800'];
                    } elseif ($totalPrinted > $totalIssued) {
                        $requestStatus = ['Nhãn chờ cấp phát', 'bg-sky-50 text-sky-800'];
                    } else {
                        $requestStatus = ['Còn nhãn cần in', 'bg-amber-50 text-amber-800'];
                    }
                @endphp
                <details class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm" @if ((int) old('open_label_request_id', session('open_label_request_id')) === $labelRequest->id) open @endif>
                    <summary class="grid cursor-pointer list-none gap-x-3 gap-y-1 px-3 py-2 hover:bg-slate-50 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
                        <div class="flex min-w-0 flex-wrap items-baseline gap-x-2">
                            <span class="shrink-0 font-mono text-sm font-semibold text-blue-800">{{ $labelRequest->productionOrder->production_code }}</span>
                            <span class="truncate text-sm font-medium text-slate-800" title="{{ $labelRequest->productionOrder->product->name }}">{{ $labelRequest->productionOrder->product->name }}</span>
                            <span class="text-[11px] text-slate-500">{{ $labelRequest->requestedBy->name ?? '—' }} · {{ $labelRequest->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="rounded-full px-2 py-0.5 font-semibold {{ $requestStatus[1] }}">{{ $requestStatus[0] }}</span>
                            <span class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-slate-700">{{ $labelRequest->lines->count() }} QCĐG</span>
                            <span class="hidden text-slate-600 xl:inline">YC {{ number_format($totalRequested, 0, ',', '.') }} · In {{ number_format($totalPrinted, 0, ',', '.') }} · Cấp {{ number_format($totalIssued, 0, ',', '.') }} · Đóng {{ number_format($totalPackaged, 0, ',', '.') }}</span>
                            <span class="text-slate-400" aria-hidden="true">⌄</span>
                        </div>
                    </summary>

                    <div class="divide-y divide-slate-100 border-t border-slate-200">
                        @foreach ($labelRequest->lines as $line)
                            @php
                                $stats = $line->label_stats;
                                $remainingToPrint = max(0, (int) $line->labels_requested - $stats['printed']);
                                $printedToIssue = max(0, $stats['printed'] - $stats['issued']);
                                $availableToPackage = max(0, $stats['issued'] - $stats['packaged']);
                                if ($availableToPackage > 0) {
                                    $status = ['Có nhãn chờ đóng gói', 'bg-emerald-50 text-emerald-800 ring-emerald-200'];
                                } elseif ($remainingToPrint > 0) {
                                    $status = ['Còn nhãn cần in', 'bg-amber-50 text-amber-800 ring-amber-200'];
                                } elseif ($printedToIssue > 0) {
                                    $status = ['Nhãn chờ cấp phát', 'bg-sky-50 text-sky-800 ring-sky-200'];
                                } else {
                                    $status = ['Đã đóng gói đủ', 'bg-slate-100 text-slate-700 ring-slate-200'];
                                }
                            @endphp
                            <details class="border-t border-slate-100" @if ((int) old('open_label_line_id', session('open_label_line_id')) === $line->id) open @endif>
                                <summary class="grid cursor-pointer list-none gap-x-3 gap-y-1 px-3 py-2 hover:bg-slate-50 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-blue-800">QCĐG {{ $line->pack_spec }}</span>
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $status[1] }}">{{ $status[0] }}</span>
                                    </div>
                                    <span class="text-xs tabular-nums text-slate-600">YC {{ number_format($line->labels_requested, 0, ',', '.') }} · In {{ number_format($stats['printed'], 0, ',', '.') }} · Cấp {{ number_format($stats['issued'], 0, ',', '.') }} · Đóng {{ number_format($stats['packaged'], 0, ',', '.') }}</span>
                                </summary>

                                <article class="space-y-3 bg-slate-50/50 p-3">
                                <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                                    <div class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2">
                                        <div class="text-xs text-slate-500">Yêu cầu</div>
                                        <div class="mt-0.5 text-lg font-semibold tabular-nums text-slate-900">{{ number_format($line->labels_requested, 0, ',', '.') }}</div>
                                    </div>
                                    <div class="rounded-md border border-slate-200 bg-white px-3 py-2">
                                        <div class="text-xs text-slate-500">Đã in</div>
                                        <div class="mt-0.5 text-lg font-semibold tabular-nums text-slate-900">{{ number_format($stats['printed'], 0, ',', '.') }}</div>
                                        <div class="text-[11px] text-amber-700">Còn in {{ number_format($remainingToPrint, 0, ',', '.') }}</div>
                                    </div>
                                    <div class="rounded-md border border-slate-200 bg-white px-3 py-2">
                                        <div class="text-xs text-slate-500">Đã cấp ròng</div>
                                        <div class="mt-0.5 text-lg font-semibold tabular-nums text-slate-900">{{ number_format($stats['issued'], 0, ',', '.') }}</div>
                                        <div class="text-[11px] text-sky-700">Đã in, chờ cấp {{ number_format($printedToIssue, 0, ',', '.') }}</div>
                                    </div>
                                    <div class="rounded-md border border-emerald-100 bg-emerald-50/60 px-3 py-2">
                                        <div class="text-xs text-slate-500">Đã đóng gói</div>
                                        <div class="mt-0.5 text-lg font-semibold tabular-nums text-emerald-800">{{ number_format($stats['packaged'], 0, ',', '.') }}</div>
                                        <div class="text-[11px] text-emerald-800">Nhãn đã cấp, chờ đóng {{ number_format($availableToPackage, 0, ',', '.') }}</div>
                                    </div>
                                </div>

                                <div class="mt-3 space-y-2">
                                    @forelse ($line->prints as $print)
                                        @php($stock = $print->stock_stats)
                                        <details class="rounded-md border border-slate-200 bg-white" @if ((int) old('open_print_id', session('open_print_id')) === $print->id) open @endif>
                                            <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                                                <span class="flex items-center gap-2 text-sm font-medium text-slate-800">
                                                    <span class="rounded bg-slate-100 px-2 py-1 text-xs font-bold text-slate-700">Lần in #{{ $print->id }}</span>
                                                    <time class="text-slate-500">{{ $print->created_at?->format('d/m/Y H:i') }}</time>
                                                </span>
                                                <span class="flex flex-wrap items-center gap-2 text-xs">
                                                    <span class="rounded bg-slate-100 px-2 py-1 text-slate-700">In {{ number_format($print->copies_count, 0, ',', '.') }}</span>
                                                    <span class="rounded bg-blue-50 px-2 py-1 text-blue-800">Tồn {{ number_format($stock['stock'], 0, ',', '.') }}</span>
                                                    <span class="rounded bg-amber-50 px-2 py-1 text-amber-800">Trả được {{ number_format($stock['returnable'], 0, ',', '.') }}</span>
                                                    <span class="text-slate-400" aria-hidden="true">⌄</span>
                                                </span>
                                            </summary>
                                            <div class="space-y-3 border-t border-slate-200 bg-slate-50/70 p-3">
                                                <div class="grid gap-3 xl:grid-cols-2">
                                                    @if ($canPrintLabels && $stock['stock'] > 0)
                                                        <form method="POST" action="{{ route('production-labels.deliver', $print) }}" class="rounded-md border border-blue-100 bg-white p-3">
                                                            @csrf
                                                            <input type="hidden" name="kind" value="out">
                                                            <input type="hidden" name="open_label_request_id" value="{{ $labelRequest->id }}">
                                                            <input type="hidden" name="open_label_line_id" value="{{ $line->id }}">
                                                            <input type="hidden" name="open_print_id" value="{{ $print->id }}">
                                                            <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-blue-800">Cấp nhãn cho sản xuất</div>
                                                            <div class="grid gap-2 sm:grid-cols-[100px_1fr_1fr_auto] sm:items-end">
                                                                <label class="text-xs text-slate-600">Số lượng
                                                                    <input type="number" name="quantity" min="1" max="{{ $stock['stock'] }}" value="{{ $stock['stock'] }}" required class="mt-1 block h-9 w-full rounded border-slate-300 px-2 text-sm tabular-nums">
                                                                </label>
                                                                <label class="text-xs text-slate-600">Người nhận
                                                                    <input type="text" name="received_by" class="mt-1 block h-9 w-full rounded border-slate-300 px-2 text-sm">
                                                                </label>
                                                                <label class="text-xs text-slate-600">Ghi chú
                                                                    <input type="text" name="note" maxlength="255" class="mt-1 block h-9 w-full rounded border-slate-300 px-2 text-sm">
                                                                </label>
                                                                <button type="submit" class="h-9 rounded bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800">Cấp nhãn</button>
                                                            </div>
                                                        </form>
                                                    @endif

                                                    @if ($canPrintLabels && $stock['returnable'] > 0)
                                                        <form method="POST" action="{{ route('production-labels.deliver', $print) }}" class="rounded-md border border-amber-100 bg-white p-3">
                                                            @csrf
                                                            <input type="hidden" name="kind" value="return">
                                                            <input type="hidden" name="open_label_request_id" value="{{ $labelRequest->id }}">
                                                            <input type="hidden" name="open_label_line_id" value="{{ $line->id }}">
                                                            <input type="hidden" name="open_print_id" value="{{ $print->id }}">
                                                            <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-amber-800">Nhận nhãn trả về</div>
                                                            <div class="grid gap-2 sm:grid-cols-[100px_1fr_1fr_auto] sm:items-end">
                                                                <label class="text-xs text-slate-600">Số lượng
                                                                    <input type="number" name="quantity" min="1" max="{{ $stock['returnable'] }}" value="{{ $stock['returnable'] }}" required class="mt-1 block h-9 w-full rounded border-slate-300 px-2 text-sm tabular-nums">
                                                                </label>
                                                                <label class="text-xs text-slate-600">Người trả
                                                                    <input type="text" name="received_by" class="mt-1 block h-9 w-full rounded border-slate-300 px-2 text-sm">
                                                                </label>
                                                                <label class="text-xs text-slate-600">Ghi chú
                                                                    <input type="text" name="note" maxlength="255" class="mt-1 block h-9 w-full rounded border-slate-300 px-2 text-sm">
                                                                </label>
                                                                <button type="submit" class="h-9 rounded bg-amber-700 px-4 text-sm font-semibold text-white hover:bg-amber-800">Nhận trả</button>
                                                            </div>
                                                        </form>
                                                    @endif
                                                </div>

                                                <div class="overflow-hidden rounded-md border border-slate-200 bg-white">
                                                    <div class="border-b border-slate-100 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-600">Lịch sử giao nhận</div>
                                                    <div class="divide-y divide-slate-100">
                                                        @forelse ($print->deliveries as $delivery)
                                                            <div class="grid gap-x-3 gap-y-1 px-3 py-2 text-xs sm:grid-cols-[100px_1fr_1fr_auto] sm:items-center">
                                                                <span class="inline-flex w-fit rounded-full px-2 py-0.5 font-semibold {{ $delivery->kind === 'out' ? 'bg-blue-50 text-blue-800' : 'bg-amber-50 text-amber-800' }}">{{ $delivery->kind === 'out' ? 'Cấp nhãn' : 'Trả nhãn' }} · {{ number_format($delivery->quantity, 0, ',', '.') }}</span>
                                                                <span class="text-slate-700">{{ $delivery->received_by ?: 'Chưa ghi người nhận' }}@if ($delivery->note) · {{ $delivery->note }} @endif</span>
                                                                <span class="text-slate-500">Thực hiện: {{ $delivery->deliveredBy->name ?? '—' }}</span>
                                                                <time class="text-slate-500">{{ $delivery->created_at?->format('d/m/Y H:i') }}</time>
                                                            </div>
                                                        @empty
                                                            <p class="px-3 py-3 text-xs text-slate-500">Chưa có giao dịch cấp/trả cho lượt in này.</p>
                                                        @endforelse
                                                    </div>
                                                </div>
                                            </div>
                                        </details>
                                    @empty
                                        <p class="rounded-md border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">Chưa có lượt in cho quy cách này.</p>
                                    @endforelse
                                </div>
                                </article>
                            </details>
                        @endforeach
                    </div>
                </details>
            @empty
                <div class="rounded-lg border border-slate-200 bg-white px-6 py-10 text-center shadow-sm">
                    <h3 class="font-semibold text-slate-800">{{ request()->filled('search') ? 'Không tìm thấy yêu cầu phù hợp' : 'Chưa có yêu cầu nhãn sản xuất' }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ request()->filled('search') ? 'Thử tìm theo mã lệnh, tên sản phẩm hoặc mã đơn bán khác.' : 'Các yêu cầu mới sẽ hiển thị sau khi Sản xuất gửi yêu cầu in.' }}</p>
                </div>
            @endforelse

            <div>{{ $requests->links() }}</div>
        </div>
    </div>
</x-app-layout>

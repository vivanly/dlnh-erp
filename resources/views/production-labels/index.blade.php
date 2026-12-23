<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-slate-800">In nhãn sản xuất</h2>
                <p class="mt-1 text-sm text-slate-500">Chỉ hiển thị các QCĐG còn nhãn cần in.</p>
            </div>
            <a href="{{ route('production-labels.management') }}" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Quản lý nhãn</a>
        </div>
    </x-slot>

    <div class="py-4">
        <div class="mx-auto w-full max-w-none space-y-3 px-2">
            @if (session('status'))
                <div class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-800">{{ session('status') }}</div>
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

            <form method="GET" action="{{ route('production-labels.index') }}" class="flex flex-col gap-2 rounded-lg border border-slate-200 bg-white p-3 shadow-sm sm:flex-row sm:items-end">
                <label class="min-w-0 flex-1 text-xs font-medium text-slate-600">
                    Tìm lệnh sản xuất, sản phẩm hoặc đơn bán
                    <input type="search" name="search" value="{{ request('search') }}" placeholder="Ví dụ: MO-2026-001 hoặc tên sản phẩm" class="mt-1 h-10 w-full rounded-md border-slate-300 text-sm">
                </label>
                <div class="flex gap-2">
                    <button type="submit" class="h-10 rounded-md bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800">Tìm kiếm</button>
                    @if (request()->filled('search'))
                        <a href="{{ route('production-labels.index') }}" class="inline-flex h-10 items-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50">Xóa lọc</a>
                    @endif
                </div>
            </form>

            <p class="px-1 text-xs text-slate-500">{{ number_format($requests->total(), 0, ',', '.') }} lệnh đang chờ in</p>

            @forelse ($requests as $labelRequest)
                @php
                    $pendingLines = $labelRequest->pending_print_lines;
                    $pendingSpecCount = $pendingLines->count();
                    $pendingPrintTotal = $pendingLines->sum(fn ($line) => max(0, (int) $line->labels_requested - $line->label_stats['printed']));
                @endphp
                <details class="group overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <summary class="list-none cursor-pointer bg-slate-50 px-3 py-1 hover:bg-slate-100">
                        <div class="flex items-center gap-2">
                            <div class="flex min-w-0 flex-1 items-center gap-2">
                                <svg class="h-4 w-4 shrink-0 text-slate-500 transition-transform group-open:rotate-90" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="m7 4 6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <span class="min-w-0 flex-1 truncate text-sm text-slate-800" title="{{ $labelRequest->productionOrder->production_code }} · {{ $labelRequest->productionOrder->product->name }}">
                                    <span class="font-semibold">{{ $labelRequest->productionOrder->production_code }}</span> · {{ $labelRequest->productionOrder->product->name }}
                                </span>
                                <span class="hidden shrink-0 whitespace-nowrap text-xs text-slate-500 xl:inline">{{ $labelRequest->requestedBy->name ?? '—' }} · {{ $labelRequest->created_at?->format('d/m/Y H:i') }}</span>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <span class="whitespace-nowrap rounded-full bg-blue-50 px-1.5 text-[11px] leading-4 font-medium text-blue-700">{{ $pendingSpecCount }} QCĐG</span>
                                <span class="whitespace-nowrap rounded-full bg-amber-100 px-1.5 text-[11px] leading-4 font-semibold text-amber-800">Còn {{ number_format($pendingPrintTotal, 0, ',', '.') }} nhãn</span>
                                <span class="whitespace-nowrap rounded-full bg-slate-200 px-1.5 text-[11px] leading-4 font-semibold text-slate-700">Chờ in</span>
                            </div>
                        </div>
                    </summary>

                    <div class="divide-y divide-slate-100 border-t border-slate-200">
                        @foreach ($pendingLines as $line)
                            @php
                                $stats = $line->label_stats;
                                $remaining = max(0, (int) $line->labels_requested - $stats['printed']);
                                $printCount = min(1000, $remaining);
                                $product = $labelRequest->productionOrder->product;
                                $isTraditionalMedicine = \App\Services\ProductionLabelWorkflow::isTraditionalMedicine($product);
                                $defaultStandard = $product->qualityStandards->sortBy('id')->first()?->standard_type;
                                $defaultStorage = $product->storageMethods->sortBy('id')->first()?->storage_method;
                            @endphp
                            <div class="grid grid-cols-1 gap-3 px-3 py-2 sm:grid-cols-[minmax(180px,0.65fr)_minmax(0,1.35fr)] sm:items-center">
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-semibold text-blue-800" title="{{ $product->name }} · QCĐG {{ $line->pack_spec }}">QCĐG {{ $line->pack_spec }}</div>
                                    <div class="mt-0.5 whitespace-nowrap text-xs text-slate-500">
                                        YC {{ number_format($line->labels_requested, 0, ',', '.') }} · In {{ number_format($stats['printed'], 0, ',', '.') }} · Còn <strong class="text-amber-700">{{ number_format($remaining, 0, ',', '.') }}</strong>
                                    </div>
                                </div>

                                @if($canPrintLabels)
                                <form method="POST" action="{{ route('production-labels.print', $line) }}" class="min-w-0">
                                    @csrf
                                    <div class="grid max-w-sm grid-cols-[minmax(0,1fr)_auto] items-end gap-2">
                                        <label class="text-xs font-medium text-slate-600">Số nhãn in đợt này
                                            <input type="number" name="copies_count" min="1" max="{{ $printCount }}" value="{{ $printCount }}" required class="mt-1 h-9 w-full rounded border-slate-300 px-2 text-sm tabular-nums">
                                        </label>
                                        <button type="submit" class="h-9 rounded bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800">In nhãn</button>
                                    </div>

                                    <details class="mt-2 max-w-2xl rounded-md border border-slate-200 bg-white">
                                        <summary class="cursor-pointer px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Tùy chọn in</summary>
                                        <div class="grid gap-2 border-t border-slate-200 bg-slate-50 p-3 sm:grid-cols-2">
                                            <label class="text-xs text-slate-600" title="Tiêu chuẩn chất lượng">Tiêu chuẩn chất lượng
                                                <input type="text" name="standard" value="{{ old('standard', $defaultStandard) }}" class="mt-1 h-9 w-full rounded border-slate-300 px-2 text-sm">
                                            </label>
                                            <label class="text-xs text-slate-600">Bảo quản
                                                <input type="text" name="storage" value="{{ old('storage', $defaultStorage) }}" class="mt-1 h-9 w-full rounded border-slate-300 px-2 text-sm">
                                            </label>
                                            <div class="flex flex-wrap gap-x-4 gap-y-2 sm:col-span-2">
                                                @if ($isTraditionalMedicine)
                                                    <label class="inline-flex items-center gap-2 text-xs text-slate-600" title="Hiển thị tên vị thuốc cổ truyền">
                                                        <input type="checkbox" name="traditional_medicine_name" value="1" @checked(old('traditional_medicine_name')) class="rounded border-slate-300">
                                                        Hiển thị tên vị thuốc
                                                    </label>
                                                @endif
                                                <label class="inline-flex items-center gap-2 text-xs text-slate-600" title="Thêm watermark bản vẽ SVG">
                                                    <input type="checkbox" name="watermark" value="1" @checked(old('watermark')) class="rounded border-slate-300">
                                                    Thêm watermark SVG
                                                </label>
                                            </div>
                                        </div>
                                    </details>
                                </form>
                                @else
                                    <span class="text-xs text-slate-500">Chỉ xem · còn {{ number_format($remaining, 0, ',', '.') }} nhãn cần in</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </details>
            @empty
                <div class="rounded-lg border border-slate-200 bg-white px-6 py-10 text-center shadow-sm">
                    <h3 class="font-semibold text-slate-800">{{ request()->filled('search') ? 'Không tìm thấy lệnh chờ in phù hợp' : 'Không có yêu cầu chờ in' }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ request()->filled('search') ? 'Thử tìm theo mã lệnh, tên sản phẩm hoặc mã đơn bán khác.' : 'Các QCĐG trong yêu cầu hiện đã được in đầy đủ.' }}</p>
                </div>
            @endforelse

            <div>{{ $requests->links() }}</div>
        </div>
    </div>
</x-app-layout>

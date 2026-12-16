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

            @forelse ($requests as $labelRequest)
                <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-slate-200 bg-slate-50 px-3 py-2">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-semibold text-slate-800" title="{{ $labelRequest->productionOrder->product->name }}">
                                {{ $labelRequest->productionOrder->production_code }} · {{ $labelRequest->productionOrder->product->name }}
                            </div>
                            <div class="text-xs text-slate-500">{{ $labelRequest->requestedBy->name ?? '—' }} · {{ $labelRequest->created_at?->format('d/m/Y H:i') }}</div>
                        </div>
                        <span class="shrink-0 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Chờ in</span>
                    </div>

                    <div class="divide-y divide-slate-100">
                        @foreach ($labelRequest->pending_print_lines as $line)
                            @php
                                $stats = $line->label_stats;
                                $remaining = max(0, (int) $line->labels_requested - $stats['printed']);
                                $printCount = min(1000, $remaining);
                                $product = $labelRequest->productionOrder->product;
                                $isTraditionalMedicine = \App\Services\ProductionLabelWorkflow::isTraditionalMedicine($product);
                                $defaultStandard = $product->qualityStandards->sortBy('id')->first()?->standard_type;
                                $defaultStorage = $product->storageMethods->sortBy('id')->first()?->storage_method;
                            @endphp
                            <div class="flex flex-col gap-2 px-3 py-2 md:flex-row md:items-center">
                                <div class="min-w-0 md:w-1/5">
                                    <div class="truncate text-sm font-semibold text-blue-700" title="{{ $product->name }} · QCĐG {{ $line->pack_spec }}">QCĐG {{ $line->pack_spec }}</div>
                                    <div class="mt-0.5 whitespace-nowrap text-[11px] text-slate-500">
                                        YC {{ number_format($line->labels_requested) }} · In {{ number_format($stats['printed']) }} · Còn <strong class="text-amber-700">{{ number_format($remaining) }}</strong>
                                    </div>
                                </div>

                                <form method="POST" action="{{ route('production-labels.print', $line) }}" class="min-w-0 flex-1">
                                    @csrf
                                    <div class="flex flex-wrap items-end gap-1">
                                        <label class="w-20 flex-1 text-[10px] leading-tight text-slate-600" title="Tiêu chuẩn chất lượng">Tiêu chuẩn
                                            <input type="text" name="standard" value="{{ old('standard', $defaultStandard) }}" class="mt-1 h-8 w-full rounded border-slate-300 px-1 text-xs">
                                        </label>
                                        <label class="w-20 flex-1 text-[10px] leading-tight text-slate-600">Bảo quản
                                            <input type="text" name="storage" value="{{ old('storage', $defaultStorage) }}" class="mt-1 h-8 w-full rounded border-slate-300 px-1 text-xs">
                                        </label>
                                        @if ($isTraditionalMedicine)
                                            <label class="inline-flex h-8 shrink-0 items-center gap-1 whitespace-nowrap text-[10px] text-slate-600" title="Hiển thị tên vị thuốc cổ truyền">
                                                <input type="checkbox" name="traditional_medicine_name" value="1" @checked(old('traditional_medicine_name')) class="rounded border-slate-300">
                                                Vị thuốc
                                            </label>
                                        @endif
                                        <label class="inline-flex h-8 shrink-0 items-center gap-1 whitespace-nowrap text-[10px] text-slate-600" title="Thêm watermark bản vẽ SVG">
                                            <input type="checkbox" name="watermark" value="1" @checked(old('watermark')) class="rounded border-slate-300">
                                            SVG
                                        </label>
                                        <label class="w-16 shrink-0 text-[10px] leading-tight text-slate-600">Số nhãn
                                            <input type="number" name="copies_count" min="1" max="{{ $printCount }}" value="{{ $printCount }}" required class="mt-1 h-8 w-full rounded border-slate-300 px-1 text-xs">
                                        </label>
                                        <button type="submit" class="h-8 shrink-0 rounded bg-blue-700 px-2 text-xs font-semibold text-white hover:bg-blue-800">In nhãn</button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="rounded-lg border border-slate-200 bg-white px-6 py-10 text-center shadow-sm">
                    <h3 class="font-semibold text-slate-800">Không có yêu cầu chờ in</h3>
                    <p class="mt-1 text-sm text-slate-500">Các QCĐG trong yêu cầu hiện đã được in đầy đủ.</p>
                </div>
            @endforelse

            <div>{{ $requests->links() }}</div>
        </div>
    </div>
</x-app-layout>

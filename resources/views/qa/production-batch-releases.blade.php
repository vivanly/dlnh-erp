<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">QA ban hành lô thành phẩm</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $batches->total() }} lô có PKN đạt và QC đã duyệt, đang chờ QA xem xét ban hành.</p>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-xs text-rose-900">{{ session('error') }}</div>@endif

            <form method="GET" class="bg-white border border-slate-300 p-3 flex gap-2">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã lô, số PKN hoặc sản phẩm" class="w-full sm:max-w-md text-xs border-slate-300 rounded-none py-1.5">
                <button class="px-3 py-1.5 bg-slate-800 text-xs font-bold uppercase text-white">Tìm</button>
            </form>

            <div class="overflow-x-auto border border-slate-300 bg-white">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-300 bg-slate-100 text-[10px] uppercase text-slate-600">
                            <th class="p-2.5">Sản phẩm / Lô</th>
                            <th class="p-2.5">Phiếu kiểm nghiệm</th>
                            <th class="p-2.5">QC duyệt</th>
                            <th class="p-2.5 text-right">Tồn kho</th>
                            <th class="p-2.5">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($batches as $batch)
                            <tr>
                                <td class="p-2.5">
                                    <strong>{{ $batch->product->name }}</strong>
                                    <span class="block font-mono text-slate-500">{{ $batch->batch_number }} · {{ $batch->unit }}</span>
                                    <span class="block text-[10px] text-slate-500">NSX {{ optional($batch->mfg_date)->format('d/m/Y') ?: '---' }} · HSD {{ optional($batch->exp_date)->format('d/m/Y') ?: '---' }}</span>
                                </td>
                                <td class="p-2.5">
                                    <strong>{{ $batch->qc_test_report }}</strong>
                                    <span class="block">Kết quả: <strong class="text-emerald-700">Đạt</strong></span>
                                    <span class="block text-[10px] text-slate-500">Ngày {{ optional($batch->qc_date)->format('d/m/Y') ?: '---' }}</span>
                                    <a href="{{ route('private-documents.production-qc-report', $batch) }}" target="_blank" rel="noopener" class="text-blue-700 underline">Xem file PKN</a>
                                </td>
                                <td class="p-2.5">
                                    <strong>{{ $batch->qcApprover?->name ?? 'QC' }}</strong>
                                    <span class="block text-[10px] text-slate-500">{{ $batch->qc_approved_at->format('d/m/Y H:i') }}</span>
                                </td>
                                <td class="p-2.5 text-right font-mono">{{ \App\Support\QuantityFormatter::format($batch->current_quantity) }} {{ $batch->unit }}</td>
                                <td class="p-2.5">
                                    @if($canReleaseBatches)
                                        <form method="POST" action="{{ route('qa.production-batches.release', $batch) }}" data-confirm="{{ 'Xác nhận QA ban hành lô này? Sau khi ban hành, Kho có thể phân bổ lô vào đơn.' }}">
                                            @csrf
                                            <button class="whitespace-nowrap bg-emerald-800 px-3 py-2 text-[10px] font-bold uppercase text-white hover:bg-emerald-900">QA ban hành lô</button>
                                        </form>
                                    @else
                                        <span class="text-slate-400">Chỉ xem</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">Không có lô nào đang chờ QA ban hành.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-per-page-select />
                {{ $batches->links() }}
            </div>
        </div>
    </div>
</x-app-layout>

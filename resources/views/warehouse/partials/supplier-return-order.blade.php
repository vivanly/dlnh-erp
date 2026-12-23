@php($openResolutionForm = (string) old('_return_order') === (string) $returnOrder->id)
<div data-return-order-id="{{ $returnOrder->id }}" class="rounded border border-slate-200 bg-white p-3">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <span class="font-mono font-bold text-slate-800">{{ $returnOrder->return_code }}</span>
            <span class="ml-1 font-semibold">{{ \App\Support\QuantityFormatter::format($returnOrder->quantity) }} {{ $returnOrder->unit }}</span>
            <p class="mt-1 text-slate-500">
                {{ $returnOrder->materialLot->batch_number ?? $returnOrder->supplierBatch->batch_number ?? ($returnOrder->material_lot_id ? 'Lô nhập #'.$returnOrder->material_lot_id : 'Lô NCC #'.$returnOrder->supplier_batch_id) }}
                · {{ $returnOrder->reason }}
            </p>
            @if($returnOrder->qc_test_report || $returnOrder->qc_date)
                <p class="mt-1 text-slate-500">QC: {{ $returnOrder->qc_test_report }} {{ optional($returnOrder->qc_date)->format('d/m/Y') }}</p>
            @endif
        </div>
        <span class="rounded px-2 py-1 font-semibold {{ $returnOrder->status === 'pending_dispatch' ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700' }}">
            {{ $returnOrder->status === 'pending_dispatch' ? 'Chờ giao trả NCC' : 'Đã giao trả NCC' }}
        </span>
    </div>
    <p class="mt-2 {{ $returnOrder->resolution ? 'text-slate-600' : 'text-amber-700' }}">
        {{ $returnOrder->resolution ? ($returnOrder->resolution === 'replace' ? 'Chờ NCC giao bổ sung' : 'Kết thúc phần hàng trả') : 'Chờ Kinh doanh chọn xử lý' }}
    </p>
    @if($canResolve && ($returnOrder->status === 'pending_dispatch' || ! $returnOrder->resolution))
        <details class="mt-2" @if($openResolutionForm || ! $returnOrder->resolution) open @endif>
            <summary class="cursor-pointer font-semibold text-blue-700">{{ $returnOrder->resolution ? 'Đổi cách xử lý phiếu này' : 'Kinh doanh chọn xử lý phiếu này' }}</summary>
            <form method="POST" action="{{ route('supplier-returns.resolve', $returnOrder) }}" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <input type="hidden" name="_return_order" value="{{ $returnOrder->id }}">
                <label class="block flex-1 font-semibold text-slate-600">Cách xử lý phần hàng trả
                    <select name="resolution" required class="mt-1 w-full rounded border-slate-300 py-1 text-xs">
                        <option value="">-- Chọn cách xử lý --</option>
                        <option value="close" @selected(($openResolutionForm ? old('resolution') : $returnOrder->resolution) === 'close')>Kết thúc phần hàng trả</option>
                        <option value="replace" @selected(($openResolutionForm ? old('resolution') : $returnOrder->resolution) === 'replace')>Chờ NCC giao bổ sung</option>
                    </select>
                </label>
                <button class="rounded bg-blue-700 px-2 py-1.5 font-semibold text-white">Lưu lựa chọn</button>
            </form>
        </details>
    @endif
    @if($returnOrder->status === 'pending_dispatch' && $canManage)
        <form method="POST" action="{{ route('supplier-returns.dispatch', $returnOrder) }}" data-confirm="{{ 'Xác nhận đã giao trả '.\App\Support\QuantityFormatter::format($returnOrder->quantity).' '.$returnOrder->unit.' của phiếu '.$returnOrder->return_code.' cho NCC?' }}" class="mt-3">
            @csrf
            <button @disabled(! $returnOrder->resolution) class="rounded bg-emerald-700 px-2 py-1.5 font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">Xác nhận đã giao trả</button>
            @if(! $returnOrder->resolution)
                <span class="ml-1 text-amber-700">Chờ Kinh doanh chọn cách xử lý.</span>
            @endif
        </form>
    @endif
</div>

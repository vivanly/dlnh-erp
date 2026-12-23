<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-bold text-sm text-slate-800 tracking-tight">Trả hàng nhà cung cấp</h2>
            <p class="mt-0.5 text-xs text-slate-500">Theo dõi và xử lý hàng trả theo từng dòng hàng của đơn mua.</p>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-2 bg-emerald-50 border border-emerald-300 text-emerald-700 text-xs font-semibold">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-2 bg-rose-50 border border-rose-300 text-rose-700 text-xs font-semibold">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="p-2 bg-rose-50 border border-rose-300 text-rose-700 text-xs font-semibold">{{ $errors->first() }}</div>@endif

            <form method="GET" class="rounded-md border border-slate-200 bg-white p-2 flex flex-wrap items-center gap-2">
                <input type="search" name="search" value="{{ request('search') }}" aria-label="Tìm mã PO, tên hoặc mã hàng" placeholder="Mã PO, tên hoặc mã hàng..." class="w-full sm:w-72 rounded border-slate-300 text-xs">
                <button class="rounded bg-blue-700 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-800">Tìm kiếm</button>
                <a href="{{ route('supplier-returns.index') }}" class="rounded border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Xóa lọc</a>
            </form>

            <section class="rounded-md border border-slate-200 bg-white">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2">
                    <h3 class="text-xs font-bold text-slate-800">Hàng cần xử lý / đã trả theo đơn mua</h3>
                    <span class="text-xs text-slate-500">{{ $items->total() }} dòng hàng</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[820px] text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr>
                            <th class="px-3 py-2">Mã đơn mua</th>
                            <th class="px-3 py-2">Nhà cung cấp</th>
                            <th class="px-3 py-2">Hàng hóa</th>
                            <th class="px-3 py-2 text-right">Còn có thể lập trả</th>
                            <th class="px-3 py-2 text-right">Đã lập đơn trả</th>
                            <th class="px-3 py-2 text-right">Chờ giao trả</th>
                            <th class="px-3 py-2 text-right">Đã giao trả</th>
                            <th class="px-3 py-2">Thao tác</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($items as $item)
                                @php
                                    $openReturnForm = (string) old('_return_item') === (string) $item->id;
                                    $pendingDecisionLots = $item->materialLots->where('status', 'pending_purchase_decision');
                                    $returnableLots = $item->lots->where('returnable', '>', 0);
                                @endphp
                                <tr data-return-item-id="{{ $item->id }}" class="align-top hover:bg-slate-50">
                                    <td class="px-3 py-2 font-mono font-semibold text-slate-800">{{ $item->purchaseOrder->po_number }}</td>
                                    <td class="px-3 py-2">{{ $item->purchaseOrder->supplier->name ?? '---' }}</td>
                                    <td class="px-3 py-2">
                                        <span class="font-semibold text-slate-800">{{ $item->catalog_item->name ?? '---' }}</span>
                                        <span class="font-mono text-slate-500">({{ $item->catalog_item->sku ?? '' }})</span>
                                        <span class="block text-[10px] text-slate-500">{{ $item->item_type_label }}</span>
                                        @if($pendingDecisionLots->isNotEmpty())<span class="block text-[10px] text-amber-700">Chờ Kinh doanh xử lý QC</span>@endif
                                    </td>
                                    <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ \App\Support\QuantityFormatter::format($item->returnable) }} {{ $item->unit }}</td>
                                    <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ \App\Support\QuantityFormatter::format($item->supplierReturns->sum('quantity')) }} {{ $item->unit }}</td>
                                    <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ \App\Support\QuantityFormatter::format($item->supplierReturns->where('status', 'pending_dispatch')->sum('quantity')) }} {{ $item->unit }}</td>
                                    <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ \App\Support\QuantityFormatter::format($item->supplierReturns->where('status', 'dispatched')->sum('quantity')) }} {{ $item->unit }}</td>
                                    <td class="px-3 py-2">
                                        <button type="button" data-open-return-dialog="return-item-{{ $item->id }}" class="rounded bg-blue-700 px-3 py-1 text-[11px] font-semibold text-white hover:bg-blue-800">Xử lý</button>
                                        <dialog id="return-item-{{ $item->id }}" class="supplier-return-dialog erp-form-modal w-[min(48rem,calc(100%-2rem))] max-h-[90vh] p-0" aria-labelledby="return-item-title-{{ $item->id }}">
                                            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-4 py-3">
                                                <div>
                                                    <h4 id="return-item-title-{{ $item->id }}" class="text-sm font-bold text-slate-800">Xử lý hàng trả NCC</h4>
                                                    <p class="mt-1 text-xs text-slate-500">{{ $item->purchaseOrder->po_number }} · {{ $item->catalog_item->name ?? '---' }} · {{ $item->purchaseOrder->supplier->name ?? '---' }}</p>
                                                </div>
                                                <button type="button" data-close-return-dialog class="shrink-0 border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Đóng</button>
                                            </div>
                                            <div data-return-feedback hidden role="{{ session('error') || $errors->any() ? 'alert' : 'status' }}" class="sticky top-0 z-10 mx-4 mt-2 rounded border p-2 text-xs font-semibold {{ session('error') || $errors->any() ? 'border-rose-300 bg-rose-50 text-rose-700' : 'border-emerald-300 bg-emerald-50 text-emerald-700' }}">{{ session('error') ?: ($errors->first() ?: session('success')) }}</div>
                                            <div class="space-y-4 p-4 text-xs">
                                                @foreach($pendingDecisionLots as $lot)
                                                    <section data-return-lot-id="{{ $lot->id }}" class="rounded border border-amber-200 bg-amber-50 p-3">
                                                        <h5 class="font-bold text-amber-900">Kinh doanh quyết định hàng QC không đạt · {{ $lot->batch_number ?: 'Lô nhập #'.$lot->id }}</h5>
                                                        <p class="mt-1">Tổng {{ \App\Support\QuantityFormatter::format($lot->quantity) }} {{ $lot->unit }} · Đạt {{ \App\Support\QuantityFormatter::format($lot->qc_passed_quantity) }} · Không đạt {{ \App\Support\QuantityFormatter::format((float) $lot->quantity - (float) $lot->qc_passed_quantity) }}</p>
                                                        @if($lot->qc_note)<p class="mt-1">QC: {{ $lot->qc_note }}</p>@endif
                                                        @if($canResolve)
                                                            <form method="POST" action="{{ route('purchase-orders.quality-issues.resolve', [$item->purchaseOrder, $lot]) }}" class="mt-2 flex flex-wrap gap-2">
                                                                @csrf
                                                                <button name="decision" value="close" data-confirm="Trả toàn bộ lô, kể cả phần đạt?" class="rounded bg-rose-700 px-2 py-1.5 font-semibold text-white">Trả toàn bộ lô</button>
                                                                <button name="decision" value="replace" data-confirm="Nhận phần đạt, trả phần không đạt và chờ NCC giao bổ sung?" class="rounded bg-blue-700 px-2 py-1.5 font-semibold text-white">Nhận phần đạt · trả lỗi, chờ giao bù</button>
                                                            </form>
                                                        @else
                                                            <p class="mt-2 text-amber-800">Chờ Kinh doanh quyết định.</p>
                                                        @endif
                                                    </section>
                                                @endforeach

                                                @if($canManage && $returnableLots->isNotEmpty())
                                                    <details data-return-entry class="rounded border border-slate-200 p-3" @if($openReturnForm) open @endif>
                                                        <summary class="cursor-pointer font-bold text-blue-700">Lập phiếu trả hàng · còn {{ \App\Support\QuantityFormatter::format($item->returnable) }} {{ $item->unit }}</summary>
                                                        <form method="POST" action="{{ route('supplier-returns.store', $item) }}" class="mt-3 grid grid-cols-2 gap-3">
                                                            @csrf
                                                            <input type="hidden" name="_return_item" value="{{ $item->id }}">
                                                            <label class="col-span-2 block font-semibold text-slate-600">Lô hàng
                                                                <select name="material_lot_id" required class="mt-1 w-full rounded border-slate-300 py-1 text-xs">
                                                                    @foreach($returnableLots as $lot)
                                                                        <option value="{{ $lot->id }}" data-returnable="{{ $lot->returnable }}" @selected($openReturnForm && (string) old('material_lot_id') === (string) $lot->id)>{{ $lot->batch }} · Còn có thể trả {{ \App\Support\QuantityFormatter::format($lot->returnable) }} · {{ $lot->qc_note }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </label>
                                                            <label class="block font-semibold text-slate-600">Số lượng trả
                                                                <input type="number" step="0.0001" min="0.0001" max="{{ $returnableLots->first()->returnable }}" name="quantity" data-return-quantity value="{{ $openReturnForm ? old('quantity') : '' }}" required class="mt-1 w-full rounded border-slate-300 py-1 text-xs">
                                                            </label>
                                                            <label class="block font-semibold text-slate-600">Ngày QC (nếu có)
                                                                <input type="date" name="qc_date" value="{{ $openReturnForm ? old('qc_date') : today()->toDateString() }}" class="mt-1 w-full rounded border-slate-300 py-1 text-xs">
                                                            </label>
                                                            <label class="col-span-2 block font-semibold text-slate-600">Mã biên bản QC (nếu có)
                                                                <input name="qc_test_report" maxlength="255" value="{{ $openReturnForm ? old('qc_test_report') : '' }}" class="mt-1 w-full rounded border-slate-300 py-1 text-xs">
                                                            </label>
                                                            <label class="col-span-2 block font-semibold text-slate-600">Lý do trả
                                                                <input name="reason" required maxlength="1000" value="{{ $openReturnForm ? old('reason') : '' }}" class="mt-1 w-full rounded border-slate-300 py-1 text-xs">
                                                            </label>
                                                            <button class="col-span-2 rounded bg-rose-700 px-2 py-1.5 font-semibold text-white">Lập phiếu trả NCC</button>
                                                        </form>
                                                    </details>
                                                @endif

                                                <section class="space-y-2">
                                                    <h5 class="font-bold text-slate-800">Các phiếu trả · {{ $item->supplierReturns->count() }} phiếu</h5>
                                                    @forelse($item->supplierReturns as $returnOrder)
                                                        @include('warehouse.partials.supplier-return-order', ['returnOrder' => $returnOrder])
                                                    @empty
                                                        <p class="text-slate-500">Chưa có phiếu trả cho dòng hàng này.</p>
                                                    @endforelse
                                                </section>
                                            </div>
                                        </dialog>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="p-5 text-center text-slate-500">Không có dòng hàng cần xử lý hoặc đã trả NCC.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-3 py-2"><x-per-page-select />{{ $items->links() }}</div>
            </section>

            @if($legacyReturns->total())
                <section class="rounded-md border border-slate-200 bg-white">
                    <div class="border-b border-slate-200 px-3 py-2">
                        <h3 class="text-xs font-bold text-slate-800">Phiếu cũ chưa gắn dòng hàng đơn mua</h3>
                        <p class="mt-1 text-xs text-slate-500">Các phiếu này không có thông tin dòng hàng để gộp. Danh sách không áp dụng bộ lọc tìm kiếm ở trên.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-xs">
                            <thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="px-3 py-2">Mã phiếu trả</th><th class="px-3 py-2">Mã đơn mua</th><th class="px-3 py-2">Nhà cung cấp / hàng</th><th class="px-3 py-2">Số lượng</th><th class="px-3 py-2">Thao tác</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($legacyReturns as $returnOrder)
                                    <tr>
                                        <td class="px-3 py-2 font-mono">{{ $returnOrder->return_code }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $returnOrder->purchaseOrder->po_number ?? '---' }}</td>
                                        <td class="px-3 py-2">{{ $returnOrder->supplier->name ?? '---' }} · {{ $returnOrder->catalog_item->name ?? $returnOrder->supplierBatch->product->name ?? 'Lô NCC #'.$returnOrder->supplier_batch_id }}</td>
                                        <td class="px-3 py-2 font-mono">{{ \App\Support\QuantityFormatter::format($returnOrder->quantity) }} {{ $returnOrder->unit }}</td>
                                        <td class="px-3 py-2">
                                            <button type="button" data-open-return-dialog="legacy-return-{{ $returnOrder->id }}" class="rounded bg-blue-700 px-3 py-1 font-semibold text-white">Xử lý</button>
                                            <dialog id="legacy-return-{{ $returnOrder->id }}" class="supplier-return-dialog erp-form-modal w-[min(40rem,calc(100%-2rem))] max-h-[90vh] p-0" aria-labelledby="legacy-return-title-{{ $returnOrder->id }}">
                                                <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                                                    <h4 id="legacy-return-title-{{ $returnOrder->id }}" class="font-bold">Phiếu trả {{ $returnOrder->return_code }}</h4>
                                                    <button type="button" data-close-return-dialog class="shrink-0 border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Đóng</button>
                                                </div>
                                                <div data-return-feedback hidden role="{{ session('error') || $errors->any() ? 'alert' : 'status' }}" class="sticky top-0 z-10 mx-4 mt-2 rounded border p-2 text-xs font-semibold {{ session('error') || $errors->any() ? 'border-rose-300 bg-rose-50 text-rose-700' : 'border-emerald-300 bg-emerald-50 text-emerald-700' }}">{{ session('error') ?: ($errors->first() ?: session('success')) }}</div>
                                                <div class="p-4">@include('warehouse.partials.supplier-return-order', ['returnOrder' => $returnOrder])</div>
                                            </dialog>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="border-t border-slate-100 px-3 py-2">{{ $legacyReturns->links() }}</div>
                </section>
            @endif
        </div>
    </div>
<script>
document.querySelectorAll('[data-open-return-dialog]').forEach((button) => {
    button.addEventListener('click', () => document.getElementById(button.dataset.openReturnDialog).showModal());
});
document.querySelectorAll('.supplier-return-dialog').forEach((dialog) => {
    dialog.querySelector('[data-close-return-dialog]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        const bounds = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) {
            dialog.close();
        }
    });
});
document.querySelectorAll('select[name="material_lot_id"]').forEach((select) => {
    const quantity = select.closest('form')?.querySelector('input[data-return-quantity]');
    const updateMaximum = () => {
        const maximum = Number(select.selectedOptions[0]?.dataset.returnable || 0);
        if (quantity) quantity.max = maximum.toFixed(4);
    };
    select.addEventListener('change', updateMaximum);
    updateMaximum();
});
const returnStateKey = 'supplier-returns:dialog';
document.addEventListener('submit', (event) => {
    const form = event.target;
    const dialog = form instanceof HTMLFormElement ? form.closest('.supplier-return-dialog') : null;
    if (!dialog || event.defaultPrevented) return;

    const anchor = form.closest('[data-return-order-id], [data-return-lot-id], [data-return-entry]');
    sessionStorage.setItem(returnStateKey, JSON.stringify({
        url: location.pathname + location.search,
        dialogId: dialog.id,
        dialogScroll: dialog.scrollTop,
        pageScroll: window.scrollY,
        orderId: anchor?.dataset.returnOrderId || null,
        lotId: anchor?.dataset.returnLotId || null,
        entry: anchor?.hasAttribute('data-return-entry') || false,
        anchorOffset: anchor ? anchor.getBoundingClientRect().top - dialog.getBoundingClientRect().top : 0,
    }));
});
let returnState = null;
const savedReturnState = sessionStorage.getItem(returnStateKey);
if (savedReturnState) {
    sessionStorage.removeItem(returnStateKey);
    try {
        returnState = JSON.parse(savedReturnState);
    } catch (error) {
        console.error('Không thể khôi phục vị trí xử lý trả NCC.', error);
    }
}
const failedReturnItem = @json(old('_return_item'));
const failedReturnOrder = @json(old('_return_order'));
let returnDialog = returnState?.url === location.pathname + location.search
    ? document.getElementById(returnState.dialogId) : null;
if (!returnDialog && failedReturnItem) {
    returnDialog = document.getElementById(`return-item-${failedReturnItem}`);
} else if (!returnDialog && failedReturnOrder) {
    const order = Array.from(document.querySelectorAll('[data-return-order-id]')).find((element) => element.dataset.returnOrderId === String(failedReturnOrder));
    returnDialog = order?.closest('dialog');
}
if (returnDialog?.matches('.supplier-return-dialog')) {
    returnDialog.showModal();
    const feedback = returnDialog.querySelector('[data-return-feedback]');
    if (feedback.textContent.trim()) feedback.hidden = false;
    if (returnState?.dialogId === returnDialog.id && returnState.url === location.pathname + location.search) {
        window.scrollTo(0, returnState.pageScroll);
        returnDialog.scrollTop = returnState.dialogScroll;
        const anchor = Array.from(returnDialog.querySelectorAll('[data-return-order-id], [data-return-lot-id], [data-return-entry]')).find((element) =>
            (returnState.orderId && element.dataset.returnOrderId === returnState.orderId)
            || (returnState.lotId && element.dataset.returnLotId === returnState.lotId)
            || (returnState.entry && element.hasAttribute('data-return-entry'))
        );
        if (anchor) returnDialog.scrollTop += anchor.getBoundingClientRect().top - returnDialog.getBoundingClientRect().top - returnState.anchorOffset;
    }
}
</script>
</x-app-layout>

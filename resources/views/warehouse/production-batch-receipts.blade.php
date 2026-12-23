<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">BTP dược liệu / TP vị thuốc chờ nhập kho</h2>
                <p class="mt-1 text-xs text-slate-500">Nhập số lượng thực nhận vào lô QA đã tạo. QC sẽ kiểm nghiệm sau khi Kho nhập; chỉ lô có PKN đạt và được QC duyệt mới được phân bổ vào đơn bán.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('warehouse.production-stock-receipts.index') }}" class="border border-blue-300 px-2.5 py-1 text-xs font-semibold text-blue-700">Lịch sử phiếu nhập BTP / TP</a>
                <span class="px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">{{ $batches->total() }} lô chờ nhập</span>
            </div>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))
                <div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-xs text-emerald-900">
                    {{ session('success') }}
                    @if(session('production_stock_receipt_id'))
                        <a href="{{ route('warehouse.production-stock-receipts.print', session('production_stock_receipt_id')) }}" target="_blank" rel="noopener" class="ml-2 font-semibold underline">Xem / in phiếu nhập</a>
                    @endif
                </div>
            @endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-xs text-rose-900">{{ session('error') }}</div>@endif
            <form method="GET" class="bg-white border border-slate-300 p-3 flex gap-2">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã lô, lệnh hoặc sản phẩm" class="w-full sm:max-w-md text-xs border-slate-300 rounded-none py-1.5">
                <button class="px-3 py-1.5 bg-slate-800 text-xs font-bold uppercase text-white">Tìm</button>
            </form>
            <div class="overflow-x-auto border border-slate-300 bg-white">
                <table class="w-full text-left text-xs">
                    <thead><tr class="border-b border-slate-300 bg-slate-100 text-[10px] uppercase text-slate-600"><th class="p-2.5">Lô BTP / TP</th><th class="p-2.5">Nguồn lô</th><th class="p-2.5 text-right">Lượng chờ nhập</th><th class="p-2.5">Trạng thái PKN</th><th class="p-2.5">SL nhận thực tế</th></tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($batches as $batch)
                            @php
                                $usesAllocationCapacity = $batch->production_order_id && $batch->orderAllocations->contains(fn ($allocation) => ! $allocation->productionOrder?->monthlyPlanLine && ! $allocation->productionOrder?->makeupPlanLine && ! $allocation->is_receipt_linked && (float) $allocation->quantity > (float) $allocation->received_quantity + 0.000001);
                                $authorizedQuantity = $usesAllocationCapacity
                                    ? min((float) $batch->planned_quantity, (float) $batch->initial_quantity)
                                    : (float) $batch->planned_quantity;
                                $maxReceivableQuantity = min(
                                    (float) $batch->pending_warehouse_quantity,
                                    max(0, $authorizedQuantity - (float) $batch->received_quantity),
                                );
                            @endphp
                            <tr>
                                <td class="p-2.5"><strong class="font-mono">{{ $batch->batch_number }}</strong><span class="block">{{ $batch->product->name }}</span><span class="block font-mono text-[10px] text-blue-700">Mã SP: {{ $batch->product->sku ?: '---' }}</span><span class="block text-[10px] text-slate-500">{{ str_contains(strtoupper((string) $batch->product->classification), 'VT') ? 'Thành phẩm · vị thuốc' : 'Bán thành phẩm · dược liệu đã sơ chế' }}</span></td>
                                <td class="p-2.5 font-mono">@if($batch->orderAllocations->isNotEmpty()) @foreach($batch->orderAllocations as $allocation)<span class="block">{{ $allocation->productionOrder?->production_code }} · {{ \App\Support\QuantityFormatter::format($allocation->received_quantity) }} / {{ \App\Support\QuantityFormatter::format($allocation->quantity) }} {{ $batch->unit }} đã nhập / phân bổ</span>@endforeach @elseif($batch->productionOrder) {{ $batch->productionOrder->production_code }} @else QA-created independent lot @endif</td>
                                <td class="p-2.5 text-right font-mono">{{ \App\Support\QuantityFormatter::format($maxReceivableQuantity) }} {{ $batch->unit }}<span class="block text-[10px] text-slate-500">Cỡ lô {{ \App\Support\QuantityFormatter::format($batch->planned_quantity) }} · đã nhập {{ \App\Support\QuantityFormatter::format($batch->received_quantity) }}</span></td>
                                <td class="p-2.5">
                                    <span class="block {{ $batch->qa_approved_at ? 'text-emerald-700' : ($batch->qc_result === 'failed' ? 'text-rose-700' : 'text-slate-500') }}">{{ $batch->qa_approved_at ? 'QA đã ban hành · được phân bổ' : ($batch->qc_approved_at ? 'QC duyệt PKN · chờ QA ban hành' : ($batch->qc_result === 'passed' ? 'PKN đạt · chờ QC duyệt phiếu' : ($batch->qc_result === 'failed' ? 'PKN không đạt · bị chặn phân bổ' : 'Chờ QC · chưa được phân bổ'))) }}</span>
                                    @if($batch->qa_approved_at)<span class="block text-[10px] text-slate-500">{{ $batch->qaApprover?->name ?? 'QA' }} · {{ $batch->qa_approved_at->format('d/m/Y H:i') }}</span>@elseif($batch->qc_approved_at)<span class="block text-[10px] text-slate-500">{{ $batch->qcApprover?->name ?? 'QC' }} · {{ $batch->qc_approved_at->format('d/m/Y H:i') }}</span>@endif
                                </td>
                                <td class="p-2.5">
                                    @if($canManageWarehouse)
                                        @php
                                            $eligibleProductionOrders = $productionOrders->filter(fn ($order) => (int) $order->product_id === (int) $batch->product_id && (float) $order->warehouse_remaining_quantity > 0);
                                        @endphp
                                        <form method="POST" action="{{ route('warehouse.production-batches.receive', $batch) }}" class="flex min-w-56 flex-col items-start gap-2" data-confirm="{{ 'Xác nhận nhập số lượng thực tế đã khai báo?' }}">
                                            @csrf
                                                    <label class="w-full text-[10px] font-semibold text-slate-600">Lệnh sản xuất (ngày / tháng)
                                                        <select name="production_order_id" required class="mt-1 w-full border-slate-300 py-1 text-[10px]">
                                                            <option value="">Chọn lệnh sản xuất</option>
                                                            @foreach($eligibleProductionOrders as $order)
                                                                @php
                                                                    $batchOrderAllocation = $batch->orderAllocations->firstWhere('production_order_id', $order->id);
                                                                    $orderRemainingForBatch = $batchOrderAllocation && ! $batchOrderAllocation->is_receipt_linked ? max(0, (float) $batchOrderAllocation->quantity - (float) $batchOrderAllocation->received_quantity) : (float) $order->warehouse_remaining_quantity;
                                                                    $choiceRemaining = min((float) $order->warehouse_remaining_quantity, $orderRemainingForBatch);
                                                                @endphp
                                                                <option value="{{ $order->id }}" data-remaining="{{ $choiceRemaining }}" @selected((int) $batch->production_order_id === (int) $order->id || ($batch->orderAllocations->count() === 1 && (int) $batch->orderAllocations->first()->production_order_id === (int) $order->id))>{{ $order->production_code }} · {{ $order->makeupPlanLine?->plan?->plan_code ?? $order->monthlyPlanLine?->plan?->plan_month?->format('m/Y') ?? optional($order->completed_at)->format('d/m/Y') }} · Còn {{ \App\Support\QuantityFormatter::format($choiceRemaining) }} {{ $order->unit }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                            <div class="flex items-center gap-2">
                                                <input type="number" name="received_quantity" min="0.0001" max="{{ $maxReceivableQuantity }}" data-batch-max="{{ $maxReceivableQuantity }}" step="0.0001" placeholder="Tối đa {{ \App\Support\QuantityFormatter::format($maxReceivableQuantity) }}" required @disabled($maxReceivableQuantity <= 0) class="w-32 border-slate-300 text-right font-mono text-xs">
                                                <button class="whitespace-nowrap bg-emerald-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white">Nhập kho</button>
                                            </div>
                                        </form>
                                    @else
                                        <span class="text-slate-400">Chỉ xem</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">Không có lô nào đang chờ nhập kho.</td></tr>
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
    <script>
        document.querySelectorAll('select[name="production_order_id"]').forEach((select) => {
            const form = select.closest('form');
            const quantity = form?.querySelector('input[name="received_quantity"]');
            const updateMaximum = () => {
                if (!quantity) return;
                const batchMaximum = Number(quantity.dataset.batchMax || 0);
                const orderMaximum = Number(select.selectedOptions[0]?.dataset.remaining || batchMaximum);
                quantity.max = Math.min(batchMaximum, orderMaximum).toFixed(4);
                quantity.placeholder = `Tối đa ${quantity.max}`;
            };
            select.addEventListener('change', updateMaximum);
            updateMaximum();
        });
    </script>
</x-app-layout>

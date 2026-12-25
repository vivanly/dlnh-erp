<div class="space-y-2">
    <h4 class="font-bold text-xs text-slate-700">Lịch sử thay đổi của lô</h4>
    <div class="overflow-x-auto border border-slate-200 bg-white">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-slate-100 text-[11px] font-bold uppercase text-slate-700">
                    <th class="p-2 border-r">Thời gian</th>
                    <th class="p-2 border-r">Nghiệp vụ</th>
                    <th class="p-2 border-r">Đơn / phiếu liên quan</th>
                    <th class="p-2 border-r text-right">Số lượng</th>
                    <th class="p-2">Ghi chú</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($movements as $movement)
                    <tr>
                        <td class="p-2 border-r font-mono">{{ $movement->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="p-2 border-r">{{ \App\Models\MaterialStockMovement::labelForType($movement->movement_type) }}</td>
                        <td class="p-2 border-r">
                            @php
                                $returnItem = $movement->salesOrderReturnItem;
                                $returnOrder = $returnItem?->salesOrderReturn?->order;
                                $sourceOrder = $movement->orderItem?->order;
                            @endphp
                            @if($returnItem)
                                <span class="font-semibold">Phiếu trả #{{ $returnItem->sales_order_return_id }}</span>
                                <span class="block text-[10px] text-slate-500">Đơn {{ $returnOrder?->order_code ?? '---' }} · Dòng #{{ $returnItem->order_item_id }}</span>
                            @elseif($sourceOrder)
                                Đơn {{ $sourceOrder->order_code }}
                            @else
                                {{ $movement->purchase_order_item_id ? 'Phiếu nhập mua #' . $movement->purchase_order_item_id : '---' }}
                            @endif
                        </td>
                        <td class="p-2 border-r text-right font-mono {{ $movement->direction === 'out' ? 'text-rose-600' : ($movement->direction === 'in' ? 'text-emerald-700' : 'text-slate-600') }}">
                            {{ $movement->direction === 'out' ? '-' : ($movement->direction === 'in' ? '+' : '') }}{{ \App\Support\QuantityFormatter::format($movement->quantity) }} {{ $movement->unit }}
                        </td>
                        <td class="p-2">{{ $movement->note ?: ($movement->batch_number ?: '---') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-3 text-center text-slate-500">Chưa có phát sinh cho lô này.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-slate-800">Đóng hàng theo đơn bán</h2>
                <p class="mt-1 text-xs text-slate-500">Chọn lượng đóng của đợt này theo từng đơn. Đây là đóng hàng theo đơn, không phải đóng gói nhãn theo lệnh sản xuất.</p>
            </div>
            <span class="border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $orders->total() }} đơn chờ đóng hàng</span>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="mx-auto w-full max-w-none space-y-3 px-2">
            @if(session('success'))
                <div class="border-l-4 border-emerald-600 bg-emerald-50 p-3 text-xs text-emerald-900">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-xs text-rose-900">
                    <ul class="list-disc pl-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="GET" class="flex gap-2 border border-slate-300 bg-white p-3">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã đơn, khách hàng hoặc sản phẩm" class="w-full max-w-md border-slate-300 py-1.5 text-xs">
                <button class="bg-slate-800 px-3 py-1.5 text-xs font-bold uppercase text-white">Tìm</button>
            </form>

            <div class="space-y-3">
                @forelse($orders as $order)
                    <section class="border border-slate-300 bg-white">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-300 bg-slate-100 px-3 py-2 text-xs">
                            <div>
                                <strong class="font-mono text-blue-700">{{ $order->order_code }}</strong>
                                <span class="ml-2">{{ $order->customer->name ?? '---' }}</span>
                            </div>
                            <span class="text-slate-600">Hẹn giao {{ $order->delivery_date ? date('d/m/Y', strtotime($order->delivery_date)) : '---' }}</span>
                        </div>
                        @if($order->isMixOrder())
                            <div class="overflow-x-auto">
                                <table class="w-full border-collapse text-left text-xs">
                                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-600"><tr>
                                        <th class="p-2">Loại / hàng</th>
                                        <th class="p-2">Tiến độ</th>
                                        <th class="p-2 text-right">Số lượng</th>
                                        <th class="p-2">Đóng hàng</th>
                                    </tr></thead>
                                    <tbody class="divide-y divide-slate-200">
                                        @foreach($order->items as $item)
                                            @php
                                                $printedCopies = $item->manualLabelPrints->sum('copies_count');
                                                $deliveredCopies = $item->manualLabelPrints->sum(fn ($print) => $print->delivered_count - $print->returned_count);
                                                $canPackItem = $item->line_type !== 'DLT'
                                                    || ($item->material_export_status === 'exported' && $item->label_delivery_complete);
                                            @endphp
                                            <tr>
                                                <td class="p-2 font-semibold">{{ $item->line_type }} · {{ $item->catalogItem->name ?? '---' }}</td>
                                                <td class="p-2">
                                                    @if($item->line_type === 'DLT')
                                                        Kho: {{ $item->material_export_status === 'exported' ? 'Đã xuất' : 'Chưa xuất' }} · Nhãn:
                                                        {{ ! $item->require_label_printing ? 'Không yêu cầu' : "{$printedCopies}/{$item->required_label_count} in · {$deliveredCopies}/{$item->required_label_count} đã giao" }} ·
                                                    @else
                                                        {{ $order->status === 'ready_to_ship' && $order->qa_confirmed_at ? 'Đã kiểm tra' : 'Đang xử lý' }} ·
                                                    @endif
                                                    {{ $item->production_packing_status === 'packed' ? 'Đã đóng' : 'Chưa đóng' }}
                                                </td>
                                                <td class="p-2 text-right font-mono">{{ \App\Support\QuantityFormatter::format($item->quantity) }}</td>
                                                <td class="p-2">
                                                    @if($canConfirmPacking && $canPackItem && $item->production_packing_status === 'pending')
                                                        <form method="POST" action="{{ route('production.sales-orders.packing.confirm', $order) }}">
                                                            @csrf
                                                            <input type="hidden" name="item_id" value="{{ $item->id }}">
                                                            <button class="bg-emerald-700 px-3 py-1 font-bold text-white">Xác nhận đóng</button>
                                                        </form>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @elseif($order->order_type === 'DLT')
                            @php
                                $canPackDltOrder = $order->material_exported_at && $order->items->isNotEmpty()
                                    && $order->items->every(fn ($item) => $item->material_export_status === 'exported' && $item->label_delivery_complete);
                            @endphp
                            <div class="space-y-2 p-3 text-xs">
                                @foreach($order->items as $item)
                                    @php
                                        $printedCopies = $item->manualLabelPrints->sum('copies_count');
                                        $deliveredCopies = $item->manualLabelPrints->sum(fn ($print) => $print->delivered_count - $print->returned_count);
                                    @endphp
                                    <div>{{ $item->rawMaterial->name ?? '---' }} · {{ \App\Support\QuantityFormatter::format($item->quantity) }} {{ $item->rawMaterial->unit ?? '' }} ·
                                        Nhãn: {{ ! $item->require_label_printing ? 'Không yêu cầu' : "{$printedCopies}/{$item->required_label_count} in · {$deliveredCopies}/{$item->required_label_count} đã giao" }}</div>
                                @endforeach
                                @if($canConfirmPacking && $canPackDltOrder)
                                    <form method="POST" action="{{ route('production.sales-orders.packing.confirm', $order) }}" data-confirm="{{ 'Xác nhận đã đóng gói đơn DLT '.$order->order_code.' và chuyển đơn cho Kế hoạch phân bổ xe?' }}">
                                        @csrf
                                        <button class="bg-emerald-700 px-3 py-1 font-bold text-white">Xác nhận đóng gói đơn DLT</button>
                                    </form>
                                @else
                                    <span class="text-amber-700">Chờ Kho xuất đủ nguyên liệu và bàn giao đủ nhãn (nếu có).</span>
                                @endif
                            </div>
                        @else
                        @if($canConfirmPacking)
                            <form method="POST" action="{{ route('production.sales-orders.packing.confirm', $order) }}" data-confirm="{{ 'Xác nhận số lượng đã đóng theo đơn '.$order->order_code.' và chuyển đơn cho Kế hoạch phân bổ xe?' }}">
                                @csrf
                        @endif
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[800px] border-collapse text-left text-xs">
                                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-600">
                                        <tr>
                                            <th class="p-2">Sản phẩm</th>
                                            <th class="p-2">Lô đã phân bổ</th>
                                            <th class="p-2 text-right">Theo đơn</th>
                                            <th class="p-2 text-right">Đã giao</th>
                                            <th class="p-2 text-right">Còn có thể đóng</th>
                                            <th class="w-40 p-2">Đóng đợt này</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200">
                                        @foreach($order->items as $item)
                                            @php
                                                $reserved = $item->lotAllocations->where('status', 'reserved');
                                                $availableReserved = $reserved->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity));
                                                $remainingOrderQuantity = max(0, (float) $item->quantity - (float) $item->actual_quantity);
                                                $availableToPack = min($availableReserved, $remainingOrderQuantity);
                                            @endphp
                                            <tr>
                                                <td class="p-2 font-semibold">{{ $item->product->name ?? '---' }}<span class="block font-mono text-[10px] font-normal text-slate-500">{{ $item->product->sku ?? '---' }} · {{ $item->product->unit ?? '' }}</span></td>
                                                <td class="p-2">
                                                    @forelse($reserved as $allocation)
                                                        @if($allocation->supplierBatch)
                                                            <span class="block font-mono">NCC {{ $allocation->supplierBatch->batch_number }} · {{ \App\Support\QuantityFormatter::format(max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity)) }}</span>
                                                        @elseif($allocation->finishedBatch)
                                                            <span class="block font-mono">Nội bộ {{ $allocation->finishedBatch->batch_number }} · {{ \App\Support\QuantityFormatter::format(max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity)) }}</span>
                                                        @endif
                                                    @empty
                                                        <span class="text-rose-600">Chưa có lô được phân bổ</span>
                                                    @endforelse
                                                </td>
                                                <td class="p-2 text-right font-mono">{{ \App\Support\QuantityFormatter::format($item->quantity) }}</td>
                                                <td class="p-2 text-right font-mono">{{ \App\Support\QuantityFormatter::format($item->actual_quantity) }}</td>
                                                <td class="p-2 text-right font-mono font-semibold text-emerald-700">{{ \App\Support\QuantityFormatter::format($availableToPack) }}</td>
                                                <td class="p-2">
                                                    @if($canConfirmPacking)
                                                    <input type="number" name="items[{{ $item->id }}]" value="{{ old('items.'.$item->id, $availableToPack) }}" min="0" max="{{ number_format($availableToPack, 4, '.', '') }}" step="0.0001" required class="w-full border-slate-300 text-right font-mono text-xs" aria-label="Số lượng đóng đợt này {{ $item->product->name ?? '' }}">
                                                    @else
                                                    <span class="text-slate-600">{{ \App\Support\QuantityFormatter::format($availableToPack) }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 p-3">
                                <span class="text-[11px] text-slate-600">Có thể đóng một phần. Phần chưa đóng tiếp tục chờ ở đơn và không bị trừ tồn.</span>
                                @if($canConfirmPacking)
                                <button class="bg-emerald-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-emerald-800">Xác nhận đóng hàng theo đơn</button>
                                @else
                                <span class="text-[11px] text-blue-800">Chỉ bộ phận Sản xuất mới có thể xác nhận đóng hàng.</span>
                                @endif
                            </div>
                        @if($canConfirmPacking)
                            </form>
                        @endif
                        @endif
                    </section>
                @empty
                    <div class="border border-slate-300 bg-white p-8 text-center text-xs text-slate-500">Không có đơn bán nào chờ Sản xuất đóng hàng.</div>
                @endforelse
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-per-page-select />
                {{ $orders->links() }}
            </div>
        </div>
    </div>
</x-app-layout>

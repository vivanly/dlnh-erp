<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">Xác nhận giao hàng &amp; theo dõi đơn</h2>
            <span class="px-2.5 py-1 bg-slate-100 text-slate-700 border border-slate-300 text-xs font-semibold">Kinh doanh / Thầu</span>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-2">
            @if(session('success'))<div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-emerald-900 text-xs">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-rose-900 text-xs">{{ session('error') }}</div>@endif
            @if($errors->any())
                <div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-rose-900 text-xs">
                    <ul class="list-disc pl-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="flex flex-wrap gap-1">
                @foreach(['pending' => 'Chờ xác nhận giao thành công', 'tracking' => 'Đang theo dõi', 'locked' => 'Đã khóa'] as $key => $label)
                    <a href="{{ route('delivery-tracking.index', ['stage' => $key]) }}" class="px-3 py-1.5 text-xs font-bold uppercase {{ $stage === $key ? 'bg-slate-800 text-white' : 'bg-slate-200 text-slate-700 hover:bg-slate-300' }}">{{ $label }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('delivery-tracking.index') }}" class="bg-white border border-slate-300 p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <input type="hidden" name="stage" value="{{ $stage }}">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã đơn hoặc khách hàng..." class="w-full sm:max-w-md text-xs border-slate-300 rounded-none py-1.5">
                <button type="submit" class="px-3 py-1.5 bg-slate-800 text-white text-xs font-bold uppercase hover:bg-slate-700">Tìm kiếm</button>
            </form>

            <div class="bg-white border border-slate-300 overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-200/80 border-b border-slate-300 text-[10px] uppercase text-slate-700">
                            <th class="p-2.5 border-r">Mã đơn</th>
                            <th class="p-2.5 border-r">Khách hàng</th>
                            <th class="p-2.5 border-r">Xuất kho / Xe giao</th>
                            <th class="p-2.5 border-r">Xác nhận giao</th>
                            <th class="p-2.5 border-r">Đang ở bước</th>
                            <th class="p-2.5 text-center">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($orders as $order)
                            @php
                                $pendingShortages = $order->deliveryItemOutcomes->filter(fn ($outcome) => (float) $outcome->redelivery_quantity > (float) $outcome->redelivery_fulfilled_quantity + 0.0001);
                            @endphp
                            <tr class="align-top hover:bg-blue-50/30">
                                <td class="p-2.5 border-r font-mono font-bold text-blue-700">{{ $order->order_code }}</td>
                                <td class="p-2.5 border-r"><span class="font-semibold">{{ $order->customer->name ?? '---' }}</span><span class="block text-slate-500">{{ $order->province_city }}</span></td>
                                <td class="p-2.5 border-r">
                                    {{ $order->warehouse_confirmed_at?->format('d/m/Y H:i') ?? ($order->hasShippedQuantity() ? 'Đã xuất một phần' : '---') }}
                                    @foreach($order->deliveryAssignments->whereNotNull('shipped_at') as $assignment)
                                        <span class="block font-mono text-[11px] text-slate-600">{{ $assignment->vehicle_plate }} · {{ $assignment->driver_label }}</span>
                                    @endforeach
                                </td>
                                <td class="p-2.5 border-r">
                                    @if($order->delivery_confirmed_at)
                                        {{ $order->delivery_confirmed_at->format('d/m/Y H:i') }}<span class="block text-slate-500">{{ $order->deliveryConfirmedBy->name ?? '' }}</span>
                                    @else
                                        <span class="text-amber-700 font-semibold">Chưa xác nhận</span>
                                    @endif
                                    @if($order->delivery_issue_reported_at)
                                        <span class="mt-1 block text-rose-700">Hàng không đạt ({{ $order->delivery_issue_reported_at->format('d/m/Y') }}): {{ $order->delivery_issue_note }}</span>
                                    @endif
                                    @foreach($order->deliveryItemOutcomes as $outcome)
                                        @php
                                            $outcomeItem = $order->items->firstWhere('id', $outcome->order_item_id);
                                            $outcomeNote = preg_replace_callback('/^Redelivery (\d{4})-(\d{2})-(\d{2})/m', fn ($match) => 'Giao bù '.$match[3].'/'.$match[2].'/'.$match[1], (string) $outcome->note);
                                        @endphp
                                        <span class="mt-2 block border-t border-slate-200 pt-1 text-[10px]">
                                            <strong>{{ $outcomeItem?->rawMaterial?->name ?? $outcomeItem?->product?->name ?? 'Mặt hàng' }}</strong>:
                                            nhận đạt {{ \App\Support\QuantityFormatter::format($outcome->accepted_quantity) }} ·
                                            giao bù {{ \App\Support\QuantityFormatter::format($outcome->redelivery_fulfilled_quantity) }} / {{ \App\Support\QuantityFormatter::format($outcome->redelivery_quantity) }} ·
                                            đơn sau {{ \App\Support\QuantityFormatter::format($outcome->next_order_quantity) }}
                                            @if($outcomeNote)<span class="block text-slate-500">{{ $outcomeNote }}</span>@endif
                                        </span>
                                    @endforeach
                                    @foreach($order->returns as $customerReturn)
                                        @foreach($customerReturn->items as $returnItem)
                                            @php
                                                $returnStatusLabel = [
                                                    'pending_warehouse_receipt' => 'Chờ Kho tiếp nhận',
                                                    'pending_inspection' => 'Chờ QC kiểm tra',
                                                    'not_received' => 'Kho xác nhận không nhận được hàng',
                                                    'qc_passed_pending_restock' => 'QC Đạt · chờ Kho nhập lại',
                                                    'qc_failed_pending_disposal' => 'QC NG · chờ Kho lập phiếu hủy',
                                                    'restocked' => 'Đã nhập lại đúng lô',
                                                    'rework' => 'Đang tái sản xuất',
                                                    'rework_qc_passed_pending_packaging' => 'QC tái sản xuất Đạt · chờ đóng gói',
                                                    'rework_qc_failed_pending_plan' => 'QC tái sản xuất NG · chờ Kế hoạch',
                                                    'rework_packaged_pending_receipt' => 'Đã đóng gói · chờ Kho nhập lô',
                                                    'reworked_received' => 'Đã tái sản xuất, QC Đạt và Kho đã nhập',
                                                    'discarded' => 'Đã lập phiếu hủy',
                                                ][$returnItem->status] ?? 'Đang xử lý';
                                            @endphp
                                            <span class="mt-2 block border-t border-amber-200 pt-1 text-[10px] text-amber-900">
                                                <strong>Phiếu trả #{{ $customerReturn->id }}</strong> · {{ $returnItem->orderItem?->rawMaterial?->name ?? $returnItem->orderItem?->product?->name ?? 'Mặt hàng' }}
                                                · {{ ['quality_defect' => 'Lỗi chất lượng', 'damaged' => 'Hư hỏng', 'wrong_item' => 'Giao sai hàng', 'excess' => 'Giao thừa', 'customer_request' => 'Khách đổi/trả', 'other' => 'Khác'][$returnItem->return_type] ?? $returnItem->return_type }}
                                                · báo {{ \App\Support\QuantityFormatter::format($returnItem->reported_quantity) }} / Kho nhận {{ \App\Support\QuantityFormatter::format($returnItem->quantity) }}
                                                <span class="block text-slate-500">{{ $returnItem->return_reason }} · trạng thái {{ $returnStatusLabel }}</span>
                                            </span>
                                        @endforeach
                                    @endforeach
                                    @if($order->locked_at)
                                        <span class="mt-1 block font-semibold text-slate-700">Khóa {{ $order->locked_at->format('d/m/Y H:i') }} · {{ $order->lockedBy->name ?? '' }}</span>
                                    @endif
                                </td>
                                <td class="p-2.5 border-r">
                                    @if($order->locked_at)
                                        <span class="inline-block border border-emerald-300 bg-emerald-50 px-2 py-1 font-bold text-emerald-800">Hoàn tất · đã khóa</span>
                                    @elseif($pendingShortages->isNotEmpty())
                                        <span class="inline-block border border-amber-300 bg-amber-50 px-2 py-1 font-bold text-amber-900">Kho · chờ giao bù</span>
                                    @elseif($order->hasUnshippedQuantity())
                                        <span class="inline-block border border-amber-300 bg-amber-50 px-2 py-1 font-bold text-amber-900">Kho · còn hàng chờ xuất</span>
                                        @if($order->delivery_confirmed_at)<span class="mt-1 block text-[10px] text-slate-500">Kinh doanh đã xác nhận phần hàng đã gửi</span>@else<span class="mt-1 block text-[10px] text-slate-500">Kinh doanh chờ xác nhận phần hàng đã gửi</span>@endif
                                    @elseif($order->delivery_confirmed_at)
                                        <span class="inline-block border border-blue-300 bg-blue-50 px-2 py-1 font-bold text-blue-800">Kinh doanh · chờ khóa đơn</span>
                                    @else
                                        <span class="inline-block border border-blue-300 bg-blue-50 px-2 py-1 font-bold text-blue-800">Kinh doanh · chờ xác nhận giao</span>
                                    @endif
                                    @foreach($order->returns as $customerReturn)
                                        @if($customerReturn->status === 'pending_warehouse_receipt')
                                            <span class="mt-1 block text-[10px] font-semibold text-amber-800">Kho · tiếp nhận hàng trả #{{ $customerReturn->id }}</span>
                                        @elseif($customerReturn->items->contains(fn ($returnItem) => $returnItem->status === 'pending_inspection'))
                                            <span class="mt-1 block text-[10px] font-semibold text-amber-800">QC · kiểm tra hàng trả #{{ $customerReturn->id }}</span>
                                        @endif
                                    @endforeach
                                </td>
                                <td class="p-2.5 text-center">
                                    @if(! $canManage)
                                        <span class="text-slate-400">Chỉ xem</span>
                                    @elseif(! $order->delivery_confirmed_at)
                                        <div class="flex min-w-[280px] flex-col gap-2">
                                            <form method="POST" action="{{ route('delivery-tracking.confirm', $order) }}" data-confirm="{{ 'Xác nhận khách đã nhận đủ tất cả mặt hàng?' }}">
                                                @csrf
                                                <button class="w-full px-3 py-1.5 bg-emerald-600 text-white text-[10px] font-bold uppercase hover:bg-emerald-700">Giao đủ · xác nhận nhanh</button>
                                            </form>
                                            <details class="border border-slate-300 text-left">
                                                <summary class="cursor-pointer bg-slate-100 px-2 py-1.5 text-[10px] font-bold uppercase text-slate-700">Ghi nhận theo mặt hàng</summary>
                                                <form method="POST" action="{{ route('delivery-tracking.confirm-items', $order) }}" class="space-y-2 p-2">
                                                    @csrf
                                                    <p class="text-[10px] text-slate-500">Mỗi dòng chia đủ số đã xuất vào số khách nhận, số còn thiếu cần giao bù và số chuyển sang đơn sau. Hàng khách trả ghi bằng phiếu trả riêng bên dưới.</p>
                                                    @foreach($order->items as $item)
                                                        @php
                                                            $shipped = (float) $item->actual_quantity;
                                                        @endphp
                                                        <fieldset class="border border-slate-200 p-2">
                                                            <legend class="px-1 text-[10px] font-bold">{{ $item->rawMaterial?->name ?? $item->product?->name ?? $item->product_name ?? 'Mặt hàng' }} · Đã xuất {{ \App\Support\QuantityFormatter::format($shipped) }} {{ $item->unit ?? $item->product?->unit ?? $item->rawMaterial?->unit }}</legend>
                                                            <div class="grid grid-cols-2 gap-1 text-[9px]">
                                                                @foreach([
                                                                    'accepted_quantity' => 'Khách nhận đạt',
                                                                    'redelivery_quantity' => 'Còn thiếu · giao bù',
                                                                    'next_order_quantity' => 'Chuyển đơn sau',
                                                                ] as $field => $label)
                                                                    <label>{{ $label }}
                                                                        <input type="number" name="items[{{ $item->id }}][{{ $field }}]" min="0" max="{{ $shipped }}" step="0.0001" value="{{ $field === 'accepted_quantity' ? $shipped : 0 }}" required class="mt-0.5 w-full border-slate-300 px-1 py-1 text-right font-mono text-[10px]">
                                                                    </label>
                                                                @endforeach
                                                            </div>
                                                            <label class="mt-1 block text-[9px]">Ghi chú<input name="items[{{ $item->id }}][note]" maxlength="500" class="mt-0.5 w-full border-slate-300 px-1 py-1 text-[10px]"></label>
                                                        </fieldset>
                                                    @endforeach
                                                    <button class="w-full bg-blue-700 px-2 py-1.5 text-[10px] font-bold uppercase text-white hover:bg-blue-800">Lưu kết quả giao</button>
                                                </form>
                                            </details>
                                        </div>
                                    @elseif(! $order->locked_at && $pendingShortages->isNotEmpty())
                                        <form method="POST" action="{{ route('delivery-tracking.confirm-redelivery', $order) }}" class="min-w-[260px] space-y-2 border border-amber-300 bg-amber-50 p-2 text-left">
                                            @csrf
                                            <p class="text-[10px] font-semibold text-amber-900">Đơn còn thiếu hàng, chưa thể khóa. Xác nhận số lượng giao bù lần này:</p>
                                            @foreach($pendingShortages as $outcome)
                                                @php
                                                    $outcomeItem = $order->items->firstWhere('id', $outcome->order_item_id);
                                                    $shortageRemaining = (float) $outcome->redelivery_quantity - (float) $outcome->redelivery_fulfilled_quantity;
                                                @endphp
                                                <label class="block text-[10px] text-slate-700">{{ $outcomeItem?->rawMaterial?->name ?? $outcomeItem?->product?->name ?? 'Mặt hàng' }} · còn {{ \App\Support\QuantityFormatter::format($shortageRemaining) }}
                                                    <input type="hidden" name="items[{{ $outcome->id }}][id]" value="{{ $outcome->id }}">
                                                    <input type="number" name="items[{{ $outcome->id }}][quantity]" min="0" max="{{ $shortageRemaining }}" step="0.0001" value="{{ $shortageRemaining }}" required class="mt-0.5 w-full border-slate-300 px-1 py-1 text-right font-mono text-[10px]">
                                                </label>
                                            @endforeach
                                            <label class="block text-[10px]">Ghi chú giao bù<input name="note" required maxlength="500" class="mt-0.5 w-full border-slate-300 px-1 py-1 text-[10px]"></label>
                                            <button class="w-full bg-amber-700 px-2 py-1.5 text-[10px] font-bold uppercase text-white hover:bg-amber-800">Xác nhận giao bù</button>
                                        </form>
                                    @elseif(! $order->locked_at)
                                        <div class="flex flex-col items-stretch gap-2 min-w-[260px]">
                                            <form method="POST" action="{{ route('delivery-tracking.lock', $order) }}" data-confirm="{{ 'Khóa đơn bán đã giao? Hàng khách trả vẫn được lập phiếu riêng để chuyển Kho tiếp nhận.' }}">
                                                @csrf
                                                <button class="w-full px-3 py-1.5 bg-slate-800 text-white text-[10px] font-bold uppercase hover:bg-slate-700">Khóa đơn đã giao</button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-slate-400">Đã khóa</span>
                                    @endif
                                    @if($canManage && ! $order->locked_at && $order->hasShippedQuantity())
                                        <details class="mt-2 min-w-[300px] border border-amber-300 text-left">
                                            <summary class="cursor-pointer bg-amber-50 px-2 py-1.5 text-[10px] font-bold uppercase text-amber-900">Ghi nhận hàng khách trả</summary>
                                            <form method="POST" action="{{ route('delivery-tracking.customer-returns.report', $order) }}" class="space-y-2 p-2">
                                                @csrf
                                                <p class="text-[10px] text-slate-600">Kinh doanh ghi số lượng, loại trả và lý do. Sau khi lưu, phiếu chuyển Kho xác nhận thực nhận.</p>
                                                @foreach($order->items as $item)
                                                    @foreach($item->lotAllocations->where('shipped_quantity', '>', 0) as $allocation)
                                                        @if($allocation->returnable_quantity > 0)
                                                            @php
                                                                $returnBatch = $allocation->finishedBatch ?? $allocation->supplierBatch;
                                                                $returnKey = (string) $allocation->id;
                                                            @endphp
                                                            <fieldset class="border border-slate-200 p-2">
                                                                <legend class="px-1 text-[10px] font-bold">{{ $item->product?->name ?? 'Sản phẩm' }} · lô {{ $returnBatch->batch_number ?? '---' }} · còn {{ \App\Support\QuantityFormatter::format($allocation->returnable_quantity) }}</legend>
                                                                @include('delivery.partials.customer-return-fields', ['sourceKey' => $returnKey, 'maxQuantity' => $allocation->returnable_quantity])
                                                            </fieldset>
                                                        @endif
                                                    @endforeach
                                                    @foreach($item->returnable_raw_lots ?? [] as $rawLot)
                                                        <fieldset class="border border-slate-200 p-2">
                                                            <legend class="px-1 text-[10px] font-bold">{{ $item->rawMaterial?->name ?? 'Dược liệu thô' }} · DLT lô {{ $rawLot->batch !== '' ? $rawLot->batch : 'không số lô' }} · còn {{ \App\Support\QuantityFormatter::format($rawLot->returnable_quantity) }}</legend>
                                                            @php
                                                                $returnKey = 'dlt_'.$item->id.'_'.bin2hex($rawLot->batch);
                                                            @endphp
                                                            @include('delivery.partials.customer-return-fields', ['sourceKey' => $returnKey, 'maxQuantity' => $rawLot->returnable_quantity])
                                                        </fieldset>
                                                    @endforeach
                                                @endforeach
                                                <button class="w-full bg-amber-700 px-2 py-1.5 text-[10px] font-bold uppercase text-white">Chuyển phiếu trả sang Kho</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-8 text-center text-slate-500">Không có đơn nào ở mục này.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-3 bg-slate-50 border border-slate-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <x-per-page-select />
                @if($orders->hasPages()){{ $orders->links() }}@endif
            </div>
        </div>
    </div>
</x-app-layout>

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">Xuất dược liệu thô cho đơn hàng</h2>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-2 bg-emerald-50 border border-emerald-300 text-emerald-700 text-xs font-semibold">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-2 bg-rose-50 border border-rose-300 text-rose-700 text-xs font-semibold">{{ session('error') }}</div>@endif
            <p class="text-xs text-slate-500">Kho chỉ xuất dược liệu theo lô; sau đó Sản xuất xác nhận đóng gói. Tồn được kiểm tra và trừ khi xác nhận gửi.</p>

            @forelse($orders as $order)
                @if($order->isMixOrder())
                    @foreach($order->items as $item)
                        @php($enough = round((float) $item->stock_balance - (float) $item->quantity, 4) >= 0)
                        <form method="POST" action="{{ route('warehouse.material-issues.issue', $order) }}" class="bg-white border border-slate-300">
                            @csrf
                            <input type="hidden" name="item_id" value="{{ $item->id }}">
                            <div class="p-3 bg-slate-100 border-b border-slate-300 flex items-center justify-between text-xs">
                                <div><span class="font-mono font-bold text-blue-700">{{ $order->order_code }}</span> · {{ $order->customer->name ?? '---' }} · {{ $item->rawMaterial->name ?? '---' }}</div>
                                @if($canManageWarehouse)
                                    <button class="px-3 py-1.5 text-white text-xs font-bold uppercase {{ $enough ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-400 cursor-not-allowed' }}" @disabled(!$enough)>Xuất nguyên liệu</button>
                                @endif
                            </div>
                            <div class="p-3 text-xs">
                                <div class="mb-2">Cần: {{ \App\Support\QuantityFormatter::format($item->quantity) }} {{ $item->rawMaterial->unit ?? '' }} · Tồn khả dụng: {{ \App\Support\QuantityFormatter::format($item->stock_balance) }}</div>
                                @if($item->require_label_printing)
                                    <label class="mb-2 flex items-center gap-2">Số nhãn cần in (có thể khai báo sau)
                                        <input type="number" name="required_label_count" min="1" max="100000" value="{{ old('required_label_count', $item->required_label_count) }}" class="w-24 text-right border-slate-300 py-1 font-mono">
                                    </label>
                                @endif
                                @foreach($item->lots as $lot)
                                    <div class="flex items-center gap-2 mb-1">
                                        <span class="font-mono w-48">{{ $lot->batch ?: '(không số lô)' }} · tồn {{ \App\Support\QuantityFormatter::format($lot->balance) }}@if($lot->exp_date) · HSD {{ \Illuminate\Support\Carbon::parse($lot->exp_date)->format('d/m/Y') }}@endif</span>
                                        <input type="hidden" name="lots[{{ $item->id }}][{{ $loop->index }}][batch]" value="{{ $lot->batch }}">
                                        <input type="number" step="0.0001" min="0" max="{{ $lot->balance }}" name="lots[{{ $item->id }}][{{ $loop->index }}][quantity]" value="{{ $lot->suggested }}" class="w-28 text-xs text-right border-slate-300 py-1 font-mono">
                                    </div>
                                @endforeach
                            </div>
                        </form>
                    @endforeach
                @else
                @php($enough = $order->items->every(fn ($i) => round((float) $i->stock_balance - (float) $i->quantity, 4) >= 0))
                <form id="issue-form-{{ $order->id }}" method="POST" action="{{ route('warehouse.material-issues.issue', $order) }}" data-confirm="{{ 'Xác nhận xuất dược liệu theo các lô đã chọn? Sản xuất sẽ xác nhận đóng gói sau.' }}">@csrf</form>
                <div class="bg-white border border-slate-300">
                    <div class="p-3 bg-slate-100 border-b border-slate-300 flex items-center justify-between text-xs">
                        <div><span class="font-mono font-bold text-blue-700">{{ $order->order_code }}</span> · {{ $order->customer->name ?? '---' }} · giao dự kiến {{ optional($order->delivery_date)->format('d/m/Y') }}</div>
                        @if($canManageWarehouse)
                            <button form="issue-form-{{ $order->id }}" class="px-3 py-1.5 text-white text-xs font-bold uppercase {{ $enough ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-400 cursor-not-allowed' }}" @disabled(!$enough)>Xác nhận xuất DLT</button>
                        @endif
                    </div>
                    <table class="w-full text-left border-collapse text-xs">
                        <thead><tr class="bg-slate-200/80 font-bold uppercase text-[11px] text-slate-700 border-b border-slate-300">
                            <th class="p-2 border-r">Dược liệu thô</th><th class="p-2 border-r text-right">Cần xuất</th><th class="p-2 border-r text-right">Tồn có thể xuất</th><th class="p-2">Chọn lô NCC xuất / số nhãn cần</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($order->items as $item)
                                <tr>
                                    <td class="p-2 border-r">{{ $item->rawMaterial->name ?? '---' }} <span class="font-mono text-slate-500">({{ $item->rawMaterial->sku ?? '' }})</span></td>
                                    <td class="p-2 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($item->quantity) }} {{ $item->rawMaterial->unit ?? '' }}</td>
                                    <td class="p-2 text-right font-mono font-bold {{ round($item->stock_balance - (float) $item->quantity, 4) >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ \App\Support\QuantityFormatter::format($item->stock_balance) }}</td>
                                    <td class="p-2">
                                        @if($order->require_label_printing)
                                            <label class="mb-2 flex items-center gap-2 text-[11px]">Tem cần in
                                                <input form="issue-form-{{ $order->id }}" type="number" min="1" max="100000" name="required_label_counts[{{ $item->id }}]" value="{{ old('required_label_counts.'.$item->id, $item->required_label_count) }}" class="w-24 text-right border-slate-300 py-1 font-mono">
                                            </label>
                                        @endif
                                        @foreach($item->lots as $lot)
                                            <div class="flex items-center gap-2 mb-1">
                                                <span class="font-mono w-48">{{ $lot->batch ?: '(không số lô)' }} · tồn {{ \App\Support\QuantityFormatter::format($lot->balance) }}@if($lot->exp_date) · HSD {{ \Illuminate\Support\Carbon::parse($lot->exp_date)->format('d/m/Y') }}@endif</span>
                                                <input form="issue-form-{{ $order->id }}" type="hidden" name="lots[{{ $item->id }}][{{ $loop->index }}][batch]" value="{{ $lot->batch }}">
                                                <input form="issue-form-{{ $order->id }}" type="number" step="0.0001" min="0" max="{{ $lot->balance }}" name="lots[{{ $item->id }}][{{ $loop->index }}][quantity]" value="{{ $lot->suggested }}" class="w-28 text-xs text-right border-slate-300 py-1 font-mono">
                                            </div>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            @empty
                <div class="bg-white border border-slate-300 p-6 text-center text-xs text-slate-500">Không có dược liệu thô nào chờ xuất kho.</div>
            @endforelse

            {{ $orders->links() }}
        </div>
    </div>
</x-app-layout>

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">{{ $isPackedForShipment ? 'Xác nhận gửi hàng' : ($order->order_type === 'DLT' ? 'Kho đóng hàng DLT' : 'Chờ Sản xuất đóng hàng') }}</h2>
                <p class="mt-1 text-xs text-slate-500">Đơn {{ $order->order_code }} · {{ $order->customer->name ?? '---' }}</p>
            </div>
            <a href="{{ route('warehouse.sales-orders') }}" class="px-3 py-1.5 bg-slate-200 text-slate-700 text-xs font-bold uppercase hover:bg-slate-300">Quay lại</a>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if($errors->any())
                <div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-rose-900 text-xs">
                    <ul class="list-disc pl-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            @if($reservationWarnings->isNotEmpty())
                <div class="p-3 bg-amber-50 border-l-4 border-amber-500 text-amber-900 text-xs" role="alert">
                    <p class="font-bold">Cảnh báo: đơn có lô đã điều chỉnh hao hụt và không đủ tồn cho toàn bộ lượng đang giữ.</p>
                    @foreach($reservationWarnings as $warning)
                        <p>{{ $warning['product_name'] }} · Lô {{ $warning['batch_number'] }} · thiếu tổng cộng {{ \App\Support\QuantityFormatter::format($warning['shortage']) }} {{ $warning['unit'] }}.</p>
                    @endforeach
                    <p>Kiểm tra các đơn cùng giữ lô trước khi đóng hoặc gửi hàng.</p>
                </div>
            @endif

            <div class="bg-white border border-slate-300 p-3 grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                <div><span class="block text-[10px] uppercase text-slate-500">Ngày đặt</span>{{ $order->order_date ? date('d/m/Y', strtotime($order->order_date)) : '---' }}</div>
                <div><span class="block text-[10px] uppercase text-slate-500">Hẹn giao</span>{{ $order->delivery_date ? date('d/m/Y', strtotime($order->delivery_date)) : '---' }}</div>
                <div><span class="block text-[10px] uppercase text-slate-500">Địa chỉ</span>{{ $order->province_city ?: '---' }}</div>
                <div><span class="block text-[10px] uppercase text-slate-500">Ghi chú</span>{{ $order->notes ?: '---' }}</div>
            </div>

            <div class="bg-white border border-slate-300 p-3 text-xs">
                <span class="block text-[10px] uppercase text-slate-500">Xe giao hàng do Kế hoạch phân bổ</span>
                @if($openAssignment)
                    <strong class="font-mono">{{ $openAssignment->vehicle_plate }}</strong>
                    · Lái xe: {{ $openAssignment->driver_label }}{{ $openAssignment->driver_phone ? ' · '.$openAssignment->driver_phone : '' }}
                    · Ngày giao: {{ $openAssignment->scheduled_date->format('d/m/Y') }}
                @else
                    <span class="font-semibold text-rose-700">{{ $isPackedForShipment ? 'Chưa phân bổ xe sau lần đóng hàng này' : ($order->order_type === 'DLT' ? 'Kế hoạch điều xe sau khi Kho đóng hàng DLT' : 'Kế hoạch điều xe sau khi Sản xuất xác nhận đóng hàng') }}</span>
                @endif
            </div>

            @if($isPackedForShipment)
                <div class="bg-white border border-slate-300">
                    <div class="p-3 bg-slate-100 border-b border-slate-300">
                        <h3 class="text-xs font-bold uppercase text-slate-700">Hàng đã đóng, chờ xác nhận gửi</h3>
                    </div>
                    @if($shipmentBlockers)
                        <div class="m-3 p-3 bg-amber-50 border-l-4 border-amber-500 text-amber-900 text-xs" role="alert">
                            <p class="font-bold">Chưa thể xác nhận gửi hàng. Vui lòng xử lý các điều kiện sau:</p>
                            <ul class="mt-1 list-disc pl-4">
                                @foreach($shipmentBlockers as $blocker)
                                    <li>{{ $blocker }}</li>
                                @endforeach
                            </ul>
                            <p class="mt-1">Sau khi xử lý xong các điều kiện trên, tải lại trang để xác nhận gửi.</p>
                        </div>
                    @endif
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead><tr class="bg-slate-200/80 border-b border-slate-300 text-[10px] uppercase text-slate-700"><th class="p-2.5">Sản phẩm</th><th class="p-2.5 text-right">Số lượng đã đóng</th></tr></thead>
                            <tbody class="divide-y divide-slate-200">
                                @foreach($order->items as $item)
                                    <tr>
                                        <td class="p-2.5">
                                            {{ $item->catalog_item->name ?? 'Sản phẩm' }}
                                            @if($order->order_type === 'DLT')
                                                @foreach($item->raw_material_packed_lots ?? [] as $lot)
                                                    <span class="block text-slate-500">Lô {{ $lot['batch'] ?: '---' }} · {{ \App\Support\QuantityFormatter::format($lot['quantity']) }}</span>
                                                @endforeach
                                            @endif
                                        </td>
                                        <td class="p-2.5 text-right font-mono">{{ \App\Support\QuantityFormatter::format($item->packed_quantity) }} {{ $item->catalog_item->unit ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($canManageWarehouse)
                    @if($order->order_type === 'DLT')
                    <form method="POST" action="{{ route('warehouse.material-issues.reopen-packing', $order) }}" class="px-3 pt-3" data-confirm="Mở lại đơn để chọn lô và đóng hàng?">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 border border-slate-300 text-xs font-bold">Đóng lại hàng</button>
                    </form>
                    @endif
                    <form method="POST" action="{{ route('warehouse.sales-orders.ship', $order) }}" class="p-3 border-t border-slate-200 flex justify-end">
                        @csrf
                        <button type="submit" @disabled($shipmentBlockers) class="px-4 py-2 bg-emerald-600 text-white text-xs font-bold uppercase hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-slate-400" data-confirm="{{ 'Xác nhận đơn hàng đã gửi đi? Hệ thống sẽ trừ tồn kho.' }}">Xác nhận đã gửi hàng</button>
                    </form>
                    @endif
                </div>
            @elseif($order->order_type !== 'DLT')
                <div class="border border-blue-200 bg-blue-50 p-4 text-xs text-blue-900">
                    <p class="font-bold">Đơn hàng đang chờ Sản xuất đóng hàng theo đơn.</p>
                    <p class="mt-1">Sau khi Sản xuất xác nhận số lượng đóng, Kế hoạch sẽ phân bổ xe. Kho quay lại đây để xác nhận đã gửi và ghi nhận xuất kho.</p>
                </div>
            @else
                <div class="border border-slate-300 bg-white p-3 text-xs text-slate-600">
                    Đơn dược liệu thô được đóng theo lô nguyên liệu tại
                    <a href="{{ route('warehouse.material-issues') }}" class="font-semibold text-blue-700 underline">Kho → Đóng hàng DLT</a>.
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
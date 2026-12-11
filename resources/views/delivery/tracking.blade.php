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
                            <th class="p-2.5 text-center">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($orders as $order)
                            <tr class="align-top hover:bg-blue-50/30">
                                <td class="p-2.5 border-r font-mono font-bold text-blue-700">{{ $order->order_code }}</td>
                                <td class="p-2.5 border-r"><span class="font-semibold">{{ $order->customer->name ?? '---' }}</span><span class="block text-slate-500">{{ $order->province_city }}</span></td>
                                <td class="p-2.5 border-r">
                                    {{ $order->warehouse_confirmed_at?->format('d/m/Y H:i') ?? '---' }}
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
                                    @if($order->locked_at)
                                        <span class="mt-1 block font-semibold text-slate-700">Khóa {{ $order->locked_at->format('d/m/Y H:i') }} · {{ $order->lockedBy->name ?? '' }}</span>
                                    @endif
                                </td>
                                <td class="p-2.5 text-center">
                                    @if(! $canManage)
                                        <span class="text-slate-400">Chỉ xem</span>
                                    @elseif(! $order->delivery_confirmed_at)
                                        <form method="POST" action="{{ route('delivery-tracking.confirm', $order) }}" onsubmit="return confirm('Xác nhận khách đã nhận hàng, giao thành công?');">
                                            @csrf
                                            <button class="px-3 py-1.5 bg-emerald-600 text-white text-[10px] font-bold uppercase hover:bg-emerald-700">Giao thành công</button>
                                        </form>
                                    @elseif(! $order->locked_at)
                                        <div class="flex flex-col items-stretch gap-2 min-w-[260px]">
                                            <form method="POST" action="{{ route('delivery-tracking.lock', $order) }}" onsubmit="return confirm('Đơn đạt, khóa đơn? Sau khi khóa Kho không nhận hàng trả cho đơn này.');">
                                                @csrf
                                                <button class="w-full px-3 py-1.5 bg-slate-800 text-white text-[10px] font-bold uppercase hover:bg-slate-700">Đạt · Khóa đơn</button>
                                            </form>
                                            <form method="POST" action="{{ route('delivery-tracking.issue', $order) }}" class="flex gap-1">
                                                @csrf
                                                <input name="issue_note" required maxlength="1000" placeholder="Lý do hàng không đạt" class="min-w-0 flex-1 text-xs border-slate-300 rounded-none">
                                                <button class="px-2 py-1.5 bg-rose-600 text-white text-[10px] font-bold uppercase hover:bg-rose-700">NG</button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-slate-400">Đã khóa</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">Không có đơn nào ở mục này.</td></tr>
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

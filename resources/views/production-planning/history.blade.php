@php
    $monthlyStatuses = ['draft' => 'Nháp', 'pending_approval' => 'Chờ Ban Giám Đốc duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Cần chỉnh sửa'];
    $makeupStatuses = ['pending_approval' => 'Chờ duyệt kế hoạch bù', 'approved' => 'Đang sản xuất / chờ Kho', 'completed' => 'Hoàn tất', 'rejected' => 'Cần chỉnh sửa'];
    $allStatuses = ['draft' => 'Nháp', 'pending_approval' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'completed' => 'Hoàn tất', 'rejected' => 'Cần chỉnh sửa'];
@endphp
<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Lịch sử kế hoạch</h2>
            <p class="mt-1 text-xs text-slate-500">Tra cứu kế hoạch sản xuất bù và kế hoạch tháng.</p>
        </div>
    </x-slot>
    <div class="py-2">
        <div class="max-w-none space-y-3 px-2">
            <form method="GET" class="flex flex-wrap items-end gap-3 border border-slate-300 bg-white p-3 text-xs">
                <label class="font-semibold text-slate-700">Loại kế hoạch
                    <select name="plan_type" class="mt-1 block border-slate-300 text-xs">
                        <option value="">Tất cả</option>
                        <option value="makeup" @selected($planType === 'makeup')>Kế hoạch sản xuất bù</option>
                        <option value="monthly" @selected($planType === 'monthly')>Kế hoạch sản xuất tháng</option>
                    </select>
                </label>
                <label class="font-semibold text-slate-700">Tháng<input type="month" name="month" value="{{ $month }}" class="mt-1 block border-slate-300 text-xs"></label>
                <label class="font-semibold text-slate-700">Trạng thái
                    <select name="status" class="mt-1 block border-slate-300 text-xs">
                        <option value="">Tất cả</option>
                        @foreach($allStatuses as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="bg-slate-800 px-4 py-2 font-bold uppercase text-white hover:bg-slate-700">Lọc</button>
                <a href="{{ route('production-planning.history') }}" class="border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">Xóa lọc</a>
            </form>

            @if($makeupPlans)
            <section class="overflow-x-auto border border-slate-300 bg-white">
                <h3 class="border-b border-slate-300 bg-slate-100 p-2.5 text-[10px] font-bold uppercase text-slate-600">Kế hoạch sản xuất bù</h3>
                <table class="w-full text-left text-xs">
                    <thead class="text-[10px] uppercase text-slate-600"><tr><th class="p-2.5">Ngày lập / mã</th><th class="p-2.5">Sản phẩm / sản lượng</th><th class="p-2.5">Đơn liên quan</th><th class="p-2.5">Trạng thái</th><th class="p-2.5">Lý do trả</th></tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($makeupPlans as $plan)
                            <tr class="align-top">
                                <td class="p-2.5"><span class="block">{{ $plan->created_at->format('d/m/Y') }}</span><strong class="font-mono">{{ $plan->plan_code }}</strong></td>
                                <td class="p-2.5">@foreach($plan->lines as $line)<div>{{ $line->product->name ?? '---' }} @if($line->ppcb)<span class="text-slate-500">[PPCB: {{ $line->ppcb->ma ?? $line->ppcb->ten_ppcb }}]</span>@endif · <span class="font-mono">{{ \App\Support\QuantityFormatter::format($line->planned_quantity) }} {{ $line->unit }}</span></div>@endforeach</td>
                                <td class="p-2.5">@foreach($plan->lines as $line)@foreach($line->demands as $demand)<span class="mr-1 inline-block font-mono">{{ $demand->orderItem->order->order_code ?? '---' }}</span>@endforeach @endforeach</td>
                                <td class="p-2.5">{{ $makeupStatuses[$plan->status] ?? $plan->status }}</td>
                                <td class="p-2.5 text-rose-700">{{ $plan->rejection_reason }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-slate-500">Không có kế hoạch sản xuất bù.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
            {{ $makeupPlans->links() }}
            @endif

            @if($monthlyPlans)
            <section class="overflow-x-auto border border-slate-300 bg-white">
                <h3 class="border-b border-slate-300 bg-slate-100 p-2.5 text-[10px] font-bold uppercase text-slate-600">Kế hoạch sản xuất tháng</h3>
                <table class="w-full text-left text-xs">
                    <thead class="text-[10px] uppercase text-slate-600"><tr><th class="p-2.5">Tháng</th><th class="p-2.5">Sản phẩm / sản lượng</th><th class="p-2.5">Trạng thái</th><th class="p-2.5">Lý do trả</th></tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($monthlyPlans as $plan)
                            <tr>
                                <td class="p-2.5 font-mono font-semibold">{{ $plan->plan_month->format('m/Y') }}</td>
                                <td class="p-2.5">@foreach($plan->lines as $line)<div>{{ $line->product->name ?? '---' }} @php($linePpcb = $line->ppcb ?? optional($line->product)->ppcb)@if($linePpcb)<span class="text-slate-500">[PPCB: {{ $linePpcb->ma ?? $linePpcb->ten_ppcb }}]</span>@endif · <span class="font-mono">{{ \App\Support\QuantityFormatter::format($line->planned_quantity) }} {{ $line->unit }}</span></div>@endforeach</td>
                                <td class="p-2.5">{{ $monthlyStatuses[$plan->status] ?? $plan->status }}</td>
                                <td class="p-2.5 text-rose-700">{{ $plan->rejection_reason }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-6 text-center text-slate-500">Không có kế hoạch tháng.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
            {{ $monthlyPlans->links() }}
            @endif
        </div>
    </div>
</x-app-layout>

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Duyệt kế hoạch sản xuất bù</h2>
                <p class="mt-1 text-xs text-slate-500">Kiểm tra tổng hợp sản phẩm, sản lượng và các đơn thiếu được ưu tiên theo hạn giao.</p>
            </div>
            <a href="{{ route('production-planning.index') }}" class="px-3 py-1.5 bg-slate-200 text-xs font-bold uppercase text-slate-700">Nhu cầu kế hoạch bù</a>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-xs text-rose-900">{{ session('error') }}</div>@endif

            @forelse($plans as $plan)
                <section class="border border-slate-300 bg-white">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 p-3">
                        <div><strong class="font-mono text-blue-700">{{ $plan->plan_code }}</strong><span class="ml-2 text-[10px] text-slate-500">Lập {{ $plan->created_at->format('d/m/Y H:i') }} bởi {{ $plan->creator->name ?? '---' }}</span></div>
                        @if($canApprovePlans)
                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('production-makeup-plans.approve', $plan) }}" class="director-approval-action" data-confirm="{{ 'Duyệt kế hoạch và tạo lệnh sản xuất cho từng sản phẩm?' }}">@csrf<button class="px-3 py-1.5 bg-emerald-600 text-[10px] font-bold uppercase text-white hover:bg-emerald-700">Duyệt / tạo lệnh</button></form>
                                <form method="POST" action="{{ route('production-makeup-plans.reject', $plan) }}" class="director-approval-action flex items-center gap-1">@csrf<input name="reason" required maxlength="1000" placeholder="Lý do trả" class="w-48 text-xs border-slate-300 rounded-none py-1"><button class="px-3 py-1.5 bg-rose-600 text-[10px] font-bold uppercase text-white hover:bg-rose-700">Trả sửa</button></form>
                            </div>
                        @endif
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead><tr class="border-b border-slate-200 text-[10px] uppercase text-slate-600"><th class="p-2.5">Sản phẩm</th><th class="p-2.5">PPCB</th><th class="p-2.5">Sản lượng kế hoạch</th><th class="p-2.5">Đơn thiếu / hạn giao / lượng gắn</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($plan->lines as $line)
                                    <tr class="align-top">
                                        <td class="p-2.5"><strong>{{ $line->product->name }}</strong><span class="block text-[10px] text-slate-500">{{ $line->product->sku }}</span></td>
                                        <td class="p-2.5">{{ $line->ppcb?->ten_ppcb ?? 'Theo PPCB mặc định của sản phẩm' }}</td>
                                        <td class="p-2.5 font-mono">{{ \App\Support\QuantityFormatter::format($line->planned_quantity) }} {{ $line->unit }}</td>
                                        <td class="p-2.5">
                                            @forelse($line->demands as $demand)
                                                <div>{{ $demand->orderItem->order->order_code ?? '---' }} · {{ $demand->orderItem->order->customer->name ?? '---' }} · giao {{ optional($demand->orderItem->order->delivery_date)->format('d/m/Y') }} · gắn {{ \App\Support\QuantityFormatter::format($demand->planned_quantity) }}</div>
                                            @empty
                                                <span class="text-slate-500">Sản xuất bổ sung, không gắn đơn; nhập kho dùng cho nhu cầu sau.</span>
                                            @endforelse
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <div class="border border-slate-300 bg-white p-8 text-center text-xs text-slate-500">Không có kế hoạch sản xuất bù chờ duyệt.</div>
            @endforelse

            @if($plans->hasPages())<div class="p-3 bg-slate-50 border border-slate-300">{{ $plans->links() }}</div>@endif
        </div>
    </div>
</x-app-layout>

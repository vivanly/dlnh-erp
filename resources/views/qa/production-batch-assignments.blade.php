<x-app-layout>
    <x-slot name="header">
        <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">QA · Gán số lô cho lệnh sản xuất</h2>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none space-y-3 px-2">
            @if(session('success'))
                <div class="border border-emerald-300 bg-emerald-50 p-3 text-xs font-semibold text-emerald-800" role="status">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="border border-rose-300 bg-rose-50 p-3 text-xs font-semibold text-rose-800" role="alert">{{ session('error') }}</div>
            @endif
            <p class="border border-blue-200 bg-blue-50 p-3 text-xs text-blue-900">Các lệnh đã duyệt, chưa gán lô và chưa xuất nguyên liệu. QA gán số lô trước khi Kho xuất nguyên liệu.</p>
            <form method="GET" action="{{ route('qa.production-batch-assignments.index') }}" class="flex gap-2 border border-slate-300 bg-white p-3">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm mã lệnh, sản phẩm hoặc đơn bán" class="w-full border-slate-300 py-1.5 text-xs sm:max-w-md">
                <button class="bg-slate-800 px-3 py-1.5 text-xs font-bold uppercase text-white hover:bg-slate-700">Tìm</button>
            </form>
            <div class="overflow-x-auto border border-slate-300 bg-white">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-300 bg-slate-100 text-slate-700">
                        <tr><th class="p-3">Lệnh sản xuất</th><th class="p-3">Nguồn</th><th class="p-3">Sản phẩm</th><th class="p-3 text-right">Kế hoạch</th><th class="p-3 text-right">Thao tác</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($productionOrders as $productionOrder)
                            <tr>
                                <td class="p-3 font-mono font-bold text-blue-700">{{ $productionOrder->production_code }}</td>
                                <td class="p-3">{{ $productionOrder->order?->order_code ?? ($productionOrder->makeupPlanLine?->plan?->plan_code ? 'Kế hoạch bù '.$productionOrder->makeupPlanLine->plan->plan_code : 'Kế hoạch tháng '.$productionOrder->monthlyPlanLine?->plan?->plan_month?->format('m/Y')) }}</td>
                                <td class="p-3">{{ $productionOrder->product->name }} <span class="font-mono text-blue-700">{{ $productionOrder->product->sku }}</span></td>
                                <td class="p-3 text-right font-mono">{{ \App\Support\QuantityFormatter::format($productionOrder->planned_quantity) }} {{ $productionOrder->unit }}</td>
                                <td class="p-3 text-right">
                                    @if($canManageLots)
                                        <button type="button" x-data="" x-on:click="$dispatch('open-modal', 'assign-production-batch-{{ $productionOrder->id }}')" class="bg-blue-700 px-3 py-2 font-bold text-white hover:bg-blue-800">Gán số lô</button>
                                    @else
                                        <a href="{{ route('qa.production-batch-assignments.show', $productionOrder) }}" class="bg-blue-700 px-3 py-2 font-bold text-white hover:bg-blue-800">Xem lệnh</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-slate-500">Không có lệnh chờ QA gán số lô.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($canManageLots)
                @foreach($productionOrders as $productionOrder)
                    @php
                        $defaultPpcbId = $productionOrder->orderItem?->ppcb_id
                            ?? $productionOrder->monthlyPlanLine?->ppcb_id
                            ?? $productionOrder->makeupPlanLine?->ppcb_id
                            ?? $productionOrder->product?->ppcb_id;
                        $defaultBatchNumber = $productionOrder->makeupPlanLine?->proposed_batch_number;
                        $defaultMfgDate = $productionOrder->makeupPlanLine?->proposed_mfg_date?->toDateString();
                        $defaultExpDate = $productionOrder->makeupPlanLine?->proposed_exp_date?->toDateString();
                    @endphp
                    <x-modal
                        name="assign-production-batch-{{ $productionOrder->id }}"
                        :show="old('production_order_id') == $productionOrder->id && ($errors->any() || session()->has('error'))"
                        maxWidth="lg"
                        focusable
                    >
                        <form method="POST" action="{{ route('production-orders.assign-batch-number', $productionOrder) }}" class="p-4">
                            @csrf
                            <input type="hidden" name="production_order_id" value="{{ $productionOrder->id }}">
                            <input type="hidden" name="return_to_queue" value="1">
                            <div class="mb-3 flex items-start justify-between gap-3 border-b border-slate-200 pb-2">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-800">Gán số lô · {{ $productionOrder->production_code }}</h3>
                                    <p class="mt-0.5 text-[11px] text-slate-500">{{ $productionOrder->product->name }} · {{ \App\Support\QuantityFormatter::format($productionOrder->planned_quantity) }} {{ $productionOrder->unit }}</p>
                                </div>
                                <button type="button" x-on:click="$dispatch('close')" class="border border-slate-300 px-2.5 py-1 text-xs text-slate-600 hover:bg-slate-50">Đóng</button>
                            </div>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <label for="batch-number-{{ $productionOrder->id }}" class="text-[11px] font-semibold text-slate-700 sm:col-span-2">Số lô sản xuất
                                    <input id="batch-number-{{ $productionOrder->id }}" name="batch_number" value="{{ old('batch_number', $defaultBatchNumber) }}" required maxlength="255" autocomplete="off" class="mt-1 block w-full border-slate-300 py-1.5 font-mono text-xs" placeholder="Xác nhận số lô sản xuất">
                                    @if($defaultBatchNumber)<span class="mt-1 block text-[10px] text-slate-500">Đề xuất từ kế hoạch bù; QA xác nhận hoặc chỉnh trước khi phát hành lô.</span>@endif
                                    @error('batch_number')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror
                                </label>
                                <label for="ppcb-id-{{ $productionOrder->id }}" class="text-[11px] font-semibold text-slate-700 sm:col-span-2">Phương pháp chế biến
                                    <select id="ppcb-id-{{ $productionOrder->id }}" name="ppcb_id" class="mt-1 block w-full border-slate-300 py-1.5 text-xs">
                                        <option value="">-- Chọn phương pháp --</option>
                                        @foreach($ppcbs as $ppcb)
                                            <option value="{{ $ppcb->id }}" @selected((string) old('ppcb_id', $defaultPpcbId) === (string) $ppcb->id)>{{ $ppcb->ma }} · {{ $ppcb->ten_ppcb }}</option>
                                        @endforeach
                                    </select>
                                    @error('ppcb_id')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror
                                </label>
                                <label for="mfg-date-{{ $productionOrder->id }}" class="text-[11px] font-semibold text-slate-700">Ngày sản xuất
                                    <input id="mfg-date-{{ $productionOrder->id }}" type="date" name="mfg_date" value="{{ old('mfg_date', $defaultMfgDate) }}" class="mt-1 block w-full border-slate-300 py-1.5 text-xs">
                                    @error('mfg_date')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror
                                </label>
                                <label for="exp-date-{{ $productionOrder->id }}" class="text-[11px] font-semibold text-slate-700">Hạn sử dụng
                                    <input id="exp-date-{{ $productionOrder->id }}" type="date" name="exp_date" value="{{ old('exp_date', $defaultExpDate) }}" class="mt-1 block w-full border-slate-300 py-1.5 text-xs">
                                    @error('exp_date')<span class="mt-1 block text-rose-700">{{ $message }}</span>@enderror
                                </label>
                            </div>
                            <div class="mt-4 flex justify-end gap-2 border-t border-slate-200 pt-3">
                                <button type="button" x-on:click="$dispatch('close')" class="border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Hủy</button>
                                <button type="submit" class="bg-blue-700 px-3 py-1.5 text-xs font-bold uppercase text-white hover:bg-blue-800">Gán số lô</button>
                            </div>
                        </form>
                    </x-modal>
                @endforeach
            @endif
            <div class="flex flex-wrap items-center justify-between gap-2 border border-slate-300 bg-slate-50 p-3"><x-per-page-select />{{ $productionOrders->links() }}</div>
        </div>
    </div>
</x-app-layout>

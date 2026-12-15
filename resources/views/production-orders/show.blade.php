<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Lệnh sản xuất <span class="font-mono text-blue-700">{{ $productionOrder->production_code }}</span></h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $productionOrder->product->name }} <span class="font-mono font-semibold text-blue-700">· Mã SP: {{ $productionOrder->product->sku ?: '---' }}</span>
                    @if($productionOrder->order)
                        · Đơn bán {{ $productionOrder->order->order_code }}
                    @elseif($productionOrder->makeupPlanLine?->plan)
                        · Kế hoạch bù {{ $productionOrder->makeupPlanLine->plan->plan_code }}
                    @elseif($productionOrder->monthlyPlanLine?->plan)
                        · Kế hoạch tháng {{ $productionOrder->monthlyPlanLine->plan->plan_month->format('m/Y') }}
                    @endif
                    · Sản lượng kế hoạch {{ number_format($productionOrder->planned_quantity, 4) }} {{ $productionOrder->unit }}
                </p>
            </div>
            <a href="{{ match ($workArea) {
                'qa' => route('qa.production-batch-assignments.index'),
                'warehouse' => route('warehouse.production-issues'),
                default => route('production-orders.index'),
            } }}" class="px-3 py-1.5 bg-slate-200 text-xs font-bold uppercase text-slate-700 hover:bg-slate-300">Quay lại</a>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-xs text-emerald-900">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-xs text-rose-900">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-xs text-rose-900"><ul class="list-disc pl-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

            <div class="border border-blue-200 bg-blue-50 p-3 text-xs text-blue-900">
                {{ match ($workArea) {
                    'qa' => 'QA · Gán số lô cho lệnh sản xuất',
                    'warehouse' => 'Kho · Xuất và xác nhận nguyên liệu sản xuất',
                    'production' => 'Sản xuất · Theo dõi lệnh và báo sản lượng',
                    default => 'Tổng quan lệnh sản xuất',
                } }}
            </div>
            <div class="border border-slate-300 bg-white p-3 text-xs text-slate-700">
                Trạng thái lệnh: <strong>{{ [
                    'pending_director_approval' => 'Chờ duyệt',
                    'released' => 'Đã duyệt · Chờ QA gán lô hoặc Kho xuất nguyên liệu',
                    'materials_issued' => 'Đã xuất nguyên liệu · Chờ Sản xuất bắt đầu',
                    'production_started' => 'Đang sản xuất',
                    'production_reported' => 'Đã báo sản lượng · Chờ Kho xác nhận',
                    'completed' => 'Hoàn thành',
                ][$productionOrder->status] ?? $productionOrder->status }}</strong>
            </div>

            <section class="border border-slate-300 bg-white">
                <div class="border-b border-slate-300 bg-slate-100 p-3">
                    <h3 class="text-xs font-bold uppercase text-slate-700">Lô thành phẩm</h3>
                    <p class="mt-1 text-[10px] text-slate-500">Mỗi lệnh sản xuất/mẻ gắn với một số lô đã được QA cấp trước khi xuất nguyên liệu. Lô chỉ được nhập kho sau khi mẻ hoàn thành và vẫn phải qua QC.</p>
                </div>
                <div class="divide-y divide-slate-200">
                    @forelse($productionOrder->allFinishedBatches as $finishedBatch)
                        <div class="flex flex-wrap items-center justify-between gap-2 p-3 text-xs">
                            <strong class="font-mono">{{ $finishedBatch->batch_number }}</strong>
                            <span>Kế hoạch {{ number_format((float) $finishedBatch->planned_quantity, 4) }} {{ $finishedBatch->unit }} · Sản lượng ghi nhận {{ number_format((float) $finishedBatch->initial_quantity, 4) }} · {{ ['planned' => 'Đã gán số lô', 'pending_qa' => 'Chờ xử lý chất lượng', 'active' => 'Đã nhập kho', 'closed' => 'Đã đóng lô'][$finishedBatch->status] ?? $finishedBatch->status }}</span>
                        </div>
                    @empty
                        <div class="p-3 text-xs text-slate-500">Chưa gán số lô. Kho không thể xuất nguyên liệu cho đến khi QA hoàn tất bước này.</div>
                    @endforelse
                </div>
                @if($workArea === 'qa' && $canManageLots && $productionOrder->status === 'released' && !$productionOrder->materials_issued_at && $productionOrder->allFinishedBatches->isEmpty())
                    <form method="POST" action="{{ route('production-orders.assign-batch-number', $productionOrder) }}" class="flex flex-wrap items-end gap-2 border-t border-slate-200 bg-blue-50 p-3">
                        @csrf
                        <label class="min-w-64 flex-1 text-xs font-semibold text-slate-700">QA gán số lô theo SOP đã phê duyệt
                            <input name="batch_number" value="{{ old('batch_number') }}" required maxlength="255" autocomplete="off" class="mt-1 block w-full border-slate-300 font-mono text-xs" placeholder="Nhập số lô sản xuất">
                        </label>
                        <button class="bg-blue-700 px-3 py-2 text-xs font-bold uppercase text-white hover:bg-blue-800">Gán số lô trước sản xuất</button>
                    </form>
                @endif
            </section>

            @if($productionOrder->materials->isNotEmpty())
                <section class="border border-slate-300 bg-white">
                    <h3 class="border-b border-slate-300 bg-slate-100 p-3 text-xs font-bold uppercase text-slate-700">Nguyên liệu đã xuất</h3>
                    <div class="divide-y divide-slate-200">
                        @foreach($productionOrder->materials as $material)
                            <div class="flex items-center justify-between gap-3 p-3 text-xs">
                                <strong>{{ $material->display_name }}</strong>
                                <span>Đã xuất: <strong class="font-mono">{{ number_format($material->issued_quantity, 4) }} {{ $material->unit }}</strong></span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if($workArea === 'overview')
                <section class="border border-slate-300 bg-white p-3 text-xs">
                    <h3 class="font-bold uppercase text-slate-700">Thao tác theo bộ phận</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @if($canManageLots)<a class="border border-blue-300 px-3 py-2 text-blue-800 hover:bg-blue-50" href="{{ route('qa.production-batch-assignments.show', $productionOrder) }}">QA · Gán số lô</a>@endif
                        @if($canIssueMaterials)<a class="border border-amber-300 px-3 py-2 text-amber-900 hover:bg-amber-50" href="{{ route('warehouse.production-issues.show', $productionOrder) }}">Kho · Nguyên liệu</a>@endif
                        @if($canWorkInProduction)<a class="border border-emerald-300 px-3 py-2 text-emerald-800 hover:bg-emerald-50" href="{{ route('production.work-orders.show', $productionOrder) }}">Sản xuất · Báo sản lượng</a>@endif
                    </div>
                </section>
            @endif

            @if($workArea === 'warehouse' && $canIssueMaterials && in_array($productionOrder->status, ['released', 'materials_issued'], true) && !$hasAssignedBatch)
                <div class="border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">Chờ QA gán số lô thành phẩm hợp lệ trước khi xuất nguyên liệu.</div>
            @endif
            @if($workArea === 'warehouse' && $canIssueMaterials && in_array($productionOrder->status, ['released', 'materials_issued'], true) && $hasAssignedBatch)
                <form method="POST" action="{{ route('production-orders.issue-materials', $productionOrder) }}" class="bg-white border border-slate-300" onsubmit="return confirm('Xác nhận phiếu xuất nguyên liệu theo số lượng thực tế?');">
                    @csrf
                    <div class="p-3 bg-amber-50 border-b border-amber-200">
                        <h3 class="text-xs font-bold uppercase text-amber-900">Kho xác nhận phiếu xuất nguyên liệu sản xuất</h3>
                        <p class="mt-1 text-xs text-amber-800">Dược liệu thô chọn theo lô NCC; nguyên liệu, phụ liệu, tá dược và bao bì được xuất FIFO theo từng lần nhập. Nhập số lượng thực xuất cho từng dòng; có thể lập nhiều phiếu để xuất bổ sung.</p>
                    </div>
                    <div class="divide-y divide-slate-200">
                        <div class="p-3">
                            <h4 class="mb-2 text-xs font-bold uppercase text-slate-700">Dược liệu thô theo lô NCC · các vật tư khác theo FIFO</h4>
                            @forelse($materialLots->groupBy(fn ($l) => $l->type . '|' . $l->id) as $group)
                                @php
                                    $first = $group->first();
                                    $origin = trim((string) ($first->item->origin ?? ''));
                                    $originKey = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::ascii($origin));
                                    $isDomestic = in_array($originKey, ['VN', 'VIET NAM', 'VIETNAM', 'TRONG NUOC'], true);
                                @endphp
                                <div class="mb-3 text-xs"><strong>{{ $first->item->name }}</strong> <span class="font-mono font-semibold text-blue-700">· Mã SP: {{ $first->item->sku ?: '---' }}</span> <span class="text-slate-500">· {{ \App\Models\CatalogItem::labelForType($first->type) }}</span>
                                    <span class="ml-1 inline-flex items-center border px-1.5 py-0.5 text-[10px] font-bold {{ $origin === '' ? 'border-slate-300 bg-slate-100 text-slate-600' : ($isDomestic ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-amber-300 bg-amber-50 text-amber-800') }}">
                                        {{ $origin === '' ? 'Chưa khai báo xuất xứ' : ($isDomestic ? 'Trong nước' : 'Nhập khẩu') }}{{ $origin !== '' ? ' · '.$origin : '' }}
                                    </span>
                                    <table class="mt-1 w-full table-fixed border border-slate-200 text-[11px]">
                                        <colgroup><col style="width:26%"><col style="width:18%"><col style="width:18%"><col style="width:18%"><col style="width:20%"></colgroup>
                                        <thead class="bg-slate-100 text-left uppercase text-slate-600"><tr><th class="px-2 py-1.5">{{ $first->type === 'raw_material' ? 'Lô NCC' : 'Lần nhập FIFO' }}</th><th class="px-2 py-1.5">Mã SP</th><th class="px-2 py-1.5">Hạn dùng</th><th class="px-2 py-1.5 text-right">Tồn</th><th class="px-2 py-1.5 text-right">Số lượng xuất</th></tr></thead>
                                        <tbody class="divide-y divide-slate-200">
                                            @foreach($group as $lot)
                                                @php $i = $loop->parent->index . '_' . $loop->index; @endphp
                                                <tr>
                                                    <td class="px-2 py-1.5 font-mono font-semibold">{{ $first->type === 'raw_material' ? ($lot->batch ?: '(không số lô)') : ($lot->material_lot_id ? 'Lần nhập #'.$lot->material_lot_id : 'Tồn cũ') }}</td>
                                                    <td class="px-2 py-1.5 font-mono text-blue-700">{{ $lot->item->sku ?: '---' }}</td>
                                                    <td class="px-2 py-1.5">{{ $lot->exp_date ? \Illuminate\Support\Carbon::parse($lot->exp_date)->format('d/m/Y') : 'Không hạn' }}</td>
                                                    <td class="px-2 py-1.5 text-right font-mono">{{ number_format($lot->balance, 4) }} {{ $lot->item->unit }}</td>
                                                    <td class="px-2 py-1.5">
                                                        <input type="hidden" name="material_lots[{{ $i }}][type]" value="{{ $lot->type }}"><input type="hidden" name="material_lots[{{ $i }}][id]" value="{{ $lot->id }}"><input type="hidden" name="material_lots[{{ $i }}][batch]" value="{{ $lot->batch }}"><input type="hidden" name="material_lots[{{ $i }}][material_lot_id]" value="{{ $lot->material_lot_id }}">
                                                        <input type="number" name="material_lots[{{ $i }}][quantity]" value="0" min="0" max="{{ $lot->balance }}" step="0.0001" class="w-full text-right font-mono text-xs border-slate-300 rounded-none">
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @empty
                                <div class="text-xs text-slate-500">Chưa có nguyên liệu còn tồn.</div>
                            @endforelse
                        </div>
                    </div>
                    <div class="p-3 border-t border-slate-200 flex justify-end">
                        <button class="px-4 py-2 bg-amber-600 text-xs font-bold uppercase text-white hover:bg-amber-700">Lập phiếu xuất và trừ kho</button>
                    </div>
                </form>
            @endif

            @if($workArea === 'production' && $canWorkInProduction && $productionOrder->status === 'materials_issued')
                <form method="POST" action="{{ route('production-orders.start-production', $productionOrder) }}" class="flex items-center justify-between gap-3 border border-emerald-300 bg-emerald-50 p-4" onsubmit="return confirm('Xác nhận lệnh đã bắt đầu sản xuất? Sau đó mới được in nhãn.');">
                    @csrf
                    <span class="text-xs text-emerald-900">Kho đã xuất nguyên liệu. Sản xuất xác nhận bắt đầu để mở quyền in nhãn.</span>
                    <button class="whitespace-nowrap bg-emerald-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-emerald-800">Bắt đầu sản xuất</button>
                </form>
            @endif
            @if($workArea === 'production' && $canWorkInProduction && $productionOrder->status === 'production_started')
                <form method="POST" action="{{ route('production-orders.report-output', $productionOrder) }}" class="space-y-3 border border-slate-300 bg-white p-4" onsubmit="return confirm('Xác nhận sản lượng thực tế và nguyên liệu dự kiến trả kho?');">
                    @csrf
                    <div class="border-b border-slate-200 bg-emerald-50 p-3">
                        <h3 class="text-xs font-bold uppercase text-emerald-900">Sản xuất xác nhận sản lượng hoàn thành</h3>
                        <p class="mt-1 text-xs text-emerald-800">Nhập sản lượng thực tế và lượng nguyên liệu chưa sử dụng dự kiến trả kho. Kho sẽ kiểm tra lượng trả thực tế trước khi hoàn tất lệnh.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-3 p-3 sm:grid-cols-2">
                        <label class="text-xs font-semibold">Sản lượng thực tế <span class="text-rose-600">*</span>
                            <input type="number" name="actual_quantity" min="0.0001" step="0.0001" value="{{ old('actual_quantity', $productionOrder->planned_quantity) }}" required class="mt-1 w-full border-slate-300 text-right font-mono text-sm">
                        </label>
                        <label class="text-xs font-semibold">Ngày sản xuất
                            <input type="date" name="mfg_date" value="{{ date('Y-m-d') }}" class="mt-1 w-full border-slate-300 text-sm">
                        </label>
                    </div>
                    <div class="border-t border-slate-200 pt-3">
                        <h3 class="text-xs font-bold uppercase text-slate-700">Nguyên liệu chưa sử dụng, dự kiến trả kho</h3>
                        <p class="mt-1 text-[11px] text-slate-500">Nhập lượng dự kiến trả theo từng lô. Lượng tiêu hao bằng lượng đã xuất trừ lượng kho xác nhận trả.</p>
                        <div class="mt-2 grid grid-cols-1 gap-2 md:grid-cols-2">
                            @foreach($productionOrder->materials as $material)
                                @foreach($material->lots as $allocation)
                                    @if((float) $allocation->issued_quantity > 0)
                                    @php $sourceLotCode = $allocation->supplierBatch?->batch_number ?? $allocation->batch_number ?? 'Lô nhà cung cấp'; @endphp
                                        <label class="flex items-center justify-between gap-3 border border-slate-200 p-2 text-xs">
                                            <span>{{ $material->display_name }} <span class="font-mono text-blue-700">· Mã SP: {{ $material->product?->sku ?? $material->catalog_item?->sku ?? '---' }}</span> - {{ $sourceLotCode }}<span class="block text-[10px] text-slate-500">Đã xuất {{ number_format((float) $allocation->issued_quantity, 4) }} {{ $material->unit }}</span></span>
                                            <input type="number" name="reported_returned_materials[{{ $allocation->id }}]" value="{{ old('reported_returned_materials.'.$allocation->id, 0) }}" min="0" max="{{ $allocation->issued_quantity }}" step="0.0001" class="w-32 border-slate-300 text-right font-mono text-xs" aria-label="Lượng dự kiến trả của lô {{ $sourceLotCode }}">
                                        </label>
                                    @endif
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                    <div class="flex justify-end border-t border-slate-200 pt-3"><button class="bg-emerald-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-emerald-800">Gửi xác nhận sản lượng</button></div>
                </form>
            @endif
            @if($workArea === 'warehouse' && $canIssueMaterials && $productionOrder->status === 'production_reported')
                <form method="POST" action="{{ route('production-orders.confirm-completion', $productionOrder) }}" class="bg-white border border-slate-300 p-4 space-y-3" onsubmit="return confirm('Xác nhận lượng nguyên liệu trả kho và hoàn thành lệnh sản xuất?');">
                    @csrf
                    <div class="border-b border-slate-200 p-3">
                        <h3 class="text-xs font-bold uppercase text-emerald-900">Kho kiểm tra và xác nhận hoàn thành lệnh</h3>
                        <p class="mt-1 text-xs text-slate-600">Sản xuất đã báo cáo {{ number_format((float) $productionOrder->actual_quantity, 4) }} {{ $productionOrder->unit }}. Kho xác nhận lượng nguyên liệu thực tế nhận lại; lượng tiêu hao được tính bằng lượng đã xuất trừ lượng trả kho.</p>
                    </div>
                    <div class="space-y-2">
                        @foreach($productionOrder->materials as $material)
                            @foreach($material->lots as $allocation)
                                @if((float) $allocation->issued_quantity > 0)
                                    @php $sourceLotCode = $allocation->supplierBatch?->batch_number ?? $allocation->batch_number ?? 'Lô nhà cung cấp'; @endphp
                                    <label class="flex items-center justify-between gap-3 border border-slate-200 p-2 text-xs">
                                            <span>{{ $material->display_name }} <span class="font-mono text-blue-700">· Mã SP: {{ $material->product?->sku ?? $material->catalog_item?->sku ?? '---' }}</span> · {{ $sourceLotCode }}<span class="block text-[10px] text-slate-500">SX dự kiến trả {{ number_format((float) $allocation->reported_returned_quantity, 4) }} / đã xuất {{ number_format((float) $allocation->issued_quantity, 4) }} {{ $material->unit }}</span></span>
                                            <input type="number" name="returned_materials[{{ $allocation->id }}]" value="{{ old('returned_materials.'.$allocation->id, $allocation->reported_returned_quantity) }}" min="0" max="{{ $allocation->issued_quantity }}" step="0.0001" class="w-32 text-right font-mono text-xs border-slate-300 rounded-none" aria-label="Kho xác nhận lượng trả của lô {{ $sourceLotCode }}">
                                    </label>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                    <div class="flex justify-end border-t border-slate-200 pt-3"><button class="px-4 py-2 bg-emerald-700 text-xs font-bold uppercase text-white hover:bg-emerald-800">Xác nhận hoàn thành lệnh</button></div>
                </form>
            @endif

            @if($productionOrder->status === 'production_reported')
                <div class="border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">Sản xuất đã báo cáo sản lượng lúc {{ $productionOrder->production_reported_at?->format('d/m/Y H:i') }}. Đang chờ Kho xác nhận.</div>
            @endif

            @if($productionOrder->status === 'completed')
                <section class="border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                    Còn {{ number_format((float) $productionOrder->pending_finished_quantity, 4) }} {{ $productionOrder->unit }} sản lượng thực tế chưa nhập vào lô thành phẩm.
                </section>
            @endif

            @if($productionOrder->status === 'completed')
                <div class="bg-emerald-50 border border-emerald-200 p-3 text-xs text-emerald-800">Lệnh đã hoàn tất với sản lượng thực tế {{ number_format($productionOrder->actual_quantity, 4) }} {{ $productionOrder->unit }}.</div>
            @endif
        </div>
    </div>

</x-app-layout>

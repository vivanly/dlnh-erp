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
                    'production' => 'Sản xuất · Theo dõi lệnh và đóng gói nhãn',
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
                        @if($canWorkInProduction)<a class="border border-emerald-300 px-3 py-2 text-emerald-800 hover:bg-emerald-50" href="{{ $productionOrder->status === 'production_started' ? route('production.output-reports.show', $productionOrder) : route('production.work-orders.show', $productionOrder) }}">Sản xuất · {{ $productionOrder->status === 'production_started' ? 'Xác nhận sản lượng' : 'Chi tiết lệnh' }}</a>@endif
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
                <section class="space-y-3 border border-emerald-300 bg-white p-3">
                    <div>
                        <h3 class="text-xs font-bold uppercase text-emerald-900">Yêu cầu nhãn và xác nhận đóng gói</h3>
                        <p class="mt-1 text-[11px] text-slate-600">QCĐG từ đơn bán được điền sẵn; có thể thêm QCĐG khác và số nhãn. Mã sản phẩm trên nhãn luôn lấy theo lệnh sản xuất, không nhập tay. Tổng khối lượng nhãn yêu cầu không vượt khối lượng kế hoạch của lô.</p>
                        <p class="mt-1 text-[11px] font-semibold text-slate-700">Mã sản phẩm theo lệnh: <span class="font-mono text-blue-700">{{ $productionOrder->product->sku ?: '---' }}</span></p>
                    </div>
                    @if(!$packagingSpecs)
                        <p class="border border-amber-200 bg-amber-50 p-2 text-xs text-amber-900">Đơn bán chưa có QCĐG tham khảo. Có thể nhập QCĐG bổ sung bên dưới.</p>
                    @endif
                    <form method="POST" action="{{ route('production-orders.label-requests.store', $productionOrder) }}" class="space-y-2 border border-slate-200 p-3">
                        @csrf
                        <strong class="text-[11px] uppercase text-slate-700">Tạo yêu cầu cấp nhãn</strong>
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach($packagingSpecs as $index => $spec)
                                <label class="flex items-center justify-between gap-3 border border-slate-200 p-2 text-xs">
                                    <span>QCĐG <strong>{{ $spec }}</strong></span>
                                    <input type="hidden" name="lines[{{ $index }}][pack_spec]" value="{{ $spec }}">
                                    <input type="number" name="lines[{{ $index }}][copies]" value="{{ old('lines.'.$index.'.copies', 0) }}" min="0" max="1000" class="w-24 border-slate-300 text-right font-mono text-xs" aria-label="Số nhãn QCĐG {{ $spec }}">
                                </label>
                            @endforeach
                        </div>
                        <div id="production-label-extra-specs" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            <label class="flex items-center justify-between gap-3 border border-blue-200 bg-blue-50 p-2 text-xs">
                                <span>QCĐG bổ sung</span>
                                <input type="text" name="lines[{{ count($packagingSpecs) }}][pack_spec]" value="{{ old('lines.'.count($packagingSpecs).'.pack_spec') }}" maxlength="64" placeholder="Ví dụ: 500 g" class="w-28 border-slate-300 text-xs">
                                <input type="number" name="lines[{{ count($packagingSpecs) }}][copies]" value="{{ old('lines.'.count($packagingSpecs).'.copies', 0) }}" min="0" max="1000" class="w-20 border-slate-300 text-right font-mono text-xs" aria-label="Số nhãn QCĐG bổ sung">
                            </label>
                            @foreach(old('lines', []) as $index => $oldLine)
                                @if($index > count($packagingSpecs))
                                    <label class="flex items-center justify-between gap-3 border border-blue-200 bg-blue-50 p-2 text-xs">
                                        <span>QCĐG bổ sung</span>
                                        <input type="text" name="lines[{{ $index }}][pack_spec]" value="{{ $oldLine['pack_spec'] ?? '' }}" maxlength="64" placeholder="Ví dụ: 500 g" class="w-28 border-slate-300 text-xs">
                                        <input type="number" name="lines[{{ $index }}][copies]" value="{{ $oldLine['copies'] ?? 0 }}" min="0" max="1000" class="w-20 border-slate-300 text-right font-mono text-xs" aria-label="Số nhãn QCĐG bổ sung">
                                    </label>
                                @endif
                            @endforeach
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" id="add-production-label-spec" class="border border-blue-300 px-3 py-2 text-[11px] font-bold uppercase text-blue-800 hover:bg-blue-50">Thêm QCĐG</button>
                            <button class="bg-blue-700 px-3 py-2 text-[11px] font-bold uppercase text-white hover:bg-blue-600">Gửi yêu cầu in nhãn</button>
                        </div>
                    </form>
                    <script>
                        document.addEventListener('DOMContentLoaded', function () {
                            const button = document.getElementById('add-production-label-spec');
                            const container = document.getElementById('production-label-extra-specs');
                            let nextIndex = {{ count($packagingSpecs) + 1 }};
                            if (!button || !container) return;
                            container.querySelectorAll('input[name^="lines["]').forEach(function (input) {
                                const match = input.name.match(/^lines\[(\d+)\]/);
                                if (match) nextIndex = Math.max(nextIndex, Number(match[1]) + 1);
                            });

                            button.addEventListener('click', function () {
                                if (nextIndex >= 20) {
                                    button.disabled = true;
                                    return;
                                }
                                const index = nextIndex++;
                                const label = document.createElement('label');
                                label.className = 'flex items-center justify-between gap-3 border border-blue-200 bg-blue-50 p-2 text-xs';

                                const title = document.createElement('span');
                                title.textContent = 'QCĐG bổ sung';

                                const spec = document.createElement('input');
                                spec.type = 'text';
                                spec.name = `lines[${index}][pack_spec]`;
                                spec.maxLength = 64;
                                spec.placeholder = 'Ví dụ: 500 g';
                                spec.className = 'w-28 border-slate-300 text-xs';

                                const copies = document.createElement('input');
                                copies.type = 'number';
                                copies.name = `lines[${index}][copies]`;
                                copies.value = '0';
                                copies.min = '0';
                                copies.max = '1000';
                                copies.className = 'w-20 border-slate-300 text-right font-mono text-xs';
                                copies.setAttribute('aria-label', 'Số nhãn QCĐG bổ sung');

                                label.append(title, spec, copies);
                                container.appendChild(label);
                                if (nextIndex >= 20) button.disabled = true;
                            });
                        });
                    </script>

                    @if($productionLabelRequests->isNotEmpty())
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[700px] border-collapse text-left text-xs">
                                <thead class="bg-slate-100 text-[10px] uppercase text-slate-600"><tr><th class="p-2">Yêu cầu / QCĐG</th><th class="p-2 text-right">Cần in</th><th class="p-2 text-right">Đã in</th><th class="p-2 text-right">Đã cấp từ kho nhãn</th><th class="p-2 text-right">Đã đóng gói</th><th class="p-2">Trạng thái</th></tr></thead>
                                <tbody class="divide-y divide-slate-200">
                                    @foreach($productionLabelRequests as $labelRequest)
                                        @foreach($labelRequest->lines as $line)
                                            @php
                                                $stats = $line->label_stats;
                                            @endphp
                                            <tr>
                                                <td class="p-2 font-mono">YC #{{ $labelRequest->id }} · {{ $line->pack_spec }}</td>
                                                <td class="p-2 text-right font-mono">{{ number_format($line->labels_requested) }}</td>
                                                <td class="p-2 text-right font-mono">{{ number_format($stats['printed']) }}</td>
                                                <td class="p-2 text-right font-mono">{{ number_format($stats['issued']) }}</td>
                                                <td class="p-2 text-right font-mono">{{ number_format($stats['packaged']) }}</td>
                                                <td class="p-2">{{ $stats['packaged'] >= $line->labels_requested ? 'Đã đóng gói đủ' : (($stats['printed'] < $line->labels_requested || $stats['issued'] < $line->labels_requested) ? 'Chờ In nhãn cấp phát đủ' : 'Chờ xác nhận đóng gói') }}</td>
                                            </tr>
                                        @endforeach
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if($canConfirmLabelPackaging)
                            <form method="POST" action="{{ route('production.packaging.confirm', $productionOrder) }}" class="space-y-2 border border-slate-200 p-3">
                                @csrf
                                <strong class="text-[11px] uppercase text-slate-700">Xác nhận số nhãn đã đóng gói</strong>
                                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach($productionLabelRequests as $labelRequest)
                                        @foreach($labelRequest->lines as $line)
                                            @php
                                                $stats = $line->label_stats;
                                            @endphp
                                            <label class="flex items-center justify-between gap-3 border border-slate-200 p-2 text-xs">
                                                <span>{{ $line->pack_spec }} · còn được xác nhận {{ max(0, $stats['issued'] - $stats['packaged']) }}</span>
                                                <input type="number" name="counts[{{ $line->id }}]" value="0" min="0" max="{{ max(0, $stats['issued'] - $stats['packaged']) }}" class="w-24 border-slate-300 text-right font-mono text-xs">
                                            </label>
                                        @endforeach
                                    @endforeach
                                </div>
                                <button class="bg-emerald-700 px-3 py-2 text-[11px] font-bold uppercase text-white hover:bg-emerald-600">Ghi nhận đóng gói</button>
                            </form>
                        @else
                            <p class="border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">Chỉ xác nhận đóng gói sau khi bộ phận nhãn đã in và cấp phát đủ số nhãn yêu cầu.</p>
                        @endif
                    @endif
                </section>
            @endif
            @if($workArea === 'production' && $canWorkInProduction && $productionOrder->status === 'production_started')
                <section class="flex flex-wrap items-center justify-between gap-3 border border-emerald-300 bg-emerald-50 p-4">
                    <div class="text-xs text-emerald-900">
                        <strong class="block uppercase">Xác nhận hoàn thành sản lượng</strong>
                        <span class="mt-1 block">Thao tác này được thực hiện tại trang riêng sau khi xác nhận đóng gói đủ nhãn.</span>
                    </div>
                    @if($canReportOutput)
                        <a href="{{ route('production.output-reports.show', $productionOrder) }}" class="whitespace-nowrap bg-emerald-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-emerald-800">Mở xác nhận sản lượng</a>
                    @else
                        <span class="text-xs font-semibold text-amber-800">Chỉ báo sản lượng sau khi đã in, cấp và xác nhận đóng gói đủ nhãn.</span>
                    @endif
                </section>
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

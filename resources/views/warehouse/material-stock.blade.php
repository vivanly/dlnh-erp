<x-app-layout>
    <x-slot name="header">
        <div><h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">Tồn kho dược liệu thô, nguyên liệu, phụ liệu, tá dược &amp; bao bì</h2></div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">
            @if(session('success'))<div class="p-2 bg-emerald-50 border border-emerald-300 text-emerald-700 text-xs font-semibold">{{ session('success') }}</div>@endif
            <form method="GET" class="bg-white border border-slate-300 p-3 flex flex-wrap items-center gap-2">
                <input type="text" name="search" value="{{ $search }}" placeholder="Tìm tên hoặc mã..." class="text-xs border-slate-300 w-64">
                <select name="type" class="text-xs border-slate-300">
                    <option value="">Tất cả loại</option>
                    <option value="raw_material" @selected($type === 'raw_material')>Dược liệu thô</option>
                    <option value="ingredient" @selected($type === 'ingredient')>Nguyên liệu</option>
                    <option value="accessory" @selected($type === 'accessory')>Phụ liệu</option>
                    <option value="excipient" @selected($type === 'excipient')>Tá dược</option>
                    <option value="packaging" @selected($type === 'packaging')>Bao bì</option>
                </select>
                <button class="px-3 py-1.5 bg-blue-600 text-white text-xs font-bold uppercase">Lọc</button>
                <a href="{{ route('warehouse.material-stock') }}" class="px-3 py-1.5 bg-slate-200 text-slate-700 text-xs font-bold uppercase">Xóa lọc</a>
            </form>

            <div class="bg-white border border-slate-300 overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-200/80 font-bold uppercase text-[11px] text-slate-700 border-b border-slate-300">
                            <th class="p-2.5 border-r">Loại</th>
                            <th class="p-2.5 border-r">Mã</th>
                            <th class="p-2.5 border-r">Tên</th>
                            <th class="p-2.5 border-r">Nguồn gốc</th>
                            <th class="p-2.5 border-r text-right">Đã nhập</th>
                            <th class="p-2.5 border-r text-right">Nhập lại từ SX thừa</th>
                            <th class="p-2.5 border-r text-right">Đã xuất</th>
                            <th class="p-2.5 border-r text-right">Hao hụt</th>
                            <th class="p-2.5 text-right">Tồn</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($rows as $row)
                            <tr>
                                <td class="p-2.5 border-r">{{ \App\Models\CatalogItem::labelForType($row->type) }}</td>
                                <td class="p-2.5 border-r font-mono"><button type="button" class="font-semibold text-blue-700 hover:underline" data-material-stock-detail="material-stock-detail-{{ $row->type }}-{{ $row->item->id }}" aria-haspopup="dialog" aria-controls="material-stock-detail-dialog" aria-label="Xem chi tiết tồn theo lô {{ $row->item->sku }}">{{ $row->item->sku }}</button></td>
                                <td class="p-2.5 border-r font-medium">{{ $row->item->name }}</td>
                                <td class="p-2.5 border-r">{{ $row->item->origin ?: 'Chưa khai báo' }}</td>
                                <td class="p-2.5 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($row->in) }} {{ $row->item->unit }}</td>
                                <td class="p-2.5 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($row->returnedProduction) }} {{ $row->item->unit }}</td>
                                <td class="p-2.5 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($row->out) }} {{ $row->item->unit }}</td>
                                <td class="p-2.5 border-r text-right font-mono text-rose-600">{{ \App\Support\QuantityFormatter::format($row->adjusted) }} {{ $row->item->unit }}</td>
                                <td class="p-2.5 text-right font-mono font-bold {{ $row->balance > 0 ? 'text-emerald-700' : 'text-slate-500' }}">{{ \App\Support\QuantityFormatter::format($row->balance) }} {{ $row->item->unit }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="p-4 text-center text-slate-500">Chưa có dữ liệu.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @foreach($rows as $row)
                <template id="material-stock-detail-{{ $row->type }}-{{ $row->item->id }}">
                    <div class="space-y-3">
                        <div>
                            <h3 class="font-bold text-sm text-slate-800">{{ $row->item->name }}</h3>
                            <p class="mt-1 text-xs text-slate-500">Mã <span class="font-mono font-semibold">{{ $row->item->sku }}</span> · Tổng tồn <span class="font-mono font-bold text-emerald-700">{{ \App\Support\QuantityFormatter::format($row->balance) }} {{ $row->item->unit }}</span></p>
                        </div>
                        <div class="overflow-x-auto border border-slate-300">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="bg-slate-200/80 font-bold uppercase text-[11px] text-slate-700 border-b border-slate-300">
                                        <th class="p-2 border-r">Lô / lần nhập</th>
                                        <th class="p-2 border-r text-right">Đã nhập</th>
                                        <th class="p-2 border-r text-right">Đã xuất</th>
                                        <th class="p-2 border-r text-right">Trả NCC</th>
                                        <th class="p-2 border-r text-right">Khách trả</th>
                                        <th class="p-2 border-r text-right">Hao hụt</th>
                                        <th class="p-2 border-r text-right">Tồn</th>
                                        <th class="p-2 border-r">Hạn sử dụng</th>
                                        <th class="p-2">Trạng thái</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    @forelse($row->lots as $lot)
                                        @php($lotHistoryId = 'lot-history-' . $row->type . '-' . $row->item->id . '-' . $loop->index)
                                        <tr>
                                            <td class="p-2 border-r font-mono">
                                                <button type="button" class="text-left font-semibold text-blue-700 hover:underline" data-material-stock-lot-movements data-movements-url="{{ route('warehouse.material-stock.lot-movements') }}" data-material-type="{{ $row->type }}" data-material-id="{{ $row->item->id }}" data-batch-number="{{ $row->type === 'raw_material' ? $lot->batch : '' }}" data-material-lot-id="{{ $lot->material_lot_id ?? '' }}" data-legacy="{{ $lot->material_lot_id ? '0' : '1' }}" aria-expanded="false" aria-controls="{{ $lotHistoryId }}">
                                                    {{ $row->type === 'raw_material' ? ($lot->batch ?: '(không số lô NCC)') : ($lot->material_lot_id ? 'Lần nhập #'.$lot->material_lot_id : 'Tồn cũ') }}
                                                </button>
                                            </td>
                                            <td class="p-2 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($lot->received) }}</td>
                                            <td class="p-2 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($lot->issued) }}</td>
                                            <td class="p-2 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($lot->returned) }}</td>
                                            <td class="p-2 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($lot->customer_returned) }}</td>
                                            <td class="p-2 border-r text-right font-mono text-rose-600">{{ \App\Support\QuantityFormatter::format($lot->adjusted) }}</td>
                                            <td class="p-2 border-r text-right font-mono font-bold {{ $lot->balance > 0.0001 ? 'text-emerald-700' : 'text-slate-500' }}">{{ \App\Support\QuantityFormatter::format($lot->balance) }} {{ $row->item->unit }}</td>
                                            <td class="p-2 border-r">{{ $lot->exp_date ? \Illuminate\Support\Carbon::parse($lot->exp_date)->format('d/m/Y') : '---' }}</td>
                                            <td class="p-2 {{ $lot->balance > 0.0001 ? 'text-emerald-700' : 'font-semibold text-rose-600' }}">{{ $lot->balance > 0.0001 ? 'Còn tồn' : 'Hết tồn' }}</td>
                                        </tr>
                                        <tr id="{{ $lotHistoryId }}" class="hidden bg-slate-50">
                                            <td colspan="9" class="p-3">
                                                <div data-lot-movement-content class="text-xs text-slate-500">Chưa tải lịch sử thay đổi.</div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="9" class="p-4 text-center text-slate-500">Chưa có chi tiết lô.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            @endforeach

            <dialog id="material-stock-detail-dialog" class="erp-form-modal w-[min(64rem,calc(100%-2rem))] max-h-[90vh] p-0" aria-labelledby="material-stock-detail-title">
                <div class="flex items-center justify-between gap-4 border-b border-slate-300 bg-slate-100 px-4 py-3">
                    <h2 id="material-stock-detail-title" class="font-bold text-sm uppercase text-slate-800">Chi tiết tồn theo lô · mới đến cũ</h2>
                    <button type="button" class="px-3 py-1.5 bg-slate-200 text-slate-700 text-xs font-bold uppercase hover:bg-slate-300" onclick="this.closest('dialog').close()">Đóng</button>
                </div>
                <div id="material-stock-detail-content" class="p-4"></div>
            </dialog>

        </div>
    </div>

@push('scripts')
    <script>
        document.addEventListener('click', function (event) {
            if (!(event.target instanceof Element)) return;
            const button = event.target.closest('[data-material-stock-detail]');
            if (!button) return;

            const template = document.getElementById(button.dataset.materialStockDetail);
            const dialog = document.getElementById('material-stock-detail-dialog');
            const content = document.getElementById('material-stock-detail-content');
            content.replaceChildren(template.content.cloneNode(true));
            dialog.showModal();
        });

        document.getElementById('material-stock-detail-dialog').addEventListener('click', function (event) {
            if (event.target === this) this.close();
        });

        document.addEventListener('click', async function (event) {
            if (!(event.target instanceof Element)) return;
            const button = event.target.closest('[data-material-stock-lot-movements]');
            if (!button) return;

            const detailRow = button.closest('tr').nextElementSibling;
            const detail = detailRow.querySelector('[data-lot-movement-content]');
            if (button.getAttribute('aria-expanded') === 'true') {
                detailRow.classList.add('hidden');
                button.setAttribute('aria-expanded', 'false');
                return;
            }

            detailRow.classList.remove('hidden');
            button.setAttribute('aria-expanded', 'true');
            if (button.dataset.loaded === 'true') return;

            detail.textContent = 'Đang tải lịch sử thay đổi...';
            const params = new URLSearchParams({
                type: button.dataset.materialType,
                item_id: button.dataset.materialId,
                batch_number: button.dataset.batchNumber,
                material_lot_id: button.dataset.materialLotId,
                legacy: button.dataset.legacy,
            });

            try {
                const response = await fetch(button.dataset.movementsUrl + '?' + params.toString(), {
                    headers: { Accept: 'text/html' },
                    cache: 'no-store',
                });
                if (!response.ok || response.redirected) {
                    throw new Error('Không thể tải lịch sử thay đổi của lô.');
                }

                detail.innerHTML = await response.text();
                button.dataset.loaded = 'true';
            } catch (error) {
                detail.textContent = 'Tải lịch sử thay đổi thất bại. Vui lòng bấm lại lô để thử lại.';
                console.error(error);
            }
        });
    </script>
@endpush
</x-app-layout>

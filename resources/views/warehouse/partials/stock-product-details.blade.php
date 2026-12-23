<div class="space-y-3">
    <div>
        <h3 class="font-bold text-sm text-slate-800">{{ $product->name }}</h3>
        <p class="mt-1 text-xs text-slate-500">SKU: {{ $product->sku ?: '---' }} · Chi tiết các lô hàng</p>
    </div>

    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
        <div class="border border-slate-200 bg-slate-50 p-3">
            <div class="text-[10px] font-bold uppercase text-slate-500">Số lô còn tồn</div>
            <div class="mt-1 font-mono text-lg font-bold text-slate-800">{{ number_format($stockRows->where('quantity', '>', 0)->count(), 0, ',', '.') }}</div>
        </div>
        <div class="border border-slate-200 bg-slate-50 p-3">
            <div class="text-[10px] font-bold uppercase text-slate-500">Tổng tồn thực tế</div>
            <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1">
                @forelse($stockByUnit as $unit => $quantity)
                    <span class="text-sm font-bold text-emerald-700">{{ \App\Support\QuantityFormatter::format($quantity) }} {{ $unit }}</span>
                @empty
                    <span class="text-sm font-bold text-slate-400">0</span>
                @endforelse
            </div>
        </div>
        <div class="border border-slate-200 bg-slate-50 p-3">
            <div class="text-[10px] font-bold uppercase text-slate-500">Tồn khả dụng sau giữ chỗ</div>
            <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1">
                @forelse($availableStockByUnit as $unit => $quantity)
                    <span class="text-sm font-bold text-emerald-700">{{ \App\Support\QuantityFormatter::format($quantity) }} {{ $unit }}</span>
                @empty
                    <span class="text-sm font-bold text-slate-400">0</span>
                @endforelse
            </div>
        </div>
    </div>

    <div class="overflow-x-auto border border-slate-300">
        <table class="w-full min-w-[850px] text-left border-collapse text-xs">
            <thead>
                <tr class="bg-slate-100 border-b border-slate-300 text-[10px] uppercase text-slate-600">
                    <th class="p-2.5 border-r">Loại lô</th>
                    <th class="p-2.5 border-r">Mã lô</th>
                    <th class="p-2.5 border-r text-right">SL ban đầu</th>
                    <th class="p-2.5 border-r text-right">Hao hụt điều chỉnh</th>
                    <th class="p-2.5 border-r text-right">Tồn thực tế</th>
                    <th class="p-2.5 border-r text-right">Đã giữ</th>
                    <th class="p-2.5 border-r text-right">Khả dụng</th>
                    <th class="p-2.5 border-r">Ngày sản xuất</th>
                    <th class="p-2.5 border-r">Hạn sử dụng</th>
                    <th class="p-2.5 border-r">QA</th>
                    <th class="p-2.5">Trạng thái</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($stockRows as $row)
                    @php
                        $lotTypeKey = $row['lot_type'] === 'Lô NCC' ? 'supplier' : 'internal';
                        $lotHistoryId = 'stock-product-lot-history-' . $lotTypeKey . '-' . $row['lot_id'];
                        $lotTypeClass = $row['lot_type'] === 'Lô NCC'
                            ? 'border-sky-200 bg-sky-50 text-sky-700'
                            : 'border-violet-200 bg-violet-50 text-violet-700';
                        $statusClass = match($row['status']) {
                            'Hết HSD' => 'bg-rose-50 text-rose-700 border-rose-200',
                            'Sắp hết HSD' => 'bg-amber-50 text-amber-700 border-amber-200',
                            'Còn HSD' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            default => 'bg-slate-100 text-slate-600 border-slate-200',
                        };
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="p-2.5 border-r"><span class="inline-flex rounded border px-2 py-1 text-[10px] font-semibold {{ $lotTypeClass }}">{{ $row['lot_type'] }}</span></td>
                        <td class="p-2.5 border-r font-mono font-semibold">
                            <button type="button" class="text-blue-700 hover:underline" data-product-lot-movements data-movements-url="{{ route('warehouse.stock.lot-movements') }}" data-product-id="{{ $row['product_id'] }}" data-lot-type="{{ $lotTypeKey }}" data-lot-id="{{ $row['lot_id'] }}" aria-expanded="false" aria-controls="{{ $lotHistoryId }}">{{ $row['lot_code'] ?: '---' }}</button>
                        </td>
                        <td class="p-2.5 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($row['initial_quantity']) }} {{ $row['product_unit'] }}</td>
                        <td class="p-2.5 border-r text-right font-mono text-rose-700">{{ \App\Support\QuantityFormatter::format($row['adjusted_quantity']) }} {{ $row['product_unit'] }}</td>
                        <td class="p-2.5 border-r text-right font-mono font-bold text-emerald-700">{{ \App\Support\QuantityFormatter::format($row['quantity']) }} {{ $row['product_unit'] }}</td>
                        <td class="p-2.5 border-r text-right font-mono">{{ \App\Support\QuantityFormatter::format($row['reserved_quantity']) }} {{ $row['product_unit'] }}</td>
                        <td class="p-2.5 border-r text-right font-mono font-bold text-emerald-700">{{ \App\Support\QuantityFormatter::format($row['available_quantity']) }} {{ $row['product_unit'] }}</td>
                        <td class="p-2.5 border-r font-mono">{{ $row['mfg_date'] ? date('d/m/Y', strtotime($row['mfg_date'])) : '---' }}</td>
                        <td class="p-2.5 border-r font-mono">{{ $row['exp_date'] ? date('d/m/Y', strtotime($row['exp_date'])) : '---' }}</td>
                        <td class="p-2.5 border-r text-[10px]">{{ $row['qa_status'] }}</td>
                        <td class="p-2.5"><span class="inline-block border px-2 py-1 text-[10px] font-semibold {{ $statusClass }}">{{ $row['status'] }}</span></td>
                    </tr>
                    <tr id="{{ $lotHistoryId }}" class="hidden bg-slate-50">
                        <td colspan="11" class="p-3">
                            <div data-product-lot-movement-content class="text-xs text-slate-500">Chưa tải lịch sử thay đổi.</div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="p-8 text-center text-slate-500">Sản phẩm này không có lô phù hợp bộ lọc hiện tại.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-slate-800">Đơn DLT / MIX DLT chờ in và bàn giao nhãn</h2>
                <p class="mt-1 text-xs text-slate-500">Danh sách hiển thị sản phẩm, số nhãn yêu cầu và số lượng còn phải xử lý.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('manual-labels.create') }}" class="bg-blue-700 px-3 py-1.5 text-[10px] font-bold uppercase text-white hover:bg-blue-600">In nhãn không theo đơn</a>
                <a href="{{ route('manual-labels.history') }}" class="bg-slate-800 px-3 py-1.5 text-[10px] font-bold uppercase text-white hover:bg-slate-700">Lịch sử in nhãn</a>
            </div>
        </div>
    </x-slot>

    <div class="py-3">
        <div class="mx-auto max-w-7xl space-y-3 px-2">
            @if($pending->isEmpty())
                <div class="border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                    Hiện không có đơn DLT hoặc dòng DLT trong đơn MIX nào đang chờ in hay bàn giao nhãn.
                </div>
            @else
                <div class="overflow-x-auto border border-slate-300 bg-white">
                    <table class="w-full min-w-[1100px] border-collapse text-left text-xs">
                        <thead class="bg-slate-100 text-[10px] uppercase text-slate-600">
                            <tr>
                                <th class="p-3">Đơn hàng</th>
                                <th class="p-3">Sản phẩm DLT</th>
                                <th class="p-3 text-right">Nhãn yêu cầu</th>
                                <th class="p-3">Tiến độ</th>
                                <th class="p-3">Cần xử lý</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($pending as $row)
                                @php
                                    $order = $row['order'];
                                    $item = $row['item'];
                                @endphp
                                <tr>
                                    <td class="p-3">
                                        <a href="{{ route('orders.show', $order) }}" class="font-mono font-semibold text-blue-700 hover:underline">{{ $order->order_code }}</a>
                                        <div class="mt-1 text-slate-500">{{ $order->order_type === 'MIX' ? 'Đơn MIX' : 'Đơn DLT' }} · {{ $order->customer->name ?? '---' }}</div>
                                    </td>
                                    <td class="p-3 font-semibold">
                                        {{ $item->rawMaterial->name ?? 'Không tìm thấy tên dược liệu' }}
                                        @if($row['lots']->isNotEmpty())
                                            <div class="mt-1 text-[10px] font-normal text-slate-500">
                                                Lô đã xuất: {{ $row['lots']->map(fn ($lot) => ($lot['batch'] ?? '---') . ' (' . \App\Support\QuantityFormatter::format($lot['quantity'] ?? 0) . ')')->implode(', ') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="p-3 text-right font-mono">{{ $row['required'] > 0 ? number_format($row['required']) : 'Chưa khai báo' }}</td>
                                    <td class="p-3">
                                        @if($row['required'] > 0)
                                                    <div>{{ number_format($row['printed']) }} / {{ number_format($row['required']) }} đã in</div>
                                            <div class="mt-1 text-slate-500">{{ number_format($row['delivered']) }} / {{ number_format($row['required']) }} đã bàn giao</div>
                                        @else
                                            <span class="font-semibold text-rose-700">Chưa khai báo số nhãn cần in</span>
                                        @endif
                                    </td>
                                    <td class="space-y-1 p-3">
                                        @if($item->material_export_status === 'exported' && ($row['required'] < 1 || $row['remaining_to_print'] > 0))
                                            <form method="POST" action="{{ route('manual-labels.pending.print', [$order, $item]) }}" target="_blank" class="min-w-[320px] space-y-2 rounded border border-slate-200 bg-slate-50 p-2">
                                                @csrf
                                                <div class="grid grid-cols-2 gap-2">
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">QCĐG / khối lượng nhãn *</label>
                                                        <input name="labels[{{ $item->id }}][net_weight]" value="{{ old('labels.'.$item->id.'.net_weight') }}" placeholder="Ví dụ: 1 kg hoặc 500 g" required class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.net_weight')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Số lượng nhãn cần in *</label>
                                                        <input type="number" name="labels[{{ $item->id }}][copies_count]" value="{{ old('labels.'.$item->id.'.copies_count', $row['required'] > 0 ? min(1000, $row['remaining_to_print']) : '') }}" min="1" max="{{ $row['required'] > 0 ? min(1000, $row['remaining_to_print']) : 1000 }}" required class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.copies_count')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Loại nhãn *</label>
                                                        <select name="labels[{{ $item->id }}][label_type]" required class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                            <option value="dl_n" @selected(old('labels.'.$item->id.'.label_type', 'dl_n') === 'dl_n')>Dược liệu trong nước</option>
                                                            <option value="dl_b" @selected(old('labels.'.$item->id.'.label_type') === 'dl_b')>Dược liệu nhập khẩu</option>
                                                        </select>
                                                        @error('labels.'.$item->id.'.label_type')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Số lô *</label>
                                                        <input name="labels[{{ $item->id }}][batch]" value="{{ old('labels.'.$item->id.'.batch', $row['batch']) }}" required maxlength="100" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.batch')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Tên khoa học</label>
                                                        <input name="labels[{{ $item->id }}][scientific_name]" value="{{ old('labels.'.$item->id.'.scientific_name', $row['scientific_name']) }}" maxlength="255" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.scientific_name')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Bộ phận dùng</label>
                                                        <input name="labels[{{ $item->id }}][part_used]" value="{{ old('labels.'.$item->id.'.part_used', $row['part_used']) }}" maxlength="255" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.part_used')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">NSX (dd/mm/yyyy)</label>
                                                        <input name="labels[{{ $item->id }}][mfg_date]" value="{{ old('labels.'.$item->id.'.mfg_date', \App\Services\ManualLabelOrders::dateForDisplay($row['mfg_date'])) }}" placeholder="dd/mm/yyyy" maxlength="32" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.mfg_date')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">HSD (dd/mm/yyyy)</label>
                                                        <input name="labels[{{ $item->id }}][exp_date]" value="{{ old('labels.'.$item->id.'.exp_date', \App\Services\ManualLabelOrders::dateForDisplay($row['exp_date'])) }}" placeholder="dd/mm/yyyy" maxlength="32" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.exp_date')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Nguồn gốc</label>
                                                        <input name="labels[{{ $item->id }}][origin]" value="{{ old('labels.'.$item->id.'.origin', $row['origin']) }}" maxlength="255" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.origin')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">SĐK / SCB / Số GPNK</label>
                                                        <input name="labels[{{ $item->id }}][registration]" value="{{ old('labels.'.$item->id.'.registration') }}" maxlength="255" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.registration')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Tiêu chuẩn chất lượng</label>
                                                        <input name="labels[{{ $item->id }}][standard]" value="{{ old('labels.'.$item->id.'.standard') }}" maxlength="255" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.standard')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div class="col-span-2">
                                                        <label class="block text-[10px] font-semibold text-slate-600">Nội dung mã QR</label>
                                                        <input name="labels[{{ $item->id }}][qr_content]" value="{{ old('labels.'.$item->id.'.qr_content') }}" maxlength="1000" placeholder="Link hoặc nội dung; để trống nếu không in mã QR" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.qr_content')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-semibold text-slate-600">Bảo quản</label>
                                                        <input name="labels[{{ $item->id }}][storage]" value="{{ old('labels.'.$item->id.'.storage') }}" maxlength="255" class="mt-1 h-8 w-full border-slate-300 px-2 text-[11px]">
                                                        @error('labels.'.$item->id.'.storage')<p class="mt-1 text-[10px] text-rose-600">{{ $message }}</p>@enderror
                                                    </div>
                                                </div>
                                                <button class="w-full bg-blue-700 px-3 py-1.5 font-bold text-white hover:bg-blue-600">
                                                    In nhãn{{ $row['required'] > 0 ? ' (còn '.number_format($row['remaining_to_print']).')' : ' và chốt số lượng' }}
                                                </button>
                                            </form>
                                        @endif
                                        @if($row['required'] > 0 && $row['remaining_to_deliver'] > 0 && $row['printed'] > 0)
                                            <a href="{{ route('manual-labels.history', ['order_code' => $order->order_code]) }}" class="block font-semibold text-emerald-700 hover:underline">
                                                Ghi nhận / xem bàn giao (còn {{ number_format($row['remaining_to_deliver']) }})
                                            </a>
                                        @endif
                                        @if($row['required'] < 1)
                                            <a href="{{ route('orders.show', $order) }}" class="block font-semibold text-rose-700 hover:underline">Mở đơn để kiểm tra số nhãn</a>
                                        @endif
                                        @if($item->material_export_status !== 'exported')
                                            <span class="block text-amber-700">Đang chờ Kho xuất dược liệu</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>

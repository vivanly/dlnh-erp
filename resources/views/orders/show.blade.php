<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
                <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">
                    Chi Tiết Đơn Hàng: <span class="font-mono text-blue-600">{{ $order->order_code }}</span>
                </h2>
                @php
                    $orderStatusLabel = [
                        'draft' => 'Nháp · chờ gửi duyệt',
                        'pending_sales_approval' => 'Chờ GĐ Kinh doanh duyệt',
                        'sales_rejected' => 'Kinh doanh từ chối',
                        'pending_warehouse_check' => 'Chờ Kho kiểm tồn',
                        'pending_material_issue' => 'Chờ Kho xuất nguyên liệu',
                        'pending_planning' => 'Chờ Kế hoạch',
                        'pending_production_approval' => 'Chờ duyệt kế hoạch sản xuất',
                        'waiting_finished_goods_receipt' => 'Chờ Kho nhập / QC duyệt PKN / QA ban hành lô',
                        'waiting_production' => 'Chờ sản xuất',
                        'processing' => 'Đang sản xuất',
                        'ready_to_ship' => 'Chờ đóng gói / giao',
                        'completed' => 'Hoàn tất',
                        'cancelled' => 'Đã hủy',
                    ][$order->status] ?? $order->status;
                @endphp
                <span class="px-2.5 py-0.5 bg-amber-50 text-amber-700 border border-amber-200 rounded-none text-xs font-semibold uppercase">{{ $orderStatusLabel }}</span>
                @if($order->order_type !== 'DLT')
                @php
                    $lotStatus = $order->lot_assignment_status;
                    $lotStatusClass = $lotStatus === 'Đã phân lô'
                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                        : ($lotStatus === 'Phân lô một phần'
                            ? 'bg-amber-50 text-amber-700 border-amber-200'
                            : 'bg-slate-50 text-slate-600 border-slate-200');
                @endphp
                <span class="px-2.5 py-0.5 border rounded-none text-xs font-semibold {{ $lotStatusClass }}">
                    {{ $lotStatus }}
                </span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('orders.print', $order) }}" target="_blank" rel="noopener" class="px-3 py-1.5 bg-blue-700 hover:bg-blue-800 text-white text-xs uppercase font-bold transition">In đơn bán</a>
                @if(auth()->user()?->canSubmitOrders() && in_array($order->status, ['draft', 'sales_rejected'], true))
                    <form action="{{ route('orders.submit-sales', $order) }}" method="POST" data-confirm="Gửi đơn hàng này lên Giám đốc Kinh doanh duyệt?">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 bg-amber-600 text-white text-xs uppercase font-bold">Gửi duyệt</button>
                    </form>
                @endif
                @if($order->order_type !== 'DLT' && !$order->isEditLockedAfterProgress() && ($canManageLockedOrders || (auth()->user()?->isSalesDepartment() && in_array($order->status, ['draft', 'sales_rejected'], true))))
                    <a href="{{ route('orders.edit', $order->id) }}" class="erp-action-edit-button text-xs uppercase">
                        Sửa Đơn Hàng
                    </a>
                @endif
                <a href="{{ route('orders.index') }}" class="px-3 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs uppercase font-bold rounded-none transition">
                    Quay lại danh sách
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-3">

            @if(session('success'))
                <div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-emerald-900 text-xs rounded-none">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-rose-900 text-xs rounded-none">{{ session('error') }}</div>
            @endif
            @if($order->status === 'waiting_finished_goods_receipt')
                <div class="border-l-4 border-amber-500 bg-amber-50 p-3 text-xs text-amber-900">
                    Đơn chờ xử lý thành phẩm: Kho nhập, QC duyệt phiếu kiểm nghiệm và QA ban hành lô trước khi Kho chọn hàng đủ điều kiện.
                </div>
            @endif

            @if(isset($stockIssues) && $stockIssues->isNotEmpty())
                <section class="border border-slate-300 bg-white p-3 text-xs">
                    <h3 class="font-bold uppercase text-slate-700">Phiếu xuất kho</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach($stockIssues as $issue)
                            <a href="{{ route('warehouse.stock-issues.print', $issue) }}" target="_blank" rel="noopener" class="border border-blue-300 px-3 py-2 text-blue-800 hover:bg-blue-50">{{ $issue->document_number }} · {{ $issue->created_at->format('d/m/Y H:i') }}</a>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="border border-slate-300 bg-white p-3">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                    <h3 class="font-bold text-xs uppercase tracking-wider text-slate-700">Tiến độ xử lý đơn hàng</h3>
                    <span class="text-[10px] text-slate-500">Theo chứng từ liên quan; lô sản xuất bù không mặc nhiên là lô giao</span>
                </div>
                <ol class="grid grid-cols-1 gap-1 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach($orderProgress as $stage)
                        @php
                            [$stageLabel, $stageClasses] = match($stage['state']) {
                                'completed' => ['Hoàn tất', 'border-emerald-500 bg-emerald-50 text-emerald-800'],
                                'active' => ['Đang xử lý', 'border-blue-500 bg-blue-50 text-blue-800'],
                                'rejected' => ['Bị từ chối', 'border-rose-500 bg-rose-50 text-rose-800'],
                                'skipped' => ['Không áp dụng', 'border-slate-300 bg-slate-50 text-slate-500'],
                                default => ['Đang chờ', 'border-slate-300 bg-white text-slate-500'],
                            };
                        @endphp
                        <li class="border-l-4 {{ $stageClasses }} px-2 py-1.5">
                            <div class="flex items-start justify-between gap-2">
                                <h4 class="text-xs font-bold text-slate-800">{{ $stage['title'] }}</h4>
                                <span class="shrink-0 text-[9px] font-bold uppercase">{{ $stageLabel }}</span>
                            </div>
                            @if($stage['at'] || $stage['by'])
                                <p class="mt-1 text-[10px] text-slate-600">
                                    @if($stage['at']){{ $stage['at']->format('d/m/Y H:i') }}@endif
                                    @if($stage['at'] && $stage['by']) · @endif
                                    @if($stage['by'])Người thực hiện: {{ $stage['by'] }}@endif
                                </p>
                            @endif
                            @if($stage['detail'])
                                <p class="mt-1 text-[10px] text-slate-600">{{ $stage['detail'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>

            <!-- 1. THÔNG TIN TỔNG QUAN ĐƠN HÀNG -->
            <div class="bg-white border border-slate-300 rounded-none p-4 shadow-none">
                <h3 class="font-bold text-xs text-slate-700 uppercase tracking-wider mb-3 pb-2 border-b border-slate-200">
                    1. Thông tin chung đơn hàng
                </h3>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Mã Đơn Hàng:</span>
                        <span class="font-mono font-bold text-blue-600 text-sm">{{ $order->order_code }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Mã Khách Hàng:</span>
                        <span class="font-mono font-semibold text-slate-800">{{ $order->customer->code ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Khách Hàng:</span>
                        <span class="font-bold text-slate-900 text-sm">{{ $order->customer->name ?? 'N/A' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Địa Chỉ:</span>
                        <span class="font-mono font-semibold text-slate-800">{{ $order->customer->address ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Loại Đơn Hàng:</span>
                        <span class="font-medium text-slate-800">{{ $order->order_type }} · {{ $order->order_type_label }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Ngày Nhận Đơn:</span>
                        <span class="font-mono font-bold text-slate-800">{{ $order->order_date ? date('d/m/Y', strtotime($order->order_date)) : '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Dự Kiến Giao Hàng:</span>
                        <span class="font-mono font-bold text-slate-800">{{ $order->delivery_date ? date('d/m/Y', strtotime($order->delivery_date)) : '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Tỉnh / Thành Phố:</span>
                        <span class="font-medium text-slate-800">{{ $order->province_city ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500e text-[10px] font-bold block">Người Thông Tin / Liên Hệ:</span>
                        <span class="font-medium text-slate-800">{{ $order->contact_person ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Địa Chỉ Khách Hàng:</span>
                        <span class="font-medium text-slate-800">{{ $order->customer->address ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Ghi Chú:</span>
                        <span class="font-medium text-slate-800">{{ $order->notes ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 text-[10px] font-bold block">Giám đốc Kinh doanh duyệt:</span>
                        <span class="font-medium text-slate-800">{{ $order->salesApprovedBy->name ?? ($order->sales_approved_at ? 'Đã duyệt' : 'Chưa duyệt') }}</span>
                        @if($order->sales_approved_at)<span class="block text-[10px] text-slate-500">{{ $order->sales_approved_at->format('d/m/Y H:i') }}</span>@endif
                    </div>
                    @if($order->sales_rejection_reason)
                        <div class="col-span-2 sm:col-span-4 border-l-2 border-rose-500 pl-2">
                            <span class="text-rose-700 text-[10px] font-bold block">Lý do từ chối của Giám đốc Kinh doanh:</span>
                            <span class="font-medium text-rose-800">{{ $order->sales_rejection_reason }}</span>
                        </div>
                    @endif
                    @if($order->warehouse_stock_checked_at)
                        <div>
                            <span class="text-slate-500 text-[10px] font-bold block">Kho xác nhận tồn:</span>
                            <span class="font-medium text-slate-800">{{ $order->warehouseStockCheckedBy->name ?? 'Nhân viên Kho' }} · {{ $order->warehouse_stock_checked_at->format('d/m/Y H:i') }}</span>
                        </div>
                    @endif
                </div>
            </div>

            <!-- 2. DANH MỤC VỊ THUỐC DƯỢC LIỆU YÊU CẦU -->
            <div class="bg-white border border-slate-300 rounded-none shadow-none">
                <div class="p-3 bg-slate-100 border-b border-slate-300 flex items-center justify-between">
                    <h3 class="font-bold text-xs text-slate-700 uppercase tracking-wider">
                        2. Danh mục vị thuốc dược liệu yêu cầu
                    </h3>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse whitespace-nowrap">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-300 text-[11px] font-bold text-slate-700">
                                <th class="py-2.5 px-3 border-r border-slate-300 w-12 text-center">STT</th>
                                <th class="py-2.5 px-3 border-r border-slate-300">Dược liệu / Vị Thuốc</th>
                                <th class="py-2.5 px-3 border-r border-slate-300">Mã Hàng</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 text-center">Đvt</th>
                                <th class="py-2.5 px-3 border-r border-slate-300">DL / VT</th>
                                <th class="py-2.5 px-3 border-r border-slate-300">Nguồn Gốc</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 text-center">Số Lượng</th>
                                @if($order->order_type !== 'DLT')
                                    <th class="py-2.5 px-3 border-r border-slate-300 text-center">QCĐG</th>
                                    <th class="py-2.5 px-3 border-r border-slate-300 text-center">Thành Phẩm</th>
                                    <th class="py-2.5 px-3 border-r border-slate-300">Yêu Cầu Bào Chế</th>
                                    <th class="py-2.5 px-3 border-r border-slate-300">Mã PPCB</th>
                                @endif
                                <th class="py-2.5 px-3 border-r border-slate-300">{{ $order->order_type === 'DLT' ? 'Lô NCC đã xuất' : 'Lô Kho chọn' }}</th>
                                @if($order->order_type !== 'DLT')
                                    <th class="py-2.5 px-3 border-r border-slate-300">Kho xác nhận tồn</th>
                                @endif
                                <th class="py-2.5 px-3 border-r border-slate-300">Ghi Chú</th>
                                <th class="py-2.5 px-3 text-center">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 text-xs">
                            @forelse($order->items ?? [] as $index => $item)
                                <tr class="hover:bg-blue-50/20 transition">
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono">{{ $index + 1 }}</td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 font-bold text-slate-900">
                                        {{ optional($item->catalog_item)->name ?? $item->product_name ?? 'N/A' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 font-mono text-slate-600">
                                        {{ optional($item->catalog_item)->sku ?? $item->sku ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-center">
                                        {{ $item->unit ?? optional($item->catalog_item)->unit ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200">
                                        {{ $item->classification ?? optional($item->catalog_item)->type ?? optional($item->catalog_item)->classification ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200">
                                        {{ $item->origin ?? optional($item->catalog_item)->origin ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono font-bold">
                                        {{ $item->quantity ?? 0 }}
                                    </td>
                                    @if($order->order_type !== 'DLT')
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono">
                                        {{ $item->packaging_spec ?? 0 }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono font-bold text-blue-600">
                                        {{ $item->finished_quantity ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200">
                                        {{ $item->ten_ppcb ?? optional($item->ppcb)->ten_ppcb ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 font-mono">
                                        {{ optional($item->ppcb)->ma ?? $item->ppcb_ma ?? '-' }}
                                    </td>
                                    @endif
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-xs">
                                        @if($order->order_type === 'DLT')
                                            @forelse($item->saleMovements as $movement)
                                                <div><span class="font-mono font-semibold text-emerald-700">{{ $movement->batch_number ?: '---' }}</span> · {{ number_format((float) $movement->quantity, 4) }} {{ $movement->unit }}</div>
                                            @empty
                                                <span class="text-slate-400">Chưa xuất kho</span>
                                            @endforelse
                                        @else
                                        @php
                                            $lotAllocations = $item->lotAllocations->whereIn('status', ['reserved', 'shipped']);
                                        @endphp
                                        @forelse($lotAllocations as $allocation)
                                            @php
                                                $lot = $allocation->supplierBatch ?? $allocation->finishedBatch;
                                            @endphp
                                            <div class="space-y-1">
                                                <div>
                                                    <span class="text-slate-500 font-bold text-[10px]">{{ $allocation->supplier_batch_id ? 'Lô NCC' : 'Lô nội bộ' }}:</span>
                                                    <span class="font-mono font-semibold text-emerald-700">{{ $lot->batch_number ?? '---' }}</span>
                                                    <span class="text-[10px] text-slate-500">· {{ number_format($allocation->reserved_quantity, 4) }} {{ optional($item->product)->unit ?? '' }}</span>
                                                </div>
                                                <span class="block text-[10px] text-slate-500">Đã gửi {{ number_format((float) $allocation->shipped_quantity, 4) }} · Đang giữ {{ number_format($allocation->status === 'reserved' ? max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity) : 0, 4) }}</span>
                                                @if($allocation->fefo_override_reason)
                                                    <span class="block text-[10px] text-amber-700">Ngoại lệ FEFO: {{ $allocation->fefo_override_reason }}</span>
                                                @endif
                                                @if($allocation->order_priority_override_reason)
                                                    <span class="block text-[10px] text-amber-700">Ưu tiên đơn giao muộn hơn: {{ $allocation->order_priority_override_reason }}</span>
                                                @endif
                                            </div>
                                        @empty
                                            <span class="text-slate-400">Chưa phân lô</span>
                                        @endforelse
                                        @endif
                                    </td>
                                    @if($order->order_type !== 'DLT')
                                    <td class="py-2.5 px-3 border-r border-slate-200">
                                        @if($item->warehouse_stock_confirmed_quantity !== null)
                                            @php
                                                $reservedQuantity = $item->lotAllocations->where('status', 'reserved')->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity));
                                                $stockShortage = max(0, (float) $item->quantity - (float) $item->actual_quantity - $reservedQuantity);
                                            @endphp
                                            <span class="block font-semibold {{ $stockShortage > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                                                {{ $stockShortage > 0 ? 'Thiếu ' . number_format($stockShortage, 4) : 'Đủ hàng' }}
                                            </span>
                                            <span class="block text-[10px] text-slate-500">Kho xác nhận {{ number_format((float) $item->warehouse_stock_confirmed_quantity, 4) }} / cần {{ number_format((float) $item->quantity, 4) }} {{ optional($item->product)->unit ?? '' }}</span>
                                            <span class="block text-[10px] text-slate-500">Lần kiểm gần nhất · Tồn hệ thống lúc kiểm: {{ $item->warehouse_stock_available_quantity !== null ? number_format((float) $item->warehouse_stock_available_quantity, 4) : '---' }}</span>
                                            <span class="block text-[10px] text-slate-500">Hiện giữ {{ number_format((float) $reservedQuantity, 4) }} · Đã gửi {{ number_format((float) $item->actual_quantity, 4) }}</span>
                                        @else
                                            <span class="text-slate-400">Chưa xác nhận</span>
                                        @endif
                                    </td>
                                    @endif
                                    <td class="py-2.5 px-3 border-r border-slate-200">{{ $item->notes ?? '-' }}</td>
                                    <td class="py-2.5 px-3 text-center">
                                        @if(!$order->sales_approved_at && !$order->isApproved() && ($canManageLockedOrders || (auth()->user()?->isSalesDepartment() && in_array($order->status, ['draft', 'sales_rejected'], true))))
                                            <form action="{{ route('order-items.destroy', $item->id) }}" method="POST" data-confirm="{{ 'Bạn có chắc chắn muốn xóa vị thuốc này?' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:text-rose-800 font-semibold">Xóa</button>
                                            </form>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $order->order_type === 'DLT' ? 10 : 15 }}" class="py-6 text-center text-slate-500">Đơn hàng chưa có sản phẩm.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>

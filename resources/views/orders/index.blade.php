<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <h2 class="font-bold text-sm text-slate-800 uppercase tracking-wide">
                    Quản Lý Đơn Bán Hàng
                </h2>
                <span class="px-3 py-1 bg-blue-50 text-blue-700 border border-blue-200 rounded-full text-xs font-semibold">
                    Tổng: {{ $orders->total() ?? count($orders) }} đơn
                </span>
            </div>

            <!-- PHÂN QUYỀN HIỂN THỊ NÚT LẬP ĐƠN -->
            @php $canSubmitOrders = auth()->user()?->canSubmitOrders() ?? false; @endphp

            @if($canSubmitOrders)
                <a href="{{ route('orders.create') }}" data-open-order-create class="erp-action-create-link inline-flex items-center justify-center gap-1.5 px-4 py-2 font-bold text-xs tracking-wide shadow-sm transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path></svg>
                    Lên Đơn Mới
                </a>
            @endif
        </div>
    </x-slot>

    <div class="py-2">
        <div class="max-w-none px-2 space-y-2">
            <!-- THÔNG BÁO THÀNH CÔNG -->
            @if(session('success'))
                <div class="p-3 bg-emerald-50 border-l-4 border-emerald-600 text-emerald-900 text-xs rounded-none flex items-center justify-between">
                    <span class="font-medium">{{ session('success') }}</span>
                    <button type="button" class="text-emerald-700 hover:text-emerald-900 font-bold" onclick="this.parentElement.remove();">&times;</button>
                </div>
            @endif
            @if(session('error'))
                <div class="p-3 bg-rose-50 border-l-4 border-rose-600 text-rose-900 text-xs rounded-none">{{ session('error') }}</div>
            @endif

            <!-- THANH TÌM KIẾM & LỌC -->
            <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <div class="mb-3">
                    <h3 class="text-sm font-bold text-slate-800">Tìm kiếm và lọc đơn hàng</h3>
                    <p class="mt-0.5 text-xs text-slate-500">Lọc theo loại đơn, trạng thái hoặc thông tin đơn hàng.</p>
                </div>
                <form action="{{ route('orders.index') }}" method="GET" class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4 xl:items-end">
                    <div class="xl:col-span-2">
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Từ khóa</label>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Mã đơn, khách hàng hoặc số lô" class="w-full rounded-md border-slate-300 text-sm shadow-sm placeholder:text-slate-400 focus:border-blue-600 focus:ring-blue-600">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Loại đơn hàng</label>
                        <select name="order_type" class="w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600">
                            <option value="">-- Tất cả loại đơn --</option>
                            <option value="DLT" {{ request('order_type') === 'DLT' ? 'selected' : '' }}>DLT · Dược Liệu Thô</option>
                            <option value="DL" {{ request('order_type') === 'DL' ? 'selected' : '' }}>DL · Dược Liệu</option>
                            <option value="DLSC" {{ request('order_type') === 'DLSC' ? 'selected' : '' }}>DLSC · Dược Liệu Sơ Chế</option>
                            <option value="VTCT" {{ request('order_type') === 'VTCT' ? 'selected' : '' }}>VTCT · Vị Thuốc Cổ Truyền</option>
                            <option value="VT" {{ request('order_type') === 'VT' ? 'selected' : '' }}>VT · Vị Thuốc</option>
                            <option value="DLVTCT" {{ request('order_type') === 'DLVTCT' ? 'selected' : '' }}>DLVTCT · Dược liệu + Vị thuốc cổ truyền</option>
                            <option value="DLVT" {{ request('order_type') === 'DLVT' ? 'selected' : '' }}>DLVT · Dược liệu + Vị thuốc</option>
                            <option value="TCT" {{ request('order_type') === 'TCT' ? 'selected' : '' }}>TCT · Thuốc Cổ Truyền</option>
                            <option value="TPCN" {{ request('order_type') === 'TPCN' ? 'selected' : '' }}>TPCN · Thực Phẩm Chức Năng</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-600">Trạng thái</label>
                        <select name="status" class="w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-600 focus:ring-blue-600">
                            <option value="">-- Tất cả trạng thái --</option>
                            <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>Nháp · chờ gửi duyệt</option>
                            <option value="pending_sales_approval" {{ request('status') == 'pending_sales_approval' ? 'selected' : '' }}>Chờ người được chọn duyệt</option>
                            <option value="sales_rejected" {{ request('status') == 'sales_rejected' ? 'selected' : '' }}>Đơn bị trả sửa</option>
                            <option value="pending_warehouse_check" {{ request('status') == 'pending_warehouse_check' ? 'selected' : '' }}>Chờ Kho xác nhận tồn</option>
                            <option value="pending_planning" {{ request('status') == 'pending_planning' ? 'selected' : '' }}>Chờ hoạch định</option>
                            <option value="waiting_finished_goods_receipt" {{ request('status') == 'waiting_finished_goods_receipt' ? 'selected' : '' }}>Chờ Kho nhập / QC duyệt PKN / QA ban hành lô</option>
                            <option value="waiting_production" {{ request('status') == 'waiting_production' ? 'selected' : '' }}>Chờ sản xuất</option>
                            <option value="processing" {{ request('status') == 'processing' ? 'selected' : '' }}>Đang sản xuất</option>
                            <option value="ready_to_ship" {{ request('status') == 'ready_to_ship' ? 'selected' : '' }}>Chờ xuất giao</option>
                            <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>Hoàn thành</option>
                            <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
                        </select>
                    </div>
                    <div class="flex items-center justify-end gap-2 md:col-span-2 xl:col-span-4">
                        <a href="{{ route('orders.index') }}" class="inline-flex items-center justify-center rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                            Xóa bộ lọc
                        </a>
                        <button type="submit" class="inline-flex items-center justify-center rounded-md bg-blue-700 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                            Áp dụng bộ lọc
                        </button>
                    </div>
                </form>
            </div>

            <!-- BẢNG DANH SÁCH ĐƠN HÀNG -->
            <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1100px] text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-200/80 border-b border-slate-300 text-[11px] font-bold text-slate-700 tracking-wider">
                                <th class="py-2.5 px-3 border-r border-slate-300 w-28">Mã Đơn Hàng</th>
                                <th class="py-2.5 px-3 border-r border-slate-300">Khách Hàng</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 w-32">Loại Đơn</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 w-28 text-center">Ngày Nhận</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 w-28 text-center">Hẹn Giao</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 w-28">Tỉnh/Thành</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 w-32">Người Thông Tin</th>
                                <th class="py-2.5 px-3 border-r border-slate-300 w-36 text-center">Trạng Thái / Số Lô</th>
                                <th class="py-2.5 px-3 text-center w-28">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 text-xs text-slate-800 font-normal">
                            @forelse($orders as $order)
                            <tr class="hover:bg-blue-50/20 transition">
                                <td class="py-2.5 px-3 border-r border-slate-200 font-mono font-bold text-slate-900">
                                    <a href="{{ route('orders.show', $order->id) }}" class="text-blue-600 hover:underline">
                                        {{ $order->order_code }}
                                    </a>
                                </td>
                                <td class="py-2.5 px-3 border-r border-slate-200 font-bold text-slate-900">
                                    {{ $order->customer->name ?? 'N/A' }}
                                </td>
                                <td class="py-2.5 px-3 border-r border-slate-200">
                                    {{ $order->order_type_label }}
                                    <span class="mt-0.5 block text-[9px] text-slate-500">{{ $order->sales_channel_label }}</span>
                                </td>
                                <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono">
                                    {{ date('d/m/Y', strtotime($order->order_date)) }}
                                </td>
                                <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono text-slate-600">
                                    {{ date('d/m/Y', strtotime($order->delivery_date)) }}
                                </td>
                                <td class="py-2.5 px-3 border-r border-slate-200">
                                    {{ $order->province_city }}
                                </td>
                                <td class="py-2.5 px-3 border-r border-slate-200 text-slate-600">
                                    {{ $order->contact_person ?? '-' }}
                                </td>
                                <td class="py-2.5 px-3 border-r border-slate-200 text-center">
                                    @php
                                        $lotStatus = $order->lot_assignment_status;
                                        $lotStatusClass = $lotStatus === 'Đã phân lô'
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : ($lotStatus === 'Phân lô một phần'
                                                ? 'bg-amber-50 text-amber-700 border-amber-200'
                                                : 'bg-slate-50 text-slate-600 border-slate-200');
                                    @endphp
                                    <div class="flex flex-col items-center gap-1">
                                        <span class="px-2 py-0.5 border rounded-none text-[10px] font-bold {{ $lotStatusClass }}">
                                            {{ $lotStatus }}
                                        </span>
                                        <span class="text-[9px] text-slate-500">Đơn: {{ [
                                            'draft' => 'Nháp · chờ gửi duyệt',
                                            'pending_sales_approval' => 'Chờ '.($order->salesApprover?->name ?? 'người duyệt đã chọn').' duyệt',
                                            'sales_rejected' => 'Đơn bị trả sửa',
                                            'pending_warehouse_check' => 'Chờ Kho kiểm tồn',
                                            'pending_material_issue' => 'Chờ Kho xuất nguyên liệu',
                                            'pending_planning' => 'Chờ Kế hoạch',
                                            'waiting_finished_goods_receipt' => 'Chờ Kho nhập / QC duyệt PKN / QA ban hành lô',
                                            'waiting_production' => 'Chờ sản xuất',
                                            'processing' => 'Đang sản xuất',
                                            'ready_to_ship' => 'Chờ đóng gói / giao',
                                            'completed' => 'Hoàn tất',
                                            'cancelled' => 'Đã hủy',
                                        ][$order->status] ?? $order->status }}</span>
                                        @if($order->status === 'sales_rejected' && $order->sales_rejection_reason)
                                            <span class="max-w-48 text-[9px] text-rose-700">Lý do: {{ $order->sales_rejection_reason }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-center align-middle">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <a href="{{ route('orders.show', $order->id) }}" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[10px] uppercase tracking-wider rounded-none transition">
                                            Chi tiết
                                        </a>
                                        @if($canSubmitOrders && in_array($order->status, ['draft', 'sales_rejected'], true))
                                            <form action="{{ route('orders.submit-sales', $order) }}" method="POST" class="inline" data-confirm="{{ 'Gửi đơn hàng này cho người duyệt đã chọn?' }}">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 bg-amber-600 hover:bg-amber-700 text-white font-bold text-[10px] uppercase tracking-wider rounded-none transition" title="Gửi duyệt">Gửi duyệt</button>
                                            </form>
                                        @endif
                                        @if($canManageOrderDrafts && !$order->isApproved() && (!in_array($order->status, ['pending_sales_approval', 'pending_warehouse_check', 'pending_planning', 'waiting_finished_goods_receipt', 'waiting_production', 'processing', 'ready_to_ship', 'completed'], true) || $canManageLockedOrders))
                                            <form action="{{ route('orders.destroy', $order->id) }}" method="POST" class="inline" data-confirm="{{ 'Bạn có chắc chắn muốn xóa đơn hàng này?' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="p-1 text-slate-400 hover:text-rose-600 transition" title="Xóa đơn hàng">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="9" class="text-center text-slate-500 py-6 text-xs italic">
                                    Chưa có đơn hàng dược liệu nào trong hệ thống.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- PHÂN TRANG -->
                <div class="p-3 border-t border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <x-per-page-select />
                    @if(method_exists($orders, 'hasPages') && $orders->hasPages())
                        {{ $orders->links() }}
                    @endif
                </div>
            </div>

        </div>
    </div>
    @if($canSubmitOrders)
        @include('shared.order-create-dialog', ['title' => 'Lập đơn bán hàng mới', 'createUrl' => route('orders.create', ['modal' => 1]), 'storageKey' => 'sales-order-create-result'])
    @endif
</x-app-layout>

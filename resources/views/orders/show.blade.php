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
                        'pending_sales_approval' => 'Chờ '.($order->salesApprover?->name ?? 'người duyệt đã chọn').' duyệt',
                        'sales_rejected' => 'Đơn bị trả sửa',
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
                    <form action="{{ route('orders.submit-sales', $order) }}" method="POST" data-confirm="Gửi đơn hàng này cho người duyệt đã chọn?">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 bg-amber-600 text-white text-xs uppercase font-bold">Gửi duyệt</button>
                    </form>
                @endif
                @if($order->order_type !== 'DLT' && !$order->isEditLockedAfterProgress() && ($canManageLockedOrders || (auth()->user()?->isSalesDepartment() && in_array($order->status, ['draft', 'sales_rejected'], true))))
                    <a href="{{ route('orders.edit', $order->id) }}" class="erp-action-edit-button text-xs uppercase">
                        Sửa Đơn Hàng
                    </a>
                @endif
                @if($order->order_type !== 'DLT' && $order->sales_approved_at && !in_array($order->status, ['completed', 'cancelled'], true) && ($canManageLockedOrders || auth()->user()?->isSalesDepartment()))
                    <button type="button" onclick="var m=document.getElementById('sales-change-request'); if(m){m.style.display='flex';document.body.classList.add('overflow-y-hidden')}" class="px-3 py-1.5 border border-amber-600 text-amber-700 text-xs uppercase font-bold hover:bg-amber-50">
                        Điều chỉnh / Hủy
                    </button>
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
            @if($order->order_type !== 'DLT' && $order->sales_approved_at && !in_array($order->status, ['completed', 'cancelled'], true) && ($canManageLockedOrders || auth()->user()?->isSalesDepartment()))
                <div id="sales-change-request" class="fixed inset-0 z-50 items-center justify-center bg-slate-950/45 px-3 py-4" style="display:none" role="dialog" aria-modal="true" aria-labelledby="sales-change-title">
                    <form method="POST" action="{{ route('orders.change-request.store', $order) }}" class="flex shrink-0 flex-col overflow-hidden border border-slate-300 bg-white shadow-2xl" style="box-sizing:border-box;width:min(1160px,calc(100vw - 24px));height:min(700px,calc(100vh - 32px))">
                        @csrf
                        <div class="flex shrink-0 items-center justify-between border-b border-slate-300 bg-slate-50 px-4 py-3">
                            <div>
                                <h3 id="sales-change-title" class="text-sm font-bold uppercase text-slate-800">Phiếu điều chỉnh / hủy đơn bán</h3>
                                <p class="mt-0.5 text-[10px] text-slate-500">Đơn gốc: <span class="font-mono font-bold text-blue-700">{{ $order->order_code }}</span></p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="var m=document.getElementById('sales-change-request'); if(m){m.style.display='none';document.body.classList.remove('overflow-y-hidden')}" class="border border-slate-300 bg-white px-3 py-2 text-xs font-bold uppercase text-slate-700 hover:bg-slate-100">Quay lại</button>
                                <button type="submit" class="bg-amber-700 px-4 py-2 text-xs font-bold uppercase text-white hover:bg-amber-800">Gửi duyệt điều chỉnh</button>
                            </div>
                        </div>
                        <div class="min-h-0 flex-1 overflow-x-hidden overflow-y-auto" style="min-height:0;flex:1 1 0%;overscroll-behavior:contain">
                            <div class="grid grid-cols-1 gap-2 border-b border-slate-200 p-3 md:grid-cols-[180px_1fr]">
                                <label class="text-[11px] font-bold text-slate-700">Loại yêu cầu
                                    <select name="request_type" onchange="var f=document.getElementById('sales-change-adjust-fields'); if(f) f.classList.toggle('hidden', this.value !== 'adjust')" class="mt-1 block w-full border-slate-300 py-1.5 text-xs">
                                        <option value="adjust">Điều chỉnh đơn</option>
                                        <option value="cancel">Hủy toàn bộ đơn</option>
                                    </select>
                                </label>
                                <label class="text-[11px] font-bold text-slate-700">Lý do <span class="text-rose-600">*</span>
                                    <input name="reason" required minlength="10" maxlength="1000" class="mt-1 block w-full border-slate-300 py-1.5 text-xs" placeholder="Nhập lý do điều chỉnh/hủy">
                                </label>
                            </div>

                            <div id="sales-change-adjust-fields" class="p-3">
                                <div class="grid grid-cols-1 gap-2 border border-slate-200 bg-slate-50 p-2 md:grid-cols-3">
                                    <label class="text-[10px] font-bold text-slate-700">Ngày giao dự kiến
                                        <input type="date" name="delivery_date" required value="{{ $order->delivery_date }}" class="mt-1 block w-full border-slate-300 py-1 text-xs">
                                    </label>
                                    <label class="text-[10px] font-bold text-slate-700">Tỉnh / Thành phố
                                        <input type="text" name="province_city" required maxlength="255" value="{{ $order->province_city }}" class="mt-1 block w-full border-slate-300 py-1 text-xs">
                                    </label>
                                    <label class="text-[10px] font-bold text-slate-700">Người liên hệ
                                        <input type="text" name="contact_person" maxlength="255" value="{{ $order->contact_person }}" class="mt-1 block w-full border-slate-300 py-1 text-xs">
                                    </label>
                                    <label class="text-[10px] font-bold text-slate-700 md:col-span-3">Ghi chú chung
                                        <input type="text" name="notes" maxlength="1000" value="{{ $order->notes }}" class="mt-1 block w-full border-slate-300 py-1 text-xs">
                                    </label>
                                </div>

                                <div class="mt-3 border border-slate-300">
                                    <div class="flex items-center justify-between border-b border-slate-300 bg-slate-100 px-3 py-2">
                                        <h4 class="text-[11px] font-bold uppercase text-slate-700">Dòng sản phẩm hiện có</h4>
                                        <button type="button" id="add-change-item" class="border border-blue-300 bg-blue-50 px-3 py-1.5 text-[10px] font-bold uppercase text-blue-700 hover:bg-blue-100">Thêm dòng</button>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full border-collapse text-xs">
                                    <thead><tr class="border-b border-slate-200 bg-slate-50 text-[9px] uppercase text-slate-600"><th class="w-8 px-2 py-1.5 text-center">Xóa</th><th class="min-w-44 px-2 py-1.5 text-left">Hàng hóa</th><th class="w-28 px-2 py-1.5 text-right">Số lượng</th><th class="w-28 px-2 py-1.5 text-right">QCĐG / quy cách</th><th class="w-28 px-2 py-1.5 text-right">Thành phẩm dự kiến</th><th class="min-w-40 px-2 py-1.5 text-left">Ghi chú</th></tr></thead>
                                    <tbody id="change-existing-items">
                                    @foreach($order->items as $item)
                                        <tr class="border-b">
                                            <td class="px-2 py-1.5 text-center"><input type="checkbox" name="removed_items[]" value="{{ $item->id }}" class="h-4 w-4 border-slate-300 text-rose-700"></td>
                                            <td class="px-2 py-1.5">
                                                <strong class="block text-slate-800">{{ $item->catalog_item->name ?? $item->product->name ?? 'Hàng hóa' }}</strong>
                                                <span class="block font-mono text-[9px] text-slate-500">{{ $item->catalog_item->sku ?? $item->product->sku ?? '' }}</span>
                                            </td>
                                            <td class="px-2 py-1.5 text-right"><input type="number" name="quantities[{{ $item->id }}]" min="0.01" step="0.01" required value="{{ $item->quantity }}" class="w-full border-slate-300 py-1 text-right"></td>
                                            <td class="px-2 py-1.5 text-right"><input type="number" name="packaging_specs[{{ $item->id }}]" min="0" step="0.01" value="{{ $item->packaging_spec }}" class="w-full border-slate-300 py-1 text-right"></td>
                                            <td class="px-2 py-1.5 text-right"><input type="number" name="finished_quantities[{{ $item->id }}]" min="0" step="0.01" value="{{ $item->finished_quantity }}" class="w-full border-slate-300 py-1 text-right"></td>
                                            <td class="px-2 py-1.5"><input type="text" name="item_notes[{{ $item->id }}]" maxlength="500" value="{{ $item->notes }}" class="w-full border-slate-300 py-1"></td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                                    </div>
                                </div>
                                <div class="mt-3 border border-slate-300">
                                    <div class="border-b border-slate-300 bg-slate-100 px-3 py-2 text-[11px] font-bold uppercase text-slate-700">Dòng sản phẩm mới</div>
                                    <div class="overflow-x-auto">
                                <table class="w-full border-collapse text-xs">
                                    <thead><tr class="border-b border-slate-200 bg-slate-50 text-[9px] uppercase text-slate-600"><th class="min-w-44 px-2 py-1.5 text-left">Sản phẩm</th><th class="w-28 px-2 py-1.5 text-right">Số lượng</th><th class="w-28 px-2 py-1.5 text-right">Quy cách</th><th class="w-28 px-2 py-1.5 text-right">Thành phẩm</th><th class="w-40 px-2 py-1.5 text-left">PPCB</th><th class="min-w-40 px-2 py-1.5 text-left">Ghi chú</th><th class="w-12 px-2 py-1.5"></th></tr></thead>
                                    <tbody id="change-new-items"></tbody>
                                </table>
                                    </div>
                                </div>
                                <template id="change-new-item-template">
                                    <tr class="border-b border-slate-200">
                                        <td class="p-2">
                                            <select name="" required class="w-full border-slate-300 py-1 text-xs">
                                                <option value="">Chọn sản phẩm</option>
                                                @foreach($changeProducts as $product)
                                                    <option value="{{ $product->id }}" data-ppcb-id="{{ $product->ppcb_id }}" data-unit="{{ $product->unit }}">{{ $product->name }} · {{ $product->sku }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="px-2 py-1"><input name="" type="number" min="0.01" step="0.01" required class="w-full border-slate-300 py-1 text-right"></td>
                                        <td class="px-2 py-1"><input name="" type="number" min="0" step="0.01" class="w-full border-slate-300 py-1 text-right"></td>
                                        <td class="px-2 py-1"><input name="" type="number" min="0" step="0.01" class="w-full border-slate-300 py-1 text-right"></td>
                                        <td class="p-2">
                                            <select name="" class="w-full border-slate-300 py-1 text-xs">
                                                <option value="">PPCB mặc định</option>
                                                @foreach($changePpcbs as $ppcb)
                                                    <option value="{{ $ppcb->id }}">{{ $ppcb->ma ? $ppcb->ma.' · ' : '' }}{{ $ppcb->ten_ppcb }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="px-2 py-1"><input name="" type="text" maxlength="500" class="w-full border-slate-300 py-1"></td>
                                        <td class="p-2 text-center"><button type="button" class="remove-change-item text-rose-700">Xóa</button></td>
                                    </tr>
                                </template>
                            </div>
                        </div>
                        </div>
                        <script>
                        (() => {
                            const button = document.getElementById('add-change-item');
                            const container = document.getElementById('change-new-items');
                            const template = document.getElementById('change-new-item-template');
                            if (!button || !container || !template) return;
                            button.addEventListener('click', () => {
                                const index = container.querySelectorAll('tr').length;
                                const row = template.content.firstElementChild.cloneNode(true);
                                const selects = row.querySelectorAll('select');
                                const inputs = row.querySelectorAll('input');
                                if (selects[0]) selects[0].name = `new_items[${index}][product_id]`;
                                if (selects[1]) selects[1].name = `new_items[${index}][ppcb_id]`;
                                if (inputs[0]) inputs[0].name = `new_items[${index}][quantity]`;
                                if (inputs[1]) inputs[1].name = `new_items[${index}][packaging_spec]`;
                                if (inputs[2]) inputs[2].name = `new_items[${index}][finished_quantity]`;
                                if (inputs[3]) inputs[3].name = `new_items[${index}][notes]`;
                                if (selects[0] && selects[1]) {
                                    selects[0].addEventListener('change', () => {
                                        const option = selects[0].selectedOptions[0];
                                        selects[1].value = option && option.dataset.ppcbId ? option.dataset.ppcbId : '';
                                    });
                                }
                                const remove = row.querySelector('.remove-change-item');
                                if (remove) remove.addEventListener('click', () => row.remove());
                                container.appendChild(row);
                            });
                        })();
                        </script>
                        <div class="flex shrink-0 justify-end gap-2 border-t border-slate-300 bg-slate-50 px-4 py-3">
                            <span class="text-[10px] text-slate-500">Thông tin điều chỉnh chỉ áp dụng sau khi được phê duyệt.</span>
                        </div>
                    </form>
                </div>
            @endif

            @if($order->changeRequests->isNotEmpty())
                <section class="border border-slate-300 bg-white p-3">
                    <h3 class="mb-2 border-b border-slate-200 pb-2 text-xs font-bold uppercase text-slate-700">Lịch sử điều chỉnh / hủy đơn</h3>
                    <div class="space-y-2">
                        @foreach($order->changeRequests as $changeRequest)
                            <article class="border border-slate-200 p-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                            <span class="font-bold">{{ $changeRequest->change_code }} · {{ $changeRequest->request_type === 'cancel' ? 'Yêu cầu hủy đơn' : 'Yêu cầu điều chỉnh đơn' }}</span>
                                        <span class="ml-2 text-slate-500">{{ $changeRequest->created_at->format('d/m/Y H:i') }} · {{ $changeRequest->requester->name ?? '-' }}</span>
                                    </div>
                                    <span class="border px-2 py-1 font-bold {{ $changeRequest->status === 'approved' ? 'border-emerald-300 bg-emerald-50 text-emerald-700' : ($changeRequest->status === 'rejected' ? 'border-rose-300 bg-rose-50 text-rose-700' : 'border-amber-300 bg-amber-50 text-amber-700') }}">
                                        {{ $changeRequest->status === 'approved' ? 'Đã duyệt' : ($changeRequest->status === 'rejected' ? 'Đã từ chối' : 'Chờ duyệt') }}
                                    </span>
                                </div>
                                <p class="mt-2"><span class="font-bold">Lý do:</span> {{ $changeRequest->reason }}</p>
                                @if($changeRequest->rejection_reason)
                                    <p class="mt-1 text-rose-700"><span class="font-bold">Lý do từ chối:</span> {{ $changeRequest->rejection_reason }}</p>
                                @endif
                                @if($changeRequest->status === 'pending' && $canApproveChangeRequests)
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('orders.change-request.approve', $changeRequest) }}" class="director-approval-action">
                                            @csrf
                                            <button type="submit" class="bg-emerald-700 px-3 py-1.5 font-bold uppercase text-white">Phê duyệt</button>
                                        </form>
                                        <form method="POST" action="{{ route('orders.change-request.reject', $changeRequest) }}" class="director-approval-action flex gap-2">
                                            @csrf
                                            <input name="rejection_reason" required minlength="5" maxlength="1000" class="rounded border-slate-300 text-xs" placeholder="Lý do từ chối">
                                            <button type="submit" class="bg-rose-700 px-3 py-1.5 font-bold uppercase text-white">Từ chối</button>
                                        </form>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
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

            @if($order->hasShippedQuantity() || $order->returns->isNotEmpty())
                @php
                    $hasPendingShortage = $order->hasPendingDeliveryShortage();
                @endphp
                <section class="border border-blue-300 bg-white p-3 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                        <h3 class="font-bold uppercase text-slate-800">Giao hàng, hàng khách trả và giao bù</h3>
                        @if($hasPendingShortage)
                            <span class="border border-amber-300 bg-amber-50 px-2 py-1 font-bold text-amber-900">Còn hàng thiếu chờ giao bù · chưa thể khóa đơn</span>
                        @elseif($order->hasUnshippedQuantity())
                            <span class="border border-amber-300 bg-amber-50 px-2 py-1 font-bold text-amber-900">Kho còn hàng chưa xuất gửi · chưa thể khóa đơn</span>
                        @elseif(! $order->delivery_confirmed_at)
                            <span class="border border-blue-300 bg-blue-50 px-2 py-1 font-bold text-blue-800">Kinh doanh · chờ xác nhận giao</span>
                        @elseif(! $order->locked_at)
                            <span class="border border-blue-300 bg-blue-50 px-2 py-1 font-bold text-blue-800">Kinh doanh · chờ khóa đơn</span>
                        @elseif($order->locked_at)
                            <span class="border border-emerald-300 bg-emerald-50 px-2 py-1 font-bold text-emerald-800">Đã khóa đơn</span>
                        @endif
                    </div>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full min-w-[760px] border-collapse text-left text-[10px]">
                            <thead><tr class="bg-slate-100 text-slate-600"><th class="border border-slate-200 p-2">Mặt hàng</th><th class="border border-slate-200 p-2">Kho đã xuất giao</th><th class="border border-slate-200 p-2">Đã nhận đạt lúc giao</th><th class="border border-slate-200 p-2">Khách trả sau giao</th><th class="border border-slate-200 p-2">Giao bù và hàng còn thiếu</th></tr></thead>
                            <tbody>
                                @foreach($order->items as $item)
                                    @php
                                        $deliveryOutcome = $order->deliveryItemOutcomes->firstWhere('order_item_id', $item->id);
                                        $itemReturns = $order->returns->flatMap->items->where('order_item_id', $item->id);
                                        $reportedReturnQuantity = $itemReturns->sum(fn ($returnItem) => (float) $returnItem->reported_quantity);
                                        $receivedReturnQuantity = $itemReturns->sum(fn ($returnItem) => (float) $returnItem->quantity);
                                        $redeliveryPlanned = (float) ($deliveryOutcome?->redelivery_quantity ?? 0);
                                        $redeliveryFulfilled = (float) ($deliveryOutcome?->redelivery_fulfilled_quantity ?? 0);
                                        $itemUnit = $item->unit ?? $item->product?->unit ?? $item->rawMaterial?->unit;
                                    @endphp
                                    <tr>
                                        <td class="border border-slate-200 p-2 font-semibold">{{ $item->rawMaterial?->name ?? $item->product?->name ?? $item->product_name ?? 'Mặt hàng' }}</td>
                                        <td class="border border-slate-200 p-2">{{ \App\Support\QuantityFormatter::format($item->actual_quantity) }} {{ $itemUnit }}</td>
                                        <td class="border border-slate-200 p-2">{{ \App\Support\QuantityFormatter::format($deliveryOutcome?->accepted_quantity ?? 0) }} {{ $itemUnit }}</td>
                                        <td class="border border-slate-200 p-2">
                                            <span class="block">Khách báo: {{ \App\Support\QuantityFormatter::format($reportedReturnQuantity) }} {{ $itemUnit }}</span>
                                            <span class="block">Kho nhận: {{ \App\Support\QuantityFormatter::format($receivedReturnQuantity) }} {{ $itemUnit }}</span>
                                        </td>
                                        <td class="border border-slate-200 p-2">
                                            <span class="block">Đã giao bù: {{ \App\Support\QuantityFormatter::format($redeliveryFulfilled) }} {{ $itemUnit }}</span>
                                            <span class="block">Còn thiếu chờ giao bù: {{ \App\Support\QuantityFormatter::format(max(0, $redeliveryPlanned - $redeliveryFulfilled)) }} {{ $itemUnit }}</span>
                                            @if($deliveryOutcome?->note)<span class="mt-1 block whitespace-pre-line text-slate-500">{{ $deliveryOutcome->note }}</span>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @foreach($order->returns as $customerReturn)
                        @foreach($customerReturn->items as $returnItem)
                            <p class="mt-2 border-t border-amber-200 pt-2 text-[10px] text-amber-900">
                                <strong>{{ $returnItem->orderItem?->rawMaterial?->name ?? $returnItem->orderItem?->product?->name ?? 'Mặt hàng' }}</strong>
                                · Phiếu trả #{{ $customerReturn->id }}
                                · Khách báo trả {{ \App\Support\QuantityFormatter::format($returnItem->reported_quantity) }}
                                · Kho nhận {{ \App\Support\QuantityFormatter::format($returnItem->quantity) }}
                                · Lý do khách trả: {{ $returnItem->return_reason ?: 'Chưa ghi lý do' }}
                            </p>
                        @endforeach
                    @endforeach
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
                        <span class="text-slate-500 text-[10px] font-bold block">Phân luồng / Người duyệt:</span>
                        <span class="font-medium text-slate-800">{{ $order->sales_channel_label }} · {{ $order->salesApprover->name ?? 'Chưa chọn' }}</span>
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
                        <span class="text-slate-500 text-[10px] font-bold block">Người duyệt:</span>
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
                                <th class="py-2.5 px-3 border-r border-slate-300">Lô đã xuất / đang giữ</th>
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
                                        {{ \App\Support\QuantityFormatter::format($item->quantity ?? 0) }}
                                    </td>
                                    @if($order->order_type !== 'DLT')
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono">
                                        {{ $item->packaging_spec ?? 0 }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-center font-mono font-bold text-blue-600">
                                        {{ $item->finished_quantity !== null ? \App\Support\QuantityFormatter::format($item->finished_quantity) : '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200">
                                        {{ $item->ten_ppcb ?? optional($item->ppcb)->ten_ppcb ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 border-r border-slate-200 font-mono">
                                        {{ optional($item->ppcb)->ma ?? $item->ppcb_ma ?? '-' }}
                                    </td>
                                    @endif
                                    <td class="py-2.5 px-3 border-r border-slate-200 text-xs">
                                        @if($order->order_type === 'DLT' || ($order->order_type === 'MIX' && $item->line_type === 'DLT'))
                                            @php
                                                $shippedRawLots = $item->saleMovements
                                                    ->groupBy(fn ($movement) => $movement->batch_number ?: '---')
                                                    ->map(fn ($movements) => $movements->sum('quantity'));
                                                $remainingRawQuantity = max(0, (float) $item->quantity - (float) $item->actual_quantity);
                                                $heldRawLots = collect($item->raw_material_packed_lots ?? [])
                                                    ->filter(fn ($lot) => is_array($lot) && is_numeric($lot['quantity'] ?? null) && (float) $lot['quantity'] > 0)
                                                    ->map(function ($lot) use (&$remainingRawQuantity) {
                                                        $heldQuantity = min((float) $lot['quantity'], $remainingRawQuantity);
                                                        $remainingRawQuantity = max(0, $remainingRawQuantity - $heldQuantity);
                                                        return array_merge($lot, ['quantity' => $heldQuantity]);
                                                    })
                                                    ->filter(fn ($lot) => $lot['quantity'] > 0);
                                            @endphp
                                            @forelse($shippedRawLots as $batch => $quantity)
                                                <div><span class="font-mono font-semibold text-emerald-700">{{ $batch }}</span> · Đã xuất {{ \App\Support\QuantityFormatter::format($quantity) }} {{ $item->unit ?? optional($item->rawMaterial)->unit }}</div>
                                            @empty
                                                <span class="text-slate-400">Chưa xuất kho</span>
                                            @endforelse
                                            @foreach($heldRawLots as $lot)
                                                <div><span class="font-mono font-semibold text-amber-700">{{ $lot['batch'] ?? '---' }}</span> · Đang giữ {{ \App\Support\QuantityFormatter::format($lot['quantity']) }} {{ $item->unit ?? optional($item->rawMaterial)->unit }}</div>
                                            @endforeach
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
                                                    <span class="text-[10px] text-slate-500">· {{ \App\Support\QuantityFormatter::format($allocation->reserved_quantity) }} {{ optional($item->product)->unit ?? '' }}</span>
                                                </div>
                                                <span class="block text-[10px] text-slate-500">Đã gửi {{ \App\Support\QuantityFormatter::format($allocation->shipped_quantity) }} · Đang giữ {{ \App\Support\QuantityFormatter::format($allocation->status === 'reserved' ? max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity) : 0) }}</span>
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
                                                {{ $stockShortage > 0 ? 'Thiếu ' . \App\Support\QuantityFormatter::format($stockShortage) : 'Đủ hàng' }}
                                            </span>
                                            <span class="block text-[10px] text-slate-500">Kho xác nhận {{ \App\Support\QuantityFormatter::format($item->warehouse_stock_confirmed_quantity) }} / cần {{ \App\Support\QuantityFormatter::format($item->quantity) }} {{ optional($item->product)->unit ?? '' }}</span>
                                            <span class="block text-[10px] text-slate-500">Lần kiểm gần nhất · Tồn hệ thống lúc kiểm: {{ $item->warehouse_stock_available_quantity !== null ? \App\Support\QuantityFormatter::format($item->warehouse_stock_available_quantity) : '---' }}</span>
                                            <span class="block text-[10px] text-slate-500">Hiện giữ {{ \App\Support\QuantityFormatter::format($reservedQuantity) }} · Đã gửi {{ \App\Support\QuantityFormatter::format($item->actual_quantity) }}</span>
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

@push('scripts')
<script>
(() => {
    window.openSalesChangeRequest = () => {
        const modal = document.getElementById('sales-change-request');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-y-hidden');
    };
    window.closeSalesChangeRequest = () => {
        const modal = document.getElementById('sales-change-request');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-y-hidden');
    };
    window.toggleSalesChangeAdjustFields = (value) => {
        const fields = document.getElementById('sales-change-adjust-fields');
        if (!fields) return;
        fields.classList.toggle('hidden', value !== 'adjust');
        fields.querySelectorAll('input, select').forEach((field) => {
            if (field.name !== 'delivery_date' && field.name !== 'province_city') field.disabled = value !== 'adjust';
        });
    };
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') window.closeSalesChangeRequest();
    });
    const modal = document.getElementById('sales-change-request');
    if (modal) modal.addEventListener('click', (event) => {
        if (event.target === modal) window.closeSalesChangeRequest();
    });

})();
</script>
@endpush

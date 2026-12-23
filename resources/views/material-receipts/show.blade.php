<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-bold text-sm uppercase tracking-wide text-slate-800">Phiếu tiếp nhận tạm {{ $materialReceipt->receipt_code }}</h2>
            <button type="button" onclick="window.print()" class="px-3 py-1.5 bg-slate-800 text-xs font-bold uppercase text-white">In phiếu</button>
        </div>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-3 p-4">
        <h1 class="receipt-print-heading">Phiếu tiếp nhận tạm {{ $materialReceipt->receipt_code }}</h1>
        @if(session('success'))<div class="border border-emerald-300 bg-emerald-50 p-2 text-xs font-semibold text-emerald-700">{{ session('success') }}</div>@endif
        <section class="grid grid-cols-2 gap-3 border border-slate-300 bg-white p-4 text-sm">
            <div class="text-slate-500">Đơn mua / nhà cung cấp</div>
            <div>{{ $materialReceipt->purchaseOrder->po_number }} · {{ $materialReceipt->purchaseOrder->supplier->name ?? '---' }}</div>
            <div class="text-slate-500">Ngày tiếp nhận</div>
            <div>{{ $materialReceipt->received_at?->format('d/m/Y H:i') }}</div>
            <div class="text-slate-500">Kho tiếp nhận</div>
            <div>{{ $materialReceipt->receiver->name ?? '---' }}</div>
        </section>

        <section class="overflow-x-auto border border-slate-300 bg-white">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 font-bold uppercase text-slate-700">
                    <tr>
                        <th class="p-2">Loại / hàng hóa</th>
                        <th class="p-2 text-right">Tiếp nhận tạm</th>
                        <th class="p-2 text-right">Không tiếp nhận</th>
                        <th class="p-2">Ghi chú</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach($rows as $row)
                        <tr>
                            <td class="p-2">{{ $row->item->item_type_label }} · {{ $row->item->catalog_item->name ?? '---' }} <span class="font-mono text-slate-500">({{ $row->item->catalog_item->sku ?? '' }})</span></td>
                            <td class="p-2 text-right font-mono">
                                {{ \App\Support\QuantityFormatter::format($row->received_quantity) }} {{ $row->item->unit }}
                                @foreach($row->lots as $lot)
                                    @if($lot->material_type === 'raw_material')
                                        <span class="mt-1 block text-left text-[10px] text-slate-600">
                                            {{ $lot->batch_number }} · {{ \App\Support\QuantityFormatter::format($lot->quantity) }} {{ $lot->unit }}
                                            · NSX {{ $lot->mfg_date?->format('d/m/Y') }} · HSD {{ $lot->exp_date?->format('d/m/Y') }}
                                        </span>
                                    @endif
                                @endforeach
                            </td>
                            <td class="p-2 text-right font-mono text-rose-700">{{ \App\Support\QuantityFormatter::format($row->returned_quantity) }} {{ $row->item->unit }}</td>
                            <td class="p-2">{{ $row->item->notes ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        <p class="text-xs text-amber-800">Đây là phiếu nhập tạm; từng lô đang chờ QC kiểm tra cảm quan, sau đó kiểm nghiệm khi được yêu cầu. Chỉ lô QC đạt mới được Kho nhập tồn chính thức.</p>
        <div class="receipt-print-signatures">
            <div><strong>Người giao</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Thủ kho</strong><span>(Ký, ghi rõ họ tên)</span></div>
            <div><strong>Người lập phiếu</strong><span>(Ký, ghi rõ họ tên)</span></div>
        </div>
    </div>

    <style>
        .receipt-print-heading { display: none; }
        .receipt-print-signatures { display: none; }
        @page { size: A4; margin: 12mm; }
        @media print {
            nav, aside, header button { display: none !important; }
            body.erp-shell, .erp-app-frame, .erp-main-column, .erp-main-content { height: auto; min-height: 0; overflow: visible; }
            body { background: white !important; }
            .receipt-print-heading { display: block; text-align: center; font-size: 16pt; font-weight: bold; text-transform: uppercase; }
            .erp-main-content section, .erp-main-content p, .erp-main-content table td { font-size: 10pt; }
            .erp-main-content table { table-layout: fixed; }
            .erp-main-content table thead th { font-size: 9pt; }
            .erp-main-content table th:nth-child(1) { width: 32%; }
            .erp-main-content table th:nth-child(2) { width: 37%; }
            .erp-main-content table th:nth-child(3) { width: 18%; }
            .erp-main-content table th:nth-child(4) { width: 13%; }
            .erp-main-content table td { overflow-wrap: anywhere; }
            .erp-main-content table tbody td:nth-child(2) span { font-size: 9pt; }
            .erp-main-content table thead { display: table-header-group; }
            .erp-main-content table tr { break-inside: avoid; page-break-inside: avoid; }
            .receipt-print-signatures { display: flex; margin-top: 20px; text-align: center; break-inside: avoid; }
            .receipt-print-signatures div { flex: 1; min-height: 85px; font-size: 10pt; }
            .receipt-print-signatures span { display: block; font-size: 9pt; font-style: italic; }
        }
    </style>
</x-app-layout>

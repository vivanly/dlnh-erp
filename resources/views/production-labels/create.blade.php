<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-slate-800">Yêu cầu in nhãn</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $productionOrder->production_code }}</p>
            </div>
            <a href="{{ route('production.work-orders.show', $productionOrder) }}" class="border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Quay lại lệnh sản xuất</a>
        </div>
    </x-slot>

    <div class="py-4">
        <div class="mx-auto w-full max-w-5xl space-y-3 px-2">
            @if(session('success'))
                <div class="border-l-4 border-emerald-600 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-sm text-rose-900">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="border-l-4 border-rose-600 bg-rose-50 p-3 text-sm text-rose-900">
                    <ul class="list-inside list-disc">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="space-y-3 border border-emerald-300 bg-white p-4">
                <div>
                    <h3 class="text-sm font-bold uppercase text-emerald-900">Tạo yêu cầu in nhãn</h3>
                    <p class="mt-1 text-xs text-slate-600">QCĐG từ đơn bán được điền sẵn; có thể thêm QCĐG khác. Mã sản phẩm trên nhãn luôn lấy theo lệnh sản xuất. Tổng khối lượng nhãn yêu cầu không vượt khối lượng kế hoạch của lô.</p>
                    <p class="mt-1 text-xs font-semibold text-slate-700">Sản phẩm: {{ $productionOrder->product->name }} · Mã SP: <span class="font-mono text-blue-700">{{ $productionOrder->product->sku ?: '---' }}</span></p>
                    <div class="mt-2 border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-950">
                        Sản lượng dự kiến theo kế hoạch:
                        <strong class="font-mono">{{ \App\Support\QuantityFormatter::format($productionOrder->planned_quantity) }} {{ $productionOrder->unit }}</strong>
                        <span class="block text-xs text-emerald-800">Số nhãn ước tính theo từng QCĐG giả định toàn bộ sản lượng đóng cùng quy cách; số lượng gửi thực tế vẫn bị giới hạn theo khối lượng lô.</span>
                    </div>
                </div>
                @if(!$packagingSpecs)
                    <p class="border border-amber-200 bg-amber-50 p-2 text-xs text-amber-900">{{ $productionOrder->production_monthly_plan_line_id ? 'Lệnh kế hoạch tháng không có QCĐG tham khảo từ đơn bán. Nhập QCĐG và gửi yêu cầu nhãn trước khi đóng gói, báo sản lượng.' : 'Đơn bán chưa có QCĐG tham khảo. Có thể nhập QCĐG bổ sung bên dưới.' }}</p>
                @endif

                <form method="POST" action="{{ route('production-orders.label-requests.store', $productionOrder) }}" class="space-y-3 border border-slate-200 p-3">
                    @csrf
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($packagingSpecs as $index => $spec)
                            <label class="flex items-center justify-between gap-3 border border-slate-200 p-2 text-xs">
                                <span>
                                    QCĐG <strong>{{ $spec }}</strong>
                                    @if(isset($estimatedLabelsBySpec[$spec]))
                                        <span class="block text-[10px] text-slate-500">Ước tính: {{ number_format($estimatedLabelsBySpec[$spec], 0, ',', '.') }} nhãn</span>
                                    @endif
                                </span>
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
                    <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-3">
                        <button type="button" id="add-production-label-spec" class="border border-blue-300 px-3 py-2 text-[11px] font-bold uppercase text-blue-800 hover:bg-blue-50">Thêm QCĐG</button>
                        <div class="flex gap-2">
                            <a href="{{ route('production.work-orders.show', $productionOrder) }}" class="border border-slate-300 bg-white px-3 py-2 text-[11px] font-bold uppercase text-slate-700 hover:bg-slate-50">Hủy</a>
                            <button class="bg-blue-700 px-3 py-2 text-[11px] font-bold uppercase text-white hover:bg-blue-800">Gửi yêu cầu in nhãn</button>
                        </div>
                    </div>
                </form>
            </section>
        </div>
    </div>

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
</x-app-layout>

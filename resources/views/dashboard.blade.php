<x-app-layout>
    @php
        $user = auth()->user();
        $departmentName = $user->department?->name ?? 'Chưa phân phòng ban';
        $roleLabel = $user->position ?: 'Nhân viên';
        if ($user->isITDepartment()) $roleLabel = 'Quản trị hệ thống';
        elseif ($user->isGeneralDirector()) $roleLabel = 'Ban Tổng Giám đốc';
        elseif ($user->isDirector()) $roleLabel = 'Ban Giám đốc';
        elseif ($user->isSalesDepartment()) $roleLabel = 'Kinh doanh';
        elseif ($user->isPlanningDepartment()) $roleLabel = 'Kế hoạch';
        elseif ($user->isProductionDepartment()) $roleLabel = 'Sản xuất';
        elseif ($user->isWarehouseDepartment()) $roleLabel = 'Kho vận';
        elseif ($user->isQADepartment()) $roleLabel = 'Đảm bảo chất lượng';
        elseif ($user->isQCDepartment()) $roleLabel = 'Kiểm nghiệm chất lượng';
        elseif ($user->isAccountingDepartment()) $roleLabel = 'Kế toán';
        elseif ($user->isDriver()) $roleLabel = 'Vận hành giao nhận';

        $shortcutGroups = [];
        if ($isIT || $isSales) {
            $shortcutGroups[] = ['title' => 'Kinh doanh & mua hàng', 'description' => 'Quản lý đối tác, đơn mua và đơn bán', 'tone' => 'blue', 'items' => [
                ['suppliers.index', 'Nhà cung cấp', 'Danh bạ đối tác cung ứng'], ['purchase-orders.index', 'Đơn mua hàng', 'Theo dõi đơn đặt hàng'],
                ['customers.index', 'Khách hàng', 'Danh bạ khách hàng'], ['orders.index', 'Đơn bán hàng', 'Theo dõi và xử lý đơn bán'],
                ['delivery-tracking.index', 'Theo dõi giao hàng', 'Xác nhận giao và cập nhật trạng thái'],
            ]];
        }
        if ($isIT || $isPlanning) {
            $shortcutGroups[] = ['title' => 'Kế hoạch & điều phối', 'description' => 'Lập kế hoạch sản xuất và giao nhận', 'tone' => 'violet', 'items' => [
                ['production-planning.index', 'Kế hoạch sản xuất bù', 'Tổng hợp nhu cầu cần sản xuất'], ['production-monthly-plans.index', 'Kế hoạch tháng', 'Lập và theo dõi kế hoạch tháng'],
                ['production-planning.history', 'Lịch sử kế hoạch', 'Tra cứu các kế hoạch đã phát hành'], ['delivery-planning.index', 'Phân bổ giao hàng', 'Điều phối xe cho đơn chờ giao'],
            ]];
        }
        if ($isIT || $isProduction) {
            $shortcutGroups[] = ['title' => 'Sản xuất', 'description' => 'Theo dõi lệnh và tiến độ thực hiện', 'tone' => 'amber', 'items' => [
                ['production-orders.index', 'Lệnh sản xuất', 'Theo dõi tiến độ từng lệnh'], ['production.packaging.index', 'Đóng gói nhãn', 'Xác nhận nhãn đã in và cấp đủ'],
            ]];
        }
        if ($isIT || $isQA || $isQC) {
            $qualityItems = [['qa.internal-lots.index', 'Lô nội bộ', 'Quản lý số lô thành phẩm'], ['products.index', 'Danh mục sản phẩm', 'Tra cứu thông tin sản phẩm'], ['products.index?classification=VTCT', 'Vị thuốc cổ truyền', 'Danh mục sản phẩm vị thuốc']];
            if ($isIT || $isQC) $qualityItems[] = ['qc.production-batches.index', 'QC thành phẩm', 'Kiểm nghiệm và duyệt phiếu'];
            if ($isIT || $isQA) $qualityItems[] = ['qa.production-batch-releases.index', 'Ban hành lô', 'Rà soát và ban hành lô thành phẩm'];
            $shortcutGroups[] = ['title' => 'Chất lượng & sản phẩm', 'description' => 'Kiểm soát hồ sơ, lô và danh mục', 'tone' => 'emerald', 'items' => $qualityItems];
        }
        if ($isIT || $isWarehouse) {
            $shortcutGroups[] = ['title' => 'Kho & tồn trữ', 'description' => 'Nhập, xuất và kiểm soát tồn kho', 'tone' => 'cyan', 'items' => [
                ['warehouse.purchase-orders', 'Tiếp nhận đơn mua', 'Theo dõi hàng về và tiếp nhận'], ['warehouse.material-lots.ready', 'Nhập kho vật tư', 'Nhập chính thức sau khi QC đạt'],
                ['warehouse.production-batches', 'Nhập thành phẩm', 'Nhận thành phẩm hoàn tất'], ['warehouse.production-issues', 'Xuất nguyên liệu', 'Cấp nguyên liệu theo lệnh sản xuất'],
                ['warehouse.sales-orders', 'Đóng gói & xuất hàng', 'Xử lý đơn bán chờ xuất kho'], ['warehouse.stock', 'Tồn kho thành phẩm', 'Tra cứu số lượng và lô hàng'],
                ['warehouse.material-stock', 'Tồn kho vật tư', 'Theo dõi nguyên liệu và bao bì'], ['supplier-returns.index', 'Trả hàng nhà cung cấp', 'Theo dõi hàng cần hoàn trả'],
            ]];
        }
        if ($isIT || $user->isDriver()) {
            $shortcutGroups[] = ['title' => 'Đội xe & giao nhận', 'description' => 'Điều phối phương tiện và chuyến xe', 'tone' => 'orange', 'items' => [
                ['fleet.index', 'Quản lý đội xe', 'Theo dõi xe, chuyến và bảo dưỡng'], ['delivery-tracking.index', 'Giao hàng', 'Cập nhật tình hình giao đơn'],
            ]];
        }
        if ($user->canPrintLabels()) {
            $shortcutGroups[] = ['title' => 'Nhãn sản xuất', 'description' => 'In nhãn theo yêu cầu đã duyệt', 'tone' => 'rose', 'items' => [
                ['production-labels.index', 'In nhãn sản xuất', 'Tiếp nhận và in nhãn theo lệnh'],
            ]];
        }
        $toneClasses = [
            'blue' => ['icon' => 'bg-blue-50 text-blue-700 ring-blue-100', 'dot' => 'bg-blue-500'],
            'violet' => ['icon' => 'bg-violet-50 text-violet-700 ring-violet-100', 'dot' => 'bg-violet-500'],
            'amber' => ['icon' => 'bg-amber-50 text-amber-700 ring-amber-100', 'dot' => 'bg-amber-500'],
            'emerald' => ['icon' => 'bg-emerald-50 text-emerald-700 ring-emerald-100', 'dot' => 'bg-emerald-500'],
            'cyan' => ['icon' => 'bg-cyan-50 text-cyan-700 ring-cyan-100', 'dot' => 'bg-cyan-500'],
            'orange' => ['icon' => 'bg-orange-50 text-orange-700 ring-orange-100', 'dot' => 'bg-orange-500'],
            'rose' => ['icon' => 'bg-rose-50 text-rose-700 ring-rose-100', 'dot' => 'bg-rose-500'],
        ];
    @endphp

    <x-slot name="header">
        <div class="flex items-center gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.1em] text-blue-900">DLNH · Hệ thống điều hành</p>
                <h1 class="dashboard-header-title mt-1 text-xl font-bold tracking-tight text-slate-950">Tổng quan</h1>
            </div>
        </div>
    </x-slot>

    <div class="erp-page space-y-4 pb-6">
        <section class="dashboard-welcome-panel relative isolate overflow-hidden rounded-lg border border-blue-950 bg-gradient-to-r from-slate-950 via-blue-950 to-blue-800 px-4 py-4 text-white shadow-md sm:px-5" aria-labelledby="dashboard-welcome">
            <div class="pointer-events-none absolute -right-12 -top-24 h-64 w-64 rounded-full border border-white/10"></div>
            <div class="relative flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="dashboard-identity flex min-w-0 items-center gap-3">
                    @if($user->avatar_path)
                        <img src="{{ route('profile.avatar') }}" alt="Ảnh đại diện của {{ $user->name }}" class="erp-user-avatar dashboard-welcome-avatar h-12 w-12 shrink-0 rounded-full border-2 border-white/30 object-cover">
                    @else
                        <span role="img" aria-label="{{ $user->name }}" class="erp-user-avatar dashboard-welcome-avatar flex h-12 w-12 shrink-0 items-center justify-center rounded-full border-2 border-white/30 bg-white/10 text-lg font-bold text-white">{{ mb_substr($user->name, 0, 1) }}</span>
                    @endif
                    <div class="min-w-0">
                        <p class="dashboard-welcome-greeting text-xs font-medium text-blue-200">{{ now()->hour < 12 ? 'Chào buổi sáng' : (now()->hour < 18 ? 'Chào buổi chiều' : 'Chào buổi tối') }}</p>
                        <h2 id="dashboard-welcome" class="dashboard-welcome-name mt-0.5 truncate text-lg font-bold tracking-tight sm:text-xl">{{ $user->name }}</h2>
                        <div class="dashboard-welcome-role mt-1 flex flex-wrap items-center gap-2 text-xs font-semibold">
                            <span class="border-r border-white/30 pr-2 font-semibold">{{ $roleLabel }}</span>
                            <span class="text-blue-200/60">·</span><span>{{ $departmentName }}</span>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                    <span class="dashboard-welcome-clock inline-flex items-center gap-2 rounded border border-white/20 bg-white/10 px-3 py-2 text-xs font-medium text-blue-50" data-live-clock data-timezone="{{ config('app.timezone') }}" aria-live="off">
                        <svg class="h-4 w-4 text-blue-200" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 012 2v14H3V6a2 2 0 012-2z" /></svg>
                        <span data-live-clock-text>{{ now()->format('d/m/Y H:i:s') }}</span>
                    </span>
                    <a href="{{ route('profile.edit') }}" class="dashboard-welcome-profile inline-flex items-center gap-2 rounded border border-white/40 bg-white px-3 py-2 text-xs font-bold text-blue-950 transition hover:bg-blue-50">Hồ sơ cá nhân</a>
                </div>
            </div>
        </section>

        @if($showDirectorAnalytics)
            <section aria-labelledby="company-overview">
                <div class="mb-3 flex flex-wrap items-end justify-between gap-2 px-1">
                    <div><p class="text-[10px] font-bold uppercase tracking-[0.16em] text-blue-700">Toàn doanh nghiệp</p><h2 id="company-overview" class="mt-1 text-base font-bold text-slate-900">Tổng quan nhân sự</h2></div>
                    <span class="text-[11px] text-slate-500">Cập nhật {{ now()->format('d/m/Y') }}</span>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach([['Phòng ban', $totalDepartments, 'blue', 'Tổ chức'], ['Tổng nhân sự', $totalUsers, 'violet', 'Tài khoản'], ['Đang làm việc', $workingUsers, 'emerald', 'Trạng thái']] as [$label, $value, $color, $hint])
                        <article class="erp-panel relative overflow-hidden rounded-lg border border-slate-200 bg-white p-3 shadow-sm">
                            <div class="absolute inset-y-0 left-0 w-1 {{ $color === 'blue' ? 'bg-blue-500' : ($color === 'violet' ? 'bg-violet-500' : 'bg-emerald-500') }}"></div>
                            <div class="flex items-center justify-between pl-2"><div><p class="text-xs font-semibold text-slate-500">{{ $label }}</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ number_format($value, 0, ',', '.') }}</p><p class="mt-0.5 text-[10px] text-slate-400">{{ $hint }}</p></div><span class="flex h-9 w-9 items-center justify-center rounded {{ $color === 'blue' ? 'bg-blue-50 text-blue-700' : ($color === 'violet' ? 'bg-violet-50 text-violet-700' : 'bg-emerald-50 text-emerald-700') }}"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $color === 'blue' ? 'M3 21h18M5 21V7l8-4v18M19 21V11l-6-4M9 9v.01M9 12v.01M9 15v.01' : ($color === 'violet' ? 'M16 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2m16 0v-2a4 4 0 00-3-3.87M10 11a4 4 0 100-8 4 4 0 000 8zm10-4a4 4 0 11-8 0 4 4 0 018 0z' : 'M9 12l2 2 4-4m5-1a8 8 0 11-16 0 8 8 0 0116 0z') }}" /></svg></span></div>
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="erp-panel overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm" aria-labelledby="director-order-mix">
                <div class="flex flex-col gap-4 border-b border-slate-100 px-4 py-4 sm:px-5 lg:flex-row lg:items-end lg:justify-between">
                    <div><p class="text-[10px] font-bold uppercase tracking-[0.16em] text-blue-700">Ban Giám đốc</p><h2 id="director-order-mix" class="mt-1 text-base font-bold text-slate-900">Nhịp độ đơn hàng</h2><p class="mt-1 text-xs text-slate-500">Theo ngày dự kiến nhận và ngày hẹn giao · {{ $analyticsStart->format('d/m/Y') }} – {{ $analyticsEnd->format('d/m/Y') }}</p></div>
                    <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-end gap-2">
                        <label class="text-[11px] font-semibold text-slate-500">Kỳ xem<select name="period" class="mt-1 block rounded-lg border-slate-200 py-2 text-xs focus:border-blue-500 focus:ring-blue-500" onchange="this.form.submit()"><option value="month" @selected($analyticsPeriod === 'month')>Theo tháng</option><option value="quarter" @selected($analyticsPeriod === 'quarter')>Theo quý</option><option value="year" @selected($analyticsPeriod === 'year')>Theo năm</option></select></label>
                        <label class="text-[11px] font-semibold text-slate-500">Năm<select name="year" class="mt-1 block rounded-lg border-slate-200 py-2 text-xs focus:border-blue-500 focus:ring-blue-500">@for($year = now()->year; $year >= now()->year - 5; $year--)<option value="{{ $year }}" @selected($analyticsYear === $year)>{{ $year }}</option>@endfor</select></label>
                        @if($analyticsPeriod === 'month')<label class="text-[11px] font-semibold text-slate-500">Tháng<select name="month" class="mt-1 block rounded-lg border-slate-200 py-2 text-xs focus:border-blue-500 focus:ring-blue-500">@for($month = 1; $month <= 12; $month++)<option value="{{ $month }}" @selected($analyticsMonth === $month)>Tháng {{ str_pad($month, 2, '0', STR_PAD_LEFT) }}</option>@endfor</select></label>@elseif($analyticsPeriod === 'quarter')<label class="text-[11px] font-semibold text-slate-500">Quý<select name="quarter" class="mt-1 block rounded-lg border-slate-200 py-2 text-xs focus:border-blue-500 focus:ring-blue-500">@for($quarter = 1; $quarter <= 4; $quarter++)<option value="{{ $quarter }}" @selected($analyticsQuarter === $quarter)>Quý {{ $quarter }}</option>@endfor</select></label>@endif
                        <button type="submit" class="inline-flex h-[38px] items-center rounded-lg bg-blue-700 px-3.5 text-xs font-bold text-white shadow-sm transition hover:bg-blue-800">Cập nhật</button>
                    </form>
                </div>
                <div class="grid gap-3 p-4 sm:p-5 md:grid-cols-2">
                    @foreach([['Đơn mua', $purchaseOrderCount, $purchaseOrderTrend, 'blue', 'Đơn có ngày dự kiến nhận hàng trong kỳ'], ['Đơn bán', $salesOrderCount, $salesOrderTrend, 'emerald', 'Đơn có ngày hẹn giao khách trong kỳ']] as [$chartTitle, $chartTotal, $chartData, $chartTone, $chartDescription])
                        <section class="rounded border border-slate-200 bg-slate-50 p-3" aria-label="{{ $chartTitle }}">
                            <div class="flex items-start justify-between gap-3"><div><h3 class="text-sm font-bold text-slate-800">{{ $chartTitle }}</h3><p class="mt-1 text-[10px] text-slate-500">{{ $chartDescription }}</p></div><span class="rounded-lg bg-white px-2.5 py-1 text-lg font-bold {{ $chartTone === 'blue' ? 'text-blue-800' : 'text-emerald-800' }} shadow-sm">{{ number_format($chartTotal, 0, ',', '.') }}</span></div>
                            <div class="mt-4 overflow-x-auto"><div class="flex h-28 min-w-max items-end gap-1.5 border-b border-slate-200 px-1">
                                @foreach($chartData as $point)
                                    <div class="flex h-full w-7 shrink-0 items-end justify-center" title="{{ $point['label'] }}: {{ $point['count'] }} đơn"><div class="w-4 rounded-t-md {{ $chartTone === 'blue' ? 'bg-blue-500' : 'bg-emerald-500' }} transition hover:opacity-70" style="height: {{ $chartTotal > 0 ? max(3, 100 * $point['count'] / $chartTotal) : 3 }}px"></div></div>
                                @endforeach
                            </div><div class="mt-1 flex min-w-max gap-1.5 px-1 text-center text-[9px] text-slate-400">@foreach($chartData as $point)<span class="w-7 shrink-0">{{ $point['label'] }}</span>@endforeach</div></div>
                        </section>
                    @endforeach
                </div>
            </section>
        @endif

        <section aria-labelledby="dashboard-shortcuts">
            <div class="mb-3 flex items-end justify-between gap-3 px-1"><div><p class="text-[10px] font-bold uppercase tracking-[0.16em] text-blue-700">Không gian làm việc</p><h2 id="dashboard-shortcuts" class="mt-1 text-base font-bold text-slate-900">Phân hệ dành cho bạn</h2><p class="mt-1 text-xs text-slate-500">Các chức năng được sắp theo phòng ban và quyền tài khoản.</p></div><span class="hidden rounded-full bg-slate-100 px-3 py-1.5 text-[10px] font-semibold text-slate-500 sm:inline-flex">{{ count(collect($shortcutGroups)->pluck('items')->flatten(1)) }} chức năng</span></div>
            @if(count($shortcutGroups))
                <div class="grid gap-3">
                    @foreach($shortcutGroups as $group)
                        @php($tone = $toneClasses[$group['tone']])
                        <section class="rounded-lg border border-slate-200 bg-white p-3 shadow-sm">
                            <div class="mb-3 flex items-center gap-3"><span class="h-2.5 w-2.5 rounded-full {{ $tone['dot'] }} ring-4 ring-slate-50"></span><div><h3 class="text-sm font-bold text-slate-900">{{ $group['title'] }}</h3><p class="mt-0.5 text-[10px] text-slate-500">{{ $group['description'] }}</p></div><span class="ml-auto rounded-full bg-slate-50 px-2 py-1 text-[10px] font-semibold text-slate-400">{{ count($group['items']) }}</span></div>
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach($group['items'] as [$routeName, $title, $description])
                                    @php($routeParts = explode('?', $routeName, 2))
                                    @php($href = route($routeParts[0], isset($routeParts[1]) ? ['classification' => 'VTCT'] : []))
                                    <a href="{{ $href }}" class="dashboard-shortcut-link group flex min-h-[58px] items-center gap-2.5 rounded border border-slate-200 bg-white px-2.5 py-2 transition hover:border-blue-300 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-1">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded {{ $tone['icon'] }}"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 015.5 4H20v15H5.5A1.5 1.5 0 014 17.5v-12zM4 17.5A1.5 1.5 0 015.5 16H20M8 8h8M8 11h5" /></svg></span>
                                        <span class="min-w-0 flex-1"><span class="block truncate text-xs font-bold text-slate-800 transition group-hover:text-blue-800">{{ $title }}</span><span class="mt-0.5 block truncate text-[10px] text-slate-500">{{ $description }}</span></span>
                                        <span class="text-slate-300 transition group-hover:text-blue-600" aria-hidden="true">›</span>
                                    </a>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-8 text-center"><p class="text-sm font-semibold text-slate-700">Chưa có phân hệ riêng cho tài khoản</p><p class="mt-1 text-xs text-slate-500">Bạn vẫn có thể cập nhật hồ sơ hoặc xem hướng dẫn sử dụng.</p><a href="{{ route('guide.index') }}" class="mt-4 inline-flex rounded-lg bg-blue-700 px-4 py-2 text-xs font-bold text-white hover:bg-blue-800">Mở hướng dẫn</a></div>
            @endif
        </section>
    </div>

    <script>
        (() => {
            const clock = document.querySelector('[data-live-clock]');
            const clockText = clock?.querySelector('[data-live-clock-text]');
            if (!clock || !clockText) return;
            const formatter = new Intl.DateTimeFormat('en-GB', {timeZone: clock.dataset.timezone || 'Asia/Bangkok', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'});
            const update = () => {
                const parts = Object.fromEntries(formatter.formatToParts(new Date()).map(({type, value}) => [type, value]));
                clockText.textContent = `${parts.day}/${parts.month}/${parts.year} ${parts.hour}:${parts.minute}:${parts.second}`;
            };
            update();
            window.setInterval(update, 1000);
        })();
    </script>
</x-app-layout>

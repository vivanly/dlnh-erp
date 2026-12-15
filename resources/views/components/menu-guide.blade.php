@php($menuGuide = app(\App\Services\MenuGuide::class)->forRequest(request()))
@if($menuGuide)
    <div class="shrink-0">
        <button type="button" class="rounded-md border border-blue-200 bg-blue-50 px-2 py-1 text-[11px] font-semibold text-blue-900 hover:bg-blue-100" onclick="document.getElementById('menu-guide-dialog').showModal()" aria-label="Hướng dẫn: {{ $menuGuide['title'] }}">
            Hướng dẫn
        </button>
    </div>
    <dialog id="menu-guide-dialog" class="menu-guide-dialog rounded-lg border border-blue-200 bg-white p-0 text-sm shadow-xl" aria-labelledby="menu-guide-title">
        <div class="flex items-center justify-between gap-4 border-b border-blue-200 bg-blue-50 px-4 py-3">
            <h2 id="menu-guide-title" class="font-bold text-blue-900">Hướng dẫn: {{ $menuGuide['title'] }}</h2>
            <button type="button" class="rounded px-2 py-1 font-semibold text-slate-600 hover:bg-blue-100" onclick="document.getElementById('menu-guide-dialog').close()" aria-label="Đóng hướng dẫn">Đóng</button>
        </div>
        <div class="menu-guide-content px-4 py-3 text-slate-700">
            @if($menuGuide['html'] !== null)
                {!! $menuGuide['html'] !!}
            @else
                <p>Không tải được hướng dẫn cho màn hình này. Vui lòng liên hệ quản trị hệ thống.</p>
            @endif
        </div>
    </dialog>
@endif

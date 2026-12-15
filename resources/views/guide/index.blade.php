<x-app-layout>
    @push('styles')
        <style>
            .guide-content { overflow-x: auto; color: #334155; font-size: .875rem; line-height: 1.7; }
            .guide-content h1, .guide-content h2, .guide-content h3, .guide-content h4 { color: #0f172a; font-weight: 700; line-height: 1.3; }
            .guide-content h1 { margin: 0 0 1rem; font-size: 1.5rem; }
            .guide-content h2 { margin: 2rem 0 .75rem; border-bottom: 1px solid #e2e8f0; padding-bottom: .4rem; font-size: 1.15rem; }
            .guide-content h3 { margin: 1.5rem 0 .5rem; font-size: 1rem; }
            .guide-content h4 { margin: 1rem 0 .4rem; font-size: .9rem; }
            .guide-content p, .guide-content ul, .guide-content ol, .guide-content blockquote, .guide-content table { margin: .65rem 0; }
            .guide-content ul, .guide-content ol { padding-left: 1.5rem; }
            .guide-content ul { list-style: disc; }
            .guide-content ol { list-style: decimal; }
            .guide-content li + li { margin-top: .3rem; }
            .guide-content strong { color: #0f172a; }
            .guide-content a { color: #1d4ed8; text-decoration: underline; text-underline-offset: 2px; }
            .guide-content blockquote { border-left: 4px solid #93c5fd; background: #eff6ff; padding: .65rem .9rem; color: #334155; }
            .guide-content hr { margin: 1.5rem 0; border-color: #e2e8f0; }
            .guide-content table { display: block; width: 100%; overflow-x: auto; border-collapse: collapse; }
            .guide-content th, .guide-content td { border: 1px solid #cbd5e1; padding: .5rem .65rem; text-align: left; vertical-align: top; }
            .guide-content th { background: #f1f5f9; color: #0f172a; font-weight: 700; }
            .guide-content code { border-radius: .25rem; background: #f1f5f9; padding: .1rem .3rem; color: #1e293b; font-size: .85em; }
            .guide-content pre { overflow-x: auto; border-radius: .5rem; background: #0f172a; padding: .85rem; color: #f8fafc; }
            .guide-content pre code { background: transparent; padding: 0; color: inherit; }
            .guide-content input[type="checkbox"] { margin-right: .4rem; accent-color: #2563eb; }
            .guide-content img { display: block; max-width: 100%; height: auto; }
            .guide-content img[src$="erp-business-workflow.svg"] { width: 100%; min-width: 1000px; max-width: none; }
        </style>
    @endpush

    <x-slot name="header">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-500">Trợ giúp</p>
            <h1 class="mt-0.5 text-lg font-bold tracking-tight text-slate-900">Hướng dẫn sử dụng hệ thống</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <section class="rounded-2xl border border-blue-200 bg-blue-50/70 p-5">
            <p class="text-sm font-semibold text-slate-900">
                {{ auth()->user()->name }}
                <span class="font-normal text-slate-600">
                    — {{ auth()->user()->department->name ?? 'Chưa gán phòng ban' }}
                    @if(auth()->user()->position), {{ auth()->user()->position }}@endif
                </span>
            </p>
            <p class="mt-2 text-sm text-slate-700">
                Cẩm nang bên dưới hướng dẫn các luồng và màn hình đang có trong hệ thống. Menu và nút thao tác phụ thuộc quyền tài khoản; nếu không thấy chức năng cần dùng, liên hệ IT hoặc người quản trị để kiểm tra quyền.
            </p>
            <p class="mt-2 text-xs text-slate-600">
                Thực hiện theo SOP và phân quyền nội bộ. Hướng dẫn này không thay thế quyết định chất lượng, hồ sơ pháp lý hoặc quy định phê duyệt của doanh nghiệp.
            </p>
        </section>

        <article class="guide-content rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
            {!! $guideHtml !!}
        </article>
    </div>
</x-app-layout>

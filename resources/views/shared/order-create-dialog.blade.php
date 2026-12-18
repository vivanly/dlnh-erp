<dialog id="order-create-dialog" class="erp-form-modal p-0" style="width:min(94rem, calc(100% - 2rem)); max-width:none; max-height:94vh;" aria-labelledby="order-create-dialog-title">
    <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-2">
        <h3 id="order-create-dialog-title" class="text-sm font-bold text-slate-800">{{ $title }}</h3>
        <button type="button" data-close-order-create class="rounded px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-100">Đóng</button>
    </div>
    <iframe title="{{ $title }}" data-order-create-frame data-src="{{ $createUrl }}" style="display:block; width:100%; height:calc(94vh - 3rem); border:0;"></iframe>
</dialog>
@push('scripts')
<script>
(() => {
    const dialog = document.getElementById('order-create-dialog');
    const frame = dialog.querySelector('[data-order-create-frame]');
    const link = document.querySelector('[data-open-order-create]');
    const storageKey = @json($storageKey);

    link.addEventListener('click', (event) => {
        event.preventDefault();
        if (!frame.hasAttribute('src')) frame.src = frame.dataset.src;
        dialog.showModal();
    });
    dialog.querySelector('[data-close-order-create]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        const bounds = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) {
            dialog.close();
        }
    });
    window.addEventListener('message', (event) => {
        if (event.origin !== location.origin || event.source !== frame.contentWindow) return;
        if (event.data?.type === 'erp-order-create-cancel') {
            dialog.close();
            frame.removeAttribute('src');
        } else if (event.data?.type === 'erp-order-create-saved' && typeof event.data.message === 'string') {
            try {
                sessionStorage.setItem(storageKey, JSON.stringify({
                    message: event.data.message,
                    scroll: document.querySelector('.erp-main-content').scrollTop,
                }));
            } catch (error) {
                console.error('Không thể lưu thông báo tạo đơn.', error);
                dialog.close();
                window.pageNotify(event.data.message + ' Vui lòng tải lại danh sách để xem đơn.');
                return;
            }
            location.reload();
        }
    });
    window.addEventListener('DOMContentLoaded', () => {
        const saved = sessionStorage.getItem(storageKey);
        if (!saved) return;
        sessionStorage.removeItem(storageKey);
        try {
            const result = JSON.parse(saved);
            document.querySelector('.erp-main-content').scrollTop = result.scroll;
            if (typeof result.message === 'string') window.pageNotify(result.message);
        } catch (error) {
            console.error('Không thể hiển thị kết quả tạo đơn.', error);
        }
    });
})();
</script>
@endpush

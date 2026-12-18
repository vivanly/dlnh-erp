@push('styles')
<style>
    .erp-sidebar, .erp-mobile-nav-state, .erp-mobile-nav-overlay, .erp-topbar { display: none !important; }
    .erp-main-content > .py-2, .erp-main-content > .py-3 { padding: .5rem !important; }
</style>
@endpush
@push('scripts')
<script>
(() => {
    if (window.parent === window) return;
    const form = Array.from(document.forms).find((element) => element.action === @json($storeUrl));
    const submit = form.querySelector('button[type="submit"]');
    const errors = document.createElement('div');
    errors.hidden = true;
    errors.setAttribute('role', 'alert');
    errors.setAttribute('tabindex', '-1');
    errors.className = 'mb-3 border border-rose-300 bg-rose-50 p-3 text-xs text-rose-700';
    form.before(errors);
    let saving = false;

    document.querySelectorAll('[data-order-create-cancel]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            if (saving) {
                window.pageNotify('Đang lưu đơn hàng, vui lòng chờ.');
                return;
            }
            window.parent.postMessage({type: 'erp-order-create-cancel'}, location.origin);
        });
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving) return;
        saving = true;
        submit.disabled = true;
        errors.hidden = true;
        const data = new FormData(form);
        data.set('_modal_create', '1');
        let saved = false;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                body: data,
            });
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Phản hồi không hợp lệ. Vui lòng kiểm tra kết nối hoặc đăng nhập lại.');
            }
            const result = await response.json();
            if (!response.ok) {
                const messages = result.errors ? Object.values(result.errors).flat() : [result.message || 'Không thể lưu đơn hàng.'];
                const list = document.createElement('ul');
                list.className = 'list-disc pl-4';
                messages.forEach((message) => {
                    const item = document.createElement('li');
                    item.textContent = message;
                    list.appendChild(item);
                });
                errors.replaceChildren(list);
                errors.hidden = false;
                errors.focus();
                return;
            }
            if (typeof result.message !== 'string' || !result.message.trim()) {
                throw new Error('Không nhận được kết quả tạo đơn hàng.');
            }
            saved = true;
            window.parent.postMessage({type: 'erp-order-create-saved', message: result.message}, location.origin);
        } catch (error) {
            console.error('Không thể lưu đơn hàng.', error);
            errors.textContent = 'Không xác nhận được kết quả lưu. Vui lòng kiểm tra danh sách đơn trước khi thử lại.';
            errors.hidden = false;
            errors.focus();
        } finally {
            if (!saved) {
                saving = false;
                submit.disabled = false;
            }
        }
    });
})();
</script>
@endpush

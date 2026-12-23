import './bootstrap';

import Alpine from 'alpinejs';
import QRCode from 'qrcode';
import './i18n';

window.Alpine = Alpine;

Alpine.start();

window.labelQrReady = Promise.all(
    Array.from(document.querySelectorAll('[data-qr-value]'), (element) => {
        const value = element.dataset.qrValue;
        if (!value) return Promise.resolve();
        return QRCode.toCanvas(element, value, {
            errorCorrectionLevel: 'M',
            margin: 1,
            width: 220,
            color: { dark: '#000000', light: '#ffffff' },
        });
    }),
);

(function () {
    const frame = document.querySelector('.erp-app-frame');
    const toggle = document.getElementById('erp-sidebar-toggle');
    if (!frame || !toggle) return;

    const storageKey = 'erp-sidebar-collapsed';
    let collapsed = localStorage.getItem(storageKey) === 'true';
    let flyout = null;
    let flyoutTimer = null;
    let flyoutOwner = null;

    function removeFlyout() {
        if (!flyout) return;
        flyoutOwner?.classList.remove('erp-flyout-owner');
        flyout.remove();
        flyout = null;
        flyoutOwner = null;
    }

    function scheduleFlyoutClose() {
        window.clearTimeout(flyoutTimer);
        flyoutTimer = window.setTimeout(removeFlyout, 140);
    }

    function showFlyout(summary) {
        if (!collapsed || window.matchMedia('(max-width: 767px)').matches) return;

        window.clearTimeout(flyoutTimer);
        const details = summary.closest('details');
        const content = details?.querySelector(':scope > div');
        if (!content) return;

        removeFlyout();
        flyoutOwner = summary;
        flyoutOwner.classList.add('erp-flyout-owner');
        flyout = document.createElement('div');
        flyout.className = 'erp-sidebar-flyout';
        flyout.setAttribute('role', 'menu');
        flyout.setAttribute('aria-label', summary.querySelector('span')?.textContent.trim() || 'Menu');

        const title = document.createElement('div');
        title.className = 'erp-sidebar-flyout-title';
        title.textContent = summary.querySelector('span')?.textContent.trim() || '';
        flyout.appendChild(title);

        const body = document.createElement('div');
        body.className = 'erp-sidebar-flyout-body';

        content.querySelectorAll(':scope > div, :scope > a').forEach(function (node) {
            if (node.matches('div')) {
                const heading = document.createElement('div');
                heading.className = 'erp-sidebar-flyout-heading';
                heading.textContent = node.textContent.trim();
                body.appendChild(heading);
            } else {
                body.appendChild(node.cloneNode(true));
            }
        });

        flyout.appendChild(body);
        document.body.appendChild(flyout);

        const sidebar = frame.querySelector('.erp-sidebar');
        const sidebarRect = sidebar?.getBoundingClientRect();
        const summaryRect = summary.getBoundingClientRect();
        const flyoutWidth = Math.min(280, window.innerWidth - 96);
        const maxLeft = window.innerWidth - flyoutWidth - 12;
        const railRight = Math.max(
            72,
            Math.min(sidebarRect?.right ?? summaryRect.right, summaryRect.right),
        );
        const left = Math.min(Math.max(railRight - 1, 71), maxLeft);
        const maxTop = window.innerHeight - flyout.offsetHeight - 12;

        flyout.style.width = flyoutWidth + 'px';
        flyout.style.left = left + 'px';
        flyout.style.top = Math.max(12, Math.min(summaryRect.top - 4, maxTop)) + 'px';

        flyout.addEventListener('pointerenter', function () {
            window.clearTimeout(flyoutTimer);
        });
        flyout.addEventListener('pointerleave', scheduleFlyoutClose);
    }

    function applyState() {
        frame.classList.toggle('erp-sidebar-collapsed', collapsed);
        removeFlyout();
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggle.setAttribute('aria-label', collapsed ? 'Hiện lại menu' : 'Thu gọn menu');
        toggle.setAttribute('title', collapsed ? 'Hiện lại menu' : 'Thu gọn menu');

        frame.querySelectorAll('.erp-sidebar-navigation details > summary').forEach(function (summary) {
            const label = summary.querySelector('span')?.textContent.trim();
            if (label) {
                summary.setAttribute('aria-label', label);
                summary.removeAttribute('title');
            }
        });

        frame.querySelectorAll('.erp-sidebar-navigation > a').forEach(function (link) {
            const label = link.textContent.trim();
            if (label) {
                link.setAttribute('aria-label', label);
                link.removeAttribute('title');
            }
        });
    }

    toggle.addEventListener('click', function () {
        collapsed = !collapsed;
        localStorage.setItem(storageKey, collapsed ? 'true' : 'false');
        applyState();
    });

    frame.querySelectorAll('.erp-sidebar-navigation details > summary').forEach(function (summary) {
        summary.addEventListener('click', function (event) {
            if (collapsed && !window.matchMedia('(max-width: 767px)').matches) {
                event.preventDefault();
            }
        });
        summary.addEventListener('pointerenter', function () {
            showFlyout(summary);
        });
        summary.addEventListener('pointerleave', function (event) {
            if (!flyout) {
                scheduleFlyoutClose();
                return;
            }

            const rect = flyout.getBoundingClientRect();
            if (event.clientX >= rect.left - 2
                && event.clientX <= rect.right
                && event.clientY >= rect.top
                && event.clientY <= rect.bottom) {
                window.clearTimeout(flyoutTimer);
                return;
            }
            scheduleFlyoutClose();
        });
        summary.addEventListener('focus', function () {
            showFlyout(summary);
        });
    });

    document.addEventListener('click', function (event) {
        if (!flyout) return;
        if (!flyout.contains(event.target) && !event.target.closest('.erp-sidebar-navigation details > summary')) {
            removeFlyout();
        }
    });

    window.addEventListener('resize', removeFlyout);

    applyState();
})();

(function () {
    var formRoute = /(?:^|\/)(?:create|edit)(?:\/|$)/i;
    var panel = null;
    var frame = null;
    var activeTrigger = null;
    var formPath = null;
    var submitted = false;

    function closePanel() {
        if (panel) panel.remove();
        panel = null;
        frame = null;
        formPath = null;
        submitted = false;

        if (activeTrigger && document.contains(activeTrigger)) {
            activeTrigger.focus();
        }
        activeTrigger = null;
    }

    function openForm(link, url) {
        var content = document.querySelector('.erp-main-content');
        if (!content) {
            window.location.assign(url.href);
            return;
        }

        closePanel();
        activeTrigger = link;
        formPath = url.pathname;

        var isModal = link.hasAttribute('data-inline-form-modal');
        panel = document.createElement(isModal ? 'dialog' : 'section');
        panel.className = 'erp-inline-form-panel' + (isModal ? ' erp-inline-form-modal' : '');
        panel.setAttribute('aria-label', link.getAttribute('aria-label') || link.title || link.textContent.trim() || 'Biểu mẫu');
        if (isModal) {
            var currentPanel = panel;
            currentPanel.addEventListener('close', function () {
                if (panel === currentPanel) closePanel();
            });
        }

        var header = document.createElement('div');
        header.className = 'erp-inline-form-panel-header';

        var title = document.createElement('h2');
        title.className = 'erp-inline-form-panel-title';
        title.textContent = link.getAttribute('aria-label') || link.title || link.textContent.trim() || 'Biểu mẫu';

        var closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.className = 'erp-inline-form-panel-close';
        closeButton.textContent = 'Đóng';
        closeButton.addEventListener('click', closePanel);

        header.appendChild(title);
        header.appendChild(closeButton);

        var loadingMessage = document.createElement('p');
        loadingMessage.className = 'erp-inline-form-loading';
        loadingMessage.setAttribute('role', 'status');
        loadingMessage.textContent = 'Đang tải biểu mẫu...';

        frame = document.createElement('iframe');
        frame.className = 'erp-inline-form-frame';
        frame.title = title.textContent;
        frame.loading = 'eager';
        var currentFrame = frame;

        currentFrame.addEventListener('load', function () {
            if (frame !== currentFrame) return;
            loadingMessage.remove();

            var currentUrl;

            try {
                currentUrl = new URL(currentFrame.contentWindow.location.href);
            } catch (error) {
                console.error('Không thể kiểm tra trang biểu mẫu.', error);
                return;
            }

            if (currentUrl.origin !== window.location.origin) return;

            if (currentUrl.pathname === window.location.pathname) {
                var shouldReload = submitted;
                closePanel();
                if (shouldReload) window.location.reload();
                return;
            }

            if (submitted && currentUrl.pathname !== formPath) {
                closePanel();
                window.location.reload();
            } else {
                submitted = false;
            }
        });

        url.searchParams.set('inline-form', '1');
        frame.src = url.href;
        panel.appendChild(header);
        panel.appendChild(loadingMessage);
        panel.appendChild(frame);
        content.prepend(panel);
        if (isModal) {
            panel.showModal();
            closeButton.focus();
        } else {
            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (!(event.target instanceof Element)) return;

        var link = event.target.closest('a[href]');
        if (!link || link.target === '_blank' || link.target === '_top' || link.hasAttribute('download') || link.hasAttribute('data-open-order-create')) return;

        var url;
        try {
            url = new URL(link.href, window.location.href);
        } catch (error) {
            return;
        }

        if (url.origin !== window.location.origin || (!link.hasAttribute('data-inline-form') && !formRoute.test(url.pathname))) return;

        event.preventDefault();
        openForm(link, url);
    });

    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin || !frame || event.source !== frame.contentWindow) return;

        if (event.data && event.data.type === 'erp-inline-form-resize') {
            var height = Number(event.data.height);
            if (Number.isFinite(height) && height > 0) {
                frame.style.height = Math.min(Math.max(height, 320), Math.round(window.innerHeight * 0.75)) + 'px';
            }
        } else if (event.data && event.data.type === 'erp-inline-form-submit') {
            submitted = true;
        }
    });
})();

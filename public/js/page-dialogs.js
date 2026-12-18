(function () {
    var notificationRegion = document.getElementById('page-notification-region');
    var dialog = document.getElementById('page-dialog');

    if (!notificationRegion || !dialog) return;

    var dialogTitle = document.getElementById('page-dialog-title');
    var dialogMessage = document.getElementById('page-dialog-message');
    var dialogInput = document.getElementById('page-dialog-input');
    var cancelButton = document.getElementById('page-dialog-cancel');
    var acceptButton = document.getElementById('page-dialog-accept');
    var dialogQueue = [];
    var activeDialog = null;
    var previouslyFocused = null;

    function showNotification(message) {
        var notification = document.createElement('div');
        var text = document.createElement('span');
        var closeButton = document.createElement('button');

        notification.className = 'page-notification';
        notification.setAttribute('role', 'status');
        text.textContent = String(message);
        closeButton.className = 'page-notification-close';
        closeButton.type = 'button';
        closeButton.setAttribute('aria-label', 'Đóng thông báo');
        closeButton.textContent = '×';
        closeButton.addEventListener('click', function () {
            notification.remove();
        });

        notification.appendChild(text);
        notification.appendChild(closeButton);
        notificationRegion.appendChild(notification);

        window.setTimeout(function () {
            notification.remove();
        }, 7000);
    }

    function showDialog(type, message, defaultValue) {
        return new Promise(function (resolve) {
            dialogQueue.push({
                type: type,
                message: String(message == null ? '' : message),
                defaultValue: defaultValue == null ? '' : String(defaultValue),
                resolve: resolve,
            });
            openNextDialog();
        });
    }

    function openNextDialog() {
        if (activeDialog || dialogQueue.length === 0) return;

        if (typeof dialog.showModal !== 'function') {
            showNotification('Trình duyệt này không hỗ trợ hộp thoại trong trang.');
            dialogQueue.shift().resolve(false);
            openNextDialog();
            return;
        }

        activeDialog = dialogQueue.shift();
        previouslyFocused = document.activeElement;
        dialogTitle.textContent = activeDialog.type === 'prompt' ? 'Nhập thông tin' : 'Xác nhận thao tác';
        dialogMessage.textContent = activeDialog.message;
        dialogInput.value = activeDialog.defaultValue;
        dialogInput.hidden = activeDialog.type !== 'prompt';
        dialog.setAttribute('role', activeDialog.type === 'confirm' ? 'alertdialog' : 'dialog');
        cancelButton.hidden = activeDialog.type === 'alert';
        acceptButton.textContent = activeDialog.type === 'prompt' ? 'Lưu' : 'Xác nhận';
        dialog.returnValue = '';
        dialog.showModal();

        if (activeDialog.type === 'prompt') {
            dialogInput.focus();
            dialogInput.select();
        } else {
            acceptButton.focus();
        }
    }

    dialog.addEventListener('close', function () {
        if (!activeDialog) return;

        var current = activeDialog;
        var result = dialog.returnValue;
        activeDialog = null;

        if (current.type === 'prompt') {
            current.resolve(result === 'accept' ? dialogInput.value : null);
        } else {
            current.resolve(result === 'accept');
        }

        if (previouslyFocused && document.contains(previouslyFocused)) {
            previouslyFocused.focus();
        }
        openNextDialog();
    });

    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) dialog.close('cancel');
    });

    window.alert = showNotification;
    window.pageNotify = showNotification;
    window.pageConfirm = function (message) {
        return showDialog('confirm', message);
    };
    window.pagePrompt = function (message, defaultValue) {
        return showDialog('prompt', message, defaultValue);
    };

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;

        if (form.dataset.pageConfirmBypass === 'true') {
            delete form.dataset.pageConfirmBypass;
            return;
        }

        event.preventDefault();
        var submitter = event.submitter;
        window.pageConfirm(form.dataset.confirm).then(function (confirmed) {
            if (!confirmed) return;

            form.dataset.pageConfirmBypass = 'true';
            if (typeof form.requestSubmit === 'function') {
                if (submitter && submitter.form === form) {
                    form.requestSubmit(submitter);
                } else {
                    form.requestSubmit();
                }
            } else {
                form.submit();
            }
        });
    }, true);

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) return;

        var trigger = event.target.closest('[data-confirm]');
        if (!trigger || trigger instanceof HTMLFormElement) return;
        if (trigger.dataset.pageConfirmBypass === 'true') {
            delete trigger.dataset.pageConfirmBypass;
            return;
        }

        var condition = trigger.dataset.confirmIf;
        if (condition) {
            var parts = condition.split('=');
            var form = trigger.form || trigger.closest('form');
            var field = form && form.elements.namedItem(parts[0]);
            if (parts.length !== 2 || !field || field.value !== parts[1]) return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        window.pageConfirm(trigger.dataset.confirm).then(function (confirmed) {
            if (!confirmed) return;

            if (trigger instanceof HTMLAnchorElement) {
                window.location.assign(trigger.href);
                return;
            }

            var form = trigger.form || trigger.closest('form');
            if (form && typeof form.requestSubmit === 'function') {
                form.requestSubmit(trigger);
                return;
            }

            trigger.dataset.pageConfirmBypass = 'true';
            trigger.click();
        });
    }, true);
})();

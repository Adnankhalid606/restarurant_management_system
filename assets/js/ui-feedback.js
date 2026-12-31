/**
 * RestoBar POS Shared UI Feedback Utility
 * Provides non-blocking Bootstrap 5.3 toast notifications and confirmation dialogs.
 */
(function () {
    'use strict';

    function ensureToastContainer() {
        let container = document.getElementById('rbToastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'rbToastContainer';
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = '1090';
            container.setAttribute('aria-live', 'polite');
            container.setAttribute('aria-atomic', 'true');
            document.body.appendChild(container);
        }
        return container;
    }

    function toast(message, variant = 'info', delay = 3500) {
        if (!window.bootstrap || !bootstrap.Toast) {
            return;
        }
        const container = ensureToastContainer();
        const variantMap = {
            success: { bg: 'text-bg-success', icon: 'bi-check-circle-fill' },
            danger: { bg: 'text-bg-danger', icon: 'bi-exclamation-triangle-fill' },
            warning: { bg: 'text-bg-warning', icon: 'bi-exclamation-circle-fill' },
            info: { bg: 'text-bg-dark', icon: 'bi-info-circle-fill' }
        };
        const cfg = variantMap[variant] || variantMap.info;

        const toastEl = document.createElement('div');
        toastEl.className = `toast align-items-center ${cfg.bg} border-0 shadow-sm`;
        toastEl.setAttribute('role', 'status');

        const wrapper = document.createElement('div');
        wrapper.className = 'd-flex';

        const body = document.createElement('div');
        body.className = 'toast-body d-flex align-items-center gap-2';
        const iconEl = document.createElement('i');
        iconEl.className = `bi ${cfg.icon}`;
        const textEl = document.createElement('span');
        textEl.textContent = String(message || '');
        body.appendChild(iconEl);
        body.appendChild(textEl);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn-close btn-close-white me-2 m-auto';
        closeBtn.setAttribute('data-bs-dismiss', 'toast');
        closeBtn.setAttribute('aria-label', 'Close');

        wrapper.appendChild(body);
        wrapper.appendChild(closeBtn);
        toastEl.appendChild(wrapper);
        container.appendChild(toastEl);

        const instance = new bootstrap.Toast(toastEl, { delay: delay });
        toastEl.addEventListener('hidden.bs.toast', function () {
            toastEl.remove();
        });
        instance.show();
    }

    function ensureConfirmModal() {
        let modalEl = document.getElementById('rbConfirmModal');
        if (!modalEl) {
            modalEl = document.createElement('div');
            modalEl.id = 'rbConfirmModal';
            modalEl.className = 'modal fade';
            modalEl.tabIndex = -1;
            modalEl.setAttribute('aria-hidden', 'true');
            modalEl.innerHTML = `
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content rb-surface">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold rb-text-primary" id="rbConfirmTitle">Confirm Action</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body rb-text-primary">
                            <div id="rbConfirmMessage"></div>
                            <div id="rbConfirmReasonBox" class="mt-3 d-none">
                                <label for="rbConfirmReason" class="form-label pos-form-label">Reason <span class="text-danger">*</span></label>
                                <input type="text" class="form-control pos-form-control" id="rbConfirmReason" maxlength="255" autocomplete="off">
                                <div class="invalid-feedback">Please enter a reason (at least 3 letters).</div>
                            </div>
                        </div>
                        <div class="modal-footer rb-surface-subtle">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal" id="rbConfirmCancel">Cancel</button>
                            <button type="button" class="btn btn-danger btn-sm px-3" id="rbConfirmAccept">Confirm</button>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modalEl);
        }
        return modalEl;
    }

    function confirmDialog(options) {
        const opts = Object.assign({
            title: 'Confirm Action',
            message: 'Are you sure you want to proceed?',
            confirmText: 'Confirm',
            cancelText: 'Cancel',
            variant: 'danger',
            askReason: false,
            onConfirm: null
        }, options || {});

        if (!window.bootstrap || !bootstrap.Modal) {
            const reason = opts.askReason ? window.prompt(opts.message + ' Reason:') : '';
            const accepted = opts.askReason ? reason : window.confirm(opts.message);
            if (accepted && typeof opts.onConfirm === 'function') {
                opts.onConfirm(reason);
            }
            return;
        }

        const modalEl = ensureConfirmModal();
        const titleEl = modalEl.querySelector('#rbConfirmTitle');
        const msgEl = modalEl.querySelector('#rbConfirmMessage');
        const cancelBtn = modalEl.querySelector('#rbConfirmCancel');
        const acceptBtn = modalEl.querySelector('#rbConfirmAccept');

        titleEl.textContent = opts.title;
        msgEl.textContent = opts.message;
        cancelBtn.textContent = opts.cancelText;
        acceptBtn.textContent = opts.confirmText;
        acceptBtn.className = `btn btn-${opts.variant} btn-sm px-3`;

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const newAccept = acceptBtn.cloneNode(true);
        acceptBtn.parentNode.replaceChild(newAccept, acceptBtn);

        const reasonInput = modalEl.querySelector('#rbConfirmReason');
        reasonInput.value = '';
        reasonInput.classList.remove('is-invalid');
        modalEl.querySelector('#rbConfirmReasonBox').classList.toggle('d-none', !opts.askReason);

        newAccept.addEventListener('click', function () {
            const reason = reasonInput.value.trim();
            if (opts.askReason && reason.length < 3) {
                reasonInput.classList.add('is-invalid');
                reasonInput.focus();
                return;
            }
            modal.hide();
            if (typeof opts.onConfirm === 'function') {
                opts.onConfirm(reason);
            }
        });

        modal.show();
    }

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        const msg = form.getAttribute('data-confirm');
        if (!msg || form.dataset.rbConfirmed === '1') return;
        e.preventDefault();
        confirmDialog({
            title: form.getAttribute('data-confirm-title') || 'Confirm Action',
            message: msg,
            confirmText: form.getAttribute('data-confirm-btn') || 'Confirm',
            variant: form.getAttribute('data-confirm-variant') || 'danger',
            askReason: form.hasAttribute('data-confirm-reason'),
            onConfirm: function (reason) {
                if (form.hasAttribute('data-confirm-reason')) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = form.getAttribute('data-confirm-reason');
                    input.value = reason;
                    form.appendChild(input);
                }
                form.dataset.rbConfirmed = '1';
                form.submit();
            }
        });
    });

    // Ignore a second click while a form is being saved (the server refuses the duplicate as well)
    window.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || form.method !== 'post' || e.defaultPrevented) return;
        if (form.dataset.rbSaving === '1') {
            e.preventDefault();
            return;
        }
        form.dataset.rbSaving = '1';
        setTimeout(function () { delete form.dataset.rbSaving; }, 10000);
    });

    window.RestoBarUI = {
        toast: toast,
        confirm: confirmDialog
    };
})();

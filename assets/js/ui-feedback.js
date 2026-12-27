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
                        <div class="modal-body rb-text-primary" id="rbConfirmMessage"></div>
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
            onConfirm: null
        }, options || {});

        if (!window.bootstrap || !bootstrap.Modal) {
            if (window.confirm(opts.message) && typeof opts.onConfirm === 'function') {
                opts.onConfirm();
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

        newAccept.addEventListener('click', function () {
            modal.hide();
            if (typeof opts.onConfirm === 'function') {
                opts.onConfirm();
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
            onConfirm: function () {
                form.dataset.rbConfirmed = '1';
                form.submit();
            }
        });
    });

    window.RestoBarUI = {
        toast: toast,
        confirm: confirmDialog
    };
})();

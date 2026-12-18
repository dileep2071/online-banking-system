(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: 2 });

    const closeSidebar = () => {
        document.body.classList.remove('sidebar-open');
        const button = $('[data-sidebar-open]');
        if (button) button.setAttribute('aria-expanded', 'false');
    };
    $$('[data-sidebar-open]').forEach(button => button.addEventListener('click', () => {
        document.body.classList.add('sidebar-open');
        button.setAttribute('aria-expanded', 'true');
    }));
    $$('[data-sidebar-close]').forEach(button => button.addEventListener('click', closeSidebar));

    const publicButton = $('[data-public-menu]');
    const publicNav = $('[data-public-nav]');
    if (publicButton && publicNav) publicButton.addEventListener('click', () => {
        const open = publicNav.classList.toggle('open');
        publicButton.setAttribute('aria-expanded', String(open));
    });

    $$('[data-dismiss]').forEach(button => button.addEventListener('click', () => {
        const alert = button.closest('.alert');
        if (alert) alert.remove();
    }));

    $$('[data-password-toggle]').forEach(button => button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', String(show));
        const label = $('span', button);
        if (label) label.textContent = show ? 'Hide' : 'Show';
    }));

    $$('[data-confirm]').forEach(form => form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm || 'Are you sure?')) event.preventDefault();
    }));

    $$('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));

    $$('[data-beneficiary-number]').forEach(button => button.addEventListener('click', () => {
        const target = document.getElementById(button.dataset.beneficiaryTarget || 'recipient_account_number');
        if (!target) return;
        target.value = button.dataset.beneficiaryNumber || '';
        target.dispatchEvent(new Event('input', { bubbles: true }));
        target.focus();
        if (target.form) target.form.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }));

    const transferForm = $('[data-transfer-form]');
    if (transferForm) {
        const timingInputs = $$('input[name="timing"]', transferForm);
        const schedule = $('[data-schedule-fields]', transferForm);
        const scheduleInput = $('[name="scheduled_for"]', transferForm);
        const updateTiming = () => {
            const selected = timingInputs.find(input => input.checked)?.value || 'immediate';
            if (schedule) schedule.classList.toggle('visible', selected === 'scheduled');
            if (scheduleInput) scheduleInput.required = selected === 'scheduled';
        };
        timingInputs.forEach(input => input.addEventListener('change', updateTiming));
        updateTiming();

        const updateSummary = () => {
            const amount = Number(($('[name="amount"]', transferForm)?.value || '0'));
            const sender = $('[name="sender_account_id"]', transferForm);
            const recipient = $('[name="recipient_account_number"]', transferForm);
            const description = $('[name="description"]', transferForm);
            const selectedSender = sender?.selectedOptions[0];
            const setText = (key, value) => {
                const element = $(`[data-summary="${key}"]`, transferForm.closest('.transaction-layout') || document);
                if (element) element.textContent = value;
            };
            setText('amount', money.format(Number.isFinite(amount) ? amount : 0));
            setText('sender', selectedSender?.dataset.summary || 'Select an account');
            setText('recipient', recipient?.value ? `•••• •••• ${recipient.value.slice(-4)}` : 'Not provided');
            setText('description', description?.value || 'No description');
            const timing = timingInputs.find(input => input.checked)?.value || 'immediate';
            setText('timing', timing === 'scheduled' ? (scheduleInput?.value || 'Choose date') : 'Immediate / review if required');
        };
        $$('input, select, textarea', transferForm).forEach(input => {
            input.addEventListener('input', updateSummary);
            input.addEventListener('change', updateSummary);
        });
        updateSummary();
    }

    const adjustmentForm = $('[data-adjustment-form]');
    if (adjustmentForm) {
        const amount = $('[name="amount"]', adjustmentForm);
        const account = $('[name="account_id"]', adjustmentForm);
        const update = () => {
            const amountTarget = $('[data-adjustment-amount]');
            const accountTarget = $('[data-adjustment-account]');
            if (amountTarget) amountTarget.textContent = money.format(Number(amount?.value || 0));
            if (accountTarget) accountTarget.textContent = account?.selectedOptions[0]?.dataset.summary || 'Select an account';
        };
        amount?.addEventListener('input', update);
        account?.addEventListener('change', update);
        update();
    }

    $$('[data-password-strength]').forEach(input => {
        const meter = document.getElementById(input.dataset.passwordStrength);
        if (!meter) return;
        input.addEventListener('input', () => {
            const value = input.value;
            let score = 0;
            if (value.length >= 8) score++;
            if (/[A-Z]/.test(value) && /[a-z]/.test(value)) score++;
            if (/\d/.test(value)) score++;
            if (/[^A-Za-z0-9]/.test(value)) score++;
            meter.dataset.score = String(score);
            meter.textContent = !value ? '' : ['Very weak', 'Weak', 'Fair', 'Good', 'Strong'][score];
        });
    });

    const pollJSON = async (url) => {
        const response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store'
        });
        if (!response.ok) throw new Error(`Request failed: ${response.status}`);
        return response.json();
    };

    $$('[data-transaction-polling]').forEach(element => {
        const url = element.dataset.transactionPolling;
        if (!url) return;
        let initialStatus = element.dataset.initialStatus || '';
        let stopped = false;
        const poll = async () => {
            if (stopped || document.hidden) return;
            try {
                const data = await pollJSON(url);
                if (!data.success || !data.transaction) return;
                const badge = $('[data-current-status]', element);
                if (badge) {
                    badge.textContent = data.transaction.status_label;
                    badge.className = `status status-${data.transaction.status_class}`;
                }
                const updated = $('[data-status-updated]', element);
                if (updated) updated.textContent = `Updated ${data.transaction.updated_at}`;
                if (data.transaction.status !== initialStatus) {
                    stopped = true;
                    window.setTimeout(() => window.location.reload(), 900);
                }
            } catch (_) {
                // Polling is progressive enhancement; the server-rendered page remains usable.
            }
        };
        const timer = window.setInterval(poll, 8000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
        window.addEventListener('pagehide', () => { stopped = true; window.clearInterval(timer); }, { once: true });
    });

    $$('[data-live-stats]').forEach(element => {
        const url = element.dataset.liveStats;
        if (!url) return;
        const poll = async () => {
            if (document.hidden) return;
            try {
                const data = await pollJSON(url);
                if (!data.success) return;
                $$('[data-live-key]', element).forEach(target => {
                    const value = data.stats?.[target.dataset.liveKey];
                    if (value === undefined) return;
                    target.textContent = target.hasAttribute('data-money') ? money.format(Number(value)) : String(value);
                });
                $$('[data-unread-count]').forEach(target => {
                    const count = Number(data.unread || 0);
                    target.textContent = count > 99 ? '99+' : String(count);
                    target.hidden = count === 0;
                });
                const time = $('[data-server-time]', element);
                if (time && data.server_time) time.textContent = data.server_time;
            } catch (_) { /* Keep the last successful server-rendered values. */ }
        };
        const timer = window.setInterval(poll, 15000);
        window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closeSidebar();
            if (publicNav) publicNav.classList.remove('open');
            if (publicButton) publicButton.setAttribute('aria-expanded', 'false');
        }
    });
})();

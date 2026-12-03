(() => {
    'use strict';
    document.querySelectorAll('[data-cash-print]').forEach(button => {
        button.addEventListener('click', () => window.print());
    });
    const form = document.querySelector('[data-cash-count]');
    if (!form) return;
    const formatter = new Intl.NumberFormat('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const money = cents => '₱' + formatter.format(cents / 100);
    const expected = Math.round(Number(form.dataset.expected) * 100);
    const summary = (key, cents) => {
        const element = document.querySelector(`[data-cash-summary="${key}"]`);
        if (element) element.textContent = money(cents);
    };
    const update = () => {
        let total = 0;
        form.querySelectorAll('[data-denomination]').forEach(input => {
            const pieces = input.value === '' ? 0 : Number(input.value);
            const valid = Number.isInteger(pieces) && pieces >= 0 && pieces <= 1000000;
            const subtotal = valid ? Number(input.dataset.denomination) * pieces * 100 : 0;
            const cell = input.closest('tr').querySelector('[data-cash-subtotal]');
            cell.textContent = valid ? money(subtotal) : 'Invalid';
            total += subtotal;
        });
        form.querySelector('[data-cash-total]').textContent = money(total);
        summary('counted', total);
        const variance = total - expected;
        const label = document.querySelector('[data-cash-label="variance"]');
        if (label) label.textContent = variance >= 0 ? 'Over' : 'Short';
        summary('variance', Math.abs(variance));
        let credits = 0;
        const names = form.querySelectorAll('[name="credit_name[]"]');
        form.querySelectorAll('[name="credit_amount[]"]').forEach((input, index) => {
            const amount = Number(input.value);
            if (names[index]?.value.trim() && Number.isFinite(amount) && amount > 0 && amount <= 9999999999) credits += Math.round(amount * 100);
        });
        summary('credits', credits);
    };
    form.addEventListener('input', update);
})();

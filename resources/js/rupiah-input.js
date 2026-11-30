const rupiah = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });

export function formatRupiahInput(input) {
    const before = input.value;
    const start = input.selectionStart;
    const digitsBeforeCaret = before.slice(0, start ?? before.length).replace(/\D/g, '').length;
    const digits = before.replace(/\D/g, '');
    input.value = digits ? rupiah.format(Number(digits)) : '';
    if (document.activeElement === input && start !== null) {
        let caret = 0;
        let seen = 0;
        while (caret < input.value.length && seen < digitsBeforeCaret) {
            if (/\d/.test(input.value[caret])) seen++;
            caret++;
        }
        input.setSelectionRange(caret, caret);
    }
    const amount = Number(digits);
    const min = Number(input.dataset.moneyMin ?? 0);
    const max = Number(input.dataset.moneyMax ?? Number.MAX_SAFE_INTEGER);
    input.setCustomValidity(digits && (amount < min || amount > max)
        ? 'Masukkan nominal antara Rp ' + rupiah.format(min) + ' dan Rp ' + rupiah.format(max) + '.'
        : '');
}

export function initRupiahInputs(scope = document) {
    scope.querySelectorAll('input[data-rupiah]').forEach(input => {
        if (input.dataset.rupiahReady) return;
        input.dataset.rupiahReady = 'true';
        formatRupiahInput(input);
        input.addEventListener('input', () => formatRupiahInput(input));
    });
}

const simulator = 'https://simulator.sandbox.midtrans.com';
const bankPaths = {
    bca: '/bca/va/index',
    bni: '/bni/va/index',
    bri: '/openapi/va/index?bank=bri',
    permata: '/openapi/va/index?bank=permata',
    mandiri: '/openapi/va/index?bank=mandiri',
};

export function bankSimulatorDetails(payment) {
    if (!payment) return null;
    if (payment.payment_type === 'echannel' && /^\d+$/.test(payment.biller_code ?? '') && /^\d+$/.test(payment.bill_key ?? '')) {
        return {
            url: simulator + bankPaths.mandiri,
            fields: [['Kode perusahaan Mandiri', payment.biller_code], ['Nomor tagihan Mandiri', payment.bill_key]],
        };
    }
    if (payment.payment_type !== 'bank_transfer') return null;

    const account = payment.permata_va_number
        ? { bank: 'permata', va_number: payment.permata_va_number }
        : Array.isArray(payment.va_numbers) && payment.va_numbers.find(item => item && Object.hasOwn(bankPaths, item.bank));
    if (!account || !/^\d+$/.test(account.va_number ?? '')) return null;

    return {
        url: simulator + bankPaths[account.bank],
        fields: [['Nomor VA ' + (account.bank === 'permata' ? 'Permata' : account.bank.toUpperCase()), account.va_number]],
    };
}

export function showQrisSimulator(url) {
    const panel = document.querySelector('[data-qr-panel]');
    if (!panel) return;
    panel.querySelector('[data-qr-url]').value = url;
    panel.querySelector('[data-qr-image]').src = url;
    panel.hidden = false;
    panel.dispatchEvent(new Event('qris-ready', { bubbles: true }));
}

export function showBankSimulator(payment) {
    const details = bankSimulatorDetails(payment);
    const panel = document.querySelector('[data-bank-panel]');
    if (!details || !panel) return;
    const fingerprint = JSON.stringify(details);
    if (panel.dataset.details === fingerprint) return;
    panel.dataset.details = fingerprint;

    const link = panel.querySelector('[data-bank-simulator]');
    link.href = details.url;
    const singleCode = details.fields.length === 1;
    const cancelMandiri = panel.querySelector('[data-cancel-mandiri]');
    if (cancelMandiri) cancelMandiri.hidden = singleCode;
    link.textContent = singleCode ? 'Salin Nomor VA & Buka Simulator' : 'Buka Simulator Bank';
    link.toggleAttribute('data-copy-bank-code', singleCode);

    const container = panel.querySelector('[data-bank-codes]');
    container.replaceChildren(...details.fields.map(([name, value]) => {
        const row = document.createElement('div');
        const label = document.createElement('label');
        const input = document.createElement('input');
        input.readOnly = true;
        input.value = value;
        label.append(name, input);
        row.append(label);
        if (details.fields.length > 1) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'button secondary';
            button.textContent = 'Salin ' + name.toLowerCase();
            button.setAttribute('data-copy-bank-code', '');
            row.append(button);
        }
        return row;
    }));
    panel.hidden = false;
}

export async function copySimulatorCode(control) {
    const widget = control.closest('[data-payment-methods]');
    let input = control.parentElement.querySelector('input');
    if (control.matches('[data-copy-simulator]')) {
        input = widget.querySelector('[data-qr-url]');
    } else if (control.matches('a')) {
        input = widget.querySelector('[data-bank-codes] input');
    }
    if (!input?.value) return;
    const status = widget.querySelector('[data-simulator-status]');

    try {
        await navigator.clipboard.writeText(input.value);
        status.textContent = 'Disalin. Tempel di kolom yang sesuai pada simulator.';
    } catch {
        input.select();
        if (document.execCommand('copy')) {
            status.textContent = 'Disalin. Tempel di kolom yang sesuai pada simulator.';
        } else {
            status.textContent = 'Salin kode dari kolom di atas, lalu tempel di simulator.';
        }
    }
}

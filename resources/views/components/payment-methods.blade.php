@props(['order'])
<div class="midtrans-widget" data-payment-methods data-qr-only="{{ $order->usesCoreQris() ? 'true' : 'false' }}">
    <div class="midtrans-header"><div><span class="midtrans-brand">midtrans</span><small class="midtrans-sub">SANDBOX GATEWAY</small></div><span class="badge badge-amber">Batas: {{ $order->expires_at->format('d M Y, H:i') }}</span></div>
    <p class="midtrans-section-title">Pilih Metode Pembayaran</p>
    <div class="midtrans-method-list" aria-label="Metode pembayaran Midtrans">
        <div class="midtrans-method-item">
            <button type="button" class="midtrans-method-trigger" data-method="credit_card" aria-expanded="false" aria-controls="method-card"><span class="midtrans-method-icon"><span class="material-symbols-outlined">credit_card</span></span><div class="midtrans-method-info"><strong>Credit / Debit Card</strong><small>Visa, Mastercard, JCB, Amex</small></div><div class="midtrans-card-badges"><span class="pay-chip">VISA</span><span class="pay-chip">MC</span><span class="pay-chip">JCB</span></div><span class="material-symbols-outlined">chevron_right</span></button>
            <div class="midtrans-method-body" id="method-card" hidden><label>Nomor Kartu Sandbox<input value="Diisi pada halaman aman Midtrans" readonly></label><div class="form-grid"><label>Masa Berlaku<input value="MM / YY" readonly></label><label>CVV<input value="•••" readonly></label></div><small class="muted">Masukkan kartu uji pada popup Midtrans Sandbox setelah menekan Bayar Sekarang.</small></div>
        </div>
        <div class="midtrans-method-item">
            <button type="button" class="midtrans-method-trigger" data-method="qris" aria-expanded="false" aria-controls="method-qris"><span class="midtrans-method-icon"><span class="material-symbols-outlined">qr_code_2</span></span><div class="midtrans-method-info"><strong>QRIS</strong><small>Bayar dengan aplikasi e-wallet atau mobile banking</small></div><span class="material-symbols-outlined">chevron_right</span></button>
            <div class="midtrans-method-body gopay-body" id="method-qris" hidden>
                <small class="muted">Kode QR pembayaran diterbitkan oleh Midtrans Sandbox.</small>
            </div>
        </div>
        <div class="midtrans-method-item">
            <button type="button" class="midtrans-method-trigger" data-method="gopay" aria-expanded="false" aria-controls="method-gopay"><span class="midtrans-method-icon gopay"><span class="material-symbols-outlined">account_balance_wallet</span></span><div class="midtrans-method-info"><strong>Go-Pay</strong><small>Pembayaran melalui dompet GoPay</small></div><div class="midtrans-card-badges"><span class="pay-chip gopay-chip">gopay</span></div><span class="material-symbols-outlined">chevron_right</span></button>
            <div class="midtrans-method-body gopay-body" id="method-gopay" hidden><small class="muted">Pembayaran GoPay dibuka lewat tautan aplikasi atau simulator Midtrans Sandbox. Pilih QRIS jika ingin membayar dengan kode QR.</small></div>
        </div>
        <div class="midtrans-method-item active">
            <button type="button" class="midtrans-method-trigger" data-method="bank_transfer" aria-expanded="true" aria-controls="method-bank"><span class="midtrans-method-icon bank"><span class="material-symbols-outlined">account_balance</span></span><div class="midtrans-method-info"><strong>Bank Transfer / Virtual Account</strong><small>BCA, Mandiri, BNI, BRI, Permata VA</small></div><div class="midtrans-card-badges"><span class="pay-chip">BCA</span><span class="pay-chip">BNI</span><span class="pay-chip">BRI</span></div><span class="material-symbols-outlined">chevron_right</span></button>
            <div class="midtrans-method-body" id="method-bank"><div class="midtrans-bank-pills">@foreach(['bca_va'=>'BCA','echannel'=>'Mandiri','bni_va'=>'BNI','bri_va'=>'BRI','permata_va'=>'Permata'] as $bank=>$name)<button type="button" class="bank-pill {{ $loop->first?'active':'' }}" data-bank="{{ $bank }}" aria-pressed="{{ $loop->first?'true':'false' }}">{{ $name }}</button>@endforeach</div><div class="va-number-box"><small data-bank-name>BCA Virtual Account</small><strong>Diterbitkan oleh Midtrans</strong></div></div>
        </div>
    </div>
    <button type="button" class="button" data-pay="{{ route('orders.pay',$order) }}" data-method="bank_transfer" data-bank="bca_va"><span class="material-symbols-outlined">lock</span><span data-pay-label>Bayar Sekarang (BCA VA)</span></button>
    <div class="midtrans-method-body midtrans-simulator" data-qr-panel @if(!$order->qrisUrl()) hidden @endif>
        <img data-qr-image @if($order->qrisUrl()) src="{{ $order->qrisUrl() }}" @endif alt="Kode QRIS pembayaran Midtrans" width="200" height="200">
        <label>URL gambar QRIS <input type="url" data-qr-url value="{{ $order->qrisUrl() }}" readonly></label>
        <a class="button secondary" data-copy-simulator href="https://simulator.sandbox.midtrans.com/v2/qris/index" target="_blank" rel="noopener noreferrer">Salin QR &amp; Buka Simulator</a>
        <small class="muted">Tempel URL di simulator, lalu pilih Scan QR.</small>
    </div>
    <div class="midtrans-method-body midtrans-simulator" data-bank-panel hidden>
        <div data-bank-codes></div>
        <a class="button secondary" data-bank-simulator target="_blank" rel="noopener noreferrer">Buka Simulator Bank</a>
        <small class="muted">Tempel kode pada kolom yang sesuai di simulator.</small>
        @unless($order->is_demo)
            <form method="post" action="{{ route('orders.cancel-mandiri', $order) }}" data-cancel-mandiri hidden>
                @csrf
                <p class="muted">Jika simulator Mandiri gagal, batalkan tagihan ini sebelum membuat adopsi dengan metode lain.</p>
                <button type="submit" class="button secondary">Batalkan Tagihan Mandiri</button>
            </form>
        @endunless
    </div>
    <p class="muted" data-simulator-status role="status"></p>
</div>

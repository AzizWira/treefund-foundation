<?php

namespace App\Services;

use App\Models\Adoption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MidtransService
{
    private function key(): string
    {
        $key = (string) config('treefund.midtrans.server_key');
        if ($key === '') {
            throw ValidationException::withMessages(['payment' => 'Pembayaran belum dikonfigurasi. Hubungi pengelola untuk mengaktifkan pembayaran Sandbox.']);
        }
        if (! str_starts_with($key, 'SB-Mid-server-')) {
            throw ValidationException::withMessages(['payment' => 'Konfigurasi pembayaran belum sesuai lingkungan Sandbox. Hubungi pengelola.']);
        }

        return $key;
    }

    public function token(Adoption $order): string
    {
        $this->key();
        if (! str_starts_with((string) config('treefund.midtrans.client_key'), 'SB-Mid-client-')) {
            throw ValidationException::withMessages(['payment' => 'Konfigurasi tampilan pembayaran Sandbox belum siap. Hubungi pengelola.']);
        }

        return Cache::lock('snap-order-'.$order->id, 35)->block(5, function () use ($order) {
            $order->refresh();
            abort_unless($order->status === 'pending' && $order->expires_at->isFuture(), 409, 'Pesanan tidak dapat dibayar.');
            abort_if($order->usesCoreQris(), 409, 'QRIS sudah dipilih untuk pesanan ini. Lanjutkan dengan QRIS.');
            if ($order->snap_token) {
                return $order->snap_token;
            }
            $minutes = max(1, (int) now()->diffInMinutes($order->expires_at, false));
            $result = Http::withBasicAuth($this->key(), '')->acceptJson()->timeout(20)->post(config('treefund.midtrans.snap_url'), [
                'transaction_details' => ['order_id' => $order->reference, 'gross_amount' => $order->total],
                'customer_details' => ['first_name' => $order->user->name, 'email' => $order->user->email, 'phone' => $order->user->phone],
                'item_details' => $order->items->map(fn ($item) => ['id' => (string) $item->offer_id, 'price' => $item->unit_price, 'quantity' => $item->quantity, 'name' => mb_substr($item->offer->species, 0, 45)])->all(),
                'credit_card' => ['secure' => true],
                'expiry' => ['unit' => 'minute', 'duration' => $minutes],
                'callbacks' => ['finish' => route('orders.show', $order)],
            ])->throw()->json();
            if (empty($result['token'])) {
                throw ValidationException::withMessages(['payment' => 'Midtrans belum mengembalikan token. Gunakan pemeriksaan status sebelum mencoba kembali.']);
            }
            $order->update(['snap_token' => $result['token'], 'payment_url' => $result['redirect_url'] ?? null]);

            return $result['token'];
        });
    }

    public function qris(Adoption $order): ?string
    {
        $key = $this->key();

        return Cache::lock('snap-order-'.$order->id, 35)->block(5, function () use ($order, $key): ?string {
            $order = DB::transaction(function () use ($order): Adoption {
                $order = Adoption::lockForUpdate()->findOrFail($order->id);
                abort_unless($order->status === 'pending' && $order->expires_at->isFuture(), 409, 'Pesanan tidak dapat dibayar.');
                if (! $order->hasProviderPayment()) {
                    $order->update(['payment_url' => Adoption::QRIS_REQUESTED]);
                }

                return $order;
            });
            if ($order->snap_token || $order->qrisUrl()) {
                return $order->qrisUrl();
            }

            $result = Http::withBasicAuth($key, '')->acceptJson()->timeout(20)->post(config('treefund.midtrans.api_url').'/charge', [
                'payment_type' => 'qris',
                'qris' => ['acquirer' => 'gopay'],
                'transaction_details' => ['order_id' => $order->reference, 'gross_amount' => $order->total],
                'custom_expiry' => [
                    'order_time' => $order->created_at->copy()->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                    'expiry_duration' => max(1, (int) round($order->created_at->diffInMinutes($order->expires_at))),
                    'unit' => 'minute',
                ],
            ]);
            $code = (string) $result->json('status_code', $result->status());
            if (in_array($code, ['400', '401', '402', '403', '408', '413'], true)) {
                Adoption::whereKey($order->id)->where('payment_url', Adoption::QRIS_REQUESTED)->update(['payment_url' => null]);
            }
            if ($code === '402') {
                throw ValidationException::withMessages(['payment' => 'QRIS Core API belum aktif untuk merchant Sandbox ini.']);
            }

            $data = $code === '406' ? $this->status($order) : $result->throw()->json();
            if (! in_array($code, ['201', '406'], true) || ! is_array($data) || ($data['payment_type'] ?? null) !== 'qris' || ($data['transaction_status'] ?? null) !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'Kode QR belum tersedia dari Midtrans. Periksa status atau coba kembali.']);
            }
            $this->validateIdentity($order, $data);
            $url = collect($data['actions'] ?? [])->firstWhere('name', 'generate-qr-code')['url'] ?? null;
            $apiUrl = rtrim(config('treefund.midtrans.api_url'), '/');
            $qrPattern = '~^'.preg_quote($apiUrl, '~').'/qris/[a-zA-Z0-9-]+/qr-code$~D';
            if ($code === '406' && is_string($data['transaction_id'] ?? null)) {
                $url = $apiUrl.'/qris/'.rawurlencode($data['transaction_id']).'/qr-code';
            }
            if (! is_string($url) || ! preg_match($qrPattern, $url)) {
                throw ValidationException::withMessages(['payment' => 'Midtrans belum memberikan URL QR yang valid.']);
            }
            $order->update(['payment_url' => $url]);

            return $url;
        });
    }

    public function cancelMandiri(Adoption $order): string
    {
        return Cache::lock('snap-order-'.$order->id, 60)->block(5, function () use ($order): string {
            $order->refresh();
            if ($order->status !== 'pending') {
                return $order->status;
            }
            if ($order->is_demo || ! $order->snap_token) {
                throw ValidationException::withMessages(['payment' => 'Pesanan ini belum mempunyai tagihan Mandiri.']);
            }

            $payment = $this->status($order);
            if (($payment['payment_type'] ?? null) !== 'echannel') {
                throw ValidationException::withMessages(['payment' => 'Pembatalan ini hanya tersedia untuk tagihan Mandiri.']);
            }

            if ($payment['transaction_status'] === 'pending') {
                $response = Http::withBasicAuth($this->key(), '')->acceptJson()->withBody('')->timeout(15)
                    ->send('POST', config('treefund.midtrans.api_url').'/'.rawurlencode($order->reference).'/cancel');
                $payment = $this->status($order);
                if ($payment['transaction_status'] === 'pending') {
                    logger()->warning('Midtrans has not confirmed the Mandiri cancellation.', [
                        'adoption_id' => $order->id,
                        'http_status' => $response->status(),
                        'midtrans_code' => $response->json('status_code'),
                    ]);
                }
            }

            app(AdoptionService::class)->applyProviderStatus($order, $payment);

            return $order->fresh()->status;
        });
    }

    public function reconcile(Adoption $order): ?array
    {
        $service = app(AdoptionService::class);
        if (! $order->hasProviderPayment()) {
            $service->expireUnissued($order);

            return null;
        }

        $allowNotFound = $order->payment_url === Adoption::QRIS_REQUESTED
            && $order->expires_at->copy()->addMinute()->isPast();
        $payment = $this->status($order, $allowNotFound);
        if ($payment === []) {
            Adoption::whereKey($order->id)->where('payment_url', Adoption::QRIS_REQUESTED)->update(['payment_url' => null]);
            $service->expireUnissued($order);

            return null;
        }

        $service->applyProviderStatus($order, $payment);

        return $payment;
    }

    public function status(Adoption $order, bool $allowNotFound = false): array
    {
        $response = Http::withBasicAuth($this->key(), '')->acceptJson()->timeout(15)->get(config('treefund.midtrans.api_url').'/'.rawurlencode($order->reference).'/status');
        if ($allowNotFound && (string) $response->json('status_code') === '404') {
            return [];
        }
        $data = $response->throw()->json();
        $this->validateIdentity($order, $data);

        return $data;
    }

    public function validateIdentity(Adoption $order, array $data): void
    {
        abort_unless(($data['order_id'] ?? null) === $order->reference, 422, 'Nomor pesanan tidak cocok.');
        $gross = (string) ($data['gross_amount'] ?? '');
        abort_unless(preg_match('/^0*'.preg_quote((string) $order->total, '/').'(\.0{1,2})?$/', $gross), 422, 'Nominal pembayaran tidak cocok.');
    }

    public function notification(array $payload): void
    {
        $signature = hash('sha512', ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$this->key());
        abort_unless(hash_equals($signature, (string) ($payload['signature_key'] ?? '')), 403, 'Signature Midtrans tidak valid.');
        $order = Adoption::where('reference', $payload['order_id'] ?? '')->firstOrFail();
        $this->validateIdentity($order, $payload);
        // Status is obtained from the authenticated API: signature does not cover transaction_status.
        app(AdoptionService::class)->applyProviderStatus($order, $this->status($order));
    }
}

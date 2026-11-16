<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Adoption extends Model
{
    public const QRIS_REQUESTED = 'qris:requested';

    protected $table = 'adoptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'paid_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    protected $hidden = ['snap_token', 'payment_url', 'transaction_id', 'checkout_request_id'];

    public function hasProviderPayment(): bool
    {
        return filled($this->snap_token) || $this->usesCoreQris();
    }

    public function usesCoreQris(): bool
    {
        return blank($this->snap_token) && filled($this->payment_url);
    }

    public function qrisUrl(): ?string
    {
        return $this->usesCoreQris() && $this->payment_url !== self::QRIS_REQUESTED ? $this->payment_url : null;
    }

    public function user(): mixed
    {
        return $this->belongsTo(User::class);
    }

    public function items(): mixed
    {
        return $this->hasMany(AdoptionItem::class);
    }

    public function certificate(): mixed
    {
        return $this->hasOne(Certificate::class);
    }
}

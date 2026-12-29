<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Payments\Emv\Tlv;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = [
        'payment_id',
        'slug',
        'transaction_id',
        'merchant_id',
        'payment_account_id',
        'order_id',
        'amount',
        'currency',
        'fee_amount',
        'net_amount',
        'status',
        'qr_payload',
        'description',
        'customer_name',
        'customer_email',
        'customer_phone',
        'callback_url',
        'return_url',
        'metadata',
        'idempotency_key',
        'request_hash',
        'client_ip',
        'expires_at',
    ];

    protected $hidden = [
        'qr_payload',
        'request_hash',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'qr_payload' => 'encrypted',
            'metadata' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'callback_sent_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function account(): BelongsTo
    {
        // withTrashed: a deleted account's name still shows in payment history.
        return $this->belongsTo(PaymentAccount::class, 'payment_account_id')->withTrashed();
    }

    /** The payment link this payment came through, if any. */
    public function paymentLink(): BelongsTo
    {
        return $this->belongsTo(PaymentLink::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderBy('id');
    }

    public function callbackDeliveries(): HasMany
    {
        return $this->hasMany(CallbackDelivery::class)->orderBy('id');
    }

    /**
     * The forwarded SMS that verified this payment (SMS / auto verification).
     */
    public function smsMessage(): BelongsTo
    {
        return $this->belongsTo(SmsMessage::class, 'sms_message_id');
    }

    /**
     * The paid payment that was already verified with this bank / wallet
     * reference (TID), if any. One bank transfer can only pay one order.
     */
    public static function verifiedWithReference(?string $reference, ?int $exceptId = null): ?self
    {
        $reference = trim((string) $reference);
        if ($reference === '') {
            return null;
        }

        return self::query()
            ->where('status', PaymentStatus::Paid->value)
            ->where('verification_reference', $reference)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->first();
    }

    public function isPending(): bool
    {
        return $this->status === PaymentStatus::Pending;
    }

    /**
     * Does the QR carry the amount? An EMVCo QR shown as issued ("static"
     * QR mode) has no tag 54, so the payer must type the amount.
     */
    public function qrCarriesAmount(): bool
    {
        $payload = (string) $this->qr_payload;

        if (! str_starts_with($payload, '000201')) {
            return true;
        }

        try {
            return Tlv::find(Tlv::parse($payload), '54') !== null;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Pending in the database but already past its expiry time.
     */
    public function hasLapsed(): bool
    {
        return $this->isPending() && $this->expires_at->isPast();
    }

    public function remainingSeconds(): int
    {
        if (! $this->isPending()) {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($this->expires_at, false));
    }

    public function checkoutUrl(): string
    {
        return route('checkout.show', $this->payment_id);
    }

    /**
     * Short, anonymous checkout link (/s/{slug}) on the configured short-link
     * base URL (a neutral domain if set, else this app). Null if no slug yet.
     */
    public function shortUrl(): ?string
    {
        if (! $this->slug) {
            return null;
        }

        $base = (string) app(Settings::class)->get('checkout.short_base_url');
        $base = $base !== '' ? rtrim($base, '/') : rtrim(url('/'), '/');

        return $base.'/s/'.$this->slug;
    }

    /**
     * Public representation shared by the API response and merchant callbacks.
     */
    public function toApiArray(): array
    {
        return [
            'payment_id' => $this->payment_id,
            'transaction_id' => $this->transaction_id,
            'order_id' => $this->order_id,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'fee' => $this->fee_amount,
            'net_amount' => $this->net_amount,
            'status' => $this->status->value,
            'checkout_url' => $this->checkoutUrl(),
            'short_url' => $this->shortUrl(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Payments;

use App\Models\Merchant;
use App\Models\Payout;
use App\Models\User;
use App\Payments\Exceptions\GatewayException;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Telegram\TelegramNotifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Merchant withdrawals. Requesting one freezes the amount (it leaves the
 * available balance immediately); an admin later marks it paid or rejected.
 */
class PayoutService
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  array{method: string, account_number: string, amount: string|float, account_name?: ?string, note?: ?string}  $data
     *
     * @throws GatewayException
     */
    public function request(Merchant $merchant, array $data, array $extra = []): Payout
    {
        if (! $this->settings->get('payout.enabled')) {
            throw new GatewayException('Pay-Out is currently disabled.', 'payout_disabled', 503);
        }
        if (! $merchant->is_active) {
            throw new GatewayException('This merchant account is disabled.', 'merchant_disabled', 403);
        }
        if (! array_key_exists($data['method'], Payout::METHODS)) {
            throw new GatewayException('Unsupported payout method.', 'invalid_method', 422);
        }

        $amount = round((float) $data['amount'], 2);
        $min = (float) $this->settings->get('payout.min_amount');
        $max = (float) $this->settings->get('payout.max_amount');

        if ($amount < $min || $amount > $max) {
            throw new GatewayException("Amount must be between {$min} and {$max} PKR.", 'amount_out_of_range', 422);
        }

        return DB::transaction(function () use ($merchant, $data, $amount, $extra) {
            // Lock the merchant row so two requests cannot both pass the balance check.
            $locked = Merchant::query()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();

            if ($amount > $locked->availableBalance()) {
                throw new GatewayException('Amount is more than your available balance.', 'insufficient_balance', 422);
            }

            // Per merchant, per day (Pakistan time); 0 = no daily limit.
            $limit = (float) $this->settings->get('payout.daily_limit');
            if ($limit > 0) {
                $today = (float) $locked->payouts()
                    ->whereIn('status', ['pending', 'paid'])
                    ->where('created_at', '>=', LocalTime::startOfDay())
                    ->sum('amount');

                if ($today + $amount > $limit) {
                    throw new GatewayException(
                        'This withdrawal would pass the daily limit of '.number_format($limit, 2).' PKR (already requested today: '.number_format($today, 2).' PKR).',
                        'daily_limit_exceeded',
                        422,
                    );
                }
            }

            return Payout::query()->create([
                'payout_ref' => Payout::newRef(),
                'merchant_id' => $locked->id,
                'method' => $data['method'],
                'account_name' => $data['account_name'] ?? null,
                'account_number' => $data['account_number'],
                'amount' => number_format($amount, 2, '.', ''),
                'currency' => 'PKR',
                'status' => 'pending',
                'note' => $data['note'] ?? null,
            ] + $extra);
        });
    }

    /**
     * request() for the API with an Idempotency-Key: the same key and body
     * return the first payout (replayed = true) instead of creating a second
     * withdrawal; the same key with a different body is refused.
     *
     * @return array{0: Payout, 1: bool} [payout, replayed]
     *
     * @throws GatewayException
     */
    public function requestIdempotent(Merchant $merchant, array $data, string $key): array
    {
        $hash = hash('sha256', json_encode([
            $data['method'],
            $data['account_number'],
            number_format(round((float) $data['amount'], 2), 2, '.', ''),
            $data['account_name'] ?? null,
            $data['note'] ?? null,
        ]));

        $replay = function () use ($merchant, $key, $hash): ?array {
            $found = $merchant->payouts()->where('idempotency_key', $key)->first();
            if (! $found) {
                return null;
            }
            if ($found->request_hash !== $hash) {
                throw new GatewayException('This Idempotency-Key was already used for a different withdrawal.', 'idempotency_conflict', 409);
            }

            return [$found, true];
        };

        if ($existing = $replay()) {
            return $existing;
        }

        try {
            return [$this->request($merchant, $data, ['idempotency_key' => $key, 'request_hash' => $hash]), false];
        } catch (UniqueConstraintViolationException $e) {
            // Two identical requests raced: the other one won, return its payout.
            return $replay() ?? throw $e;
        }
    }

    /**
     * Admin confirms the money was sent. Returns false if it was not pending.
     */
    public function markPaid(Payout $payout, User $admin, ?string $reference = null, ?string $note = null): bool
    {
        return $this->settle($payout, 'paid', $admin, $reference, $note);
    }

    /**
     * Admin rejects: the amount returns to the merchant's available balance.
     */
    public function reject(Payout $payout, User $admin, ?string $note = null): bool
    {
        return $this->settle($payout, 'rejected', $admin, null, $note);
    }

    private function settle(Payout $payout, string $status, User $admin, ?string $reference, ?string $note): bool
    {
        $affected = Payout::query()
            ->whereKey($payout->getKey())
            ->where('status', 'pending')
            ->update([
                'status' => $status,
                'reference' => $reference,
                'admin_note' => $note,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

        $payout->refresh();

        if ($affected > 0) {
            try {
                app(TelegramNotifier::class)->payoutSettled($payout);
            } catch (\Throwable) {
                // Best-effort Telegram notification.
            }
        }

        return $affected > 0;
    }
}

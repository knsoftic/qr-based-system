<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\CallbackDelivery;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Payments\PaymentService;
use App\Support\CloudflareIps;
use App\Support\Settings;
use App\Support\UrlGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

/**
 * Regression tests for the issues found in the system review.
 */
class HardeningTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response('ok', 200)]);
    }

    private function device(string $name = 'phone'): array
    {
        $device = new SmsDevice(['name' => $name, 'is_active' => true]);
        $key = $device->issueKey();
        $device->save();

        return [$device, $key];
    }

    private function account(array $attributes = []): PaymentAccount
    {
        return $this->makeAccount('PK00DEMO'.str_pad((string) ++$this->seq, 16, '0', STR_PAD_LEFT), $attributes);
    }

    /** A pending payment of $amount on its own account. */
    private function pending(string $amount = '1500.00', ?PaymentAccount $account = null): Payment
    {
        [$merchant, $secret] = $this->makeMerchant();
        $account ??= $this->account();
        // Only this account may take the payment.
        PaymentAccount::query()->whereKeyNot($account->id)->update(['is_active' => false]);
        $this->createPayment($merchant, $secret, ['amount' => $amount, 'order_id' => 'O-'.Str::random(6)])->assertCreated();
        PaymentAccount::query()->update(['is_active' => true]);

        return Payment::query()->latest('id')->firstOrFail();
    }

    private function sms(string $key, string $body, string $sender = 'easypaisa')
    {
        return $this->withToken($key)->postJson('/api/v1/sms', [
            'message_id' => Str::uuid()->toString(),
            'sender' => $sender,
            'body' => $body,
            'received_at' => now()->getTimestampMs(),
        ])->assertSuccessful();
    }

    // 1. One bank transfer can verify only one payment ---------------------

    public function test_the_same_sms_arriving_again_cannot_verify_a_second_payment(): void
    {
        [, $key] = $this->device();
        $first = $this->pending();
        $text = 'Rs. 1,500.00 received from 0300-1234567. TID: 7788AA';

        $this->sms($key, $text);
        $this->assertSame(PaymentStatus::Paid, $first->fresh()->status);

        $second = $this->pending();
        $this->sms($key, $text); // same message, new message_id (e.g. app re-installed)

        $this->assertSame(PaymentStatus::Pending, $second->fresh()->status);
        $copy = SmsMessage::query()->latest('id')->first();
        $this->assertNotNull($copy->duplicate_of_id);
        $this->get(route('admin.sms.index'))->assertRedirect(); // guest
        $this->actingAs($this->makeAdmin())->get(route('admin.sms.index'))->assertSee('Duplicate of #'.$copy->duplicate_of_id);
    }

    public function test_a_bank_reference_that_already_verified_a_payment_is_not_reused(): void
    {
        [, $key] = $this->device();
        $first = $this->pending();
        $this->sms($key, 'Rs. 1,500.00 received from 0300-1234567. TID: 99ZZ11');
        $this->assertSame('99ZZ11', $first->fresh()->verification_reference);

        $second = $this->pending();
        $this->sms($key, 'Dear customer, PKR 1500.00 received. TID: 99ZZ11. Thank you');

        $this->assertSame(PaymentStatus::Pending, $second->fresh()->status);
    }

    public function test_the_verification_api_and_admin_refuse_a_used_reference(): void
    {
        $verifierKey = 'vk_'.Str::random(32);
        app(Settings::class)->set(['verification.key_hash' => hash('sha256', $verifierKey)]);
        $first = $this->pending();
        $this->postJson('/api/v1/verifications', ['transaction_id' => $first->transaction_id, 'reference' => 'BANK-77'], ['X-Verifier-Key' => $verifierKey])->assertOk();

        $second = $this->pending();
        $this->postJson('/api/v1/verifications', ['transaction_id' => $second->transaction_id, 'reference' => 'BANK-77'], ['X-Verifier-Key' => $verifierKey])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'reference_already_used');

        $this->actingAs($this->makeAdmin());
        $this->post(route('admin.transactions.paid', $second), ['reference' => 'BANK-77'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, $first->transaction_id));
        $this->assertSame(PaymentStatus::Pending, $second->fresh()->status);
    }

    // 2. An SMS verifies only payments made to its own phone's accounts -----

    public function test_an_sms_only_verifies_payments_on_its_own_phones_accounts(): void
    {
        [$phoneA, $keyA] = $this->device('phone A');
        [, $keyB] = $this->device('phone B');
        $accountA = $this->account(['name' => 'Account A']);
        $accountA->forceFill(['sms_device_id' => $phoneA->id])->save();
        $payment = $this->pending('1500.00', $accountA);

        // The money did not arrive in account A: an SMS from another phone is ignored.
        $this->sms($keyB, 'Rs. 1,500.00 received from 0300-1234567. TID: B-1');
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        $this->sms($keyA, 'Rs. 1,500.00 received from 0300-1234567. TID: A-1');
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        // And phone A's SMS never verifies a payment on an unlinked account.
        $other = $this->pending('1500.00');
        $this->sms($keyA, 'Rs. 1,500.00 received from 0300-7654321. TID: A-2');
        $this->assertSame(PaymentStatus::Pending, $other->fresh()->status);
    }

    public function test_only_trusted_senders_auto_verify_when_a_list_is_set(): void
    {
        app(Settings::class)->set(['verification.sms_senders' => "jazzcash\n8558"]);
        [, $key] = $this->device();
        $payment = $this->pending();

        $this->sms($key, 'Rs. 1,500.00 received. TID: P-1', 'FoodPromo');
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        $this->sms($key, 'Rs. 1,500.00 received. TID: J-1', 'JazzCash');
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_admin_links_an_account_to_a_phone_and_sets_trusted_senders(): void
    {
        $this->actingAs($this->makeAdmin());
        [$phone] = $this->device('easypaisa phone');
        $account = $this->account(['name' => 'Wallet 1']);

        $this->put(route('admin.accounts.update', $account), [
            'name' => 'Wallet 1', 'priority' => 100, 'sms_device_id' => $phone->id,
        ])->assertRedirect();
        $this->assertSame($phone->id, $account->fresh()->sms_device_id);

        $this->post(route('admin.sms.settings'), ['sms_auto_verify' => 1, 'sms_threshold' => 80, 'sms_senders' => " JazzCash ,easypaisa\n\n8558 "])
            ->assertRedirect();
        $this->assertSame("jazzcash\neasypaisa\n8558", app(Settings::class)->get('verification.sms_senders'));
        $this->get(route('admin.sms.devices'))->assertSee('Verifies: Wallet 1');
    }

    // 3. Pay-out requests cannot be duplicated --------------------------------

    private function fundedMerchant(float $net = 10000): array
    {
        [$merchant, $secret] = $this->makeMerchant();
        $this->fundMerchant($merchant, $net);

        return [$merchant, $secret];
    }

    private function payoutBody(int $amount = 2000): array
    {
        return ['method' => 'easypaisa', 'account_number' => '03001234567', 'amount' => $amount];
    }

    public function test_a_payout_retried_with_the_same_key_is_not_created_twice(): void
    {
        [$merchant, $secret] = $this->fundedMerchant();
        $ts = time();

        $first = $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(), ['Idempotency-Key' => 'po-abc'], $ts)->assertCreated();
        // Exact retry (same signature, same key): the same payout comes back.
        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(), ['Idempotency-Key' => 'po-abc'], $ts)
            ->assertOk()
            ->assertJsonPath('data.payout_ref', $first->json('data.payout_ref'));
        // A fresh signature with the same key: still the same payout.
        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(), ['Idempotency-Key' => 'po-abc'])->assertOk();
        // Same key, different withdrawal: refused.
        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(3000), ['Idempotency-Key' => 'po-abc'])
            ->assertStatus(409)->assertJsonPath('error.code', 'idempotency_conflict');

        $this->assertSame(1, $merchant->payouts()->count());
    }

    public function test_a_captured_payout_request_cannot_be_replayed_with_a_new_key(): void
    {
        [$merchant, $secret] = $this->fundedMerchant();
        $ts = time();

        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(), [], $ts)->assertCreated();
        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(), ['Idempotency-Key' => 'attacker-key'], $ts)
            ->assertStatus(401)->assertJsonPath('error.code', 'replayed_request');

        $this->assertSame(1, $merchant->payouts()->count());
    }

    public function test_the_daily_payout_limit_is_enforced(): void
    {
        app(Settings::class)->set(['payout.daily_limit' => 3000.0]);
        [$merchant, $secret] = $this->fundedMerchant();

        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(2000))->assertCreated();
        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(1500))
            ->assertStatus(422)->assertJsonPath('error.code', 'daily_limit_exceeded');

        app(Settings::class)->set(['payout.daily_limit' => 0.0]); // 0 = no limit
        $this->signedJson('POST', '/api/v1/payouts', $merchant, $secret, $this->payoutBody(1600))->assertCreated();
    }

    // 4. Account limits: Pakistan day, open payments counted ----------------

    public function test_account_limits_count_open_payments(): void
    {
        $account = $this->account(['daily_limit' => 1000]);
        $this->pending('800.00', $account);

        $account->refresh();
        $this->assertFalse($account->canAccept(300));
        $this->assertTrue($account->canAccept(200));
    }

    public function test_the_daily_limit_resets_at_midnight_pakistan_time(): void
    {
        // 20:00 UTC on 3 Dec = 01:00 on 4 Dec in Pakistan.
        $this->travelTo(Carbon::parse('2026-12-03 20:00:00', 'UTC'));
        [$merchant] = $this->makeMerchant();
        $account = $this->account(['daily_limit' => 1000]);
        $paidAt = fn (string $utc, string $order) => (new Payment)->forceFill([
            'merchant_id' => $merchant->id, 'payment_id' => 'pay_'.$order, 'transaction_id' => 'TXN'.$order, 'order_id' => $order,
            'payment_account_id' => $account->id, 'amount' => 400, 'currency' => 'PKR', 'net_amount' => 400, 'status' => 'paid',
            'paid_at' => Carbon::parse($utc, 'UTC'), 'idempotency_key' => 'k'.$order, 'request_hash' => $order, 'expires_at' => now(),
        ])->save();
        $paidAt('2026-12-03 18:30:00', 'YDAY');  // 23:30 on 3 Dec in Pakistan: yesterday
        $paidAt('2026-12-03 19:30:00', 'TODAY'); // 00:30 on 4 Dec in Pakistan: today

        $this->assertSame(400.0, $account->usedToday());
    }

    // 6. A new status gets its own callback retries --------------------------

    public function test_a_reversed_payment_callback_is_retried(): void
    {
        config(['gateway.callback_max_attempts' => 3]);
        [$merchant] = $this->makeMerchant(['callback_url' => 'https://shop.example.com/cb']);
        $payment = $merchant->payments()->create([
            'payment_id' => 'pay_rv', 'transaction_id' => 'TXNRV', 'order_id' => 'RV-1', 'amount' => 500, 'currency' => 'PKR',
            'net_amount' => 500, 'status' => 'paid', 'paid_at' => now(), 'idempotency_key' => 'krv', 'request_hash' => 'rv',
            'expires_at' => now(), 'callback_sent_at' => now()->subHour(),
        ]);
        // The paid callback already used every attempt, an hour ago.
        foreach (range(1, 3) as $i) {
            CallbackDelivery::query()->create(['payment_id' => $payment->id, 'url' => 'https://shop.example.com/cb', 'payload' => ['event' => 'payment.paid'], 'attempt' => $i, 'success' => $i === 3])
                ->forceFill(['created_at' => now()->subHour()])->save();
        }

        app(PaymentService::class)->override($payment, PaymentStatus::Failed, 'admin:1', ['note' => 'not received']);
        $this->assertNull($payment->fresh()->callback_sent_at);

        $this->artisan('payments:retry-callbacks')->assertSuccessful();

        Http::assertSent(fn (Request $r) => json_decode($r->body(), true)['event'] === 'payment.failed');
        $this->assertNotNull($payment->fresh()->callback_sent_at);
    }

    // 7. Test Pay-In is server-side: the API IP allowlist does not apply ------

    public function test_the_admin_test_payin_works_with_an_empty_ip_allowlist(): void
    {
        [$merchant, $secret] = $this->makeMerchant(['payin_ip_allowlist' => null]);
        $this->account();

        // A real API call from this IP is blocked ...
        $this->createPayment($merchant, $secret)->assertStatus(403)->assertJsonPath('error.code', 'ip_not_allowed');

        // ... the admin's server-side test is not.
        $this->actingAs($this->makeAdmin());
        $this->post(route('admin.merchants.test', $merchant), ['amount' => 50])->assertRedirect();
        $this->assertSame(1, $merchant->payments()->count());
    }

    // 8–10. Proxies, URL guard -----------------------------------------------

    public function test_trusted_proxies_expand_the_cloudflare_keyword(): void
    {
        $this->assertSame('*', CloudflareIps::expand('*'));

        $list = CloudflareIps::expand('cloudflare, 10.0.0.1');
        $this->assertContains('173.245.48.0/20', $list);
        $this->assertContains('2400:cb00::/32', $list);
        $this->assertContains('10.0.0.1', $list);
    }

    public function test_the_url_guard_never_needs_the_network_in_tests(): void
    {
        $this->assertTrue(UrlGuard::isAllowed('https://shop.example.com/cb'));
        $this->assertFalse(UrlGuard::isAllowed('https://localhost/cb'));
        $this->assertFalse(UrlGuard::isAllowed('https://db.internal/cb'));
        $this->assertFalse(UrlGuard::isAllowed('https://does-not-exist.invalid/cb'));
    }
}

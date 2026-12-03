<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\PaymentAccount;
use App\Telegram\LinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class DedicatedAccountTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function account(string $digits, array $attributes = [], ?Merchant $reservedFor = null): PaymentAccount
    {
        $account = $this->makeAccount('PK00DEMO'.str_pad($digits, 16, '0', STR_PAD_LEFT), $attributes);
        if ($reservedFor) {
            $account->forceFill(['merchant_id' => $reservedFor->id])->save();
        }

        return $account;
    }

    public function test_a_merchant_with_reserved_accounts_only_uses_them(): void
    {
        [$vip, $secret] = $this->makeMerchant(['name' => 'VIP Shop']);
        $this->account('1');                                   // shared pool
        $reserved = $this->account('2', [], $vip);

        // Same amount twice too: the shared account is still never used.
        foreach ([100, 250, 100, 900] as $i => $amount) {
            $this->createPayment($vip, $secret, ['amount' => $amount, 'order_id' => 'VIP-'.$i])->assertCreated();
        }

        $this->assertSame([$reserved->id], $vip->payments()->distinct()->pluck('payment_account_id')->all());
    }

    public function test_other_merchants_never_use_a_reserved_account(): void
    {
        [$vip] = $this->makeMerchant(['name' => 'VIP Shop']);
        [$other, $secret] = $this->makeMerchant(['name' => 'Other Shop']);
        $shared = $this->account('1');
        $this->account('2', [], $vip);

        // Same amount every time: the router would prefer a "free" account, but
        // the reserved one is not in this merchant's pool at all.
        foreach (range(1, 4) as $i) {
            $this->createPayment($other, $secret, ['amount' => 100, 'order_id' => 'O-'.$i])->assertCreated();
        }

        $this->assertSame([$shared->id], $other->payments()->distinct()->pluck('payment_account_id')->all());
    }

    public function test_payments_are_refused_when_every_reserved_account_is_unavailable(): void
    {
        [$vip, $secret] = $this->makeMerchant(['name' => 'VIP Shop']);
        $this->account('1');                                   // usable, but shared
        $this->account('2', ['maintenance' => true], $vip);

        $this->createPayment($vip, $secret, ['amount' => 100])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'no_account_available');

        $this->assertSame(0, $vip->payments()->count());
    }

    public function test_admin_reserves_and_releases_accounts_from_the_merchant_form(): void
    {
        $this->actingAs($this->makeAdmin());
        [$vip] = $this->makeMerchant(['name' => 'VIP Shop']);
        $a1 = $this->account('1');
        $a2 = $this->account('2');
        $form = ['name' => 'VIP Shop', 'is_active' => 1, 'payin_ip_allowlist' => $vip->payin_ip_allowlist, 'payout_ip_allowlist' => $vip->payout_ip_allowlist];

        $this->get(route('admin.merchants.edit', $vip))->assertOk()->assertSee('Payment accounts')->assertSee($a1->name);

        $this->put(route('admin.merchants.update', $vip), $form + ['dedicated_accounts_sent' => 1, 'dedicated_accounts' => [$a1->id, $a2->id]])
            ->assertRedirect(route('admin.merchants.show', $vip));
        $this->assertSame([$vip->id, $vip->id], [$a1->fresh()->merchant_id, $a2->fresh()->merchant_id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'merchant.accounts_reserved', 'auditable_id' => $vip->id]);
        $this->get(route('admin.merchants.show', $vip))->assertSee('this merchant\'s payments use only these accounts', false);
        $this->get(route('admin.accounts.index'))->assertSee('Reserved · VIP Shop');

        // Untick one: it goes back to the shared pool.
        $this->put(route('admin.merchants.update', $vip), $form + ['dedicated_accounts_sent' => 1, 'dedicated_accounts' => [$a2->id]]);
        $this->assertNull($a1->fresh()->merchant_id);
        $this->assertSame($vip->id, $a2->fresh()->merchant_id);

        // A request without the accounts section leaves them as they are.
        $this->put(route('admin.merchants.update', $vip), $form);
        $this->assertSame($vip->id, $a2->fresh()->merchant_id);

        // Nothing ticked: back to the shared pool.
        $this->put(route('admin.merchants.update', $vip), $form + ['dedicated_accounts_sent' => 1]);
        $this->assertNull($a2->fresh()->merchant_id);
        $this->get(route('admin.merchants.show', $vip))->assertSee('Shared pool');
    }

    public function test_an_account_reserved_for_another_merchant_cannot_be_taken(): void
    {
        $this->actingAs($this->makeAdmin());
        [$vip] = $this->makeMerchant(['name' => 'VIP Shop']);
        [$other] = $this->makeMerchant(['name' => 'Other Shop']);
        $theirs = $this->account('1', [], $other);

        $this->put(route('admin.merchants.update', $vip), ['name' => 'VIP Shop', 'dedicated_accounts_sent' => 1, 'dedicated_accounts' => [$theirs->id]])
            ->assertSessionHasErrors('dedicated_accounts');

        $this->assertSame($other->id, $theirs->fresh()->merchant_id);
        $this->get(route('admin.merchants.edit', $vip))->assertSee('Reserved for Other Shop');
    }

    public function test_telegram_channels_shows_a_merchants_own_accounts(): void
    {
        config([
            'services.telegram.bot_token' => '123456:test-bot-token',
            'services.telegram.bot_username' => 'PKPayTestBot',
            'services.telegram.webhook_secret' => 'tg-secret',
        ]);
        Http::fake();
        [$vip] = $this->makeMerchant(['name' => 'VIP Shop']);
        app(LinkService::class)->bind($vip, '555', 'private', 'tester');
        $this->account('1', ['channel' => 'Bank Alfalah']);        // shared pool only
        $this->account('2', ['channel' => 'Meezan Bank'], $vip);

        $this->postJson('/api/telegram/webhook/tg-secret', [
            'update_id' => 1,
            'message' => ['message_id' => 1, 'chat' => ['id' => 555, 'type' => 'private'], 'from' => ['id' => 555], 'text' => '/channels'],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret'])->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), '/sendMessage')
            && str_contains((string) $r['text'], 'Meezan Bank')
            && ! str_contains((string) $r['text'], 'Bank Alfalah'));
    }
}

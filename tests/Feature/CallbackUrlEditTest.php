<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class CallbackUrlEditTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private const PASSWORD = 'portal-pass-123';

    protected function setUp(): void
    {
        parent::setUp();
        // The URL guard does a DNS lookup; these tests are about who may change the URL.
        config(['gateway.allow_private_callbacks' => true]);
    }

    private function payment(Merchant $merchant, string $status = 'paid', ?string $callbackUrl = null): Payment
    {
        $id = uniqid();

        return $merchant->payments()->create([
            'payment_id' => 'pay_'.$id, 'transaction_id' => 'TXN'.$id, 'order_id' => 'ORD-'.$id,
            'amount' => 500, 'currency' => 'PKR', 'net_amount' => 500, 'status' => $status,
            'idempotency_key' => 'k'.$id, 'request_hash' => hash('sha256', $id), 'expires_at' => now()->addMinutes(5),
            'callback_url' => $callbackUrl,
        ]);
    }

    public function test_admin_fixes_a_wrong_callback_url_and_resends(): void
    {
        Http::fake(['right.example.com/*' => Http::response('ok', 200)]);
        [$merchant] = $this->makeMerchant(['callback_url' => 'https://default.example.com/cb']);
        $payment = $this->payment($merchant, 'paid', 'https://wrong.example.com/cb');
        $this->actingAs($this->makeAdmin());

        $this->get(route('admin.transactions.show', $payment))->assertOk()
            ->assertSee('Callback URL for this transaction')
            ->assertSee('Save &amp; resend callback', false);

        $this->from(route('admin.transactions.show', $payment))
            ->put(route('admin.transactions.callback-url', $payment), ['callback_url' => 'https://right.example.com/cb', 'resend' => 1])
            ->assertRedirect(route('admin.transactions.show', $payment))
            ->assertSessionHas('success');

        $this->assertSame('https://right.example.com/cb', $payment->fresh()->callback_url);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://right.example.com/cb');
        $this->assertDatabaseHas('callback_deliveries', ['payment_id' => $payment->id, 'url' => 'https://right.example.com/cb', 'success' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.callback_url_changed']);
    }

    public function test_clearing_the_url_falls_back_to_the_merchant_default(): void
    {
        Http::fake();
        [$merchant] = $this->makeMerchant(['callback_url' => 'https://default.example.com/cb']);
        $payment = $this->payment($merchant, 'paid', 'https://wrong.example.com/cb');
        $this->actingAs($this->makeAdmin());

        $this->put(route('admin.transactions.callback-url', $payment), ['callback_url' => ''])
            ->assertSessionHas('success');

        $this->assertNull($payment->fresh()->callback_url);
        Http::assertNothingSent(); // saving alone does not send
        $this->get(route('admin.transactions.show', $payment))->assertSee('(merchant default)');
    }

    public function test_unsafe_urls_are_refused(): void
    {
        [$merchant] = $this->makeMerchant();
        $payment = $this->payment($merchant, 'paid', 'https://keep.example.com/cb');
        $this->actingAs($this->makeAdmin());

        foreach (['ftp://files.example.com/cb', 'https://user:pass@shop.example.com/cb', 'not a url'] as $bad) {
            $this->put(route('admin.transactions.callback-url', $payment), ['callback_url' => $bad])
                ->assertSessionHasErrors('callback_url');
        }

        $this->assertSame('https://keep.example.com/cb', $payment->fresh()->callback_url);
    }

    public function test_staff_without_the_callback_permission_cannot_edit(): void
    {
        [$merchant] = $this->makeMerchant();
        $payment = $this->payment($merchant, 'paid', 'https://keep.example.com/cb');
        $this->actingAs(User::factory()->create(['is_active' => true, 'role' => 'manager', 'permissions' => ['transactions.view']]));

        $this->put(route('admin.transactions.callback-url', $payment), ['callback_url' => 'https://evil.example.com/cb'])
            ->assertForbidden();

        $this->assertSame('https://keep.example.com/cb', $payment->fresh()->callback_url);
    }

    private function merchantSignIn(array $attributes = []): Merchant
    {
        [$merchant] = $this->makeMerchant($attributes + ['username' => 'cbshop', 'portal_enabled' => true]);
        $merchant->forceFill(['password' => self::PASSWORD])->save();
        $this->post(route('merchant.login.attempt'), ['username' => 'cbshop', 'password' => self::PASSWORD]);

        return $merchant;
    }

    public function test_a_merchant_fixes_its_own_payment_callback_and_resends(): void
    {
        Http::fake(['right.example.com/*' => Http::response('ok', 200)]);
        $merchant = $this->merchantSignIn();
        $payment = $this->payment($merchant, 'paid', 'https://wrong.example.com/cb');

        $this->get(route('merchant.payments.show', $payment->payment_id))->assertOk()
            ->assertSee('本订单的回调通知发送地址')   // "where this payment's callback goes"
            ->assertSee('保存并补发');                 // "save & resend"

        $this->put(route('merchant.payments.callback-url', $payment->payment_id), ['callback_url' => 'https://right.example.com/cb', 'resend' => 1])
            ->assertRedirect(route('merchant.payments.show', $payment->payment_id))
            ->assertSessionHas('success');

        $this->assertSame('https://right.example.com/cb', $payment->fresh()->callback_url);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://right.example.com/cb');
        $this->assertDatabaseHas('audit_logs', ['action' => 'merchant.callback_url_changed', 'user_id' => null]);
    }

    public function test_a_pending_payment_can_be_saved_but_not_resent(): void
    {
        Http::fake();
        $merchant = $this->merchantSignIn();
        $payment = $this->payment($merchant, 'pending');

        $this->get(route('merchant.payments.show', $payment->payment_id))->assertOk()
            ->assertSee('本订单的回调通知发送地址')
            ->assertDontSee('保存并补发');

        $this->put(route('merchant.payments.callback-url', $payment->payment_id), ['callback_url' => 'https://later.example.com/cb'])
            ->assertSessionHas('success');

        $this->assertSame('https://later.example.com/cb', $payment->fresh()->callback_url);
        Http::assertNothingSent();
    }

    public function test_a_merchant_cannot_edit_another_merchants_payment(): void
    {
        $this->merchantSignIn();
        [$other] = $this->makeMerchant(['name' => 'Other Shop']);
        $theirs = $this->payment($other, 'paid', 'https://theirs.example.com/cb');

        $this->put(route('merchant.payments.callback-url', $theirs->payment_id), ['callback_url' => 'https://evil.example.com/cb'])
            ->assertNotFound();

        $this->assertSame('https://theirs.example.com/cb', $theirs->fresh()->callback_url);
    }
}

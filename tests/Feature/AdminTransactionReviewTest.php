<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use App\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class AdminTransactionReviewTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        // The URL guard does a DNS lookup; these tests are about the status change.
        config(['gateway.allow_private_callbacks' => true]);
        Http::fake(['shop.example.com/*' => Http::response('ok', 200)]);
        [$this->merchant] = $this->makeMerchant(['callback_url' => 'https://shop.example.com/cb']);
    }

    private function payment(string $status, array $extra = []): Payment
    {
        $id = uniqid();

        return $this->merchant->payments()->create($extra + [
            'payment_id' => 'pay_'.$id, 'transaction_id' => 'TXN'.$id, 'order_id' => 'ORD-'.$id,
            'amount' => 1000, 'currency' => 'PKR', 'fee_amount' => 20, 'net_amount' => 980, 'status' => $status,
            'idempotency_key' => 'k'.$id, 'request_hash' => hash('sha256', $id), 'expires_at' => now()->addMinutes(5),
            'paid_at' => $status === 'paid' ? now() : null, 'verified_by' => $status === 'paid' ? 'sms' : null,
        ]);
    }

    private function callbackSent(string $event): bool
    {
        return Http::recorded(fn (Request $r) => json_decode($r->body(), true)['event'] === $event)->isNotEmpty();
    }

    public function test_an_expired_payment_can_be_rejected(): void
    {
        $this->actingAs($this->makeAdmin());
        $payment = $this->payment('expired');

        $this->post(route('admin.transactions.failed', $payment))->assertSessionHas('success');

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.marked_failed', 'auditable_id' => $payment->id]);
    }

    public function test_a_rejected_payment_can_be_approved_when_the_money_arrived(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
        $payment = $this->payment('failed');
        $this->assertSame(0.0, $this->merchant->availableBalance());

        $this->post(route('admin.transactions.paid', $payment), ['reference' => 'BANK-7'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '980.00'));

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame("admin:{$admin->id}", $payment->verified_by);
        $this->assertSame('BANK-7', $payment->verification_reference);
        $this->assertSame(980.0, $this->merchant->availableBalance());
        $this->assertTrue($this->callbackSent('payment.paid'));
        $this->assertTrue($payment->events()->latest('id')->first()->data['override']);
    }

    public function test_a_paid_payment_is_reversed_only_with_a_reason(): void
    {
        $this->actingAs($this->makeAdmin());
        $payment = $this->payment('paid', ['verification_reference' => 'SMS-REF']);
        $this->assertSame(980.0, $this->merchant->availableBalance());

        $this->get(route('admin.transactions.show', $payment))->assertOk()
            ->assertSee('Reject a paid payment only if the money never arrived')
            ->assertSee('Reason (required)');

        $this->post(route('admin.transactions.failed', $payment))->assertSessionHasErrors('reason');
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        $this->post(route('admin.transactions.failed', $payment), ['reason' => 'No money in the account'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'reversed'));

        $payment->refresh();
        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertNull($payment->paid_at);
        $this->assertNull($payment->verified_by);
        $this->assertSame(0.0, $this->merchant->availableBalance());
        $this->assertTrue($this->callbackSent('payment.failed'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.reversed', 'auditable_id' => $payment->id]);
        $event = $payment->events()->latest('id')->first();
        $this->assertSame(['paid', 'failed'], [$event->from_status, $event->to_status]);
        $this->assertSame('No money in the account', $event->data['note']);
    }

    public function test_a_status_cannot_be_set_to_itself(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.transactions.paid', $this->payment('paid')))->assertSessionHas('error');
        $this->post(route('admin.transactions.failed', $this->payment('failed')))->assertSessionHas('error');
    }

    public function test_automatic_flows_still_never_leave_a_final_status(): void
    {
        $service = app(PaymentService::class);

        $this->assertFalse($service->transition($this->payment('failed'), PaymentStatus::Paid, 'sms'));
        $this->assertFalse($service->transition($this->payment('paid'), PaymentStatus::Failed, 'system'));
    }

    public function test_the_list_shows_approve_and_reject_for_staff_who_may_manage(): void
    {
        $this->payment('pending');
        $this->payment('paid');

        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.transactions.index'))->assertOk()
            ->assertSee('>Approve</button>', false)
            ->assertSee('>Reject</button>', false)
            ->assertSee('Reject…');

        $viewer = User::factory()->create(['is_active' => true, 'role' => 'manager', 'permissions' => ['transactions.view']]);
        $this->actingAs($viewer);
        $this->get(route('admin.transactions.index'))->assertOk()->assertDontSee('>Approve</button>', false);
        $this->post(route('admin.transactions.paid', $this->payment('pending')))->assertForbidden();
    }

    public function test_the_merchant_timeline_shows_a_reversal(): void
    {
        $this->merchant->forceFill(['username' => 'revshop', 'portal_enabled' => true, 'password' => 'portal-pass-123'])->save();
        $payment = $this->payment('paid');
        app(PaymentService::class)->override($payment, PaymentStatus::Failed, 'admin:1', ['note' => 'internal note']);

        $this->post(route('merchant.login.attempt'), ['username' => 'revshop', 'password' => 'portal-pass-123']);
        $this->get(route('merchant.payments.show', $payment->payment_id))->assertOk()
            ->assertSee('订单已冲正（未收到款项）') // "Payment reversed (money not received)" in the Chinese console
            ->assertDontSee('internal note');
    }
}

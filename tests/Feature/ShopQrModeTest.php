<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Payments\Emv\Tlv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class ShopQrModeTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    public function test_a_shop_qr_payment_gets_the_amount_without_becoming_dynamic(): void
    {
        [$merchant, $secret] = $this->makeMerchant();
        $this->makeAccount();

        $this->createPayment($merchant, $secret, ['amount' => 750])->assertCreated();

        $items = Tlv::parse(Payment::query()->sole()->qr_payload);
        $this->assertSame('750.00', Tlv::find($items, '54'));
        $this->assertNotSame('12', Tlv::find($items, '01'));
        $this->assertNull(Tlv::find(Tlv::parse((string) Tlv::find($items, '62')), '05'));
    }

    public function test_an_admin_can_choose_the_qr_type_of_an_account(): void
    {
        $this->actingAs($this->makeAdmin());
        $account = $this->makeAccount();

        $this->get(route('admin.accounts.edit', $account))
            ->assertOk()
            ->assertSee('QR type for payments')
            ->assertSee('Default: Static QR with the amount');

        $this->put(route('admin.accounts.update', $account), [
            'name' => $account->name, 'priority' => 100, 'qr_mode' => 'static',
        ])->assertRedirect(route('admin.accounts.show', $account));
        $this->assertSame('static', $account->fresh()->qr_mode);

        $this->put(route('admin.accounts.update', $account), [
            'name' => $account->name, 'priority' => 100, 'qr_mode' => 'nonsense',
        ])->assertSessionHasErrors('qr_mode');

        $this->put(route('admin.accounts.update', $account), [
            'name' => $account->name, 'priority' => 100, 'qr_mode' => '',
        ]);
        $this->assertNull($account->fresh()->qr_mode);
    }

    public function test_with_the_original_qr_the_checkout_asks_the_customer_to_type_the_amount(): void
    {
        [$merchant, $secret] = $this->makeMerchant();
        $this->makeAccount(attributes: ['qr_mode' => 'static']);

        $this->createPayment($merchant, $secret, ['amount' => 1234.5])->assertCreated();
        $payment = Payment::query()->sole();
        $payment->forceFill(['claimed_phone' => '03001234567'])->save();

        $this->assertNull(Tlv::find(Tlv::parse($payment->qr_payload), '54'));
        $this->get(route('checkout.show', $payment->payment_id))
            ->assertOk()
            ->assertSee('Type exactly this amount in your app')
            ->assertSee('PKR 1,234.50');
    }

    public function test_the_checkout_has_no_type_amount_note_when_the_qr_carries_it(): void
    {
        [$merchant, $secret] = $this->makeMerchant();
        $this->makeAccount();

        $this->createPayment($merchant, $secret, ['amount' => 99])->assertCreated();
        $payment = Payment::query()->sole();
        $payment->forceFill(['claimed_phone' => '03001234567'])->save();

        $this->get(route('checkout.show', $payment->payment_id))
            ->assertOk()
            ->assertDontSee('Type exactly this amount in your app');
    }
}

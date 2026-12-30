<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Payment;
use App\Support\ApiErrors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

/**
 * The merchant console and the API docs are Chinese; the admin console stays
 * English. Checkout and pay-link pages keep Urdu / English for payers.
 */
class ConsoleLanguageTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function merchantSignIn(): Merchant
    {
        [$merchant] = $this->makeMerchant(['username' => 'zhshop', 'portal_enabled' => true]);
        $merchant->forceFill(['password' => 'portal-pass-123'])->save();
        $this->post(route('merchant.login.attempt'), ['username' => 'zhshop', 'password' => 'portal-pass-123']);

        return $merchant->fresh();
    }

    public function test_the_admin_console_stays_english(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Transactions')
            ->assertDontSee('订单记录');
    }

    public function test_the_merchant_console_is_chinese(): void
    {
        $this->merchantSignIn();

        $this->get(route('merchant.dashboard'))->assertOk()
            ->assertSee('lang="zh-CN"', false)
            ->assertSee('订单记录')
            ->assertSee('申请提现')
            ->assertDontSee('Available balance');
    }

    public function test_merchant_validation_and_payout_errors_are_chinese(): void
    {
        $this->merchantSignIn();

        $this->post(route('merchant.payouts.request'), [])->assertSessionHasErrors('amount');
        $this->assertStringContainsString('金额', session('errors')->first('amount'));

        // Nothing has been paid in, so any withdrawal is refused, in Chinese.
        $this->post(route('merchant.payouts.request'), ['method' => 'jazzcash', 'account_number' => '03001234567', 'amount' => 500])
            ->assertSessionHas('error');
        $this->assertMatchesRegularExpression('/\p{Han}/u', session('error'));
    }

    public function test_the_api_docs_are_chinese_with_translated_error_meanings(): void
    {
        $this->get(route('docs'))->assertOk()
            ->assertSee('lang="zh-CN"', false)
            ->assertSee('商户 API 对接文档')
            ->assertSee('提现金额超过可用余额')
            ->assertDontSee('Withdrawal exceeds your available balance');
    }

    public function test_checkout_and_pay_links_keep_urdu_and_english(): void
    {
        [$merchant, $secret] = $this->makeMerchant();
        $this->makeAccount();
        $this->createPayment($merchant, $secret, ['amount' => 2500, 'order_id' => 'LANG-1'])->assertCreated();
        $payment = Payment::query()->firstOrFail();

        $this->get(route('checkout.show', $payment->payment_id))->assertOk()
            ->assertSee('Amount to pay')
            ->assertSee('QR expires in')
            ->assertDontSee('订单');
    }

    public function test_every_translated_merchant_string_has_a_chinese_entry(): void
    {
        $zh = json_decode(file_get_contents(lang_path('zh_CN.json')), true);
        $this->assertIsArray($zh);

        $files = array_merge(
            glob(app_path('Http/Controllers/Merchant/*.php')),
            glob(resource_path('views/merchant/*.blade.php')),
            glob(resource_path('views/merchant/*/*.blade.php')),
            glob(resource_path('views/partials/*.blade.php')),
            [resource_path('views/layouts/merchant.blade.php'), app_path('Enums/PaymentStatus.php'), app_path('Models/Payout.php')],
        );

        $missing = [];
        foreach ($files as $file) {
            preg_match_all("/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $key = str_replace("\\'", "'", $key);
                if (! str_starts_with($key, 'payout_error.') && ! isset($zh[$key])) {
                    $missing[] = basename($file).': '.$key;
                }
            }
        }
        $this->assertSame([], $missing, 'Add these strings to lang/zh_CN.json');

        foreach (['Pending', 'Paid', 'Expired', 'Failed', 'Cancelled', 'Rejected'] as $status) {
            $this->assertArrayHasKey($status, $zh);
        }
        foreach (ApiErrors::CODES as $code => [, $meaning]) {
            $this->assertArrayHasKey($meaning, $zh, "Docs meaning for {$code} has no Chinese text");
        }
    }
}

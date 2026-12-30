<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CheckoutController as AdminCheckoutController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DownlineController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\MerchantController;
use App\Http\Controllers\Admin\MerchantRequestController;
use App\Http\Controllers\Admin\PaymentAccountController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SettlementController;
use App\Http\Controllers\Admin\SmsController;
use App\Http\Controllers\Admin\StaffActivityController;
use App\Http\Controllers\Admin\TelegramController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\Merchant\AuthController as MerchantAuthController;
use App\Http\Controllers\Merchant\PaymentLinkController as MerchantPaymentLinkController;
use App\Http\Controllers\Merchant\PortalController;
use App\Http\Controllers\PaymentLinkController;
use Illuminate\Support\Facades\Route;

// The public front door is the merchant login (signed-in merchants land on their dashboard).
Route::redirect('/', '/merchant/login');
Route::get('/docs', DocsController::class)->middleware('locale:zh_CN')->name('docs');

Route::middleware('throttle:checkout')->group(function () {
    Route::get('/checkout/{key}', [CheckoutController::class, 'show'])->name('checkout.show');
    Route::get('/checkout/{key}/status', [CheckoutController::class, 'status'])->name('checkout.status');
    Route::post('/checkout/{key}/phone', [CheckoutController::class, 'savePhone'])->name('checkout.phone');

    // Short, anonymous checkout link — same controller, resolved by slug.
    Route::get('/s/{key}', [CheckoutController::class, 'show'])->name('checkout.short');
    Route::get('/s/{key}/status', [CheckoutController::class, 'status'])->name('checkout.short.status');
    Route::post('/s/{key}/phone', [CheckoutController::class, 'savePhone'])->name('checkout.short.phone');

    // Reusable payment links.
    Route::get('/p/{code}', [PaymentLinkController::class, 'show'])->name('paylink.show');
});

Route::post('/p/{code}', [PaymentLinkController::class, 'pay'])->middleware('throttle:paylink')->name('paylink.pay');

// The merchant console is Chinese; the admin console stays English.
Route::prefix('merchant')->name('merchant.')->middleware('locale:zh_CN')->group(function () {
    Route::middleware('guest:merchant')->group(function () {
        Route::get('login', [MerchantAuthController::class, 'showLogin'])->name('login');
        Route::post('login', [MerchantAuthController::class, 'login'])->middleware('throttle:merchant-login')->name('login.attempt');
    });

    Route::middleware('merchant.portal')->group(function () {
        Route::post('logout', [MerchantAuthController::class, 'logout'])->name('logout');
        Route::get('/', [PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('payments', [PortalController::class, 'payments'])->name('payments');
        Route::get('payments/export', [PortalController::class, 'exportPayments'])->middleware('throttle:merchant-sensitive')->name('payments.export');
        Route::get('payments/{paymentId}', [PortalController::class, 'showPayment'])->name('payments.show');
        Route::post('payments/{paymentId}/callback', [PortalController::class, 'resendCallback'])->middleware('throttle:merchant-sensitive')->name('payments.callback');
        Route::put('payments/{paymentId}/callback-url', [PortalController::class, 'updateCallbackUrl'])->middleware('throttle:merchant-sensitive')->name('payments.callback-url');
        Route::get('links', [MerchantPaymentLinkController::class, 'index'])->name('links');
        Route::post('links', [MerchantPaymentLinkController::class, 'store'])->middleware('throttle:merchant-sensitive')->name('links.store');
        Route::post('links/{id}/toggle', [MerchantPaymentLinkController::class, 'toggle'])->whereNumber('id')->name('links.toggle');
        Route::get('links/{id}/qr', [MerchantPaymentLinkController::class, 'qr'])->whereNumber('id')->name('links.qr');
        Route::get('statement', [PortalController::class, 'statement'])->name('statement');
        Route::get('statement/export', [PortalController::class, 'exportStatement'])->middleware('throttle:merchant-sensitive')->name('statement.export');
        Route::get('account', [PortalController::class, 'account'])->name('account');
        Route::put('account/password', [PortalController::class, 'updatePassword'])->middleware('throttle:merchant-sensitive')->name('account.password');
        Route::post('secret/reveal', [PortalController::class, 'revealSecret'])->middleware('throttle:merchant-sensitive')->name('secret.reveal');
        Route::post('secret/rotate', [PortalController::class, 'rotateSecret'])->middleware('throttle:merchant-sensitive')->name('secret.rotate');
        Route::get('test', [PortalController::class, 'testForm'])->name('test');
        Route::post('test', [PortalController::class, 'runTest'])->middleware('throttle:payin-test')->name('test.run');
        Route::get('payouts', [PortalController::class, 'payouts'])->name('payouts');
        Route::post('payouts', [PortalController::class, 'requestPayout'])->middleware('throttle:merchant-sensitive')->name('payouts.request');
        Route::get('verify', [PortalController::class, 'verifyForm'])->name('verify');
        Route::post('verify/credentials', [PortalController::class, 'verifyCredentials'])->middleware('throttle:merchant-sensitive')->name('verify.credentials');
        Route::post('verify/signature', [PortalController::class, 'verifySignature'])->middleware('throttle:merchant-sensitive')->name('verify.signature');
        Route::post('verify/callback', [PortalController::class, 'testCallback'])->middleware('throttle:merchant-sensitive')->name('verify.callback');
        Route::post('telegram/connect', [PortalController::class, 'connectTelegram'])->middleware('throttle:merchant-sensitive')->name('telegram.connect');
        Route::post('telegram/disconnect', [PortalController::class, 'disconnectTelegram'])->middleware('throttle:merchant-sensitive')->name('telegram.disconnect');
    });
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.attempt');
    });

    Route::middleware(['auth', 'admin.active', 'staff.activity'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('accounts', [PaymentAccountController::class, 'index'])->middleware('perm:accounts.view')->name('accounts.index');
        Route::post('accounts/channels/maintenance', [PaymentAccountController::class, 'channelMaintenance'])->middleware('perm:accounts.manage')->name('accounts.channels.maintenance');
        Route::get('accounts/create', [PaymentAccountController::class, 'create'])->middleware('perm:accounts.create')->name('accounts.create');
        Route::post('accounts', [PaymentAccountController::class, 'store'])->middleware('perm:accounts.create')->name('accounts.store');
        Route::get('accounts/{account}', [PaymentAccountController::class, 'show'])->middleware('perm:accounts.view')->name('accounts.show');
        Route::get('accounts/{account}/edit', [PaymentAccountController::class, 'edit'])->middleware('perm:accounts.manage')->name('accounts.edit');
        Route::put('accounts/{account}', [PaymentAccountController::class, 'update'])->middleware('perm:accounts.manage')->name('accounts.update');
        Route::post('accounts/{account}/qr', [PaymentAccountController::class, 'uploadQr'])->middleware('perm:accounts.create')->name('accounts.qr');
        Route::put('accounts/{account}/payload', [PaymentAccountController::class, 'updatePayload'])->middleware('perm:accounts.manage')->name('accounts.payload');
        Route::post('accounts/{account}/toggle', [PaymentAccountController::class, 'toggle'])->middleware('perm:accounts.manage')->name('accounts.toggle');
        Route::post('accounts/{account}/maintenance', [PaymentAccountController::class, 'maintenance'])->middleware('perm:accounts.manage')->name('accounts.maintenance');
        Route::delete('accounts/{account}', [PaymentAccountController::class, 'destroy'])->middleware('perm:accounts.delete')->name('accounts.destroy');

        Route::get('merchants', [MerchantController::class, 'index'])->middleware('perm:merchants.view')->name('merchants.index');
        Route::get('merchants/create', [MerchantController::class, 'create'])->middleware('perm:merchants.manage')->name('merchants.create');
        Route::post('merchants', [MerchantController::class, 'store'])->middleware('perm:merchants.manage')->name('merchants.store');
        Route::get('merchants/{merchant}', [MerchantController::class, 'show'])->middleware('perm:merchants.view')->name('merchants.show');
        Route::get('merchants/{merchant}/edit', [MerchantController::class, 'edit'])->middleware('perm:merchants.manage')->name('merchants.edit');
        Route::put('merchants/{merchant}', [MerchantController::class, 'update'])->middleware('perm:merchants.manage')->name('merchants.update');
        Route::post('merchants/{merchant}/rotate', [MerchantController::class, 'rotate'])->middleware('perm:merchants.manage')->name('merchants.rotate');
        Route::post('merchants/{merchant}/toggle', [MerchantController::class, 'toggle'])->middleware('perm:merchants.manage')->name('merchants.toggle');
        Route::post('merchants/{merchant}/portal-password', [MerchantController::class, 'resetPortalPassword'])->middleware('perm:merchants.manage')->name('merchants.portal-password');
        Route::post('merchants/{merchant}/test-payin', [MerchantController::class, 'testPayIn'])->middleware(['throttle:payin-test', 'perm:merchants.manage'])->name('merchants.test');

        Route::get('requests', [MerchantRequestController::class, 'index'])->middleware('perm:requests.submit,requests.review')->name('requests.index');
        Route::get('requests/create', [MerchantRequestController::class, 'create'])->middleware('perm:requests.submit')->name('requests.create');
        Route::post('requests', [MerchantRequestController::class, 'store'])->middleware('perm:requests.submit')->name('requests.store');
        Route::post('requests/{merchantRequest}/approve', [MerchantRequestController::class, 'approve'])->middleware('perm:requests.review')->name('requests.approve');
        Route::post('requests/{merchantRequest}/reject', [MerchantRequestController::class, 'reject'])->middleware('perm:requests.review')->name('requests.reject');

        Route::get('transactions', [TransactionController::class, 'index'])->middleware('perm:transactions.view')->name('transactions.index');
        Route::get('transactions/export', [TransactionController::class, 'export'])->middleware('perm:transactions.view')->name('transactions.export');
        Route::get('transactions/{payment}', [TransactionController::class, 'show'])->middleware('perm:transactions.view')->name('transactions.show');
        Route::post('transactions/{payment}/paid', [TransactionController::class, 'markPaid'])->middleware('perm:transactions.manage')->name('transactions.paid');
        Route::post('transactions/{payment}/failed', [TransactionController::class, 'markFailed'])->middleware('perm:transactions.manage')->name('transactions.failed');
        Route::post('transactions/{payment}/callback', [TransactionController::class, 'resendCallback'])->middleware('perm:callbacks.resend')->name('transactions.callback');
        Route::put('transactions/{payment}/callback-url', [TransactionController::class, 'updateCallbackUrl'])->middleware('perm:callbacks.resend')->name('transactions.callback-url');

        Route::get('settings/{tab?}', [SettingsController::class, 'edit'])->middleware('perm:settings.manage')->name('settings.edit')->whereIn('tab', SettingsController::TABS);
        Route::put('settings/{tab}', [SettingsController::class, 'update'])->middleware('perm:settings.manage')->name('settings.update')->whereIn('tab', SettingsController::TABS);
        Route::post('settings/verification/key', [SettingsController::class, 'regenerateVerifierKey'])->middleware('perm:settings.manage')->name('settings.verifier-key');
        Route::post('telegram/settings', [TelegramController::class, 'save'])->middleware('perm:settings.manage')->name('telegram.save');
        Route::post('telegram/webhook', [TelegramController::class, 'setWebhook'])->middleware('perm:settings.manage')->name('telegram.webhook');
        Route::delete('telegram/webhook', [TelegramController::class, 'deleteWebhook'])->middleware('perm:settings.manage')->name('telegram.webhook.delete');

        Route::get('reports', ReportController::class)->middleware('perm:reports.view')->name('reports');

        Route::get('settlements', [SettlementController::class, 'index'])->middleware('perm:settlements.view')->name('settlements.index');

        Route::get('downline', [DownlineController::class, 'index'])->middleware('perm:downline.view')->name('downline.index');
        Route::get('downline/{merchant}', [DownlineController::class, 'show'])->middleware('perm:downline.view')->name('downline.show');

        Route::get('checkout', [AdminCheckoutController::class, 'edit'])->middleware('perm:checkout.manage')->name('checkout.edit');
        Route::post('checkout', [AdminCheckoutController::class, 'update'])->middleware('perm:checkout.manage')->name('checkout.update');

        Route::get('payouts', [PayoutController::class, 'index'])->middleware('perm:payouts.view')->name('payouts.index');
        Route::post('payouts/{payout}/paid', [PayoutController::class, 'markPaid'])->middleware('perm:payouts.manage')->name('payouts.paid');
        Route::post('payouts/{payout}/reject', [PayoutController::class, 'reject'])->middleware('perm:payouts.manage')->name('payouts.reject');

        Route::get('sms', [SmsController::class, 'index'])->middleware('perm:sms.view')->name('sms.index');
        Route::get('sms/devices', [SmsController::class, 'devices'])->middleware('perm:sms.view')->name('sms.devices');
        Route::post('sms/devices', [SmsController::class, 'storeDevice'])->middleware('perm:sms.manage')->name('sms.devices.store');
        Route::post('sms/devices/{device}/toggle', [SmsController::class, 'toggleDevice'])->middleware('perm:sms.manage')->name('sms.devices.toggle');
        Route::post('sms/devices/{device}/rotate', [SmsController::class, 'rotateDevice'])->middleware('perm:sms.manage')->name('sms.devices.rotate');
        Route::post('sms/settings', [SmsController::class, 'saveSettings'])->middleware('perm:sms.manage')->name('sms.settings');
        Route::get('sms/app.apk', [SmsController::class, 'downloadApp'])->middleware('perm:sms.view')->name('sms.app');

        Route::get('logs/audit', [LogController::class, 'audit'])->middleware('perm:logs.view')->name('logs.audit');
        Route::get('logs/transactions', [LogController::class, 'events'])->middleware('perm:logs.view')->name('logs.events');
        Route::get('logs/callbacks', [LogController::class, 'callbacks'])->middleware('perm:logs.view')->name('logs.callbacks');

        Route::middleware('super')->group(function () {
            Route::get('staff-activity', [StaffActivityController::class, 'index'])->name('staff-activity.index');
            Route::get('admins', [AdminUserController::class, 'index'])->name('admins.index');
            Route::get('admins/create', [AdminUserController::class, 'create'])->name('admins.create');
            Route::post('admins', [AdminUserController::class, 'store'])->name('admins.store');
            Route::get('admins/{user}/edit', [AdminUserController::class, 'edit'])->name('admins.edit');
            Route::put('admins/{user}', [AdminUserController::class, 'update'])->name('admins.update');
            Route::post('admins/{user}/toggle', [AdminUserController::class, 'toggle'])->name('admins.toggle');
        });

        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
        Route::post('profile/telegram/connect', [ProfileController::class, 'connectTelegram'])->name('profile.telegram.connect');
        Route::post('profile/telegram/disconnect', [ProfileController::class, 'disconnectTelegram'])->name('profile.telegram.disconnect');
    });
});

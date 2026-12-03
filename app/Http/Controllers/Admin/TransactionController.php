<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendPaymentCallback;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Payments\CallbackDispatcher;
use App\Payments\PaymentService;
use App\Support\Audit;
use App\Support\UrlGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request): View
    {
        $this->payments->expireLapsed();

        return view('admin.transactions.index', [
            'payments' => $this->filtered($request)->with(['merchant', 'account'])->latest('id')->paginate(25)->withQueryString(),
            'merchants' => Merchant::query()->orderBy('name')->pluck('name', 'id'),
            'accounts' => PaymentAccount::withTrashed()->orderBy('name')->pluck('name', 'id'),
            'statuses' => PaymentStatus::cases(),
            'methods' => self::METHODS,
        ]);
    }

    public function show(Payment $payment): View
    {
        $this->payments->expireIfLapsed($payment);

        return view('admin.transactions.show', [
            'payment' => $payment->load(['merchant', 'account', 'events', 'callbackDeliveries', 'smsMessage']),
        ]);
    }

    public function markPaid(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($used = Payment::verifiedWithReference($data['reference'] ?? null, $payment->id)) {
            return back()->withInput()->with('error', "Reference {$used->verification_reference} already verified {$used->transaction_id}. One bank transfer can pay only one order.");
        }

        $from = $payment->status;
        $actor = 'admin:'.$request->user()->id;
        $data += ['late' => $from === PaymentStatus::Expired, 'override' => $from->isFinal()];

        if (! $this->payments->override($payment, PaymentStatus::Paid, $actor, $data, $request->ip())) {
            return back()->with('error', "A {$from->value} payment cannot be approved.");
        }

        Audit::log('payment.marked_paid', $payment, ['status' => $from->value], ['status' => 'paid'] + $data);

        return back()->with('success', $from === PaymentStatus::Failed
            ? 'Rejected payment approved and marked as paid. PKR '.number_format($payment->net_amount, 2).' added to the merchant balance.'
            : 'Payment approved and marked as paid. The merchant is being notified.');
    }

    /**
     * Reject a payment. Rejecting a paid payment reverses it (the money never
     * arrived), so a reason is required and its net leaves the balance.
     */
    public function markFailed(Request $request, Payment $payment): RedirectResponse
    {
        $from = $payment->status;
        $data = $request->validate([
            'reason' => [$from === PaymentStatus::Paid ? 'required' : 'nullable', 'string', 'max:255'],
        ], ['reason.required' => 'Write why this paid payment is being rejected.']);
        $data = array_filter(['note' => $data['reason'] ?? null, 'override' => $from->isFinal(), 'reversed' => $from === PaymentStatus::Paid]);

        if (! $this->payments->override($payment, PaymentStatus::Failed, 'admin:'.$request->user()->id, $data, $request->ip())) {
            return back()->with('error', "A {$from->value} payment cannot be rejected.");
        }

        Audit::log($from === PaymentStatus::Paid ? 'payment.reversed' : 'payment.marked_failed', $payment, ['status' => $from->value], ['status' => 'failed'] + $data);

        return back()->with('success', $from === PaymentStatus::Paid
            ? 'Payment rejected and reversed. PKR '.number_format($payment->net_amount, 2).' removed from the merchant balance (available now PKR '.number_format($payment->merchant->availableBalance(), 2).').'
            : 'Payment rejected (marked as failed).');
    }

    public function resendCallback(Payment $payment, CallbackDispatcher $dispatcher): RedirectResponse
    {
        if (! $dispatcher->callbackUrl($payment)) {
            return back()->with('error', 'No callback URL is configured for this payment or merchant.');
        }

        SendPaymentCallback::dispatchSync($payment->id);
        Audit::log('payment.callback_resent', $payment);

        $last = $payment->callbackDeliveries()->latest('id')->first();

        return back()->with($last?->success ? 'success' : 'error', $last?->success
            ? "Callback delivered (HTTP {$last->response_code})."
            : 'Callback failed: '.($last?->error ?: 'HTTP '.$last?->response_code));
    }

    /**
     * Change where this transaction's callback goes (empty = the merchant's
     * default URL), optionally resending it straight away.
     */
    public function updateCallbackUrl(Request $request, Payment $payment, CallbackDispatcher $dispatcher): RedirectResponse
    {
        $data = $request->validate([
            'callback_url' => ['nullable', 'url:http,https', 'max:255', UrlGuard::rule()],
        ], ['callback_url.url' => 'Enter a full http(s) address, like https://your-site.com/payments/callback.']);
        $old = $payment->callback_url;
        $new = $data['callback_url'] ?? null;

        if ($old !== $new) {
            $payment->forceFill(['callback_url' => $new])->save();
            Audit::log('payment.callback_url_changed', $payment, ['callback_url' => $old], ['callback_url' => $new]);
        }

        if ($request->boolean('resend')) {
            return $this->resendCallback($payment, $dispatcher);
        }

        return back()->with('success', match (true) {
            $new !== null => 'Callback URL saved.',
            (bool) $payment->merchant?->callback_url => 'Callback URL cleared; the merchant default is used.',
            default => 'Callback URL cleared; the merchant has no default, so no callback is sent.',
        });
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with(['merchant', 'account'])->latest('id');

        Audit::log('payment.exported', null, [], $request->only(['status', 'merchant_id', 'account_id', 'q', 'from', 'to']));

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Payment ID', 'Transaction ID', 'Order ID', 'Merchant', 'Account', 'Amount', 'Fee', 'Net', 'Currency', 'Status', 'Created', 'Paid', 'Reference']);

            $query->chunk(500, function ($payments) use ($out) {
                foreach ($payments as $payment) {
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        $payment->payment_id,
                        $payment->transaction_id,
                        $payment->order_id,
                        $payment->merchant?->name,
                        $payment->account?->name,
                        $payment->amount,
                        $payment->fee_amount,
                        $payment->net_amount,
                        $payment->currency,
                        $payment->status->value,
                        $payment->created_at?->toDateTimeString(),
                        $payment->paid_at?->toDateTimeString(),
                        $payment->verification_reference,
                    ]));
                }
            });

            fclose($out);
        }, 'transactions-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Prevent spreadsheet formula injection in exported cells.
     */
    public function csvSafe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /**
     * How each payment was verified, for the "Method" filter.
     */
    public const METHODS = [
        'sms' => 'SMS (auto)',
        'api' => 'Verifier API',
        'admin' => 'Admin (manual)',
        'none' => 'Not verified',
    ];

    private function filtered(Request $request): Builder
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'merchant_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'method' => ['nullable', Rule::in(array_keys(self::METHODS))],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return Payment::query()
            ->when($request->input('status'), fn (Builder $q, $status) => $q->where('status', $status))
            ->when($request->input('merchant_id'), fn (Builder $q, $id) => $q->where('merchant_id', $id))
            ->when($request->input('account_id'), fn (Builder $q, $id) => $q->where('payment_account_id', $id))
            ->when($request->input('method'), fn (Builder $q, $method) => $method === 'none'
                ? $q->whereNull('verified_by')
                : ($method === 'admin'
                    ? $q->where('verified_by', 'like', 'admin%')
                    : $q->where('verified_by', $method)))
            ->when($request->input('from'), fn (Builder $q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($request->input('to'), fn (Builder $q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($request->input('q'), function (Builder $q, $term) {
                $digits = preg_replace('/\D/', '', $term);
                $q->where(function (Builder $inner) use ($term, $digits) {
                    $inner->where('payment_id', $term)
                        ->orWhere('transaction_id', $term)
                        ->orWhere('order_id', $term)
                        ->orWhere('verification_reference', $term);
                    // Also search by the payer / checkout mobile number.
                    if (strlen($digits) >= 4) {
                        $inner->orWhere('claimed_phone', 'like', '%'.$digits.'%')
                            ->orWhere('payer_phone', 'like', '%'.$digits.'%');
                    }
                });
            });
    }
}

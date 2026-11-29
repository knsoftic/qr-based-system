@extends('layouts.admin')

@section('title', $payment->transaction_id)

@section('content')
    @php($canEditCallback = auth()->user()->hasPermission('callbacks.resend'))
    @php($canManage = auth()->user()->hasPermission('transactions.manage'))
    <div class="page-head">
        <div>
            <h1 class="mono">{{ $payment->transaction_id }}</h1>
            <p>
                <span class="badge badge--{{ $payment->status->value }}">{{ $payment->status->label() }}</span>
                · {{ $payment->currency }} {{ number_format($payment->amount, 2) }}
                · {{ $payment->merchant->name }}
            </p>
        </div>
        <div class="actions">
            @if ($payment->isPending())
                <a href="{{ $payment->checkoutUrl() }}" target="_blank" rel="noopener" class="btn">Open checkout ↗</a>
            @endif
            <form method="POST" action="{{ route('admin.transactions.callback', $payment) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn">Resend callback</button>
            </form>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>Payment</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Payment ID</dt><dd class="mono">{{ $payment->payment_id }}</dd>
                    <dt>Transaction ID</dt><dd class="mono">{{ $payment->transaction_id }}</dd>
                    <dt>Order ID</dt><dd class="mono">{{ $payment->order_id }}</dd>
                    <dt>Amount</dt><dd>{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</dd>
                    <dt>Fee / net</dt><dd>{{ number_format($payment->fee_amount, 2) }} / {{ number_format($payment->net_amount, 2) }}</dd>
                    <dt>Account</dt>
                    <dd>
                        @if ($payment->account)
                            <a href="{{ route('admin.accounts.show', $payment->account) }}">{{ $payment->account->name }}</a>
                        @else
                            —
                        @endif
                    </dd>
                    <dt>Created</dt><dd>{{ $payment->created_at->format('d M Y, H:i:s') }}</dd>
                    <dt>QR expires</dt><dd>{{ $payment->expires_at->format('d M Y, H:i:s') }}</dd>
                    <dt>Paid at</dt><dd>{{ $payment->paid_at?->format('d M Y, H:i:s') ?? '—' }}</dd>
                    <dt>Verified by</dt><dd>{{ $payment->verified_by === 'sms' ? 'SMS (auto)' : ($payment->verified_by ?? '—') }}</dd>
                    @if ($payment->verification_reason)
                        <dt>Why verified</dt><dd>{{ $payment->verification_reason }}</dd>
                    @endif
                    <dt>Bank reference</dt><dd class="mono">{{ $payment->verification_reference ?? '—' }}</dd>
                    <dt>Number at checkout</dt><dd class="mono">{{ $payment->claimed_phone ?? '—' }}</dd>
                    <dt>Payer mobile (from SMS)</dt><dd class="mono">{{ $payment->payer_phone ?? '—' }}</dd>
                    @if ($payment->sms_message_id && $payment->smsMessage)
                        <dt>Verifying SMS</dt>
                        <dd>
                            <a href="{{ route('admin.sms.index', ['sender' => $payment->smsMessage->sender]) }}">from {{ $payment->smsMessage->sender }}</a>,
                            {{ $payment->smsMessage->received_at->timezone('Asia/Karachi')->format('d M, h:i:s A') }}
                            @if ($payment->smsMessage->match_score) · {{ $payment->smsMessage->match_score }}% match @endif
                            <div class="muted" style="font-size: .8rem; white-space: pre-line">{{ \Illuminate\Support\Str::limit($payment->smsMessage->body, 160) }}</div>
                        </dd>
                    @endif
                    <dt>Description</dt><dd>{{ $payment->description ?? '—' }}</dd>
                    <dt>Customer</dt>
                    <dd>{{ collect([$payment->customer_name, $payment->customer_email, $payment->customer_phone])->filter()->implode(' · ') ?: '—' }}</dd>
                    <dt>Callback URL</dt>
                    <dd>
                        <span class="mono">{{ $payment->callback_url ?: ($payment->merchant->callback_url ?: '—') }}</span>
                        @if (! $payment->callback_url && $payment->merchant->callback_url)<span class="muted">(merchant default)</span>@endif
                        @if ($canEditCallback)
                            · <a href="#callback">Edit</a>
                        @endif
                    </dd>
                    <dt>Client IP</dt><dd class="mono">{{ $payment->client_ip ?? '—' }}</dd>
                    @if ($payment->metadata)
                        <dt>Metadata</dt><dd><pre class="json">{{ json_encode($payment->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></dd>
                    @endif
                </dl>
            </div>
        </div>

        <div>
            @if ($canManage)
                @php($status = $payment->status->value)
                <div class="card" id="review">
                    <div class="card-head"><h2>Approve / reject</h2></div>
                    <div class="card-body">
                        @if ($status !== 'paid')
                            @if ($status === 'expired')
                                <div class="alert alert--warning">This QR expired. Approve only if the money was actually received (late payment).</div>
                            @elseif ($status === 'failed')
                                <div class="alert alert--warning">This payment was rejected. Approve only if the money was actually received: PKR {{ number_format($payment->net_amount, 2) }} is added to the merchant's balance and a <span class="mono">payment.paid</span> callback is sent.</div>
                            @endif
                            <form method="POST" action="{{ route('admin.transactions.paid', $payment) }}"
                                  data-confirm="Approve {{ $payment->transaction_id }}: confirm that {{ $payment->currency }} {{ number_format($payment->amount, 2) }} was received?">
                                @csrf
                                <div class="form-row">
                                    <label for="reference">Bank / wallet reference</label>
                                    <input id="reference" type="text" name="reference" maxlength="100" placeholder="From the bank notification">
                                </div>
                                <div class="form-row">
                                    <label for="note">Note (optional)</label>
                                    <input id="note" type="text" name="note" maxlength="255">
                                </div>
                                <button type="submit" class="btn btn--primary"><x-icon name="check" :size="16" /> Approve (mark paid)</button>
                            </form>
                        @endif

                        @if ($status !== 'failed')
                            @if ($status === 'paid')
                                @php($available = $payment->merchant->availableBalance())
                                <div class="alert alert--danger">
                                    Reject a paid payment only if the money never arrived. PKR {{ number_format($payment->net_amount, 2) }} comes off
                                    {{ $payment->merchant->name }}'s balance (available now PKR {{ number_format($available, 2) }}, after PKR {{ number_format($available - $payment->net_amount, 2) }}),
                                    and the merchant gets a <span class="mono">payment.failed</span> callback.
                                </div>
                            @endif
                            <form method="POST" action="{{ route('admin.transactions.failed', $payment) }}" @if ($status !== 'paid') style="margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid var(--border)" @endif
                                  data-confirm="Reject {{ $payment->transaction_id }} ({{ $payment->currency }} {{ number_format($payment->amount, 2) }}){{ $status === 'paid' ? ' and take it off the merchant balance' : '' }}?">
                                @csrf
                                <div class="form-row">
                                    <label for="reason">Reason {{ $status === 'paid' ? '(required)' : '(optional)' }}</label>
                                    <input id="reason" type="text" name="reason" maxlength="255" value="{{ old('reason') }}" @required($status === 'paid')
                                           placeholder="{{ $status === 'paid' ? 'e.g. No money in the account; SMS matched the wrong payment' : 'e.g. Customer did not pay' }}">
                                    @error('reason')<div class="field-error">{{ $message }}</div>@enderror
                                </div>
                                <button type="submit" class="btn btn--danger">Reject (mark failed)</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-head"><h2>Transaction log</h2></div>
                <div class="card-body">
                    <ul class="timeline">
                        @foreach ($payment->events as $event)
                            <li>
                                <strong>{{ str_replace('_', ' ', $event->event) }}</strong>
                                @if ($event->to_status)
                                    <span class="badge badge--{{ $event->from_status }}">{{ $event->from_status ?? 'new' }}</span> →
                                    <span class="badge badge--{{ $event->to_status }}">{{ $event->to_status }}</span>
                                @endif
                                <div class="time">{{ $event->created_at->format('d M Y, H:i:s') }} · {{ $event->actor ?? 'system' }} {{ $event->ip ? '· '.$event->ip : '' }}</div>
                                @if ($event->data)
                                    <pre class="json">{{ json_encode($event->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card" id="callback">
        <div class="card-head"><h2>Callback deliveries</h2></div>
        @if ($canEditCallback)
            <div class="card-body" style="border-bottom: 1px solid var(--border)">
                <form method="POST" action="{{ route('admin.transactions.callback-url', $payment) }}">
                    @csrf
                    @method('PUT')
                    <div class="form-row">
                        <label for="callback_url">Callback URL for this transaction</label>
                        <input id="callback_url" type="url" name="callback_url" maxlength="255" class="mono"
                               value="{{ old('callback_url', $payment->callback_url) }}"
                               placeholder="{{ $payment->merchant->callback_url ?: 'https://merchant-site.com/payments/callback' }}">
                        @error('callback_url')<div class="field-error">{{ $message }}</div>@enderror
                        <div class="hint">
                            @if ($payment->merchant->callback_url)
                                Leave empty to use the merchant's default: <span class="mono">{{ $payment->merchant->callback_url }}</span>.
                            @else
                                The merchant has no default callback URL; leave empty to send no callback.
                            @endif
                            Later automatic retries also go to this URL.
                        </div>
                    </div>
                    <div class="actions">
                        <button type="submit" class="btn">Save</button>
                        <button type="submit" name="resend" value="1" class="btn btn--primary">Save &amp; resend callback</button>
                    </div>
                </form>
            </div>
        @endif
        <div class="table-wrap">
            <table>
                <thead><tr><th>#</th><th>Time</th><th>URL</th><th>Result</th><th>Response</th></tr></thead>
                <tbody>
                @forelse ($payment->callbackDeliveries as $delivery)
                    <tr>
                        <td>{{ $delivery->attempt }}</td>
                        <td class="nowrap">{{ $delivery->created_at->format('d M, H:i:s') }}</td>
                        <td class="mono">{{ $delivery->url }}</td>
                        <td>
                            <span class="badge badge--{{ $delivery->success ? 'success' : 'danger' }}">
                                {{ $delivery->success ? 'Delivered' : 'Failed' }}{{ $delivery->response_code ? ' · '.$delivery->response_code : '' }}
                            </span>
                            @if ($delivery->duration_ms !== null)<span class="muted">{{ $delivery->duration_ms }} ms</span>@endif
                        </td>
                        <td class="muted">{{ \Illuminate\Support\Str::limit($delivery->error ?: $delivery->response_body, 120) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">No callbacks sent yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

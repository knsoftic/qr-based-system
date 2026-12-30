@extends('layouts.merchant')

@section('title', '订单详情 '.$payment->transaction_id)

@section('content')
    <div class="page-head">
        <div>
            <p class="mt-0"><a href="{{ route('merchant.payments') }}">← 返回订单列表</a></p>
            <h1>{{ $payment->currency }} {{ number_format($payment->amount, 2) }}
                <span class="badge badge--{{ $payment->status->value }}" style="vertical-align: middle">{{ $payment->status->label() }}</span>
            </h1>
            <p>商户订单号 <span class="mono">{{ $payment->order_id }}</span> · 交易号 <span class="mono">{{ $payment->transaction_id }}</span></p>
        </div>
        @if ($canResend)
            <div class="actions">
                <form method="POST" action="{{ route('merchant.payments.callback', $payment->payment_id) }}"
                      onsubmit="return confirm('确定要重新向您的服务器发送签名回调吗？')">
                    @csrf
                    <button type="submit" class="btn btn--primary"><x-icon name="send" :size="16" /> 补发回调</button>
                </form>
            </div>
        @endif
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>订单信息</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>订单金额</dt><dd>{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</dd>
                    <dt>手续费</dt><dd>{{ $payment->currency }} {{ number_format($payment->fee_amount, 2) }}</dd>
                    <dt>到账金额</dt><dd><strong>{{ $payment->currency }} {{ number_format($payment->net_amount, 2) }}</strong></dd>
                    <dt>状态</dt><dd><span class="badge badge--{{ $payment->status->value }}">{{ $payment->status->label() }}</span></dd>
                    <dt>商户订单号</dt><dd class="mono">{{ $payment->order_id }}</dd>
                    <dt>交易号</dt><dd class="mono">{{ $payment->transaction_id }}</dd>
                    <dt>支付ID</dt><dd class="mono">{{ $payment->payment_id }}</dd>
                    @if ($payment->paymentLink)
                        <dt>收款链接</dt><dd><a href="{{ route('merchant.links') }}">{{ $payment->paymentLink->title }}</a></dd>
                    @endif
                    @if ($payment->customer_name)
                        <dt>客户姓名</dt><dd>{{ $payment->customer_name }}</dd>
                    @endif
                    @if ($payment->description)
                        <dt>订单描述</dt><dd>{{ $payment->description }}</dd>
                    @endif
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>付款人与核验</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>客户填写号码</dt><dd class="mono">{{ $payment->claimed_phone ?: '—' }}</dd>
                    <dt>实际付款号码</dt><dd class="mono">{{ $payment->payer_phone ?: '—' }}</dd>
                    <dt>核验方式</dt><dd>{{ $verifiedVia }}</dd>
                    <dt>银行流水号</dt><dd class="mono">{{ $payment->verification_reference ?: '—' }}</dd>
                    <dt>创建时间</dt><dd>{{ $payment->created_at->timezone('Asia/Karachi')->format('Y-m-d H:i:s') }}</dd>
                    <dt>{{ $payment->isPending() ? '过期时间' : '二维码过期' }}</dt><dd>{{ $payment->expires_at->timezone('Asia/Karachi')->format('Y-m-d H:i:s') }}</dd>
                    <dt>支付时间</dt><dd>{{ $payment->paid_at?->timezone('Asia/Karachi')->format('Y-m-d H:i:s') ?? '—' }}</dd>
                </dl>
                @if ($payment->isPending() && $payment->shortUrl())
                    <p class="hint">收银台链接：<a href="{{ $payment->shortUrl() }}" target="_blank" rel="noopener" class="mono">{{ $payment->shortUrl() }}</a></p>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>订单时间线</h2></div>
        <div class="card-body">
            <ul class="timeline">
                @forelse ($timeline as $entry)
                    <li>
                        <strong>{{ $entry['label'] }}</strong>
                        @if ($entry['to'])
                            <span class="badge badge--{{ $entry['from'] ?? 'pending' }}">{{ __(ucfirst($entry['from'] ?? 'new')) }}</span> →
                            <span class="badge badge--{{ $entry['to'] }}">{{ __(ucfirst($entry['to'])) }}</span>
                        @endif
                        <div class="time">
                            {{ $entry['at']->timezone('Asia/Karachi')->format('Y-m-d H:i:s') }}@if ($entry['note']) · <span class="mono">{{ $entry['note'] }}</span>@endif
                        </div>
                    </li>
                @empty
                    <li><span class="muted">暂无记录。</span></li>
                @endforelse
            </ul>
        </div>
    </div>

    @php($defaultCallback = $payment->merchant->callback_url)
    <div class="card" id="callback-url">
        <div class="card-head"><h2>回调地址</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('merchant.payments.callback-url', $payment->payment_id) }}">
                @csrf
                @method('PUT')
                <div class="form-row">
                    <label for="callback_url">本订单的回调通知发送地址</label>
                    <input id="callback_url" type="url" name="callback_url" maxlength="255" class="mono"
                           value="{{ old('callback_url', $payment->callback_url) }}"
                           placeholder="{{ $defaultCallback ?: 'https://your-site.com/payments/callback' }}">
                    @error('callback_url')<div class="field-error">{{ $message }}</div>@enderror
                    <div class="hint">
                        @if ($defaultCallback)
                            留空则使用账户默认地址：<span class="mono">{{ $defaultCallback }}</span>。
                        @else
                            您的账户未设置默认回调地址，留空将不发送回调。
                        @endif
                        地址填错时可在此修改，然后补发。
                    </div>
                </div>
                <div class="actions">
                    <button type="submit" class="btn">保存</button>
                    @unless ($payment->isPending())
                        <button type="submit" name="resend" value="1" class="btn btn--primary"><x-icon name="send" :size="16" /> 保存并补发</button>
                    @endunless
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>回调通知记录</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>#</th><th>时间</th><th>地址</th><th>结果</th><th>响应内容</th></tr></thead>
                <tbody>
                @forelse ($payment->callbackDeliveries as $delivery)
                    <tr>
                        <td>{{ $delivery->attempt }}</td>
                        <td class="nowrap">{{ $delivery->created_at->timezone('Asia/Karachi')->format('Y-m-d H:i:s') }}</td>
                        <td class="mono">{{ $delivery->url }}</td>
                        <td class="nowrap">
                            <span class="badge badge--{{ $delivery->success ? 'success' : 'danger' }}">
                                {{ $delivery->success ? '成功' : '失败' }}{{ $delivery->response_code ? ' · '.$delivery->response_code : '' }}
                            </span>
                            @if ($delivery->duration_ms !== null)<span class="muted">{{ $delivery->duration_ms }} ms</span>@endif
                        </td>
                        <td class="muted">{{ \Illuminate\Support\Str::limit($delivery->error ?: $delivery->response_body, 140) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">
                        @if ($payment->isPending())
                            订单完成后将自动发送回调。
                        @elseif ($canResend)
                            尚未发送回调。可使用上方“保存并补发”立即发送。
                        @else
                            未发送回调（未设置回调地址）。
                        @endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

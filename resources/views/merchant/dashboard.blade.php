@extends('layouts.merchant')

@section('title', '首页')

@section('content')
    @php($weekdays = ['日', '一', '二', '三', '四', '五', '六'])
    @php($today = now()->timezone('Asia/Karachi'))
    <div class="page-head">
        <div>
            <h1>{{ $merchant->name }}</h1>
            <p>商户号 <span class="mono">{{ $merchant->merchant_code }}</span> · {{ $today->format('Y年n月j日') }} 星期{{ $weekdays[$today->dayOfWeek] }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.test') }}" class="btn btn--primary"><x-icon name="zap" :size="16" /> 测试代收</a>
            <a href="{{ route('merchant.verify') }}" class="btn"><x-icon name="check" :size="16" /> 对接检测</a>
        </div>
    </div>

    <div class="balance-hero">
        <div>
            <div class="balance-label">可用余额</div>
            <div class="balance-value">PKR {{ number_format($balance['available'], 2) }}</div>
            <div class="balance-note">
                冻结（提现中）：PKR {{ number_format($balance['frozen'], 2) }} ·
                累计已提现：PKR {{ number_format($balance['paid_out'], 2) }}。
                <a href="{{ route('merchant.payouts') }}">申请提现 →</a>
            </div>
        </div>
        <div class="balance-side">
            <div><span class="balance-side-label">代收 · {{ $periodLabel }}</span><span class="balance-side-value">PKR {{ number_format($stats['volume'], 2) }}</span></div>
            <div><span class="balance-side-label">代付 · {{ $periodLabel }}</span><span class="balance-side-value">PKR {{ number_format($stats['payout'], 2) }}</span></div>
            <div><span class="balance-side-label">手续费 · {{ $periodLabel }}</span><span class="balance-side-value">PKR {{ number_format($stats['fees'], 2) }}</span></div>
        </div>
    </div>

    <nav class="tabs">
        @foreach (\App\Http\Controllers\Merchant\PortalController::PERIODS as $key => $label)
            <a href="{{ route('merchant.dashboard', ['period' => $key]) }}" @class(['active' => $period === $key])>{{ __($label) }}</a>
        @endforeach
    </nav>

    <div class="grid grid-4">
        <div class="stat stat--tile">
            <x-icon name="transactions" :size="40" class="stat-ic" />
            <div class="stat-label">订单总数 · {{ $periodLabel }}</div>
            <div class="stat-value">{{ number_format($stats['total']) }}</div>
            <div class="stat-note">成功率 {{ $stats['success_rate'] }}%</div>
        </div>
        <div class="stat stat--tile">
            <x-icon name="check" :size="40" class="stat-ic" />
            <div class="stat-label">成功订单 · {{ $periodLabel }}</div>
            <div class="stat-value">{{ number_format($stats['paid']) }}</div>
            <div class="stat-note">到账 PKR {{ number_format($stats['net'], 2) }}</div>
        </div>
        <div class="stat stat--tile">
            <x-icon name="clock" :size="40" class="stat-ic" />
            <div class="stat-label">待支付</div>
            <div class="stat-value">{{ number_format($stats['pending']) }}</div>
            <div class="stat-note">等待客户付款</div>
        </div>
        <div class="stat stat--tile">
            <x-icon name="activity" :size="40" class="stat-ic" />
            <div class="stat-label">失败 / 过期 · {{ $periodLabel }}</div>
            <div class="stat-value">{{ number_format($stats['failed'] + $stats['expired']) }}</div>
            <div class="stat-note">失败 {{ $stats['failed'] }} · 过期 {{ $stats['expired'] }}</div>
        </div>
    </div>

    @include('merchant.partials.charts')

    <div class="grid grid-2" style="margin-top: 16px">
        <div class="card" id="credentials">
            <div class="card-head"><h2>API 凭证</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>商户号</dt><dd class="mono">{{ $merchant->merchant_code }}</dd>
                    <dt>API Key</dt><dd class="mono">{{ $merchant->api_key }}</dd>
                    <dt>API 密钥</dt><dd class="mono">sk_••••••••••••••••</dd>
                    <dt>密钥创建时间</dt><dd>{{ $merchant->secret_rotated_at?->timezone('Asia/Karachi')->format('Y-m-d H:i') ?? '—' }}</dd>
                </dl>

                @if (session('revealed_secret'))
                    <div class="alert alert--warning" style="margin-top: 16px">
                        <strong>您的 API 密钥。</strong>请仅保存在您的服务器上，切勿放入浏览器或 App 代码中。
                        <div class="secret-box">{{ session('revealed_secret') }}</div>
                    </div>
                @endif

                <form method="POST" action="{{ route('merchant.secret.reveal') }}" class="filters" style="margin-top: 16px">
                    @csrf
                    <div class="form-row">
                        <label for="reveal_password">登录密码</label>
                        <input id="reveal_password" type="password" name="password" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn">查看 API 密钥</button>
                </form>

                <details style="margin-top: 16px">
                    <summary class="muted">重置密钥（如已泄露）</summary>
                    <form method="POST" action="{{ route('merchant.secret.rotate') }}" style="margin-top: 12px">
                        @csrf
                        <div class="form-row">
                            <label for="rotate_password">登录密码</label>
                            <input id="rotate_password" type="password" name="password" required autocomplete="current-password">
                        </div>
                        <div class="form-row">
                            <label class="checkbox"><input type="checkbox" name="confirm" value="1"> 我知道当前密钥将立即失效</label>
                        </div>
                        <button type="submit" class="btn btn--danger">重置 API 密钥</button>
                    </form>
                </details>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>接口信息</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>接口地址</dt><dd class="mono">{{ url('/api/v1') }}</dd>
                    <dt>创建订单</dt><dd class="mono">POST /api/v1/payments</dd>
                    <dt>查询订单</dt><dd class="mono">GET /api/v1/payments/{payment_id}</dd>
                    <dt>回调地址</dt><dd class="mono">{{ $merchant->callback_url ?: '未设置（可在每笔订单中传 callback_url）' }}</dd>
                    <dt>签名有效期</dt><dd>{{ config('gateway.signature_tolerance') }} 秒</dd>
                    <dt>二维码有效期</dt><dd>{{ (int) round(app(\App\Support\Settings::class)->get('payin.expiry_seconds') / 60) }} 分钟</dd>
                </dl>
                <h3 style="margin-top: 16px">必需的请求头</h3>
                <pre class="json">X-Api-Key: {{ $merchant->api_key }}
X-Timestamp: &lt;Unix 时间戳（秒）&gt;
X-Signature: hex(HMAC-SHA256(secret, ts + "\n" + METHOD + "\n" + URI + "\n" + body))
Idempotency-Key: &lt;每次下单唯一&gt;   （仅 POST）</pre>
            </div>
        </div>
    </div>

    <div class="card" id="telegram">
        <div class="card-head"><h2>Telegram 通知</h2></div>
        <div class="card-body">
            @if ($merchant->isTelegramLinked())
                <p class="mt-0">已绑定 ✅ @if ($merchant->telegram_username)<span class="mono">@{{ $merchant->telegram_username }}</span>@endif · 绑定时间 {{ $merchant->telegram_linked_at?->timezone('Asia/Karachi')->format('Y-m-d H:i') }}</p>
                <p class="muted">您将在 Telegram 收到收款、回调和提现提醒，并可发送 <span class="mono">/balance</span>、<span class="mono">/txns</span>、<span class="mono">/health</span>、<span class="mono">/channels</span> 指令查询。</p>
                <form method="POST" action="{{ route('merchant.telegram.disconnect') }}" onsubmit="return confirm('确定解除 Telegram 绑定吗？解除后将不再收到通知。')">
                    @csrf
                    <button type="submit" class="btn btn--danger">解除绑定</button>
                </form>
            @else
                <p class="muted mt-0">绑定 Telegram 后，可接收收款 / 回调 / 提现提醒，并通过简单指令查询余额和交易，无需登录后台。</p>
                @if (session('telegram_link'))
                    <div class="alert alert--info">
                        <strong>请在 Telegram 中打开此链接完成绑定。</strong>链接 15 分钟内有效。
                        <div style="margin-top: 10px"><a href="{{ session('telegram_link') }}" target="_blank" rel="noopener" class="btn btn--primary">打开 Telegram →</a></div>
                        <div class="mono" style="margin-top: 10px; word-break: break-all">{{ session('telegram_link') }}</div>
                    </div>
                @else
                    <form method="POST" action="{{ route('merchant.telegram.connect') }}">
                        @csrf
                        <button type="submit" class="btn btn--primary">绑定 Telegram</button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    <div class="card" id="ip-allowlist">
        <div class="card-head"><h2>API IP 白名单</h2></div>
        <div class="card-body">
            <p class="muted mt-0">您的 API 仅允许以下 IP 访问（由平台管理员分别为代收和代付设置）。您当前的 IP 为 <span class="mono">{{ request()->ip() }}</span>，如需开通请发送给管理员。</p>
            <dl class="kv">
                <dt>代收 (Pay-In)</dt>
                <dd>@if ($merchant->payinIps())<span class="mono">{{ implode(', ', $merchant->payinIps()) }}</span>@else<span class="badge badge--inactive">未设置 — 代收接口已禁止</span>@endif</dd>
                <dt>代付 (Pay-Out)</dt>
                <dd>@if ($merchant->payoutIps())<span class="mono">{{ implode(', ', $merchant->payoutIps()) }}</span>@else<span class="badge badge--inactive">未设置 — 代付接口已禁止</span>@endif</dd>
            </dl>
            <p class="hint">如需添加或修改 IP，请联系平台管理员。</p>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>最近订单</h2>
            @if ($paymentCount > 0)
                <a href="{{ route('merchant.payments') }}" class="btn btn--sm">查看全部 {{ number_format($paymentCount) }} 笔 →</a>
            @endif
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>交易号</th><th>商户订单号</th><th class="num">订单金额</th><th class="num">到账金额</th><th>状态</th><th>创建时间</th></tr></thead>
                <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>
                            <a href="{{ route('merchant.payments.show', $payment->payment_id) }}" class="mono">{{ $payment->transaction_id }}</a>
                            <div class="muted mono" style="font-size: 12px">{{ $payment->payment_id }}</div>
                        </td>
                        <td class="mono nowrap">{{ $payment->order_id }}</td>
                        <td class="num nowrap">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                        <td class="num nowrap">{{ number_format($payment->net_amount, 2) }}</td>
                        <td><span class="badge badge--{{ $payment->status->value }}">{{ $payment->status->label() }}</span></td>
                        <td class="nowrap">{{ $payment->created_at->timezone('Asia/Karachi')->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">暂无订单。<a href="{{ route('merchant.test') }}">发起一笔测试代收</a></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

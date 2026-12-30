@extends('layouts.merchant')

@section('title', '对接检测')

@section('content')
    <div class="page-head">
        <div>
            <h1>对接检测</h1>
            <p>检查您的网站是否使用了正确的密钥，并按照 <a href="{{ route('docs') }}" target="_blank">API 文档</a> 的方式对请求签名。</p>
        </div>
    </div>

    <div class="card" id="credentials">
        <div class="card-head"><h2>1. 校验 API Key 和密钥</h2></div>
        <div class="card-body">
            <p class="muted mt-0">粘贴您网站中配置的值。服务器仅做比对，不会回显。</p>
            @if ($check = session('credential_check'))
                <div class="alert alert--{{ $check['key'] && $check['secret'] ? 'success' : 'danger' }}">
                    API Key：<strong>{{ $check['key'] ? '一致' : '不一致' }}</strong> ·
                    API 密钥：<strong>{{ $check['secret'] ? '一致' : '不一致' }}</strong>
                    @unless ($check['secret'])
                        <div>如果您已重置密钥，请在网站中更新为新的密钥（首页 → API 凭证）。</div>
                    @endunless
                </div>
            @endif
            <form method="POST" action="{{ route('merchant.verify.credentials') }}">
                @csrf
                <div class="grid grid-2">
                    <div class="form-row">
                        <label for="api_key">API Key</label>
                        <input id="api_key" type="text" name="api_key" required autocomplete="off" placeholder="pk_…">
                    </div>
                    <div class="form-row">
                        <label for="api_secret">API 密钥 (Secret)</label>
                        <input id="api_secret" type="password" name="api_secret" required autocomplete="off" placeholder="sk_…">
                    </div>
                </div>
                <button type="submit" class="btn btn--primary">校验密钥</button>
            </form>
        </div>
    </div>

    <div class="card" id="signature">
        <div class="card-head"><h2>2. 校验请求签名</h2></div>
        <div class="card-body">
            <p class="muted mt-0">复制您的代码在某次请求中使用的值。服务器将用您的密钥重新生成待签名字符串和正确的 <span class="mono">X-Signature</span>。</p>

            @if ($sig = session('signature_check'))
                <div class="alert alert--{{ $sig['match'] ? 'success' : 'danger' }}">
                    签名<strong>{{ $sig['match'] ? '正确' : '不正确' }}</strong>。
                    @unless ($sig['fresh'])
                        时间戳{{ $sig['age'] >= 0 ? '已过去' : '超前' }} {{ abs($sig['age']) }} 秒；接口仅接受 ±{{ config('gateway.signature_tolerance') }} 秒以内的请求。
                    @endunless
                </div>
                <div class="grid grid-2">
                    <div>
                        <h3>待签名字符串（⏎ = 换行）</h3>
                        <pre class="json">{{ str_replace("\n", "⏎\n", $sig['canonical']) }}</pre>
                    </div>
                    <div>
                        <h3>正确的 X-Signature</h3>
                        <pre class="json">{{ $sig['expected'] }}</pre>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('merchant.verify.signature') }}" style="margin-top: 16px">
                @csrf
                <div class="grid grid-3">
                    <div class="form-row">
                        <label for="sig_timestamp">X-Timestamp</label>
                        <input id="sig_timestamp" type="text" name="sig_timestamp" value="{{ old('sig_timestamp', time()) }}" required>
                    </div>
                    <div class="form-row">
                        <label for="sig_method">请求方法</label>
                        <select id="sig_method" name="sig_method">
                            @foreach (['POST', 'GET'] as $method)
                                <option @selected(old('sig_method', 'POST') === $method)>{{ $method }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-row">
                        <label for="sig_uri">请求 URI</label>
                        <input id="sig_uri" type="text" name="sig_uri" value="{{ old('sig_uri', parse_url(url('/api/v1/payments'), PHP_URL_PATH)) }}" required>
                    </div>
                </div>
                <div class="form-row">
                    <label for="sig_body">原始请求体（GET 请求留空）</label>
                    <textarea id="sig_body" name="sig_body" rows="5" class="mono" placeholder='{"amount":1500,"order_id":"ORDER-1"}'>{{ old('sig_body') }}</textarea>
                </div>
                <div class="form-row">
                    <label for="sig_signature">您发送的 X-Signature</label>
                    <input id="sig_signature" type="text" name="sig_signature" value="{{ old('sig_signature') }}" required class="mono">
                </div>
                <button type="submit" class="btn btn--primary">校验签名</button>
            </form>
        </div>
    </div>

    <div class="card" id="callback">
        <div class="card-head"><h2>3. 测试回调（沙箱）</h2></div>
        <div class="card-body">
            <p class="muted mt-0">
                针对一笔模拟订单，向您的服务器发送与正式回调完全相同的签名回调。回调内容包含
                <span class="mono">"sandbox": true</span>，请求头包含 <span class="mono">X-Sandbox: true</span>。
                不会创建订单，余额也不会变化。正式环境中，您的回调处理程序
                <strong>绝不能根据沙箱回调为订单发货</strong>。
            </p>

            @if ($cb = session('callback_test'))
                <div class="alert alert--{{ $cb['success'] ? 'success' : 'danger' }}">
                    @if ($cb['success'])
                        您的服务器在 {{ $cb['duration_ms'] }} ms 内返回 <strong>HTTP {{ $cb['code'] }}</strong>，回调已被接收。
                    @elseif ($cb['code'])
                        您的服务器在 {{ $cb['duration_ms'] }} ms 内返回 <strong>HTTP {{ $cb['code'] }}</strong>。接收回调时请返回 2xx 状态码。
                    @else
                        无法连接到您的服务器：{{ $cb['error'] }}
                    @endif
                </div>
                <div class="grid grid-2">
                    <div>
                        <h3>发送的请求</h3>
                        <pre class="json">POST {{ $cb['url'] }}
@foreach ($cb['headers'] as $name => $value){{ $name }}: {{ $value }}
@endforeach

{{ $cb['request_body'] }}</pre>
                    </div>
                    <div>
                        <h3>您的服务器响应</h3>
                        <pre class="json">{{ $cb['code'] ? 'HTTP '.$cb['code']."\n\n" : '' }}{{ \Illuminate\Support\Str::limit((string) ($cb['error'] ?? $cb['body'] ?? ''), 1500) }}</pre>
                    </div>
                </div>
                <p class="hint">验签方法：<span class="mono">hex(HMAC-SHA256(api_secret, X-Timestamp + "." + raw_body))</span> 必须等于 <span class="mono">X-Signature</span>。</p>
            @endif

            <form method="POST" action="{{ route('merchant.verify.callback') }}" style="margin-top: 16px">
                @csrf
                <div class="grid grid-3">
                    <div class="form-row">
                        <label for="cb_event">事件</label>
                        <select id="cb_event" name="cb_event">
                            @foreach (['paid' => 'payment.paid', 'expired' => 'payment.expired', 'failed' => 'payment.failed'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('cb_event', 'paid') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-row">
                        <label for="cb_amount">金额 (PKR)</label>
                        <input id="cb_amount" type="number" name="cb_amount" step="0.01" min="0.01" value="{{ old('cb_amount', '100.00') }}" required>
                    </div>
                    <div class="form-row">
                        <label for="cb_order_id">商户订单号（选填）</label>
                        <input id="cb_order_id" type="text" name="cb_order_id" value="{{ old('cb_order_id') }}" maxlength="64" class="mono" placeholder="SANDBOX-XXXXXX">
                    </div>
                </div>
                <div class="form-row">
                    <label for="cb_url">回调地址</label>
                    <input id="cb_url" type="url" name="cb_url" value="{{ old('cb_url') }}" maxlength="255" class="mono"
                           placeholder="{{ $merchant->callback_url ?: 'https://your-site.com/payments/callback' }}">
                    <div class="hint">
                        @if ($merchant->callback_url)
                            留空则使用默认地址：<span class="mono">{{ $merchant->callback_url }}</span>
                        @else
                            您的账户未设置默认回调地址，请在此填写。
                        @endif
                    </div>
                </div>
                <button type="submit" class="btn btn--primary"><x-icon name="send" :size="16" /> 发送测试回调</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>常见错误</h2></div>
        <div class="card-body">
            <ul class="mb-0">
                <li>对实际发送的<strong>完全相同</strong>的请求体字节签名（JSON 只编码一次，对该字符串签名，再发送该字符串）。</li>
                <li>URI 为路径加查询字符串，例如 <span class="mono">{{ parse_url(url('/api/v1/payments'), PHP_URL_PATH) }}</span>，而不是完整网址。</li>
                <li>请求方法使用大写，时间戳单位为<strong>秒</strong>，签名为小写十六进制。</li>
                <li>每个 <span class="mono">POST</span> 都需要 <span class="mono">Idempotency-Key</span>；仅在重试同一订单时复用。</li>
                <li>签名只能使用一次；每次请求都需重新生成（使用新的时间戳）。</li>
            </ul>
        </div>
    </div>
@endsection

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>商户 API 对接文档 · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=20">
</head>
<body class="docs-body">
@php
    // Everything variable on this page comes from code / config / settings, so
    // the docs track the implementation. Section numbers are a CSS counter, so
    // adding or removing a section never means renumbering by hand.
    $methodList = implode(', ', array_keys($payoutMethods));
    $money = fn ($v) => number_format((float) $v, 0);
    $toc = [
        'flow' => '接入流程',
        'auth' => '鉴权与签名',
        'ip-allowlist' => 'IP 白名单',
        'create' => '创建订单',
        'status' => '查询订单',
        'balance' => '查询余额',
        'payouts' => '提现（代付）',
        'callbacks' => '回调通知',
        'errors' => '错误码',
        'php' => 'PHP 示例',
        'verifier' => '收款核验接口',
    ];
@endphp
<header class="docs-top">
    <div class="brand"><span class="brand-mark">QR</span> {{ config('app.name') }} <span class="muted" style="color: rgba(255,255,255,.6); font-weight: 400; margin-left: 6px">开发文档</span></div>
    <nav class="docs-links">
        <a href="#create">创建订单</a>
        <a href="#callbacks">回调通知</a>
        <a href="#errors">错误码</a>
    </nav>
    <a href="{{ route('merchant.login') }}" class="btn btn--primary btn--sm"><x-icon name="store" :size="15" /> 商户登录</a>
</header>

<section class="docs-hero">
    <div>
        <h1>商户 API 对接文档</h1>
        <p>只需两个接口调用和一个回调，即可在您的网站上接入巴基斯坦 Raast 扫码收款。</p>
    </div>
</section>

<div class="docs-layout">
    <aside class="docs-toc">
        <div class="toc-title">目录</div>
        @foreach ($toc as $id => $label)
            <a href="#{{ $id }}">{{ $loop->iteration }}. {{ $label }}</a>
        @endforeach
    </aside>

    <main class="docs">
        <h2 id="flow">接入流程</h2>
        <ol>
            <li>您的服务器创建订单：<code>POST /payments</code>，传入金额和您的订单号。</li>
            <li>接口返回 <code>payment_id</code>、<code>transaction_id</code>、<code>checkout_url</code> 和短链接 <code>short_url</code>。将客户跳转到任一地址即可 —— <code>short_url</code> 是不暴露订单号的匿名短链接。</li>
            <li>客户扫描带有精确金额的动态二维码付款，二维码 <strong>{{ $expiryMinutes }} 分钟</strong>后失效。</li>
            <li>订单核验成功（或过期）后，我们会向您的服务器 POST 签名回调，并将客户跳转回您的 <code>return_url</code>。</li>
        </ol>
        <p>接口地址：<code>{{ $baseUrl }}</code> · 币种：<code>{{ $currency }}</code> · 所有请求体和响应均为 JSON。</p>

        <h2 id="auth">鉴权与签名</h2>
        <p>使用平台管理员提供的账号登录 <a href="{{ route('merchant.login') }}">商户后台</a>，即可查看您的<strong>商户号</strong>、<strong>API Key</strong> 和 <strong>API 密钥</strong>，并可检测请求签名、发起带真实二维码的测试代收。切勿将密钥放在浏览器或手机 App 代码中。</p>
        <table>
            <thead><tr><th>请求头</th><th>说明</th></tr></thead>
            <tbody>
            <tr><td><code>X-Api-Key</code></td><td>您的 API Key（<code>pk_…</code>）</td></tr>
            <tr><td><code>X-Timestamp</code></td><td>当前 Unix 时间戳（秒），与服务器时间相差不得超过 {{ $signatureTolerance }} 秒</td></tr>
            <tr><td><code>X-Signature</code></td><td>以 API 密钥为 key，对待签名字符串做 HMAC-SHA256，输出十六进制</td></tr>
            <tr><td><code>Idempotency-Key</code></td><td><code>POST /payments</code> 必填（8–128 个字符），<code>POST /payouts</code> 建议填写。每笔订单或每次提现使用唯一值。使用相同的 key 重试会返回同一笔订单 / 提现，不会重复创建；相同的 key 搭配不同的请求体会被拒绝（<code>409 idempotency_conflict</code>）。</td></tr>
            </tbody>
        </table>
        <p>待签名字符串（四部分以换行符 <code>\n</code> 连接）：</p>
        <pre>timestamp + "\n" + HTTP_METHOD + "\n" + REQUEST_URI + "\n" + RAW_BODY</pre>
        <p><code>REQUEST_URI</code> 为实际请求的路径加查询字符串，例如 <code>{{ parse_url($baseUrl, PHP_URL_PATH) }}/payments</code>。<code>GET</code> 请求的 body 为空字符串。签名只能使用一次；唯一的例外是使用首次发送时相同的 <code>Idempotency-Key</code> 原样重试 <code>POST</code>，此时会安全地返回原订单或原提现。</p>
        <p class="note">接口限流约为每分钟 <strong>{{ $rateLimit }} 次</strong>。请始终使用 <code>https://</code>。</p>

        <h2 id="ip-allowlist">IP 白名单（必需）</h2>
        <p>您的 API 仅允许平台管理员为您设置的 IP 访问，<strong>代收（Pay-In）和代付（Pay-Out）分别设置</strong>。来自其他地址的请求将被拒绝：</p>
        <pre>HTTP 403
{ "error": { "code": "ip_not_allowed", "message": "This IP address is not allowed for this operation." } }</pre>
        <table>
            <thead><tr><th>白名单</th><th>适用接口</th></tr></thead>
            <tbody>
            <tr><td>代收</td><td><code>POST /payments</code>、<code>GET /payments/{id}</code></td></tr>
            <tr><td>代付</td><td><code>POST /payouts</code>、<code>GET /payouts</code>、<code>GET /payouts/{ref}</code></td></tr>
            <tr><td>任一</td><td><code>GET /balance</code>（代收<em>或</em>代付白名单中的 IP 均可）</td></tr>
            </tbody>
        </table>
        <p><strong>严格模式：</strong>某一侧的白名单为空时，该侧接口将被禁止，直到管理员添加 IP。每条记录可以是单个 IP 或 CIDR 网段（IPv4 或 IPv6），例如 <code>203.0.113.10</code> 或 <code>203.0.113.0/24</code>。您当前的 IP 和已配置的白名单显示在 <a href="{{ route('merchant.login') }}">商户后台首页</a> —— 请将调用接口的服务器 IP 发送给管理员。</p>

        <h2 id="create">创建订单</h2>
        <pre>POST {{ $baseUrl }}/payments

{
  "amount": 1500.00,
  "order_id": "ORDER-10045",
  "description": "2 x T-shirt",
  "customer": { "name": "Ali Khan", "email": "ali@example.com", "phone": "+923001234567" },
  "callback_url": "https://shop.example.com/payments/callback",
  "return_url": "https://shop.example.com/orders/10045",
  "metadata": { "cart_id": "88123" }
}</pre>
        <p>仅 <code>amount</code> 和 <code>order_id</code> 为必填。金额范围 <code>{{ $money($payinMin) }}</code> – <code>{{ $money($payinMax) }}</code> {{ $currency }}。成功返回 <code>201 Created</code>（重试时返回 <code>200</code> 并带有 <code>Idempotent-Replayed: true</code>）：</p>
        <pre>{
  "data": {
    "payment_id": "pay_01jbd3m4w2k8x9t7q5v6n3r2p1",
    "transaction_id": "TXN261028153045123456",
    "order_id": "ORDER-10045",
    "amount": "1500.00",
    "currency": "{{ $currency }}",
    "fee": "0.00",
    "net_amount": "1500.00",
    "status": "pending",
    "checkout_url": "{{ url('/checkout') }}/pay_01jbd3m4w2k8x9t7q5v6n3r2p1",
    "short_url": "{{ url('/s') }}/k2x9qm4w7a",
    "expires_at": "2026-10-28T15:35:45+00:00",
    "paid_at": null,
    "created_at": "2026-10-28T15:30:45+00:00"
  }
}</pre>

        <h2 id="status">查询订单</h2>
        <pre>GET {{ $baseUrl }}/payments/{payment_id}</pre>
        <p>返回相同的订单对象。订单状态：@foreach ($paymentStatuses as $s)<code>{{ $s }}</code>@if (! $loop->last)、@endif @endforeach。
            若未收到回调，可用此接口兜底查询。</p>

        <h2 id="balance">查询余额</h2>
        <p>当前余额，所有金额单位为 <code>{{ $currency }}</code>：</p>
        <pre>GET {{ $baseUrl }}/balance</pre>
        <pre>{
  "data": {
    "available": "4250.00",
    "frozen": "1000.00",
    "paid_out": "7500.00",
    "earned": "12750.00",
    "currency": "{{ $currency }}"
  }
}</pre>
        <table>
            <thead><tr><th>字段</th><th>含义</th></tr></thead>
            <tbody>
            <tr><td><code>earned</code></td><td>所有 <code>paid</code> 订单的净额（金额减手续费）</td></tr>
            <tr><td><code>frozen</code></td><td>已申请、尚未处理的提现冻结金额</td></tr>
            <tr><td><code>paid_out</code></td><td>已打款给您的提现</td></tr>
            <tr><td><code>available</code></td><td><code>earned − frozen − paid_out</code> —— 当前可提现金额</td></tr>
            </tbody>
        </table>

        <h2 id="payouts">提现（代付）</h2>
        <p>申请将可用余额提现。支持的方式：<code>{{ $methodList }}</code>。金额（<code>{{ $money($payoutMin) }}</code> – <code>{{ $money($payoutMax) }}</code> {{ $currency }}）会被立即冻结；运营人员手动打款后标记为已支付。</p>
        <pre>POST {{ $baseUrl }}/payouts

{
  "method": "{{ array_key_first($payoutMethods) }}",            // 可选值：{{ $methodList }}
  "account_number": "03001234567",  // 收款钱包手机号
  "account_name": "Ali Khan",       // 选填
  "amount": 1000.00,
  "note": "weekly settlement"       // 选填
}</pre>
        <p>成功返回 <code>201 Created</code>：</p>
        <pre>{
  "data": {
    "payout_ref": "PO2610301A2B3C",
    "method": "{{ array_key_first($payoutMethods) }}",
    "account_number": "03001234567",
    "account_name": "Ali Khan",
    "amount": "1000.00",
    "currency": "{{ $currency }}",
    "status": "pending",
    "note": "weekly settlement",
    "reference": null,
    "created_at": "2026-10-30T09:15:00+00:00",
    "processed_at": null
  }
}</pre>
        <p>提现状态：@foreach ($payoutStatuses as $s)<code>{{ $s }}</code>@if (! $loop->last)、@endif @endforeach —— <code>pending</code>（已申请，金额冻结）、<code>paid</code>（已打款，金额从冻结转为已提现）、<code>rejected</code>（已拒绝，金额退回可用余额）。查询列表或单笔：</p>
        <pre>GET {{ $baseUrl }}/payouts
GET {{ $baseUrl }}/payouts/{payout_ref}</pre>
        <p>返回 <code>422</code> 且错误码为 <code>insufficient_balance</code> 表示金额超过可用余额。也可以在 <a href="{{ route('merchant.login') }}">商户后台</a> 申请提现。</p>

        <h2 id="callbacks">回调通知</h2>
        <p>订单状态每次变化时，我们会向您的 <code>callback_url</code> 发送 <code>POST</code> 请求：</p>
        <pre>{
  "event": "payment.paid",
  "data": { …与订单对象相同… },
  "sent_at": "2026-10-28T15:32:10+00:00"
}</pre>
        <p>请校验请求头 <code>X-Timestamp</code> 和 <code>X-Signature</code>：以 API 密钥为 key，对 <code>timestamp + "." + raw_body</code> 做 HMAC-SHA256（十六进制）。
            处理成功请返回 HTTP 2xx。发送失败将按指数退避重试。请务必幂等处理回调。</p>
        <p class="note"><strong>沙箱：</strong>在 <a href="{{ route('merchant.login') }}">商户后台</a>（对接检测 → 测试回调）中，可以为模拟订单发送签名测试回调，在不产生资金流动的情况下检查您的回调处理程序。沙箱回调包含 <code>"sandbox": true</code> 和请求头
            <code>X-Sandbox: true</code>。切勿根据沙箱回调为订单发货。</p>

        <h2 id="errors">错误码</h2>
        <pre>{ "error": { "code": "validation_error", "message": "...", "fields": { "amount": ["..."] } } }</pre>
        <table>
            <thead><tr><th>HTTP</th><th>code</th><th>含义</th></tr></thead>
            <tbody>
            @foreach ($errors as $code => $info)
                <tr><td>{{ $info['status'] }}</td><td><code>{{ $code }}</code></td><td>{{ __($info['meaning']) }}</td></tr>
            @endforeach
            </tbody>
        </table>

        <h2 id="php">PHP 示例</h2>
        <pre>&lt;?php
$apiKey    = 'pk_your_key';
$apiSecret = 'sk_your_secret';
$baseUrl   = '{{ $baseUrl }}';

function gatewayRequest(string $method, string $path, ?array $payload = null): array
{
    global $apiKey, $apiSecret, $baseUrl;

    $url  = $baseUrl . $path;
    $body = $payload === null ? '' : json_encode($payload);
    $ts   = (string) time();
    $uri  = parse_url($url, PHP_URL_PATH) . (parse_url($url, PHP_URL_QUERY) ? '?' . parse_url($url, PHP_URL_QUERY) : '');
    $sig  = hash_hmac('sha256', $ts . "\n" . $method . "\n" . $uri . "\n" . $body, $apiSecret);

    $headers = ["Content-Type: application/json", "Accept: application/json",
                "X-Api-Key: $apiKey", "X-Timestamp: $ts", "X-Signature: $sig"];
    if ($method === 'POST') {
        $headers[] = 'Idempotency-Key: order-' . $payload['order_id'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
                            CURLOPT_POSTFIELDS => $body ?: null, CURLOPT_RETURNTRANSFER => true]);
    $response = json_decode(curl_exec($ch), true);
    curl_close($ch);

    return $response;
}

$payment = gatewayRequest('POST', '/payments', ['amount' => 1500, 'order_id' => 'ORDER-10045',
    'return_url' => 'https://shop.example.com/orders/10045']);

header('Location: ' . $payment['data']['checkout_url']);

// 查询余额 / 申请提现：
$balance = gatewayRequest('GET', '/balance');
// $payout = gatewayRequest('POST', '/payouts', ['method' => '{{ array_key_first($payoutMethods) }}',
//     'account_number' => '03001234567', 'amount' => 1000]);

// callback.php：先验签，再处理
$raw = file_get_contents('php://input');
$expected = hash_hmac('sha256', $_SERVER['HTTP_X_TIMESTAMP'] . '.' . $raw, $apiSecret);
if (!hash_equals($expected, $_SERVER['HTTP_X_SIGNATURE'] ?? '')) { http_response_code(401); exit; }
$event = json_decode($raw, true);
// 当 $event['data']['status'] === 'paid' 时将订单标记为已支付（请核对金额和 order_id）</pre>

        <h2 id="verifier">收款核验接口（平台运营方）</h2>
        <p>受信任的核验方可以确认已收到的付款。需在 <em>Admin → Settings → Verification</em> 中开启。</p>
        <pre>POST {{ $baseUrl }}/verifications
X-Verifier-Key: vk_…

{ "transaction_id": "TXN261028153045123456", "reference": "BANK-REF-123" }
// 或按精确金额匹配（可指定收款账户）：
{ "amount": 1500.00, "account_id": 3, "reference": "BANK-REF-123" }</pre>
        <table>
            <thead><tr><th>HTTP</th><th>code</th><th>含义</th></tr></thead>
            <tbody>
            @foreach ($verifierErrors as $code => $info)
                <tr><td>{{ $info['status'] }}</td><td><code>{{ $code }}</code></td><td>{{ __($info['meaning']) }}</td></tr>
            @endforeach
            </tbody>
        </table>

        <p class="muted" style="margin-top: 32px">安全说明：所有请求均经过签名（HMAC-SHA256）且只能使用一次，时间戳须在 {{ $signatureTolerance }} 秒窗口内，按代收 / 代付分别限制 IP，接口限流，POST 请求幂等；密钥加密存储，永不返回。</p>
    </main>
</div>
</body>
</html>

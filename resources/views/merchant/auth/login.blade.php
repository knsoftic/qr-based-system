<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>商户登录 · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=20">
</head>
<body class="auth-body">
<div class="login-box">
    <section class="login-side">
        <div class="brand"><span class="brand-mark">QR</span> {{ config('app.name') }}</div>

        <div>
            <h1>巴基斯坦 Raast 扫码收款<br>商户后台</h1>
            <p>登录商户账户，获取商户号与 API 密钥，检测对接情况，并用真实二维码测试收款。</p>
            <ul class="login-points">
                <li><x-icon name="qr" :size="16" /> 精确金额动态二维码，{{ (int) round(app(\App\Support\Settings::class)->get('payin.expiry_seconds') / 60) }} 分钟内有效</li>
                <li><x-icon name="shield" :size="16" /> API 请求签名与回调签名双重校验</li>
                <li><x-icon name="zap" :size="16" /> 后台一键测试代收</li>
            </ul>
        </div>

        <div class="auth-foot">支持 Raast、easypaisa、JazzCash 及各大银行付款</div>
    </section>

    <section class="login-form">
        <div class="brand"><span class="brand-mark">QR</span> {{ config('app.name') }}</div>

        <h2>商户登录</h2>
        <p class="lead">请输入商户账号和密码登录。</p>
        <div class="login-tabs"><span>账号密码登录</span></div>

        @if ($errors->any())
            <div class="alert alert--danger">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('merchant.login.attempt') }}">
            @csrf
            <div class="form-row">
                <div class="input-icon">
                    <x-icon name="user" :size="16" />
                    <input id="username" type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="username" placeholder="商户账号" aria-label="商户账号">
                </div>
            </div>
            <div class="form-row">
                <div class="input-icon input-icon--toggle">
                    <x-icon name="lock" :size="16" />
                    <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="登录密码" aria-label="登录密码">
                    <button type="button" class="pw-toggle" data-pw-toggle="password" aria-controls="password" aria-pressed="false" aria-label="显示密码" title="显示密码">
                        <x-icon name="eye" :size="18" class="pw-toggle__show" />
                        <x-icon name="eye-off" :size="18" class="pw-toggle__hide" />
                    </button>
                </div>
            </div>
            <button type="submit" class="btn btn--primary btn--block">登 录</button>
        </form>

        <div class="auth-help">
            还没有商户账户？请联系平台管理员开通账号和密码。
            对接说明：<a href="{{ route('docs') }}">API 文档</a>
        </div>
    </section>
</div>
<div class="login-copy">© {{ date('Y') }} {{ config('app.name') }} · 商户后台</div>
<script>
    // Eye button: show / hide the password while typing it.
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
        if (!input) return;

        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            var label = show ? '隐藏密码' : '显示密码';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.setAttribute('aria-label', label);
            btn.title = label;
            input.focus();
        });

        // Hide it again before sending, so the browser still treats it as a password.
        if (input.form) {
            input.form.addEventListener('submit', function () { input.type = 'password'; });
        }
    });
</script>
</body>
</html>

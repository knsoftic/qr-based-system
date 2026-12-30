<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin login · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=20">
</head>
<body class="auth-body">
<div class="login-box">
    <section class="login-side">
        <div class="brand"><span class="brand-mark">QR</span> {{ config('app.name') }}</div>

        <div>
            <h1>Gateway admin console</h1>
            <p>Manage payment accounts, merchants, transactions and settings.</p>
            <ul class="login-points">
                <li><x-icon name="qr" :size="16" /> Authorized QR accounts, decoded and verified</li>
                <li><x-icon name="transactions" :size="16" /> Live transactions and manual verification</li>
                <li><x-icon name="clipboard" :size="16" /> Every admin action is written to the audit log</li>
            </ul>
        </div>

        <div class="auth-foot">Restricted area · all sign-in attempts are logged</div>
    </section>

    <section class="login-form">
        <div class="brand"><span class="brand-mark">QR</span> {{ config('app.name') }}</div>

        <h2>Admin sign in</h2>
        <p class="lead">Restricted area. All sign-in attempts are logged.</p>

        @if ($errors->any())
            <div class="alert alert--danger">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('admin.login.attempt') }}">
            @csrf
            <div class="form-row">
                <label for="email">Email</label>
                <div class="input-icon">
                    <x-icon name="user" :size="16" />
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="admin@example.com">
                </div>
            </div>
            <div class="form-row">
                <label for="password">Password</label>
                <div class="input-icon input-icon--toggle">
                    <x-icon name="lock" :size="16" />
                    <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Password">
                    <button type="button" class="pw-toggle" data-pw-toggle="password" aria-controls="password" aria-pressed="false" aria-label="Show password" title="Show password">
                        <x-icon name="eye" :size="18" class="pw-toggle__show" />
                        <x-icon name="eye-off" :size="18" class="pw-toggle__hide" />
                    </button>
                </div>
            </div>
            <div class="form-row">
                <label class="checkbox"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
            </div>
            <button type="submit" class="btn btn--primary btn--block">Sign in</button>
        </form>
    </section>
</div>
<div class="login-copy">© {{ date('Y') }} {{ config('app.name') }} · Admin console</div>
<script>
    // Eye button: show / hide the password while typing it.
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
        if (!input) return;

        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            var label = show ? 'Hide password' : 'Show password';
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

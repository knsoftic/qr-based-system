@extends('layouts.merchant')

@section('title', '账户与安全')

@section('content')
    <div class="page-head">
        <div>
            <h1>账户与安全</h1>
            <p>商户后台登录信息。</p>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>账户信息</h2></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>商户名称</dt><dd>{{ $merchant->name }}</dd>
                    <dt>商户号</dt><dd class="mono">{{ $merchant->merchant_code }}</dd>
                    <dt>登录账号</dt><dd class="mono">{{ $merchant->username }}</dd>
                    <dt>上次登录</dt><dd>{{ $merchant->last_login_at?->timezone('Asia/Karachi')->format('Y-m-d H:i:s') ?? '—' }}</dd>
                </dl>
                <p class="hint">如需修改商户名称、回调地址或 IP 白名单，请联系平台管理员。</p>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>修改登录密码</h2></div>
            <div class="card-body">
                <form method="POST" action="{{ route('merchant.account.password') }}">
                    @csrf
                    @method('PUT')
                    <div class="form-row">
                        <label for="current_password">当前密码</label>
                        <input id="current_password" type="password" name="current_password" required autocomplete="current-password">
                    </div>
                    <div class="form-row">
                        <label for="password">新密码</label>
                        <input id="password" type="password" name="password" required autocomplete="new-password">
                        <div class="hint">至少 10 位，需同时包含字母和数字。</div>
                    </div>
                    <div class="form-row">
                        <label for="password_confirmation">确认新密码</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                    </div>
                    <p class="hint mt-0">修改后，其他设备上的登录将全部退出。</p>
                    <button type="submit" class="btn btn--primary">确认修改</button>
                </form>
            </div>
        </div>
    </div>
@endsection

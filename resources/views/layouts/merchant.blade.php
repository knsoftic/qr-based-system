<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', '商户后台') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=20">
    <script>try{if(localStorage.getItem('rqSidebar')==='mini')document.documentElement.classList.add('sidebar-collapsed');}catch(e){}</script>
</head>
<body>
@php
    $merchant = auth('merchant')->user();
    $initials = collect(explode(' ', $merchant->name))->filter()->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('');
    $is = fn (string ...$patterns) => request()->routeIs(...$patterns);

    // [label, icon, items]; each item: [route, label, icon, active]
    $groups = [
        'orders' => ['交易管理', 'transactions', [
            ['merchant.payments', '订单记录', 'transactions', $is('merchant.payments*')],
            ['merchant.links', '收款链接', 'link', $is('merchant.links*')],
            ['merchant.statement', '资金流水', 'chart', $is('merchant.statement*')],
        ]],
        'funds' => ['资金管理', 'wallet', [
            ['merchant.payouts', '申请提现', 'payout', $is('merchant.payouts')],
        ]],
        'dev' => ['开发对接', 'code', [
            ['merchant.test', '测试代收', 'zap', $is('merchant.test')],
            ['merchant.verify', '对接检测', 'check', $is('merchant.verify')],
        ]],
        'account' => ['账户设置', 'settings', [
            ['merchant.account', '账户与安全', 'lock', $is('merchant.account*')],
        ]],
    ];

    $crumb = null;
    foreach ($groups as [$label, $icon, $items]) {
        if (collect($items)->contains(fn ($i) => $i[3])) {
            $crumb = $label;
        }
    }
    // @section('title', '...') stores the text already escaped; decode once so {{ }} escapes it exactly once.
    $title = html_entity_decode(trim($__env->yieldContent('title', '商户后台')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
@endphp
<div class="admin">
    <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">QR</span>
            <span class="brand-name">{{ config('app.name') }}<span class="brand-sub">商户后台</span></span>
            <label for="nav-toggle" class="nav-burger" aria-label="菜单" role="button">☰</label>
        </div>

        <nav class="nav" data-panel="merchant">
            <a href="{{ route('merchant.dashboard') }}" title="首页" @class(['active' => $is('merchant.dashboard')])><x-icon name="dashboard" :size="16" /> <span class="nav-label">首页</span></a>

            @foreach ($groups as $id => [$label, $icon, $items])
                @php($active = collect($items)->contains(fn ($i) => $i[3]))
                <div @class(['nav-group', 'open' => $active, 'has-active' => $active]) data-group="{{ $id }}">
                    <button type="button" class="nav-group-head" title="{{ $label }}"><x-icon :name="$icon" :size="16" /> <span class="nav-label">{{ $label }}</span><span class="nav-caret">▼</span></button>
                    <div class="nav-sub">
                        @foreach ($items as $item)
                            <a href="{{ route($item[0]) }}" title="{{ $item[1] }}" @class(['active' => $item[3]])><x-icon :name="$item[2]" :size="16" /> <span class="nav-label">{{ $item[1] }}</span></a>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <a href="{{ route('docs') }}" target="_blank" rel="noopener" title="API 文档"><x-icon name="book" :size="16" /> <span class="nav-label">API 文档</span> <x-icon name="external" :size="13" class="nav-external" /></a>
        </nav>
    </aside>

    <div class="main">
        <header class="topbar">
            <button type="button" class="sidebar-toggle" title="收起 / 展开菜单"><x-icon name="menu" /></button>
            <div class="breadcrumb">
                <a href="{{ route('merchant.dashboard') }}"><x-icon name="home" :size="14" /> 首页</a>
                @if ($crumb)<span class="sep">/</span><span>{{ $crumb }}</span>@endif
                @unless ($is('merchant.dashboard'))<span class="sep">/</span><span class="current">{{ $title }}</span>@endunless
            </div>
            <span class="topbar-title">{{ $title }}</span>
            <div class="topbar-user">
                <button type="button" class="head-btn" data-refresh title="刷新"><x-icon name="refresh" :size="17" /></button>
                <button type="button" class="head-btn head-btn--wide" data-fullscreen title="全屏"><x-icon name="expand" :size="17" /></button>
                <details class="user-menu">
                    <summary class="user-chip"><span class="avatar">{{ $initials ?: 'M' }}</span> <span class="chip-name">{{ $merchant->name }}</span> <span class="caret">▼</span></summary>
                    <div class="user-drop">
                        <div class="drop-meta">商户号 <span class="mono">{{ $merchant->merchant_code }}</span></div>
                        <a href="{{ route('merchant.account') }}"><x-icon name="lock" :size="16" /> 账户与安全</a>
                        <form method="POST" action="{{ route('merchant.logout') }}" data-clear-tags="gwTags-merchant">
                            @csrf
                            <button type="submit" class="danger"><x-icon name="logout" :size="16" /> 退出登录</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>
        <div class="tagsbar" id="tagsbar" data-key="gwTags-merchant" data-home="{{ route('merchant.dashboard') }}" data-home-label="首页" data-title="{{ $title }}" data-close-label="关闭"></div>

        <main class="content">
            @if (session('success'))
                <div class="alert alert--success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--danger">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert--danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
        <footer class="console-foot">© {{ date('Y') }} {{ config('app.name') }} · 商户后台 · 时间均为巴基斯坦时间 (PKT)</footer>
    </div>
</div>
<script src="{{ asset('js/console.js') }}?v=1"></script>
</body>
</html>

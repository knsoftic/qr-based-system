<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=20">
    <script>try{if(localStorage.getItem('rqSidebar')==='mini')document.documentElement.classList.add('sidebar-collapsed');}catch(e){}</script>
</head>
<body>
@php
    $admin = auth()->user();
    $initials = collect(explode(' ', $admin->name))->filter()->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('');
    $tab = request()->route('tab');
    $can = fn (string $p) => $admin->hasPermission($p);
    $pendingPayouts = $can('payouts.view') ? \App\Models\Payout::query()->where('status', 'pending')->count() : 0;
    $pendingRequests = $can('requests.review') ? \App\Models\MerchantRequest::query()->where('status', 'pending')->count() : 0;
    $is = fn (string ...$patterns) => request()->routeIs(...$patterns);

    // [label, icon, items]; each item: [route, label, icon, active, permission, badge, params]
    $groups = [
        'payments' => ['Payments', 'transactions', [
            ['admin.transactions.index', 'Transactions', 'transactions', $is('admin.transactions.*'), 'transactions.view'],
            ['admin.payouts.index', 'Payouts', 'payout', $is('admin.payouts.*'), 'payouts.view', $pendingPayouts ?: null],
            ['admin.reports', 'Reports', 'chart', $is('admin.reports'), 'reports.view'],
            ['admin.settlements.index', 'Settlements', 'percent', $is('admin.settlements.*'), 'settlements.view'],
        ]],
        'merchants' => ['Merchants', 'store', [
            ['admin.merchants.index', 'Merchants & API Keys', 'store', $is('admin.merchants.*'), 'merchants.view'],
            ['admin.requests.index', 'Account Requests', 'clipboard', $is('admin.requests.*'), ['requests.submit', 'requests.review'], $pendingRequests ?: null],
            ['admin.downline.index', 'Downline', 'users', $is('admin.downline.*'), 'downline.view'],
        ]],
        'channels' => ['Channels', 'qr', [
            ['admin.accounts.index', 'Payment Accounts', 'qr', $is('admin.accounts.*'), 'accounts.view'],
            ['admin.checkout.edit', 'Checkout Page', 'file', $is('admin.checkout.*'), 'checkout.manage'],
        ]],
        'sms' => ['SMS Forwarder', 'message', [
            ['admin.sms.index', 'SMS Inbox', 'message', $is('admin.sms.index'), 'sms.view'],
            ['admin.sms.devices', 'SMS Devices', 'phone', $is('admin.sms.devices'), 'sms.view'],
        ]],
        'settings' => ['Settings', 'settings', [
            ['admin.settings.edit', 'Pay-In', 'payin', $is('admin.settings.*') && ($tab ?? 'payin') === 'payin', 'settings.manage', null, ['tab' => 'payin']],
            ['admin.settings.edit', 'Pay-Out', 'payout', $is('admin.settings.*') && $tab === 'payout', 'settings.manage', null, ['tab' => 'payout']],
            ['admin.settings.edit', 'Fees', 'percent', $is('admin.settings.*') && $tab === 'fees', 'settings.manage', null, ['tab' => 'fees']],
            ['admin.settings.edit', 'API', 'code', $is('admin.settings.*') && $tab === 'api', 'settings.manage', null, ['tab' => 'api']],
            ['admin.settings.edit', 'Verification', 'shield', $is('admin.settings.*') && $tab === 'verification', 'settings.manage', null, ['tab' => 'verification']],
        ]],
        'logs' => ['Logs', 'list', [
            ['admin.logs.events', 'Transaction Logs', 'list', $is('admin.logs.events'), 'logs.view'],
            ['admin.logs.callbacks', 'Callback Logs', 'send', $is('admin.logs.callbacks'), 'logs.view'],
            ['admin.logs.audit', 'Audit Log', 'clipboard', $is('admin.logs.audit'), 'logs.view'],
        ]],
        'system' => ['System', 'shield', [
            ['admin.admins.index', 'Staff & Roles', 'users', $is('admin.admins.*'), 'super'],
            ['admin.staff-activity.index', 'Staff Activity', 'activity', $is('admin.staff-activity.*'), 'super'],
        ]],
    ];

    $allowed = function ($perm) use ($admin, $can) {
        if ($perm === null) {
            return true;
        }
        if ($perm === 'super') {
            return $admin->isSuperAdmin();
        }

        return collect((array) $perm)->contains(fn ($p) => $can($p));
    };

    $crumb = null;
    $visible = [];
    foreach ($groups as $id => [$label, $icon, $items]) {
        $items = array_values(array_filter($items, fn ($i) => $allowed($i[4])));
        if ($items) {
            $active = collect($items)->contains(fn ($i) => $i[3]);
            $visible[$id] = [$label, $icon, $items, $active];
            if ($active) {
                $crumb = $label;
            }
        }
    }
    // @section('title', '...') stores the text already escaped; decode once so {{ }} escapes it exactly once.
    $title = html_entity_decode(trim($__env->yieldContent('title', 'Admin')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
@endphp
<div class="admin">
    <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">QR</span>
            <span class="brand-name">{{ config('app.name') }}<span class="brand-sub">Admin console</span></span>
            <label for="nav-toggle" class="nav-burger" aria-label="Toggle menu" role="button">☰</label>
        </div>

        <nav class="nav" data-panel="admin">
            <a href="{{ route('admin.dashboard') }}" title="Dashboard" @class(['active' => $is('admin.dashboard')])><x-icon name="dashboard" :size="16" /> <span class="nav-label">Dashboard</span></a>

            @foreach ($visible as $id => [$label, $icon, $items, $active])
                <div @class(['nav-group', 'open' => $active, 'has-active' => $active]) data-group="{{ $id }}">
                    <button type="button" class="nav-group-head" title="{{ $label }}"><x-icon :name="$icon" :size="16" /> <span class="nav-label">{{ $label }}</span><span class="nav-caret">▼</span></button>
                    <div class="nav-sub">
                        @foreach ($items as $item)
                            <a href="{{ route($item[0], $item[6] ?? []) }}" title="{{ $item[1] }}" @class(['active' => $item[3]])>
                                <x-icon :name="$item[2]" :size="16" /> <span class="nav-label">{{ $item[1] }}</span>
                                @if ($item[5] ?? null)<span class="nav-badge">{{ $item[5] }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <a href="{{ route('docs') }}" target="_blank" rel="noopener" title="API Docs"><x-icon name="book" :size="16" /> <span class="nav-label">API Docs</span> <x-icon name="external" :size="13" class="nav-external" /></a>
        </nav>
    </aside>

    <div class="main">
        <header class="topbar">
            <button type="button" class="sidebar-toggle" title="Collapse / expand menu"><x-icon name="menu" /></button>
            <div class="breadcrumb">
                <a href="{{ route('admin.dashboard') }}"><x-icon name="home" :size="14" /> Home</a>
                @if ($crumb)<span class="sep">/</span><span>{{ $crumb }}</span>@endif
                @unless ($is('admin.dashboard'))<span class="sep">/</span><span class="current">{{ $title }}</span>@endunless
            </div>
            <span class="topbar-title">{{ $title }}</span>
            <div class="topbar-user">
                <button type="button" class="head-btn" data-refresh title="Refresh"><x-icon name="refresh" :size="17" /></button>
                <button type="button" class="head-btn head-btn--wide" data-fullscreen title="Full screen"><x-icon name="expand" :size="17" /></button>
                <details class="user-menu">
                    <summary class="user-chip"><span class="avatar">{{ $initials ?: 'A' }}</span> <span class="chip-name">{{ $admin->name }}</span> <span class="caret">▼</span></summary>
                    <div class="user-drop">
                        <div class="drop-meta">{{ $admin->roleLabel() }} · {{ $admin->email }}</div>
                        <a href="{{ route('admin.profile.edit') }}"><x-icon name="user" :size="16" /> My profile</a>
                        <form method="POST" action="{{ route('admin.logout') }}" data-clear-tags="gwTags-admin">
                            @csrf
                            <button type="submit" class="danger"><x-icon name="logout" :size="16" /> Log out</button>
                        </form>
                    </div>
                </details>
            </div>
        </header>
        <div class="tagsbar" id="tagsbar" data-key="gwTags-admin" data-home="{{ route('admin.dashboard') }}" data-home-label="Dashboard" data-title="{{ $title }}" data-close-label="Close"></div>

        <main class="content">
            @if (session('success'))
                <div class="alert alert--success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--danger">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert--danger">
                    Please fix the following:
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
        <footer class="console-foot">© {{ date('Y') }} {{ config('app.name') }} · Admin console</footer>
    </div>
</div>
<script src="{{ asset('js/console.js') }}?v=1"></script>
</body>
</html>

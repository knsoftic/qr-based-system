@extends('layouts.merchant')

@section('title', '申请提现')

@section('content')
    <div class="page-head">
        <div>
            <h1>申请提现</h1>
            <p>将余额提现至 easypaisa 或 JazzCash。管理员打款后会将申请标记为已支付。</p>
        </div>
    </div>

    <div class="grid grid-3">
        <div class="stat">
            <div class="stat-label">可用余额</div>
            <div class="stat-value">{{ number_format($balance['available'], 2) }}</div>
            <div class="stat-note">可提现金额 (PKR)</div>
        </div>
        <div class="stat">
            <div class="stat-label">冻结金额</div>
            <div class="stat-value" style="color: var(--warning)">{{ number_format($balance['frozen'], 2) }}</div>
            <div class="stat-note">提现处理中</div>
        </div>
        <div class="stat">
            <div class="stat-label">累计已提现</div>
            <div class="stat-value" style="color: var(--success)">{{ number_format($balance['paid_out'], 2) }}</div>
            <div class="stat-note">已结算给您</div>
        </div>
    </div>

    <div class="grid grid-2" style="margin-top: 16px">
        <div class="card">
            <div class="card-head"><h2>提交提现申请</h2></div>
            <div class="card-body">
                @unless ($enabled)
                    <div class="alert alert--warning">提现功能已被管理员暂时关闭。</div>
                @endunless
                <form method="POST" action="{{ route('merchant.payouts.request') }}">
                    @csrf
                    <div class="form-row">
                        <label for="method">提现方式</label>
                        <select id="method" name="method" required @disabled(! $enabled)>
                            @foreach ($methods as $key => $label)
                                <option value="{{ $key }}" @selected(old('method') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-2">
                        <div class="form-row">
                            <label for="account_number">收款手机号</label>
                            <input id="account_number" type="tel" name="account_number" value="{{ old('account_number') }}" inputmode="numeric" maxlength="15" placeholder="03XXXXXXXXX" required @disabled(! $enabled)>
                            <div class="hint">用于收款的 {{ $methods['easypaisa'] ?? 'easypaisa' }} / JazzCash 钱包号码。</div>
                        </div>
                        <div class="form-row">
                            <label for="account_name">收款人姓名（选填）</label>
                            <input id="account_name" type="text" name="account_name" value="{{ old('account_name') }}" maxlength="100" @disabled(! $enabled)>
                        </div>
                    </div>
                    <div class="form-row">
                        <label for="amount">提现金额 (PKR)</label>
                        <input id="amount" type="number" name="amount" value="{{ old('amount') }}" min="{{ $min }}" max="{{ $max }}" step="0.01" required @disabled(! $enabled)>
                        <div class="hint">单笔 {{ number_format($min, 0) }} – {{ number_format($max, 0) }}。可用余额：PKR {{ number_format($balance['available'], 2) }}。</div>
                    </div>
                    <div class="form-row">
                        <label for="note">备注（选填）</label>
                        <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255" @disabled(! $enabled)>
                    </div>
                    <button type="submit" class="btn btn--primary" @disabled(! $enabled)><x-icon name="payout" :size="16" /> 提交申请</button>
                </form>
                <p class="hint" style="margin-top: 12px">提交申请后，该金额将被冻结（从可用余额中扣除），直到管理员打款并标记为已支付。若申请被拒绝，金额将退回您的余额。</p>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>API 接口</h2></div>
            <div class="card-body">
                <p class="muted mt-0">也可以从您的服务器查询余额和发起提现（<a href="{{ route('docs') }}#balance" target="_blank">查看文档</a>）：</p>
                <pre class="json">GET  {{ url('/api/v1/balance') }}
POST {{ url('/api/v1/payouts') }}
GET  {{ url('/api/v1/payouts') }}</pre>
                <p class="hint">签名请求头与代收接口相同。</p>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>提现记录</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>提现单号</th><th>申请时间</th><th>方式</th><th>收款号码</th><th class="num">金额</th><th>状态</th><th>打款时间 / 备注</th></tr></thead>
                <tbody>
                @forelse ($payouts as $payout)
                    <tr>
                        <td class="mono">{{ $payout->payout_ref }}</td>
                        <td class="nowrap">{{ $payout->created_at->timezone('Asia/Karachi')->format('Y-m-d H:i') }}</td>
                        <td>{{ $payout->methodLabel() }}</td>
                        <td class="mono">{{ $payout->account_number }}</td>
                        <td class="num">{{ number_format($payout->amount, 2) }}</td>
                        <td><span class="badge badge--{{ ['pending' => 'warning', 'paid' => 'success', 'rejected' => 'danger'][$payout->status] }}">{{ $payout->statusLabel() }}</span></td>
                        <td class="muted">
                            @if ($payout->status === 'paid'){{ $payout->processed_at?->timezone('Asia/Karachi')->format('Y-m-d H:i') }}{{ $payout->reference ? ' · '.$payout->reference : '' }}
                            @elseif ($payout->status === 'rejected'){{ $payout->admin_note ?: '已拒绝' }}
                            @else 等待打款 @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">暂无提现记录。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $payouts->links() }}
    </div>
@endsection

@extends('layouts.merchant')

@section('title', '订单记录')

@section('content')
    <div class="page-head">
        <div>
            <h1>订单记录</h1>
            <p>全部代收订单、状态与金额。时间为巴基斯坦时间。</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.payments.export', request()->query()) }}" class="btn"><x-icon name="download" :size="16" /> 导出 CSV</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="q">搜索</label>
                    <input id="q" type="text" name="q" value="{{ request('q') }}" placeholder="商户订单号 / 交易号 / 支付ID / 手机号">
                </div>
                <div class="form-row">
                    <label for="status">状态</label>
                    <select id="status" name="status">
                        <option value="">全部</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="from">开始日期</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}">
                </div>
                <div class="form-row">
                    <label for="to">结束日期</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}">
                </div>
                <button type="submit" class="btn btn--primary">查询</button>
                @if (request()->hasAny(['q', 'status', 'from', 'to']))
                    <a href="{{ route('merchant.payments') }}" class="btn">重置</a>
                @endif
            </form>
        </div>
    </div>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">订单数</div>
            <div class="stat-value">{{ number_format($summary['total']) }}</div>
            <div class="stat-note">成功 {{ number_format($summary['paid']) }} 笔 · 成功率 {{ $summary['total'] ? round($summary['paid'] / $summary['total'] * 100, 1) : 0 }}%</div>
        </div>
        <div class="stat">
            <div class="stat-label">成功金额</div>
            <div class="stat-value">{{ number_format($summary['volume'], 0) }}</div>
            <div class="stat-note">PKR {{ number_format($summary['volume'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">手续费</div>
            <div class="stat-value">{{ number_format($summary['fees'], 0) }}</div>
            <div class="stat-note">PKR {{ number_format($summary['fees'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">实际到账</div>
            <div class="stat-value" style="color: var(--success)">{{ number_format($summary['net'], 0) }}</div>
            <div class="stat-note">PKR {{ number_format($summary['net'], 2) }}</div>
        </div>
    </div>

    <div class="card" style="margin-top: 16px">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>交易号</th>
                    <th>商户订单号</th>
                    <th class="num">订单金额</th>
                    <th class="num">手续费</th>
                    <th class="num">到账金额</th>
                    <th>状态</th>
                    <th>付款手机号</th>
                    <th>创建时间</th>
                    <th>支付时间</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>
                            <a href="{{ route('merchant.payments.show', $payment->payment_id) }}" class="mono">{{ $payment->transaction_id }}</a>
                            <div class="muted mono" style="font-size: 12px">{{ $payment->payment_id }}</div>
                        </td>
                        <td class="mono nowrap">{{ $payment->order_id }}</td>
                        <td class="num nowrap">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                        <td class="num nowrap muted">{{ number_format($payment->fee_amount, 2) }}</td>
                        <td class="num nowrap">{{ number_format($payment->net_amount, 2) }}</td>
                        <td><span class="badge badge--{{ $payment->status->value }}">{{ $payment->status->label() }}</span></td>
                        <td class="mono nowrap">{{ $payment->payer_phone ?: ($payment->claimed_phone ?: '—') }}</td>
                        <td class="nowrap">{{ $payment->created_at->timezone('Asia/Karachi')->format('Y-m-d H:i:s') }}</td>
                        <td class="nowrap">{{ $payment->paid_at?->timezone('Asia/Karachi')->format('Y-m-d H:i:s') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">暂无符合条件的订单。@if (! request()->hasAny(['q', 'status', 'from', 'to']))<a href="{{ route('merchant.test') }}">发起一笔测试代收</a>@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    </div>
@endsection

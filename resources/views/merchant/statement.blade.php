@extends('layouts.merchant')

@section('title', '资金流水')

@section('content')
    @php($weekdays = ['日', '一', '二', '三', '四', '五', '六'])
    <div class="page-head">
        <div>
            <h1>资金流水</h1>
            <p>按日查看余额变化：收款、提现与退回。时间为巴基斯坦时间。</p>
        </div>
        <div class="actions">
            <a href="{{ route('merchant.statement.export', ['month' => $month]) }}" class="btn"><x-icon name="download" :size="16" /> 下载 CSV</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="month">月份</label>
                    <select id="month" name="month" onchange="this.form.submit()">
                        @foreach ($months as $key => $label)
                            <option value="{{ $key }}" @selected($month === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="btn btn--primary">查询</button></noscript>
            </form>
        </div>
    </div>

    <div class="grid grid-4">
        <div class="stat">
            <div class="stat-label">期初余额</div>
            <div class="stat-value">{{ number_format($opening, 2) }}</div>
            <div class="stat-note">{{ $months[$month] }} 月初</div>
        </div>
        <div class="stat">
            <div class="stat-label">收款（净额）</div>
            <div class="stat-value" style="color: var(--success)">+{{ number_format($totals['received'], 2) }}</div>
            <div class="stat-note">共 {{ number_format($totals['payments']) }} 笔</div>
        </div>
        <div class="stat">
            <div class="stat-label">提现</div>
            <div class="stat-value" style="color: var(--danger)">−{{ number_format($totals['withdrawn'] - $totals['returned'], 2) }}</div>
            <div class="stat-note">申请 {{ number_format($totals['withdrawn'], 2) }} · 退回 {{ number_format($totals['returned'], 2) }}</div>
        </div>
        <div class="stat">
            <div class="stat-label">期末余额</div>
            <div class="stat-value">{{ number_format($closing, 2) }}</div>
            <div class="stat-note">{{ $months[$month] }} 月末</div>
        </div>
    </div>

    <div class="card" style="margin-top: 16px">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>日期</th>
                    <th class="num">收款笔数</th>
                    <th class="num">收款金额</th>
                    <th class="num">提现</th>
                    <th class="num">退回</th>
                    <th class="num">当日余额</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td class="muted">期初余额</td><td></td><td></td><td></td><td></td>
                    <td class="num"><strong>{{ number_format($opening, 2) }}</strong></td>
                </tr>
                @forelse ($rows as $row)
                    @php($day = \Illuminate\Support\Carbon::parse($row['date']))
                    <tr>
                        <td class="nowrap">{{ $day->format('Y-m-d') }} 周{{ $weekdays[$day->dayOfWeek] }}</td>
                        <td class="num">{{ $row['payments'] ?: '—' }}</td>
                        <td class="num" style="color: var(--success)">{{ $row['received'] ? '+'.number_format($row['received'], 2) : '—' }}</td>
                        <td class="num" style="color: var(--danger)">{{ $row['withdrawn'] ? '−'.number_format($row['withdrawn'], 2) : '—' }}</td>
                        <td class="num">{{ $row['returned'] ? '+'.number_format($row['returned'], 2) : '—' }}</td>
                        <td class="num"><strong>{{ number_format($row['closing'], 2) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ $months[$month] }} 暂无资金变动。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="hint">余额 = 收款（扣除手续费后） − 提现申请 + 提现退回。提现在申请时即从余额中扣除。</p>
@endsection

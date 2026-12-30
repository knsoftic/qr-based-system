@extends('layouts.merchant')

@section('title', '收款链接')

@section('content')
    <div class="page-head">
        <div>
            <h1>收款链接</h1>
            <p>无需网站即可收款：通过 WhatsApp 分享链接或打印二维码。每位客户点击支付时都会生成新的二维码，链接本身不会自动失效。</p>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>新建收款链接</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('merchant.links.store') }}">
                @csrf
                <div class="grid grid-2">
                    <div class="form-row">
                        <label for="title">链接名称</label>
                        <input id="title" type="text" name="title" value="{{ old('title') }}" maxlength="100" required placeholder="例如：月费、订单定金">
                    </div>
                    <div class="form-row">
                        <label for="amount">金额 (PKR)</label>
                        <input id="amount" type="number" name="amount" value="{{ old('amount') }}" step="0.01" min="{{ $min }}" max="{{ $max }}" placeholder="留空：由客户自行输入金额">
                        <div class="hint">PKR {{ number_format($min, 2) }} – {{ number_format($max, 2) }}。留空 = 客户自行输入金额。</div>
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="form-row">
                        <label for="description">描述（选填）</label>
                        <input id="description" type="text" name="description" value="{{ old('description') }}" maxlength="255" placeholder="将展示给客户">
                    </div>
                    <div class="form-row">
                        <label for="expires_at">有效期至（选填）</label>
                        <input id="expires_at" type="date" name="expires_at" value="{{ old('expires_at') }}">
                        <div class="hint">留空 = 长期有效，可随时停用。</div>
                    </div>
                </div>
                <button type="submit" class="btn btn--primary"><x-icon name="plus" :size="16" /> 创建链接</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>链接</th>
                    <th class="num">金额</th>
                    <th class="num">成功 / 总数</th>
                    <th>状态</th>
                    <th>分享</th>
                    <th class="text-right">操作</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($links as $link)
                    @php
                        $url = $link->url();
                        $msg = $link->title.($link->isOpenAmount() ? '' : ' — PKR '.number_format($link->amount, 2)).' — '.$url;
                    @endphp
                    <tr>
                        <td>
                            <strong>{{ $link->title }}</strong>
                            @if ($link->description)<div class="muted" style="font-size: 12px">{{ $link->description }}</div>@endif
                            <div class="mono" style="font-size: 12px; margin-top: 2px">{{ $url }}</div>
                        </td>
                        <td class="num nowrap">{{ $link->isOpenAmount() ? '客户输入' : 'PKR '.number_format($link->amount, 2) }}</td>
                        <td class="num nowrap">
                            {{ number_format($link->paid_count) }} / {{ number_format($link->payments_count) }}
                            <div class="muted" style="font-size: 12px">PKR {{ number_format((float) $link->paid_volume, 2) }}</div>
                        </td>
                        <td class="nowrap">
                            @if (! $link->is_active)
                                <span class="badge badge--inactive">已停用</span>
                            @elseif ($link->isExpired())
                                <span class="badge badge--expired">已过期</span>
                            @else
                                <span class="badge badge--active">启用中</span>
                            @endif
                            @if ($link->expires_at)
                                <div class="muted" style="font-size: 12px">有效期至 {{ $link->expires_at->timezone('Asia/Karachi')->format('Y-m-d') }}</div>
                            @endif
                        </td>
                        <td class="nowrap">
                            <button type="button" class="btn btn--sm" data-copy="{{ $url }}">复制</button>
                            <a class="btn btn--sm" href="https://wa.me/?text={{ rawurlencode($msg) }}" target="_blank" rel="noopener">WhatsApp</a>
                            <a class="btn btn--sm" href="{{ route('merchant.links.qr', $link->id) }}" target="_blank" rel="noopener">二维码</a>
                            <a class="btn btn--sm" href="{{ route('merchant.links.qr', ['id' => $link->id, 'download' => 1]) }}" title="下载二维码图片"><x-icon name="download" :size="14" /></a>
                        </td>
                        <td class="text-right nowrap">
                            <form method="POST" action="{{ route('merchant.links.toggle', $link->id) }}" class="inline-form">
                                @csrf
                                <button type="submit" class="btn btn--sm {{ $link->is_active ? 'btn--danger' : 'btn--primary' }}">{{ $link->is_active ? '停用' : '启用' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">暂无收款链接。在上方创建后即可通过 WhatsApp 分享。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $links->links() }}
    </div>

    <script>
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-copy]');
            if (!btn) { return; }
            var text = btn.getAttribute('data-copy');
            var done = function () { var t = btn.textContent; btn.textContent = '已复制 ✓'; setTimeout(function () { btn.textContent = t; }, 1500); };
            if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, function () { window.prompt('请复制此链接：', text); }); }
            else { window.prompt('请复制此链接：', text); }
        });
    </script>
@endsection

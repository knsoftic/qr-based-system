@php
    $rtl = $theme->isRtl();
    $pair = fn ($ur, $en) => '<span class="ur">'.e($ur).'</span><span class="en" dir="ltr">'.e($en).'</span>';
    $usable = $link->isUsable();
@endphp
<!DOCTYPE html>
<html lang="{{ $theme->lang() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $link->title }} · {{ $link->merchant->name }}</title>
    <meta property="og:title" content="{{ $link->title }} · {{ $link->merchant->name }}">
    <meta property="og:description" content="{{ $link->isOpenAmount() ? 'Pay securely with Raast QR' : 'Pay PKR '.number_format($link->amount, 2).' securely with Raast QR' }}">
    @if ($theme->needsGoogleFont())
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;700&display=swap" rel="stylesheet">
    @endif
    <style>
        :root{
            --c-primary: {{ $theme->primaryColor() }};
            --c-grad: {{ $theme->gradient() }};
            --c-bg:#f0f2f5; --c-ink:#1f1f1f; --c-muted:#8c8c8c; --c-line:#f0f0f0; --c-soft:#fafafa; --c-danger:#ff4d4f;
            --sans:-apple-system,BlinkMacSystemFont,'Segoe UI',"PingFang SC","Microsoft YaHei",Roboto,Helvetica,Arial,sans-serif;
        }
        @if ($theme->customFontUrl())
        @font-face{font-family:'CheckoutUrdu';src:url('{!! $theme->customFontUrl() !!}');font-display:swap;}
        @endif
        *{box-sizing:border-box;} html,body{margin:0;}
        [hidden]{display:none !important;}
        .icon{flex:none;vertical-align:middle;}
        body{min-height:100vh;font-family:var(--sans);color:var(--c-ink);background:var(--c-bg);position:relative;-webkit-font-smoothing:antialiased;}
        .ur{font-family:{!! $theme->fontFamily() !!};{{ $theme->usesNastaliq() ? 'line-height:1.9;' : '' }}}
        .en{font-family:var(--sans);}
        .ur + .en{margin-left:.35em;margin-right:.35em;}
        .band{position:absolute;inset:0 0 auto 0;height:168px;background:var(--c-grad);}
        .shell{position:relative;max-width:420px;margin:0 auto;padding:0 14px 32px;}
        .bar{display:flex;align-items:center;justify-content:space-between;gap:10px;height:56px;color:#fff;font-size:.86rem;}
        .bar-brand{display:flex;align-items:center;gap:8px;font-weight:700;min-width:0;}
        .bar-brand .mark{display:grid;place-items:center;width:26px;height:26px;border-radius:6px;background:rgba(255,255,255,.2);font-size:.66rem;font-weight:800;flex:none;}
        .bar-brand .sep{opacity:.5;font-weight:400;}
        .bar-brand .ur,.bar-brand .en{font-weight:500;opacity:.9;}
        .bar-safe{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;background:rgba(255,255,255,.16);font-size:.74rem;white-space:nowrap;}
        .card{background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 10px 30px -12px rgba(0,21,41,.28);}
        .head{padding:22px 20px 18px;text-align:center;}
        .logo{max-height:38px;max-width:60%;margin:0 auto 10px;display:block;object-fit:contain;}
        .merchant{font-size:.84rem;font-weight:600;color:#595959;}
        .title{margin-top:8px;font-size:1.05rem;font-weight:700;}
        .amount{margin-top:6px;font-size:2.3rem;font-weight:700;line-height:1.1;color:var(--c-primary);font-variant-numeric:tabular-nums;}
        .amount .cur{font-size:.95rem;font-weight:600;margin-inline-end:.3em;vertical-align:.4em;}
        .cut{position:relative;border-top:1px dashed #d9d9d9;margin:0 16px;}
        .cut::before,.cut::after{content:"";position:absolute;top:-9px;width:18px;height:18px;border-radius:50%;background:var(--c-bg);}
        .cut::before{left:-25px;} .cut::after{right:-25px;}
        .body{padding:18px 20px 20px;}
        .desc{margin:0 0 14px;color:#595959;font-size:.9rem;text-align:center;}
        .row{margin-bottom:14px;}
        .row label{display:flex;gap:6px;align-items:baseline;font-size:.84rem;font-weight:600;margin-bottom:6px;}
        .row label .en{color:var(--c-muted);font-weight:500;}
        .row input{width:100%;height:44px;padding:0 12px;border:1px solid #d9d9d9;border-radius:8px;font-size:1.02rem;
            font-family:var(--sans);background:#fff;color:var(--c-ink);outline:none;transition:border-color .15s,box-shadow .15s;}
        .row input:hover{border-color:var(--c-primary);}
        .row input:focus{border-color:var(--c-primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--c-primary) 18%,transparent);}
        .hint{font-size:.76rem;color:var(--c-muted);margin-top:5px;}
        .btn{width:100%;height:46px;padding:0 16px;border:0;border-radius:8px;cursor:pointer;font-size:1rem;font-weight:600;
            font-family:var(--sans);color:#fff;background:var(--c-primary);box-shadow:0 4px 12px -6px var(--c-primary);
            display:flex;gap:8px;justify-content:center;align-items:center;}
        .btn:hover{filter:brightness(1.08);}
        .err{margin:0 0 12px;padding:9px 12px;border-radius:8px;background:#fff1f0;border:1px solid #ffccc7;color:#cf1322;font-size:.85rem;}
        .off{text-align:center;padding:10px 4px 6px;}
        .off h2{margin:0 0 6px;font-size:1.05rem;}
        .off p{margin:0;color:var(--c-muted);font-size:.88rem;}
        .foot{display:flex;align-items:center;justify-content:center;gap:6px;padding:11px 16px;border-top:1px solid var(--c-line);
            background:var(--c-soft);color:var(--c-muted);font-size:.74rem;}
        .foot .icon{color:#52c41a;}
        .copy{text-align:center;color:#bfbfbf;font-size:.72rem;margin:14px 0 0;}
        @media (min-width:640px){ .band{height:200px;} .shell{padding-top:12px;} }
    </style>
</head>
<body>
<div class="band" aria-hidden="true"></div>
<div class="shell">
<div class="bar">
    <span class="bar-brand"><span class="mark">QR</span> {{ config('app.name') }} <span class="sep">|</span> {!! $pair('ادائیگی', 'Checkout') !!}</span>
    <span class="bar-safe"><x-icon name="shield" :size="13" /> Raast QR</span>
</div>
<main class="card">
    <header class="head">
        @if ($theme->logoUrl())
            <img class="logo" src="{{ $theme->logoUrl() }}" alt="">
        @endif
        <div class="merchant" dir="auto">{{ $link->merchant->name }}</div>
        <div class="title" dir="auto">{{ $link->title }}</div>
        @unless ($link->isOpenAmount())
            <div class="amount" dir="ltr"><span class="cur">PKR</span>{{ number_format($link->amount, 2) }}</div>
        @endunless
    </header>

    <div class="cut" aria-hidden="true"></div>

    <div class="body">
        @if ($link->description)
            <p class="desc" dir="auto">{{ $link->description }}</p>
        @endif

        @if (! $usable)
            <div class="off">
                <h2>{!! $pair('یہ لنک فعال نہیں', 'This link is not active') !!}</h2>
                <p>{!! $pair('براہِ کرم دکاندار سے رابطہ کریں', 'Please contact the merchant.') !!}</p>
            </div>
        @else
            @if (session('error'))
                <div class="err">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="err">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('paylink.pay', $link->code) }}">
                @csrf
                @if ($link->isOpenAmount())
                    <div class="row">
                        <label for="amount">{!! $pair('رقم', 'Amount (PKR)') !!}</label>
                        <input id="amount" type="number" name="amount" dir="ltr" inputmode="decimal" step="0.01"
                               min="{{ $min }}" max="{{ $max }}" value="{{ old('amount') }}" placeholder="0.00" required autofocus>
                        <div class="hint" dir="ltr">PKR {{ number_format($min, 2) }} – {{ number_format($max, 2) }}</div>
                    </div>
                @endif
                <div class="row">
                    <label for="name">{!! $pair('آپ کا نام', 'Your name (optional)') !!}</label>
                    <input id="name" type="text" name="name" dir="auto" maxlength="100" value="{{ old('name') }}" autocomplete="name">
                </div>
                <button type="submit" class="btn">{!! $pair('ادائیگی کریں', 'Pay now') !!}</button>
            </form>
        @endif
    </div>

    <footer class="foot"><x-icon name="shield" :size="14" /> {!! $pair('محفوظ Raast QR', 'Secure payment') !!}</footer>
</main>
<p class="copy">© {{ date('Y') }} {{ config('app.name') }}</p>
</div>
</body>
</html>

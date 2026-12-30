@php
    $rtl = $theme->isRtl();
    $statusLabels = [
        'pending' => 'زیرِ التوا · Pending',
        'paid' => 'ادا شدہ · Paid',
        'expired' => 'میعاد ختم · Expired',
        'failed' => 'ناکام · Failed',
        'cancelled' => 'منسوخ · Cancelled',
    ];
    $t = fn ($k, $d = '') => $theme->get($k, $d);

    // Render "اردو · English" (or a single language) as a tidy Urdu + muted
    // English pair. English stays a contiguous substring so it reads cleanly
    // and remains assertable.
    $bi = function (string $str) {
        $p = array_map('trim', explode('·', $str, 2));
        if (count($p) === 2 && $p[0] !== '' && $p[1] !== '') {
            return '<span class="ur">'.e($p[0]).'</span><span class="en" dir="ltr">'.e($p[1]).'</span>';
        }
        $only = trim($str);
        $latin = (bool) preg_match('/[A-Za-z]/', $only);

        return '<span class="'.($latin ? 'en' : 'ur').'"'.($latin ? ' dir="ltr"' : '').'>'.e($only).'</span>';
    };
    // View-controlled bilingual label.
    $pair = fn ($ur, $en) => '<span class="ur">'.e($ur).'</span><span class="en" dir="ltr">'.e($en).'</span>';
@endphp
<!DOCTYPE html>
<html lang="{{ $theme->lang() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Pay {{ $payment->currency }} {{ number_format($payment->amount, 2) }} · {{ $payment->merchant->name }}</title>
        @if ($theme->needsGoogleFont())
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;500;700&display=swap" rel="stylesheet">
    @endif
    <style>
        :root{
            --c-primary: {{ $theme->primaryColor() }};
            --c-accent: {{ $theme->accentColor() }};
            --c-grad: {{ $theme->gradient() }};
            --c-bg:#f0f2f5; --c-card:#ffffff; --c-ink:#1f1f1f; --c-muted:#8c8c8c;
            --c-line:#f0f0f0; --c-soft:#fafafa; --c-soft2:#f0f2f5;
            --c-ok:#52c41a; --c-ok-bg:#f6ffed; --c-ok-bd:#b7eb8f; --c-danger:#ff4d4f;
            --c-warn-bg:#fff7e6; --c-warn-bd:#ffd591; --c-warn:#d46b08;
            --sans:-apple-system,BlinkMacSystemFont,'Segoe UI',"PingFang SC","Microsoft YaHei",Roboto,Helvetica,Arial,sans-serif;
        }
        @if ($theme->customFontUrl())
        @font-face{font-family:'CheckoutUrdu';src:url('{!! $theme->customFontUrl() !!}');font-display:swap;}
        @endif
        *{box-sizing:border-box;}
        html,body{margin:0;}
        [hidden]{display:none !important;}
        .icon{flex:none;vertical-align:middle;}
        .co-body{min-height:100vh;background:var(--c-bg);font-family:var(--sans);color:var(--c-ink);
            -webkit-font-smoothing:antialiased;position:relative;}
        .ur{font-family:{!! $theme->fontFamily() !!};{{ $theme->usesNastaliq() ? 'line-height:1.9;' : '' }}}
        .en{font-family:var(--sans);}
        .ur + .en{margin-left:.35em;margin-right:.35em;}

        /* Coloured band behind the top of the cashier card */
        .co-band{position:absolute;inset:0 0 auto 0;height:168px;background:var(--c-grad);}
        .co-band::after{content:"";position:absolute;inset:0;opacity:.18;
            background-image:linear-gradient(rgba(255,255,255,.35) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.35) 1px,transparent 1px);
            background-size:28px 28px;-webkit-mask-image:linear-gradient(180deg,#000,transparent);mask-image:linear-gradient(180deg,#000,transparent);}
        .co-shell{position:relative;max-width:420px;margin:0 auto;padding:0 14px 32px;}

        /* Top bar: brand + secure */
        .co-bar{display:flex;align-items:center;justify-content:space-between;gap:10px;height:56px;color:#fff;font-size:.86rem;}
        .co-bar-brand{display:flex;align-items:center;gap:8px;font-weight:700;letter-spacing:.01em;min-width:0;}
        .co-bar-brand .mark{display:grid;place-items:center;width:26px;height:26px;border-radius:6px;background:rgba(255,255,255,.2);
            font-size:.66rem;font-weight:800;letter-spacing:.04em;flex:none;}
        .co-bar-brand .sep{opacity:.5;font-weight:400;}
        .co-bar-brand .ur,.co-bar-brand .en{font-weight:500;opacity:.9;}
        .co-bar-safe{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;background:rgba(255,255,255,.16);font-size:.74rem;white-space:nowrap;}
        .co-bar-safe svg{width:13px;height:13px;}
        .co-bar-safe .ur{margin-inline-end:4px;}

        .co{background:var(--c-card);border-radius:12px;box-shadow:0 10px 30px -12px rgba(0,21,41,.28);overflow:hidden;}

        /* Order summary (white, amount in brand colour) */
        .co-head{position:relative;padding:22px 20px 18px;text-align:center;}
        .co-logo{max-height:38px;max-width:60%;margin:0 auto 10px;display:block;object-fit:contain;}
        .co-merchant{font-size:.84rem;font-weight:600;color:#595959;}
        .co-amount-label{margin-top:12px;font-size:.74rem;color:var(--c-muted);}
        .co-amount-label .ur{margin-inline-end:6px;}
        .co-amount{margin-top:2px;font-size:2.3rem;font-weight:700;line-height:1.1;letter-spacing:-.01em;color:var(--c-primary);
            font-variant-numeric:tabular-nums;font-family:var(--sans);}
        .co-amount .cur{font-size:.95rem;font-weight:600;margin-inline-end:.3em;vertical-align:.4em;}
        .co-desc{margin-top:6px;font-size:.82rem;color:#595959;}
        .co-tag{display:inline-block;margin-top:10px;padding:3px 12px;border-radius:999px;background:var(--c-soft2);font-size:.76rem;color:#595959;}
        .co-tag .en{color:var(--c-muted);margin-inline-start:.35em;}

        /* Ticket cut between the summary and the payment area */
        .co-cut{position:relative;height:0;border-top:1px dashed #d9d9d9;margin:0 16px;}
        .co-cut::before,.co-cut::after{content:"";position:absolute;top:-9px;width:18px;height:18px;border-radius:50%;background:var(--c-bg);}
        .co-cut::before{left:-25px;} .co-cut::after{right:-25px;}

        .co-body-pad{padding:18px 20px 20px;}

        /* Steps */
        .co-steps-ind{display:flex;align-items:center;gap:0;margin-bottom:18px;}
        .co-sp{flex:1;display:flex;align-items:center;gap:8px;font-size:.76rem;color:var(--c-muted);min-width:0;}
        .co-sp + .co-sp::before{content:"";flex:0 0 24px;height:1px;background:#d9d9d9;margin-inline-end:4px;}
        .co-sp b{display:grid;place-items:center;width:22px;height:22px;border-radius:50%;border:1px solid #d9d9d9;
            color:var(--c-muted);font-size:.72rem;font-weight:600;flex:none;font-family:var(--sans);background:#fff;}
        .co-sp .lab{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
        .co-sp .lab .en{margin-inline-start:.35em;}
        .co-sp.on{color:var(--c-ink);font-weight:600;}
        .co-sp.on b{background:var(--c-primary);border-color:var(--c-primary);color:#fff;}
        .co-sp.ok{color:var(--c-ok);}
        .co-sp.ok b{background:#fff;border-color:var(--c-ok);color:var(--c-ok);}

        /* Prompt + form */
        .co-prompt .ur{display:block;font-weight:700;font-size:1rem;}
        .co-prompt .en{display:block;color:var(--c-muted);font-size:.82rem;margin-top:2px;}
        .co-prompt-desc{margin:8px 0 12px;}
        .co-prompt-desc .ur{display:block;color:#434343;font-size:.9rem;}
        .co-prompt-desc .en{display:block;color:var(--c-muted);font-size:.8rem;margin-top:1px;}
        .co-form{display:flex;flex-direction:column;gap:10px;margin-top:12px;}
        .co-input{width:100%;height:46px;padding:0 14px;border:1px solid #d9d9d9;border-radius:8px;
            font-size:1.08rem;font-family:var(--sans);letter-spacing:.06em;background:#fff;
            color:var(--c-ink);outline:none;transition:border-color .15s,box-shadow .15s;text-align:center;}
        .co-input:hover{border-color:var(--c-primary);}
        .co-input:focus{border-color:var(--c-primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--c-primary) 18%,transparent);}
        .co-btn{display:flex;align-items:center;justify-content:center;gap:.4em;width:100%;height:46px;padding:0 16px;border:0;border-radius:8px;cursor:pointer;
            font-size:1rem;font-weight:600;font-family:var(--sans);color:#fff;background:var(--c-primary);
            box-shadow:0 4px 12px -6px var(--c-primary);transition:filter .15s;}
        .co-btn:hover{filter:brightness(1.08);}
        .co-btn:active{filter:brightness(.95);}
        .co-btn .en{margin:0;opacity:.9;}
        .co-err{color:var(--c-danger);font-size:.82rem;margin-top:8px;text-align:center;}

        /* Saved number */
        .co-saved{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px 10px;
            padding:9px 12px;background:var(--c-ok-bg);border:1px solid var(--c-ok-bd);border-radius:8px;}
        .co-saved .who{display:flex;align-items:center;gap:7px;min-width:0;color:#237804;font-size:.82rem;}
        .co-saved .who .ur,.co-saved .who .en{white-space:nowrap;}
        .co-saved .who .num{font-family:var(--sans);font-weight:700;letter-spacing:.03em;}
        .co-saved .who .en{color:#389e0d;}
        .co-saved a{color:var(--c-primary);font-size:.8rem;text-decoration:none;font-weight:600;white-space:nowrap;}
        .co-dot{width:16px;height:16px;border-radius:50%;background:var(--c-ok);color:#fff;display:grid;place-items:center;flex:none;}
        .co-dot svg{width:11px;height:11px;}

        .co-type-amount{margin:12px 0 0;padding:10px 12px;border-radius:8px;background:var(--c-warn-bg);border:1px solid var(--c-warn-bd);color:var(--c-warn);text-align:center;font-size:.9rem;}
        .co-type-amount .en{display:block;font-size:.8rem;margin-top:1px;}
        .co-type-amount b{display:block;font-size:1.15rem;margin-top:4px;color:#ad4e00;}
        .co-scan-hint{margin:14px 0 2px;text-align:center;}
        .co-scan-hint .ur{color:#434343;font-size:.9rem;}
        .co-scan-hint .en{display:block;color:var(--c-muted);font-size:.78rem;margin-top:1px;}

        /* QR inside a scan frame (corner brackets in the brand colour) */
        .co-qr-wrap{display:flex;justify-content:center;margin-top:14px;}
        #qr-frame{--k:var(--c-primary);width:100%;max-width:224px;aspect-ratio:1;padding:16px;border-radius:6px;
            background:
                linear-gradient(var(--k),var(--k)) top left/24px 3px no-repeat,
                linear-gradient(var(--k),var(--k)) top left/3px 24px no-repeat,
                linear-gradient(var(--k),var(--k)) top right/24px 3px no-repeat,
                linear-gradient(var(--k),var(--k)) top right/3px 24px no-repeat,
                linear-gradient(var(--k),var(--k)) bottom left/24px 3px no-repeat,
                linear-gradient(var(--k),var(--k)) bottom left/3px 24px no-repeat,
                linear-gradient(var(--k),var(--k)) bottom right/24px 3px no-repeat,
                linear-gradient(var(--k),var(--k)) bottom right/3px 24px no-repeat,
                #fff;}
        #qr-frame svg,#qr-frame img{width:100%;height:100%;display:block;}
        #qr-frame.is-hidden{display:none;}
        .co-dl-wrap{text-align:center;margin-top:10px;}
        .co-dl{display:inline-flex;align-items:center;gap:7px;height:32px;padding:0 14px;border:1px solid #d9d9d9;
            border-radius:6px;background:#fff;color:#434343;font-weight:500;font-size:.82rem;cursor:pointer;
            font-family:var(--sans);transition:color .15s,border-color .15s;}
        .co-dl:hover{color:var(--c-primary);border-color:var(--c-primary);}
        .co-dl .ur{color:var(--c-muted);font-weight:500;}
        .co-dl svg{width:15px;height:15px;}

        /* Result states */
        .co-state{text-align:center;padding:16px 6px 6px;}
        .co-state-ic{width:64px;height:64px;border-radius:50%;margin:0 auto 12px;display:grid;place-items:center;font-size:1.8rem;color:#fff;}
        .co-state h2{margin:0 0 4px;font-size:1.08rem;}
        .co-state h2 .en{display:block;font-size:.86rem;color:var(--c-muted);font-weight:500;margin-top:2px;}
        .co-state p{margin:6px 0 0;color:var(--c-muted);font-size:.85rem;}
        .co-state--expired .co-state-ic{background:#bfbfbf;}
        .co-state--paid .co-state-ic{background:var(--c-ok);box-shadow:0 0 0 8px rgba(82,196,26,.12);}
        .co-state--failed .co-state-ic{background:var(--c-danger);box-shadow:0 0 0 8px rgba(255,77,79,.1);}

        /* Countdown */
        .co-timer{margin-top:16px;padding:10px 12px;border-radius:8px;background:var(--c-soft);border:1px solid var(--c-line);}
        .co-timer-row{display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:.8rem;color:#595959;}
        .co-timer-row strong{font-family:var(--sans);font-size:1.15rem;color:var(--c-primary);font-variant-numeric:tabular-nums;letter-spacing:.04em;}
        .co-bar-track{height:4px;border-radius:999px;background:#e8e8e8;margin-top:8px;overflow:hidden;}
        .co-bar-fill{height:100%;border-radius:999px;background:var(--c-primary);width:100%;transition:width .4s linear;}
        .co-timer.is-urgent{background:#fff1f0;border-color:#ffccc7;}
        .co-timer.is-urgent strong{color:var(--c-danger);}
        .co-timer.is-urgent .co-bar-fill{background:var(--c-danger);}

        /* Order details */
        .co-det{margin-top:16px;}
        .co-det-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:10px 0;}
        .co-det-row+.co-det-row{border-top:1px dashed #e8e8e8;}
        .co-det-row .k{font-size:.82rem;color:var(--c-muted);}
        .co-det-row .k .en{margin-inline-start:.4em;font-size:.92em;}
        .co-det-row .v{font-family:var(--sans);font-size:.82rem;color:#262626;text-align:end;white-space:nowrap;margin-inline-start:auto;}
        .badge{display:inline-block;padding:1px 8px;border-radius:4px;font-size:.76rem;line-height:20px;border:1px solid;}
        .badge--pending{color:#d46b08;background:#fff7e6;border-color:#ffd591;}
        .badge--paid{color:#389e0d;background:#f6ffed;border-color:#b7eb8f;}
        .badge--expired{color:#595959;background:#fafafa;border-color:#d9d9d9;}
        .badge--failed,.badge--cancelled{color:#cf1322;background:#fff1f0;border-color:#ffa39e;}

        /* How to pay */
        .co-how{margin:14px 0 2px;padding:12px 14px;list-style:none;counter-reset:s;background:var(--c-soft);border-radius:8px;}
        .co-how li{position:relative;padding-inline-start:28px;margin:0 0 8px;color:#434343;font-size:.84rem;counter-increment:s;}
        .co-how li:last-child{margin-bottom:0;}
        .co-how li::before{content:counter(s);position:absolute;inset-inline-start:0;top:1px;width:19px;height:19px;
            border-radius:50%;background:var(--c-primary);color:#fff;font-weight:600;font-size:.7rem;
            display:grid;place-items:center;font-family:var(--sans);}
        .co-how li .en{color:var(--c-muted);margin-inline-start:.4em;font-size:.92em;}

        /* Actions */
        .co-actions{display:flex;gap:10px;margin-top:16px;}
        .co-act{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:7px;height:40px;padding:0 12px;
            border-radius:8px;font-weight:600;font-size:.88rem;text-decoration:none;border:1px solid #d9d9d9;color:#262626;background:#fff;}
        .co-act svg{width:16px;height:16px;}
        .co-act--tg{background:#229ed9;color:#fff;border-color:#229ed9;}
        .co-act--cta{background:var(--c-primary);color:#fff;border-color:var(--c-primary);}

        .co-redirect{margin:12px 0 0;text-align:center;color:var(--c-muted);font-size:.82rem;}
        .co-foot{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:6px;padding:11px 16px;
            border-top:1px solid var(--c-line);background:var(--c-soft);color:var(--c-muted);font-size:.74rem;}
        .co-foot svg{width:13px;height:13px;color:var(--c-ok);}
        .co-copy{text-align:center;color:#bfbfbf;font-size:.72rem;margin:14px 0 0;}

        @media (min-width:640px){ .co-band{height:200px;} .co-shell{padding-top:12px;} }
        @media (max-width:360px){
            .co-shell{padding:0 10px 24px;}
            .co-head{padding:18px 16px 16px;}
            .co-amount{font-size:2rem;}
            .co-body-pad{padding:16px 16px 18px;}
            #qr-frame{max-width:196px;}
        }
    </style>
</head>
<body class="co-body">
<div class="co-band" aria-hidden="true"></div>
<div class="co-shell">
<div class="co-bar">
    <span class="co-bar-brand"><span class="mark">QR</span> {{ config('app.name') }} <span class="sep">|</span> {!! $pair('ادائیگی', 'Checkout') !!}</span>
    <span class="co-bar-safe"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="9" width="12" height="8" rx="2"/><path d="M7 9V6.5a3 3 0 016 0V9"/></svg> Raast QR</span>
</div>
<main class="co" id="checkout"
      data-status-url="{{ $statusUrl }}"
      data-status="{{ $payment->status->value }}"
      data-remaining="{{ $payment->remainingSeconds() }}"
      data-total="{{ max(1, $payment->expires_at->diffInSeconds($payment->created_at, true)) }}"
      data-redirect="{{ $redirectUrl }}">

    <header class="co-head">
        @if ($theme->logoUrl())
            <img class="co-logo" src="{{ $theme->logoUrl() }}" alt="">
        @endif
        <div class="co-merchant" dir="auto">{{ $payment->merchant->name }}</div>
        <div class="co-amount-label">{!! $pair('قابلِ ادائیگی رقم', 'Amount to pay') !!}</div>
        <div class="co-amount" dir="ltr"><span class="cur">{{ $payment->currency }}</span>{{ number_format($payment->amount, 2) }}</div>
        @if ($payment->description)
            <div class="co-desc" dir="auto">{{ $payment->description }}</div>
        @endif
        @if ($t('tagline'))
            <div class="co-tag">{!! $bi($t('tagline')) !!}</div>
        @endif
    </header>

    <div class="co-cut" aria-hidden="true"></div>

    <div class="co-body-pad">
        @if ($payment->isPending())
            <div class="co-steps-ind">
                <span @class(['co-sp', 'on' => $needsPhone, 'ok' => ! $needsPhone])><b>1</b><span class="lab">{!! $pair('نمبر', 'Enter number') !!}</span></span>
                <span @class(['co-sp', 'on' => ! $needsPhone])><b>2</b><span class="lab">{!! $pair('اسکین', 'Scan & pay') !!}</span></span>
            </div>

            <section id="phone-step">
                @if ($needsPhone)
                    <div class="co-prompt">{!! $bi($t('step1_title', 'ادائیگی والا موبائل نمبر · Enter the mobile number you will pay from')) !!}</div>
                    @if ($t('step1_desc'))
                        <div class="co-prompt-desc">{!! $bi($t('step1_desc')) !!}</div>
                    @endif
                    <form method="POST" action="{{ $phoneAction }}" class="co-form">
                        @csrf
                        <input class="co-input" type="tel" name="claimed_phone" dir="ltr" inputmode="numeric" maxlength="15" placeholder="03XXXXXXXXX" value="{{ old('claimed_phone') }}" required autofocus>
                        <button type="submit" class="co-btn">{!! $bi($t('step1_button', 'QR دکھائیں · Show QR')) !!}</button>
                    </form>
                    @error('claimed_phone')<div class="co-err">{{ $message }}</div>@enderror
                @else
                    <div class="co-saved">
                        <span class="who"><span class="co-dot"><x-icon name="check" :size="12" /></span> {!! $pair('اس نمبر سے', 'Pay from') !!} <span class="num" dir="ltr">{{ $payment->claimed_phone }}</span></span>
                        <a href="#" onclick="document.getElementById('phone-form').hidden=false;this.parentElement.hidden=true;return false;">{!! $pair('بدلیں', 'Change') !!}</a>
                    </div>
                    <form method="POST" action="{{ $phoneAction }}" id="phone-form" class="co-form" hidden style="margin-top:10px">
                        @csrf
                        <input class="co-input" type="tel" name="claimed_phone" dir="ltr" inputmode="numeric" maxlength="15" placeholder="03XXXXXXXXX" value="{{ $payment->claimed_phone }}" required>
                        <button type="submit" class="co-btn">{!! $pair('محفوظ', 'Save') !!}</button>
                    </form>
                    <p class="co-scan-hint">{!! $bi($t('step2_hint', 'یہ QR اسکین کر کے ادائیگی کریں · Scan this QR and pay')) !!}</p>
                @endif
            </section>
        @endif

        @if ($payment->isPending() && ! $needsPhone && ! $payment->qrCarriesAmount())
            <p class="co-type-amount">{!! $pair('ایپ میں بالکل یہی رقم لکھیں', 'Type exactly this amount in your app') !!} <b dir="ltr">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</b></p>
        @endif

        <section class="co-qr-wrap">
            <div id="qr-frame" @class(['qr-frame', 'is-hidden' => ! $qrSvg || $needsPhone])>
                @if ($qrSvg)
                    {!! $qrSvg !!}
                @endif
            </div>
        </section>

        <div class="co-dl-wrap" id="qr-dl-wrap" @if (! $payment->isPending() || $needsPhone) hidden @endif>
            <button type="button" class="co-dl" id="qr-dl">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3v10m0 0l-4-4m4 4l4-4M4 17h12"/></svg>
                {!! $pair('QR محفوظ کریں', 'Download QR') !!}
            </button>
        </div>

        <div class="co-state co-state--expired" id="state-expired" @if ($payment->status->value !== 'expired') hidden @endif>
            <div class="co-state-ic">⏱</div>
            <h2>{!! $bi($t('expired_title', 'میعاد ختم · QR expired')) !!}</h2>
            <p>{!! $bi($t('expired_text')) !!}</p>
        </div>
        <div class="co-state co-state--paid" id="state-paid" @if ($payment->status->value !== 'paid') hidden @endif>
            <div class="co-state-ic">✓</div>
            <h2>{!! $bi($t('paid_title', 'ادائیگی موصول · Payment received')) !!}</h2>
            <p>{!! $bi($t('paid_text')) !!}</p>
        </div>
        <div class="co-state co-state--failed" id="state-failed" @if (! in_array($payment->status->value, ['failed', 'cancelled'])) hidden @endif>
            <div class="co-state-ic">✕</div>
            <h2>{!! $bi($t('failed_title', 'ادائیگی مکمل نہیں · Payment not completed')) !!}</h2>
            <p>{!! $bi($t('failed_text')) !!}</p>
        </div>

        <section class="co-timer" id="timer" @if (! $payment->isPending() || $needsPhone) hidden @endif>
            <div class="co-timer-row">
                <span>{!! $pair('QR کی میعاد', 'QR expires in') !!}</span>
                <strong id="timer-text" dir="ltr">--:--</strong>
            </div>
            <div class="co-bar-track"><div class="co-bar-fill" id="timer-fill"></div></div>
        </section>

        <div class="co-det">
            <div class="co-det-row">
                <span class="k">{!! $pair('حالت', 'Status') !!}</span>
                <span class="v"><span class="badge badge--{{ $payment->status->value }}" id="status-badge">{{ $statusLabels[$payment->status->value] ?? $payment->status->label() }}</span></span>
            </div>
            <div class="co-det-row">
                <span class="k">{!! $pair('ٹرانزیکشن', 'Transaction') !!}</span>
                <span class="v" dir="ltr">{{ $payment->transaction_id }}</span>
            </div>
        </div>

        <ol class="co-how" id="steps" @if (! $payment->isPending() || $needsPhone) hidden @endif>
            @forelse ($theme->steps() as $step)
                <li>{!! $bi($step) !!}</li>
            @empty
                <li>{!! $pair('ایپ کھولیں', 'Open your app') !!}</li>
                <li>{!! $pair('QR اسکین کریں', 'Scan the QR') !!}</li>
                <li>{!! $pair('ادائیگی کی تصدیق کریں', 'Confirm the payment') !!}</li>
            @endforelse
        </ol>

        @if ($theme->telegramUrl() || $theme->button())
            <section class="co-actions">
                @if ($theme->telegramUrl())
                    <a class="co-act co-act--tg" href="{{ $theme->telegramUrl() }}" target="_blank" rel="noopener"><x-icon name="send" :size="16" /> {{ $t('telegram_label', 'Telegram') }}</a>
                @endif
                @if ($btn = $theme->button())
                    <a class="co-act co-act--cta" href="{{ $btn['url'] }}" target="_blank" rel="noopener">{{ $btn['label'] }}</a>
                @endif
            </section>
        @endif

        <p class="co-redirect" id="redirect-note" hidden>{!! $pair('واپس جا رہے ہیں', 'Returning…') !!}</p>
    </div>

    <footer class="co-foot"><x-icon name="shield" :size="14" /> {!! $bi($t('footer', 'محفوظ Raast QR · Secure payment')) !!} · {{ config('app.name') }}</footer>
</main>
<p class="co-copy">© {{ date('Y') }} {{ config('app.name') }}</p>
</div>

<script>
(function () {
    var root = document.getElementById('checkout');
    var statusUrl = root.dataset.statusUrl;
    var status = root.dataset.status;
    var total = parseInt(root.dataset.total, 10);
    var deadline = Date.now() + parseInt(root.dataset.remaining, 10) * 1000;
    var labels = @json($statusLabels);
    var pollTimer = null;

    function $(id) { return document.getElementById(id); }

    function render(next, redirectUrl) {
        status = next;
        var badge = $('status-badge');
        badge.textContent = labels[next] || next;
        badge.className = 'badge badge--' + next;

        var pending = next === 'pending';
        $('qr-frame').classList.toggle('is-hidden', !pending);
        if (!pending) { $('qr-frame').innerHTML = ''; }
        $('timer').hidden = !pending;
        $('steps').hidden = !pending;
        if ($('qr-dl-wrap')) { $('qr-dl-wrap').hidden = !pending; }
        $('state-expired').hidden = next !== 'expired';
        $('state-paid').hidden = next !== 'paid';
        $('state-failed').hidden = !(next === 'failed' || next === 'cancelled');

        if (!pending) {
            clearInterval(pollTimer);
            if (redirectUrl) {
                $('redirect-note').hidden = false;
                setTimeout(function () { window.location.href = redirectUrl; }, 3000);
            }
        }
    }

    function tick() {
        if (status !== 'pending') { return; }
        var left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
        var m = Math.floor(left / 60), s = left % 60;
        $('timer-text').textContent = m + ':' + (s < 10 ? '0' : '') + s;
        $('timer-fill').style.width = Math.min(100, (left / total) * 100) + '%';
        $('timer').classList.toggle('is-urgent', left <= 60);
        if (left === 0) {
            render('expired', null);
            poll();
        } else {
            requestAnimationFrame(function () { setTimeout(tick, 250); });
        }
    }

    function poll() {
        fetch(statusUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data) { return; }
                if (data.status === 'pending' && status !== 'pending') {
                    window.location.reload();
                } else if (data.status === 'pending') {
                    deadline = Date.now() + data.remaining_seconds * 1000;
                } else if (data.status !== status || data.redirect_url) {
                    render(data.status, data.redirect_url);
                }
            })
            .catch(function () {});
    }

    function downloadQr() {
        var svg = $('qr-frame') && $('qr-frame').querySelector('svg');
        if (!svg) { return; }
        var size = 720, pad = 48;
        var clone = svg.cloneNode(true);
        clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        clone.setAttribute('width', size);
        clone.setAttribute('height', size);
        var url = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(clone)], { type: 'image/svg+xml;charset=utf-8' }));
        var img = new Image();
        img.onload = function () {
            var canvas = document.createElement('canvas');
            canvas.width = canvas.height = size + pad * 2;
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, pad, pad, size, size);
            URL.revokeObjectURL(url);
            canvas.toBlob(function (blob) {
                if (!blob) { return; }
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'payment-qr-' + @json($payment->transaction_id) + '.png';
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(function () { URL.revokeObjectURL(a.href); }, 1500);
            }, 'image/png');
        };
        img.onerror = function () { URL.revokeObjectURL(url); };
        img.src = url;
    }

    if ($('qr-dl')) { $('qr-dl').addEventListener('click', downloadQr); }

    if (status === 'pending') {
        tick();
        pollTimer = setInterval(poll, 4000);
    } else if (root.dataset.redirect) {
        render(status, root.dataset.redirect);
    }
})();
</script>
</body>
</html>

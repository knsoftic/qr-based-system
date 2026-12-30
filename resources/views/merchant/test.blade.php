@extends('layouts.merchant')

@section('title', '测试代收')

@section('content')
    <div class="page-head">
        <div>
            <h1>测试代收</h1>
            <p>使用您自己的 API Key 和密钥，通过正式 API 创建一笔与网站完全相同的订单，并立即显示二维码。</p>
        </div>
    </div>

    @include('partials.payin-test', ['action' => route('merchant.test.run'), 'test' => $test, 'adminLinks' => false])
@endsection

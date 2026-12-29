@extends('layouts.admin')

@section('title', 'Edit '.$account->name)

@section('content')
    <div class="page-head">
        <div>
            <h1>Edit account</h1>
            <p>To change the QR or provider, use “Replace QR” on the account page.</p>
        </div>
    </div>

    <div class="card" style="max-width: 560px">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.accounts.update', $account) }}">
                @csrf
                @method('PUT')
                <div class="form-row">
                    <label for="name">Account name</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $account->name) }}" required maxlength="100">
                </div>
                <div class="form-row">
                    <label for="channel">Channel (payment method / company)</label>
                    <input id="channel" type="text" name="channel" value="{{ old('channel', $account->channel) }}" maxlength="50" list="channel-list" placeholder="e.g. easypaisa, JazzCash, Raast, Bank">
                    <div class="hint">Group accounts by method so a whole method can be put into maintenance at once. Optional.</div>
                    <datalist id="channel-list">
                        @foreach ($channels as $ch)<option value="{{ $ch }}">@endforeach
                        <option value="easypaisa"><option value="JazzCash"><option value="Raast"><option value="Bank">
                    </datalist>
                </div>
                <div class="form-row">
                    <label for="priority">Priority</label>
                    <input id="priority" type="number" name="priority" value="{{ old('priority', $account->priority) }}" min="1" max="1000" required>
                    <div class="hint">Lower is preferred when routing strategy is “Priority”.</div>
                </div>
                <div class="grid grid-2">
                    <div class="form-row">
                        <label for="daily_limit">Daily limit (PKR)</label>
                        <input id="daily_limit" type="number" name="daily_limit" value="{{ old('daily_limit', $account->daily_limit) }}" min="0" step="0.01" placeholder="No limit">
                    </div>
                    <div class="form-row">
                        <label for="monthly_limit">Monthly limit (PKR)</label>
                        <input id="monthly_limit" type="number" name="monthly_limit" value="{{ old('monthly_limit', $account->monthly_limit) }}" min="0" step="0.01" placeholder="No limit">
                    </div>
                </div>
                <div class="hint mb-0" style="margin-top: -.5rem; margin-bottom: 1rem">Leave empty for no limit. Received amounts and open (unpaid, unexpired) payments count toward the limit. Counters reset at midnight Pakistan time; the monthly one on the 1st.</div>
                <div class="form-row">
                    <label for="sms_device_id">SMS forwarder phone</label>
                    <select id="sms_device_id" name="sms_device_id">
                        <option value="">&mdash; Not linked &mdash;</option>
                        @foreach ($devices as $device)
                            <option value="{{ $device->id }}" @selected((string) old('sms_device_id', $account->sms_device_id) === (string) $device->id)>{{ $device->name }}{{ $device->is_active ? '' : ' (disabled)' }}</option>
                        @endforeach
                    </select>
                    <div class="hint">The phone whose SIM receives this account's payment SMS. Once linked, only SMS from that phone can verify this account's payments, so money arriving in another account can never mark these orders paid.</div>
                </div>
                @if ($qrModes)
                    <div class="form-row">
                        <label for="qr_mode">QR type for payments</label>
                        <select id="qr_mode" name="qr_mode">
                            <option value="">Default: {{ $qrModes[$defaultQrMode][0] ?? $defaultQrMode }}</option>
                            @foreach ($qrModes as $mode => [$label, $help])
                                <option value="{{ $mode }}" @selected(old('qr_mode', $account->qr_mode) === $mode)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="hint">
                            @foreach ($qrModes as $mode => [$label, $help])
                                <b>{{ $label }}:</b> {{ $help }}<br>
                            @endforeach
                            If customers' apps say "Invalid QR", try another type, then create a Test Pay-In and scan it.
                        </div>
                    </div>
                @endif
                <button type="submit" class="btn btn--primary">Save</button>
                <a href="{{ route('admin.accounts.show', $account) }}" class="btn">Cancel</a>
            </form>
        </div>
    </div>
@endsection

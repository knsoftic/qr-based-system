<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * SMS forwarder: registered phones and the SMS they forwarded.
 */
class SmsController extends Controller
{
    public const APK_PATH = 'apk/pkpay-sms-forwarder.apk';

    public function index(Request $request): View
    {
        $request->validate([
            'device_id' => ['nullable', 'integer'],
            'sender' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return view('admin.sms.index', [
            'messages' => SmsMessage::query()
                ->with('device')
                ->when($request->input('device_id'), fn ($q, $id) => $q->where('sms_device_id', $id))
                ->when($request->input('sender'), fn ($q, $sender) => $q->where('sender', 'like', '%'.$sender.'%'))
                ->when($request->input('from'), fn ($q, $from) => $q->where('received_at', '>=', $from.' 00:00:00'))
                ->when($request->input('to'), fn ($q, $to) => $q->where('received_at', '<=', $to.' 23:59:59'))
                ->when($request->boolean('with_amount'), fn ($q) => $q->whereNotNull('amount'))
                ->latest('received_at')
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
            'devices' => SmsDevice::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function devices(Settings $settings): View
    {
        return view('admin.sms.devices', [
            'devices' => SmsDevice::query()->withCount('messages')->with('accounts:id,name,sms_device_id')->orderBy('name')->get(),
            'unlinkedAccounts' => PaymentAccount::query()->whereNull('sms_device_id')->orderBy('name')->pluck('name'),
            'recentSenders' => SmsMessage::query()
                ->where('direction', 'credit')
                ->where('received_at', '>=', now()->subDays(30))
                ->distinct()
                ->orderBy('sender')
                ->pluck('sender'),
            'apkAvailable' => is_file(resource_path(self::APK_PATH)),
            'settings' => $settings->all(),
        ]);
    }

    /**
     * SMS auto-verification: on/off and the match threshold.
     */
    public function saveSettings(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'sms_threshold' => ['required', 'integer', 'min:50', 'max:100'],
            'sms_senders' => ['nullable', 'string', 'max:2000'],
        ]);
        $senders = implode("\n", SmsMessage::trustedSenders((string) ($data['sms_senders'] ?? '')));

        $settings->set([
            'verification.sms_auto_verify' => $request->boolean('sms_auto_verify'),
            'verification.sms_threshold' => $data['sms_threshold'],
            'verification.sms_senders' => $senders,
        ]);

        Audit::log('settings.sms_auto_verify', null, [], [
            'enabled' => $request->boolean('sms_auto_verify'),
            'threshold' => $data['sms_threshold'],
            'senders' => $senders,
        ]);

        return redirect()->route('admin.sms.devices')->with('success', 'SMS auto-verification settings saved.');
    }

    public function storeDevice(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $device = new SmsDevice(['name' => $data['name'], 'is_active' => true]);
        $key = $device->issueKey();
        $device->save();

        Audit::log('sms_device.created', $device, [], ['name' => $device->name]);

        return redirect()->route('admin.sms.devices')
            ->with('new_device_key', $key)
            ->with('new_device_name', $device->name)
            ->with('success', 'Device added. Enter the server URL and this key in the app; the key is shown only once.');
    }

    public function toggleDevice(SmsDevice $device): RedirectResponse
    {
        $device->forceFill(['is_active' => ! $device->is_active])->save();
        Audit::log($device->is_active ? 'sms_device.enabled' : 'sms_device.disabled', $device);

        return back()->with('success', $device->is_active ? 'Device enabled.' : 'Device disabled; it can no longer send SMS.');
    }

    public function rotateDevice(SmsDevice $device): RedirectResponse
    {
        $key = $device->issueKey();
        $device->save();

        Audit::log('sms_device.key_rotated', $device);

        return redirect()->route('admin.sms.devices')
            ->with('new_device_key', $key)
            ->with('new_device_name', $device->name)
            ->with('success', 'New key generated. The old key stopped working; update it in the app.');
    }

    public function downloadApp(): BinaryFileResponse
    {
        $path = resource_path(self::APK_PATH);
        abort_unless(is_file($path), 404, 'The app has not been built yet.');

        Audit::log('sms_device.app_downloaded');

        return response()->download($path, 'pkpay-sms-forwarder.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }
}

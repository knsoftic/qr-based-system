<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffActivity;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $credentials['email'] = strtolower($credentials['email']);

        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            Audit::log('admin.login_failed', null, [], ['email' => $credentials['email']]);
            $known = User::query()->where('email', $credentials['email'])->first();
            StaffActivity::record($request, StaffActivity::LOGIN_FAILED, $known, [
                'email' => mb_substr($credentials['email'], 0, 150),
                'note' => match (true) {
                    $known === null => 'No staff account with this email',
                    ! $known->is_active => 'Account is disabled',
                    default => 'Wrong password',
                },
            ]);

            throw ValidationException::withMessages(['email' => 'These credentials do not match an active admin account.']);
        }

        $request->session()->regenerate();

        $user = $request->user();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        Audit::log('admin.login', $user);
        StaffActivity::record($request, StaffActivity::LOGIN, $user, ['email' => $user->email]);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::log('admin.logout', $request->user());
        if ($request->user()) {
            StaffActivity::record($request, StaffActivity::LOGOUT, $request->user(), ['email' => $request->user()->email]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}

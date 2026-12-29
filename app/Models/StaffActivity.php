<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * One thing a staff member did in the admin panel: signed in / out, failed to
 * sign in, opened a page, took an action, or was blocked. Only the Super Admin
 * can see these. Request bodies are never stored, so no password or secret
 * can end up here.
 */
class StaffActivity extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const KEEP_DAYS = 180;

    public const LOGIN = 'login';

    public const LOGOUT = 'logout';

    public const LOGIN_FAILED = 'login_failed';

    public const PAGE = 'page';

    public const ACTION = 'action';

    public const DENIED = 'denied';

    /** type => label */
    public const TYPES = [
        self::LOGIN => 'Signed in',
        self::LOGOUT => 'Signed out',
        self::LOGIN_FAILED => 'Failed sign-in',
        self::PAGE => 'Opened page',
        self::ACTION => 'Action',
        self::DENIED => 'Blocked (no permission)',
    ];

    protected $fillable = [
        'user_id', 'email', 'type', 'method', 'route', 'path', 'status', 'outcome', 'note', 'ip', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(Request $request, string $type, ?User $user, array $attributes = []): self
    {
        return self::query()->create([
            'user_id' => $user?->id,
            'type' => $type,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, '') ?: null,
        ] + $attributes);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** "admin.accounts.update" -> "Accounts › Save changes", "admin.sms.index" -> "SMS" */
    public function routeLabel(): ?string
    {
        if (! $this->route) {
            return null;
        }

        $verbs = [
            'index' => null, 'show' => 'View', 'create' => 'Add (form)', 'store' => 'Add',
            'edit' => 'Edit (form)', 'update' => 'Save changes', 'destroy' => 'Delete', 'toggle' => 'Turn on / off',
        ];
        $words = ['sms' => 'SMS', 'api' => 'API', 'qr' => 'QR', 'admins' => 'Staff', 'csv' => 'CSV'];

        $parts = explode('.', Str::after($this->route, 'admin.'));
        $labels = [];
        foreach ($parts as $i => $part) {
            if ($i > 0 && $i === count($parts) - 1 && array_key_exists($part, $verbs)) {
                if ($verbs[$part] !== null) {
                    $labels[] = $verbs[$part];
                }

                continue;
            }
            $labels[] = $words[$part] ?? Str::headline($part);
        }

        return implode(' › ', $labels);
    }

    /** A short "Chrome on Windows" style description of the browser. */
    public function device(): ?string
    {
        $ua = (string) $this->user_agent;
        if ($ua === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$browser} on {$os}" : $browser;
    }

    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}

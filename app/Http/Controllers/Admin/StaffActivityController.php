<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Super Admin only: what each staff member did and when (sign-ins with IP and
 * device, pages opened, actions that worked, failed or were blocked). Staff
 * can never see this, not even their own entries.
 */
class StaffActivityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'in:'.implode(',', array_keys(StaffActivity::TYPES))],
            'ip' => ['nullable', 'string', 'max:45'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $activities = StaffActivity::query()
            ->with('user')
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['ip'] ?? null, fn ($q, $ip) => $q->where('ip', 'like', $ip.'%'))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse($to)->endOfDay()))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.staff-activity.index', [
            'activities' => $activities,
            'staff' => User::query()->orderBy('name')->get(['id', 'name', 'role', 'is_active']),
            'team' => $this->team(),
            'types' => StaffActivity::TYPES,
            'keepDays' => StaffActivity::KEEP_DAYS,
        ]);
    }

    /**
     * One row per staff member: last sign-in, last seen, and today's counts.
     *
     * @return list<array{user: User, last_login: ?StaffActivity, last_seen: ?Carbon, today: array<string, int>}>
     */
    private function team(): array
    {
        $users = User::query()->where('role', '!=', User::ROLE_SUPER)->orderBy('name')->get();
        if ($users->isEmpty()) {
            return [];
        }

        $ids = $users->pluck('id');

        $lastLogins = StaffActivity::query()
            ->whereIn('id', StaffActivity::query()
                ->selectRaw('MAX(id)')
                ->whereIn('user_id', $ids)
                ->where('type', StaffActivity::LOGIN)
                ->groupBy('user_id'))
            ->get()
            ->keyBy('user_id');

        $lastSeen = StaffActivity::query()
            ->whereIn('user_id', $ids)
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(created_at) as seen')
            ->pluck('seen', 'user_id');

        $today = StaffActivity::query()
            ->whereIn('user_id', $ids)
            ->where('created_at', '>=', now()->startOfDay())
            ->groupBy('user_id', 'type')
            ->selectRaw('user_id, type, COUNT(*) as total')
            ->get()
            ->groupBy('user_id');

        return $users->map(fn (User $u) => [
            'user' => $u,
            'last_login' => $lastLogins->get($u->id),
            'last_seen' => ($seen = $lastSeen->get($u->id)) ? Carbon::parse($seen) : null,
            'today' => collect($today->get($u->id, []))->pluck('total', 'type')->map(fn ($n) => (int) $n)->all(),
        ])->all();
    }
}

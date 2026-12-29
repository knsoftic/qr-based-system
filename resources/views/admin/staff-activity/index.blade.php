@extends('layouts.admin')

@section('title', 'Staff activity')

@section('content')
    @php($badge = [
        'login' => 'active', 'logout' => 'inactive', 'login_failed' => 'danger',
        'page' => 'info', 'action' => 'success', 'denied' => 'warning',
    ])
    <div class="page-head">
        <div>
            <h1>Staff activity</h1>
            <p>When each staff member signed in or out, from which IP and device, which pages they opened and what they did. Only you (Super Admin) can see this. Kept for {{ $keepDays }} days.</p>
        </div>
    </div>

    @if ($team)
        <div class="card">
            <div class="card-head"><h2>Team today</h2></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Staff</th><th>Last sign-in</th><th>Last seen</th><th class="text-right">Pages</th><th class="text-right">Actions</th><th class="text-right">Blocked / failed</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($team as $row)
                        @php($u = $row['user'])
                        @php($t = $row['today'])
                        <tr>
                            <td>
                                <strong>{{ $u->name }}</strong>
                                <div class="muted">{{ $u->roleLabel() }}@unless ($u->is_active) · Disabled @endunless</div>
                            </td>
                            <td class="nowrap">
                                @if ($row['last_login'])
                                    {{ $row['last_login']->created_at->format('d M, H:i') }}
                                    <div class="muted mono">{{ $row['last_login']->ip }}@if ($row['last_login']->device()) · {{ $row['last_login']->device() }}@endif</div>
                                @else
                                    <span class="muted">Never</span>
                                @endif
                            </td>
                            <td class="nowrap">{{ $row['last_seen']?->diffForHumans() ?? '—' }}</td>
                            <td class="text-right">{{ $t['page'] ?? 0 }}</td>
                            <td class="text-right">{{ $t['action'] ?? 0 }}</td>
                            <td class="text-right">{{ ($t['denied'] ?? 0) + ($t['login_failed'] ?? 0) }}</td>
                            <td class="text-right"><a href="{{ route('admin.staff-activity.index', ['user_id' => $u->id]) }}" class="btn btn--sm">View all</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <form method="GET" class="filters">
                <div class="form-row">
                    <label for="user_id">Staff</label>
                    <select id="user_id" name="user_id">
                        <option value="">Everyone</option>
                        @foreach ($staff as $s)
                            <option value="{{ $s->id }}" @selected((string) request('user_id') === (string) $s->id)>{{ $s->name }} ({{ $s->roleLabel() }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="type">What</label>
                    <select id="type" name="type">
                        <option value="">Everything</option>
                        @foreach ($types as $key => $label)
                            <option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="ip">IP</label>
                    <input id="ip" type="text" name="ip" value="{{ request('ip') }}" placeholder="e.g. 39.45.">
                </div>
                <div class="form-row">
                    <label for="from">From</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}">
                </div>
                <div class="form-row">
                    <label for="to">To</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}">
                </div>
                <button type="submit" class="btn btn--primary">Filter</button>
                <a href="{{ route('admin.staff-activity.index') }}" class="btn">Reset</a>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>Staff</th><th>What</th><th>Page / action</th><th>Result</th><th>IP / device</th></tr></thead>
                <tbody>
                @forelse ($activities as $a)
                    <tr>
                        <td class="nowrap">{{ $a->created_at->format('d M Y, H:i:s') }}</td>
                        <td>
                            @if ($a->user)
                                {{ $a->user->name }}
                                <div class="muted">{{ $a->user->roleLabel() }}</div>
                            @else
                                <span class="muted">{{ $a->email ?? 'Unknown' }}</span>
                            @endif
                        </td>
                        <td><span class="badge badge--{{ $badge[$a->type] ?? 'info' }}">{{ $a->typeLabel() }}</span></td>
                        <td>
                            @if ($a->route)
                                {{ $a->routeLabel() }}
                            @elseif ($a->type === 'login_failed' && $a->email)
                                {{ $a->email }}
                            @else
                                <span class="muted">—</span>
                            @endif
                            @if ($a->path)
                                <div class="muted mono">{{ $a->method }} {{ \Illuminate\Support\Str::limit($a->path, 80) }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($a->outcome === 'ok')
                                <span class="badge badge--success">Done</span>
                            @elseif ($a->outcome === 'failed')
                                <span class="badge badge--danger">Failed</span>
                            @elseif ($a->outcome === 'denied')
                                <span class="badge badge--warning">No permission</span>
                            @elseif ($a->type === 'page')
                                <span class="muted">Viewed</span>
                            @endif
                            @if ($a->note)
                                <div class="muted">{{ $a->note }}</div>
                            @endif
                        </td>
                        <td class="nowrap">
                            <span class="mono">{{ $a->ip ?? '—' }}</span>
                            @if ($a->device())<div class="muted">{{ $a->device() }}</div>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">No staff activity yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $activities->links() }}
    </div>
@endsection

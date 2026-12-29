<?php

namespace App\Http\Middleware;

use App\Models\StaffActivity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Records every admin page a staff member opens and every action they take
 * (with whether it worked, failed or was blocked). Background requests made by
 * a page (JSON polling) are not counted as pages. Request bodies are never
 * stored. A logging failure never breaks the request.
 */
class RecordStaffActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->record($request, $response);
        } catch (Throwable $e) {
            Log::warning('Staff activity not recorded: '.$e->getMessage());
        }

        return $response;
    }

    private function record(Request $request, Response $response): void
    {
        $user = $request->user('web');
        $method = $request->getMethod();

        if (! $user || in_array($method, ['HEAD', 'OPTIONS'], true) || $request->routeIs('admin.logout')) {
            return;
        }

        $status = $response->getStatusCode();

        // The Super Admin reading the activity log is not itself activity.
        if ($request->routeIs('admin.staff-activity.*') && $status !== 403) {
            return;
        }

        $isPage = $method === 'GET';
        if ($isPage && ($request->ajax() || $request->expectsJson())) {
            return;
        }

        $session = $request->hasSession() ? $request->session() : null;
        $errors = $session?->get('errors');
        $hasErrors = $errors instanceof ViewErrorBag && $errors->any();
        $flashError = $session?->get('error');

        [$type, $outcome] = match (true) {
            $status === 403 => [StaffActivity::DENIED, 'denied'],
            $isPage => [StaffActivity::PAGE, $status >= 400 ? 'failed' : null],
            $status >= 400 || $hasErrors || is_string($flashError) => [StaffActivity::ACTION, 'failed'],
            default => [StaffActivity::ACTION, 'ok'],
        };

        $note = match (true) {
            $isPage => null,
            $hasErrors => $errors->first(),
            is_string($flashError) => $flashError,
            is_string($session?->get('success')) => $session->get('success'),
            default => null,
        };

        StaffActivity::record($request, $type, $user, [
            'method' => $method,
            'route' => Str::limit((string) $request->route()?->getName(), 100, '') ?: null,
            'path' => Str::limit($request->getRequestUri(), 250, ''),
            'status' => $status,
            'outcome' => $outcome,
            'note' => $note !== null ? Str::limit((string) $note, 250) : null,
        ]);
    }
}

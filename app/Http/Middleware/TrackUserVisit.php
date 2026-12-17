<?php

namespace App\Http\Middleware;

use App\Models\SiteVisit;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackUserVisit
{
    public const HEARTBEAT_THROTTLE_SECONDS = 60;

    public const VISIT_WINDOW_SECONDS = 1800; // 30 minutes

    public const SESSION_KEY = '_visit_tracker';

    public const CACHE_KEY = 'dashboard:visit_stats';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $this->isExcludedFromPresence($request)) {
            $this->touchOnlineStatus($user);

            if ($this->shouldTrackPageVisit($request)) {
                $this->recordPageVisit($request, $user);
            }
        }

        return $next($request);
    }

    private function isExcludedFromPresence(Request $request): bool
    {
        return $request->is('up', 'logout', 'automation/web-cron', 'storage/*');
    }

    private function shouldTrackPageVisit(Request $request): bool
    {
        if ($request->is('presence/heartbeat')) {
            return true;
        }

        if (! $request->isMethod('GET')) {
            return false;
        }

        if ($request->ajax() || $request->expectsJson() || $request->wantsJson()) {
            return false;
        }

        if ($request->is('api/*', 'automation/*', 'storage/*', 'notifications/*', 'up')) {
            return false;
        }

        return true;
    }

    private function touchOnlineStatus(User $user): void
    {
        $now = now();

        if ($user->last_seen_at !== null && $user->last_seen_at->gt($now->copy()->subSeconds(self::HEARTBEAT_THROTTLE_SECONDS))) {
            return;
        }

        $user->timestamps = false;
        $user->forceFill(['last_seen_at' => $now])->saveQuietly();
        $user->timestamps = true;
    }

    private function recordPageVisit(Request $request, User $user): void
    {
        if (! SiteVisit::ensureTableExists()) {
            return;
        }

        $now = now();
        $todayKey = $now->toDateString();
        $session = $request->hasSession() ? $request->session() : null;
        $sessionId = $session ? $session->getId() : '';
        $tracker = $session?->get(self::SESSION_KEY);

        try {
            if (
                is_array($tracker)
                && (int) ($tracker['user_id'] ?? 0) === (int) $user->id
                && ($tracker['date'] ?? null) === $todayKey
                && isset($tracker['id'], $tracker['touched_at'])
            ) {
                $elapsed = $now->timestamp - (int) $tracker['touched_at'];

                if ($elapsed >= 0 && $elapsed < self::HEARTBEAT_THROTTLE_SECONDS) {
                    return;
                }

                if ($elapsed >= 0 && $elapsed <= self::VISIT_WINDOW_SECONDS) {
                    $updated = SiteVisit::whereKey((int) $tracker['id'])
                        ->update(['last_activity_at' => $now]);

                    if ($updated > 0) {
                        $session?->put(self::SESSION_KEY, [
                            'id' => (int) $tracker['id'],
                            'user_id' => (int) $user->id,
                            'date' => $todayKey,
                            'touched_at' => $now->timestamp,
                        ]);

                        return;
                    }
                }
            }

            $existing = SiteVisit::query()
                ->where('user_id', $user->id)
                ->where('session_id', $sessionId)
                ->where('visited_at', '>=', $now->copy()->startOfDay())
                ->where('last_activity_at', '>=', $now->copy()->subSeconds(self::VISIT_WINDOW_SECONDS))
                ->latest('last_activity_at')
                ->first();

            if ($existing) {
                $existing->forceFill(['last_activity_at' => $now])->saveQuietly();
                $visitId = $existing->id;
            } else {
                $visit = SiteVisit::create([
                    'user_id' => $user->id,
                    'session_id' => Str::limit($sessionId !== '' ? $sessionId : ('user-'.$user->id), 128, ''),
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                    'path' => Str::limit('/'.ltrim($request->path(), '/'), 255, ''),
                    'visited_at' => $now,
                    'last_activity_at' => $now,
                ]);
                $visitId = $visit->id;
                Cache::forget(self::CACHE_KEY);
            }

            $session?->put(self::SESSION_KEY, [
                'id' => $visitId,
                'user_id' => (int) $user->id,
                'date' => $todayKey,
                'touched_at' => $now->timestamp,
            ]);
        } catch (\Throwable) {
            // Avoid interrupting requests if migration has not been executed yet.
        }
    }
}

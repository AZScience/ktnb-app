<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class VisitStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithEmployee(array $userAttributes = []): User
    {
        $user = User::factory()->create($userAttributes);

        Employee::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'employee_id' => 'EMP-'.Str::upper(Str::random(6)),
            'name' => $user->name,
            'email' => $user->email,
        ]);

        return $user;
    }

    public function test_non_dashboard_pages_update_last_seen_and_record_single_session_visit(): void
    {
        $user = $this->createUserWithEmployee(['last_seen_at' => null]);

        $this->actingAs($user)->get('/profile')->assertOk();

        $user->refresh();
        $this->assertNotNull($user->last_seen_at);
        $this->assertSame(1, SiteVisit::count());

        // Navigating again within 30 minutes should reuse the same visit session
        $this->travel(10)->minutes();
        $this->actingAs($user)->get('/profile')->assertOk();

        $this->assertSame(1, SiteVisit::count());

        // Returning after 31 minutes starts a new visit session
        $this->travel(31)->minutes();
        $this->actingAs($user)->get('/profile')->assertOk();

        $this->assertSame(2, SiteVisit::count());
    }

    public function test_ajax_and_json_requests_do_not_create_page_visits(): void
    {
        $user = $this->createUserWithEmployee(['last_seen_at' => null]);

        $this->actingAs($user)
            ->getJson('/profile')
            ->assertOk();

        $user->refresh();
        $this->assertNotNull($user->last_seen_at);
        $this->assertSame(0, SiteVisit::count());
    }

    public function test_logout_clears_last_seen_at_immediately(): void
    {
        $user = $this->createUserWithEmployee(['last_seen_at' => now()]);

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/');

        $user->refresh();
        $this->assertNull($user->last_seen_at);
    }

    public function test_dashboard_visit_stats_use_site_visits_and_active_users_not_activity_logs(): void
    {
        // Pin time to a Wednesday in mid-month so today/week/month boundaries are distinct
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, config('app.timezone')));

        $viewer = $this->createUserWithEmployee(['last_seen_at' => null]);
        $otherOnline = $this->createUserWithEmployee(['last_seen_at' => now()->subMinutes(2)]);
        $offlineUser = $this->createUserWithEmployee(['last_seen_at' => now()->subMinutes(10)]);

        // Noise in activity_logs should NOT affect visit stats
        for ($i = 0; $i < 15; $i++) {
            ActivityLog::create([
                'id' => (string) Str::uuid(),
                'logged_at' => now(),
                'user_id' => $viewer->id,
                'user_email' => $viewer->email,
                'action' => 'UPDATE',
                'target_type' => 'DailySchedule',
            ]);
        }

        // Seed visits across today, earlier this week, earlier this month, and last month
        SiteVisit::create([
            'user_id' => $otherOnline->id,
            'session_id' => 'sess-today',
            'visited_at' => now()->subHour(),
            'last_activity_at' => now()->subMinutes(2),
        ]);
        SiteVisit::create([
            'user_id' => $offlineUser->id,
            'session_id' => 'sess-this-week',
            'visited_at' => now()->subDays(2), // Monday of same week
            'last_activity_at' => now()->subDays(2),
        ]);
        SiteVisit::create([
            'user_id' => $offlineUser->id,
            'session_id' => 'sess-this-month',
            'visited_at' => now()->startOfMonth()->addDay(), // Earlier in December, previous week
            'last_activity_at' => now()->startOfMonth()->addDay(),
        ]);
        SiteVisit::create([
            'user_id' => $offlineUser->id,
            'session_id' => 'sess-last-month',
            'visited_at' => now()->subMonth(),
            'last_activity_at' => now()->subMonth(),
        ]);

        $response = $this->actingAs($viewer)->get('/dashboard');
        $response->assertOk();

        $visitStats = $response->viewData('visitStats');

        // Online: viewer (just touched) + otherOnline = 2 (offlineUser is 10m ago)
        $this->assertSame(2, $visitStats['online']);
        // Today: viewer's new visit + sess-today = 2
        $this->assertSame(2, $visitStats['today']);
        // Weekly: today (2) + sess-this-week (1) = 3
        $this->assertSame(3, $visitStats['weekly']);
        // Monthly: weekly (3) + sess-this-month (1) = 4 (excludes sess-last-month)
        $this->assertSame(4, $visitStats['monthly']);

        $onlineUsers = $response->viewData('onlineUsers');
        $this->assertCount(2, $onlineUsers);
        $this->assertTrue($onlineUsers->contains('id', $viewer->id));
        $this->assertTrue($onlineUsers->contains('id', $otherOnline->id));
        $this->assertFalse($onlineUsers->contains('id', $offlineUser->id));
        $response->assertSee($otherOnline->name);

        Carbon::setTestNow();
    }
}

<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SiteVisit extends Model
{
    public $timestamps = false;

    private static bool $tableEnsured = false;

    protected $fillable = [
        'user_id',
        'session_id',
        'ip_address',
        'user_agent',
        'path',
        'visited_at',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Đảm bảo bảng site_visits đã tồn tại trên hosting (trường hợp chưa chạy artisan migrate)
     * và backfill lượt truy cập tháng hiện tại từ activity_logs.
     */
    public static function ensureTableExists(): bool
    {
        if (self::$tableEnsured) {
            return true;
        }

        if (Cache::get('site_visits:table_ready') === true) {
            self::$tableEnsured = true;

            return true;
        }

        try {
            if (! Schema::hasTable('site_visits')) {
                Schema::create('site_visits', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->nullable()->index();
                    $table->string('session_id', 128)->index();
                    $table->string('ip_address', 45)->nullable();
                    $table->string('user_agent', 500)->nullable();
                    $table->string('path', 255)->nullable();
                    $table->timestamp('visited_at')->index();
                    $table->timestamp('last_activity_at')->index();

                    $table->index(['user_id', 'last_activity_at']);
                    $table->index(['session_id', 'last_activity_at']);
                });

                self::backfillCurrentMonthFromActivityLogs();

                // Đánh dấu migration đã chạy để không xung đột nếu sau này chạy artisan migrate
                if (Schema::hasTable('migrations')) {
                    $migrationName = '2026_12_16_160000_create_site_visits_table';
                    $exists = DB::table('migrations')->where('migration', $migrationName)->exists();
                    if (! $exists) {
                        $nextBatch = ((int) DB::table('migrations')->max('batch')) + 1;
                        DB::table('migrations')->insert([
                            'migration' => $migrationName,
                            'batch' => max(1, $nextBatch),
                        ]);
                    }
                }

                Cache::forget('dashboard:visit_stats');
            }

            self::$tableEnsured = true;
            Cache::put('site_visits:table_ready', true, 3600);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function backfillCurrentMonthFromActivityLogs(): void
    {
        if (! Schema::hasTable('activity_logs') || ! Schema::hasTable('users')) {
            return;
        }

        $validUserIds = DB::table('users')->pluck('id')->map(fn ($id) => (int) $id)->flip();
        if ($validUserIds->isEmpty()) {
            return;
        }

        $startOfMonth = now()->startOfMonth();

        $logs = DB::table('activity_logs')
            ->select(['user_id', 'logged_at', 'ip_address'])
            ->whereNotNull('user_id')
            ->whereNotNull('logged_at')
            ->where('logged_at', '>=', $startOfMonth)
            ->orderBy('user_id')
            ->orderBy('logged_at')
            ->get();

        $rows = [];
        $activeByUser = [];

        foreach ($logs as $log) {
            if (! is_numeric($log->user_id)) {
                continue;
            }
            $userId = (int) $log->user_id;
            if (! $validUserIds->has($userId)) {
                continue;
            }

            try {
                $loggedAt = Carbon::parse($log->logged_at);
            } catch (\Throwable) {
                continue;
            }

            $dateKey = $loggedAt->toDateString();
            $current = $activeByUser[$userId] ?? null;

            if (
                $current !== null
                && $current['date'] === $dateKey
                && $current['last_at']->diffInMinutes($loggedAt) <= 30
            ) {
                $activeByUser[$userId]['last_at'] = $loggedAt;
                $rows[$current['index']]['last_activity_at'] = $loggedAt->toDateTimeString();

                continue;
            }

            $index = count($rows);
            $rows[] = [
                'user_id' => $userId,
                'session_id' => 'backfill-'.$userId.'-'.$loggedAt->timestamp,
                'ip_address' => $log->ip_address ? substr((string) $log->ip_address, 0, 45) : null,
                'user_agent' => null,
                'path' => null,
                'visited_at' => $loggedAt->toDateTimeString(),
                'last_activity_at' => $loggedAt->toDateTimeString(),
            ];
            $activeByUser[$userId] = [
                'date' => $dateKey,
                'last_at' => $loggedAt,
                'index' => $index,
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('site_visits')->insert($chunk);
        }
    }
}

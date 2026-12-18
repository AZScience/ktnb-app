<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ScheduleReminder extends Model
{
    private static bool $tableEnsured = false;

    protected $fillable = [
        'user_id',
        'schedule_id',
        'module',
        'schedule_date',
        'room',
        'class_name',
        'lecturer',
        'period',
        'content',
        'remind_at',
        'status',
        'notify_type',
        'lead_minutes',
        'repeat_enabled',
        'repeat_interval_minutes',
        'notified_at',
    ];

    protected function casts(): array
    {
        return [
            'remind_at' => 'datetime',
            'notified_at' => 'datetime',
            'lead_minutes' => 'integer',
            'repeat_enabled' => 'boolean',
            'repeat_interval_minutes' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DailySchedule::class, 'schedule_id', 'id');
    }

    /**
     * Đảm bảo bảng schedule_reminders đã tồn tại trên hosting (trường hợp chưa chạy artisan migrate).
     */
    public static function ensureTableExists(): bool
    {
        if (self::$tableEnsured) {
            return true;
        }

        if (Cache::get('schedule_reminders:table_ready_v3') === true) {
            self::$tableEnsured = true;

            return true;
        }

        try {
            if (! Schema::hasTable('schedule_reminders')) {
                Schema::create('schedule_reminders', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->index();
                    $table->string('schedule_id', 64)->index();
                    $table->string('module', 32)->default('in-person');
                    $table->string('schedule_date', 20)->nullable();
                    $table->string('room', 100)->nullable();
                    $table->string('class_name', 150)->nullable();
                    $table->string('lecturer', 150)->nullable();
                    $table->string('period', 50)->nullable();
                    $table->string('content', 500)->nullable();
                    $table->timestamp('remind_at')->index();
                    $table->string('status', 20)->default('pending')->index();
                    $table->string('notify_type', 20)->default('both');
                    $table->unsignedSmallInteger('lead_minutes')->default(5);
                    $table->boolean('repeat_enabled')->default(true);
                    $table->unsignedSmallInteger('repeat_interval_minutes')->default(5);
                    $table->timestamp('notified_at')->nullable();
                    $table->timestamps();

                    $table->unique(['user_id', 'schedule_id']);
                    $table->index(['user_id', 'status', 'remind_at']);
                });

                if (Schema::hasTable('migrations')) {
                    $migrationName = '2026_12_18_103500_create_schedule_reminders_table';
                    $exists = DB::table('migrations')->where('migration', $migrationName)->exists();
                    if (! $exists) {
                        $nextBatch = ((int) DB::table('migrations')->max('batch')) + 1;
                        DB::table('migrations')->insert([
                            'migration' => $migrationName,
                            'batch' => max(1, $nextBatch),
                        ]);
                    }
                }
            } else {
                if (! Schema::hasColumn('schedule_reminders', 'notify_type')) {
                    Schema::table('schedule_reminders', function (Blueprint $table) {
                        $table->string('notify_type', 20)->default('both')->after('status');
                    });
                }
                if (! Schema::hasColumn('schedule_reminders', 'lead_minutes')) {
                    Schema::table('schedule_reminders', function (Blueprint $table) {
                        $table->unsignedSmallInteger('lead_minutes')->default(5)->after('notify_type');
                    });
                }
                if (! Schema::hasColumn('schedule_reminders', 'repeat_enabled')) {
                    Schema::table('schedule_reminders', function (Blueprint $table) {
                        $table->boolean('repeat_enabled')->default(true)->after('lead_minutes');
                    });
                }
                if (! Schema::hasColumn('schedule_reminders', 'repeat_interval_minutes')) {
                    Schema::table('schedule_reminders', function (Blueprint $table) {
                        $table->unsignedSmallInteger('repeat_interval_minutes')->default(5)->after('repeat_enabled');
                    });
                }
            }

            self::$tableEnsured = true;
            Cache::put('schedule_reminders:table_ready_v3', true, 3600);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function isScheduleRecorded(?DailySchedule $schedule): bool
    {
        if (! $schedule) {
            return true;
        }

        return trim((string) ($schedule->recognition_date ?? '')) !== ''
            || trim((string) ($schedule->employee ?? '')) !== ''
            || trim((string) ($schedule->incident ?? '')) !== ''
            || trim((string) ($schedule->incident_detail ?? '')) !== ''
            || $schedule->attending_students !== null;
    }

    public static function markCompletedForSchedule(string $scheduleId, ?int $userId = null): void
    {
        if (! self::ensureTableExists()) {
            return;
        }

        $query = self::query()
            ->where('schedule_id', $scheduleId)
            ->where('status', 'pending');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $query->update(['status' => 'completed', 'updated_at' => now()]);
    }

    public function targetUrl(): string
    {
        $validModules = ['online', 'in-person', 'exams', 'external-practice', 'homeroom'];
        $module = in_array($this->module, $validModules, true) ? $this->module : 'in-person';

        $params = array_filter([
            'date' => $this->schedule_date,
            'open_schedule' => $this->schedule_id,
        ], fn ($v) => $v !== null && $v !== '');

        return route("monitoring.{$module}.index", $params);
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'schedule_id' => $this->schedule_id,
            'module' => $this->module,
            'module_title' => DailySchedule::moduleTitle($this->module),
            'schedule_date' => $this->schedule_date,
            'room' => $this->room,
            'class_name' => $this->class_name,
            'lecturer' => $this->lecturer,
            'period' => $this->period,
            'content' => $this->content,
            'remind_at' => $this->remind_at?->toIso8601String(),
            'remind_at_hm' => $this->remind_at?->format('H:i'),
            'remind_at_display' => $this->remind_at?->format('H:i d/m/Y'),
            'status' => $this->status,
            'notify_type' => $this->notify_type ?: 'both',
            'lead_minutes' => $this->lead_minutes !== null ? (int) $this->lead_minutes : 5,
            'repeat_enabled' => $this->repeat_enabled !== null ? (bool) $this->repeat_enabled : true,
            'repeat_interval_minutes' => max(1, (int) ($this->repeat_interval_minutes ?: 5)),
            'is_due' => $this->remind_at ? $this->remind_at->lte(now()) : false,
            'target_url' => $this->targetUrl(),
        ];
    }
}

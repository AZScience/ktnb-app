<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_id', 128)->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('path', 255)->nullable();
            $table->timestamp('visited_at')->index();
            $table->timestamp('last_activity_at')->index();

            $table->index(['user_id', 'last_activity_at']);
            $table->index(['session_id', 'last_activity_at']);
        });

        $this->backfillCurrentMonthFromActivityLogs();
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }

    private function backfillCurrentMonthFromActivityLogs(): void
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
            } catch (Throwable) {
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
};

<?php

namespace App\Http\Controllers;

use App\Models\DailySchedule;
use App\Models\ScheduleReminder;
use App\Services\SystemParameterService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleReminderController extends Controller
{
    public function __construct(
        private SystemParameterService $parameters,
    ) {}

    /**
     * Danh sách nhắc nhở đang chờ (pending) của người dùng hiện tại.
     */
    public function index(Request $request): JsonResponse
    {
        if (! ScheduleReminder::ensureTableExists()) {
            return response()->json(['reminders' => [], 'bySchedule' => (object) []]);
        }

        $userId = $request->user()?->id;
        if (! $userId) {
            return response()->json(['reminders' => [], 'bySchedule' => (object) []]);
        }

        $query = ScheduleReminder::query()
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->orderBy('remind_at');

        $module = trim((string) $request->query('module', ''));
        if ($module !== '') {
            $query->where('module', $module);
        }

        $reminders = $query->get();
        $active = $this->pruneRecordedReminders($reminders);

        $bySchedule = [];
        foreach ($active as $rem) {
            $bySchedule[$rem->schedule_id] = $rem->toApiArray();
        }

        return response()->json([
            'reminders' => $active->map(fn (ScheduleReminder $r) => $r->toApiArray())->values(),
            'bySchedule' => $bySchedule === [] ? (object) [] : $bySchedule,
        ]);
    }

    /**
     * Danh sách nhắc nhở ĐÃ ĐẾN GIỜ (remind_at <= now) của người dùng hiện tại.
     */
    public function due(Request $request): JsonResponse
    {
        if (! ScheduleReminder::ensureTableExists()) {
            return response()->json(['reminders' => [], 'server_now' => now()->toIso8601String()]);
        }

        $userId = $request->user()?->id;
        if (! $userId) {
            return response()->json(['reminders' => [], 'server_now' => now()->toIso8601String()]);
        }

        $reminders = ScheduleReminder::query()
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->where('remind_at', '<=', now())
            ->orderBy('remind_at')
            ->limit(20)
            ->get();

        $active = $this->pruneRecordedReminders($reminders);

        return response()->json([
            'reminders' => $active->map(fn (ScheduleReminder $r) => $r->toApiArray())->values(),
            'server_now' => now()->toIso8601String(),
        ]);
    }

    /**
     * Tạo hoặc cập nhật nhắc nhở kiểm tra sau cho 1 lớp học.
     */
    public function store(Request $request): JsonResponse
    {
        if (! ScheduleReminder::ensureTableExists()) {
            return response()->json(['success' => false, 'message' => 'Không thể khởi tạo bảng nhắc nhở.'], 500);
        }

        $data = $request->validate([
            'schedule_id' => 'required|string|max:64',
            'module' => 'required|string|in:online,in-person,exams,external-practice,homeroom',
            'mode' => 'nullable|string|in:period_start,offset_minutes,custom,keep_time',
            'offset_minutes' => 'nullable|integer|min:1|max:720',
            'custom_time' => ['nullable', 'string', 'regex:/^\d{1,2}:\d{2}$/'],
            'remind_at' => 'nullable|string|max:40',
            'notify_type' => 'nullable|string|in:both,popup,header',
            'lead_minutes' => 'nullable|integer|min:0|max:120',
            'repeat_enabled' => 'nullable|boolean',
            'repeat_interval_minutes' => 'nullable|integer|min:1|max:120',
        ]);

        $schedule = DailySchedule::query()->find($data['schedule_id']);
        if (! $schedule) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy lịch học tương ứng.'], 404);
        }

        $existing = ScheduleReminder::query()
            ->where('user_id', $request->user()->id)
            ->where('schedule_id', $schedule->id)
            ->first();

        $mode = $data['mode'] ?? 'period_start';
        $leadMinutes = array_key_exists('lead_minutes', $data) && $data['lead_minutes'] !== null
            ? (int) $data['lead_minutes']
            : ($existing?->lead_minutes !== null ? (int) $existing->lead_minutes : 5);
        $repeatEnabled = array_key_exists('repeat_enabled', $data) && $data['repeat_enabled'] !== null
            ? (bool) $data['repeat_enabled']
            : ($existing?->repeat_enabled !== null ? (bool) $existing->repeat_enabled : true);
        $repeatInterval = array_key_exists('repeat_interval_minutes', $data) && $data['repeat_interval_minutes'] !== null
            ? max(1, (int) $data['repeat_interval_minutes'])
            : max(1, (int) ($existing?->repeat_interval_minutes ?: 5));

        $data['lead_minutes'] = $leadMinutes;
        $remindAt = ($mode === 'keep_time' && $existing?->remind_at)
            ? $existing->remind_at->copy()
            : $this->resolveRemindAt($schedule, $mode, $data);
        $notifyType = $data['notify_type'] ?? ($existing?->notify_type ?: 'both');

        $lecturer = trim((string) ($schedule->lecturer ?? ''));
        if ($lecturer === '') {
            $proctors = array_values(array_filter([
                trim((string) ($schedule->proctor1 ?? '')),
                trim((string) ($schedule->proctor2 ?? '')),
                trim((string) ($schedule->proctor3 ?? '')),
            ], fn ($v) => $v !== ''));
            $lecturer = implode(' - ', $proctors);
        }

        $reminder = ScheduleReminder::query()->updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'schedule_id' => $schedule->id,
            ],
            [
                'module' => $data['module'],
                'schedule_date' => $schedule->date,
                'room' => $schedule->room,
                'class_name' => $schedule->class,
                'lecturer' => mb_substr($lecturer, 0, 150),
                'period' => $schedule->period,
                'content' => mb_substr(trim((string) ($schedule->content ?? '')), 0, 500),
                'remind_at' => $remindAt,
                'status' => 'pending',
                'notify_type' => $notifyType,
                'lead_minutes' => $leadMinutes,
                'repeat_enabled' => $repeatEnabled,
                'repeat_interval_minutes' => $repeatInterval,
                'notified_at' => null,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Đã đặt nhắc kiểm tra lúc '.$reminder->remind_at->format('H:i d/m/Y').'.',
            'reminder' => $reminder->toApiArray(),
        ]);
    }

    /**
     * Hoãn nhắc nhở thêm X phút (mặc định 10 phút).
     */
    public function snooze(Request $request, int $id): JsonResponse
    {
        if (! ScheduleReminder::ensureTableExists()) {
            return response()->json(['success' => false], 500);
        }

        $reminder = ScheduleReminder::query()
            ->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $reminder) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy nhắc nhở.'], 404);
        }

        $data = $request->validate([
            'minutes' => 'nullable|integer|min:1|max:240',
        ]);
        $minutes = (int) ($data['minutes'] ?? 10);

        $reminder->update([
            'remind_at' => now()->addMinutes($minutes),
            'status' => 'pending',
            'notified_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Sẽ nhắc lại sau {$minutes} phút (".$reminder->remind_at->format('H:i').').',
            'reminder' => $reminder->fresh()->toApiArray(),
        ]);
    }

    /**
     * Tắt / xóa nhắc nhở (hỗ trợ truyền reminder id hoặc schedule_id).
     */
    public function destroy(Request $request, string $identifier): JsonResponse
    {
        if (! ScheduleReminder::ensureTableExists()) {
            return response()->json(['success' => true]);
        }

        $userId = $request->user()->id;

        $query = ScheduleReminder::query()->where('user_id', $userId);
        if (ctype_digit($identifier)) {
            $query->where(function ($q) use ($identifier) {
                $q->where('id', (int) $identifier)
                    ->orWhere('schedule_id', $identifier);
            });
        } else {
            $query->where('schedule_id', $identifier);
        }

        $query->delete();

        return response()->json([
            'success' => true,
            'message' => 'Đã tắt nhắc nhở.',
        ]);
    }

    /**
     * Tự động đóng những nhắc nhở mà lớp học tương ứng đã được ghi nhận hoặc đã bị xóa.
     *
     * @param  \Illuminate\Support\Collection<int, ScheduleReminder>  $reminders
     * @return \Illuminate\Support\Collection<int, ScheduleReminder>
     */
    private function pruneRecordedReminders($reminders)
    {
        if ($reminders->isEmpty()) {
            return $reminders;
        }

        $scheduleIds = $reminders->pluck('schedule_id')->unique()->values();
        $schedules = DailySchedule::query()
            ->select(['id', 'recognition_date', 'employee', 'incident', 'incident_detail', 'attending_students'])
            ->whereIn('id', $scheduleIds)
            ->get()
            ->keyBy('id');

        $completedIds = [];
        $active = collect();

        foreach ($reminders as $reminder) {
            $schedule = $schedules->get($reminder->schedule_id);
            if (! $schedule) {
                $completedIds[] = $reminder->id;
            } else {
                $active->push($reminder);
            }
        }

        if ($completedIds !== []) {
            ScheduleReminder::query()
                ->whereIn('id', $completedIds)
                ->update(['status' => 'completed', 'updated_at' => now()]);
        }

        return $active;
    }

    private function resolveRemindAt(DailySchedule $schedule, string $mode, array $data): Carbon
    {
        $tz = config('app.timezone', 'Asia/Ho_Chi_Minh');
        $now = Carbon::now($tz);

        if ($mode === 'offset_minutes') {
            $minutes = max(1, min(720, (int) ($data['offset_minutes'] ?? 15)));

            return $now->copy()->addMinutes($minutes);
        }

        $scheduleDate = $this->parseScheduleDate($schedule->date, $tz) ?? $now->copy()->startOfDay();

        if ($mode === 'custom' && ! empty($data['custom_time'])) {
            [$h, $m] = array_map('intval', explode(':', $data['custom_time']));
            $h = max(0, min(23, $h));
            $m = max(0, min(59, $m));

            return $scheduleDate->copy()->setTime($h, $m, 0);
        }

        if (! empty($data['remind_at'])) {
            try {
                return Carbon::parse($data['remind_at'], $tz);
            } catch (\Throwable) {
                // fallback below
            }
        }

        // Mặc định: giờ bắt đầu của tiết đầu tiên trừ đi số phút báo trước (mặc định 5 phút)
        $firstPeriod = $this->extractFirstPeriod($schedule->period);
        $table = $this->parameters->getPeriodTimeTable();
        $startHm = ($firstPeriod !== null && isset($table[(string) $firstPeriod]['start']))
            ? (string) $table[(string) $firstPeriod]['start']
            : null;
        $leadMinutes = max(0, min(120, (int) ($data['lead_minutes'] ?? 5)));

        if ($startHm && preg_match('/^(\d{1,2}):(\d{2})$/', $startHm, $m)) {
            $periodStart = $scheduleDate->copy()->setTime((int) $m[1], (int) $m[2], 0);
            $candidate = $periodStart->copy()->subMinutes($leadMinutes);
            if ($candidate->greaterThan($now)) {
                return $candidate;
            }
            if ($periodStart->greaterThan($now)) {
                // Đang nằm trong khoảng trước giờ học (ví dụ còn 3 phút nữa vào tiết) -> nhắc ngay đúng giờ vào tiết hoặc sau 1 phút
                return $periodStart;
            }

            // Nếu đã qua giờ bắt đầu tiết học, nhắc lại sau 15 phút để tránh bật ngay lập tức khi đang mở form
            return $now->copy()->addMinutes(15);
        }

        return $now->copy()->addMinutes(15);
    }

    private function parseScheduleDate(?string $dateStr, string $tz): ?Carbon
    {
        $raw = trim((string) $dateStr);
        if ($raw === '') {
            return null;
        }

        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $raw, $tz)->startOfDay();
            } catch (\Throwable) {
                // continue
            }
        }

        return null;
    }

    private function extractFirstPeriod(?string $periodStr): ?int
    {
        if (! $periodStr) {
            return null;
        }

        if (preg_match('/\d+/', $periodStr, $m)) {
            $num = (int) $m[0];
            if ($num >= 1 && $num <= 17) {
                return $num;
            }
        }

        return null;
    }
}

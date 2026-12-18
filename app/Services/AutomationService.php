<?php

namespace App\Services;

use App\Http\Controllers\MonitoringScheduleController;
use App\Models\DailySchedule;
use App\Models\ExternalCheckin;
use App\Models\Message;
use App\Models\OnlineCheckin;
use App\Models\Petition;
use App\Models\ServiceRequest;
use App\Models\StudentViolation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use ZipArchive;

class AutomationService
{
    private const STATUS_FILE = 'automation_status.json';

    private const BACKUP_TABLES = [
        'users', 'roles', 'positions', 'departments', 'employees', 'lecturers', 'students',
        'building_blocks', 'classrooms', 'gifts', 'recognitions', 'incident_categories',
        'document_types', 'document_records', 'daily_schedules', 'student_violations',
        'service_requests', 'petitions', 'asset_receptions', 'online_checkins',
        'external_checkins', 'messages', 'polls', 'exams', 'discussion_sections',
        'shift_feedbacks', 'system_parameters', 'activity_logs', 'user_settings',
    ];

    public function __construct(
        private SystemParameterService $parameters,
        private SvtxLmsService $svtx,
        private DailyReportService $dailyReport,
        private GoogleSheetService $googleSheet,
        private SystemSmtpMailerService $smtp,
        private ParameterVerificationService $verification,
        private OnlineCheckinReviewService $onlineReview,
        private ExternalCheckinReviewService $externalReview,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public function taskCatalog(): array
    {
        return [
            'meet_links' => [
                'group' => 'monitoring',
                'label' => 'Lấy link Google Meet hàng loạt',
                'description' => 'Tự động tìm link Google Meet từ 3 nguồn (SVTX cho lớp TX; Email & LCMS Moodle cho các lớp còn lại) cho các lớp Online & Sinh hoạt chưa có link trong ngày.',
                'enabled_key' => 'autoMeetEnabled',
                'schedule_key' => 'autoMeetTime',
            ],
            'svtx_audit' => [
                'group' => 'monitoring',
                'label' => 'Đồng bộ chấm công SVTX (lớp TX)',
                'description' => 'Tự động lấy kết quả chấm công (Đạt / Chi tiết thiếu sót) từ svtx.ntt.edu.vn cho các lớp chứa mã TX trong ngày.',
                'enabled_key' => 'autoSvtxEnabled',
                'schedule_key' => 'autoSvtxTimes',
            ],
            'checkin_alerts' => [
                'group' => 'monitoring',
                'label' => 'Đối soát & cảnh báo Check-in bất thường',
                'description' => 'Phát hiện buổi học Online / Thực hành ngoài quá giờ chưa check-in, sai GPS hoặc cảnh báo khuôn mặt.',
                'enabled_key' => 'autoCheckinAlertEnabled',
                'schedule_key' => 'autoCheckinDelayMinutes',
            ],
            'daily_report' => [
                'group' => 'reports',
                'label' => 'Tổng hợp & gửi Báo cáo ngày',
                'description' => 'Tự động tổng hợp số liệu giám sát trong ngày và gửi qua Email / Tin nhắn nội bộ.',
                'enabled_key' => 'autoDailyReportEnabled',
                'schedule_key' => 'autoDailyReportTime',
            ],
            'sheet_sync' => [
                'group' => 'reports',
                'label' => 'Đẩy dữ liệu báo cáo lên Google Sheet',
                'description' => 'Tự động đồng bộ các dòng ghi nhận phát sinh trong ngày lên Google Sheet đã cấu hình.',
                'enabled_key' => 'autoSheetSyncEnabled',
                'schedule_key' => 'autoSheetSyncTime',
            ],
            'shift_reminder' => [
                'group' => 'alerts',
                'label' => 'Nhắc lớp chưa ghi nhận trước hết ca',
                'description' => 'Thống kê các lớp còn sót chưa ghi nhận trong ngày và gửi nhắc việc trước khi kết thúc ca.',
                'enabled_key' => 'autoShiftRemindEnabled',
                'schedule_key' => 'autoShiftRemindTimes',
            ],
            'overdue_alerts' => [
                'group' => 'alerts',
                'label' => 'Cảnh báo quá hạn Yêu cầu & Kiến nghị',
                'description' => 'Quét Yêu cầu dịch vụ và Đơn kiến nghị chưa hoàn tất quá số ngày quy định để nhắc xử lý.',
                'enabled_key' => 'autoOverdueAlertEnabled',
                'schedule_key' => 'autoOverdueAlertTime',
            ],
            'repeat_alerts' => [
                'group' => 'alerts',
                'label' => 'Cảnh báo tái phạm & sự cố lặp lại',
                'description' => 'Phát hiện sinh viên vi phạm nhiều lần hoặc giảng viên/lớp phát sinh sự cố lặp lại trong tháng.',
                'enabled_key' => 'autoRepeatAlertEnabled',
                'schedule_key' => 'autoRepeatAlertTime',
            ],
            'nightly_backup' => [
                'group' => 'maintenance',
                'label' => 'Sao lưu CSDL tự động & dọn bản cũ',
                'description' => 'Tạo file sao lưu cơ sở dữ liệu định kỳ và tự xóa các bản sao lưu tự động cũ hơn số ngày giữ.',
                'enabled_key' => 'autoBackupEnabled',
                'schedule_key' => 'autoBackupTime',
            ],
            'health_check' => [
                'group' => 'maintenance',
                'label' => 'Kiểm tra sức khỏe kết nối hệ thống',
                'description' => 'Kiểm tra kết nối SMTP, Google Sheet, SVTX, AI; chỉ gửi cảnh báo cho Admin khi có lỗi.',
                'enabled_key' => 'autoHealthCheckEnabled',
                'schedule_key' => 'autoHealthCheckTime',
            ],
            'cleanup' => [
                'group' => 'maintenance',
                'label' => 'Dọn file tạm & nhật ký hoạt động cũ',
                'description' => 'Xóa file tạm import cũ và dọn nhật ký hoạt động vượt quá số ngày lưu trữ cấu hình.',
                'enabled_key' => 'autoCleanupEnabled',
                'schedule_key' => 'autoCleanupTime',
            ],
        ];
    }

    public function ensureCronToken(): string
    {
        $token = trim((string) $this->parameters->get('autoCronToken', ''));
        if ($token !== '') {
            return $token;
        }

        return $this->regenerateCronToken();
    }

    public function regenerateCronToken(): string
    {
        $token = 'ktnb_auto_'.Str::random(32);
        $this->parameters->updateMany(['autoCronToken' => $token]);

        return $token;
    }

    /** @return array<string, array<string, mixed>> */
    public function getStatuses(): array
    {
        $path = Storage::disk('local')->path(self::STATUS_FILE);
        if (! File::isFile($path)) {
            return [];
        }

        $decoded = json_decode((string) File::get($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function recordStatus(string $taskKey, bool $ok, string $summary, float $durationSec, array $meta = []): void
    {
        $statuses = $this->getStatuses();
        $statuses[$taskKey] = [
            'ok' => $ok,
            'summary' => $summary,
            'ran_at' => now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s'),
            'ran_at_iso' => now('Asia/Ho_Chi_Minh')->toIso8601String(),
            'duration_sec' => round($durationSec, 2),
            'meta' => $meta,
        ];

        $path = Storage::disk('local')->path(self::STATUS_FILE);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Chạy toàn bộ tác vụ đến lịch (gọi từ Laravel Scheduler hoặc Cron URL mỗi 1-5 phút).
     *
     * @return array<string, mixed>
     */
    public function runDueTasks(bool $ignoreMaster = false): array
    {
        $params = $this->parameters->all(false);
        if (! $ignoreMaster && ($params['autoMasterEnabled'] ?? '0') !== '1') {
            return [
                'ok' => true,
                'skipped' => true,
                'message' => 'Công tắc Tự động hóa tổng đang tắt.',
                'executed' => [],
            ];
        }

        $lock = Cache::lock('automation:due_tick', 240);
        if (! $lock->get()) {
            return [
                'ok' => true,
                'skipped' => true,
                'message' => 'Một tiến trình tự động hóa khác đang chạy.',
                'executed' => [],
            ];
        }

        try {
            $now = now('Asia/Ho_Chi_Minh');
            $executed = [];

            foreach ($this->taskCatalog() as $taskKey => $meta) {
                if (($params[$meta['enabled_key']] ?? '0') !== '1') {
                    continue;
                }

                $slot = $this->resolveDueSlot($taskKey, $params, $now);
                if ($slot === null) {
                    continue;
                }

                $slotCacheKey = "automation:slot:{$taskKey}:{$slot}";
                if (Cache::has($slotCacheKey)) {
                    continue;
                }

                Cache::put($slotCacheKey, $now->toIso8601String(), now()->addHours(26));
                $executed[$taskKey] = $this->runTask($taskKey, ['trigger' => 'schedule', 'slot' => $slot]);
            }

            return [
                'ok' => true,
                'skipped' => false,
                'checked_at' => $now->format('d/m/Y H:i:s'),
                'executed_count' => count($executed),
                'executed' => $executed,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Chạy ngay 1 tác vụ cụ thể (từ nút "Chạy ngay", nút hàng loạt, hoặc CLI).
     *
     * @return array<string, mixed>
     */
    public function runTask(string $taskKey, array $options = []): array
    {
        $catalog = $this->taskCatalog();
        if (! isset($catalog[$taskKey])) {
            return ['ok' => false, 'summary' => "Không tìm thấy tác vụ tự động hóa: {$taskKey}"];
        }

        @set_time_limit(180);
        $started = microtime(true);
        $params = $this->parameters->all(false);

        try {
            $result = match ($taskKey) {
                'meet_links' => $this->taskSyncMeetLinks($params, $options),
                'svtx_audit' => $this->taskSyncSvtxAudit($params, $options),
                'checkin_alerts' => $this->taskCheckinAlerts($params, $options),
                'daily_report' => $this->taskDailyReport($params, $options),
                'sheet_sync' => $this->taskSheetSync($params, $options),
                'shift_reminder' => $this->taskShiftReminder($params, $options),
                'overdue_alerts' => $this->taskOverdueAlerts($params, $options),
                'repeat_alerts' => $this->taskRepeatAlerts($params, $options),
                'nightly_backup' => $this->taskNightlyBackup($params, $options),
                'health_check' => $this->taskHealthCheck($params, $options),
                'cleanup' => $this->taskCleanup($params, $options),
            };

            $duration = microtime(true) - $started;
            $ok = (bool) ($result['ok'] ?? true);
            $summary = (string) ($result['summary'] ?? 'Hoàn tất.');
            $this->recordStatus($taskKey, $ok, $summary, $duration, $result['meta'] ?? []);

            return array_merge($result, [
                'task' => $taskKey,
                'ok' => $ok,
                'summary' => $summary,
                'duration_sec' => round($duration, 2),
                'ran_at' => now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s'),
            ]);
        } catch (\Throwable $e) {
            report($e);
            $duration = microtime(true) - $started;
            $summary = 'Lỗi: '.$e->getMessage();
            $this->recordStatus($taskKey, false, $summary, $duration);

            return [
                'task' => $taskKey,
                'ok' => false,
                'summary' => $summary,
                'duration_sec' => round($duration, 2),
                'ran_at' => now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s'),
            ];
        }
    }

    private function resolveDueSlot(string $taskKey, array $params, Carbon $now): ?string
    {
        if ($taskKey === 'checkin_alerts') {
            $hour = (int) $now->format('H');
            if ($hour < 7 || $hour > 21) {
                return null;
            }
            $bucket = (int) floor(((int) $now->format('i')) / 15) * 15;

            return $now->format('Y-m-d_H').':'.str_pad((string) $bucket, 2, '0', STR_PAD_LEFT);
        }

        $scheduleKey = $this->taskCatalog()[$taskKey]['schedule_key'] ?? '';
        $rawTimes = (string) ($params[$scheduleKey] ?? '');
        $times = array_values(array_filter(array_map('trim', explode(',', $rawTimes))));
        if ($times === []) {
            return null;
        }

        $currentMinutes = ((int) $now->format('H')) * 60 + (int) $now->format('i');
        foreach ($times as $timeStr) {
            if (! preg_match('/^(\d{1,2}):(\d{2})$/', $timeStr, $m)) {
                continue;
            }
            $targetMinutes = ((int) $m[1]) * 60 + (int) $m[2];
            $diff = $currentMinutes - $targetMinutes;
            // Cửa sổ 0..14 phút sau giờ hẹn để không lỡ cron 5 phút
            if ($diff >= 0 && $diff <= 14) {
                return $now->format('Y-m-d').'_'.sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
            }
        }

        return null;
    }

    private function resolveTargetDisplayDate(array $options = []): string
    {
        $raw = trim((string) ($options['date'] ?? ''));
        if ($raw === '') {
            return now('Asia/Ho_Chi_Minh')->format('d/m/Y');
        }
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $raw)) {
            return $raw;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return Carbon::createFromFormat('Y-m-d', $raw)->format('d/m/Y');
        }

        return now('Asia/Ho_Chi_Minh')->format('d/m/Y');
    }

    /**
     * NHÓM 1.1: Tự động lấy link Google Meet hàng loạt cho lớp Online & Sinh hoạt.
     */
    private function taskSyncMeetLinks(array $params, array $options = []): array
    {
        $displayDate = $this->resolveTargetDisplayDate($options);
        $limit = max(1, min(100, (int) ($options['limit'] ?? $params['autoBatchLimit'] ?? 25)));
        $moduleFilter = trim((string) ($options['module'] ?? ''));
        $targetIds = is_array($options['ids'] ?? null)
            ? array_values(array_filter(array_map('strval', $options['ids'])))
            : [];

        $query = DailySchedule::query();
        if (! empty($targetIds)) {
            $query->whereIn('id', $targetIds);
        } else {
            $query->where('date', $displayDate);
        }

        $schedules = $query->get()
            ->filter(function (DailySchedule $row) use ($moduleFilter, $targetIds) {
                // Nếu đã có cả link trong note lẫn meeting_link thì bỏ qua
                $noteText = trim((string) ($row->note ?? ''));
                $meetText = trim((string) ($row->meeting_link ?? ''));
                $noteHasLink = (bool) preg_match('/(meet\.google\.com|https?:\/\/)/i', $noteText);
                if ($noteHasLink && $meetText !== '') {
                    return false;
                }

                // Nếu người dùng truyền chính xác danh sách ID đang hiển thị trên bảng -> giữ nguyên
                if (! empty($targetIds)) {
                    return true;
                }

                if ($moduleFilter === 'homeroom') {
                    return DailySchedule::itemMatchesModule($row, 'homeroom');
                }

                if ($moduleFilter === 'online') {
                    return DailySchedule::itemMatchesModule($row, 'online');
                }

                return DailySchedule::itemMatchesModule($row, 'online')
                    || DailySchedule::itemMatchesModule($row, 'homeroom');
            });

        if (empty($targetIds)) {
            $schedules = $schedules->take($limit);
        }
        $schedules = $schedules->values();

        if ($schedules->isEmpty()) {
            return [
                'ok' => true,
                'summary' => "Ngày {$displayDate}: tất cả các lớp đang xem đều đã có link Meet.",
                'meta' => ['date' => $displayDate, 'checked' => 0, 'updated' => 0],
            ];
        }

        /** @var SmartMeetLinkFinderService $smartFinder */
        $smartFinder = app(SmartMeetLinkFinderService::class);
        $hasLcmsCreds = trim((string) ($params['lcmsUser'] ?? '')) !== '';
        $updated = 0;
        $checked = 0;
        $bySource = ['svtx' => 0, 'email' => 0, 'lcms' => 0, 'synced' => 0];

        foreach ($schedules as $row) {
            $checked++;
            $existingNote = trim((string) ($row->note ?? ''));
            $existingMeet = trim((string) ($row->meeting_link ?? ''));
            $noteHasLink = (bool) preg_match('/(meet\.google\.com|https?:\/\/)/i', $existingNote);

            // Trường hợp dữ liệu cũ đã có meeting_link nhưng chưa chép sang cột Ghi chú (note) -> đồng bộ ngay
            if (! $noteHasLink && $existingMeet !== '' && preg_match('/(meet\.google\.com|https?:\/\/)/i', $existingMeet)) {
                $row->note = $existingNote === '' ? $existingMeet : ($existingNote.' '.$existingMeet);
                $row->save();
                $updated++;
                $bySource['synced']++;
                continue;
            }

            $classCode = trim((string) $row->class);
            $isTx = stripos($classCode, 'TX') !== false || stripos((string) $row->room, 'TX') !== false;
            $isHomeroom = $moduleFilter === 'homeroom'
                || DailySchedule::itemMatchesModule($row, 'homeroom')
                || (bool) preg_match('/\bSHCN[A-Z0-9_-]*\b/i', "{$row->room} {$row->content} {$classCode}");

            $context = [
                'module' => $isHomeroom ? 'homeroom' : 'online',
                'date' => (string) ($row->date ?: $displayDate),
                'room' => (string) $row->room,
                'class' => $classCode,
                'lecturer' => (string) $row->lecturer,
                'period' => (string) $row->period,
                'subject' => (string) $row->content,
                'content' => (string) $row->content,
                'department' => (string) ($row->department ?? ''),
                'is_homeroom' => $isHomeroom,
            ];

            $foundLink = null;
            $matchedSource = null;

            if ($isTx) {
                // Lớp có mã chứa TX: lấy từ LMS Từ xa (SVTX)
                try {
                    $svtxRes = $this->svtx->findMeetLink($context);
                    if (! empty($svtxRes['link'])) {
                        $foundLink = trim((string) $svtxRes['link']);
                        $matchedSource = 'svtx';
                    }
                } catch (\Throwable) {
                    // Bỏ qua lỗi từng dòng để không gián đoạn batch
                }
            } else {
                // Các lớp còn lại: tìm từ Email (ktnb@...) trước, nếu chưa có tìm tiếp từ LCMS (Moodle)
                try {
                    $emailRes = $smartFinder->findFromEmail($context);
                    if (! empty($emailRes['link'])) {
                        $foundLink = trim((string) $emailRes['link']);
                        $matchedSource = 'email';
                    }
                } catch (\Throwable) {
                    // Bỏ qua lỗi từng dòng
                }

                if (! $foundLink && $hasLcmsCreds) {
                    try {
                        $lcmsRes = $smartFinder->findFromLcms($context);
                        if (! empty($lcmsRes['link'])) {
                            $foundLink = trim((string) $lcmsRes['link']);
                            $matchedSource = 'lcms';
                        }
                    } catch (\Throwable) {
                        // Bỏ qua lỗi từng dòng
                    }
                }
            }

            if ($foundLink) {
                $row->meeting_link = $foundLink;
                if ($existingNote === '') {
                    $row->note = $foundLink;
                } elseif (! str_contains($existingNote, $foundLink)) {
                    $row->note = $existingNote.' '.$foundLink;
                }
                $row->save();
                $updated++;
                if ($matchedSource && isset($bySource[$matchedSource])) {
                    $bySource[$matchedSource]++;
                }
            }
        }

        $sourceDetails = [];
        if ($bySource['svtx'] > 0) {
            $sourceDetails[] = "SVTX: {$bySource['svtx']}";
        }
        if ($bySource['email'] > 0) {
            $sourceDetails[] = "Email: {$bySource['email']}";
        }
        if ($bySource['lcms'] > 0) {
            $sourceDetails[] = "LCMS: {$bySource['lcms']}";
        }
        if ($bySource['synced'] > 0) {
            $sourceDetails[] = "Đồng bộ: {$bySource['synced']}";
        }
        $detailSuffix = ! empty($sourceDetails) ? ' ('.implode(', ', $sourceDetails).')' : '';

        return [
            'ok' => true,
            'summary' => "Ngày {$displayDate}: đã cập nhật link Meet cho {$updated}/{$checked} lớp{$detailSuffix}.",
            'meta' => ['date' => $displayDate, 'checked' => $checked, 'updated' => $updated, 'sources' => $bySource],
        ];
    }

    /**
     * NHÓM 1.2: Tự động đồng bộ kết quả chấm công SVTX cho các lớp chứa "TX".
     */
    private function taskSyncSvtxAudit(array $params, array $options = []): array
    {
        $displayDate = $this->resolveTargetDisplayDate($options);
        $limit = max(1, min(100, (int) ($options['limit'] ?? $params['autoBatchLimit'] ?? 25)));
        $overwrite = (bool) ($options['overwrite'] ?? (($params['autoSvtxOverwrite'] ?? '0') === '1'));
        $targetIds = is_array($options['ids'] ?? null)
            ? array_values(array_filter(array_map('strval', $options['ids'])))
            : [];

        $query = DailySchedule::query();
        if (! empty($targetIds)) {
            $query->whereIn('id', $targetIds);
        } else {
            $query->where('date', $displayDate);
        }

        $schedules = $query->get()
            ->filter(function (DailySchedule $row) use ($overwrite, $targetIds) {
                $combined = "{$row->class} {$row->room} {$row->content}";
                if (stripos($combined, 'TX') === false) {
                    return false;
                }
                if (empty($targetIds) && ! DailySchedule::itemMatchesModule($row, 'online')) {
                    return false;
                }
                $currentDetail = trim((string) $row->incident_detail);
                $isPendingSvtx = $currentDetail !== '' && stripos($currentDetail, 'Chưa chấm trên SVTX') !== false;
                if (! $overwrite && $currentDetail !== '' && ! $isPendingSvtx) {
                    return false;
                }

                return true;
            });

        if (empty($targetIds)) {
            $schedules = $schedules->take($limit);
        }
        $schedules = $schedules->values();

        if ($schedules->isEmpty()) {
            return [
                'ok' => true,
                'summary' => "Ngày {$displayDate}: không có lớp TX nào cần đồng bộ chấm công SVTX.",
                'meta' => ['date' => $displayDate, 'checked' => 0, 'updated' => 0, 'skipped' => 0],
            ];
        }

        $checked = 0;
        $updated = 0;
        $failed = 0;

        foreach ($schedules as $row) {
            $checked++;
            $rowDate = (string) ($row->date ?: $displayDate);
            $res = $this->svtx->fetchAuditInfo([
                'date' => $rowDate,
                'room' => (string) $row->room,
                'class' => (string) $row->class,
                'lecturer' => (string) $row->lecturer,
                'period' => (string) $row->period,
                'subject' => (string) $row->content,
            ]);

            $detailText = trim((string) ($res['detail_text'] ?? $res['detail'] ?? ''));
            $isUnscoredOnSvtx = $detailText === '' || stripos($detailText, 'Chưa chấm trên SVTX') !== false;
            $meetLink = trim((string) ($res['google_meet'] ?? $res['meet_link'] ?? ''));

            if ((! empty($res['success']) || ! empty($res['ok'])) && ! $isUnscoredOnSvtx) {
                // Chỉ điền thông tin tham khảo từ SVTX, KHÔNG tự gán recognition_date / employee
                // để không tự động chuyển lớp sang trạng thái "Đã ghi nhận".
                $row->incident_detail = $detailText;
                if ($meetLink !== '') {
                    if (trim((string) $row->meeting_link) === '') {
                        $row->meeting_link = $meetLink;
                    }
                    $existingNote = trim((string) ($row->note ?? ''));
                    if ($existingNote === '') {
                        $row->note = $meetLink;
                    } elseif (! str_contains($existingNote, $meetLink)) {
                        $row->note = $existingNote.' '.$meetLink;
                    }
                }
                $row->save();
                $updated++;
            } else {
                // Nếu lớp chưa chấm trên SVTX nhưng có link Meet thì chỉ cập nhật link, không đánh dấu đã đồng bộ/ghi nhận
                if ($meetLink !== '') {
                    $changed = false;
                    if (trim((string) $row->meeting_link) === '') {
                        $row->meeting_link = $meetLink;
                        $changed = true;
                    }
                    $existingNote = trim((string) ($row->note ?? ''));
                    if ($existingNote === '') {
                        $row->note = $meetLink;
                        $changed = true;
                    } elseif (! str_contains($existingNote, $meetLink)) {
                        $row->note = $existingNote.' '.$meetLink;
                        $changed = true;
                    }
                    if ($changed) {
                        $row->save();
                    }
                }
                $failed++;
            }
        }

        return [
            'ok' => true,
            'summary' => "Ngày {$displayDate}: đồng bộ SVTX thành công {$updated}/{$checked} lớp TX (chưa có dữ liệu: {$failed}).",
            'meta' => ['date' => $displayDate, 'checked' => $checked, 'updated' => $updated, 'skipped' => $failed],
        ];
    }

    /**
     * NHÓM 1.3: Đối soát & cảnh báo Check-in Online / Thực hành ngoài bất thường.
     */
    private function taskCheckinAlerts(array $params, array $options = []): array
    {
        $displayDate = $this->resolveTargetDisplayDate($options);
        $delayMinutes = max(5, (int) ($params['autoCheckinDelayMinutes'] ?? 15));
        $now = now('Asia/Ho_Chi_Minh');

        $alerts = [];

        // 1. Check-in Online bất thường hôm nay
        $onlineCheckins = OnlineCheckin::query()
            ->whereDate('server_timestamp', $now->toDateString())
            ->get();

        foreach ($onlineCheckins as $checkin) {
            $payload = is_array($checkin->payload) ? $checkin->payload : [];
            $status = mb_strtolower(trim((string) ($payload['status'] ?? $payload['review_status'] ?? '')));
            $faceWarning = ! empty($payload['face_mismatch']) || str_contains($status, 'không khớp');
            $lateMinutes = (int) ($payload['late_minutes'] ?? 0);

            if ($faceWarning || $lateMinutes >= $delayMinutes) {
                $label = trim((string) ($payload['class'] ?? $payload['course_name'] ?? $checkin->id));
                $lecturer = trim((string) ($payload['lecturer'] ?? $payload['lecturer_name'] ?? ''));
                $reason = $faceWarning ? 'Cảnh báo khuôn mặt chưa khớp' : "Check-in trễ {$lateMinutes} phút";
                $alerts[] = "[Online] {$label}" . ($lecturer !== '' ? " ({$lecturer})" : '') . ": {$reason}";
            }
        }

        // 2. Check-in Thực hành ngoài bất thường hôm nay
        $externalCheckins = ExternalCheckin::query()
            ->where('schedule_date', $displayDate)
            ->get();

        foreach ($externalCheckins as $ext) {
            $loc = is_array($ext->location) ? $ext->location : [];
            $gpsWarning = isset($loc['is_valid']) && $loc['is_valid'] === false;
            $hasIncident = trim((string) $ext->incident) !== '' || trim((string) $ext->incident_detail) !== '';
            if ($gpsWarning || $hasIncident) {
                $reason = $gpsWarning ? 'Cảnh báo vị trí GPS bất thường' : trim((string) ($ext->incident ?: $ext->incident_detail));
                $alerts[] = "[Thực hành ngoài] {$ext->class} ({$ext->lecturer}): {$reason}";
            }
        }

        if ($alerts === []) {
            return [
                'ok' => true,
                'summary' => "Ngày {$displayDate}: chưa phát hiện check-in bất thường nào.",
                'meta' => ['date' => $displayDate, 'alerts' => 0],
            ];
        }

        $body = "Hệ thống phát hiện ".count($alerts)." cảnh báo Check-in ngày {$displayDate}:\n\n- ".implode("\n- ", array_slice($alerts, 0, 20));
        $notify = $this->sendAutomationNotification("[KTNB Tự động] Cảnh báo Check-in bất thường ({$displayDate})", $body, $params);

        return [
            'ok' => true,
            'summary' => "Phát hiện ".count($alerts)." cảnh báo Check-in ({$notify['summary']}).",
            'meta' => ['date' => $displayDate, 'alerts' => count($alerts), 'notify' => $notify],
        ];
    }

    /**
     * NHÓM 2.4: Tự động tổng hợp & gửi Báo cáo ngày.
     */
    private function taskDailyReport(array $params, array $options = []): array
    {
        $displayDate = $this->resolveTargetDisplayDate($options);
        $schedules = DailySchedule::query()->where('date', $displayDate)->get();
        $total = $schedules->count();
        $handled = $schedules->filter(fn (DailySchedule $r) => trim((string) $r->recognition_date) !== '' && trim((string) $r->employee) !== '')->count();
        $unhandled = max(0, $total - $handled);
        $incidents = $schedules->filter(fn (DailySchedule $r) => trim((string) $r->incident) !== '' && mb_strtolower(trim((string) $r->incident)) !== 'bình thường')->count();
        $violations = StudentViolation::query()->where('violation_date', $displayDate)->count();

        $lines = [
            "BÁO CÁO TỔNG HỢP GIÁM SÁT NGÀY {$displayDate}",
            str_repeat('-', 44),
            "• Tổng số lớp/ca theo lịch: {$total}",
            "• Đã ghi nhận: {$handled} | Chưa ghi nhận: {$unhandled}",
            "• Số lớp phát sinh sự cố: {$incidents}",
            "• Số lượt vi phạm sinh viên: {$violations}",
        ];

        if ($incidents > 0) {
            $lines[] = '';
            $lines[] = 'Chi tiết sự cố nổi bật (tối đa 15 dòng):';
            foreach ($schedules->filter(fn (DailySchedule $r) => trim((string) $r->incident) !== '' && mb_strtolower(trim((string) $r->incident)) !== 'bình thường')->take(15) as $r) {
                $lines[] = "- [{$r->building} / {$r->room} | Tiết {$r->period}] {$r->class} ({$r->lecturer}): {$r->incident}" . (trim((string) $r->incident_detail) !== '' ? " — {$r->incident_detail}" : '');
            }
        }

        $notify = $this->sendAutomationNotification(
            "[KTNB] Báo cáo tổng hợp ngày {$displayDate}",
            implode("\n", $lines),
            $params
        );

        return [
            'ok' => true,
            'summary' => "Đã gửi Báo cáo ngày {$displayDate} (Tổng: {$total}, Đã ghi nhận: {$handled}, Sự cố: {$incidents}, Vi phạm: {$violations}) — {$notify['summary']}.",
            'meta' => compact('displayDate', 'total', 'handled', 'unhandled', 'incidents', 'violations'),
        ];
    }

    /**
     * NHÓM 2.5: Tự động đẩy dữ liệu báo cáo trong ngày lên Google Sheet.
     */
    private function taskSheetSync(array $params, array $options = []): array
    {
        $displayDate = $this->resolveTargetDisplayDate($options);
        $config = $this->googleSheet->getConfig('daily');
        if (empty($config['sheet_id']) || empty($config['email']) || empty($config['private_key'])) {
            return [
                'ok' => false,
                'summary' => 'Chưa cấu hình Google Sheet trong tab Tích hợp.',
            ];
        }

        $rawTabs = (string) ($params['autoSheetSyncTabs'] ?? 'online,in-person,exam,external-practice');
        $tabKeys = array_values(array_filter(array_map('trim', explode(',', $rawTabs))));
        $pushedTotal = 0;
        $details = [];

        foreach ($tabKeys as $tabKey) {
            $rows = $this->dailyReport->dailySchedules($displayDate, $tabKey, [])->toArray();
            $filtered = $this->dailyReport->filterRowsForGoogleSheetPush($tabKey, $rows);
            if ($filtered === []) {
                continue;
            }
            $fields = $this->dailyReport->googleSheetPushFields($tabKey);
            $prepared = $this->dailyReport->prepareRowsForGoogleSheetPush($tabKey, $filtered);
            $targetTab = $this->googleSheet->resolvePushTabName($tabKey, '', 'daily');
            if ($targetTab === '' || $prepared === []) {
                continue;
            }

            // Chống đẩy trùng trong cùng ngày bằng hash dữ liệu
            $dedupKey = 'automation:sheet_hash:'.md5($displayDate.'|'.$tabKey.'|'.json_encode($prepared));
            if (empty($options['force']) && Cache::has($dedupKey)) {
                $details[] = "{$tabKey}: đã đồng bộ trước đó";
                continue;
            }

            $res = $this->googleSheet->pushDynamic($prepared, $fields, $targetTab, 'daily');
            if (! empty($res['success'])) {
                Cache::put($dedupKey, true, now()->addHours(24));
                $count = (int) ($res['appended'] ?? count($prepared));
                $pushedTotal += $count;
                $details[] = "{$tabKey}: +{$count} dòng";
            }
        }

        return [
            'ok' => true,
            'summary' => $pushedTotal > 0
                ? "Ngày {$displayDate}: đã đẩy {$pushedTotal} dòng lên Google Sheet (" . implode(', ', $details) . ').'
                : "Ngày {$displayDate}: không có dòng phát sinh mới cần đẩy lên Google Sheet.",
            'meta' => ['date' => $displayDate, 'pushed' => $pushedTotal, 'details' => $details],
        ];
    }

    /**
     * NHÓM 3.6: Nhắc lớp chưa ghi nhận trước khi kết thúc ca.
     */
    private function taskShiftReminder(array $params, array $options = []): array
    {
        $displayDate = $this->resolveTargetDisplayDate($options);
        $unhandled = DailySchedule::query()
            ->where('date', $displayDate)
            ->where(function ($q) {
                $q->whereNull('recognition_date')->orWhereRaw("TRIM(recognition_date) = ''")
                    ->orWhereNull('employee')->orWhereRaw("TRIM(employee) = ''");
            })
            ->get();

        $count = $unhandled->count();
        if ($count === 0) {
            return [
                'ok' => true,
                'summary' => "Ngày {$displayDate}: tất cả các lớp đều đã được ghi nhận.",
                'meta' => ['date' => $displayDate, 'unhandled' => 0],
            ];
        }

        $byBuilding = $unhandled->groupBy(fn (DailySchedule $r) => trim((string) $r->building) ?: 'Khác')
            ->map(fn ($group) => $group->count())
            ->sortDesc();

        $summaryLines = ["Nhắc việc ngày {$displayDate}: hiện còn {$count} lớp chưa ghi nhận."];
        foreach ($byBuilding->take(10) as $b => $c) {
            $summaryLines[] = "• Khu vực / Dãy {$b}: {$c} lớp";
        }

        $notify = $this->sendAutomationNotification(
            "[KTNB Nhắc việc] Còn {$count} lớp chưa ghi nhận ({$displayDate})",
            implode("\n", $summaryLines),
            $params
        );

        return [
            'ok' => true,
            'summary' => "Đã gửi nhắc việc cho {$count} lớp chưa ghi nhận ({$notify['summary']}).",
            'meta' => ['date' => $displayDate, 'unhandled' => $count],
        ];
    }

    /**
     * NHÓM 3.7: Cảnh báo quá hạn Yêu cầu dịch vụ & Đơn kiến nghị.
     */
    private function taskOverdueAlerts(array $params, array $options = []): array
    {
        $days = max(1, (int) ($params['autoOverdueDays'] ?? 3));
        $cutoff = now('Asia/Ho_Chi_Minh')->subDays($days)->startOfDay();

        $overdueRequests = ServiceRequest::query()
            ->where(function ($q) {
                $q->whereNull('resolution_date')->orWhereRaw("TRIM(resolution_date) = ''");
            })
            ->where('created_at', '<=', $cutoff)
            ->limit(25)
            ->get();

        $overduePetitions = Petition::query()
            ->where(function ($q) {
                $q->whereNull('resolution_follow_up')->orWhereRaw("TRIM(resolution_follow_up) = ''");
            })
            ->where('created_at', '<=', $cutoff)
            ->limit(25)
            ->get();

        $total = $overdueRequests->count() + $overduePetitions->count();
        if ($total === 0) {
            return [
                'ok' => true,
                'summary' => "Không có Yêu cầu dịch vụ hoặc Đơn kiến nghị quá hạn > {$days} ngày.",
                'meta' => ['days' => $days, 'overdue_requests' => 0, 'overdue_petitions' => 0],
            ];
        }

        $lines = ["Cảnh báo hồ sơ chưa xử lý quá {$days} ngày (Tổng: {$total}):"];
        if ($overdueRequests->isNotEmpty()) {
            $lines[] = "\n• Yêu cầu dịch vụ ({$overdueRequests->count()}):";
            foreach ($overdueRequests->take(10) as $r) {
                $lines[] = "  - #{$r->ticket_number} | {$r->student_name} ({$r->request_type}) — Tiếp nhận: {$r->reception_date}";
            }
        }
        if ($overduePetitions->isNotEmpty()) {
            $lines[] = "\n• Đơn kiến nghị ({$overduePetitions->count()}):";
            foreach ($overduePetitions->take(10) as $p) {
                $lines[] = "  - {$p->citizen_name} ({$p->petition_type}) — Tiếp nhận: {$p->reception_date}";
            }
        }

        $notify = $this->sendAutomationNotification(
            "[KTNB Cảnh báo] {$total} hồ sơ Yêu cầu / Kiến nghị quá hạn > {$days} ngày",
            implode("\n", $lines),
            $params
        );

        return [
            'ok' => true,
            'summary' => "Phát hiện {$total} hồ sơ quá hạn > {$days} ngày ({$notify['summary']}).",
            'meta' => ['days' => $days, 'overdue_requests' => $overdueRequests->count(), 'overdue_petitions' => $overduePetitions->count()],
        ];
    }

    /**
     * NHÓM 3.8: Cảnh báo tái phạm (SV vi phạm nhiều lần / sự cố lặp lại trong tháng).
     */
    private function taskRepeatAlerts(array $params, array $options = []): array
    {
        $threshold = max(2, (int) ($params['autoRepeatThreshold'] ?? 3));
        $monthSuffix = now('Asia/Ho_Chi_Minh')->format('/m/Y');

        $repeatStudents = StudentViolation::query()
            ->where('violation_date', 'like', '%'.$monthSuffix)
            ->whereNotNull('student_id')
            ->whereRaw("TRIM(student_id) <> ''")
            ->select('student_id', 'full_name', DB::raw('COUNT(*) as total'))
            ->groupBy('student_id', 'full_name')
            ->havingRaw('COUNT(*) >= ?', [$threshold])
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $repeatLecturers = DailySchedule::query()
            ->where('date', 'like', '%'.$monthSuffix)
            ->whereNotNull('incident')
            ->whereRaw("TRIM(incident) <> ''")
            ->whereRaw("LOWER(TRIM(incident)) <> 'bình thường'")
            ->whereNotNull('lecturer')
            ->whereRaw("TRIM(lecturer) <> ''")
            ->select('lecturer', DB::raw('COUNT(*) as total'))
            ->groupBy('lecturer')
            ->havingRaw('COUNT(*) >= ?', [$threshold])
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $total = $repeatStudents->count() + $repeatLecturers->count();
        if ($total === 0) {
            return [
                'ok' => true,
                'summary' => "Tháng này chưa có trường hợp tái phạm >= {$threshold} lần.",
                'meta' => ['threshold' => $threshold, 'students' => 0, 'lecturers' => 0],
            ];
        }

        $lines = ["Tổng hợp trường hợp lặp lại từ {$threshold} lần trở lên trong tháng " . now('Asia/Ho_Chi_Minh')->format('m/Y') . ':'];
        if ($repeatStudents->isNotEmpty()) {
            $lines[] = "\n• Sinh viên vi phạm nhiều lần ({$repeatStudents->count()}):";
            foreach ($repeatStudents as $s) {
                $lines[] = "  - {$s->student_id} — {$s->full_name}: {$s->total} lần";
            }
        }
        if ($repeatLecturers->isNotEmpty()) {
            $lines[] = "\n• Giảng viên/lớp phát sinh sự cố lặp lại ({$repeatLecturers->count()}):";
            foreach ($repeatLecturers as $l) {
                $lines[] = "  - {$l->lecturer}: {$l->total} buổi";
            }
        }

        $notify = $this->sendAutomationNotification(
            "[KTNB Cảnh báo] {$total} trường hợp tái phạm / sự cố lặp lại trong tháng",
            implode("\n", $lines),
            $params
        );

        return [
            'ok' => true,
            'summary' => "Phát hiện {$repeatStudents->count()} SV và {$repeatLecturers->count()} GV lặp lại >= {$threshold} lần ({$notify['summary']}).",
            'meta' => ['threshold' => $threshold, 'students' => $repeatStudents->count(), 'lecturers' => $repeatLecturers->count()],
        ];
    }

    /**
     * NHÓM 4.9: Sao lưu CSDL tự động hàng đêm & tự dọn bản sao lưu cũ.
     */
    private function taskNightlyBackup(array $params, array $options = []): array
    {
        $retentionDays = max(1, (int) ($params['autoBackupRetentionDays'] ?? 14));
        $filename = now('Asia/Ho_Chi_Minh')->format('d-m-Y_H-i-s').'-auto.zip';

        $dir = storage_path('app/backups/auto-export-'.now()->format('YmdHis'));
        File::ensureDirectoryExists($dir);

        $exportedTables = 0;
        foreach (self::BACKUP_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $filePath = "{$dir}/{$table}.json";
            $handle = fopen($filePath, 'w');
            if ($handle === false) {
                continue;
            }
            fwrite($handle, "[\n");
            $first = true;
            foreach (DB::table($table)->cursor() as $row) {
                if (! $first) {
                    fwrite($handle, ",\n");
                }
                fwrite($handle, json_encode($row, JSON_UNESCAPED_UNICODE));
                $first = false;
            }
            fwrite($handle, "\n]");
            fclose($handle);
            $exportedTables++;
        }

        $tempZip = storage_path('app/backups/'.uniqid('auto_tmp_', true).'.zip');
        $zip = new ZipArchive;
        if ($zip->open($tempZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            File::deleteDirectory($dir);
            throw new \RuntimeException('Không thể tạo file ZIP sao lưu CSDL.');
        }
        foreach (File::files($dir) as $file) {
            $zip->addFile($file->getPathname(), $file->getFilename());
        }
        $zip->close();
        File::deleteDirectory($dir);

        $destination = Storage::disk('local')->path("backups/{$filename}");
        File::ensureDirectoryExists(dirname($destination));
        File::move($tempZip, $destination);

        // Chỉ tự dọn các bản sao lưu tự động (-auto.zip) cũ hơn số ngày giữ, giữ nguyên bản backup thủ công
        $deletedOld = 0;
        $cutoffTs = now()->subDays($retentionDays)->getTimestamp();
        foreach (Storage::disk('local')->files('backups') as $path) {
            if (! str_ends_with($path, '-auto.zip')) {
                continue;
            }
            if (Storage::disk('local')->lastModified($path) < $cutoffTs) {
                Storage::disk('local')->delete($path);
                $deletedOld++;
            }
        }

        return [
            'ok' => true,
            'summary' => "Đã tạo bản sao lưu {$filename} ({$exportedTables} bảng) và dọn {$deletedOld} bản tự động cũ > {$retentionDays} ngày.",
            'meta' => ['filename' => $filename, 'tables' => $exportedTables, 'deleted_old' => $deletedOld],
        ];
    }

    /**
     * NHÓM 4.10: Tự kiểm tra sức khỏe các kết nối (SMTP, Google Sheet, SVTX, AI).
     */
    private function taskHealthCheck(array $params, array $options = []): array
    {
        $checked = [];
        $errors = [];

        if (trim((string) ($params['googleSheetId'] ?? '')) !== '' && trim((string) ($params['googleServiceAccountEmail'] ?? '')) !== '') {
            $checked[] = 'Google Sheet';
            $res = $this->verification->verifyGoogleSheet(
                (string) $params['googleSheetId'],
                (string) $params['googleServiceAccountEmail'],
                (string) ($params['googlePrivateKey'] ?? ''),
                $params['faqSheetTabName'] ?? null
            );
            if (empty($res['success'])) {
                $errors[] = 'Google Sheet: '.($res['message'] ?? 'Lỗi kết nối');
            }
        }

        if (trim((string) ($params['svtxUser'] ?? '')) !== '' && trim((string) ($params['svtxPass'] ?? '')) !== '') {
            $checked[] = 'SVTX LMS';
            $res = $this->svtx->findMeetLink(['date' => now('Asia/Ho_Chi_Minh')->format('d/m/Y'), 'class' => 'HEALTH_CHECK']);
            if (! empty($res['error']) && str_contains(mb_strtolower((string) $res['error']), 'đăng nhập')) {
                $errors[] = 'SVTX LMS: '.$res['error'];
            }
        }

        if (trim((string) ($params['aiApiKey'] ?? '')) !== '') {
            $checked[] = 'AI';
            $res = $this->verification->verifyAi((string) $params['aiApiKey'], (string) ($params['aiModel'] ?? 'gemini-1.5-flash'));
            if (empty($res['success'])) {
                $errors[] = 'AI: '.($res['message'] ?? 'Lỗi kết nối');
            }
        }

        if ($checked === []) {
            return [
                'ok' => true,
                'summary' => 'Chưa có dịch vụ bên ngoài nào được cấu hình để kiểm tra.',
                'meta' => ['checked' => [], 'errors' => []],
            ];
        }

        if ($errors !== []) {
            $this->sendAutomationNotification(
                '[KTNB Cảnh báo] Lỗi kết nối dịch vụ hệ thống',
                "Kiểm tra sức khỏe lúc ".now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')." phát hiện lỗi:\n\n- ".implode("\n- ", $errors),
                $params
            );

            return [
                'ok' => false,
                'summary' => 'Phát hiện '.count($errors).' lỗi kết nối: '.implode(' | ', $errors),
                'meta' => ['checked' => $checked, 'errors' => $errors],
            ];
        }

        return [
            'ok' => true,
            'summary' => 'Tất cả kết nối hoạt động bình thường ('.implode(', ', $checked).').',
            'meta' => ['checked' => $checked, 'errors' => []],
        ];
    }

    /**
     * NHÓM 4.11: Tự động dọn file tạm & nhật ký hoạt động cũ.
     */
    private function taskCleanup(array $params, array $options = []): array
    {
        $logRetentionDays = max(30, (int) ($params['autoLogRetentionDays'] ?? 180));
        $cutoff = now()->subDays($logRetentionDays);

        $deletedLogs = 0;
        if (Schema::hasTable('activity_logs')) {
            $deletedLogs = (int) DB::table('activity_logs')
                ->where('logged_at', '<', $cutoff)
                ->delete();
        }

        // Dọn file import tạm cũ hơn 2 ngày
        $deletedTemp = 0;
        $tempDirs = [
            storage_path('app/private/imports'),
            storage_path('app/imports'),
            storage_path('app/livewire-tmp'),
        ];
        $tempCutoff = now()->subDays(2)->getTimestamp();
        foreach ($tempDirs as $dir) {
            if (! File::isDirectory($dir)) {
                continue;
            }
            foreach (File::files($dir) as $file) {
                if ($file->getMTime() < $tempCutoff) {
                    File::delete($file->getPathname());
                    $deletedTemp++;
                }
            }
        }

        return [
            'ok' => true,
            'summary' => "Đã dọn {$deletedLogs} nhật ký cũ (> {$logRetentionDays} ngày) và {$deletedTemp} file tạm.",
            'meta' => ['deleted_logs' => $deletedLogs, 'deleted_temp' => $deletedTemp, 'retention_days' => $logRetentionDays],
        ];
    }

    /**
     * Gửi thông báo tự động qua Tin nhắn nội bộ và/hoặc Email SMTP theo cấu hình.
     *
     * @return array<string, mixed>
     */
    private function sendAutomationNotification(string $subject, string $body, array $params): array
    {
        $channel = (string) ($params['autoNotifyChannel'] ?? 'both');
        $sentInternal = 0;
        $sentEmail = 0;
        $notes = [];

        $rawEmails = trim((string) ($params['autoNotifyEmails'] ?? ''));
        if ($rawEmails === '') {
            $rawEmails = trim((string) ($params['adminEmail'] ?? ''));
        }
        $emails = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[,;\s]+/', $rawEmails) ?: []),
            fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false
        )));

        if (in_array($channel, ['internal', 'both'], true)) {
            $recipientIds = User::query()
                ->when($emails !== [], fn ($q) => $q->whereIn('email', $emails))
                ->when($emails === [], fn ($q) => $q->whereIn('role', ['admin', 'super_admin', 'superadmin', 'Admin']))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            if ($recipientIds === []) {
                $firstUserId = User::query()->orderBy('id')->value('id');
                if ($firstUserId) {
                    $recipientIds = [(int) $firstUserId];
                }
            }

            if ($recipientIds !== []) {
                Message::query()->create([
                    'id' => (string) Str::uuid(),
                    'sender_user_id' => $recipientIds[0],
                    'recipient_user_ids' => $recipientIds,
                    'subject' => $subject,
                    'body' => nl2br(e($body)),
                    'attachments' => [],
                    'is_read' => false,
                    'trash_by_user_ids' => [],
                    'sent_at' => now(),
                ]);
                $sentInternal = count($recipientIds);
                $notes[] = "Nội bộ: {$sentInternal} người";
            }
        }

        if (in_array($channel, ['email', 'both'], true) && $emails !== [] && $this->smtp->isConfigured()) {
            $creds = $this->smtp->credentialsFromParameters();
            if ($creds) {
                $emailObj = (new Email)
                    ->from(sprintf('%s <%s>', $creds['from_name'] ?? 'Phòng Kiểm tra nội bộ', $creds['user']))
                    ->to(...$emails)
                    ->subject($subject)
                    ->text($body);
                try {
                    $this->smtp->send($emailObj, $creds);
                    $sentEmail = count($emails);
                    $notes[] = "Email: {$sentEmail} địa chỉ";
                } catch (\Throwable $e) {
                    $notes[] = 'Email lỗi: '.$e->getMessage();
                }
            }
        }

        return [
            'internal' => $sentInternal,
            'email' => $sentEmail,
            'summary' => $notes !== [] ? implode(', ', $notes) : 'Chưa có kênh/người nhận',
        ];
    }
}

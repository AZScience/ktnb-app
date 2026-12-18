<?php

namespace App\Services;

use App\Models\SystemParameter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class SystemParameterService
{
    public const ALLOWED_KEYS = [
        'bannerUrl',
        'bannerHeight',
        'googleSheetId',
        'summaryReportGoogleSheetId',
        'googleServiceAccountEmail',
        'googlePrivateKey',
        'googleDriveFolderId',
        'faqSheetTabName',
        'reportSheetTabName',
        'adminEmail',
        'supportPhone',
        'website',
        'smtpFromName',
        'smtpHost',
        'smtpPort',
        'smtpUser',
        'smtpPass',
        'lcmsUrl',
        'lcmsUser',
        'lcmsPass',
        'svtxUrl',
        'svtxUser',
        'svtxPass',
        'aiProvider',
        'aiApiKey',
        'aiModel',
        'aiSystemPrompt',
        'aiTemperature',
        'loginImageUrl',
        'loginQuote',
        'loginQuoteAuthor',
        'feedbackSheetId',
        'feedbackTabName',
        'evidenceServiceAccountEmail',
        'evidencePrivateKey',
        'googleClientId',
        'lecturerPortalEmailDomains',
        'headerTitleText',
        'headerTitleColor',
        'headerTitleFontSize',
        'headerTitleFontWeight',
        'headerTitleTransform',
        'headerTitleLetterSpacing',
        'headerTitleStyle',
        'headerTitleEffect',
        'headerTitleGradient',
        'headerTitleGradientColor2',
        'headerTitleAnimation',
        'headerTitleBadge',
        'footerText',
        'autoMasterEnabled',
        'autoCronToken',
        'autoNotifyChannel',
        'autoNotifyEmails',
        'autoBatchLimit',
        'autoMeetEnabled',
        'autoMeetTime',
        'autoSvtxEnabled',
        'autoSvtxTimes',
        'autoSvtxOverwrite',
        'autoCheckinAlertEnabled',
        'autoCheckinDelayMinutes',
        'autoDailyReportEnabled',
        'autoDailyReportTime',
        'autoSheetSyncEnabled',
        'autoSheetSyncTime',
        'autoSheetSyncTabs',
        'autoShiftRemindEnabled',
        'autoShiftRemindTimes',
        'autoOverdueAlertEnabled',
        'autoOverdueAlertTime',
        'autoOverdueDays',
        'autoRepeatAlertEnabled',
        'autoRepeatAlertTime',
        'autoRepeatThreshold',
        'autoBackupEnabled',
        'autoBackupTime',
        'autoBackupRetentionDays',
        'autoHealthCheckEnabled',
        'autoHealthCheckTime',
        'autoCleanupEnabled',
        'autoCleanupTime',
        'autoLogRetentionDays',
        'periodTimeTable',
        'pmtBotSaveDir',
        'pmtBotDomain',
        'pmtBotWebEmail',
        'pmtBotWebPassword',
        'pmtBotExePath',
        'pmtBotPmtUsername',
        'pmtBotPmtPassword',
        'pmtBotTargetDate',
    ];

    /**
     * Khung giờ tiết học chuẩn NTTU (Tiết 1 -> Tiết 17).
     *
     * @return array<string, array{start: string, end: string}>
     */
    public static function defaultPeriodTimeTable(): array
    {
        return [
            '1' => ['start' => '07:00', 'end' => '07:50'],
            '2' => ['start' => '07:50', 'end' => '08:40'],
            '3' => ['start' => '08:40', 'end' => '09:25'],
            '4' => ['start' => '09:35', 'end' => '10:25'],
            '5' => ['start' => '10:25', 'end' => '11:15'],
            '6' => ['start' => '11:15', 'end' => '12:05'],
            '7' => ['start' => '13:00', 'end' => '13:50'],
            '8' => ['start' => '13:50', 'end' => '14:40'],
            '9' => ['start' => '14:40', 'end' => '15:25'],
            '10' => ['start' => '15:35', 'end' => '16:25'],
            '11' => ['start' => '16:25', 'end' => '17:15'],
            '12' => ['start' => '17:15', 'end' => '18:05'],
            '13' => ['start' => '18:15', 'end' => '19:05'],
            '14' => ['start' => '19:05', 'end' => '19:55'],
            '15' => ['start' => '20:05', 'end' => '21:00'],
            '16' => ['start' => '21:00', 'end' => '21:50'],
            '17' => ['start' => '21:50', 'end' => '22:40'],
        ];
    }

    /**
     * Trả về bảng khung giờ tiết học đã parse (fallback mặc định NTTU cho các tiết thiếu).
     *
     * @return array<string, array{start: string, end: string}>
     */
    public function getPeriodTimeTable(): array
    {
        $defaults = self::defaultPeriodTimeTable();
        $raw = trim((string) $this->get('periodTimeTable', ''));
        if ($raw === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $defaults;
        }
        foreach ($defaults as $num => $slot) {
            if (isset($decoded[$num]) && is_array($decoded[$num])) {
                $s = trim((string) ($decoded[$num]['start'] ?? ''));
                $e = trim((string) ($decoded[$num]['end'] ?? ''));
                if (preg_match('/^\d{1,2}:\d{2}$/', $s)) {
                    $defaults[$num]['start'] = str_pad(explode(':', $s)[0], 2, '0', STR_PAD_LEFT).':'.explode(':', $s)[1];
                }
                if (preg_match('/^\d{1,2}:\d{2}$/', $e)) {
                    $defaults[$num]['end'] = str_pad(explode(':', $e)[0], 2, '0', STR_PAD_LEFT).':'.explode(':', $e)[1];
                }
            }
        }

        return $defaults;
    }

    /**
     * Xuất cấu trúc bot_config.json cho công cụ pmt_ems_bot.
     *
     * @return array<string, string>
     */
    public function buildPmtBotConfig(): array
    {
        $all = $this->buildAllParams();
        $targetDate = in_array((string) ($all['pmtBotTargetDate'] ?? ''), ['today', 'tomorrow'], true)
            ? (string) $all['pmtBotTargetDate']
            : 'tomorrow';

        return [
            'save_dir' => trim((string) ($all['pmtBotSaveDir'] ?? 'I:\\My Drive\\lichhoc')),
            'domain' => rtrim(trim((string) ($all['pmtBotDomain'] ?? 'https://kiemtranoibo-ccks.ntt.edu.vn')), '/'),
            'email' => trim((string) ($all['pmtBotWebEmail'] ?? '')),
            'password' => (string) ($all['pmtBotWebPassword'] ?? ''),
            'pmt_exe_path' => trim((string) ($all['pmtBotExePath'] ?? 'C:\\Program Files (x86)\\PMT-EMS\\PMT-EMS Education\\AutoUpdate.exe')),
            'pmt_username' => trim((string) ($all['pmtBotPmtUsername'] ?? '')),
            'pmt_password' => (string) ($all['pmtBotPmtPassword'] ?? ''),
            'target_date' => $targetDate,
        ];
    }

    private const IMAGE_KEYS = ['bannerUrl', 'loginImageUrl'];

    private const LEGACY_ALIASES = [
        'banner_url' => 'bannerUrl',
        'ai_api_key' => 'aiApiKey',
    ];

    public function defaults(): array
    {
        return [
            'bannerUrl' => 'https://kiemtranoibo.ntt.edu.vn/wp-content/uploads/2025/09/PHONG-KIEM-TRA-NOI-BO.png',
            'bannerHeight' => '40',
            'googleSheetId' => '',
            'summaryReportGoogleSheetId' => (string) config('nttu.summary_report_google_sheet_id', ''),
            'googleServiceAccountEmail' => '',
            'googlePrivateKey' => '',
            'googleDriveFolderId' => (string) config('nttu.feedback_google_drive_folder_id', ''),
            'faqSheetTabName' => 'FAQ',
            'reportSheetTabName' => 'Báo cáo Tổng hợp',
            'adminEmail' => '',
            'supportPhone' => '',
            'website' => 'https://kiemtranoibo-ccks.ntt.edu.vn',
            'smtpFromName' => 'Phòng Kiểm tra nội bộ',
            'smtpHost' => 'smtp.gmail.com',
            'smtpPort' => '587',
            'smtpUser' => '',
            'smtpPass' => '',
            'lcmsUrl' => 'https://lcms.ntt.edu.vn',
            'lcmsUser' => '',
            'lcmsPass' => '',
            'svtxUrl' => 'https://svtx.ntt.edu.vn',
            'svtxUser' => '',
            'svtxPass' => '',
            'pmtBotSaveDir' => 'I:\\My Drive\\lichhoc',
            'pmtBotDomain' => 'https://kiemtranoibo-ccks.ntt.edu.vn',
            'pmtBotWebEmail' => '',
            'pmtBotWebPassword' => '',
            'pmtBotExePath' => 'C:\\Program Files (x86)\\PMT-EMS\\PMT-EMS Education\\AutoUpdate.exe',
            'pmtBotPmtUsername' => '',
            'pmtBotPmtPassword' => '',
            'pmtBotTargetDate' => 'tomorrow',
            'aiProvider' => 'google',
            'aiApiKey' => '',
            'aiModel' => 'gemini-1.5-flash',
            'aiSystemPrompt' => 'Bạn là một trợ lý AI chuyên nghiệp hỗ trợ công tác kiểm tra nội bộ tại trường Đại học Nguyễn Tất Thành. Hãy trả lời ngắn gọn, chính xác và chuyên nghiệp.',
            'aiTemperature' => '0.7',
            'loginImageUrl' => 'https://images.unsplash.com/photo-1523240795612-9a054b0db644?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1080',
            'loginQuote' => 'Công nghệ chỉ là một công cụ. Về mặt khích lệ bọn trẻ làm việc cùng nhau và động viên chúng, giáo viên là người quan trọng nhất.',
            'loginQuoteAuthor' => 'Bill Gates',
            'feedbackSheetId' => (string) config('nttu.feedback_google_sheet_id', ''),
            'feedbackTabName' => 'Trang tính1',
            'evidenceServiceAccountEmail' => '',
            'evidencePrivateKey' => '',
            'googleClientId' => '',
            'lecturerPortalEmailDomains' => 'nttu.edu.vn,ntt.edu.vn,gmail.com',
            'headerTitleText' => 'CÔNG CỤ KIỂM SOÁT',
            'headerTitleColor' => '#111827',
            'headerTitleFontSize' => '20',
            'headerTitleFontWeight' => '700',
            'headerTitleTransform' => 'uppercase',
            'headerTitleLetterSpacing' => '0.05em',
            'headerTitleStyle' => 'normal',
            'headerTitleEffect' => 'none',
            'headerTitleGradient' => 'none',
            'headerTitleGradientColor2' => '#06b6d4',
            'headerTitleAnimation' => 'none',
            'headerTitleBadge' => 'none',
            'footerText' => 'Bản quyền © 2026 thuộc về Đại học Nguyễn Tất Thành - Phòng Kiểm tra Nội bộ. All rights reserved.',
            // Tự động hóa — Chung
            'autoMasterEnabled' => '0',
            'autoCronToken' => '',
            'autoNotifyChannel' => 'both',
            'autoNotifyEmails' => '',
            'autoBatchLimit' => '25',
            // Nhóm 1: Giám sát lịch học & lấy dữ liệu
            'autoMeetEnabled' => '0',
            'autoMeetTime' => '06:30',
            'autoSvtxEnabled' => '0',
            'autoSvtxTimes' => '11:30,17:15,21:30',
            'autoSvtxOverwrite' => '0',
            'autoCheckinAlertEnabled' => '0',
            'autoCheckinDelayMinutes' => '15',
            // Nhóm 2: Báo cáo & Google Sheet
            'autoDailyReportEnabled' => '0',
            'autoDailyReportTime' => '17:30',
            'autoSheetSyncEnabled' => '0',
            'autoSheetSyncTime' => '21:45',
            'autoSheetSyncTabs' => 'online,in-person,exam,external-practice',
            // Nhóm 3: Nhắc việc & cảnh báo chủ động
            'autoShiftRemindEnabled' => '0',
            'autoShiftRemindTimes' => '11:00,16:45,20:45',
            'autoOverdueAlertEnabled' => '0',
            'autoOverdueAlertTime' => '08:30',
            'autoOverdueDays' => '3',
            'autoRepeatAlertEnabled' => '0',
            'autoRepeatAlertTime' => '08:00',
            'autoRepeatThreshold' => '3',
            // Nhóm 4: Vận hành & bảo trì hệ thống
            'autoBackupEnabled' => '0',
            'autoBackupTime' => '02:00',
            'autoBackupRetentionDays' => '14',
            'autoHealthCheckEnabled' => '0',
            'autoHealthCheckTime' => '07:00',
            'autoCleanupEnabled' => '0',
            'autoCleanupTime' => '03:00',
            'autoLogRetentionDays' => '180',
            'periodTimeTable' => json_encode(self::defaultPeriodTimeTable(), JSON_UNESCAPED_UNICODE),
        ];
    }

    public function all(bool $normalizeImages = true): array
    {
        unset($normalizeImages);

        return Cache::remember('system_params:all', now()->addHour(), function () {
            return $this->buildAllParams();
        });
    }

    /** @return array<string, string> */
    public function forLoginPage(): array
    {
        return Cache::remember('system_params:login', now()->addHour(), function () {
            $defaults = $this->defaults();
            $keys = ['bannerUrl', 'bannerHeight', 'loginImageUrl', 'loginQuote', 'loginQuoteAuthor'];
            $stored = SystemParameter::query()
                ->whereIn('key', $keys)
                ->pluck('value', 'key')
                ->all();

            $params = [];
            foreach ($keys as $key) {
                $params[$key] = $this->normalizeStoredValue($stored[$key] ?? $defaults[$key] ?? '');
            }

            return $params;
        });
    }

    public function clearCache(): void
    {
        Cache::forget('system_params:all');
        Cache::forget('system_params:login');
    }

    /** @return array<string, string> */
    private function buildAllParams(): array
    {
        $stored = SystemParameter::pluck('value', 'key')->all();
        $merged = array_merge($this->defaults(), $stored);

        foreach (self::LEGACY_ALIASES as $legacy => $canonical) {
            if (
                isset($stored[$legacy])
                && ($merged[$canonical] === '' || $merged[$canonical] === $this->defaults()[$canonical])
            ) {
                $merged[$canonical] = $stored[$legacy];
            }
        }

        $params = array_intersect_key($merged, array_flip(self::ALLOWED_KEYS));

        foreach ($params as $key => $value) {
            $params[$key] = $this->normalizeStoredValue($value);
        }

        return $params;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? (string) $all[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function updateMany(array $params): void
    {
        foreach ($params as $key => $value) {
            if (! in_array($key, self::ALLOWED_KEYS, true)) {
                continue;
            }

            $value = $this->normalizeIncomingValue($value);

            if (in_array($key, self::IMAGE_KEYS, true) && str_starts_with($value, 'data:image/')) {
                $value = $this->persistDataUrl($key, $value);
            }

            SystemParameter::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        $this->clearCache();
    }

    private function normalizeIncomingValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return '';
        }

        return $this->normalizeStoredValue($value);
    }

    private function normalizeStoredValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $string = trim((string) $value);

        return strtolower($string) === 'null' ? '' : $string;
    }

    public function persistDataUrl(string $key, string $dataUrl): string
    {
        if (! preg_match('#^data:image/(\w+);base64,(.+)$#', $dataUrl, $matches)) {
            return $dataUrl;
        }

        $extension = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
        $binary = base64_decode($matches[2], true);
        if ($binary === false) {
            return $dataUrl;
        }

        $filename = $key.'-'.now()->format('YmdHis').'.'.$extension;
        $path = 'system-parameters/'.$filename;
        Storage::disk('public')->put($path, $binary);

        $url = Storage::disk('public')->url($path);
        SystemParameter::updateOrCreate(['key' => $key], ['value' => $url]);
        $this->clearCache();

        return $url;
    }
}

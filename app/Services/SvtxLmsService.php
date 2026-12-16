<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

class SvtxLmsService
{
    /** @var array<string, Client> */
    private array $cachedClients = [];

    /** @var array<string, array<string, mixed>> */
    private array $cachedSchedulePages = [];

    public function __construct(
        private SystemParameterService $parameters,
    ) {}

    /**
     * @return array{link: ?string, score: int, error: ?string, row: ?array<string, mixed>}
     */
    public function findMeetLink(array $criteria): array
    {
        $baseUrl = rtrim(trim((string) $this->parameters->get('svtxUrl', 'https://svtx.ntt.edu.vn')), '/');
        $username = trim((string) $this->parameters->get('svtxUser', ''));
        $password = (string) $this->parameters->get('svtxPass', '');

        if ($baseUrl === '' || $username === '' || $password === '') {
            return [
                'link' => null,
                'score' => 0,
                'error' => 'Chưa cấu hình tài khoản Cổng LMS Đào tạo Từ xa (SVTX) trong Tham số hệ thống → Trang liên kết.',
                'row' => null,
            ];
        }

        try {
            $clientKey = md5($baseUrl.'|'.$username);
            $client = $this->cachedClients[$clientKey] ?? null;
            if (! $client) {
                $client = $this->authenticate($baseUrl, $username, $password);
                if ($client) {
                    $this->cachedClients[$clientKey] = $client;
                }
            }
            if (! $client) {
                return [
                    'link' => null,
                    'score' => 0,
                    'error' => 'Đăng nhập Cổng LMS Đào tạo Từ xa (SVTX) thất bại. Vui lòng kiểm tra lại tài khoản/mật khẩu.',
                    'row' => null,
                ];
            }

            $dateKey = $clientKey.'|'.trim((string) ($criteria['date'] ?? ''));
            if (! isset($this->cachedSchedulePages[$dateKey])) {
                $this->cachedSchedulePages[$dateKey] = $this->fetchSchedulePage($client, $baseUrl, (string) ($criteria['date'] ?? ''));
            }
            $pageData = $this->cachedSchedulePages[$dateKey];
            $rows = $pageData['rows'];
            if (empty($rows)) {
                return [
                    'link' => null,
                    'score' => 0,
                    'error' => 'Không có buổi học nào có phòng Google Meet trên Cổng SVTX trong ngày đang xem.',
                    'row' => null,
                ];
            }

            $bestRow = $this->pickBestRow($rows, $criteria);
            if (! $bestRow || empty($bestRow['vao_phong_url'])) {
                return [
                    'link' => null,
                    'score' => 0,
                    'error' => 'Không tìm thấy buổi học khớp tiêu chí trên Cổng SVTX.',
                    'row' => null,
                ];
            }

            $meetLink = $this->resolveMeetLink($client, $bestRow['vao_phong_url']);
            if (! $meetLink) {
                return [
                    'link' => null,
                    'score' => 0,
                    'error' => 'Đã thấy buổi học trên SVTX nhưng không trích xuất được Link Google Meet.',
                    'row' => $bestRow,
                ];
            }

            return [
                'link' => $meetLink,
                'score' => (int) ($bestRow['_score'] ?? 10),
                'error' => null,
                'row' => $bestRow,
            ];
        } catch (\Throwable $e) {
            Log::warning('SVTX LMS lookup failed: '.$e->getMessage());

            return [
                'link' => null,
                'score' => 0,
                'error' => 'Không thể kết nối Cổng LMS Đào tạo Từ xa (SVTX): '.$e->getMessage(),
                'row' => null,
            ];
        }
    }

    /**
     * Lấy thông tin chấm công buổi học từ SVTX (hình 2 -> hình 3 Đạt / hình 4 Có thiếu sót + Google Meet).
     *
     * @return array{
     *     success: bool,
     *     status: string,
     *     detail_text: string,
     *     google_meet: string,
     *     deficiency_types: list<string>,
     *     deficiency_note: string,
     *     error: ?string
     * }
     */
    public function fetchAuditInfo(array $criteria): array
    {
        $baseUrl = rtrim(trim((string) $this->parameters->get('svtxUrl', 'https://svtx.ntt.edu.vn')), '/');
        $username = trim((string) $this->parameters->get('svtxUser', ''));
        $password = (string) $this->parameters->get('svtxPass', '');

        if ($baseUrl === '' || $username === '' || $password === '') {
            return $this->auditError('Chưa cấu hình tài khoản Cổng LMS Đào tạo Từ xa (SVTX) trong Tham số hệ thống → Trang liên kết.');
        }

        try {
            $clientKey = md5($baseUrl.'|'.$username);
            $client = $this->cachedClients[$clientKey] ?? null;
            if (! $client) {
                $client = $this->authenticate($baseUrl, $username, $password);
                if ($client) {
                    $this->cachedClients[$clientKey] = $client;
                }
            }
            if (! $client) {
                return $this->auditError('Đăng nhập Cổng SVTX thất bại. Vui lòng kiểm tra lại tài khoản/mật khẩu.');
            }

            $dateKey = $clientKey.'|'.trim((string) ($criteria['date'] ?? ''));
            if (! isset($this->cachedSchedulePages[$dateKey])) {
                $this->cachedSchedulePages[$dateKey] = $this->fetchSchedulePage($client, $baseUrl, (string) ($criteria['date'] ?? ''));
            }
            $pageData = $this->cachedSchedulePages[$dateKey];
            $rows = $pageData['rows'];
            if (empty($rows)) {
                return $this->auditError('Không có buổi học nào trên Cổng SVTX trong ngày đang xem.');
            }

            $bestRow = $this->pickBestRow($rows, $criteria);
            if (! $bestRow) {
                return $this->auditError('Không tìm thấy buổi học khớp lớp/học phần/giảng viên trên Cổng SVTX.');
            }

            $auditResultLabel = trim((string) ($bestRow['audit_result'] ?? ''));
            $tableDeficiencyText = trim((string) ($bestRow['table_deficiency'] ?? ''));
            if ($tableDeficiencyText === '—' || $tableDeficiencyText === '-') {
                $tableDeficiencyText = '';
            }

            $modalInfo = [
                'result' => null,
                'deficiency_types' => [],
                'deficiency_note' => '',
                'google_meet' => '',
            ];

            if (! empty($bestRow['record_key']) && ! empty($pageData['snapshot']) && ! empty($pageData['csrf'])) {
                $modalInfo = $this->fetchAuditModalData(
                    $client,
                    $baseUrl,
                    $pageData['update_uri'],
                    $pageData['csrf'],
                    $pageData['snapshot'],
                    (string) $bestRow['record_key'],
                );
            }

            $resultCode = mb_strtolower(trim((string) ($modalInfo['result'] ?? '')));
            $auditResultLower = mb_strtolower($auditResultLabel);

            $isNotAudited = str_contains($auditResultLower, 'chưa chấm');
            $isDeficient = str_contains($auditResultLower, 'thiếu sót')
                || str_contains($auditResultLower, 'không đạt')
                || ($resultCode !== '' && ! in_array($resultCode, ['ok', 'dat', 'pass', 'passed'], true));
            $isPassed = ! $isNotAudited && ! $isDeficient
                && (str_contains($auditResultLower, 'đạt') || in_array($resultCode, ['ok', 'dat', 'pass', 'passed'], true));

            $googleMeet = trim((string) ($modalInfo['google_meet'] ?? ''));
            $deficiencyTypes = $modalInfo['deficiency_types'] ?? [];
            $deficiencyNote = trim((string) ($modalInfo['deficiency_note'] ?? ''));

            if ($isPassed) {
                return [
                    'success' => true,
                    'status' => 'Đạt',
                    'detail_text' => 'Đạt',
                    'google_meet' => $googleMeet,
                    'deficiency_types' => [],
                    'deficiency_note' => '',
                    'error' => null,
                ];
            }

            if ($isDeficient) {
                $parts = [];
                if (! empty($deficiencyTypes)) {
                    $parts[] = 'Loại thiếu sót: '.implode(', ', $deficiencyTypes);
                } elseif ($tableDeficiencyText !== '') {
                    $parts[] = 'Thiếu sót: '.$tableDeficiencyText;
                }
                if ($deficiencyNote !== '') {
                    $parts[] = 'Nội dung thiếu sót: '.$deficiencyNote;
                }
                if ($googleMeet !== '') {
                    $parts[] = 'Google Meet: '.$googleMeet;
                }

                $detailText = ! empty($parts)
                    ? implode(' | ', $parts)
                    : 'Có thiếu sót';

                return [
                    'success' => true,
                    'status' => 'Có thiếu sót',
                    'detail_text' => $detailText,
                    'google_meet' => $googleMeet,
                    'deficiency_types' => $deficiencyTypes,
                    'deficiency_note' => $deficiencyNote,
                    'error' => null,
                ];
            }

            // Chưa chấm công trên SVTX -> vẫn trả về thông tin Google Meet nếu có
            $pendingText = $googleMeet !== ''
                ? "Chưa chấm trên SVTX | Google Meet: {$googleMeet}"
                : 'Chưa chấm trên SVTX';

            return [
                'success' => true,
                'status' => 'Chưa chấm',
                'detail_text' => $pendingText,
                'google_meet' => $googleMeet,
                'deficiency_types' => [],
                'deficiency_note' => '',
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('SVTX audit info fetch failed: '.$e->getMessage());

            return $this->auditError('Không thể lấy thông tin từ Cổng SVTX: '.$e->getMessage());
        }
    }

    /** @return array<string, mixed> */
    private function auditError(string $message): array
    {
        return [
            'success' => false,
            'status' => '',
            'detail_text' => '',
            'google_meet' => '',
            'deficiency_types' => [],
            'deficiency_note' => '',
            'error' => $message,
        ];
    }

    private function authenticate(string $baseUrl, string $username, string $password): ?Client
    {
        $client = new Client([
            'cookies' => true,
            'verify' => false,
            'timeout' => 25,
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ],
        ]);

        $homeHtml = (string) $client->get($baseUrl)->getBody();
        if (! preg_match('/name="_token"\s+value="([^"]+)"/i', $homeHtml, $mToken)) {
            $loginHtml = (string) $client->get($baseUrl.'/admin/login', ['http_errors' => false])->getBody();
            if (! preg_match('/name="_token"\s+value="([^"]+)"/i', $loginHtml, $mToken)) {
                return null;
            }
        }

        $res = $client->post($baseUrl.'/dang-nhap', [
            'form_params' => [
                '_token' => $mToken[1],
                'username' => $username,
                'password' => $password,
            ],
            'allow_redirects' => ['track_redirects' => true],
            'http_errors' => false,
        ]);

        if ($res->getStatusCode() >= 400) {
            return null;
        }

        $redirects = $res->getHeader('X-Guzzle-Redirect-History');
        $finalUrl = ! empty($redirects) ? (string) end($redirects) : '';
        if (str_contains($finalUrl, '/dang-nhap') || str_contains($finalUrl, '/login')) {
            return null;
        }

        return $client;
    }

    /**
     * @return array{rows: list<array<string, mixed>>, csrf: string, update_uri: string, snapshot: ?string}
     */
    private function fetchSchedulePage(Client $client, string $baseUrl, string $dateInput = ''): array
    {
        $url = $baseUrl.'/admin/cham-cong-lich-hoc';
        $isoDate = $this->normalizeIsoDate($dateInput);
        if ($isoDate !== '') {
            $url .= '?date='.urlencode($isoDate);
        }

        $res = $client->get($url, ['http_errors' => false]);
        if ($res->getStatusCode() >= 400) {
            return ['rows' => [], 'csrf' => '', 'update_uri' => '/livewire/update', 'snapshot' => null];
        }

        $html = (string) $res->getBody();
        $csrf = '';
        if (preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $html, $mCsrf)) {
            $csrf = $mCsrf[1];
        }

        $updateUri = '/livewire/update';
        if (preg_match('/data-update-uri="([^"]+)"/i', $html, $mUri)) {
            $updateUri = $mUri[1];
        }

        $snapshot = null;
        if (preg_match_all('/wire:snapshot="([^"]+)"/i', $html, $mSnaps)) {
            foreach ($mSnaps[1] as $rawSnap) {
                $decoded = html_entity_decode($rawSnap, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (str_contains($decoded, 'tableRecordsPerPage')) {
                    $snapshot = $decoded;
                    break;
                }
            }
        }

        if (! preg_match('/<tbody[\s\S]*?<\/tbody>/i', $html, $tbodyMatch)) {
            return ['rows' => [], 'csrf' => $csrf, 'update_uri' => $updateUri, 'snapshot' => $snapshot];
        }

        preg_match_all('/<tr[^>]*>([\s\S]*?)<\/tr>/i', $tbodyMatch[0], $trMatches);
        $rows = [];

        foreach ($trMatches[1] as $trHtml) {
            preg_match_all('/<td[^>]*>([\s\S]*?)<\/td>/i', $trHtml, $tdMatches);
            $cells = [];
            $vaoPhongUrl = null;
            $recordKey = null;

            foreach ($tdMatches[1] as $tdHtml) {
                $cells[] = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($tdHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if (! $vaoPhongUrl && preg_match('/href="([^"]*\/vao-phong[^"]*)"/i', $tdHtml, $mHref)) {
                    $vaoPhongUrl = html_entity_decode($mHref[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
                if (! $recordKey && preg_match('/recordKey(?:\\\\u0022|&quot;|"):\s*(?:\\\\u0022|&quot;|")(\d+)(?:\\\\u0022|&quot;|")/i', $tdHtml, $mKey)) {
                    $recordKey = $mKey[1];
                }
            }

            if (! $vaoPhongUrl && ! $recordKey) {
                continue;
            }

            // Cột Filament: [0]=checkbox, [1]=STT, [2]=Giờ học, [3]=Trạng thái, [4]=Lớp học phần, [5]=Giảng viên, [6]=Kết quả, [7]=Nội dung thiếu sót
            $rows[] = [
                'time_period' => $cells[2] ?? '',
                'status' => $cells[3] ?? '',
                'course_info' => $cells[4] ?? '',
                'lecturer' => $cells[5] ?? '',
                'audit_result' => $cells[6] ?? '',
                'table_deficiency' => $cells[7] ?? '',
                'vao_phong_url' => $vaoPhongUrl,
                'record_key' => $recordKey,
                'raw_text' => implode(' ', $cells),
            ];
        }

        return [
            'rows' => $rows,
            'csrf' => $csrf,
            'update_uri' => $updateUri,
            'snapshot' => $snapshot,
        ];
    }

    /**
     * @return array{result: ?string, deficiency_types: list<string>, deficiency_note: string, google_meet: string}
     */
    private function fetchAuditModalData(
        Client $client,
        string $baseUrl,
        string $updateUri,
        string $csrf,
        string $snapshot,
        string $recordKey,
    ): array {
        $updateUrl = str_starts_with($updateUri, 'http') ? $updateUri : $baseUrl.$updateUri;

        $res = $client->post($updateUrl, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-Livewire' => 'true',
                'X-CSRF-TOKEN' => $csrf,
            ],
            'json' => [
                '_token' => $csrf,
                'components' => [[
                    'snapshot' => $snapshot,
                    'updates' => (object) [],
                    'calls' => [[
                        'path' => '',
                        'method' => 'mountAction',
                        'params' => ['audit', (object) [], ['recordKey' => $recordKey, 'table' => true]],
                    ]],
                ]],
            ],
            'http_errors' => false,
        ]);

        if ($res->getStatusCode() >= 400) {
            return ['result' => null, 'deficiency_types' => [], 'deficiency_note' => '', 'google_meet' => ''];
        }

        $lwJson = json_decode((string) $res->getBody(), true);
        $modalHtml = (string) ($lwJson['components'][0]['effects']['html'] ?? '');
        $newSnap = json_decode((string) ($lwJson['components'][0]['snapshot'] ?? '{}'), true);

        $formData = $newSnap['data']['mountedActions'][0][0]['data'][0] ?? [];
        $result = isset($formData['result']) ? (string) $formData['result'] : null;
        $deficiencyNote = trim((string) ($formData['deficiency_note'] ?? ''));

        $rawTypeIds = $formData['deficiency_type_ids'][0] ?? [];
        $selectedIds = is_array($rawTypeIds) ? array_map('strval', $rawTypeIds) : [];

        // Trích nhãn checkbox Loại thiếu sót và dòng Google Meet từ HTML modal
        $deficiencyTypes = [];
        if ($modalHtml !== '' && ! empty($selectedIds)) {
            if (preg_match_all('/<input[^>]*type="checkbox"[^>]*value="([^"]+)"[^>]*>[\s\S]{0,400}?<span[^>]*>([\s\S]*?)<\/span>/i', $modalHtml, $mCb, PREG_SET_ORDER)) {
                $labelMap = [];
                foreach ($mCb as $cb) {
                    $val = trim($cb[1]);
                    $lbl = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($cb[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    if ($val !== '' && $lbl !== '') {
                        $labelMap[$val] = $lbl;
                    }
                }
                foreach ($selectedIds as $id) {
                    if (isset($labelMap[$id])) {
                        $deficiencyTypes[] = $labelMap[$id];
                    }
                }
            }
        }

        $googleMeet = '';
        if ($modalHtml !== '') {
            if (preg_match('/Google\s+Meet\s*<\/[^>]+>\s*<[^>]+>([\s\S]*?)<\/[^>]+>/iu', $modalHtml, $mGm)) {
                $googleMeet = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($mGm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            }
        }

        return [
            'result' => $result,
            'deficiency_types' => $deficiencyTypes,
            'deficiency_note' => $deficiencyNote,
            'google_meet' => $googleMeet,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $criteria
     * @return ?array<string, mixed>
     */
    private function pickBestRow(array $rows, array $criteria): ?array
    {
        $class = trim((string) ($criteria['class'] ?? ''));
        $subject = trim((string) ($criteria['subject'] ?? ''));
        $lecturer = trim((string) ($criteria['lecturer'] ?? ''));
        $period = trim((string) ($criteria['period'] ?? ''));

        $subjectCode = '';
        if ($subject !== '') {
            if (preg_match('/^([A-Z0-9]{4,})\s*-/i', $subject, $m)) {
                $subjectCode = $m[1];
            } elseif (preg_match('/\b(\d{6,})\b/', $subject, $m)) {
                $subjectCode = $m[1];
            }
        }

        $compact = static fn (string $s): string => mb_strtolower((string) preg_replace('/[\s\-_.,]+/u', '', $s));
        $classCompact = $class !== '' ? $compact($class) : '';
        $subjectCodeCompact = $subjectCode !== '' ? $compact($subjectCode) : '';
        $lecturerLower = mb_strtolower($lecturer);
        $subjectName = trim((string) preg_replace('/^[A-Z0-9]+\s*-\s*/i', '', $subject));
        $subjectNameLower = mb_strtolower($subjectName);

        $periodStart = '';
        if (preg_match('/(\d+)/', $period, $mP)) {
            $periodStart = $mP[1];
        }

        $best = null;
        $bestScore = -1;

        foreach ($rows as $row) {
            $score = 0;
            $haystackCompact = $compact($row['course_info'].' '.$row['lecturer'].' '.$row['raw_text']);
            $courseLower = mb_strtolower($row['course_info']);
            $rowLecturerLower = mb_strtolower($row['lecturer']);

            if ($subjectCodeCompact !== '' && str_contains($haystackCompact, $subjectCodeCompact)) {
                $score += 60;
            }
            if ($classCompact !== '' && str_contains($haystackCompact, $classCompact)) {
                $score += 50;
            }
            if ($subjectNameLower !== '' && mb_strlen($subjectNameLower) >= 4 && str_contains($courseLower, $subjectNameLower)) {
                $score += 35;
            }
            if ($lecturerLower !== '' && $rowLecturerLower !== '') {
                if (str_contains($rowLecturerLower, $lecturerLower) || str_contains($lecturerLower, $rowLecturerLower)) {
                    $score += 30;
                }
            }
            if ($periodStart !== '' && preg_match('/Tiết\s*'.$periodStart.'\b/iu', $row['time_period'])) {
                $score += 15;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $row;
                $best['_score'] = $score;
            }
        }

        if ($bestScore > 0) {
            return $best;
        }

        // Nếu cả ngày chỉ có đúng 1 buổi học trên SVTX và tiêu chí khớp nhẹ/không xung đột -> trả về luôn để hỗ trợ tìm nhanh
        if (count($rows) === 1 && $class === '' && $lecturer === '' && $subject === '') {
            $rows[0]['_score'] = 1;

            return $rows[0];
        }

        return null;
    }

    private function resolveMeetLink(Client $client, string $vaoPhongUrl): ?string
    {
        $res = $client->get($vaoPhongUrl, [
            'allow_redirects' => false,
            'http_errors' => false,
        ]);

        $location = trim($res->getHeaderLine('Location'));
        if ($location !== '' && preg_match('/https:\/\/meet\.google\.com\/[a-z0-9\-]+/i', $location, $m)) {
            return $m[0];
        }

        $body = (string) $res->getBody();
        if (preg_match('/https:\/\/meet\.google\.com\/[a-z0-9\-]+/i', $body, $m)) {
            return $m[0];
        }

        return null;
    }

    private function normalizeIsoDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw)) {
            return $raw;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $raw, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return '';
    }
}

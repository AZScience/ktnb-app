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
            $bestRow = ! empty($rows) ? $this->pickBestRow($rows, $criteria) : null;

            // Nếu chưa thấy trên trang hiện tại (do phân trang hoặc filter ngày trên SVTX), thử tìm bằng Livewire tableSearch
            if (! $bestRow && ! empty($pageData['snapshot']) && ! empty($pageData['csrf'])) {
                $searched = $this->searchRowViaLivewire($client, $baseUrl, $pageData, $criteria);
                if ($searched !== null) {
                    $bestRow = $searched['row'];
                    $pageData = $searched['pageData'];
                }
            }

            if (empty($rows) && ! $bestRow) {
                return [
                    'link' => null,
                    'score' => 0,
                    'error' => 'Không có buổi học nào có phòng Google Meet trên Cổng SVTX trong ngày đang xem.',
                    'row' => null,
                ];
            }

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
            $bestRow = ! empty($rows) ? $this->pickBestRow($rows, $criteria) : null;

            // Nếu chưa thấy trên trang hiện tại (do phân trang hoặc filter ngày trên SVTX), thử tìm bằng Livewire tableSearch
            if (! $bestRow && ! empty($pageData['snapshot']) && ! empty($pageData['csrf'])) {
                $searched = $this->searchRowViaLivewire($client, $baseUrl, $pageData, $criteria);
                if ($searched !== null) {
                    $bestRow = $searched['row'];
                    $pageData = $searched['pageData'];
                }
            }

            if (empty($rows) && ! $bestRow) {
                return $this->auditError('Không có buổi học nào trên Cổng SVTX trong ngày đang xem.');
            }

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
                    (string) ($bestRow['audit_action'] ?? 'audit'),
                );
            }

            $resultCode = mb_strtolower(trim((string) ($modalInfo['result'] ?? '')));
            $auditResultLower = mb_strtolower($auditResultLabel);

            $googleMeet = trim((string) ($modalInfo['google_meet'] ?? ''));
            $deficiencyTypes = $modalInfo['deficiency_types'] ?? [];
            $deficiencyNote = trim((string) ($modalInfo['deficiency_note'] ?? ''));

            // Trên bảng SVTX, cột Kết quả ghi trực tiếp dạng "Có thiếu sót Kết thúc sớm" -> trích Loại thiếu sót nếu modal chưa có
            if (empty($deficiencyTypes) && $auditResultLabel !== '') {
                $afterPrefix = trim((string) preg_replace('/^(?:có\s+thiếu\s+sót|thiếu\s+sót|không\s+đạt)\s*[:\-–|]*\s*/iu', '', $auditResultLabel));
                if ($afterPrefix !== '' && mb_strtolower($afterPrefix, 'UTF-8') !== mb_strtolower($auditResultLabel, 'UTF-8')) {
                    $deficiencyTypes[] = $afterPrefix;
                }
            }

            $hasDeficiencyData = ! empty($deficiencyTypes) || $deficiencyNote !== '' || $tableDeficiencyText !== '';
            $isPassedCode = in_array($resultCode, ['ok', 'dat', 'đạt', 'pass', 'passed', '1', 'true'], true);
            $isDeficientCode = $resultCode !== '' && ! $isPassedCode && ! in_array($resultCode, ['pending', 'none', 'null', 'chua_cham', 'chưa chấm'], true);

            $isDeficient = $hasDeficiencyData
                || $isDeficientCode
                || str_contains($auditResultLower, 'thiếu sót')
                || str_contains($auditResultLower, 'không đạt');
            $isNotAudited = ! $isDeficient
                && ! $isPassedCode
                && ($auditResultLower === '' || str_contains($auditResultLower, 'chưa chấm'));
            $isPassed = ! $isDeficient && ! $isNotAudited
                && ($isPassedCode || str_contains($auditResultLower, 'đạt'));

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
                $effectiveNote = $deficiencyNote !== '' ? $deficiencyNote : $tableDeficiencyText;
                $typeSummary = ! empty($deficiencyTypes) ? implode(', ', $deficiencyTypes) : '';

                if ($typeSummary !== '' && $effectiveNote !== '') {
                    $detailText = "Có thiếu sót: {$typeSummary} ({$effectiveNote})";
                } elseif ($typeSummary !== '') {
                    $detailText = "Có thiếu sót: {$typeSummary}";
                } elseif ($effectiveNote !== '') {
                    $detailText = "Có thiếu sót: {$effectiveNote}";
                } else {
                    $detailText = 'Có thiếu sót';
                }

                return [
                    'success' => true,
                    'status' => 'Có thiếu sót',
                    'detail_text' => $detailText,
                    'google_meet' => $googleMeet,
                    'deficiency_types' => $deficiencyTypes,
                    'deficiency_note' => $effectiveNote,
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

        // Nếu SVTX đang hiển thị khác ngày yêu cầu (do Filament lọc ngày bằng Livewire property/tableFilters thay vì ?date=...)
        // -> tự động gửi Livewire update để chuyển đúng ngày.
        if ($snapshot !== null && $csrf !== '' && $isoDate !== '') {
            $snapArr = json_decode($snapshot, true);
            $snapData = is_array($snapArr['data'] ?? null) ? $snapArr['data'] : [];
            $updates = $this->findDateUpdatePaths($snapData, $isoDate);

            if (! empty($updates)) {
                $lwUpdated = $this->postLivewireUpdate($client, $baseUrl, $updateUri, $csrf, $snapshot, $updates);
                if ($lwUpdated['html'] !== '') {
                    $html = $lwUpdated['html'];
                }
                if ($lwUpdated['snapshot'] !== null) {
                    $snapshot = $lwUpdated['snapshot'];
                }
            }
        }

        $rows = $this->parseScheduleRowsFromHtml($html);

        return [
            'rows' => $rows,
            'csrf' => $csrf,
            'update_uri' => $updateUri,
            'snapshot' => $snapshot,
        ];
    }

    /**
     * Tách bảng lịch học SVTX từ HTML (dùng chung cho GET ban đầu và Livewire update).
     *
     * @return list<array<string, mixed>>
     */
    private function parseScheduleRowsFromHtml(string $html): array
    {
        if (! preg_match('/<tbody[\s\S]*?<\/tbody>/i', $html, $tbodyMatch)) {
            return [];
        }

        // Tự động nhận diện vị trí cột từ <thead> để không bị lệch khi Filament thêm/bớt cột
        $colIdx = [
            'time_period' => 2,
            'status' => 3,
            'course_info' => 4,
            'lecturer' => 5,
            'audit_result' => 6,
            'table_deficiency' => 7,
        ];
        if (preg_match('/<thead[\s\S]*?<\/thead>/i', $html, $theadMatch)) {
            preg_match_all('/<th[^>]*>([\s\S]*?)<\/th>/i', $theadMatch[0], $thMatches);
            foreach ($thMatches[1] as $idx => $thHtml) {
                $hdr = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($thHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 'UTF-8');
                if ($hdr === '') {
                    continue;
                }
                if (str_contains($hdr, 'giờ học') || str_contains($hdr, 'thời gian') || str_contains($hdr, 'tiết')) {
                    $colIdx['time_period'] = $idx;
                } elseif (str_contains($hdr, 'trạng thái')) {
                    $colIdx['status'] = $idx;
                } elseif (str_contains($hdr, 'lớp') || str_contains($hdr, 'học phần') || str_contains($hdr, 'môn học')) {
                    $colIdx['course_info'] = $idx;
                } elseif (str_contains($hdr, 'giảng viên')) {
                    $colIdx['lecturer'] = $idx;
                } elseif (str_contains($hdr, 'kết quả')) {
                    $colIdx['audit_result'] = $idx;
                } elseif (str_contains($hdr, 'thiếu sót') || str_contains($hdr, 'ghi chú')) {
                    $colIdx['table_deficiency'] = $idx;
                }
            }
        }

        preg_match_all('/<tr[^>]*>([\s\S]*?)<\/tr>/i', $tbodyMatch[0], $trMatches);
        $rows = [];

        foreach ($trMatches[1] as $trHtml) {
            preg_match_all('/<td[^>]*>([\s\S]*?)<\/td>/i', $trHtml, $tdMatches);
            $cells = [];
            $vaoPhongUrl = null;
            $recordKey = null;
            $auditAction = 'audit';

            foreach ($tdMatches[1] as $tdHtml) {
                $cells[] = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($tdHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if (! $vaoPhongUrl && preg_match('/href="([^"]*\/vao-phong[^"]*)"/i', $tdHtml, $mHref)) {
                    $vaoPhongUrl = html_entity_decode($mHref[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
                // Ưu tiên bắt đúng recordKey của nút action 'audit' (chấm công)
                if (preg_match('/(?:mountAction|mountTableAction)\s*\(\s*(?:\\\\u0027|&#039;|&apos;|[\'"])audit(?:\\\\u0027|&#039;|&apos;|[\'"])[\s\S]{0,200}?recordKey(?:\\\\u0022|&quot;|"):\s*(?:\\\\u0022|&quot;|")(\d+)(?:\\\\u0022|&quot;|")/i', $tdHtml, $mAuditKey)) {
                    $auditAction = 'audit';
                    $recordKey = $mAuditKey[1];
                } elseif (! $recordKey && preg_match('/recordKey(?:\\\\u0022|&quot;|"):\s*(?:\\\\u0022|&quot;|")(\d+)(?:\\\\u0022|&quot;|")/i', $tdHtml, $mKey)) {
                    $recordKey = $mKey[1];
                } elseif (! $recordKey && preg_match('/mountTableAction\s*\(\s*[\'"]audit[\'"]\s*,\s*[\'"]?(\d+)[\'"]?\s*\)/i', $tdHtml, $mKey2)) {
                    $auditAction = 'audit';
                    $recordKey = $mKey2[1];
                }
            }

            if (! $vaoPhongUrl && ! $recordKey) {
                continue;
            }

            $auditResult = $cells[$colIdx['audit_result']] ?? '';
            if ($auditResult === '') {
                // Dự phòng quét tất cả các ô trong dòng nếu chỉ số cột bị lệch
                foreach ($cells as $cVal) {
                    $cLow = mb_strtolower($cVal, 'UTF-8');
                    if (str_contains($cLow, 'thiếu sót') || str_contains($cLow, 'chưa chấm') || $cLow === 'đạt') {
                        $auditResult = $cVal;
                        break;
                    }
                }
            }

            $rows[] = [
                'time_period' => $cells[$colIdx['time_period']] ?? '',
                'status' => $cells[$colIdx['status']] ?? '',
                'course_info' => $cells[$colIdx['course_info']] ?? '',
                'lecturer' => $cells[$colIdx['lecturer']] ?? '',
                'audit_result' => $auditResult,
                'table_deficiency' => $cells[$colIdx['table_deficiency']] ?? '',
                'vao_phong_url' => $vaoPhongUrl,
                'record_key' => $recordKey,
                'audit_action' => $auditAction,
                'raw_text' => implode(' ', $cells),
            ];
        }

        return $rows;
    }

    /**
     * Tìm kiếm trực tiếp trên bảng SVTX bằng Livewire tableSearch khi trang có nhiều dòng / phân trang.
     *
     * @param  array<string, mixed>  $pageData
     * @param  array<string, mixed>  $criteria
     * @return ?array{row: array<string, mixed>, pageData: array<string, mixed>}
     */
    private function searchRowViaLivewire(Client $client, string $baseUrl, array $pageData, array $criteria): ?array
    {
        $class = trim((string) ($criteria['class'] ?? ''));
        $subject = trim((string) ($criteria['subject'] ?? ''));
        $lecturer = trim((string) ($criteria['lecturer'] ?? ''));

        $subjectCode = '';
        if ($subject !== '' && preg_match('/\b(\d{6,})\b/', $subject, $mCode)) {
            $subjectCode = $mCode[1];
        }

        $terms = array_values(array_filter(array_unique([$subjectCode, $class, $lecturer])));
        if (empty($terms)) {
            return null;
        }

        $currentSnapshot = (string) $pageData['snapshot'];
        foreach (array_slice($terms, 0, 2) as $term) {
            $lw = $this->postLivewireUpdate(
                $client,
                $baseUrl,
                (string) $pageData['update_uri'],
                (string) $pageData['csrf'],
                $currentSnapshot,
                ['tableSearch' => $term]
            );
            if ($lw['snapshot'] !== null) {
                $currentSnapshot = $lw['snapshot'];
            }
            if ($lw['html'] === '') {
                continue;
            }
            $searchedRows = $this->parseScheduleRowsFromHtml($lw['html']);
            $best = $this->pickBestRow($searchedRows, $criteria);
            if ($best !== null) {
                return [
                    'row' => $best,
                    'pageData' => array_merge($pageData, [
                        'rows' => $searchedRows,
                        'snapshot' => $currentSnapshot,
                    ]),
                ];
            }
        }

        return null;
    }

    /**
     * Gửi request cập nhật state (đổi ngày / mở rộng số dòng / tableSearch) lên Livewire endpoint của SVTX.
     *
     * @param  array<string, mixed>  $updates
     * @return array{html: string, snapshot: ?string}
     */
    private function postLivewireUpdate(
        Client $client,
        string $baseUrl,
        string $updateUri,
        string $csrf,
        string $snapshot,
        array $updates,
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
                    'updates' => $updates,
                    'calls' => [],
                ]],
            ],
            'http_errors' => false,
        ]);

        if ($res->getStatusCode() >= 400) {
            return ['html' => '', 'snapshot' => null];
        }

        $lwJson = json_decode((string) $res->getBody(), true);
        $html = (string) ($lwJson['components'][0]['effects']['html'] ?? '');
        $nextSnap = isset($lwJson['components'][0]['snapshot']) && is_string($lwJson['components'][0]['snapshot'])
            ? $lwJson['components'][0]['snapshot']
            : null;

        return [
            'html' => $html,
            'snapshot' => $nextSnap,
        ];
    }

    /**
     * Dò đệ quy trong Livewire snapshot data mọi trường đang lưu ngày YYYY-MM-DD (hoặc tên chứa date/ngay)
     * khác với $targetIsoDate để tạo mảng updates đúng dot-path của Livewire v3.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function findDateUpdatePaths(array $data, string $targetIsoDate, string $prefix = '', int $depth = 0): array
    {
        if ($depth > 4) {
            return [];
        }

        $updates = [];
        foreach ($data as $key => $val) {
            if (! is_string($key) || str_starts_with($key, 'mounted')) {
                continue;
            }
            $path = $prefix === '' ? $key : $prefix.'.'.$key;
            $keyLower = strtolower($key);

            // Livewire v3 bọc array dưới dạng tuple [assocArray, ['s' => 'arr']]
            if (is_array($val) && array_key_exists(0, $val) && is_array($val[0]) && isset($val[1]['s'])) {
                $val = $val[0];
            }

            if (is_string($val)) {
                $trimmed = trim($val);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) && $trimmed !== $targetIsoDate) {
                    $updates[$path] = $targetIsoDate;
                }
            } elseif (is_array($val) && ($depth === 0 ? ($key === 'tableFilters' || str_contains($keyLower, 'date') || str_contains($keyLower, 'ngay') || str_contains($keyLower, 'filter')) : true)) {
                $updates = array_merge($updates, $this->findDateUpdatePaths($val, $targetIsoDate, $path, $depth + 1));
            }
        }

        return $updates;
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
        string $actionName = 'audit',
    ): array {
        $updateUrl = str_starts_with($updateUri, 'http') ? $updateUri : $baseUrl.$updateUri;
        $actionName = trim($actionName) !== '' ? trim($actionName) : 'audit';

        // Thử lần lượt các chuẩn gọi modal action của Filament (ưu tiên chuẩn {} đã kiểm chứng trên SVTX)
        $callAttempts = [
            [
                'path' => '',
                'method' => 'mountAction',
                'params' => [$actionName, (object) [], ['recordKey' => $recordKey, 'table' => true]],
            ],
            [
                'path' => '',
                'method' => 'mountAction',
                'params' => [$actionName, [], ['recordKey' => $recordKey, 'table' => true]],
            ],
            [
                'path' => '',
                'method' => 'mountTableAction',
                'params' => [$actionName, $recordKey],
            ],
        ];

        $modalHtml = '';
        $newSnap = [];

        foreach ($callAttempts as $call) {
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
                        'calls' => [$call],
                    ]],
                ],
                'http_errors' => false,
            ]);

            if ($res->getStatusCode() >= 400) {
                continue;
            }

            $lwJson = json_decode((string) $res->getBody(), true);
            $candidateHtml = (string) ($lwJson['components'][0]['effects']['html'] ?? '');
            $candidateSnap = json_decode((string) ($lwJson['components'][0]['snapshot'] ?? '{}'), true);

            if ($candidateHtml !== '' || ! empty($candidateSnap)) {
                $modalHtml = $candidateHtml;
                $newSnap = is_array($candidateSnap) ? $candidateSnap : [];
                $hasAuditForm = $modalHtml !== '' && (
                    str_contains($modalHtml, 'Kết quả chấm')
                    || (str_contains($modalHtml, 'type="radio"') && str_contains($modalHtml, '<textarea'))
                );
                if ($hasAuditForm) {
                    break;
                }
            }
        }

        if ($modalHtml === '' && empty($newSnap)) {
            return ['result' => null, 'deficiency_types' => [], 'deficiency_note' => '', 'google_meet' => ''];
        }

        // Tầng 1: ưu tiên cấu trúc Filament v4 đã kiểm chứng trên SVTX, sau đó fallback tìm đệ quy
        $directFormData = $newSnap['data']['mountedActions'][0][0]['data'][0] ?? null;
        if (is_array($directFormData) && ! empty($directFormData)) {
            $formData = $this->unwrapLivewireValue($directFormData);
            if (! is_array($formData)) {
                $formData = [];
            }
        } else {
            $unwrappedSnapData = $this->unwrapLivewireValue($newSnap['data'] ?? []);
            $formData = is_array($unwrappedSnapData) ? $this->findAuditFormData($unwrappedSnapData) : [];
        }

        $result = isset($formData['result']) && is_scalar($formData['result']) ? (string) $formData['result'] : null;
        $deficiencyNote = isset($formData['deficiency_note']) && is_scalar($formData['deficiency_note'])
            ? trim((string) $formData['deficiency_note'])
            : '';

        // Tầng 2: đọc trực tiếp từ HTML Modal kết hợp với $formData đã bung
        $deficiencyTypes = [];
        if ($modalHtml !== '') {
            // 2a. Bóc radio "Kết quả chấm" đang được checked nếu snapshot chưa lấy được
            if ($result === null || $result === '') {
                if (preg_match_all('/<input[^>]*type="radio"[^>]*>/i', $modalHtml, $mRadios, PREG_OFFSET_CAPTURE)) {
                    foreach ($mRadios[0] as $rMatch) {
                        $tag = $rMatch[0];
                        if (! preg_match('/\bchecked\b/i', $tag)) {
                            continue;
                        }
                        if (preg_match('/value="([^"]*)"/i', $tag, $mVal)) {
                            $result = trim($mVal[1]);
                            break;
                        }
                    }
                }
            }

            // 2b. Bóc checkbox "Loại thiếu sót" bằng DOMDocument/DOMXPath (hỗ trợ cả <label><input></label> lẫn <input id=...><label for=...>)
            $deficiencyTypes = $this->extractModalDeficiencyTypes($modalHtml, $formData);

            // 2c. Bóc nội dung <textarea> "Nội dung thiếu sót" nếu snapshot chưa lấy được
            if ($deficiencyNote === '') {
                if (preg_match('/<textarea[^>]*(?:deficiency_note|thieu_sot|note)[^>]*>([\s\S]*?)<\/textarea>/i', $modalHtml, $mTa)
                    || preg_match('/<textarea[^>]*>([\s\S]*?)<\/textarea>/i', $modalHtml, $mTa)) {
                    $taVal = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($mTa[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    if ($taVal !== '') {
                        $deficiencyNote = $taVal;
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
     * Tìm đệ quy mảng chứa dữ liệu form chấm công (result / deficiency_note / deficiency_type_ids / ...)
     * trong Livewire snapshot đã bung, bất chấp khác biệt cấu trúc giữa Filament v3 và v4.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private function findAuditFormData(array $data, int $depth = 0): array
    {
        if ($depth > 8) {
            return [];
        }

        // Bỏ qua tableFilters (vì tableFilters cũng có key 'result' dạng ['value' => null])
        if (isset($data['org_unit_id']) || isset($data['live_state'])) {
            return [];
        }

        foreach (['deficiency_type_ids', 'deficiency_types', 'deficiency_note', 'loai_thieu_sot'] as $markerKey) {
            if (array_key_exists($markerKey, $data)) {
                return $data;
            }
        }
        if (array_key_exists('result', $data) && (is_scalar($data['result']) || $data['result'] === null)) {
            return $data;
        }

        // Ưu tiên tìm trong các nhánh mounted* trước
        foreach (['mountedActions', 'mountedTableActionsData', 'mountedActionsData'] as $priorityKey) {
            if (isset($data[$priorityKey]) && is_array($data[$priorityKey])) {
                $found = $this->findAuditFormData($data[$priorityKey], $depth + 1);
                if (! empty($found)) {
                    return $found;
                }
            }
        }

        foreach ($data as $k => $val) {
            if ($k === 'tableFilters' || $k === 'tableColumns') {
                continue;
            }
            if (is_array($val)) {
                $found = $this->findAuditFormData($val, $depth + 1);
                if (! empty($found)) {
                    return $found;
                }
            }
        }

        return [];
    }

    /**
     * Bung đệ quy cấu trúc tuple [value, ['s' => ...]] của Livewire v3 snapshot.
     */
    private function unwrapLivewireValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_key_exists(0, $value) && array_key_exists(1, $value) && is_array($value[1]) && isset($value[1]['s'])) {
            return $this->unwrapLivewireValue($value[0]);
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = $this->unwrapLivewireValue($v);
        }

        return $out;
    }

    /**
     * Trích danh sách nhãn "Loại thiếu sót" đang được chọn trong modal SVTX bằng DOMDocument/DOMXPath:
     * hỗ trợ mọi kiểu bố cục checkbox (<label><input></label>, <input id=...><label for=...>, input + sibling)
     * và đối chiếu với $formData (Livewire snapshot) lẫn thuộc tính checked.
     *
     * @param  array<string, mixed>  $formData
     * @return list<string>
     */
    private function extractModalDeficiencyTypes(string $modalHtml, array $formData): array
    {
        $labelMap = [];
        $checkedLabels = [];
        $modelKeys = [];

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$modalHtml, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new \DOMXPath($dom);

        // Bản đồ <label for="id"> -> text
        $labelByFor = [];
        $allLabels = $xpath->query('//label[@for]');
        if ($allLabels) {
            foreach ($allLabels as $lblNode) {
                if (! ($lblNode instanceof \DOMElement)) {
                    continue;
                }
                $forId = trim((string) $lblNode->getAttribute('for'));
                $txt = trim((string) preg_replace('/\s+/u', ' ', (string) $lblNode->textContent));
                if ($forId !== '' && $txt !== '') {
                    $labelByFor[$forId] = $txt;
                }
            }
        }

        $checkboxes = $xpath->query('//input[@type="checkbox"]');
        if ($checkboxes) {
            foreach ($checkboxes as $cb) {
                if (! ($cb instanceof \DOMElement)) {
                    continue;
                }

                // 1. Lấy nhãn của checkbox theo 3 cách: <label> cha, <label for="id">, hoặc sibling/parent text
                $lbl = '';
                $ancestorLabel = $xpath->query('ancestor::label[1]', $cb);
                if ($ancestorLabel && $ancestorLabel->length > 0) {
                    $lbl = trim((string) preg_replace('/\s+/u', ' ', (string) $ancestorLabel->item(0)?->textContent));
                }
                if ($lbl === '') {
                    $cbId = trim((string) $cb->getAttribute('id'));
                    if ($cbId !== '' && isset($labelByFor[$cbId])) {
                        $lbl = $labelByFor[$cbId];
                    }
                }
                if ($lbl === '' && $cb->parentNode instanceof \DOMElement) {
                    $lbl = trim((string) preg_replace('/\s+/u', ' ', (string) $cb->parentNode->textContent));
                }

                if ($lbl === '' || mb_strlen($lbl, 'UTF-8') > 120) {
                    continue;
                }

                $val = trim((string) $cb->getAttribute('value'));
                if ($val !== '') {
                    $labelMap[$val] = $lbl;
                }

                // Đọc tên field từ wire:model*, x-model*, hoặc name (dùng nodeName để giữ nguyên prefix wire:)
                foreach ($cb->attributes as $attr) {
                    $attrName = strtolower((string) $attr->nodeName);
                    if (str_starts_with($attrName, 'wire:model') || str_starts_with($attrName, 'x-model') || $attrName === 'model' || $attrName === 'name') {
                        $attrVal = trim((string) $attr->value);
                        $attrVal = preg_replace('/\[\]$/', '', $attrVal) ?? $attrVal;
                        $parts = explode('.', $attrVal);
                        $lastKey = end($parts);
                        if (is_string($lastKey) && $lastKey !== '') {
                            $modelKeys[$lastKey] = true;
                        }
                    }
                }

                if ($cb->hasAttribute('checked')) {
                    $checkedLabels[] = $lbl;
                }
            }
        }

        // Fallback regex trực tiếp theo chuẩn Filament CheckboxList nếu DOMDocument bỏ sót
        if (empty($labelMap) && preg_match_all('/<input[^>]*type="checkbox"[^>]*value="([^"]+)"[^>]*>[\s\S]{0,400}?<span[^>]*>([\s\S]*?)<\/span>/i', $modalHtml, $mCb, PREG_SET_ORDER)) {
            foreach ($mCb as $cb) {
                $val = trim($cb[1]);
                $lbl = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($cb[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if ($val !== '' && $lbl !== '') {
                    $labelMap[$val] = $lbl;
                }
            }
        }

        // Gom tất cả giá trị đang được chọn từ $formData theo tên key model hoặc các key thiếu sót phổ biến
        $selectedValues = [];
        $candidateKeys = array_values(array_unique(array_merge(
            array_keys($modelKeys),
            ['deficiency_type_ids', 'deficiency_types', 'deficiencies', 'deficiency_codes', 'loai_thieu_sot', 'issue_types']
        )));

        foreach ($candidateKeys as $k) {
            if (! array_key_exists($k, $formData)) {
                continue;
            }
            $val = $formData[$k];
            if (is_array($val)) {
                foreach ($val as $itemKey => $itemVal) {
                    if (is_bool($itemVal)) {
                        if ($itemVal === true && is_scalar($itemKey)) {
                            $selectedValues[] = (string) $itemKey;
                        }
                    } elseif (is_scalar($itemVal) && (string) $itemVal !== '') {
                        $selectedValues[] = (string) $itemVal;
                    }
                }
            } elseif (is_scalar($val) && trim((string) $val) !== '') {
                $selectedValues[] = trim((string) $val);
            }
        }

        // Dự phòng: quét mọi mảng trong $formData có phần tử khớp với $labelMap
        if (empty($selectedValues) && ! empty($labelMap)) {
            foreach ($formData as $val) {
                if (! is_array($val)) {
                    continue;
                }
                foreach ($val as $itemKey => $itemVal) {
                    if (is_bool($itemVal) && $itemVal === true && isset($labelMap[(string) $itemKey])) {
                        $selectedValues[] = (string) $itemKey;
                    } elseif (is_scalar($itemVal) && isset($labelMap[(string) $itemVal])) {
                        $selectedValues[] = (string) $itemVal;
                    }
                }
            }
        }

        $result = [];
        // Bản đồ slug/mã phổ biến trên SVTX nếu $labelMap chưa có
        $slugFallbackMap = [
            'late' => 'Vào lớp trễ',
            'vao_lop_tre' => 'Vào lớp trễ',
            'early_end' => 'Kết thúc sớm',
            'end_early' => 'Kết thúc sớm',
            'ket_thuc_som' => 'Kết thúc sớm',
            'absent' => 'Vắng không báo',
            'vang_khong_bao' => 'Vắng không báo',
            'no_room' => 'Không mở phòng / sai phòng',
            'wrong_room' => 'Không mở phòng / sai phòng',
            'substitute' => 'Người khác dạy thay',
            'day_thay' => 'Người khác dạy thay',
            'wrong_content' => 'Không đúng nội dung',
            'other' => 'Khác',
            'khac' => 'Khác',
        ];
        foreach (array_values(array_unique($selectedValues)) as $val) {
            $mapped = $labelMap[$val] ?? $slugFallbackMap[strtolower($val)] ?? null;
            if ($mapped !== null && ! in_array($mapped, $result, true)) {
                $result[] = $mapped;
            }
        }
        foreach ($checkedLabels as $lbl) {
            if (! in_array($lbl, $result, true)) {
                $result[] = $lbl;
            }
        }

        return $result;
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
            if ($periodStart !== '') {
                $pNum = (int) $periodStart;
                $timeText = (string) ($row['time_period'] ?? '');
                if (preg_match('/Tiết\s*'.$pNum.'\b/iu', $timeText) || preg_match('/\b'.$pNum.'\s*[-–→>]/u', $timeText)) {
                    $score += 20;
                } elseif (preg_match('/(\d{1,2})[:h](\d{2})/i', $timeText, $mHour)) {
                    $hour = (int) $mHour[1];
                    $sameShift = ($pNum >= 1 && $pNum <= 6 && $hour >= 6 && $hour < 12)
                        || ($pNum >= 7 && $pNum <= 12 && $hour >= 12 && $hour < 17)
                        || ($pNum >= 13 && $hour >= 17);
                    if ($sameShift) {
                        $score += 15;
                    }
                }
            }

            // Nếu 2 dòng khớp ngang điểm (cùng lớp/môn/GV trong ngày), ưu tiên dòng đã có kết quả chấm công trên SVTX
            $rowAuditLower = mb_strtolower(trim((string) ($row['audit_result'] ?? '')), 'UTF-8');
            $rowHasAudit = $rowAuditLower !== '' && ! str_contains($rowAuditLower, 'chưa chấm');
            $bestAuditLower = $best !== null ? mb_strtolower(trim((string) ($best['audit_result'] ?? '')), 'UTF-8') : '';
            $bestHasAudit = $bestAuditLower !== '' && ! str_contains($bestAuditLower, 'chưa chấm');

            if ($score > $bestScore || ($score === $bestScore && $score > 0 && $rowHasAudit && ! $bestHasAudit)) {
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

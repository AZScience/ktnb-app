<?php

namespace App\Services;

use App\Models\Lecturer;
use App\Models\SystemParameter;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

class SmartMeetLinkFinderService
{
    private const DEFAULT_GAS_URL = 'https://script.google.com/macros/s/AKfycbweR0p-OLIZ6gy2Gb_xcv3PGZnIHKSD1RubNU_WKWZRj_fMNj-v0cT00OxotjN1J64d/exec';

    /**
     * Các deployment ID Google Apps Script phiên bản cũ (trả kết quả kém chính xác / không bóc HTML) — luôn bỏ qua.
     *
     * @var array<int, string>
     */
    private const LEGACY_GAS_IDS = [
        'AKfycbw77uNuc7eaLFp_6gB7YLhiycfizYjSgbuAPf5nnYSX_H3ZoakjlklmVUzi8kshL9KM',
        'AKfycbwyueknfK7TtzzbdSTF_6s-e-DRsHrwTz-kH0Wc65Tc9Rz3JMmiU8oKQPFduoaQEAi5',
    ];

    /** @var array<string, Client> */
    private array $lcmsClients = [];

    /** @var array<string, array<int, string>> */
    private array $lecturerEmailCache = [];

    /** @var array<int, array{id: string, name_norm: string, dept_norm: string, emails: array<int, string>}>|null */
    private ?array $lecturerDirectory = null;

    /**
     * Những đường dẫn không phải phòng họp Google Meet thực tế.
     *
     * @var array<int, string>
     */
    private const IGNORED_MEET_SLUGS = [
        'about',
        'landing',
        'get-started',
        'intl',
        'new',
        'calling',
        'download',
        'pricing',
        'plans',
        'whoops',
        'error',
        'tools',
        'help',
        'support',
    ];

    /**
     * Tìm kiếm link Google Meet từ Email (GAS + chuẩn hóa + fallback IMAP HTML).
     *
     * @param  array<string, mixed>  $context
     * @return array{link: ?string, score: int, matched_label: ?string, error: ?string}
     */
    public function findFromEmail(array $context): array
    {
        // Luôn sử dụng URL Google Apps Script v2 mới nhất (tránh bị giá trị gasEmailUrl cũ trong DB kéo về bản cũ)
        $gasUrl = self::DEFAULT_GAS_URL;
        $gasError = null;

        // Chuẩn hóa chuỗi tiết học (vd: "12 → 16", "12 -> 16", "12 – 16" -> "12-16")
        $rawPeriod = trim((string) ($context['period'] ?? ''));
        $normalizedPeriod = preg_replace('/\s*(?:->|→|–|—|-)\s*/u', '-', $rawPeriod) ?? $rawPeriod;
        $context['period'] = $normalizedPeriod;

        $resolvedEmails = $this->resolveLecturerEmails($context);
        $dbEmails = $resolvedEmails['db'];
        $inferredEmails = $resolvedEmails['inferred'];
        $allLecturerEmails = array_values(array_unique(array_merge($dbEmails, $inferredEmails)));
        $context['lecturer_emails'] = $allLecturerEmails;
        $primaryLecturerEmail = $dbEmails[0] ?? ($inferredEmails[0] ?? '');

        $cleanLecturer = $this->stripLecturerTitles((string) ($context['lecturer'] ?? ''));
        $subjectStr = trim((string) ($context['subject'] ?? $context['content'] ?? ''));
        $subjectCode = $this->extractSubjectCode($subjectStr);
        $context['subject_code'] = $subjectCode;
        $context['subject_name'] = $this->extractSubjectName($subjectStr);
        $context['homeroom_code'] = (bool) ($context['is_homeroom'] ?? false)
            ? $this->extractHomeroomCode(
                (string) ($context['room'] ?? ''),
                $subjectStr,
                (string) ($context['content'] ?? ''),
                $subjectCode
            )
            : '';

        $basePayload = [
            'room' => (string) ($context['room'] ?? ''),
            'class' => (string) ($context['class'] ?? ''),
            'lecturer' => $cleanLecturer !== '' ? $cleanLecturer : (string) ($context['lecturer'] ?? ''),
            'lecturer_email' => $primaryLecturerEmail,
            'period' => (string) ($context['period'] ?? ''),
            'subject' => $subjectStr,
            'subject_code' => $subjectCode,
            'content' => (string) ($context['content'] ?? ''),
            'date' => (string) ($context['date'] ?? ''),
            'is_homeroom' => (bool) ($context['is_homeroom'] ?? false),
            'smart_html' => true,
            'include_html_links' => true,
        ];

        $allCandidates = [];

        // Lần 1: tìm theo ngữ cảnh chuẩn (tên GV, lớp, môn học, phòng + kèm lecturer_email)
        $firstRes = $this->queryGasEmail($gasUrl, $basePayload, $context, 0);
        $allCandidates = array_merge($allCandidates, $firstRes['candidates']);
        if ($firstRes['error'] !== null) {
            $gasError = $firstRes['error'];
        }

        $bestSoFar = $this->pickBestCandidate($allCandidates);

        // Lần 2: nếu chưa tìm thấy link hoặc độ khớp chưa cao (< 80), tìm trực tiếp theo Email Giảng viên
        // (bắt các email mời họp Google Meet dạng "Happening now: nmnbao@ntt.edu.vn is inviting you to a video call" với nút JOIN CALL)
        if ($bestSoFar === null || (int) $bestSoFar['score'] < 80) {
            $emailAttempts = array_slice($dbEmails, 0, 2);
            if (empty($emailAttempts) && ! empty($inferredEmails)) {
                $emailAttempts = array_slice($inferredEmails, 0, 1);
            }

            $attemptIndex = 1;
            foreach ($emailAttempts as $emailAddr) {
                $emailPayload = array_merge($basePayload, [
                    'lecturer' => $emailAddr,
                    'lecturer_email' => $emailAddr,
                ]);
                $emailRes = $this->queryGasEmail($gasUrl, $emailPayload, $context, $attemptIndex * 200);
                $attemptIndex++;

                if (! empty($emailRes['candidates'])) {
                    $allCandidates = array_merge($allCandidates, $emailRes['candidates']);
                    $bestSoFar = $this->pickBestCandidate($allCandidates);
                    if ($bestSoFar !== null && (int) $bestSoFar['score'] >= 80) {
                        break;
                    }
                } elseif ($emailRes['error'] !== null && $gasError === null) {
                    $gasError = $emailRes['error'];
                }
            }

            // Nếu đã thử email từ DB mà vẫn chưa ra link, thử thêm email suy luận theo quy ước NTTU (nếu khác email DB)
            if ($this->pickBestCandidate($allCandidates) === null && ! empty($dbEmails) && ! empty($inferredEmails)) {
                $fallbackEmail = $inferredEmails[0];
                $fallbackPayload = array_merge($basePayload, [
                    'lecturer' => $fallbackEmail,
                    'lecturer_email' => $fallbackEmail,
                ]);
                $fallbackRes = $this->queryGasEmail($gasUrl, $fallbackPayload, $context, 800);
                if (! empty($fallbackRes['candidates'])) {
                    $allCandidates = array_merge($allCandidates, $fallbackRes['candidates']);
                }
            }
        }

        $best = $this->pickBestCandidate($allCandidates);
        if ($best !== null) {
            return [
                'link' => $best['url'],
                'score' => max(1, (int) $best['score']),
                'matched_label' => $best['label'] ?: null,
                'error' => null,
            ];
        }

        // Fallback thông minh: quét trực tiếp HTML email qua IMAP (bắt nút JOIN CALL / link ẩn trong thẻ <a> hoặc hình)
        $imapResult = $this->findFromImapHtml($context);
        if (! empty($imapResult['link'])) {
            return $imapResult;
        }

        return [
            'link' => null,
            'score' => 0,
            'matched_label' => null,
            'error' => $gasError ?: 'Không tìm thấy Link Google Meet nào từ Email khớp với tiêu chí.',
        ];
    }

    /**
     * Gọi Google Apps Script tìm link Meet từ Gmail và bóc tách ứng viên từ JSON/HTML trả về.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     * @return array{candidates: array<int, array{url: string, label: string, score: int, order: int}>, error: ?string}
     */
    private function queryGasEmail(string $gasUrl, array $payload, array $context, int $baseOrder = 0): array
    {
        $candidates = [];
        $error = null;

        try {
            $ch = curl_init($gasUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $response = curl_exec($ch);
            curl_close($ch);

            if ($response) {
                $gasData = json_decode($response, true);
                if (is_array($gasData)) {
                    $gasTimestamp = $this->parseTimestampValue($gasData['timestamp'] ?? $gasData['date'] ?? $gasData['received_at'] ?? null);

                    if (! empty($gasData['link']) && is_string($gasData['link'])) {
                        $resolved = $this->extractMeetUrlFromAnyString($gasData['link']);
                        if ($resolved !== null) {
                            $candidates[] = [
                                'url' => $resolved,
                                'label' => (string) ($gasData['label'] ?? $gasData['subject'] ?? 'Email'),
                                'score' => (int) ($gasData['score'] ?? 20),
                                'order' => $baseOrder + 1,
                                'timestamp' => $gasTimestamp,
                            ];
                        }
                    }

                    // Nếu GAS trả về kèm HTML hoặc danh sách ứng viên, phân tích thông minh (kể cả nút JOIN CALL / ảnh gắn link)
                    if (! empty($gasData['html']) && is_string($gasData['html'])) {
                        $htmlCandidates = $this->extractMeetCandidatesFromHtml(
                            $gasData['html'],
                            $context,
                            $baseOrder + 10,
                            (string) ($gasData['email_subject'] ?? '')
                        );
                        foreach ($htmlCandidates as &$hc) {
                            $hc['timestamp'] = $gasTimestamp;
                        }
                        unset($hc);
                        $candidates = array_merge($candidates, $htmlCandidates);
                    }

                    if (! empty($gasData['candidates']) && is_array($gasData['candidates'])) {
                        foreach ($gasData['candidates'] as $idx => $cand) {
                            $rawUrl = is_array($cand) ? (string) ($cand['url'] ?? $cand['link'] ?? '') : (string) $cand;
                            $resolved = $this->extractMeetUrlFromAnyString($rawUrl);
                            if ($resolved === null) {
                                continue;
                            }
                            $label = is_array($cand) ? (string) ($cand['label'] ?? $cand['text'] ?? '') : '';
                            $candTs = is_array($cand)
                                ? $this->parseTimestampValue($cand['timestamp'] ?? $cand['date'] ?? $cand['received_at'] ?? $gasTimestamp)
                                : $gasTimestamp;
                            $candidates[] = [
                                'url' => $resolved,
                                'label' => $label,
                                'score' => $this->scoreCandidate($label, '', $context, true)
                                    + $this->calculateEmailRecencyBonus($candTs, (string) ($context['date'] ?? '')),
                                'order' => $baseOrder + 100 + $idx,
                                'timestamp' => $candTs,
                            ];
                        }
                    }

                    if (empty($candidates) && ! empty($gasData['error']) && is_string($gasData['error'])) {
                        $error = $gasData['error'];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('GAS Email Meet link lookup failed: '.$e->getMessage());
            $error = 'Không thể kết nối đến dịch vụ email.';
        }

        return [
            'candidates' => $candidates,
            'error' => $error,
        ];
    }

    /**
     * Xác định danh sách email của Giảng viên:
     * - 'db': email truyền sẵn hoặc tra từ bảng lecturers (khớp theo mã GV hoặc họ tên/đơn vị)
     * - 'inferred': email suy luận theo quy ước NTTU (<chữ cái đầu họ đệm><tên>@ntt.edu.vn)
     *
     * @param  array<string, mixed>  $context
     * @return array{db: array<int, string>, inferred: array<int, string>}
     */
    private function resolveLecturerEmails(array $context): array
    {
        $dbEmails = [];

        $explicitEmail = trim((string) ($context['lecturer_email'] ?? ''));
        if ($explicitEmail !== '') {
            foreach ($this->extractEmailsFromString($explicitEmail) as $e) {
                $dbEmails[] = $e;
            }
        }

        $lecturerRaw = trim((string) ($context['lecturer'] ?? ''));
        if ($lecturerRaw !== '' && str_contains($lecturerRaw, '@')) {
            foreach ($this->extractEmailsFromString($lecturerRaw) as $e) {
                $dbEmails[] = $e;
            }
        }

        $lecturerId = trim((string) ($context['lecturer_id'] ?? ''));
        $department = trim((string) ($context['department'] ?? ''));
        $cleanName = $this->stripLecturerTitles($lecturerRaw);
        $cacheKey = mb_strtolower($lecturerId.'|'.$cleanName.'|'.$department, 'UTF-8');

        if ($lecturerId !== '' || $cleanName !== '') {
            if (! array_key_exists($cacheKey, $this->lecturerEmailCache)) {
                $this->lecturerEmailCache[$cacheKey] = $this->lookupLecturerEmailsInDb($lecturerId, $cleanName, $department);
            }
            $dbEmails = array_merge($dbEmails, $this->lecturerEmailCache[$cacheKey]);
        }

        $dbEmails = array_values(array_unique($dbEmails));

        $inferredEmails = [];
        if ($cleanName !== '' && ! str_contains($cleanName, '@')) {
            $guessed = $this->inferNttuEmailFromName($cleanName);
            if ($guessed !== null && ! in_array($guessed, $dbEmails, true)) {
                $inferredEmails[] = $guessed;
            }
        }

        return [
            'db' => $dbEmails,
            'inferred' => $inferredEmails,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function lookupLecturerEmailsInDb(string $lecturerId, string $cleanName, string $department): array
    {
        try {
            if ($this->lecturerDirectory === null) {
                $this->lecturerDirectory = [];
                $rows = Lecturer::query()
                    ->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->get(['id', 'name', 'department', 'email']);

                foreach ($rows as $row) {
                    $emails = $this->extractEmailsFromString((string) $row->email);
                    if (empty($emails)) {
                        continue;
                    }
                    $this->lecturerDirectory[] = [
                        'id' => mb_strtolower(trim((string) $row->id), 'UTF-8'),
                        'name_norm' => $this->normalizeText($this->stripLecturerTitles((string) $row->name)),
                        'dept_norm' => $this->normalizeText((string) ($row->department ?? '')),
                        'emails' => $emails,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::debug('Lecturer email lookup skipped: '.$e->getMessage());

            return [];
        }

        $idLower = mb_strtolower($lecturerId, 'UTF-8');
        $nameNorm = $this->normalizeText($cleanName);
        $deptNorm = $this->normalizeText($department);

        $exactWithDept = [];
        $exactMatches = [];
        $partialMatches = [];

        foreach ($this->lecturerDirectory as $entry) {
            if ($idLower !== '' && $entry['id'] === $idLower) {
                return $entry['emails'];
            }
            if ($nameNorm === '' || $entry['name_norm'] === '') {
                continue;
            }
            if ($entry['name_norm'] === $nameNorm) {
                if ($deptNorm !== '' && $entry['dept_norm'] !== '' && (str_contains($entry['dept_norm'], $deptNorm) || str_contains($deptNorm, $entry['dept_norm']))) {
                    $exactWithDept = array_merge($exactWithDept, $entry['emails']);
                } else {
                    $exactMatches = array_merge($exactMatches, $entry['emails']);
                }
            } elseif (strlen($nameNorm) >= 6 && (str_contains($entry['name_norm'], $nameNorm) || str_contains($nameNorm, $entry['name_norm']))) {
                $partialMatches = array_merge($partialMatches, $entry['emails']);
            }
        }

        if (! empty($exactWithDept)) {
            return array_values(array_unique($exactWithDept));
        }
        if (! empty($exactMatches)) {
            return array_values(array_unique($exactMatches));
        }

        return array_values(array_unique($partialMatches));
    }

    private function stripLecturerTitles(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }
        // Bỏ mã GV trong ngoặc nếu có, vd: "Nguyễn Minh Ngọc Bảo (NTT-01234)"
        $name = (string) preg_replace('/\s*\([^)]*\)\s*/u', ' ', $name);
        // Bỏ học hàm / học vị / danh xưng đứng đầu
        $name = (string) preg_replace('/^(?:pgs\.?\s*ts\.?|gs\.?\s*ts\.?|ts\.?\s*bs\.?|ths\.?\s*bs\.?|pgs\.?|gs\.?|ts\.?|ths\.?|cn\.?|ks\.?|bs\.?|gv\.?|cô|thầy|mr\.?|ms\.?|mrs\.?|dr\.?)\s+/iu', '', $name);

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * Suy luận email theo quy ước NTTU: chữ cái đầu họ + đệm + tên viết liền không dấu @ntt.edu.vn
     * Ví dụ: "Nguyễn Minh Ngọc Bảo" -> "nmnbao@ntt.edu.vn".
     */
    private function inferNttuEmailFromName(string $name): ?string
    {
        $norm = $this->normalizeText($name);
        $norm = trim((string) preg_replace('/[^a-z\s]/', ' ', $norm));
        $parts = array_values(array_filter(explode(' ', $norm)));
        if (count($parts) < 2) {
            return null;
        }

        $givenName = array_pop($parts);
        $initials = '';
        foreach ($parts as $p) {
            $initials .= $p[0];
        }

        $local = $initials.$givenName;
        if (strlen($local) < 3) {
            return null;
        }

        return $local.'@ntt.edu.vn';
    }

    /**
     * @return array<int, string>
     */
    private function extractEmailsFromString(string $raw): array
    {
        if (preg_match_all('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $raw, $matches)) {
            return array_values(array_unique(array_map('strtolower', $matches[0])));
        }

        return [];
    }

    /**
     * Tìm kiếm link Google Meet thông minh trên LCMS (Moodle):
     * - Bắt nút/nhãn gắn link trực tiếp trên trang khóa học (vd: JOIN CALL, tên GV...)
     * - Bắt tài nguyên Moodle ẩn link: mod/url, mod/googlemeet, mod/page, mod/forum
     * - Ưu tiên nhãn khớp tên Giảng viên (vd: "GV Nguyễn Thái Đông Nhi") / Lớp / SHCN
     * - Theo dõi HTTP Redirect (Location header) để bắt link Meet ngay khi Moodle chuyển hướng.
     *
     * @param  array<string, mixed>  $context
     * @return array{link: ?string, score: int, matched_label: ?string, error: ?string, status?: int}
     */
    public function findFromLcms(array $context): array
    {
        $lcmsUrl = (string) (SystemParameter::where('key', 'lcmsUrl')->value('value') ?: 'https://lcms.ntt.edu.vn');
        $lcmsUser = trim((string) SystemParameter::where('key', 'lcmsUser')->value('value'));
        $lcmsPass = (string) SystemParameter::where('key', 'lcmsPass')->value('value');

        if ($lcmsUrl === '' || $lcmsUser === '' || $lcmsPass === '') {
            return [
                'link' => null,
                'score' => 0,
                'matched_label' => null,
                'error' => 'Chưa cấu hình tài khoản LCMS trong hệ thống.',
                'status' => 400,
            ];
        }

        $room = trim((string) ($context['room'] ?? ''));
        $class = trim((string) ($context['class'] ?? ''));
        $lecturer = trim((string) ($context['lecturer'] ?? ''));
        $subject = trim((string) ($context['subject'] ?? ''));
        $content = trim((string) ($context['content'] ?? ''));
        $department = trim((string) ($context['department'] ?? ''));
        $isHomeroom = (bool) ($context['is_homeroom'] ?? false);

        $subjectStr = $subject !== '' ? $subject : $content;
        $subjectCode = $this->extractSubjectCode($subjectStr);
        $subjectName = $this->extractSubjectName($subjectStr);
        $cleanLecturer = $this->stripLecturerTitles($lecturer);
        $homeroomCode = $isHomeroom ? $this->extractHomeroomCode($room, $subject, $content, $subjectCode) : '';

        $context['subject_code'] = $subjectCode;
        $context['subject_name'] = $subjectName;
        $context['homeroom_code'] = $homeroomCode;

        $searchQueries = $this->buildLcmsSearchQueries($isHomeroom, $homeroomCode, $subjectCode, $subjectName, $class, $cleanLecturer, $department);

        $logFile = storage_path('logs/lcms_debug.log');
        @file_put_contents($logFile, '=== BẮT ĐẦU TÌM KIẾM LCMS THÔNG MINH ('.date('Y-m-d H:i:s').") ===\n");
        @file_put_contents(
            $logFile,
            'Mode: '.($isHomeroom ? "HOMEROOM (Code='$homeroomCode')" : "ONLINE (SubCode='$subjectCode')").", Class='$class', Lec='$lecturer'\n",
            FILE_APPEND
        );
        @file_put_contents($logFile, 'Queries ('.count($searchQueries).'): '.implode(' | ', $searchQueries)."\n\n", FILE_APPEND);

        try {
            $baseUrl = rtrim($lcmsUrl, '/');
            $sessionKey = md5($baseUrl.'|'.$lcmsUser);
            $client = $this->lcmsClients[$sessionKey] ?? null;

            if (! $client) {
                $client = new Client([
                    'cookies' => true,
                    'verify' => false,
                    'headers' => [
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                    ],
                ]);

                $loginUrl = $baseUrl.'/login/index.php';
                $res1 = $client->get($loginUrl, ['timeout' => 15, 'http_errors' => false]);
                $html1 = (string) $res1->getBody();

                if (! preg_match('/name=["\']logintoken["\']\s+value=["\']([^"\']+)["\']/i', $html1, $mToken)) {
                    return [
                        'link' => null,
                        'score' => 0,
                        'matched_label' => null,
                        'error' => 'Không lấy được phiên đăng nhập LCMS (Moodle).',
                    ];
                }

                $resLogin = $client->post($loginUrl, [
                    'form_params' => [
                        'username' => $lcmsUser,
                        'password' => $lcmsPass,
                        'logintoken' => $mToken[1],
                    ],
                    'allow_redirects' => ['track_redirects' => true],
                    'timeout' => 15,
                    'http_errors' => false,
                ]);

                $loginHistory = $resLogin->getHeader('X-Guzzle-Redirect-History');
                $afterLoginUrl = empty($loginHistory) ? $loginUrl : (string) end($loginHistory);
                $afterLoginBody = (string) $resLogin->getBody();
                if (str_contains($afterLoginUrl, '/login/index.php') && str_contains($afterLoginBody, 'loginerrors')) {
                    return [
                        'link' => null,
                        'score' => 0,
                        'matched_label' => null,
                        'error' => 'Đăng nhập LCMS (Moodle) thất bại. Vui lòng kiểm tra lại tài khoản/mật khẩu trong Tham số hệ thống.',
                        'status' => 401,
                    ];
                }

                $this->lcmsClients[$sessionKey] = $client;
            }

            $checkedCourseUrls = [];
            $allCandidates = [];

            foreach ($searchQueries as $searchTerm) {
                if ($searchTerm === '') {
                    continue;
                }

                try {
                    @file_put_contents($logFile, "-> Lệnh tìm: '$searchTerm'\n", FILE_APPEND);
                    $searchUrl = $baseUrl.'/course/search.php?areaids=core_course-course&q='.urlencode($searchTerm);
                    $resSearch = $client->get($searchUrl, [
                        'allow_redirects' => ['track_redirects' => true],
                        'timeout' => 15,
                        'http_errors' => false,
                    ]);

                    if ($resSearch->getStatusCode() >= 400) {
                        @file_put_contents($logFile, "   Bỏ qua do HTTP {$resSearch->getStatusCode()}\n", FILE_APPEND);
                        continue;
                    }

                    $htmlSearch = (string) $resSearch->getBody();
                    $redirectHistory = $resSearch->getHeader('X-Guzzle-Redirect-History');
                    $currentUrl = empty($redirectHistory) ? $searchUrl : end($redirectHistory);

                    $courseUrls = [];
                    if (str_contains($currentUrl, 'course/view.php')) {
                        $courseUrls[] = $currentUrl;
                    } elseif (preg_match_all('/href=["\']([^"\']*course\/view\.php\?id=\d+[^"\']*)["\']/i', $htmlSearch, $mCourses)) {
                        $courseUrls = array_values(array_unique(array_map(
                            fn ($u) => $this->toAbsoluteUrl(html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $baseUrl),
                            $mCourses[1]
                        )));
                    }

                    @file_put_contents($logFile, '   Tìm thấy '.count($courseUrls)." khóa học.\n", FILE_APPEND);

                    foreach (array_slice($courseUrls, 0, 10) as $courseUrl) {
                        if (isset($checkedCourseUrls[$courseUrl])) {
                            continue;
                        }
                        $checkedCourseUrls[$courseUrl] = true;

                        @file_put_contents($logFile, "   => Check khóa: $courseUrl\n", FILE_APPEND);

                        if ($courseUrl !== $currentUrl) {
                            $resCourse = $client->get($courseUrl, ['timeout' => 12, 'http_errors' => false]);
                            if ($resCourse->getStatusCode() >= 400) {
                                continue;
                            }
                            $htmlCourse = (string) $resCourse->getBody();
                        } else {
                            $htmlCourse = $htmlSearch;
                        }

                        if (! $this->courseMatchesContext($htmlCourse, $class, $isHomeroom, $homeroomCode, $cleanLecturer, $subjectCode, $subjectName)) {
                            @file_put_contents($logFile, "      => BỎ QUA vì không khớp đúng môn học/lớp/SHCN/GV\n", FILE_APPEND);
                            continue;
                        }

                        $courseCandidates = $this->extractMeetCandidatesFromCoursePage($client, $htmlCourse, $baseUrl, $context, $logFile);
                        if (! empty($courseCandidates)) {
                            $allCandidates = array_merge($allCandidates, $courseCandidates);
                            $bestSoFar = $this->pickBestCandidate($allCandidates);
                            // Nếu đã tìm thấy ứng viên khớp mạnh (khớp GV hoặc lớp hoặc nút Meet trong đúng khóa học), chốt ngay
                            if ($bestSoFar !== null && $bestSoFar['score'] >= 45) {
                                @file_put_contents($logFile, "      => CHỐT SỚM: {$bestSoFar['url']} (score={$bestSoFar['score']}, label='{$bestSoFar['label']}')\n", FILE_APPEND);

                                return [
                                    'link' => $bestSoFar['url'],
                                    'score' => (int) $bestSoFar['score'],
                                    'matched_label' => $bestSoFar['label'] ?: null,
                                    'error' => null,
                                ];
                            }
                        }
                    }

                    // Nếu đã có ứng viên hợp lệ sau 1 truy vấn chính xác, chốt luôn tránh lặp thừa
                    $bestAfterQuery = $this->pickBestCandidate($allCandidates);
                    if ($bestAfterQuery !== null) {
                        @file_put_contents($logFile, "   => CHỐT LINK: {$bestAfterQuery['url']} (score={$bestAfterQuery['score']})\n", FILE_APPEND);

                        return [
                            'link' => $bestAfterQuery['url'],
                            'score' => (int) $bestAfterQuery['score'],
                            'matched_label' => $bestAfterQuery['label'] ?: null,
                            'error' => null,
                        ];
                    }
                } catch (\Throwable $e) {
                    @file_put_contents($logFile, '   => NGOẠI LỆ: '.$e->getMessage()."\n", FILE_APPEND);
                    Log::warning('LCMS Search Query Failed: '.$e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            Log::error('LCMS Exception: '.$e->getMessage());
        }

        return [
            'link' => null,
            'score' => 0,
            'matched_label' => null,
            'error' => 'Không tìm thấy Link Google Meet nào từ hệ thống E-Learning (LCMS) khớp với tiêu chí.',
        ];
    }

    /**
     * Quét trang khóa học Moodle:
     * 1) Mọi link/nút/nhãn gắn Meet trực tiếp trên trang khóa học (JOIN CALL, tên GV, iframe, onclick...)
     * 2) Mọi tài nguyên Moodle (mod/url, mod/googlemeet, mod/page, mod/forum) được ưu tiên theo nhãn (vd: "GV Nguyễn Thái Đông Nhi")
     *    và theo dõi HTTP Redirect (Location header) + bóc HTML trang đích.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array{url: string, label: string, score: int, order: int}>
     */
    private function extractMeetCandidatesFromCoursePage(
        Client $client,
        string $htmlCourse,
        string $baseUrl,
        array $context,
        string $logFile
    ): array {
        // Loại bỏ toàn bộ các mục/chương đang "Ẩn đối với người học" trên Moodle trước khi quét
        $visibleHtmlCourse = $this->stripHiddenMoodleActivitiesFromHtml($htmlCourse);

        $candidates = $this->extractMeetCandidatesFromHtml($visibleHtmlCourse, $context, 0, '');
        foreach ($candidates as $c) {
            @file_put_contents($logFile, "         - Trực tiếp/Nút/Nhãn: {$c['url']} (score={$c['score']}, label='{$c['label']}')\n", FILE_APPEND);
        }

        // Thu thập tất cả link tài nguyên Moodle (mod/url, mod/googlemeet, mod/page, mod/forum) kèm nhãn hiển thị
        $resources = $this->extractMoodleResourceLinks($visibleHtmlCourse, $baseUrl, $context);
        @file_put_contents($logFile, '         - Tìm thấy '.count($resources)." tài nguyên Moodle hiển thị tiềm năng.\n", FILE_APPEND);

        $order = 1000;
        $checkedCount = 0;

        foreach ($resources as $res) {
            if ($checkedCount >= 18) {
                break;
            }
            $checkedCount++;
            $order++;

            @file_put_contents(
                $logFile,
                "         - Kiểm tra resource [{$res['type']}] (prio={$res['priority']}): '{$res['label']}' -> {$res['url']}\n",
                FILE_APPEND
            );

            $found = $this->resolveMoodleResourceMeetLinks($client, $res['url'], $baseUrl, $res['label'], $res['type'], $context, $order);
            foreach ($found as $cand) {
                $candidates[] = $cand;
                @file_put_contents(
                    $logFile,
                    "            + TÌM THẤY LINK ẨN: {$cand['url']} (score={$cand['score']}, label='{$cand['label']}')\n",
                    FILE_APPEND
                );
            }

            // Nếu resource vừa kiểm tra khớp chính xác tên GV hoặc lớp và đã tìm ra link Meet -> dừng kiểm tra thêm để tối ưu tốc độ
            $bestNow = $this->pickBestCandidate($candidates);
            if ($bestNow !== null && $bestNow['score'] >= 120) {
                break;
            }
        }

        return $candidates;
    }

    /**
     * Thu thập và chấm điểm ưu tiên các link hoạt động Moodle (mod/url, mod/googlemeet, mod/page, mod/forum).
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array{url: string, label: string, type: string, priority: int, order: int}>
     */
    private function extractMoodleResourceLinks(string $html, string $baseUrl, array $context): array
    {
        $dom = $this->loadHtmlDom($html);
        if (! $dom) {
            return [];
        }

        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//a[@href]');
        if (! $nodes) {
            return [];
        }

        $seen = [];
        $resources = [];
        $index = 0;

        foreach ($nodes as $node) {
            if (! ($node instanceof DOMElement)) {
                continue;
            }
            if ($this->isMoodleNodeHiddenFromStudents($node)) {
                continue;
            }
            $rawHref = trim((string) $node->getAttribute('href'));
            if ($rawHref === '' || str_starts_with($rawHref, '#') || str_starts_with(strtolower($rawHref), 'javascript:')) {
                // Một số hoạt động Moodle 4.x gắn URL vào onclick="window.open('...mod/url/view.php?id=...')"
                $onclick = trim((string) $node->getAttribute('onclick'));
                if ($onclick !== '' && preg_match('/[\'"]([^\'"]*\/mod\/(?:url|googlemeet|page|forum)\/view\.php\?[^\'"]*)[\'"]/i', $onclick, $mOc)) {
                    $rawHref = $mOc[1];
                } else {
                    continue;
                }
            }

            $href = $this->toAbsoluteUrl(html_entity_decode($rawHref, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $baseUrl);
            $type = null;
            if (preg_match('/\/mod\/googlemeet\/view\.php\?[^"\']*id=\d+/i', $href)) {
                $type = 'googlemeet';
            } elseif (preg_match('/\/mod\/url\/view\.php\?[^"\']*id=\d+/i', $href)) {
                $type = 'url';
            } elseif (preg_match('/\/mod\/page\/view\.php\?[^"\']*id=\d+/i', $href)) {
                $type = 'page';
            } elseif (preg_match('/\/mod\/forum\/(view|discuss)\.php\?[^"\']*(id|d)=\d+/i', $href)) {
                $type = 'forum';
            }

            if ($type === null) {
                continue;
            }

            // Chuẩn hóa URL bỏ fragment #...
            $cleanHref = preg_replace('/#.*$/', '', $href) ?? $href;
            if (isset($seen[$cleanHref])) {
                continue;
            }

            $label = $this->extractNodeLabel($node);
            $nearby = $this->extractNearbyText($node);
            $combinedNorm = $this->normalizeText($label.' '.$nearby);

            // Bỏ qua các tài nguyên rõ ràng là file tài liệu, bài tập, điểm danh, video bài giảng...
            if ($type !== 'googlemeet' && $this->looksLikeNonMeetDocument($label, $context)) {
                continue;
            }

            // Với forum, chỉ kiểm tra nếu tiêu đề liên quan đến thông báo / link / meet / lịch học / GV
            if ($type === 'forum' && ! preg_match('/\b(thong bao|announcement|meet|link|online|truc tuyen|phong hoc|lop hoc|gv|giang vien|join)\b/i', $combinedNorm)) {
                continue;
            }

            $priority = $this->scoreMoodleResource($type, $label, $nearby, $context);
            $seen[$cleanHref] = true;
            $resources[] = [
                'url' => $cleanHref,
                'label' => $label,
                'type' => $type,
                'priority' => $priority,
                'order' => $index++,
            ];
        }

        // Sắp xếp theo priority giảm dần, nếu bằng điểm ưu tiên mục xuất hiện sau (mới hơn)
        usort($resources, function (array $a, array $b) {
            if ($a['priority'] !== $b['priority']) {
                return $b['priority'] <=> $a['priority'];
            }

            return $b['order'] <=> $a['order'];
        });

        return $resources;
    }

    /**
     * Kiểm tra 1 tài nguyên Moodle bằng cách theo dõi Redirect (Location header) + bóc HTML nếu trả về 200.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array{url: string, label: string, score: int, order: int}>
     */
    private function resolveMoodleResourceMeetLinks(
        Client $client,
        string $resourceUrl,
        string $baseUrl,
        string $resourceLabel,
        string $resourceType,
        array $context,
        int $order
    ): array {
        $currentUrl = $resourceUrl;
        $html = '';

        // Theo dõi redirect thủ công tối đa 5 bước để BẮT NGAY Location: https://meet.google.com/...
        for ($hop = 0; $hop < 5; $hop++) {
            try {
                $response = $client->get($currentUrl, [
                    'allow_redirects' => false,
                    'timeout' => 10,
                    'http_errors' => false,
                ]);
            } catch (\Throwable $e) {
                return [];
            }

            $status = $response->getStatusCode();
            if ($status >= 300 && $status < 400) {
                $location = trim((string) $response->getHeaderLine('Location'));
                if ($location === '') {
                    return [];
                }

                // Kiểm tra ngay xem Location có phải link Google Meet (hoặc redirect bọc Meet) không
                $meetFromLocation = $this->extractMeetUrlFromAnyString($location);
                if ($meetFromLocation !== null) {
                    $score = $this->scoreCandidate($resourceLabel, '', $context, true);
                    if ($resourceType === 'googlemeet') {
                        $score += 30;
                    }

                    return [[
                        'url' => $meetFromLocation,
                        'label' => $resourceLabel,
                        'score' => $score,
                        'order' => $order,
                    ]];
                }

                $nextUrl = $this->toAbsoluteUrl($location, $baseUrl);
                // Nếu chuyển hướng sang trang ngoài khác Moodle và không phải Google redirect -> không cần tải nặng
                $nextHost = strtolower((string) parse_url($nextUrl, PHP_URL_HOST));
                $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
                if ($nextHost !== '' && $nextHost !== $baseHost && ! str_contains($nextHost, 'google.com')) {
                    return [];
                }

                $currentUrl = $nextUrl;
                continue;
            }

            if ($status >= 200 && $status < 300) {
                $html = (string) $response->getBody();
                break;
            }

            return [];
        }

        if ($html === '') {
            return [];
        }

        $candidates = $this->extractMeetCandidatesFromHtml($html, $context, $order * 10, $resourceLabel);

        // Với mod/url chưa có &redirect=1: thử gọi kèm &redirect=1 (theo dõi tối đa 3 hop + bóc HTML nếu 200)
        if (empty($candidates) && $resourceType === 'url' && ! str_contains($resourceUrl, 'redirect=1')) {
            $probeUrl = $resourceUrl.(str_contains($resourceUrl, '?') ? '&' : '?').'redirect=1';
            for ($hop = 0; $hop < 3; $hop++) {
                try {
                    $probeRes = $client->get($probeUrl, [
                        'allow_redirects' => false,
                        'timeout' => 8,
                        'http_errors' => false,
                    ]);
                } catch (\Throwable) {
                    break;
                }

                $pStatus = $probeRes->getStatusCode();
                if ($pStatus >= 300 && $pStatus < 400) {
                    $loc = trim((string) $probeRes->getHeaderLine('Location'));
                    if ($loc === '') {
                        break;
                    }
                    $meetFromLoc = $this->extractMeetUrlFromAnyString($loc);
                    if ($meetFromLoc !== null) {
                        $candidates[] = [
                            'url' => $meetFromLoc,
                            'label' => $resourceLabel,
                            'score' => $this->scoreCandidate($resourceLabel, '', $context, true),
                            'order' => $order * 10 + 1,
                        ];
                        break;
                    }
                    $nextProbe = $this->toAbsoluteUrl($loc, $baseUrl);
                    $nextHost = strtolower((string) parse_url($nextProbe, PHP_URL_HOST));
                    $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
                    if ($nextHost !== '' && $nextHost !== $baseHost && ! str_contains($nextHost, 'google.com') && ! str_contains($nextHost, 'g.co')) {
                        break;
                    }
                    $probeUrl = $nextProbe;
                    continue;
                }

                if ($pStatus >= 200 && $pStatus < 300) {
                    $probeHtml = (string) $probeRes->getBody();
                    if ($probeHtml !== '') {
                        $subCands = $this->extractMeetCandidatesFromHtml($probeHtml, $context, $order * 10 + 2, $resourceLabel);
                        $candidates = array_merge($candidates, $subCands);
                    }
                }
                break;
            }
        }

        // Nếu là mod/url không redirect trực tiếp nhưng có nút/link "Click ... to open resource" dẫn tới link redirect khác
        if (empty($candidates) && $resourceType === 'forum' && str_contains($resourceUrl, 'mod/forum/view.php')) {
            $discussUrls = [];
            if (preg_match_all('/href=["\']([^"\']*mod\/forum\/discuss\.php\?d=\d+[^"\']*)["\']/i', $html, $mDiscuss)) {
                $discussUrls = array_slice(array_values(array_unique($mDiscuss[1])), 0, 3);
            }
            foreach ($discussUrls as $idx => $dUrl) {
                $absDiscuss = $this->toAbsoluteUrl(html_entity_decode($dUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $baseUrl);
                try {
                    $resD = $client->get($absDiscuss, ['timeout' => 8, 'http_errors' => false]);
                    if ($resD->getStatusCode() >= 200 && $resD->getStatusCode() < 300) {
                        $subCands = $this->extractMeetCandidatesFromHtml((string) $resD->getBody(), $context, $order * 10 + $idx + 1, $resourceLabel);
                        $candidates = array_merge($candidates, $subCands);
                    }
                } catch (\Throwable $e) {
                    continue;
                }
            }
        }

        return $candidates;
    }

    /**
     * Phân tích HTML thông minh để trích xuất TẤT CẢ ứng viên Google Meet:
     * - Thẻ <a href="..."> có nhãn bất kỳ (vd: nút "JOIN CALL", nhãn "GV Nguyễn Thái Đông Nhi", icon...)
     * - Thẻ <button>, <div>, <span> có onclick / data-href / data-url
     * - Thẻ <iframe src="...">, <form action="...">, <meta http-equiv="refresh">
     * - Link Google Meet viết trần hoặc bọc trong redirect (google.com/url?q=..., safelinks...)
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array{url: string, label: string, score: int, order: int}>
     */
    public function extractMeetCandidatesFromHtml(
        string $html,
        array $context,
        int $baseOrder = 0,
        string $parentLabel = ''
    ): array {
        $candidates = [];
        $seenUrls = [];
        $order = $baseOrder;

        $dom = $this->loadHtmlDom($html);
        if ($dom) {
            $xpath = new DOMXPath($dom);

            // 1. Quét mọi thẻ <a>, <area>, <button>, <iframe>, <object>, <form>, hoặc phần tử có onclick/data-href/data-url
            $nodes = $xpath->query('//*[@href or @onclick or @data-href or @data-url or @data-link or self::iframe[@src] or self::object[@data] or self::form[@action] or self::meta[@http-equiv]]');
            if ($nodes) {
                foreach ($nodes as $node) {
                    if (! ($node instanceof DOMElement)) {
                        continue;
                    }

                    $attrSources = [];
                    foreach (['href', 'onclick', 'data-href', 'data-url', 'data-link', 'src', 'data', 'action'] as $attr) {
                        if ($node->hasAttribute($attr)) {
                            $val = trim((string) $node->getAttribute($attr));
                            if ($val !== '') {
                                $attrSources[] = $val;
                            }
                        }
                    }

                    if (strtolower($node->tagName) === 'meta'
                        && strtolower((string) $node->getAttribute('http-equiv')) === 'refresh') {
                        $metaContent = (string) $node->getAttribute('content');
                        if ($metaContent !== '') {
                            $attrSources[] = $metaContent;
                        }
                    }

                    if (empty($attrSources)) {
                        continue;
                    }

                    $meetUrl = null;
                    foreach ($attrSources as $src) {
                        $meetUrl = $this->extractMeetUrlFromAnyString($src);
                        if ($meetUrl !== null) {
                            break;
                        }
                    }

                    if ($meetUrl === null) {
                        continue;
                    }

                    $nodeLabel = $this->extractNodeLabel($node);
                    $nearby = $this->extractNearbyText($node);
                    $effectiveLabel = trim($parentLabel !== '' && $nodeLabel !== '' && stripos($nodeLabel, $parentLabel) === false
                        ? "{$parentLabel} - {$nodeLabel}"
                        : ($nodeLabel !== '' ? $nodeLabel : $parentLabel));

                    $score = $this->scoreCandidate($effectiveLabel, $nearby, $context, true);
                    $order++;

                    if (! isset($seenUrls[$meetUrl]) || $score > $seenUrls[$meetUrl]['score']) {
                        $seenUrls[$meetUrl] = [
                            'url' => $meetUrl,
                            'label' => $effectiveLabel,
                            'score' => $score,
                            'order' => $order,
                        ];
                    }
                }
            }
        }

        // 2. Quét bổ sung bằng regex trên HTML đã giải mã entity + unescape \/ (link nằm trong JS/JSON/text thuần)
        $decoded = str_replace('\\/', '/', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (preg_match_all('/(?:https?:\/\/)?(?:meet\.google\.com|g\.co\/meet)\/[a-z0-9_\-\/]+/i', $decoded, $mRaw, PREG_OFFSET_CAPTURE)) {
            foreach ($mRaw[0] as $match) {
                $meetUrl = $this->extractMeetUrlFromAnyString($match[0]);
                if ($meetUrl === null) {
                    continue;
                }
                $offset = (int) $match[1];
                $snippet = strip_tags(substr($decoded, max(0, $offset - 220), 440));
                $score = $this->scoreCandidate($parentLabel, $snippet, $context, false);
                $order++;

                if (! isset($seenUrls[$meetUrl]) || $score > $seenUrls[$meetUrl]['score']) {
                    $seenUrls[$meetUrl] = [
                        'url' => $meetUrl,
                        'label' => $parentLabel,
                        'score' => $score,
                        'order' => $order,
                    ];
                }
            }
        }

        foreach ($seenUrls as $cand) {
            $candidates[] = $cand;
        }

        return $candidates;
    }

    /**
     * Bóc tách và chuẩn hóa URL Google Meet từ bất kỳ chuỗi nào:
     * - Link trực tiếp: https://meet.google.com/abc-defg-hij
     * - Link thiếu protocol: meet.google.com/abc-defg-hij
     * - Link bọc trong Google Redirect, Outlook SafeLinks, hoặc URL-encoded.
     */
    public function extractMeetUrlFromAnyString(string $raw): ?string
    {
        $raw = trim(str_replace('\\/', '/', html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($raw === '') {
            return null;
        }

        // Thử giải mã URL tối đa 2 lần để bắt cả link bọc trong google.com/url?q=... hoặc safelinks
        $variants = [$raw];
        $decoded1 = urldecode($raw);
        if ($decoded1 !== $raw) {
            $variants[] = $decoded1;
            $decoded2 = urldecode($decoded1);
            if ($decoded2 !== $decoded1) {
                $variants[] = $decoded2;
            }
        }

        // Kiểm tra thêm các query param redirect phổ biến (?q=, ?url=, ?u=, ?target=, ?redirect=, ?dest=, ?link=)
        $parsedQuery = parse_url($raw, PHP_URL_QUERY);
        if (is_string($parsedQuery) && $parsedQuery !== '') {
            parse_str($parsedQuery, $params);
            foreach (['q', 'url', 'u', 'target', 'redirect', 'dest', 'link'] as $paramKey) {
                if (! empty($params[$paramKey]) && is_string($params[$paramKey])) {
                    $variants[] = $params[$paramKey];
                    $variants[] = urldecode($params[$paramKey]);
                }
            }
        }

        foreach ($variants as $text) {
            // Ưu tiên định dạng chuẩn mã phòng Meet: xxx-yyyy-zzz
            if (preg_match('/(?:https?:\/\/)?meet\.google\.com\/([a-z]{3}-[a-z]{4}-[a-z]{3})\b/i', $text, $m)) {
                return 'https://meet.google.com/'.strtolower($m[1]);
            }

            // Hỗ trợ link rút gọn g.co/meet/xxxxx
            if (preg_match('/(?:https?:\/\/)?g\.co\/meet\/([a-z0-9_\-]{3,})/i', $text, $m)) {
                return 'https://g.co/meet/'.rtrim($m[1], '/.,;:)');
            }

            // Hỗ trợ link lookup / _meet / phòng có tên hợp lệ (vd: meet.google.com/lookup/xxxxx)
            if (preg_match('/(?:https?:\/\/)?meet\.google\.com\/(lookup\/[a-z0-9_\-]+|_meet\/[a-z0-9_\-]+|[a-z0-9]{2,}-[a-z0-9]{2,}-[a-z0-9]{2,})/i', $text, $m)) {
                $slug = strtolower(rtrim($m[1], '/.,;:)'));
                $firstPart = explode('/', $slug)[0];
                if (! in_array($firstPart, self::IGNORED_MEET_SLUGS, true)) {
                    return 'https://meet.google.com/'.$slug;
                }
            }
        }

        return null;
    }

    /**
     * Fallback quét trực tiếp hộp thư Gmail qua IMAP đọc phần HTML (text/html)
     * để bắt các nút/nhãn gắn link như "JOIN CALL" mà GAS getPlainBody() có thể bỏ sót.
     *
     * @param  array<string, mixed>  $context
     * @return array{link: ?string, score: int, matched_label: ?string, error: ?string}
     */
    private function findFromImapHtml(array $context): array
    {
        if (! function_exists('imap_open')) {
            return ['link' => null, 'score' => 0, 'matched_label' => null, 'error' => null];
        }

        $params = SystemParameter::whereIn('key', ['smtpUser', 'smtpPass', 'smtpHost', 'imapHost', 'imapUser', 'imapPass'])
            ->pluck('value', 'key')
            ->all();

        $user = trim((string) ($params['imapUser'] ?? $params['smtpUser'] ?? ''));
        $pass = (string) ($params['imapPass'] ?? $params['smtpPass'] ?? '');
        $imapHost = trim((string) ($params['imapHost'] ?? ''));

        if ($user === '' || $pass === '') {
            return ['link' => null, 'score' => 0, 'matched_label' => null, 'error' => null];
        }

        if ($imapHost === '') {
            $smtpHost = strtolower(trim((string) ($params['smtpHost'] ?? '')));
            if ($smtpHost === '' || str_contains($smtpHost, 'gmail') || str_ends_with(strtolower($user), '@gmail.com') || str_ends_with(strtolower($user), '@ntt.edu.vn')) {
                $imapHost = '{imap.gmail.com:993/imap/ssl}INBOX';
            } else {
                return ['link' => null, 'score' => 0, 'matched_label' => null, 'error' => null];
            }
        }

        $inbox = @imap_open($imapHost, $user, $pass, OP_READONLY, 1);
        if (! $inbox) {
            return ['link' => null, 'score' => 0, 'matched_label' => null, 'error' => null];
        }

        try {
            $sinceDate = date('d-M-Y', strtotime('-14 days'));
            $lecturerEmails = is_array($context['lecturer_emails'] ?? null) ? $context['lecturer_emails'] : [];
            $cleanLecturer = $this->stripLecturerTitles((string) ($context['lecturer'] ?? ''));
            $subjectCode = $this->extractSubjectCode((string) ($context['subject'] ?? $context['content'] ?? ''));
            $subjectName = $this->extractSubjectName((string) ($context['subject'] ?? $context['content'] ?? ''));
            $searchTerms = array_values(array_filter(array_unique(array_merge(
                [
                    trim((string) ($context['class'] ?? '')),
                    $subjectCode,
                    $this->extractHomeroomCode(
                        (string) ($context['room'] ?? ''),
                        (string) ($context['subject'] ?? ''),
                        (string) ($context['content'] ?? ''),
                        $subjectCode
                    ),
                    $cleanLecturer,
                    $subjectName,
                ],
                $lecturerEmails
            ))));

            $matchedMsgNums = [];
            foreach ($searchTerms as $term) {
                $asciiTerm = preg_replace('/[^A-Za-z0-9\s\-@._]/', '', $this->normalizeText($term));
                $asciiTerm = trim((string) $asciiTerm);
                if (strlen($asciiTerm) < 3) {
                    continue;
                }
                $found = @imap_search($inbox, 'SINCE "'.$sinceDate.'" TEXT "'.addslashes($asciiTerm).'"');
                if (is_array($found) && ! empty($found)) {
                    $matchedMsgNums = array_values(array_unique(array_merge($matchedMsgNums, array_slice(array_reverse($found), 0, 10))));
                    if (count($matchedMsgNums) >= 12) {
                        break;
                    }
                }
            }

            if (empty($matchedMsgNums)) {
                return ['link' => null, 'score' => 0, 'matched_label' => null, 'error' => null];
            }

            rsort($matchedMsgNums);
            $recentMsgNums = array_slice($matchedMsgNums, 0, 12);
            $totalRecent = count($recentMsgNums);
            $candidates = [];

            foreach ($recentMsgNums as $idx => $msgNum) {
                $header = @imap_headerinfo($inbox, $msgNum);
                $emailSubject = isset($header->subject) ? (string) imap_utf8($header->subject) : '';
                $msgTs = isset($header->udate)
                    ? (int) $header->udate
                    : (isset($header->date) ? (int) strtotime((string) $header->date) : 0);
                $htmlBody = $this->readImapMessageBody($inbox, $msgNum);
                if ($htmlBody === '') {
                    continue;
                }
                // Email mới hơn có order lớn hơn và được cộng điểm độ mới (ưu tiên email mới nhất)
                $emailOrder = ($totalRecent - $idx) * 20;
                $recencyBonus = $this->calculateEmailRecencyBonus($msgTs, (string) ($context['date'] ?? ''));
                $found = $this->extractMeetCandidatesFromHtml($htmlBody, $context, $emailOrder, $emailSubject);
                foreach ($found as &$cand) {
                    $cand['score'] += $recencyBonus;
                    $cand['timestamp'] = $msgTs;
                }
                unset($cand);
                $candidates = array_merge($candidates, $found);
            }

            $best = $this->pickBestCandidate($candidates);
            if ($best !== null) {
                return [
                    'link' => $best['url'],
                    'score' => max(1, (int) $best['score']),
                    'matched_label' => $best['label'] ?: null,
                    'error' => null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('IMAP HTML Meet link fallback failed: '.$e->getMessage());
        } finally {
            @imap_close($inbox);
        }

        return ['link' => null, 'score' => 0, 'matched_label' => null, 'error' => null];
    }

    /**
     * Đọc ưu tiên phần text/html (kèm text/plain) của một email IMAP.
     */
    private function readImapMessageBody($inbox, int $msgNum): string
    {
        $structure = @imap_fetchstructure($inbox, $msgNum);
        if (! $structure) {
            return '';
        }

        if (empty($structure->parts)) {
            $raw = (string) @imap_body($inbox, $msgNum, FT_PEEK);

            return $this->decodeImapPayload($raw, (int) ($structure->encoding ?? 0));
        }

        $htmlParts = [];
        $plainParts = [];
        $this->collectImapParts($inbox, $msgNum, $structure->parts, '', $htmlParts, $plainParts);

        return implode("\n", array_merge($htmlParts, $plainParts));
    }

    /**
     * @param  array<int, object>  $parts
     * @param  array<int, string>  $htmlParts
     * @param  array<int, string>  $plainParts
     */
    private function collectImapParts($inbox, int $msgNum, array $parts, string $prefix, array &$htmlParts, array &$plainParts): void
    {
        foreach ($parts as $index => $part) {
            $partNumber = $prefix === '' ? (string) ($index + 1) : $prefix.'.'.($index + 1);
            if (! empty($part->parts) && is_array($part->parts)) {
                $this->collectImapParts($inbox, $msgNum, $part->parts, $partNumber, $htmlParts, $plainParts);
                continue;
            }
            if ((int) ($part->type ?? -1) !== 0) {
                continue;
            }
            $subtype = strtoupper((string) ($part->subtype ?? ''));
            if ($subtype !== 'HTML' && $subtype !== 'PLAIN') {
                continue;
            }
            $raw = (string) @imap_fetchbody($inbox, $msgNum, $partNumber, FT_PEEK);
            $decoded = $this->decodeImapPayload($raw, (int) ($part->encoding ?? 0));
            if ($subtype === 'HTML') {
                $htmlParts[] = $decoded;
            } else {
                $plainParts[] = $decoded;
            }
        }
    }

    private function decodeImapPayload(string $payload, int $encoding): string
    {
        return match ($encoding) {
            3 => (string) base64_decode($payload, true),
            4 => quoted_printable_decode($payload),
            default => $payload,
        };
    }

    /**
     * Chấm điểm 1 ứng viên link Meet dựa trên nhãn nút/link và ngữ cảnh xung quanh.
     *
     * @param  array<string, mixed>  $context
     */
    private function scoreCandidate(string $label, string $nearby, array $context, bool $isStructuredLink): int
    {
        $score = $isStructuredLink ? 20 : 10;
        $labelNorm = $this->normalizeText($label);
        $combinedNorm = $this->normalizeText($label.' '.$nearby);
        $combinedCompact = preg_replace('/[\s\-_]/', '', $combinedNorm) ?? '';

        $lecturer = $this->stripLecturerTitles((string) ($context['lecturer'] ?? ''));
        if ($lecturer !== '') {
            $lecNorm = $this->normalizeText($lecturer);
            if ($lecNorm !== '' && str_contains($labelNorm, $lecNorm)) {
                $score += 130;
            } elseif ($lecNorm !== '' && str_contains($combinedNorm, $lecNorm)) {
                $score += 95;
            } else {
                $words = array_values(array_filter(explode(' ', $lecNorm)));
                if (count($words) >= 2) {
                    $lastTwo = implode(' ', array_slice($words, -2));
                    if (str_contains($labelNorm, $lastTwo)) {
                        $score += 75;
                    } elseif (str_contains($combinedNorm, $lastTwo)) {
                        $score += 45;
                    }
                }
            }
        }

        $lecturerEmails = is_array($context['lecturer_emails'] ?? null) ? $context['lecturer_emails'] : [];
        if (! empty($lecturerEmails)) {
            $emailMatched = false;
            foreach ($lecturerEmails as $lecEmail) {
                $emailNorm = mb_strtolower(trim((string) $lecEmail), 'UTF-8');
                if ($emailNorm === '') {
                    continue;
                }
                if (str_contains($labelNorm, $emailNorm)) {
                    $score += 140;
                    $emailMatched = true;
                    break;
                }
                if (str_contains($combinedNorm, $emailNorm)) {
                    $score += 110;
                    $emailMatched = true;
                    break;
                }
                $localPart = strstr($emailNorm, '@', true);
                if (is_string($localPart) && strlen($localPart) >= 4) {
                    if (str_contains($labelNorm, $localPart)) {
                        $score += 95;
                        $emailMatched = true;
                        break;
                    }
                    if (str_contains($combinedNorm, $localPart)) {
                        $score += 70;
                        $emailMatched = true;
                        break;
                    }
                }
            }
            if ($emailMatched) {
                // Đảm bảo ưu tiên email có nút mời họp Google Meet của đúng giảng viên
                $score += 10;
            }
        }

        $class = trim((string) ($context['class'] ?? ''));
        if ($class !== '') {
            $classCompact = preg_replace('/[\s\-_]/', '', $this->normalizeText($class)) ?? '';
            if ($classCompact !== '' && str_contains($combinedCompact, $classCompact)) {
                $score += 85;
            }
        }

        $homeroomCode = trim((string) ($context['homeroom_code'] ?? ''));
        if ($homeroomCode !== '') {
            $hcCompact = preg_replace('/[\s\-_]/', '', $this->normalizeText($homeroomCode)) ?? '';
            if ($hcCompact !== '' && str_contains($combinedCompact, $hcCompact)) {
                $score += 85;
            }
        }

        $subjectCode = trim((string) ($context['subject_code'] ?? ''));
        if ($subjectCode !== '') {
            $scCompact = preg_replace('/[\s\-_]/', '', $this->normalizeText($subjectCode)) ?? '';
            if ($scCompact !== '' && str_contains($combinedCompact, $scCompact)) {
                $score += 75;
            }
        }

        // Khớp tên môn học / học phần trong nội dung email (vd: "Tâm lý học giáo dục")
        $subjectName = trim((string) ($context['subject_name'] ?? $this->extractSubjectName((string) ($context['subject'] ?? $context['content'] ?? ''))));
        if ($subjectName !== '') {
            $snNorm = $this->normalizeText($subjectName);
            if (strlen($snNorm) >= 6 && str_contains($combinedNorm, $snNorm)) {
                $score += 65;
            }
        }

        // Khớp tiết học trong nội dung email (vd: "12-16" khớp "từ tiết 12 đến tiết 16" hoặc "tiết 12-16")
        $period = trim((string) ($context['period'] ?? ''));
        if ($period !== '' && preg_match('/(\d{1,2})\s*[-–]\s*(\d{1,2})/', $period, $mPer)) {
            $pStart = (int) $mPer[1];
            $pEnd = (int) $mPer[2];
            $periodRegex = '/(?:tiet\s*'.$pStart.'\s*(?:den|toi|[-–])\s*(?:tiet\s*)?'.$pEnd.'\b|\b'.$pStart.'\s*[-–]\s*'.$pEnd.'\b)/i';
            if (preg_match($periodRegex, $combinedNorm)) {
                $score += 45;
            }
        }

        // Khớp ngày học trong tiêu đề / nội dung email (vd: "17/12/2026" trong "BÁO GIẢNG NGÀY 17/12/2026")
        $dateStr = trim((string) ($context['date'] ?? ''));
        if ($dateStr !== '') {
            $dateVariants = $this->buildDateVariants($dateStr);
            foreach ($dateVariants as $dv) {
                if (str_contains($combinedNorm, $dv)) {
                    $score += 35;
                    break;
                }
            }
        }

        // Nhãn nút hành động / phòng học trực tuyến (vd: JOIN CALL, Tham gia, Vào lớp, Google Meet...)
        if (preg_match('/\b(join\s*call|join\s*meeting|join\s*with\s*google\s*meet|enter\s*the\s*room|join\s*now|join|tham\s*gia|vao\s*lop|vao\s*phong|link\s*hoc|phong\s*hoc|lop\s*hoc\s*truc\s*tuyen|google\s*meet|meet|truc\s*tuyen|online|click\s*here|tai\s*day)\b/i', $labelNorm)) {
            $score += 35;
        }

        return $score;
    }

    /**
     * Chấm điểm ưu tiên cho tài nguyên Moodle (mod/url, mod/googlemeet, mod/page, mod/forum).
     *
     * @param  array<string, mixed>  $context
     */
    private function scoreMoodleResource(string $type, string $label, string $nearby, array $context): int
    {
        $priority = match ($type) {
            'googlemeet' => 110,
            'url' => 30,
            'page' => 20,
            'forum' => 15,
            default => 10,
        };

        $labelNorm = $this->normalizeText($label);
        $combinedNorm = $this->normalizeText($label.' '.$nearby);

        $lecturer = $this->stripLecturerTitles((string) ($context['lecturer'] ?? ''));
        if ($lecturer !== '') {
            $lecNorm = $this->normalizeText($lecturer);
            if ($lecNorm !== '' && str_contains($labelNorm, $lecNorm)) {
                $priority += 140;
            } else {
                $words = array_values(array_filter(explode(' ', $lecNorm)));
                if (count($words) >= 2 && str_contains($labelNorm, implode(' ', array_slice($words, -2)))) {
                    $priority += 85;
                }
            }
        }

        $class = trim((string) ($context['class'] ?? ''));
        if ($class !== '') {
            $classCompact = preg_replace('/[\s\-_]/', '', $this->normalizeText($class)) ?? '';
            $labelCompact = preg_replace('/[\s\-_]/', '', $labelNorm) ?? '';
            if ($classCompact !== '' && str_contains($labelCompact, $classCompact)) {
                $priority += 90;
            }
        }

        if (preg_match('/\b(google\s*meet|gg\s*meet|gmeet)\b/i', $labelNorm)) {
            $priority += 95;
        } elseif (preg_match('/\b(meet|join|call|online|truc\s*tuyen|phong\s*hoc|lop\s*hoc|link|gv|giang\s*vien|co\s*van|shcn|sinh\s*hoat|hoc\s*truc\s*tuyen)\b/i', $combinedNorm)) {
            $priority += 55;
        }

        return $priority;
    }

    /**
     * Loại bỏ toàn bộ các hoạt động/chương đang bị "Ẩn đối với người học" (Hidden from students / dimmed)
     * khỏi HTML trang khóa học Moodle trước khi quét link.
     */
    private function stripHiddenMoodleActivitiesFromHtml(string $html): string
    {
        $dom = $this->loadHtmlDom($html);
        if (! $dom) {
            return $html;
        }

        $xpath = new DOMXPath($dom);
        $containers = $xpath->query(
            '//li[contains(concat(" ", normalize-space(@class), " "), " activity ") or contains(concat(" ", normalize-space(@class), " "), " section ")]'
            .' | //div[contains(concat(" ", normalize-space(@class), " "), " activity-item ") or contains(concat(" ", normalize-space(@class), " "), " activity-wrapper ")]'
        );

        if ($containers) {
            $toRemove = [];
            foreach ($containers as $container) {
                if ($container instanceof DOMElement && $this->isMoodleContainerHidden($container)) {
                    $toRemove[] = $container;
                }
            }
            foreach ($toRemove as $el) {
                if ($el->parentNode) {
                    $el->parentNode->removeChild($el);
                }
            }
        }

        return $dom->saveHTML() ?: $html;
    }

    /**
     * Kiểm tra một thẻ link/tài nguyên Moodle có đang bị "Ẩn đối với người học" hay không.
     */
    private function isMoodleNodeHiddenFromStudents(DOMElement $node): bool
    {
        $current = $node;
        $depth = 0;

        while ($current instanceof DOMElement && $depth < 10) {
            $classAttr = ' '.strtolower(trim((string) $current->getAttribute('class'))).' ';
            if (str_contains($classAttr, ' dimmed ')
                || str_contains($classAttr, ' dimmed_text ')
                || str_contains($classAttr, ' activity-hidden ')
                || str_contains($classAttr, ' section-hidden ')
                || str_contains($classAttr, ' stealth ')) {
                return true;
            }

            $tag = strtolower($current->tagName);
            $isActivityOrSection = ($tag === 'li' && (str_contains($classAttr, ' activity ') || str_contains($classAttr, ' section ')))
                || ($tag === 'div' && (str_contains($classAttr, ' activity-item ') || str_contains($classAttr, ' activity-wrapper ')));

            if ($isActivityOrSection && $this->isMoodleContainerHidden($current)) {
                return true;
            }

            if ($tag === 'li' && str_contains($classAttr, ' section ')) {
                break;
            }

            $current = $current->parentNode;
            $depth++;
        }

        return false;
    }

    private function isMoodleContainerHidden(DOMElement $container): bool
    {
        $classAttr = ' '.strtolower(trim((string) $container->getAttribute('class'))).' ';
        if (str_contains($classAttr, ' dimmed ')
            || str_contains($classAttr, ' dimmed_text ')
            || str_contains($classAttr, ' hidden ')
            || str_contains($classAttr, ' activity-hidden ')
            || str_contains($classAttr, ' section-hidden ')
            || str_contains($classAttr, ' stealth ')) {
            return true;
        }

        $owner = $container->ownerDocument;
        if (! $owner) {
            return false;
        }

        $xpath = new DOMXPath($owner);
        $tag = strtolower($container->tagName);
        $isSection = $tag === 'li' && str_contains($classAttr, ' section ');

        // Với section: chỉ kiểm tra badge trực tiếp của section (không kiểm tra badge của các activity con bên trong)
        $badgeQuery = $isSection
            ? './/*[contains(@class, "sectionbadges") or contains(@class, "section_availability")]'
            : './/*[contains(@class, "badge") or contains(@class, "activity-badges") or contains(@class, "availabilityinfo") or contains(@class, "dimmed_text")]';

        $badges = $xpath->query($badgeQuery, $container);
        if ($badges) {
            foreach ($badges as $badge) {
                $badgeNorm = $this->normalizeText((string) $badge->textContent);
                if ($badgeNorm === '') {
                    continue;
                }
                if (preg_match('/(an\s+doi\s+voi\s+nguoi\s+hoc|an\s+voi\s+nguoi\s+hoc|an\s+voi\s+sinh\s+vien|hidden\s+from\s+students|khong\s+hien\s+thi\s+voi\s+nguoi\s+hoc)/i', $badgeNorm)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Bỏ qua các nhãn tài nguyên Moodle rõ ràng là tài liệu học tập (không phải link phòng học),
     * TRỪ KHI nhãn có chứa tên giảng viên hoặc từ khóa Meet/Online.
     *
     * @param  array<string, mixed>  $context
     */
    private function looksLikeNonMeetDocument(string $label, array $context): bool
    {
        $norm = $this->normalizeText($label);
        if ($norm === '') {
            return false;
        }

        if (preg_match('/\b(meet|join|call|online|truc\s*tuyen|phong\s*hoc|link\s*hoc|gv|giang\s*vien)\b/i', $norm)) {
            return false;
        }

        $lecturer = $this->normalizeText((string) ($context['lecturer'] ?? ''));
        if ($lecturer !== '' && str_contains($norm, $lecturer)) {
            return false;
        }

        return (bool) preg_match('/\b(\.pdf|\.docx?|\.pptx?|\.xlsx?|slide|giao\s*trinh|de\s*cuong|bai\s*tap|kiem\s*tra|diem\s*danh|tai\s*lieu|video\s*bai\s*giang|youtube|quiz)\b/i', $norm);
    }

    /**
     * @param  array<int, array{url: string, label: string, score: int, order: int, timestamp?: int}>  $candidates
     * @return ?array{url: string, label: string, score: int, order: int, timestamp?: int}
     */
    private function pickBestCandidate(array $candidates): ?array
    {
        if (empty($candidates)) {
            return null;
        }

        usort($candidates, function (array $a, array $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            $tsA = (int) ($a['timestamp'] ?? 0);
            $tsB = (int) ($b['timestamp'] ?? 0);
            if ($tsA !== $tsB) {
                return $tsB <=> $tsA;
            }

            return $b['order'] <=> $a['order'];
        });

        return $candidates[0];
    }

    private function parseTimestampValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value > 1000000000000 ? (int) floor($value / 1000) : $value;
        }
        if (is_numeric($value)) {
            $num = (int) $value;

            return $num > 1000000000000 ? (int) floor($num / 1000) : $num;
        }
        if (is_string($value) && trim($value) !== '') {
            $ts = strtotime($value);

            return $ts !== false ? $ts : 0;
        }

        return 0;
    }

    /**
     * Cộng điểm ưu tiên cho email mới nhất / đúng ngày học.
     */
    private function calculateEmailRecencyBonus(int $msgTs, string $targetDate = ''): int
    {
        if ($msgTs <= 0) {
            return 0;
        }

        $bonus = 0;

        // Nếu khớp đúng ngày học đang kiểm tra -> ưu tiên rất cao
        if ($targetDate !== '') {
            $msgDate = date('d/m/Y', $msgTs);
            if (in_array($msgDate, $this->buildDateVariants($targetDate), true)) {
                $bonus += 40;
            }
        }

        $ageSeconds = max(0, time() - $msgTs);
        if ($ageSeconds <= 6 * 3600) {
            $bonus += 35;
        } elseif ($ageSeconds <= 24 * 3600) {
            $bonus += 25;
        } elseif ($ageSeconds <= 3 * 86400) {
            $bonus += 15;
        } elseif ($ageSeconds <= 7 * 86400) {
            $bonus += 8;
        }

        return $bonus;
    }

    private function courseMatchesContext(
        string $htmlCourse,
        string $class,
        bool $isHomeroom,
        string $homeroomCode,
        string $lecturer,
        string $subjectCode,
        string $subjectName = ''
    ): bool {
        $courseText = preg_replace('/[\s\-_\.]/', '', $this->normalizeText(strip_tags($htmlCourse))) ?? '';

        $classCompact = preg_replace('/[\s\-_\.]/', '', $this->normalizeText($class)) ?? '';
        $classMatched = $classCompact !== '' && str_contains($courseText, $classCompact);

        $lecCompact = preg_replace('/[\s\-_\.]/', '', $this->normalizeText($this->stripLecturerTitles($lecturer))) ?? '';
        $lecturerMatched = $lecCompact !== '' && str_contains($courseText, $lecCompact);

        $subCodeCompact = preg_replace('/[\s\-_\.]/', '', $this->normalizeText($subjectCode)) ?? '';
        $subCodeMatched = $subCodeCompact !== '' && str_contains($courseText, $subCodeCompact);
        $isUniqueMlhp = $subCodeMatched && (bool) preg_match('/^\d{8,15}$/', $subCodeCompact);

        $subNameCompact = preg_replace('/[\s\-_\.]/', '', $this->normalizeText($subjectName)) ?? '';
        $subNameMatched = strlen($subNameCompact) >= 6 && str_contains($courseText, $subNameCompact);
        $subjectMatched = $subCodeMatched || $subNameMatched;

        if ($isHomeroom) {
            $hcCompact = preg_replace('/[\s\-_\.]/', '', $this->normalizeText($homeroomCode)) ?? '';
            $homeroomKeywordMatched = ($hcCompact !== '' && str_contains($courseText, $hcCompact))
                || str_contains($courseText, 'sinhhoatchunhiem')
                || str_contains($courseText, 'shcn');

            if (! $homeroomKeywordMatched) {
                return false;
            }

            // Nếu đã khớp mã SHCN cụ thể hoặc khớp cụm SHCN kèm lớp/giảng viên
            return ($hcCompact !== '' && str_contains($courseText, $hcCompact))
                || $classMatched
                || $lecturerMatched
                || ($classCompact === '' && $lecCompact === '');
        }

        // Lớp học trực tuyến: BẮT BUỘC phải khớp đúng môn học (MLHP hoặc tên môn) nếu lịch có môn học,
        // tuyệt đối không bốc nhầm link từ môn học khác cùng lớp!
        $hasSubjectInfo = $subCodeCompact !== '' || strlen($subNameCompact) >= 6;
        if ($hasSubjectInfo) {
            if (! $subjectMatched) {
                return false;
            }

            // MLHP dạng số dài 8-15 chữ số định danh duy nhất 1 lớp học phần
            if ($isUniqueMlhp) {
                return true;
            }

            // Nếu chỉ khớp mã môn ngắn hoặc tên môn chung -> cần khớp thêm lớp hoặc giảng viên
            if ($classCompact !== '' || $lecCompact !== '') {
                return $classMatched || $lecturerMatched;
            }

            return true;
        }

        // Trường hợp lịch không có thông tin môn học -> yêu cầu khớp cả lớp và giảng viên (nếu có đủ)
        if ($classCompact !== '' && $lecCompact !== '') {
            return $classMatched && $lecturerMatched;
        }

        return $classMatched || $lecturerMatched;
    }

    /**
     * @return array<int, string>
     */
    private function buildLcmsSearchQueries(
        bool $isHomeroom,
        string $homeroomCode,
        string $subjectCode,
        string $subjectName,
        string $class,
        string $lecturer,
        string $department
    ): array {
        $queries = [];

        if ($isHomeroom && $homeroomCode !== '') {
            if ($class && $lecturer) {
                $queries[] = trim("$homeroomCode $class $lecturer");
            }
            if ($class) {
                $queries[] = trim("$homeroomCode $class");
            }
            if ($lecturer) {
                $queries[] = trim("$homeroomCode $lecturer");
            }
            $queries[] = trim($homeroomCode);
            if ($class) {
                $queries[] = trim("SHCN $class");
            }
        } else {
            if ($subjectCode && $class && $lecturer && $department) {
                $queries[] = trim("$subjectCode $class $lecturer $department");
            }
            if ($subjectCode && $class && $lecturer) {
                $queries[] = trim("$subjectCode $class $lecturer");
            }
            if ($subjectCode && $class) {
                $queries[] = trim("$subjectCode $class");
            }
            if ($subjectCode && $lecturer) {
                $queries[] = trim("$subjectCode $lecturer");
            }
            if ($subjectCode) {
                $queries[] = trim($subjectCode);
            }
            if ($subjectName && $class) {
                $queries[] = trim("$subjectName $class");
            }
            if ($subjectName && $lecturer && ! $subjectCode) {
                $queries[] = trim("$subjectName $lecturer");
            }
            if (! $subjectCode && ! $subjectName && $class && $lecturer) {
                $queries[] = trim("$class $lecturer");
            }
        }

        return array_values(array_filter(array_unique($queries)));
    }

    private function extractSubjectCode(string $subject): string
    {
        $subject = trim($subject);
        if ($subject === '') {
            return '';
        }
        // Ưu tiên mã lớp học phần (MLHP) dạng số 8-15 chữ số nằm bất kỳ đâu trong chuỗi
        if (preg_match('/\b(\d{8,15})\b/', $subject, $mNum)) {
            return $mNum[1];
        }
        if (preg_match('/^([A-Z0-9]+)\s*-/i', $subject, $m)) {
            return $m[1];
        }

        return explode(' ', $subject)[0] ?? '';
    }

    /**
     * Tách tên môn học sạch từ chuỗi kiểu "110108048101 - Tâm lý học giáo dục" hoặc "Tâm lý học giáo dục (110108048101)".
     */
    private function extractSubjectName(string $subject): string
    {
        $subject = trim($subject);
        if ($subject === '') {
            return '';
        }
        // Bỏ mã số đầu chuỗi kiểu "110108048101 - "
        $clean = (string) preg_replace('/^[A-Z0-9_\-]{4,}\s*[-–:]\s*/iu', '', $subject);
        // Bỏ phần MLHP / mã trong ngoặc hoặc sau "MLHP:"
        $clean = (string) preg_replace('/\bMLHP\s*:?\s*[A-Z0-9_\-]+/iu', '', $clean);
        $clean = (string) preg_replace('/\([A-Z0-9_\-\s]{4,}\)/iu', '', $clean);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean), " -–:.,;");

        return mb_strlen($clean, 'UTF-8') >= 5 ? $clean : '';
    }

    /**
     * Tạo các dạng chuỗi ngày phổ biến (dd/mm/yyyy, dd-mm-yyyy, d/m/yyyy) để khớp nội dung email.
     *
     * @return array<int, string>
     */
    private function buildDateVariants(string $dateStr): array
    {
        $ts = false;
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $dateStr, $m)) {
            $ts = mktime(0, 0, 0, (int) $m[2], (int) $m[1], (int) $m[3]);
        } elseif (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $dateStr, $m)) {
            $ts = mktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
        }
        if ($ts === false) {
            return [];
        }

        return array_values(array_unique([
            date('d/m/Y', $ts),
            date('d-m-Y', $ts),
            date('j/n/Y', $ts),
            date('d/m', $ts),
        ]));
    }

    private function extractHomeroomCode(string $room, string $subject, string $content, string $subjectCode): string
    {
        foreach ([$room, $subject, $content] as $candidateText) {
            if ($candidateText !== '' && preg_match('/\b(SHCN[A-Z0-9_-]*)\b/i', $candidateText, $mShcn)) {
                return strtoupper($mShcn[1]);
            }
        }
        if ($room !== '' && ! preg_match('/^(online|trực\s*tuyến)$/iu', $room)) {
            if (preg_match('/^([A-Z0-9_-]{3,})/i', $room, $mRoom)) {
                return strtoupper($mRoom[1]);
            }
        }

        return $subjectCode;
    }

    private function loadHtmlDom(string $html): ?DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $dom;
    }

    private function extractNodeLabel(DOMElement $node): string
    {
        $parts = [];
        $text = trim(preg_replace('/\s+/u', ' ', (string) $node->textContent) ?? '');
        if ($text !== '') {
            $parts[] = $text;
        }
        foreach (['title', 'aria-label', 'alt'] as $attr) {
            $val = trim((string) $node->getAttribute($attr));
            if ($val !== '' && ! in_array($val, $parts, true)) {
                $parts[] = $val;
            }
        }
        foreach ($node->getElementsByTagName('img') as $img) {
            foreach (['alt', 'title'] as $imgAttr) {
                $imgVal = trim((string) $img->getAttribute($imgAttr));
                if ($imgVal !== '' && ! in_array($imgVal, $parts, true)) {
                    $parts[] = $imgVal;
                }
            }
        }

        return trim(implode(' ', $parts));
    }

    private function extractNearbyText(DOMElement $node): string
    {
        $parent = $node->parentNode;
        if (! ($parent instanceof DOMElement)) {
            return '';
        }
        $text = trim(preg_replace('/\s+/u', ' ', (string) $parent->textContent) ?? '');

        return mb_substr($text, 0, 260);
    }

    private function toAbsoluteUrl(string $url, string $baseUrl): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('/^https?:\/\//i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '//')) {
            return 'https:'.$url;
        }
        if (str_starts_with($url, '/')) {
            return rtrim($baseUrl, '/').$url;
        }

        return rtrim($baseUrl, '/').'/'.$url;
    }

    private function normalizeText(string $str): string
    {
        $str = mb_strtolower(trim($str), 'UTF-8');
        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'đ' => 'd',
        ];
        $str = strtr($str, $map);

        return trim(preg_replace('/\s+/', ' ', $str) ?? '');
    }
}

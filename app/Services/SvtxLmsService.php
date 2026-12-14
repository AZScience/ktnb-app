<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

class SvtxLmsService
{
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
                'error' => 'Chưa cấu hình tài khoản Cổng LMS Đào tạo Từ xa (SVTX) trong Tham số hệ thống → Trang LCMS.',
                'row' => null,
            ];
        }

        try {
            $client = $this->authenticate($baseUrl, $username, $password);
            if (! $client) {
                return [
                    'link' => null,
                    'score' => 0,
                    'error' => 'Đăng nhập Cổng LMS Đào tạo Từ xa (SVTX) thất bại. Vui lòng kiểm tra lại tài khoản/mật khẩu.',
                    'row' => null,
                ];
            }

            $rows = $this->fetchScheduleRows($client, $baseUrl, (string) ($criteria['date'] ?? ''));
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
     * @return list<array<string, mixed>>
     */
    private function fetchScheduleRows(Client $client, string $baseUrl, string $dateInput = ''): array
    {
        $url = $baseUrl.'/admin/cham-cong-lich-hoc';
        $isoDate = $this->normalizeIsoDate($dateInput);
        if ($isoDate !== '') {
            $url .= '?date='.urlencode($isoDate);
        }

        $res = $client->get($url, ['http_errors' => false]);
        if ($res->getStatusCode() >= 400) {
            return [];
        }

        $html = (string) $res->getBody();
        if (! preg_match('/<tbody[\s\S]*?<\/tbody>/i', $html, $tbodyMatch)) {
            return [];
        }

        preg_match_all('/<tr[^>]*>([\s\S]*?)<\/tr>/i', $tbodyMatch[0], $trMatches);
        $rows = [];

        foreach ($trMatches[1] as $trHtml) {
            preg_match_all('/<td[^>]*>([\s\S]*?)<\/td>/i', $trHtml, $tdMatches);
            $cells = [];
            $vaoPhongUrl = null;

            foreach ($tdMatches[1] as $tdHtml) {
                $cells[] = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($tdHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if (! $vaoPhongUrl && preg_match('/href="([^"]*\/vao-phong[^"]*)"/i', $tdHtml, $mHref)) {
                    $vaoPhongUrl = html_entity_decode($mHref[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }

            if (! $vaoPhongUrl) {
                continue;
            }

            // Cột Filament: [0]=checkbox, [1]=STT, [2]=Giờ học, [3]=Trạng thái, [4]=Lớp học phần, [5]=Giảng viên, [6]=Kết quả
            $rows[] = [
                'time_period' => $cells[2] ?? '',
                'status' => $cells[3] ?? '',
                'course_info' => $cells[4] ?? '',
                'lecturer' => $cells[5] ?? '',
                'audit_result' => $cells[6] ?? '',
                'vao_phong_url' => $vaoPhongUrl,
                'raw_text' => implode(' ', $cells),
            ];
        }

        return $rows;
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

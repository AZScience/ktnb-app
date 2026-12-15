<?php

namespace App\Services;

use App\Models\AssetReception;
use App\Models\DailySchedule;
use App\Models\Employee;
use App\Models\IncidentRecord;
use App\Models\Petition;
use App\Models\Position;
use App\Models\ServiceRequest;
use App\Models\SignedDocument;
use App\Models\StudentViolation;
use App\Models\User;
use App\Models\UserDigitalSignature;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DigitalSignatureService
{
    public const DOCUMENT_TYPES = [
        'schedule' => 'Lịch học / Bảng kiểm phòng',
        'incident_record' => 'Biên bản ghi nhận sự cố',
        'student_violation' => 'Biên bản vi phạm sinh viên',
        'confirmation' => 'Giấy xác nhận / Tiếp nhận / Kiến nghị',
        'daily_report' => 'Báo cáo ngày / Tổng hợp',
        'other' => 'Chứng từ / File tải lên (cả chứng từ cũ)',
    ];

    public const SCHEDULE_MODULES = [
        'all' => 'Tất cả lịch trong ngày',
        'in-person' => 'Lịch học trực tiếp',
        'online' => 'Lịch học trực tuyến',
        'exams' => 'Lịch thi',
        'external-practice' => 'Lịch thực hành ngoài',
        'homeroom' => 'Lịch sinh hoạt chủ nhiệm',
    ];

    public function ensureTables(): void
    {
        if (! Schema::hasTable('user_digital_signatures')) {
            Schema::create('user_digital_signatures', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('signer_name');
                $table->string('signer_title')->nullable();
                $table->string('signer_department')->nullable();
                $table->longText('signature_image')->nullable();
                $table->string('pin_hash');
                $table->text('public_key');
                $table->text('private_key_encrypted');
                $table->string('key_fingerprint', 64)->index();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('signed_documents')) {
            Schema::create('signed_documents', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('verification_code', 40)->unique();
                $table->string('document_type', 50)->index();
                $table->string('source_id', 120)->nullable()->index();
                $table->string('document_title');
                $table->string('document_date', 20)->nullable();
                $table->text('content_summary')->nullable();
                $table->longText('content_snapshot')->nullable();
                $table->string('content_hash', 64)->index();
                $table->string('original_filename')->nullable();
                $table->json('signatures');
                $table->string('status', 20)->default('valid')->index();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->string('revoke_reason')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function getUserSignature(User $user): ?UserDigitalSignature
    {
        $this->ensureTables();

        return UserDigitalSignature::query()->where('user_id', $user->id)->first();
    }

    /** @return array{public_key: string, private_key: string, fingerprint: string, algorithm: string} */
    private function generateKeyPair(): array
    {
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        $res = @openssl_pkey_new($config);
        if ($res !== false) {
            $privateKeyPem = '';
            $exported = @openssl_pkey_export($res, $privateKeyPem);
            $details = @openssl_pkey_get_details($res);
            if ($exported && is_array($details) && ! empty($details['key'])) {
                $publicKeyPem = (string) $details['key'];

                return [
                    'public_key' => $publicKeyPem,
                    'private_key' => $privateKeyPem,
                    'fingerprint' => hash('sha256', $publicKeyPem),
                    'algorithm' => 'RSA-SHA256',
                ];
            }
        }

        // Fallback an toàn nếu môi trường thiếu openssl.cnf
        $secret = bin2hex(random_bytes(32));
        $pubId = 'HMAC-SHA256:'.hash('sha256', $secret);

        return [
            'public_key' => $pubId,
            'private_key' => $secret,
            'fingerprint' => hash('sha256', $pubId),
            'algorithm' => 'HMAC-SHA256',
        ];
    }

    public function setupOrUpdateProfile(User $user, array $data): UserDigitalSignature
    {
        $this->ensureTables();

        $existing = UserDigitalSignature::query()->where('user_id', $user->id)->first();
        $employee = Employee::query()->where('user_id', $user->id)->first();
        $defaultTitle = '';
        if ($employee && $employee->position) {
            $defaultTitle = (string) (Position::query()->where('id', $employee->position)->value('name') ?: $employee->position);
        }

        $signerName = trim((string) ($data['signer_name'] ?? '')) ?: ($employee?->name ?? $user->name);
        $signerTitle = trim((string) ($data['signer_title'] ?? '')) ?: $defaultTitle;
        $signerDepartment = trim((string) ($data['signer_department'] ?? '')) ?: 'Phòng Kiểm tra nội bộ';
        $pin = trim((string) ($data['pin'] ?? ''));

        if (! $existing && strlen($pin) < 4) {
            throw new \InvalidArgumentException('Vui lòng nhập mã PIN ký số tối thiểu 4 ký tự.');
        }

        $signatureImage = $existing?->signature_image;
        if (array_key_exists('signature_image', $data)) {
            $rawImg = trim((string) ($data['signature_image'] ?? ''));
            if ($rawImg === '') {
                $signatureImage = null;
            } elseif (preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,[A-Za-z0-9+\/=]+$/', $rawImg) && strlen($rawImg) <= 1_500_000) {
                $signatureImage = $rawImg;
            } else {
                throw new \InvalidArgumentException('Ảnh chữ ký không hợp lệ (chỉ chấp nhận PNG/JPG/WebP dưới 1MB).');
            }
        }

        $rotateKey = ! $existing || ! empty($data['rotate_key']);
        $keyPair = $rotateKey ? $this->generateKeyPair() : null;

        $attrs = [
            'signer_name' => $signerName,
            'signer_title' => $signerTitle,
            'signer_department' => $signerDepartment,
            'signature_image' => $signatureImage,
            'is_active' => true,
        ];

        if ($pin !== '') {
            if (strlen($pin) < 4 || strlen($pin) > 16) {
                throw new \InvalidArgumentException('Mã PIN ký số phải từ 4 đến 16 ký tự.');
            }
            $attrs['pin_hash'] = Hash::make($pin);
        }

        if ($keyPair !== null) {
            $attrs['public_key'] = $keyPair['public_key'];
            $attrs['private_key_encrypted'] = Crypt::encryptString($keyPair['private_key']);
            $attrs['key_fingerprint'] = $keyPair['fingerprint'];
        }

        return UserDigitalSignature::query()->updateOrCreate(
            ['user_id' => $user->id],
            $attrs
        );
    }

    public function assertValidPin(User $user, string $pin): UserDigitalSignature
    {
        $sig = $this->getUserSignature($user);
        if (! $sig || ! $sig->is_active) {
            throw new \RuntimeException('Bạn chưa thiết lập chữ ký số cá nhân. Hãy vào Hồ sơ nhân viên → Chữ ký số để khởi tạo trước.');
        }

        if ($pin === '' || ! Hash::check($pin, $sig->pin_hash)) {
            throw new \RuntimeException('Mã PIN ký số không chính xác.');
        }

        return $sig;
    }

    private function computeCryptographicSignature(UserDigitalSignature $sig, string $signingString): array
    {
        $privateKey = Crypt::decryptString($sig->private_key_encrypted);

        if (str_contains($sig->public_key, 'BEGIN PUBLIC KEY')) {
            $binarySig = '';
            $ok = @openssl_sign($signingString, $binarySig, $privateKey, OPENSSL_ALGO_SHA256);
            if ($ok) {
                return [
                    'algorithm' => 'RSA-SHA256',
                    'signature_b64' => base64_encode($binarySig),
                ];
            }
        }

        return [
            'algorithm' => 'HMAC-SHA256',
            'signature_b64' => base64_encode(hash_hmac('sha256', $signingString, $privateKey, true)),
        ];
    }

    private function generateVerificationCode(): string
    {
        do {
            $code = 'KTNB-'.now('Asia/Ho_Chi_Minh')->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (SignedDocument::query()->where('verification_code', $code)->exists());

        return $code;
    }

    /**
     * Ký chứng từ mới (từ dữ liệu hệ thống hoặc file đã làm trước đó).
     *
     * @param  array{document_type: string, source_id?: ?string, document_title: string, document_date?: ?string, content_summary?: ?string, content_snapshot?: ?array, content_hash: string, original_filename?: ?string}  $payload
     */
    public function signNewDocument(
        User $user,
        string $pin,
        array $payload,
        string $roleLabel = 'Người lập / Ký xác nhận',
        ?string $ip = null
    ): SignedDocument {
        $sig = $this->assertValidPin($user, $pin);
        $code = $this->generateVerificationCode();
        $now = now('Asia/Ho_Chi_Minh');
        $signedAtIso = $now->toIso8601String();

        $signingString = "{$payload['content_hash']}|{$code}|{$user->id}|{$signedAtIso}";
        $crypto = $this->computeCryptographicSignature($sig, $signingString);

        $signatureEntry = [
            'user_id' => (int) $user->id,
            'signer_name' => $sig->signer_name,
            'signer_title' => $sig->signer_title,
            'signer_department' => $sig->signer_department,
            'role_label' => trim($roleLabel) !== '' ? trim($roleLabel) : 'Người ký',
            'signed_at_iso' => $signedAtIso,
            'signed_at_label' => $now->format('d/m/Y H:i:s'),
            'algorithm' => $crypto['algorithm'],
            'signature_hash' => $crypto['signature_b64'],
            'key_fingerprint' => $sig->key_fingerprint,
            'public_key' => $sig->public_key,
            'signature_image' => $sig->signature_image,
            'ip_address' => $ip,
        ];

        return SignedDocument::query()->create([
            'id' => (string) Str::uuid(),
            'verification_code' => $code,
            'document_type' => $payload['document_type'],
            'source_id' => $payload['source_id'] ?? null,
            'document_title' => $payload['document_title'],
            'document_date' => $payload['document_date'] ?? $now->format('d/m/Y'),
            'content_summary' => $payload['content_summary'] ?? null,
            'content_snapshot' => isset($payload['content_snapshot'])
                ? json_encode($payload['content_snapshot'], JSON_UNESCAPED_UNICODE)
                : null,
            'content_hash' => $payload['content_hash'],
            'original_filename' => $payload['original_filename'] ?? null,
            'signatures' => [$signatureEntry],
            'status' => 'valid',
            'created_by' => $user->id,
        ]);
    }

    /**
     * Ký duyệt bổ sung (nhiều cấp ký trên cùng 1 chứng từ).
     */
    public function coSignDocument(
        SignedDocument $doc,
        User $user,
        string $pin,
        string $roleLabel = 'Lãnh đạo phê duyệt',
        ?string $ip = null
    ): SignedDocument {
        if ($doc->status === 'revoked') {
            throw new \RuntimeException('Chứng từ này đã bị thu hồi, không thể ký bổ sung.');
        }

        $sig = $this->assertValidPin($user, $pin);
        $now = now('Asia/Ho_Chi_Minh');
        $signedAtIso = $now->toIso8601String();

        $signingString = "{$doc->content_hash}|{$doc->verification_code}|{$user->id}|{$signedAtIso}";
        $crypto = $this->computeCryptographicSignature($sig, $signingString);

        $signatures = is_array($doc->signatures) ? $doc->signatures : [];
        $signatures[] = [
            'user_id' => (int) $user->id,
            'signer_name' => $sig->signer_name,
            'signer_title' => $sig->signer_title,
            'signer_department' => $sig->signer_department,
            'role_label' => trim($roleLabel) !== '' ? trim($roleLabel) : 'Người ký duyệt',
            'signed_at_iso' => $signedAtIso,
            'signed_at_label' => $now->format('d/m/Y H:i:s'),
            'algorithm' => $crypto['algorithm'],
            'signature_hash' => $crypto['signature_b64'],
            'key_fingerprint' => $sig->key_fingerprint,
            'public_key' => $sig->public_key,
            'signature_image' => $sig->signature_image,
            'ip_address' => $ip,
        ];

        $doc->signatures = $signatures;
        $doc->save();

        return $doc->refresh();
    }

    public function revokeDocument(SignedDocument $doc, User $user, string $reason): SignedDocument
    {
        $doc->status = 'revoked';
        $doc->revoked_at = now();
        $doc->revoked_by = $user->id;
        $doc->revoke_reason = trim($reason) !== '' ? trim($reason) : 'Thu hồi theo yêu cầu người ký / quản trị viên.';
        $doc->save();

        return $doc->refresh();
    }

    /**
     * Xác thực toàn vẹn mật mã của chứng từ và từng chữ ký.
     *
     * @return array<string, mixed>
     */
    public function verifyDocument(SignedDocument $doc, ?string $uploadedFileHash = null): array
    {
        $signatures = is_array($doc->signatures) ? $doc->signatures : [];
        $verifiedEntries = [];
        $allCryptoValid = count($signatures) > 0;

        foreach ($signatures as $entry) {
            $signingString = "{$doc->content_hash}|{$doc->verification_code}|{$entry['user_id']}|{$entry['signed_at_iso']}";
            $algo = (string) ($entry['algorithm'] ?? 'RSA-SHA256');
            $sigBin = base64_decode((string) ($entry['signature_hash'] ?? ''), true);
            $valid = false;

            if ($sigBin !== false) {
                if ($algo === 'RSA-SHA256' && ! empty($entry['public_key']) && str_contains((string) $entry['public_key'], 'BEGIN PUBLIC KEY')) {
                    $valid = @openssl_verify($signingString, $sigBin, (string) $entry['public_key'], OPENSSL_ALGO_SHA256) === 1;
                } elseif ($algo === 'HMAC-SHA256') {
                    $userSig = UserDigitalSignature::query()->where('user_id', (int) ($entry['user_id'] ?? 0))->first();
                    if ($userSig) {
                        $secret = Crypt::decryptString($userSig->private_key_encrypted);
                        $expected = hash_hmac('sha256', $signingString, $secret, true);
                        $valid = hash_equals($expected, $sigBin);
                    }
                }
            }

            if (! $valid) {
                $allCryptoValid = false;
            }

            $verifiedEntries[] = array_merge($entry, ['crypto_valid' => $valid]);
        }

        $fileHashMatches = null;
        if ($uploadedFileHash !== null && $uploadedFileHash !== '') {
            $fileHashMatches = hash_equals(strtolower($doc->content_hash), strtolower($uploadedFileHash));
        }

        $isOverallValid = $doc->status === 'valid'
            && $allCryptoValid
            && ($fileHashMatches === null || $fileHashMatches === true);

        return [
            'valid' => $isOverallValid,
            'status' => $doc->status,
            'crypto_valid' => $allCryptoValid,
            'file_hash_matches' => $fileHashMatches,
            'signatures' => $verifiedEntries,
        ];
    }

    public function normalizeDisplayDate(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return now('Asia/Ho_Chi_Minh')->format('d/m/Y');
        }
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $raw)) {
            return $raw;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return Carbon::createFromFormat('Y-m-d', $raw)->format('d/m/Y');
        }

        return $raw;
    }

    /**
     * Tạo payload chuẩn cho chứng từ Lịch học theo ngày & loại lịch.
     */
    public function buildSchedulePayload(string $rawDate, string $module = 'all'): array
    {
        $displayDate = $this->normalizeDisplayDate($rawDate);
        $rows = DailySchedule::query()
            ->where('date', $displayDate)
            ->orderBy('building')
            ->orderBy('room')
            ->orderBy('period')
            ->get()
            ->filter(function (DailySchedule $row) use ($module) {
                if ($module === 'all') {
                    return true;
                }
                $b = mb_strtolower(trim((string) $row->building));
                $r = mb_strtolower(trim((string) $row->room));
                $s = mb_strtolower(trim((string) $row->status));
                $isOnline = str_contains($b, 'trực tuyến') || str_contains($b, 'online') || str_contains($r, 'meet') || str_contains($r, 'online');
                $isOutside = $b === 'thn' || str_contains($b, 'ngoài') || str_contains($r, 'ngoài');
                $isExam = str_contains($s, 'thi');
                $isHomeroom = str_contains($s, 'sinh hoạt');

                return match ($module) {
                    'online' => $isOnline,
                    'external-practice' => $isOutside,
                    'exams' => $isExam,
                    'homeroom' => $isHomeroom,
                    'in-person' => ! $isOnline && ! $isOutside,
                    default => true,
                };
            })
            ->values();

        $canonicalRows = $rows->map(fn (DailySchedule $r) => [
            'id' => $r->id,
            'date' => $r->date,
            'building' => $r->building,
            'room' => $r->room,
            'period' => $r->period,
            'class' => $r->class,
            'lecturer' => $r->lecturer,
            'content' => $r->content,
            'status' => $r->status,
            'employee' => $r->employee,
            'recognition_date' => $r->recognition_date,
            'incident' => $r->incident,
            'incident_detail' => $r->incident_detail,
        ])->all();

        $handledCount = $rows->filter(fn (DailySchedule $r) => trim((string) $r->recognition_date) !== '' && trim((string) $r->employee) !== '')->count();
        $moduleLabel = self::SCHEDULE_MODULES[$module] ?? 'Lịch học';
        $snapshot = [
            'type' => 'schedule',
            'module' => $module,
            'module_label' => $moduleLabel,
            'date' => $displayDate,
            'total_rows' => count($canonicalRows),
            'handled_rows' => $handledCount,
            'rows' => $canonicalRows,
        ];

        return [
            'document_type' => 'schedule',
            'source_id' => "{$module}:{$displayDate}",
            'document_title' => "{$moduleLabel} — Ngày {$displayDate}",
            'document_date' => $displayDate,
            'content_summary' => "Tổng số {$snapshot['total_rows']} lớp/ca, đã ghi nhận {$handledCount} lớp/ca.",
            'content_snapshot' => $snapshot,
            'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
        ];
    }

    public function buildIncidentRecordPayload(string $id): array
    {
        $record = IncidentRecord::query()->findOrFail($id);
        $snapshot = [
            'type' => 'incident_record',
            'id' => $record->id,
            'record_number' => $record->record_number ?? '',
            'record_date' => $record->record_date ?? '',
            'location' => $record->location ?? '',
            'content' => $record->content ?? '',
            'participants' => $record->participants ?? '',
            'conclusion' => $record->conclusion ?? '',
            'created_by_name' => $record->creator_name ?? $record->created_by ?? '',
        ];

        $title = trim((string) ($record->title ?? '')) !== ''
            ? (string) $record->title
            : 'Biên bản ghi nhận sự cố #'.($record->record_number ?: $record->id);

        return [
            'document_type' => 'incident_record',
            'source_id' => (string) $record->id,
            'document_title' => $title,
            'document_date' => (string) ($record->record_date ?: now('Asia/Ho_Chi_Minh')->format('d/m/Y')),
            'content_summary' => Str::limit(trim(strip_tags((string) ($record->content ?? ''))), 220),
            'content_snapshot' => $snapshot,
            'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
        ];
    }

    public function buildStudentViolationPayload(string $id): array
    {
        $v = StudentViolation::query()->findOrFail($id);
        $snapshot = [
            'type' => 'student_violation',
            'id' => $v->id,
            'student_id' => $v->student_id,
            'full_name' => $v->full_name,
            'class' => $v->class,
            'department' => $v->department,
            'violation_date' => $v->violation_date,
            'violation_type' => $v->violation_type,
            'building' => $v->building,
            'officer' => $v->officer,
            'note' => $v->note,
        ];

        return [
            'document_type' => 'student_violation',
            'source_id' => (string) $v->id,
            'document_title' => "Biên bản vi phạm SV — {$v->full_name} ({$v->student_id})",
            'document_date' => (string) ($v->violation_date ?: now('Asia/Ho_Chi_Minh')->format('d/m/Y')),
            'content_summary' => "Lỗi: {$v->violation_type} | Lớp: {$v->class} | Cán bộ lập: {$v->officer}",
            'content_snapshot' => $snapshot,
            'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
        ];
    }

    public function buildConfirmationPayload(string $sourceKind, string $id): array
    {
        if ($sourceKind === 'service_request') {
            $r = ServiceRequest::query()->findOrFail($id);
            $snapshot = [
                'type' => 'confirmation',
                'source_kind' => 'service_request',
                'id' => $r->id,
                'ticket_number' => $r->ticket_number,
                'request_type' => $r->request_type,
                'student_name' => $r->student_name,
                'student_id' => $r->student_id,
                'content' => $r->content,
                'reception_date' => $r->reception_date,
                'resolution_date' => $r->resolution_date,
                'status' => $r->status,
            ];

            return [
                'document_type' => 'confirmation',
                'source_id' => "service_request:{$r->id}",
                'document_title' => "Xác nhận Yêu cầu dịch vụ #{$r->ticket_number} — {$r->student_name}",
                'document_date' => (string) ($r->reception_date ?: now('Asia/Ho_Chi_Minh')->format('d/m/Y')),
                'content_summary' => "{$r->request_type}: ".Str::limit((string) $r->content, 180),
                'content_snapshot' => $snapshot,
                'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
            ];
        }

        if ($sourceKind === 'petition') {
            $p = Petition::query()->findOrFail($id);
            $snapshot = [
                'type' => 'confirmation',
                'source_kind' => 'petition',
                'id' => $p->id,
                'citizen_name' => $p->citizen_name,
                'petition_type' => $p->petition_type,
                'reception_date' => $p->reception_date,
                'summary' => $p->summary,
                'resolution_follow_up' => $p->resolution_follow_up,
            ];

            return [
                'document_type' => 'confirmation',
                'source_id' => "petition:{$p->id}",
                'document_title' => "Xác nhận Tiếp nhận Đơn kiến nghị — {$p->citizen_name}",
                'document_date' => (string) ($p->reception_date ?: now('Asia/Ho_Chi_Minh')->format('d/m/Y')),
                'content_summary' => "{$p->petition_type}: ".Str::limit((string) $p->summary, 180),
                'content_snapshot' => $snapshot,
                'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
            ];
        }

        $a = AssetReception::query()->findOrFail($id);
        $snapshot = [
            'type' => 'confirmation',
            'source_kind' => 'asset_reception',
            'id' => $a->id,
            'asset_name' => $a->asset_name ?? $a->item_name ?? '',
            'finder_name' => $a->finder_name ?? $a->giver_name ?? '',
            'receiver_name' => $a->receiver_name ?? '',
            'reception_date' => $a->reception_date ?? $a->date ?? '',
            'note' => $a->note ?? '',
        ];

        return [
            'document_type' => 'confirmation',
            'source_id' => "asset_reception:{$a->id}",
            'document_title' => 'Xác nhận Tài sản / Gương người tốt #'.$a->id,
            'document_date' => (string) ($snapshot['reception_date'] ?: now('Asia/Ho_Chi_Minh')->format('d/m/Y')),
            'content_summary' => trim("{$snapshot['asset_name']} — {$snapshot['finder_name']}"),
            'content_snapshot' => $snapshot,
            'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
        ];
    }

    public function buildDailyReportPayload(string $rawDate): array
    {
        $displayDate = $this->normalizeDisplayDate($rawDate);
        $schedules = DailySchedule::query()->where('date', $displayDate)->get();
        $total = $schedules->count();
        $handled = $schedules->filter(fn (DailySchedule $r) => trim((string) $r->recognition_date) !== '' && trim((string) $r->employee) !== '')->count();
        $incidents = $schedules->filter(fn (DailySchedule $r) => trim((string) $r->incident) !== '' && mb_strtolower(trim((string) $r->incident)) !== 'bình thường')
            ->map(fn (DailySchedule $r) => [
                'building' => $r->building,
                'room' => $r->room,
                'period' => $r->period,
                'class' => $r->class,
                'lecturer' => $r->lecturer,
                'incident' => $r->incident,
                'incident_detail' => $r->incident_detail,
            ])->values()->all();
        $violations = StudentViolation::query()->where('violation_date', $displayDate)->count();

        $snapshot = [
            'type' => 'daily_report',
            'date' => $displayDate,
            'total_schedules' => $total,
            'handled_schedules' => $handled,
            'incident_count' => count($incidents),
            'violation_count' => $violations,
            'incidents' => $incidents,
        ];

        return [
            'document_type' => 'daily_report',
            'source_id' => "daily_report:{$displayDate}",
            'document_title' => "Báo cáo tổng hợp công tác giám sát ngày {$displayDate}",
            'document_date' => $displayDate,
            'content_summary' => "Tổng lịch: {$total} | Đã ghi nhận: {$handled} | Sự cố: ".count($incidents)." | Vi phạm SV: {$violations}",
            'content_snapshot' => $snapshot,
            'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
        ];
    }

    public function buildUploadedFilePayload(UploadedFile $file, string $title, ?string $docDate = null, ?string $summary = null): array
    {
        $hash = hash_file('sha256', $file->getRealPath());
        $originalName = $file->getClientOriginalName();
        $displayDate = $this->normalizeDisplayDate($docDate);

        $snapshot = [
            'type' => 'other',
            'filename' => $originalName,
            'size_bytes' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'sha256' => $hash,
        ];

        return [
            'document_type' => 'other',
            'source_id' => 'file:'.substr($hash, 0, 16),
            'document_title' => trim($title) !== '' ? trim($title) : $originalName,
            'document_date' => $displayDate,
            'content_summary' => trim((string) $summary) !== ''
                ? trim((string) $summary)
                : "Chứng từ điện tử tải lên: {$originalName} (".number_format(($file->getSize() ?: 0) / 1024, 1).' KB)',
            'content_snapshot' => $snapshot,
            'content_hash' => $hash,
            'original_filename' => $originalName,
        ];
    }

    /**
     * Tự động đính kèm sheet XAC_THUC_CHU_KY_SO vào file Excel xuất ra nếu ngày đó đã được ký số hợp lệ.
     */
    public function appendExcelVerificationSheet(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet, string $documentType, string $displayDate): void
    {
        if (! Schema::hasTable('signed_documents') || trim($displayDate) === '') {
            return;
        }

        $doc = SignedDocument::query()
            ->where('document_type', $documentType)
            ->where('document_date', $displayDate)
            ->where('status', 'valid')
            ->orderByDesc('created_at')
            ->first();

        if (! $doc) {
            return;
        }

        $verifyUrl = route('digital-signatures.verify', $doc->verification_code);
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('CHU_KY_SO');
        $sheet->setCellValue('A1', 'CHỨNG THỰC CHỮ KÝ SỐ ĐIỆN TỬ (RSA-2048 & SHA-256)');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FF065F46');

        $rows = [
            ['Mã xác thực', $doc->verification_code],
            ['Tiêu đề chứng từ', $doc->document_title],
            ['Ngày chứng từ', $doc->document_date],
            ['Trạng thái', 'HỢP LỆ (Đã ký số nội bộ)'],
            ['Đường dẫn xác thực', $verifyUrl],
            ['Mã băm SHA-256', $doc->content_hash],
        ];

        $r = 3;
        foreach ($rows as [$k, $v]) {
            $sheet->setCellValue("A{$r}", $k);
            $sheet->setCellValue("B{$r}", $v);
            $sheet->getStyle("A{$r}")->getFont()->setBold(true);
            $r++;
        }

        $r++;
        $sheet->setCellValue("A{$r}", 'DANH SÁCH NGƯỜI KÝ');
        $sheet->getStyle("A{$r}")->getFont()->setBold(true);
        $r++;
        $sheet->setCellValue("A{$r}", 'Vai trò');
        $sheet->setCellValue("B{$r}", 'Họ tên');
        $sheet->setCellValue("C{$r}", 'Chức vụ / Đơn vị');
        $sheet->setCellValue("D{$r}", 'Thời gian ký');
        $sheet->getStyle("A{$r}:D{$r}")->getFont()->setBold(true);
        $r++;

        foreach (($doc->signatures ?? []) as $entry) {
            $sheet->setCellValue("A{$r}", $entry['role_label'] ?? '');
            $sheet->setCellValue("B{$r}", $entry['signer_name'] ?? '');
            $sheet->setCellValue("C{$r}", trim(($entry['signer_title'] ?? '').' — '.($entry['signer_department'] ?? ''), ' —'));
            $sheet->setCellValue("D{$r}", $entry['signed_at_label'] ?? '');
            $r++;
        }

        foreach (['A' => 24, 'B' => 36, 'C' => 36, 'D' => 24] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
    }

    /**
     * Tự động chèn ảnh chữ ký số cá nhân của người đang xuất (hoặc khớp tên người báo cáo)
     * vào vùng `(chữ ký)` trên worksheet Excel.
     */
    public function embedUserSignatureImageInWorksheet(
        \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $worksheet,
        int $signatureStartRow,
        int|string $mergeStartCol,
        int|string $mergeEndCol,
        ?User $user = null,
        ?string $fallbackSignerName = null,
        int $heightPx = 62
    ): bool {
        $startColIdx = is_int($mergeStartCol)
            ? $mergeStartCol
            : \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString((string) $mergeStartCol);
        $endColIdx = is_int($mergeEndCol)
            ? $mergeEndCol
            : \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString((string) $mergeEndCol);
        if (! Schema::hasTable('user_digital_signatures')) {
            return false;
        }

        $targetUser = $user ?? auth()->user();
        $sig = null;

        if ($targetUser instanceof User) {
            $sig = UserDigitalSignature::query()
                ->where('user_id', $targetUser->id)
                ->where('is_active', true)
                ->first();
        }

        if (! $sig && trim((string) $fallbackSignerName) !== '') {
            $sig = UserDigitalSignature::query()
                ->where('signer_name', trim((string) $fallbackSignerName))
                ->where('is_active', true)
                ->first();
        }

        if (! $sig || empty($sig->signature_image)) {
            return false;
        }

        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/i', (string) $sig->signature_image, $m)) {
            return false;
        }

        $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
        $binary = base64_decode($m[2], true);
        if ($binary === false || $binary === '') {
            return false;
        }

        // Lưu cache ảnh chữ ký (đã tự động cắt lề thừa) theo user + hash
        $cacheDir = storage_path('framework/cache/signatures');
        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $imgPath = $cacheDir.'/sig_trim_'.$sig->user_id.'_'.substr(md5($binary), 0, 12).'.png';
        if (! is_file($imgPath)) {
            $written = false;
            if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
                $im = @imagecreatefromstring($binary);
                if ($im !== false) {
                    imagesavealpha($im, true);
                    $cropped = $this->cropTransparentMargins($im);
                    if ($cropped !== null) {
                        imagesavealpha($cropped, true);
                        $written = @imagepng($cropped, $imgPath);
                        if ($cropped !== $im) {
                            imagedestroy($cropped);
                        }
                    } else {
                        $written = @imagepng($im, $imgPath);
                    }
                    imagedestroy($im);
                }
            }
            if (! $written) {
                $imgPath = $cacheDir.'/sig_'.$sig->user_id.'_'.substr(md5($binary), 0, 12).'.'.$ext;
                if (! is_file($imgPath)) {
                    file_put_contents($imgPath, $binary);
                }
            }
        }

        if (! is_file($imgPath)) {
            return false;
        }

        // Đảm bảo chiều cao 3 dòng vùng ký đủ để ảnh không đè chữ
        $totalHeightPt = 0.0;
        for ($r = $signatureStartRow; $r <= $signatureStartRow + 2; $r++) {
            $h = (float) $worksheet->getRowDimension($r)->getRowHeight();
            if ($h < 22) {
                $worksheet->getRowDimension($r)->setRowHeight(22);
                $h = 22.0;
            }
            $totalHeightPt += $h;
        }
        $totalHeightPx = (int) round($totalHeightPt * 1.333);

        // Tính kích thước hiển thị thực tế của ảnh chữ ký
        $imgSize = @getimagesize($imgPath);
        $origW = (int) ($imgSize[0] ?? 180);
        $origH = max(1, (int) ($imgSize[1] ?? 60));
        $renderH = min($heightPx, max(44, $totalHeightPx - 8));
        $renderW = (int) round($origW * ($renderH / $origH));

        // Tính chính xác tổng chiều rộng (px) của các cột gộp để căn giữa ngang
        $colWidthsPx = [];
        $totalWidthPx = 0;
        $defaultColWidth = (float) $worksheet->getDefaultColumnDimension()->getWidth();
        if ($defaultColWidth <= 0) {
            $defaultColWidth = 8.43;
        }
        for ($c = $startColIdx; $c <= $endColIdx; $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $w = (float) $worksheet->getColumnDimension($colLetter)->getWidth();
            if ($w <= 0) {
                $w = $defaultColWidth;
            }
            $px = max(24, (int) round($w * 7.5 + 5));
            $colWidthsPx[$c] = $px;
            $totalWidthPx += $px;
        }

        // Thu nhỏ thêm nếu ảnh rộng hơn 85% vùng gộp
        if ($renderW > $totalWidthPx * 0.85 && $renderW > 0) {
            $scale = ($totalWidthPx * 0.85) / $renderW;
            $renderW = (int) round($renderW * $scale);
            $renderH = max(28, (int) round($renderH * $scale));
        }

        $targetOffsetX = max(0, (int) round(($totalWidthPx - $renderW) / 2));
        $anchorColIdx = $startColIdx;
        $remainingX = $targetOffsetX;
        for ($c = $startColIdx; $c <= $endColIdx; $c++) {
            if ($remainingX < $colWidthsPx[$c] || $c === $endColIdx) {
                $anchorColIdx = $c;
                break;
            }
            $remainingX -= $colWidthsPx[$c];
        }

        $anchorCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(max(1, $anchorColIdx));
        $offsetY = max(2, (int) round(($totalHeightPx - $renderH) / 2));

        $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
        $drawing->setName('DigitalSignature');
        $drawing->setDescription('Chữ ký số: '.$sig->signer_name);
        $drawing->setPath($imgPath);
        $drawing->setHeight($renderH);
        $drawing->setCoordinates($anchorCol.$signatureStartRow);
        $drawing->setOffsetX($remainingX);
        $drawing->setOffsetY($offsetY);
        $drawing->setWorksheet($worksheet);

        return true;
    }

    private function cropTransparentMargins(\GdImage $im): ?\GdImage
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($im, $x, $y);
                $alpha = ($rgba & 0x7F000000) >> 24;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                $isVisible = $alpha < 120 && ! ($r > 248 && $g > 248 && $b > 248);
                if ($isVisible) {
                    if ($x < $minX) $minX = $x;
                    if ($y < $minY) $minY = $y;
                    if ($x > $maxX) $maxX = $x;
                    if ($y > $maxY) $maxY = $y;
                }
            }
        }

        if ($maxX < $minX || $maxY < $minY) {
            return null;
        }

        $pad = 6;
        $x0 = max(0, $minX - $pad);
        $y0 = max(0, $minY - $pad);
        $cropW = min($w - $x0, ($maxX - $minX + 1) + $pad * 2);
        $cropH = min($h - $y0, ($maxY - $minY + 1) + $pad * 2);

        $cropped = imagecrop($im, ['x' => $x0, 'y' => $y0, 'width' => $cropW, 'height' => $cropH]);

        return $cropped !== false ? $cropped : null;
    }
}

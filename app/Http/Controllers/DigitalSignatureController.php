<?php

namespace App\Http\Controllers;

use App\Models\AssetReception;
use App\Models\IncidentRecord;
use App\Models\Petition;
use App\Models\ServiceRequest;
use App\Models\SignedDocument;
use App\Models\StudentViolation;
use App\Models\User;
use App\Models\UserDigitalSignature;
use App\Services\ActivityLogService;
use App\Services\DigitalSignatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DigitalSignatureController extends Controller
{
    public function __construct(
        private DigitalSignatureService $signatures,
        private ActivityLogService $activityLogs,
    ) {}

    public function index(Request $request): View
    {
        $this->signatures->ensureTables();

        $user = $request->user();
        $userSignature = $this->signatures->getUserSignature($user);

        $type = trim((string) $request->query('type', ''));
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));

        $documents = SignedDocument::query()
            ->when($type !== '', fn ($q) => $q->where('document_type', $type))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('verification_code', 'like', "%{$search}%")
                        ->orWhere('document_title', 'like', "%{$search}%")
                        ->orWhere('content_summary', 'like', "%{$search}%")
                        ->orWhere('document_date', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('created_at')
            ->limit(150)
            ->get();

        // Pre-fill support when opened from another page (e.g., ?prefill_type=schedule&prefill_date=14/12/2026&prefill_module=in-person)
        $prefill = [
            'type' => (string) $request->query('prefill_type', 'schedule'),
            'date' => (string) $request->query('prefill_date', now('Asia/Ho_Chi_Minh')->format('d/m/Y')),
            'module' => (string) $request->query('prefill_module', 'all'),
            'source_id' => (string) $request->query('prefill_source_id', ''),
            'source_kind' => (string) $request->query('prefill_source_kind', 'service_request'),
        ];

        return view('tools.digital-signatures.index', [
            'userSignature' => $userSignature,
            'documents' => $documents,
            'documentTypes' => DigitalSignatureService::DOCUMENT_TYPES,
            'scheduleModules' => DigitalSignatureService::SCHEDULE_MODULES,
            'filters' => compact('type', 'status', 'search'),
            'prefill' => $prefill,
        ]);
    }

    public function sourceOptions(Request $request): JsonResponse
    {
        $type = trim((string) $request->query('type', ''));
        $kind = trim((string) $request->query('kind', 'service_request'));
        $q = trim((string) $request->query('q', ''));

        $items = [];

        if ($type === 'incident_record') {
            $rows = IncidentRecord::query()
                ->when($q !== '', fn ($query) => $query->where('title', 'like', "%{$q}%")->orWhere('record_number', 'like', "%{$q}%"))
                ->orderByDesc('created_at')
                ->limit(40)
                ->get();
            foreach ($rows as $r) {
                $items[] = [
                    'id' => (string) $r->id,
                    'label' => trim(($r->record_date ? "[{$r->record_date}] " : '').($r->title ?: "Biên bản #{$r->record_number}")),
                ];
            }
        } elseif ($type === 'student_violation') {
            $rows = StudentViolation::query()
                ->when($q !== '', fn ($query) => $query->where('full_name', 'like', "%{$q}%")->orWhere('student_id', 'like', "%{$q}%"))
                ->orderByDesc('created_at')
                ->limit(40)
                ->get();
            foreach ($rows as $v) {
                $items[] = [
                    'id' => (string) $v->id,
                    'label' => "[{$v->violation_date}] {$v->student_id} - {$v->full_name} ({$v->violation_type})",
                ];
            }
        } elseif ($type === 'confirmation') {
            if ($kind === 'service_request') {
                $rows = ServiceRequest::query()
                    ->when($q !== '', fn ($query) => $query->where('student_name', 'like', "%{$q}%")->orWhere('ticket_number', 'like', "%{$q}%"))
                    ->orderByDesc('created_at')
                    ->limit(40)
                    ->get();
                foreach ($rows as $r) {
                    $items[] = [
                        'id' => (string) $r->id,
                        'label' => "[{$r->reception_date}] #{$r->ticket_number} - {$r->student_name} ({$r->request_type})",
                    ];
                }
            } elseif ($kind === 'petition') {
                $rows = Petition::query()
                    ->when($q !== '', fn ($query) => $query->where('citizen_name', 'like', "%{$q}%")->orWhere('summary', 'like', "%{$q}%"))
                    ->orderByDesc('created_at')
                    ->limit(40)
                    ->get();
                foreach ($rows as $p) {
                    $items[] = [
                        'id' => (string) $p->id,
                        'label' => "[{$p->reception_date}] {$p->citizen_name} - ".Str::limit((string) $p->summary, 60),
                    ];
                }
            } else {
                $rows = AssetReception::query()
                    ->orderByDesc('created_at')
                    ->limit(40)
                    ->get();
                foreach ($rows as $a) {
                    $name = $a->asset_name ?? $a->item_name ?? ('Hồ sơ #'.$a->id);
                    $date = $a->reception_date ?? $a->date ?? '';
                    $items[] = [
                        'id' => (string) $a->id,
                        'label' => trim(($date ? "[{$date}] " : '').$name),
                    ];
                }
            }
        }

        return response()->json(['items' => $items]);
    }

    public function signers(Request $request): JsonResponse
    {
        $this->signatures->ensureTables();
        $currentUserId = (int) $request->user()->id;

        $signers = UserDigitalSignature::query()
            ->where('is_active', true)
            ->orderBy('signer_name')
            ->get(['user_id', 'signer_name', 'signer_title', 'signer_department'])
            ->map(fn (UserDigitalSignature $s) => [
                'user_id' => (int) $s->user_id,
                'signer_name' => $s->signer_name,
                'signer_title' => $s->signer_title,
                'signer_department' => $s->signer_department,
                'is_current' => (int) $s->user_id === $currentUserId,
            ])
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'current_user_id' => $currentUserId,
            'signers' => $signers,
        ]);
    }

    public function applyStamp(Request $request): JsonResponse
    {
        try {
            $this->signatures->ensureTables();
            $pin = (string) $request->input('pin', '');
            $signerUserId = (int) ($request->input('signer_user_id') ?: $request->user()->id);
            $targetUser = $signerUserId === (int) $request->user()->id
                ? $request->user()
                : User::query()->findOrFail($signerUserId);

            $sig = $this->signatures->assertValidPin($targetUser, $pin);
            $image = $sig->signature_image;
            $signedAt = now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i');

            if (empty($image)) {
                $safeName = htmlspecialchars($sig->signer_name, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $safeTitle = htmlspecialchars(trim(($sig->signer_title ? $sig->signer_title.' — ' : '').($sig->signer_department ?: '')), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="360" height="120" viewBox="0 0 360 120">'
                    .'<rect x="4" y="4" width="352" height="112" rx="10" fill="#f0fdf4" stroke="#16a34a" stroke-width="2.5"/>'
                    .'<text x="180" y="34" text-anchor="middle" font-family="Arial,sans-serif" font-size="13" font-weight="bold" fill="#15803d">✓ ĐÃ KÝ SỐ ĐIỆN TỬ</text>'
                    .'<text x="180" y="64" text-anchor="middle" font-family="Arial,sans-serif" font-size="18" font-weight="bold" fill="#0f2d6b">'.$safeName.'</text>'
                    .'<text x="180" y="86" text-anchor="middle" font-family="Arial,sans-serif" font-size="11" fill="#475569">'.$safeTitle.'</text>'
                    .'<text x="180" y="104" text-anchor="middle" font-family="Arial,sans-serif" font-size="10" fill="#64748b">'.$signedAt.'</text>'
                    .'</svg>';
                $image = 'data:image/svg+xml;base64,'.base64_encode($svg);
            }

            $context = trim((string) $request->input('context', 'Biểu mẫu'));
            $this->activityLogs->log('update', 'Chữ ký số', "Áp dụng chữ ký số của {$sig->signer_name} vào {$context}");

            return response()->json([
                'ok' => true,
                'signature_image' => $image,
                'signer_name' => $sig->signer_name,
                'signer_title' => $sig->signer_title,
                'signed_at' => $signedAt,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function saveProfile(Request $request): JsonResponse|RedirectResponse
    {
        try {
            $data = $request->validate([
                'signer_name' => ['required', 'string', 'max:150'],
                'signer_title' => ['nullable', 'string', 'max:150'],
                'signer_department' => ['nullable', 'string', 'max:150'],
                'signature_image' => ['nullable', 'string'],
                'pin' => ['nullable', 'string', 'min:4', 'max:16'],
                'rotate_key' => ['nullable', 'boolean'],
            ]);

            $sig = $this->signatures->setupOrUpdateProfile($request->user(), $data);
            $this->activityLogs->log('update', 'Chữ ký số', "Cập nhật hồ sơ chữ ký số cá nhân ({$sig->signer_name})");

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => 'Đã lưu hồ sơ chữ ký số cá nhân.',
                    'signature' => [
                        'signer_name' => $sig->signer_name,
                        'signer_title' => $sig->signer_title,
                        'signer_department' => $sig->signer_department,
                        'key_fingerprint' => $sig->key_fingerprint,
                        'has_image' => ! empty($sig->signature_image),
                    ],
                ]);
            }

            return back()->with('success', 'Đã lưu cấu hình chữ ký số cá nhân thành công.');
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function sign(Request $request): JsonResponse|RedirectResponse
    {
        try {
            $this->signatures->ensureTables();

            $docType = (string) $request->input('document_type', 'schedule');
            $pin = (string) $request->input('pin', '');
            $roleLabel = (string) $request->input('role_label', 'Người lập / Ký xác nhận');

            $payload = match ($docType) {
                'schedule' => $this->signatures->buildSchedulePayload(
                    (string) $request->input('document_date', ''),
                    (string) $request->input('schedule_module', 'all')
                ),
                'incident_record' => $this->signatures->buildIncidentRecordPayload(
                    (string) $request->input('source_id', '')
                ),
                'student_violation' => $this->signatures->buildStudentViolationPayload(
                    (string) $request->input('source_id', '')
                ),
                'confirmation' => $this->signatures->buildConfirmationPayload(
                    (string) $request->input('source_kind', 'service_request'),
                    (string) $request->input('source_id', '')
                ),
                'daily_report' => $this->signatures->buildDailyReportPayload(
                    (string) $request->input('document_date', '')
                ),
                'other' => (function () use ($request) {
                    $request->validate([
                        'document_file' => ['required', 'file', 'max:20480'],
                    ]);

                    return $this->signatures->buildUploadedFilePayload(
                        $request->file('document_file'),
                        (string) $request->input('document_title', ''),
                        (string) $request->input('document_date', ''),
                        (string) $request->input('content_summary', '')
                    );
                })(),
                default => throw new \InvalidArgumentException('Loại chứng từ không hợp lệ.'),
            };

            if ($request->filled('custom_title')) {
                $payload['document_title'] = trim((string) $request->input('custom_title'));
            }

            $doc = $this->signatures->signNewDocument(
                $request->user(),
                $pin,
                $payload,
                $roleLabel,
                $request->ip()
            );

            $this->activityLogs->log('create', 'Chữ ký số', "Ký số chứng từ {$doc->verification_code}: {$doc->document_title}");

            $printUrl = route('digital-signatures.print', $doc);
            $verifyUrl = route('digital-signatures.verify', $doc->verification_code);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => "Đã ký số thành công! Mã xác thực: {$doc->verification_code}",
                    'document' => $doc,
                    'print_url' => $printUrl,
                    'verify_url' => $verifyUrl,
                ]);
            }

            return redirect()
                ->route('digital-signatures.index')
                ->with('success', "Đã ký số thành công! Mã xác thực: {$doc->verification_code}")
                ->with('last_signed_print_url', $printUrl);
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    public function coSign(Request $request, SignedDocument $signedDocument): JsonResponse|RedirectResponse
    {
        try {
            $pin = (string) $request->input('pin', '');
            $roleLabel = (string) $request->input('role_label', 'Lãnh đạo phê duyệt');
            $doc = $this->signatures->coSignDocument($signedDocument, $request->user(), $pin, $roleLabel, $request->ip());
            $this->activityLogs->log('update', 'Chữ ký số', "Ký duyệt bổ sung ({$roleLabel}) cho chứng từ {$doc->verification_code}");

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => "Đã ký duyệt bổ sung cho chứng từ {$doc->verification_code}.",
                    'document' => $doc,
                ]);
            }

            return back()->with('success', "Đã ký duyệt bổ sung cho chứng từ {$doc->verification_code}.");
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function revoke(Request $request, SignedDocument $signedDocument): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $isAdmin = in_array(strtolower((string) ($user->role ?? '')), ['admin', 'super_admin', 'superadmin'], true);
        if ((int) $signedDocument->created_by !== (int) $user->id && ! $isAdmin) {
            abort(403, 'Chỉ người lập chứng từ hoặc Quản trị viên mới có quyền thu hồi.');
        }

        $reason = (string) $request->input('reason', 'Thu hồi theo yêu cầu');
        $this->signatures->revokeDocument($signedDocument, $user, $reason);
        $this->activityLogs->log('delete', 'Chữ ký số', "Thu hồi chữ ký số chứng từ {$signedDocument->verification_code} — Lý do: {$reason}");

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Đã thu hồi chữ ký số của chứng từ.']);
        }

        return back()->with('success', 'Đã thu hồi chữ ký số của chứng từ.');
    }

    public function printView(SignedDocument $signedDocument): View
    {
        $verification = $this->signatures->verifyDocument($signedDocument);
        $verifyUrl = route('digital-signatures.verify', $signedDocument->verification_code);
        $snapshot = $signedDocument->content_snapshot
            ? json_decode($signedDocument->content_snapshot, true)
            : null;

        return view('tools.digital-signatures.print', [
            'document' => $signedDocument,
            'verification' => $verification,
            'verifyUrl' => $verifyUrl,
            'snapshot' => is_array($snapshot) ? $snapshot : [],
            'typeLabel' => DigitalSignatureService::DOCUMENT_TYPES[$signedDocument->document_type] ?? $signedDocument->document_type,
        ]);
    }

    public function verifyPublic(Request $request, string $code): View
    {
        $this->signatures->ensureTables();
        $doc = SignedDocument::query()->where('verification_code', trim($code))->first();

        $uploadedHash = null;
        $uploadedName = null;
        if ($request->isMethod('post') && $request->hasFile('verify_file')) {
            $file = $request->file('verify_file');
            $uploadedHash = hash_file('sha256', $file->getRealPath());
            $uploadedName = $file->getClientOriginalName();
        }

        $verification = $doc ? $this->signatures->verifyDocument($doc, $uploadedHash) : null;

        return view('public.verify-signature', [
            'code' => $code,
            'document' => $doc,
            'verification' => $verification,
            'uploadedHash' => $uploadedHash,
            'uploadedName' => $uploadedName,
            'typeLabel' => $doc ? (DigitalSignatureService::DOCUMENT_TYPES[$doc->document_type] ?? $doc->document_type) : '',
        ]);
    }
}

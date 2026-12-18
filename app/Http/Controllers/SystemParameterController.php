<?php

namespace App\Http\Controllers;

use App\Services\AutomationService;
use App\Services\ParameterVerificationService;
use App\Services\SystemParameterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemParameterController extends Controller
{
    public function __construct(
        private SystemParameterService $parameters,
        private ParameterVerificationService $verification,
        private AutomationService $automation,
    ) {}

    public function index(): View
    {
        $cronToken = $this->automation->ensureCronToken();

        return view('settings.parameters.index', [
            'params' => $this->parameters->all(false),
            'saveUrl' => route('parameters.bulk'),
            'verifyUrls' => [
                'googleSheet' => route('parameters.verify.google-sheet'),
                'summaryGoogleSheet' => route('parameters.verify.summary-google-sheet'),
                'evidence' => route('parameters.verify.evidence'),
                'ai' => route('parameters.verify.ai'),
                'email' => route('parameters.verify.email'),
                'lecturerPortal' => route('parameters.verify.lecturer-portal'),
            ],
            'lecturerPortalUrl' => route('lecturer-portal.index'),
            'automationCatalog' => $this->automation->taskCatalog(),
            'automationStatuses' => $this->automation->getStatuses(),
            'automationCronUrl' => route('automation.cron', ['token' => $cronToken]),
            'automationUrls' => [
                'status' => route('parameters.automation.status'),
                'runBase' => url('settings/parameters/automation/run'),
                'regenerateToken' => route('parameters.automation.regenerate-token'),
            ],
            'pmtBotUrls' => [
                'downloadConfig' => route('parameters.pmt-bot.config'),
                'downloadPackage' => route('parameters.pmt-bot.package'),
                'uploadExe' => route('parameters.pmt-bot.upload-exe'),
            ],
            'pmtBotExeStatus' => $this->pmtBotExeStatus(),
        ]);
    }

    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $payload = $request->validate([
                'params' => ['required', 'array'],
            ]);

            $this->parameters->updateMany($payload['params']);

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật tham số hệ thống.',
            'params' => $this->parameters->all(false),
        ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Dữ liệu không hợp lệ.',
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Lỗi lưu trữ: '.$e->getMessage(),
            ], 500);
        }
    }

    public function verifyGoogleSheet(Request $request): JsonResponse
    {
        $data = $request->all();

        $result = $this->verification->verifyGoogleSheet(
            (string) ($data['googleSheetId'] ?? ''),
            (string) ($data['googleServiceAccountEmail'] ?? ''),
            (string) ($data['googlePrivateKey'] ?? ''),
            $data['faqSheetTabName'] ?? null,
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function verifySummaryGoogleSheet(Request $request): JsonResponse
    {
        $data = $request->all();

        $result = $this->verification->verifyGoogleSheet(
            (string) ($data['summaryReportGoogleSheetId'] ?? ''),
            (string) ($data['googleServiceAccountEmail'] ?? ''),
            (string) ($data['googlePrivateKey'] ?? ''),
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function verifyEvidence(Request $request): JsonResponse
    {
        $data = $request->all();

        $sheetId = trim((string) ($data['feedbackSheetId'] ?? '')) ?: trim((string) ($data['googleSheetId'] ?? ''));
        $sheetEmail = trim((string) ($data['evidenceServiceAccountEmail'] ?? '')) ?: trim((string) ($data['googleServiceAccountEmail'] ?? ''));
        $sheetKey = (string) ($data['evidencePrivateKey'] ?? '') ?: (string) ($data['googlePrivateKey'] ?? '');

        $result = $this->verification->verifyEvidence(
            $sheetId,
            $sheetEmail,
            $sheetKey,
            $data['feedbackTabName'] ?? null,
            (string) ($data['googleDriveFolderId'] ?? ''),
            $sheetEmail,
            $sheetKey,
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function verifyAi(Request $request): JsonResponse
    {
        $data = $request->all();

        $result = $this->verification->verifyAi(
            (string) ($data['aiApiKey'] ?? ''),
            (string) ($data['aiModel'] ?? 'gemini-1.5-flash'),
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->all();

        $result = $this->verification->verifySmtp(
            (string) ($data['smtpHost'] ?? ''),
            (string) ($data['smtpPort'] ?? '587'),
            (string) ($data['smtpUser'] ?? ''),
            (string) ($data['smtpPass'] ?? ''),
            (string) ($data['smtpFromName'] ?? 'Phòng Kiểm tra nội bộ'),
            true,
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function verifyLecturerPortal(Request $request): JsonResponse
    {
        $data = $request->all();

        $result = $this->verification->verifyLecturerPortal(
            (string) ($data['googleClientId'] ?? ''),
            (string) ($data['lecturerPortalEmailDomains'] ?? ''),
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function downloadPmtBotConfig(): Response
    {
        $json = json_encode(
            $this->parameters->buildPmtBotConfig(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        return response($json ?: '{}', 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="bot_config.json"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function downloadPmtBotPackage(): BinaryFileResponse|JsonResponse
    {
        $exePath = $this->pmtBotExeStoragePath();
        if (! is_file($exePath)) {
            return response()->json([
                'success' => false,
                'message' => 'Chưa có file pmt_ems_bot.exe mẫu trên máy chủ. Vui lòng tải file pmt_ems_bot.exe mẫu lên trước (1 lần duy nhất).',
            ], 404);
        }

        if (! class_exists(\ZipArchive::class)) {
            return response()->json([
                'success' => false,
                'message' => 'Máy chủ chưa bật tiện ích ZipArchive của PHP.',
            ], 500);
        }

        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }

        $zipPath = $tmpDir.'/pmt_ems_bot_'.uniqid('', true).'.zip';
        $zip = new \ZipArchive;
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể khởi tạo file nén pmt_ems_bot.zip.',
            ], 500);
        }

        $configJson = json_encode(
            $this->parameters->buildPmtBotConfig(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ) ?: '{}';

        $zip->addFile($exePath, 'pmt_ems_bot.exe');
        $zip->addFromString('bot_config.json', $configJson);
        $zip->close();

        return response()
            ->download($zipPath, 'pmt_ems_bot.zip', [
                'Content-Type' => 'application/zip',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * Tải file pmt_ems_bot.exe mẫu lên máy chủ theo từng mảnh nhỏ (chunk 4MB)
     * để vượt qua giới hạn post_max_size=8M trên shared hosting.
     */
    public function uploadPmtBotExe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'chunk' => ['required', 'file', 'max:6144'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:200'],
            'upload_id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{8,64}$/'],
            'filename' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($data['filename']) && ! str_ends_with(strtolower($data['filename']), '.exe')) {
            return response()->json(['success' => false, 'message' => 'Chỉ chấp nhận tệp thực thi .exe.'], 422);
        }

        $toolsDir = storage_path('app/tools');
        if (! is_dir($toolsDir)) {
            @mkdir($toolsDir, 0775, true);
        }

        $chunkIndex = (int) $data['chunk_index'];
        $totalChunks = (int) $data['total_chunks'];
        $partPath = $toolsDir.'/pmt_ems_bot_'.$data['upload_id'].'.part';

        $chunkStream = fopen($request->file('chunk')->getRealPath(), 'rb');
        if ($chunkStream === false) {
            return response()->json(['success' => false, 'message' => 'Không đọc được dữ liệu mảnh tải lên.'], 500);
        }

        $mode = $chunkIndex === 0 ? 'wb' : 'ab';
        $destStream = fopen($partPath, $mode);
        if ($destStream === false) {
            fclose($chunkStream);

            return response()->json(['success' => false, 'message' => 'Không ghi được vào thư mục storage/app/tools.'], 500);
        }

        stream_copy_to_stream($chunkStream, $destStream);
        fclose($chunkStream);
        fclose($destStream);

        if ($chunkIndex + 1 < $totalChunks) {
            return response()->json([
                'success' => true,
                'completed' => false,
                'chunk_index' => $chunkIndex,
            ]);
        }

        // Kiểm tra chữ ký đầu file Windows PE ("MZ")
        $fh = fopen($partPath, 'rb');
        $magic = $fh ? fread($fh, 2) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($magic !== 'MZ') {
            @unlink($partPath);

            return response()->json([
                'success' => false,
                'message' => 'Tệp tải lên không phải file thực thi Windows (.exe) hợp lệ.',
            ], 422);
        }

        $finalPath = $this->pmtBotExeStoragePath();
        if (is_file($finalPath)) {
            @unlink($finalPath);
        }
        if (! @rename($partPath, $finalPath)) {
            @unlink($partPath);

            return response()->json([
                'success' => false,
                'message' => 'Không thể hoàn tất lưu file pmt_ems_bot.exe trên máy chủ.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'completed' => true,
            'message' => 'Đã cập nhật file pmt_ems_bot.exe mẫu lên máy chủ thành công.',
            'status' => $this->pmtBotExeStatus(),
        ]);
    }

    private function pmtBotExeStoragePath(): string
    {
        return storage_path('app/tools/pmt_ems_bot.exe');
    }

    /**
     * @return array{exists: bool, size_mb: float|null, updated_at: string|null}
     */
    private function pmtBotExeStatus(): array
    {
        $path = $this->pmtBotExeStoragePath();
        if (! is_file($path)) {
            return [
                'exists' => false,
                'size_mb' => null,
                'updated_at' => null,
            ];
        }

        return [
            'exists' => true,
            'size_mb' => round(filesize($path) / 1048576, 1),
            'updated_at' => date('d/m/Y H:i', filemtime($path)),
        ];
    }
}

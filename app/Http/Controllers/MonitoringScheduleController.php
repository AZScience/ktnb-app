<?php

namespace App\Http\Controllers;

use App\Models\SystemParameter;
use App\Models\DailySchedule;
use App\Models\Employee;
use App\Models\IncidentCategory;
use App\Models\Recognition;
use App\Models\ScheduleReminder;
use App\Models\UserSetting;
use App\Services\ActivityLogService;
use App\Services\EvidenceStorageService;
use App\Services\IncidentDetailExtractionService;
use App\Services\ScheduleExcelService;
use App\Services\ScheduleLocationService;
use App\Services\ScheduleMasterDataService;
use App\Services\ScheduleRoomChecklistExportService;
use App\Services\SvtxLmsService;
use App\Services\SystemParameterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringScheduleController extends Controller
{
    public function __construct(
        private ScheduleExcelService $excel,
        private ScheduleRoomChecklistExportService $roomChecklistExport,
        private ActivityLogService $activityLog,
        private EvidenceStorageService $evidenceStorage,
        private ScheduleLocationService $locations,
        private ScheduleMasterDataService $masterDataService,
    ) {}

    public function online(Request $request): mixed
    {
        return $this->index($request, 'online');
    }

    public function inPerson(Request $request): mixed
    {
        return $this->index($request, 'in-person');
    }

    public function exams(Request $request): mixed
    {
        return $this->index($request, 'exams');
    }

    public function externalPractice(Request $request): mixed
    {
        return $this->index($request, 'external-practice');
    }

    public function homeroom(Request $request): mixed
    {
        return $this->index($request, 'homeroom');
    }

    public function extractIncidentDetail(Request $request, string $module, IncidentDetailExtractionService $extraction): JsonResponse
    {
        $data = $request->validate([
            'photo' => 'required|string',
        ]);

        return response()->json($extraction->extract($data['photo'], $module));
    }

    public function data(Request $request, string $module): JsonResponse
    {
        [$date, $dateNotice] = $this->resolveScheduleDate(
            $module,
            $request->get('date'),
            allowFallback: ! $request->has('date'),
        );

        $items = DailySchedule::query()
            ->forListTable()
            ->where('date', $date)
            ->forModule($module, $request->boolean('include_exams'), $request->boolean('include_homeroom'))
            ->orderBy('period')
            ->get();

        return response()->json([
            'date' => $date,
            'dateNotice' => $dateNotice,
            'items' => DailySchedule::mapListTableCollection($items)->values(),
        ]);
    }

    public function show(string $module, DailySchedule $schedule): JsonResponse
    {
        return response()->json([
            'item' => $schedule->toDetailArray(),
        ]);
    }

    public function edit(string $module, DailySchedule $schedule): mixed
    {
        return view('monitoring.schedules.monitor-form', [
            'item' => $schedule,
            'module' => $module,
            'title' => DailySchedule::moduleTitle($module),
            'incidentCategories' => $this->incidentCategoriesForModule($module),
            'incidentCategoriesByModule' => $this->allIncidentCategoriesByModule(),
        ]);
    }

    public function update(Request $request, string $module, DailySchedule $schedule): JsonResponse|RedirectResponse
    {
        $targetModule = null;
        foreach (['exams', 'online', 'external-practice', 'homeroom', 'in-person'] as $m) {
            if (DailySchedule::itemMatchesModule($schedule, $m)) {
                $targetModule = $m;
                break;
            }
        }
        $effectiveModule = $targetModule ?? $module;

        $incidentRule = (DailySchedule::requiresIncidentSelection($module) || DailySchedule::requiresIncidentSelection($effectiveModule))
            ? 'required|string|max:255'
            : 'nullable|string|max:255';
            
        $incidentDetailRule = (in_array($module, ['homeroom', 'external-practice']) || in_array($effectiveModule, ['homeroom', 'external-practice']))
            ? 'required|string'
            : 'nullable|string';

        $data = $request->validate([
            'employee' => 'nullable|string|max:255',
            'attending_students' => 'nullable|integer|min:0',
            'incident' => $incidentRule,
            'incident_detail' => $incidentDetailRule,
            'evidence' => 'nullable|string',
            'recognition_date' => 'nullable|string|max:20',
            'note' => 'nullable|string',
            'is_notification' => 'nullable|boolean',
            'files' => 'nullable|array',
            'files.*' => 'file|max:10240|mimes:jpg,jpeg,png,gif,webp,pdf',
            // Class fields — editable in add/copy modes
            'date' => 'sometimes|string|max:20',
            'building' => 'sometimes|nullable|string|max:255',
            'room' => 'sometimes|nullable|string|max:255',
            'period' => 'sometimes|nullable|string|max:50',
            'type' => 'sometimes|nullable|string|max:50',
            'department' => 'sometimes|nullable|string|max:255',
            'class' => 'sometimes|nullable|string|max:255',
            'student_count' => 'sometimes|nullable|integer|min:0',
            'lecturer' => 'sometimes|nullable|string|max:255',
            'proctor1' => 'sometimes|nullable|string|max:255',
            'proctor2' => 'sometimes|nullable|string|max:255',
            'proctor3' => 'sometimes|nullable|string|max:255',
            'content' => 'sometimes|nullable|string|max:500',
            'status' => 'sometimes|nullable|string|max:255',
        ], [
            'incident_detail.required' => 'Vui lòng nhập Chi tiết việc phát sinh.',
        ]);

        $previous = $schedule->only(['employee', 'incident', 'attending_students', 'evidence']);

        try {
            $evidence = $this->evidenceStorage->normalizeForStorage($data['evidence'] ?? $schedule->evidence);
            if ($request->hasFile('files')) {
                $evidence = $this->evidenceStorage->mergeEvidence($evidence, $request->file('files', []));
            }
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        unset($data['evidence']);

        $classFields = [
            'date', 'building', 'room', 'period', 'type', 'department', 'class',
            'student_count', 'lecturer', 'proctor1', 'proctor2', 'proctor3', 'content', 'status',
        ];
        foreach ($classFields as $field) {
            if (! $request->exists($field)) {
                unset($data[$field]);
            }
        }

        if ($request->exists('building') || $request->exists('room')) {
            $pair = $this->locations->normalizePair(
                $request->input('building'),
                $request->input('room'),
            );
            $data['building'] = $pair['building'];
            $data['room'] = $pair['room'];
        }

        $schedule->update([
            ...$data,
            'evidence' => $evidence,
            'is_notification' => $request->boolean('is_notification'),
            'employee' => $data['employee'] ?? $this->employeeDefault(),
            'recognition_date' => $data['recognition_date'] ?? date('d/m/Y'),
        ]);

        ScheduleReminder::markCompletedForSchedule($schedule->id, $request->user()?->id);

        $this->activityLog->log(
            'Ghi nhận giám sát',
            'DailySchedule',
            "Module {$module} · Lớp {$schedule->class} · Tiết {$schedule->period}",
            $previous,
            $schedule->fresh()->only(['employee', 'incident', 'attending_students', 'evidence']),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã lưu ghi nhận.',
                'item' => $schedule->fresh()->toListTableArray(),
            ]);
        }

        return redirect()->route("monitoring.{$module}.index", ['date' => $schedule->date])
            ->with('success', 'Đã cập nhật giám sát.');
    }

    public function clearRecording(Request $request, string $module, DailySchedule $schedule): JsonResponse|RedirectResponse
    {
        $previous = $schedule->only([
            'employee',
            'recognition_date',
            'attending_students',
            'incident',
            'incident_detail',
            'evidence',
            'is_notification',
        ]);

        $schedule->update([
            'employee' => '',
            'recognition_date' => '',
            'attending_students' => null,
            'incident' => '',
            'incident_detail' => '',
            'evidence' => '',
            'is_notification' => false,
        ]);

        $this->activityLog->log(
            'Hủy ghi nhận giám sát',
            'DailySchedule',
            "Module {$module} · Lớp {$schedule->class} · Tiết {$schedule->period}",
            $previous,
            $schedule->fresh()->only([
                'employee',
                'recognition_date',
                'attending_students',
                'incident',
                'incident_detail',
                'evidence',
                'is_notification',
            ]),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã hủy ghi nhận.',
                'item' => $schedule->fresh()->toListTableArray(),
            ]);
        }

        return redirect()->route("monitoring.{$module}.index", ['date' => $schedule->date])
            ->with('success', 'Đã hủy ghi nhận.');
    }

    public function store(Request $request, string $module): JsonResponse|RedirectResponse
    {
        $incidentDetailRule = in_array($module, ['homeroom', 'external-practice'])
            ? 'required|string'
            : 'nullable|string';

        $data = $request->validate([
            'date' => 'required|string|max:20',
            'building' => 'nullable|string|max:255',
            'room' => 'nullable|string|max:255',
            'period' => 'nullable|string|max:50',
            'type' => 'nullable|string|max:50',
            'department' => 'nullable|string|max:255',
            'class' => 'nullable|string|max:255',
            'student_count' => 'nullable|integer|min:0',
            'lecturer' => 'nullable|string|max:255',
            'proctor1' => 'nullable|string|max:255',
            'proctor2' => 'nullable|string|max:255',
            'proctor3' => 'nullable|string|max:255',
            'content' => 'nullable|string|max:500',
            'status' => 'nullable|string|max:255',
            'employee' => 'nullable|string|max:255',
            'attending_students' => 'nullable|integer|min:0',
            'incident' => 'nullable|string|max:255',
            'incident_detail' => $incidentDetailRule,
            'evidence' => 'nullable|string',
            'recognition_date' => 'nullable|string|max:20',
            'note' => 'nullable|string',
            'is_notification' => 'nullable|boolean',
            'files' => 'nullable|array',
            'files.*' => 'file|max:10240|mimes:jpg,jpeg,png,gif,webp,pdf',
        ], [
            'incident_detail.required' => 'Vui lòng nhập Chi tiết việc phát sinh.',
        ]);

        $id = 'sched-'.str_replace('-', '', $module).'-'.Str::lower(Str::random(8));

        try {
            $evidence = $this->evidenceStorage->normalizeForStorage($data['evidence'] ?? null);
            if ($request->hasFile('files')) {
                $evidence = $this->evidenceStorage->mergeEvidence($evidence, $request->file('files', []));
            }
        } catch (\RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        unset($data['evidence']);

        $pair = $this->locations->normalizePair($data['building'] ?? null, $data['room'] ?? null);

        // Thêm/Sao chép chỉ tạo lịch — không tự "Ghi nhận" (khoanh đỏ #).
        // employee + recognition_date chỉ có khi client gửi (modal Ghi nhận/Sửa).
        $schedule = DailySchedule::create([
            'id' => $id,
            'date' => $data['date'],
            'building' => $pair['building'],
            'room' => $pair['room'],
            'period' => $data['period'] ?? null,
            'type' => $data['type'] ?? null,
            'department' => $data['department'] ?? null,
            'class' => $data['class'] ?? null,
            'student_count' => $data['student_count'] ?? null,
            'lecturer' => $data['lecturer'] ?? null,
            'proctor1' => $data['proctor1'] ?? null,
            'proctor2' => $data['proctor2'] ?? null,
            'proctor3' => $data['proctor3'] ?? null,
            'content' => $data['content'] ?? null,
            'status' => $data['status'] ?? 'Phòng học',
            'employee' => array_key_exists('employee', $data) ? trim((string) ($data['employee'] ?? '')) : '',
            'attending_students' => $data['attending_students'] ?? null,
            'incident' => $data['incident'] ?? null,
            'incident_detail' => $data['incident_detail'] ?? null,
            'evidence' => $evidence,
            'recognition_date' => array_key_exists('recognition_date', $data)
                ? trim((string) ($data['recognition_date'] ?? ''))
                : '',
            'note' => $data['note'] ?? null,
            'is_notification' => $request->boolean('is_notification'),
        ]);

        $this->activityLog->log(
            'Thêm lịch giám sát',
            'DailySchedule',
            "Module {$module} · Lớp {$schedule->class} · Tiết {$schedule->period}",
            null,
            $schedule->only(['id', 'date', 'class', 'period']),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã thêm lịch.',
                'item' => $schedule->fresh()->toListTableArray(),
            ], 201);
        }

        return redirect()->route("monitoring.{$module}.index", ['date' => $schedule->date])
            ->with('success', 'Đã thêm lịch.');
    }

    public function destroy(Request $request, string $module, DailySchedule $schedule): JsonResponse|RedirectResponse
    {
        $id = $schedule->id;
        $date = $schedule->date;
        $label = "Lớp {$schedule->class} · Tiết {$schedule->period}";

        $schedule->delete();

        $this->activityLog->log(
            'Xóa lịch giám sát',
            'DailySchedule',
            "Module {$module} · {$label}",
            ['id' => $id],
            null,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã xóa lịch.',
                'id' => $id,
            ]);
        }

        return redirect()->route("monitoring.{$module}.index", ['date' => $date])
            ->with('success', 'Đã xóa lịch.');
    }

    public function export(Request $request, string $module): StreamedResponse
    {
        $date = $this->normalizeScheduleDate($request->get('date')) ?: date('d/m/Y');
        $slug = str_replace('-', '_', $module);
        $safeDate = str_replace('/', '-', $date);

        return $this->roomChecklistExport->download(
            $request,
            fn ($query) => $query->where('date', $date)->forModule($module, $request->boolean('include_exams'), $request->boolean('include_homeroom')),
            'LichHoc_'.$slug.'_'.$safeDate.'_'.date('H-i').'.xlsx',
        );
    }

    public function import(Request $request, string $module): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
            'date' => 'nullable|string|max:20',
        ]);

        $count = $this->excel->import(
            $request->file('file'),
            $request->get('date', date('d/m/Y'))
        );

        $date = $request->get('date', date('d/m/Y'));

        return redirect()->route("monitoring.{$module}.index", ['date' => $date])
            ->with('success', "Đã import {$count} tiết học.");
    }

    private function index(Request $request, string $module): mixed
    {
        [$date, $dateNotice] = $this->resolveScheduleDate(
            $module,
            $request->get('date'),
            allowFallback: ! $request->has('date'),
        );

        $viewData = [
            'items' => collect(),
            'date' => $date,
            'dateNotice' => $dateNotice,
            'module' => $module,
            'title' => DailySchedule::moduleTitle($module),
            'cardTitle' => DailySchedule::moduleCardTitle($module),
            'modalEntity' => DailySchedule::moduleModalEntity($module),
            'uiConfig' => DailySchedule::moduleUiConfig($module),
            'incidentCategories' => $this->incidentCategoriesForModule($module),
            'incidentCategoriesByModule' => $this->allIncidentCategoriesByModule(),
            'masterData' => $this->masterDataService->all(),
            'employeeDefault' => $this->employeeDefault(),
            'periodTimeTable' => app(SystemParameterService::class)->getPeriodTimeTable(),
        ];

        if (view()->exists('monitoring.schedules.index')) {
            return view('monitoring.schedules.index', $viewData);
        }

        $template = <<<'BLADE'
@extends('layouts.nttu')
@section('title', $title)
@section('page-section', $title)
@section('content')
<x-monitoring-schedule-table
    :items="$items"
    :module="$module"
    :date="$date"
    :date-notice="$dateNotice ?? null"
    :title="$title"
    :card-title="$cardTitle ?? $title"
    :modal-entity="$modalEntity ?? null"
    :ui-config="$uiConfig ?? []"
    :incident-categories="$incidentCategories"
    :incident-categories-by-module="$incidentCategoriesByModule ?? []"
    :incidentCategoriesByModule="$incidentCategoriesByModule ?? []"
    :master-data="$masterData"
    :employee-default="$employeeDefault ?? null"
/>
@endsection
BLADE;

        return response(\Illuminate\Support\Facades\Blade::render($template, $viewData));
    }

    private function employeeDefault(): string
    {
        $user = auth()->user();
        if (! $user) {
            return '';
        }

        $employee = Employee::where('email', $user->email)->first();

        return $employee?->nickname ?: $employee?->name ?: $user->name;
    }

    /**
     * @return array{0: string, 1: string|null} [date, notice if auto-fallback]
     */
    private function resolveScheduleDate(string $module, ?string $requested, bool $allowFallback = true): array
    {
        $requested = $this->normalizeScheduleDate($requested) ?: date('d/m/Y');

        $exists = DailySchedule::query()
            ->where('date', $requested)
            ->forModule($module)
            ->exists();

        if ($exists) {
            return [$requested, null];
        }

        if (! $allowFallback) {
            return [$requested, "Không có lịch ngày {$requested}."];
        }

        // Aggregate in PHP to avoid MySQL ONLY_FULL_GROUP_BY issues with ORDER BY expressions.
        $best = DailySchedule::query()
            ->forModule($module)
            ->whereNotNull('date')
            ->where('date', '!=', '')
            ->select('date')
            ->selectRaw('COUNT(*) as cnt')
            ->groupBy('date')
            ->get()
            ->sortBy([
                fn ($row) => -((int) $row->cnt),
                fn ($row) => -$this->scheduleDateSortKey((string) $row->date),
            ])
            ->first();

        if ($best) {
            return [
                $best->date,
                "Không có lịch ngày {$requested}. Đang hiển thị ngày {$best->date} ({$best->cnt} bản ghi).",
            ];
        }

        return [$requested, null];
    }

    private function normalizeScheduleDate(?string $date): ?string
    {
        if (! $date) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return sprintf('%s/%s/%s', $m[3], $m[2], $m[1]);
        }

        return $date;
    }

    private function scheduleDateSortKey(string $date): int
    {
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $date, $m)) {
            return (int) sprintf('%04d%02d%02d', $m[3], $m[2], $m[1]);
        }

        return 0;
    }

    private function allIncidentCategoriesByModule(): array
    {
        $modules = ['in-person', 'exams', 'homeroom', 'online', 'external-practice'];
        $result = [];
        foreach ($modules as $mod) {
            $result[$mod] = $this->incidentCategoriesForModule($mod)->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
            ])->values()->all();
        }

        foreach (['Thi kết thúc học phần', 'Thi trực tuyến', 'Cố vấn học tập', 'Lớp học trực tiếp', 'Lớp học trực tuyến', 'Thực hành ngoài'] as $recName) {
            $rec = Recognition::where('name', $recName)->first();
            if ($rec) {
                $cats = IncidentCategory::where('recognition_id', $rec->id)->orderBy('name')->get();
                if ($cats->isNotEmpty()) {
                    $result[$recName] = $cats->map(fn ($c) => [
                        'id' => $c->id,
                        'name' => $c->name,
                    ])->values()->all();
                }
            }
        }

        return $result;
    }

    private function incidentCategoriesForModule(string $module)
    {


        $recognitionName = DailySchedule::moduleRecognitionName($module);
        if (! $recognitionName) {
            return IncidentCategory::orderBy('name')->get();
        }

        $recognition = Recognition::where('name', $recognitionName)->first();
        if (! $recognition) {
            return IncidentCategory::orderBy('name')->get();
        }

        $filtered = IncidentCategory::where('recognition_id', $recognition->id)->orderBy('name')->get();

        return $filtered->isNotEmpty() ? $filtered : IncidentCategory::orderBy('name')->get();
    }

    public function filterPresets(Request $request, string $module): JsonResponse
    {
        $setting = UserSetting::forUser($request->user()->id);

        return response()->json([
            'presets' => $setting->getPresets($module),
        ]);
    }

    public function saveFilterPresets(Request $request, string $module): JsonResponse
    {
        $data = $request->validate([
            'presets' => 'required|array',
            'presets.*.name' => 'required|string|max:120',
            'presets.*.filters' => 'required|array',
        ]);

        $setting = UserSetting::forUser($request->user()->id);
        $setting->setPresets($module, $data['presets']);

        return response()->json([
            'message' => 'Đã lưu bộ lọc',
            'presets' => $data['presets'],
        ]);
    }

    public function fetchMeetLink(Request $request)
    {
        $module = $request->input('module');
        $source = $request->input('source', 'email'); // 'email', 'lcms', 'svtx', or 'both'

        $room = trim((string) $request->input('room'));
        $class = trim((string) $request->input('class'));
        $lecturer = trim((string) $request->input('lecturer'));
        $period = $request->input('period');
        $subject = trim((string) $request->input('subject'));
        $content = trim((string) $request->input('content'));
        $department = trim((string) $request->input('department'));
        $isHomeroom = $module === 'homeroom'
            || $request->boolean('is_homeroom')
            || (bool) preg_match('/\bSHCN[A-Z0-9_-]*\b/i', "$room $subject $content");

        $context = [
            'module' => $module,
            'date' => (string) $request->input('date', ''),
            'room' => $room,
            'class' => $class,
            'lecturer' => $lecturer,
            'lecturer_id' => trim((string) $request->input('lecturer_id', '')),
            'lecturer_email' => trim((string) $request->input('lecturer_email', '')),
            'period' => $period,
            'subject' => $subject,
            'content' => $content,
            'department' => $department,
            'is_homeroom' => $isHomeroom,
        ];

        // --- NGUỒN 3: TÌM TRONG CỔNG LMS ĐÀO TẠO TỪ XA (SVTX) ---
        if ($source === 'svtx') {
            $svtxResult = app(SvtxLmsService::class)->findMeetLink($context);

            if (! empty($svtxResult['link'])) {
                return response()->json([
                    'link' => $svtxResult['link'],
                    'score' => $svtxResult['score'] ?? 10,
                    'svtx_row' => $svtxResult['row'] ?? null,
                ]);
            }

            return response()->json([
                'error' => $svtxResult['error'] ?: 'Không tìm thấy Link Google Meet nào trên Cổng LMS Đào tạo Từ xa (SVTX).',
            ], 404);
        }

        /** @var \App\Services\SmartMeetLinkFinderService $finder */
        $finder = app(\App\Services\SmartMeetLinkFinderService::class);

        $bestLink = null;
        $bestScore = 0;
        $matchedLabel = null;

        // --- NGUỒN 1: TÌM TRONG EMAIL (GAS + bóc HTML nút/nhãn + fallback IMAP HTML) ---
        if ($source === 'email' || $source === 'both') {
            $emailRes = $finder->findFromEmail($context);
            if (! empty($emailRes['link'])) {
                $bestLink = $emailRes['link'];
                $bestScore = (int) ($emailRes['score'] ?? 1);
                $matchedLabel = $emailRes['matched_label'] ?? null;
            } elseif ($source === 'email') {
                return response()->json([
                    'error' => $emailRes['error'] ?: 'Không tìm thấy Link Google Meet nào từ Email khớp với tiêu chí.',
                ], 404);
            }
        }

        // --- NGUỒN 2: TÌM TRONG LCMS (Moodle thông minh: bắt nút JOIN CALL, nhãn GV, mod/url redirect, mod/googlemeet, mod/page, mod/forum) ---
        if (($source === 'lcms' || ($source === 'both' && ! $bestLink))) {
            $lcmsRes = $finder->findFromLcms($context);
            if (! empty($lcmsRes['link'])) {
                $bestLink = $lcmsRes['link'];
                $bestScore = (int) ($lcmsRes['score'] ?? 10);
                $matchedLabel = $lcmsRes['matched_label'] ?? null;
            } elseif ($source === 'lcms') {
                return response()->json([
                    'error' => $lcmsRes['error'] ?: 'Không tìm thấy Link Google Meet nào từ hệ thống E-Learning (LCMS) khớp với tiêu chí.',
                ], (int) ($lcmsRes['status'] ?? 404));
            }
        }

        if ($bestLink) {
            return response()->json([
                'link' => $bestLink,
                'score' => $bestScore,
                'matched_label' => $matchedLabel,
            ]);
        }

        $sourceName = $source === 'email' ? 'Email' : ($source === 'lcms' ? 'hệ thống E-Learning (LCMS)' : 'Email hoặc LCMS');

        return response()->json(['error' => "Không tìm thấy Link Google Meet nào từ $sourceName khớp với tiêu chí."], 404);
    }

    public function fetchSvtxAudit(Request $request): JsonResponse
    {
        $result = app(SvtxLmsService::class)->fetchAuditInfo([
            'date' => (string) $request->input('date', ''),
            'room' => trim((string) $request->input('room', '')),
            'class' => trim((string) $request->input('class', '')),
            'lecturer' => trim((string) $request->input('lecturer', '')),
            'period' => (string) $request->input('period', ''),
            'subject' => trim((string) $request->input('subject', '')),
        ]);

        if (! $result['success']) {
            return response()->json(['error' => $result['error'] ?: 'Không lấy được thông tin từ SVTX.'], 404);
        }

        return response()->json($result);
    }
}

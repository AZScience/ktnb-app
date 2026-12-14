<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\SystemParameter;
use App\Models\DailySchedule;
use App\Models\Employee;
use App\Models\IncidentCategory;
use App\Models\Recognition;
use App\Models\UserSetting;
use App\Services\ActivityLogService;
use App\Services\EvidenceStorageService;
use App\Services\IncidentDetailExtractionService;
use App\Services\ScheduleExcelService;
use App\Services\ScheduleLocationService;
use App\Services\ScheduleMasterDataService;
use App\Services\ScheduleRoomChecklistExportService;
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

        $mappedItems = DailySchedule::mapListTableCollection($items)->values();

        if ($module === 'in-person' && $request->boolean('include_free_rooms')) {
            $mappedItems = $mappedItems->concat($this->freeRoomRowsForDate($date))->values();
        }

        return response()->json([
            'date' => $date,
            'dateNotice' => $dateNotice,
            'items' => $mappedItems,
        ]);
    }

    private function freeRoomRowsForDate(string $date): \Illuminate\Support\Collection
    {
        $normalizeRoom = static function (?string $value): string {
            $s = mb_strtolower(trim((string) $value));
            $s = preg_replace('/\s+/', ' ', $s) ?? $s;
            return $s;
        };

        $scheduledRooms = DailySchedule::query()
            ->where('date', $date)
            ->pluck('room')
            ->filter(fn ($r) => trim((string) $r) !== '')
            ->flatMap(function ($r) use ($normalizeRoom) {
                $full = $normalizeRoom((string) $r);
                $list = [$full];
                $short = trim(explode(' - ', $full)[0]);
                if ($short !== '' && $short !== $full) {
                    $list[] = $short;
                }
                return $list;
            })
            ->unique()
            ->flip();

        $excludedKeywords = ['trực tuyến', 'online', 'ngoài', 'ngoai', 'thực hành ngoài'];

        return Classroom::query()
            ->with('buildingBlock')
            ->where(function ($q) {
                $q->whereNull('is_inactive')->orWhere('is_inactive', false);
            })
            ->orderBy('name')
            ->get()
            ->filter(function (Classroom $classroom) use ($scheduledRooms, $normalizeRoom, $excludedKeywords) {
                $roomName = trim((string) $classroom->name);
                if ($roomName === '') {
                    return false;
                }

                $buildingName = trim((string) ($classroom->buildingBlock?->name ?? ''));
                $combined = mb_strtolower($buildingName.' '.$roomName);
                foreach ($excludedKeywords as $kw) {
                    if (str_contains($combined, $kw)) {
                        return false;
                    }
                }
                if (in_array(mb_strtoupper($buildingName), ['THN', 'THỰC HÀNH NGOÀI'], true)) {
                    return false;
                }

                $normFull = $normalizeRoom($roomName);
                $normShort = trim(explode(' - ', $normFull)[0]);

                return ! $scheduledRooms->has($normFull) && ! $scheduledRooms->has($normShort);
            })
            ->map(function (Classroom $classroom) use ($date) {
                $buildingName = trim((string) ($classroom->buildingBlock?->name ?? ''));
                $buildingCode = trim((string) ($classroom->buildingBlock?->code ?? ''));
                $resolvedBuilding = $buildingName !== '' ? $buildingName : $buildingCode;
                $roomName = trim((string) $classroom->name);

                return [
                    'id' => 'free-room-'.$classroom->id,
                    'is_free_room' => true,
                    'date' => $date,
                    'building' => $resolvedBuilding,
                    'building_label' => $resolvedBuilding,
                    'building_code' => $buildingCode,
                    'room' => $roomName,
                    'room_label' => $roomName,
                    'period' => '',
                    'type' => (string) ($classroom->room_type ?? ''),
                    'department' => '',
                    'class' => '',
                    'student_count' => $classroom->seating_capacity,
                    'lecturer' => '',
                    'content' => 'Phòng trống (không có lịch)',
                    'status' => 'Phòng tự do',
                    'employee' => '',
                    'attending_students' => null,
                    'incident' => '',
                    'incident_detail' => '',
                    'recognition_date' => '',
                    'note' => '',
                    'is_notification' => false,
                    'has_evidence' => false,
                    'has_incident' => false,
                    'is_recorded' => false,
                ];
            })
            ->values();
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
        $source = $request->input('source', 'email'); // 'email' or 'lcms'
        
        $room = trim((string)$request->input('room'));
        $class = trim((string)$request->input('class'));
        $lecturer = trim((string)$request->input('lecturer'));
        $period = $request->input('period');
        $subject = trim((string)$request->input('subject'));
        $content = trim((string)$request->input('content'));
        $isHomeroom = $module === 'homeroom'
            || $request->boolean('is_homeroom')
            || (bool) preg_match('/\bSHCN[A-Z0-9_-]*\b/i', "$room $subject $content");

        $bestLink = null;
        $bestScore = 0;
        $newestTime = 0;

        // --- NGUỒN 1: TÌM TRONG EMAIL (Google Apps Script) ---
        if ($source === 'email' || $source === 'both') {
            $gasUrl = \App\Models\SystemParameter::where('key', 'gasEmailUrl')->value('value')
                ?: 'https://script.google.com/macros/s/AKfycbw77uNuc7eaLFp_6gB7YLhiycfizYjSgbuAPf5nnYSX_H3ZoakjlklmVUzi8kshL9KM/exec';
            try {
                $ch = curl_init($gasUrl);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => json_encode([
                        'room'     => $room,
                        'class'    => $class,
                        'lecturer' => $lecturer,
                        'period'   => $period,
                        'subject'  => $subject,
                    ]),
                    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT        => 40, // Increase to 40 seconds
                    CURLOPT_SSL_VERIFYPEER => false,
                ]);
                $response = curl_exec($ch);
                curl_close($ch);
                if ($response) {
                    $gasData = json_decode($response, true);
                    if (!empty($gasData['link'])) {
                        $bestLink  = $gasData['link'];
                        $bestScore = 1;
                    } elseif (!empty($gasData['error']) && $source === 'email') {
                        return response()->json(['error' => $gasData['error']], 404);
                    }
                }
            } catch (\Exception $e) {
                if ($source === 'email') {
                    return response()->json(['error' => 'Không thể kết nối đến dịch vụ email.'], 500);
                }
            }
        }

        // --- NGUỒN 2: TÌM TRONG LCMS (Moodle Scraper) ---
        if ($source === 'lcms' || $source === 'both') {
            $lcmsUrl = \App\Models\SystemParameter::where('key', 'lcmsUrl')->value('value') ?: 'https://lcms.ntt.edu.vn';
            $lcmsUser = \App\Models\SystemParameter::where('key', 'lcmsUser')->value('value');
            $lcmsPass = \App\Models\SystemParameter::where('key', 'lcmsPass')->value('value');

            if ($lcmsUrl && $lcmsUser && $lcmsPass) {
                try {
                    \Illuminate\Support\Facades\Log::info("LCMS Login: $lcmsUser");
                    $client = new \GuzzleHttp\Client(['cookies' => true, 'verify' => false, 'headers' => [
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
                    ]]);
                    
                    $loginUrl = rtrim($lcmsUrl, '/') . '/login/index.php';
                    $res1 = $client->get($loginUrl);
                    $html1 = (string)$res1->getBody();
                    
                    if (preg_match('/name="logintoken" value="([^"]+)"/', $html1, $mToken)) {
                        $loginToken = $mToken[1];
                        
                        $client->post($loginUrl, [
                            'form_params' => [
                                'username' => $lcmsUser,
                                'password' => $lcmsPass,
                                'logintoken' => $loginToken
                            ]
                        ]);
                        
                        // 4 Cấp độ ưu tiên tìm kiếm trên LCMS
                        $department = trim((string)$request->input('department'));
                        $subjectCode = '';
                        if ($subject) {
                            if (preg_match('/^([A-Z0-9]+)\s*-/', $subject, $m)) {
                                $subjectCode = $m[1];
                            } else {
                                $subjectCode = explode(' ', $subject)[0];
                            }
                        }

                        // Với Lịch sinh hoạt chủ nhiệm online: trích mã sinh hoạt (vd: SHCN75)
                        $homeroomCode = '';
                        if ($isHomeroom) {
                            foreach ([$room, $subject, $content] as $candidateText) {
                                if ($candidateText && preg_match('/\b(SHCN[A-Z0-9_-]*)\b/i', $candidateText, $mShcn)) {
                                    $homeroomCode = strtoupper($mShcn[1]);
                                    break;
                                }
                            }
                            if ($homeroomCode === '' && $room !== '' && !preg_match('/^(online|trực\s*tuyến)$/iu', $room)) {
                                if (preg_match('/^([A-Z0-9_-]{3,})/i', $room, $mRoom)) {
                                    $homeroomCode = strtoupper($mRoom[1]);
                                }
                            }
                            if ($homeroomCode === '' && $subjectCode !== '') {
                                $homeroomCode = $subjectCode;
                            }
                        }

                        $searchQueries = [];
                        if ($isHomeroom && $homeroomCode !== '') {
                            if ($class && $lecturer) {
                                $searchQueries[] = trim("$homeroomCode $class $lecturer");
                            }
                            if ($class) {
                                $searchQueries[] = trim("$homeroomCode $class");
                            }
                            if ($lecturer) {
                                $searchQueries[] = trim("$homeroomCode $lecturer");
                            }
                            if ($class && $lecturer) {
                                $searchQueries[] = trim("$class $lecturer");
                            }
                            $searchQueries[] = trim($homeroomCode);
                        } else {
                            if ($subjectCode && $class && $lecturer && $department) {
                                $searchQueries[] = trim("$subjectCode $class $lecturer $department");
                            }
                            if ($subjectCode && $class && $lecturer) {
                                $searchQueries[] = trim("$subjectCode $class $lecturer");
                            }
                            if ($subjectCode && $class) {
                                $searchQueries[] = trim("$subjectCode $class");
                            }
                            
                            // Fallbacks (Các bộ lọc nới lỏng)
                            if ($class && $lecturer) {
                                $searchQueries[] = trim("$class $lecturer");
                            }
                            if ($subjectCode) {
                                $searchQueries[] = trim($subjectCode); // Khôi phục tìm bằng Mã môn để gánh team cho search ngu của Moodle
                            }
                        }
                        
                        $searchQueries = array_values(array_filter(array_unique($searchQueries)));
                        
                        $logFile = storage_path('logs/lcms_debug.log');
                        file_put_contents($logFile, "=== BẮT ĐẦU TÌM KIẾM LCMS (" . date('Y-m-d H:i:s') . ") ===\n");
                        file_put_contents($logFile, "Mode: " . ($isHomeroom ? "HOMEROOM (Code='$homeroomCode')" : "ONLINE (SubCode='$subjectCode')") . ", Class='$class', Lec='$lecturer'\n", FILE_APPEND);
                        file_put_contents($logFile, "Tổng cộng có " . count($searchQueries) . " lệnh tìm kiếm: " . implode(" | ", $searchQueries) . "\n\n", FILE_APPEND);

                        $bestLink = null;
                        $bestScore = 0;
                        
                        foreach ($searchQueries as $searchTerm) {
                            if (!$searchTerm) continue;
                            
                            try {
                                file_put_contents($logFile, "-> Lệnh tìm: '$searchTerm'\n", FILE_APPEND);
                                $searchQuery = urlencode($searchTerm);
                                $searchUrl = rtrim($lcmsUrl, '/') . '/course/search.php?areaids=core_course-course&q=' . $searchQuery;
                                
                                $resSearch = $client->get($searchUrl, [
                                    'allow_redirects' => ['track_redirects' => true],
                                    'timeout' => 15, // Đặt timeout cho mỗi truy vấn để tránh treo toàn bộ
                                    'http_errors' => false // Không ném exception nếu Moodle lỗi 50x
                                ]);
                                
                                file_put_contents($logFile, "   HTTP Status: " . $resSearch->getStatusCode() . "\n", FILE_APPEND);
                                
                                if ($resSearch->getStatusCode() >= 400) {
                                    file_put_contents($logFile, "   Bỏ qua do lỗi HTTP!\n", FILE_APPEND);
                                    continue;
                                }
                                
                                $htmlSearch = (string)$resSearch->getBody();
                                
                                $redirectHistory = $resSearch->getHeader('X-Guzzle-Redirect-History');
                                $currentUrl = empty($redirectHistory) ? $searchUrl : end($redirectHistory);
                                
                                $courseUrlsForTerm = [];
                                if (strpos($currentUrl, 'course/view.php') !== false) {
                                    $courseUrlsForTerm[] = $currentUrl;
                                    file_put_contents($logFile, "   Redirect thẳng vào khóa học!\n", FILE_APPEND);
                                } else {
                                    if (preg_match_all('/href="([^"]+course\/view\.php\?id=\d+)[^"]*"/i', $htmlSearch, $mCourses)) {
                                        $courseUrlsForTerm = array_unique($mCourses[1]);
                                        file_put_contents($logFile, "   Tìm thấy " . count($courseUrlsForTerm) . " khóa học.\n", FILE_APPEND);
                                    } else {
                                        file_put_contents($logFile, "   Không thấy khóa học nào.\n", FILE_APPEND);
                                    }
                                }
                                
                                if (!empty($courseUrlsForTerm)) {
                                    foreach (array_slice($courseUrlsForTerm, 0, 10) as $courseUrl) {
                                        $courseUrl = str_replace('&amp;', '&', $courseUrl);
                                        file_put_contents($logFile, "   => Check khóa: $courseUrl\n", FILE_APPEND);
                                        
                                        if ($courseUrl !== $currentUrl) {
                                            $resCourse = $client->get($courseUrl, ['timeout' => 10, 'http_errors' => false]);
                                            $htmlCourse = (string)$resCourse->getBody();
                                        } else {
                                            $htmlCourse = $htmlSearch;
                                        }
                                        
                                        // KIỂM TRA ĐIỀU KIỆN TIÊN QUYẾT: Khóa học phải khớp lớp (hoặc mã sinh hoạt với SHCN)!
                                        $courseText = preg_replace('/[\s\-]/', '', strtolower(strip_tags($htmlCourse)));
                                        $classMatched = !$class || strpos($courseText, preg_replace('/[\s\-]/', '', strtolower($class))) !== false;
                                        $homeroomMatched = $isHomeroom && $homeroomCode !== ''
                                            && strpos($courseText, preg_replace('/[\s\-]/', '', strtolower($homeroomCode))) !== false;

                                        if (!$classMatched && !$homeroomMatched) {
                                            file_put_contents($logFile, "      => BỎ QUA vì không khớp class '$class'" . ($homeroomCode ? " và mã '$homeroomCode'" : "") . "\n", FILE_APPEND);
                                            continue;
                                        }
                                        file_put_contents($logFile, "      => CHẤP NHẬN (" . ($classMatched ? 'CLASS' : 'SHCN_CODE') . ")!\n", FILE_APPEND);
                                        
                                        $linkPositions = [];
        
                                        // Link trực tiếp
                                        if (preg_match_all('/https:\/\/meet\.google\.com\/[a-z0-9\-]+/i', $htmlCourse, $mLinks, PREG_OFFSET_CAPTURE)) {
                                            foreach ($mLinks[0] as $match) {
                                                $linkPositions[$match[1]] = $match[0];
                                                file_put_contents($logFile, "         - Link trực tiếp: " . $match[0] . "\n", FILE_APPEND);
                                            }
                                        }
        
                                        // Link ẩn qua mod/url/view.php
                                        if (preg_match_all('/href="([^"]*mod\/url\/view\.php\?id=\d+)"/i', $htmlCourse, $mUrlMods, PREG_OFFSET_CAPTURE)) {
                                            $checkedUrls = [];
                                            foreach ($mUrlMods[1] as $match) {
                                                $urlMod = $match[0];
                                                $offset = $match[1];
                                                
                                                if (in_array($urlMod, $checkedUrls)) continue;
                                                if (count($checkedUrls) >= 5) break; 
                                                $checkedUrls[] = $urlMod;
                                                
                                                $urlMod = str_replace('&amp;', '&', $urlMod);
                                                try {
                                                    $resUrl = $client->get($urlMod, ['timeout' => 10]);
                                                    $htmlUrl = (string)$resUrl->getBody();
                                                    
                                                    if (preg_match('/https:\/\/meet\.google\.com\/[a-z0-9\-]+/i', $htmlUrl, $mMeetHidden)) {
                                                        $linkPositions[$offset] = $mMeetHidden[0];
                                                        file_put_contents($logFile, "         - Link ẩn: " . $mMeetHidden[0] . "\n", FILE_APPEND);
                                                    }
                                                } catch (\Exception $e) {}
                                            }
                                        }
        
                                        if (!empty($linkPositions)) {
                                            ksort($linkPositions);
                                            $bestLink = end($linkPositions);
                                            $bestScore = 10;
                                            file_put_contents($logFile, "      => CHỐT LINK: $bestLink\n", FILE_APPEND);
                                            break 2; // Thoát khỏi 2 vòng lặp foreach
                                        } else {
                                            file_put_contents($logFile, "      => KHÔNG TÌM THẤY LINK NÀO!\n", FILE_APPEND);
                                        }
                                    }
                                }
                            } catch (\Exception $e) {
                                file_put_contents($logFile, "   => NGOẠI LỆ: " . $e->getMessage() . "\n", FILE_APPEND);
                                \Illuminate\Support\Facades\Log::warning("LCMS Search Query Failed: " . $e->getMessage());
                                continue;
                            }
                        }
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("LCMS Exception: " . $e->getMessage());
                }
            } else if ($source === 'lcms') {
                return response()->json(['error' => 'Chưa cấu hình tài khoản LCMS trong hệ thống.'], 400);
            }
        }

        if ($bestLink) {
            return response()->json(['link' => $bestLink, 'score' => $bestScore]);
        }
        
        $sourceName = $source === 'email' ? 'Email' : ($source === 'lcms' ? 'hệ thống E-Learning (LCMS)' : 'Email hoặc LCMS');
        return response()->json(['error' => "Không tìm thấy Link Google Meet nào từ $sourceName khớp với tiêu chí."], 404);
    }
}

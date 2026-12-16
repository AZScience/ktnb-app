<?php

namespace App\Http\Controllers;

use App\Services\AutomationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AutomationController extends Controller
{
    public function __construct(
        private AutomationService $automation,
    ) {}

    public function status(): JsonResponse
    {
        $token = $this->automation->ensureCronToken();

        return response()->json([
            'ok' => true,
            'catalog' => $this->automation->taskCatalog(),
            'statuses' => $this->automation->getStatuses(),
            'cron_token' => $token,
            'cron_url' => route('automation.cron', ['token' => $token]),
        ]);
    }

    public function runTask(Request $request, string $task): JsonResponse
    {
        $options = [
            'trigger' => 'manual',
            'force' => true,
        ];

        if ($request->filled('date')) {
            $options['date'] = (string) $request->input('date');
        }
        if ($request->filled('module')) {
            $options['module'] = (string) $request->input('module');
        }
        if ($request->filled('limit')) {
            $options['limit'] = (int) $request->input('limit');
        }
        if (is_array($request->input('ids'))) {
            $options['ids'] = array_values(array_filter(array_map('strval', $request->input('ids'))));
        }
        if ($request->has('overwrite')) {
            $options['overwrite'] = $request->boolean('overwrite');
        }

        $result = $this->automation->runTask($task, $options);

        return response()->json([
            'ok' => (bool) ($result['ok'] ?? false),
            'result' => $result,
            'statuses' => $this->automation->getStatuses(),
        ], ! empty($result['ok']) ? 200 : 422);
    }

    public function runMonitoringBatch(Request $request, string $task): JsonResponse
    {
        if (! in_array($task, ['meet_links', 'svtx_audit'], true)) {
            return response()->json([
                'ok' => false,
                'message' => 'Tác vụ không hợp lệ cho trang giám sát.',
            ], 422);
        }

        return $this->runTask($request, $task);
    }

    public function regenerateToken(): JsonResponse
    {
        $token = $this->automation->regenerateCronToken();

        return response()->json([
            'ok' => true,
            'cron_token' => $token,
            'cron_url' => route('automation.cron', ['token' => $token]),
            'message' => 'Đã tạo mã bảo mật Cron mới.',
        ]);
    }

    public function cronTick(Request $request): JsonResponse
    {
        $expected = $this->automation->ensureCronToken();
        $provided = trim((string) ($request->query('token') ?? $request->header('X-Automation-Token') ?? ''));

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'ok' => false,
                'message' => 'Token không hợp lệ.',
            ], 403);
        }

        $task = trim((string) $request->query('task', ''));
        if ($task !== '') {
            $result = $this->automation->runTask($task, [
                'trigger' => 'cron_direct',
                'date' => (string) $request->query('date', ''),
            ]);

            return response()->json($result, ! empty($result['ok']) ? 200 : 422);
        }

        $result = $this->automation->runDueTasks();

        return response()->json($result);
    }

    public function webCronTick(): JsonResponse
    {
        if (Cache::has('automation:web_cron_cooldown')) {
            return response()->json(['ok' => true, 'skipped' => true]);
        }

        Cache::put('automation:web_cron_cooldown', now()->toIso8601String(), 240);

        return response()->json($this->automation->runDueTasks());
    }
}

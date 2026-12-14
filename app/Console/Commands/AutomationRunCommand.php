<?php

namespace App\Console\Commands;

use App\Services\AutomationService;
use Illuminate\Console\Command;

class AutomationRunCommand extends Command
{
    protected $signature = 'automation:run {task? : Tên tác vụ cụ thể (để trống để chạy các tác vụ đến lịch)} {--date= : Ngày mục tiêu dd/mm/yyyy hoặc yyyy-mm-dd} {--force : Bỏ qua công tắc tổng}';

    protected $description = 'Chạy các tác vụ tự động hóa của hệ thống KTNB';

    public function handle(AutomationService $automation): int
    {
        $task = $this->argument('task');
        $options = [];
        if ($this->option('date')) {
            $options['date'] = (string) $this->option('date');
        }
        if ($this->option('force')) {
            $options['force'] = true;
        }

        if ($task) {
            $result = $automation->runTask((string) $task, $options);
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return ! empty($result['ok']) ? self::SUCCESS : self::FAILURE;
        }

        $result = $automation->runDueTasks((bool) $this->option('force'));
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return ! empty($result['ok']) ? self::SUCCESS : self::FAILURE;
    }
}

<?php

declare(strict_types=1);

namespace App\Commands;

final class StatusCommand extends ToolCommand
{
    protected $signature = 'serve:status {--json : The status as JSON}';

    protected $description = 'Show the service: version, workspaces and their running timers';

    public function handle(): int
    {
        $status = $this->callService('status');
        if ($status === null) {
            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->json($status);

            return self::SUCCESS;
        }

        $this->line("togglmultitimer {$status['version']}, service pid {$status['pid']} since {$status['started_at']}");
        $this->line("Home: {$status['home']}");
        if ($status['workspaces'] === []) {
            $this->line('No workspaces yet: add one with `togglmultitimer workspace:add`.');
        }
        foreach ($status['workspaces'] as $workspace) {
            $toggl = $workspace['booking'] === 'toggl' ? ($workspace['token_set'] ? 'Toggl' : 'Toggl, no token yet') : 'local';
            $this->line("  {$workspace['slug']}: {$workspace['running']} running ({$toggl})");
        }
        foreach ($status['problems'] as $problem) {
            $this->warn($problem);
        }

        return self::SUCCESS;
    }
}

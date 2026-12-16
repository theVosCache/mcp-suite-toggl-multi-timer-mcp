<?php

declare(strict_types=1);

namespace App\Commands;

final class WorkspaceAddCommand extends ToolCommand
{
    protected $signature = 'workspace:add {slug : A short name, such as epartment}
        {--name= : The name to show (default: the slug)}
        {--booking=toggl : toggl (booked into Toggl) or local (booked here, without Toggl)}
        {--toggl-workspace= : The Toggl workspace id (default: the token\'s default workspace)}
        {--closing-time=17:00 : HH:MM at which running timers stop; empty turns it off}';

    protected $description = 'Add a workspace';

    public function handle(): int
    {
        $params = ['slug' => (string) $this->argument('slug'), 'booking' => (string) $this->option('booking'), 'closing_time' => (string) $this->option('closing-time')];
        if ($this->option('name') !== null) {
            $params['name'] = (string) $this->option('name');
        }
        if ($this->option('toggl-workspace') !== null) {
            $params['toggl_workspace_id'] = (string) $this->option('toggl-workspace');
        }
        $answer = $this->callService('workspace.add', $params);
        if ($answer === null) {
            return self::FAILURE;
        }
        $this->info("Added workspace {$answer['workspace']['slug']}.");
        if ($answer['workspace']['booking'] === 'toggl') {
            $this->line("Set its Toggl token with `togglmultitimer workspace:token {$answer['workspace']['slug']}`.");
        }

        return self::SUCCESS;
    }
}

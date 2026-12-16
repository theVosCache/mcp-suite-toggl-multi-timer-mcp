<?php

declare(strict_types=1);

namespace App\Commands;

final class WorkspaceUpdateCommand extends ToolCommand
{
    protected $signature = 'workspace:update {slug : The workspace}
        {--name= : The name to show}
        {--booking= : toggl or local}
        {--toggl-workspace= : The Toggl workspace id; empty: the token\'s default}
        {--closing-time= : HH:MM at which running timers stop; empty turns it off}';

    protected $description = 'Change a workspace\'s settings';

    public function handle(): int
    {
        $params = ['slug' => (string) $this->argument('slug')];
        foreach (['name' => 'name', 'booking' => 'booking', 'toggl-workspace' => 'toggl_workspace_id', 'closing-time' => 'closing_time'] as $option => $param) {
            if ($this->option($option) !== null) {
                $params[$param] = (string) $this->option($option);
            }
        }
        if (count($params) === 1) {
            $this->sayError('Nothing to change: give one of --name, --booking, --toggl-workspace or --closing-time.');

            return self::FAILURE;
        }
        if ($this->callService('workspace.update', $params) === null) {
            return self::FAILURE;
        }
        $this->info("Changed workspace {$params['slug']}.");

        return self::SUCCESS;
    }
}

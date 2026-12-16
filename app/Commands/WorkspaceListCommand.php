<?php

declare(strict_types=1);

namespace App\Commands;

final class WorkspaceListCommand extends ToolCommand
{
    protected $signature = 'workspace:list {--json : As JSON}';

    protected $description = 'List the workspaces';

    public function handle(): int
    {
        $answer = $this->callService('workspace.list');
        if ($answer === null) {
            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->json($answer);

            return self::SUCCESS;
        }
        if ($answer['workspaces'] === []) {
            $this->line('No workspaces yet: add one with `togglmultitimer workspace:add`.');

            return self::SUCCESS;
        }
        $this->table(
            ['Workspace', 'Name', 'Booking', 'Toggl workspace', 'Token', 'Closing time', 'Running'],
            array_map(fn (array $w): array => [
                $w['slug'],
                $w['name'],
                $w['booking'],
                $w['booking'] === 'toggl' ? ($w['toggl_workspace_id'] ?? 'default') : '-',
                $w['booking'] === 'toggl' ? ($w['token_set'] ? 'set' : 'not set') : '-',
                $w['closing_time'] ?? 'off',
                $w['running'],
            ], $answer['workspaces']),
        );

        return self::SUCCESS;
    }
}

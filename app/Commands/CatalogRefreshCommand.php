<?php

declare(strict_types=1);

namespace App\Commands;

final class CatalogRefreshCommand extends ToolCommand
{
    protected $signature = 'catalog:refresh {workspace : A Toggl workspace}';

    protected $description = 'Check a workspace\'s cached Toggl projects and tasks against Toggl';

    public function handle(): int
    {
        $answer = $this->callService('catalog.refresh', ['workspace' => (string) $this->argument('workspace')]);
        if ($answer === null) {
            return self::FAILURE;
        }
        $r = $answer['refreshed'];
        $this->info("Refreshed: {$r['projects']} project(s) kept, {$r['dropped']} dropped, {$r['task_lists']} task list(s) fetched again.");

        return self::SUCCESS;
    }
}

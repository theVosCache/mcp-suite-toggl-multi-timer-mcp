<?php

declare(strict_types=1);

namespace App\Commands;

final class CatalogSearchCommand extends ToolCommand
{
    protected $signature = 'catalog:search {workspace : A Toggl workspace} {search? : Part of a project\'s name} {--json : As JSON}';

    protected $description = 'Search a workspace\'s Toggl projects and tasks (from its cache)';

    public function handle(): int
    {
        $answer = $this->callService('catalog.search', ['workspace' => (string) $this->argument('workspace'), 'search' => (string) $this->argument('search')]);
        if ($answer === null) {
            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->json($answer);

            return self::SUCCESS;
        }
        foreach ($answer['projects'] as $project) {
            $this->line("{$project['id']}  {$project['name']}");
            foreach ($project['tasks'] ?? [] as $task) {
                $this->line("    {$task['id']}  {$task['name']}");
            }
        }
        $this->line($answer['projects'] === [] ? 'No projects match.' : "From the cache of {$answer['fetched_at']}.");

        return self::SUCCESS;
    }
}

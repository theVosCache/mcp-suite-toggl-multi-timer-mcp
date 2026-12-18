<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Toggl;

use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Timers\ProjectResolver;
use App\TogglMultiTimer\Timers\TimerProblem;
use App\TogglMultiTimer\Workspaces\Workspace;
use Closure;

/**
 * Resolves a project and task against the workspace's Toggl catalog (cache first). Without a token, or when Toggl
 * cannot be asked, they are kept as given with a warning, so the timer still starts.
 */
final readonly class CatalogResolver implements ProjectResolver
{
    /**
     * @param  Closure(Workspace): TogglClient  $clients
     */
    public function __construct(private Database $db, private Closure $clients) {}

    public function resolve(Workspace $workspace, ?array $project, ?array $task): array
    {
        $toggl = ($this->clients)($workspace);
        if (! $toggl->isConfigured()) {
            return [$project, $task, ['Workspace '.$workspace->slug.' has no Toggl token yet, so the project and task were kept as given (not checked).']];
        }
        try {
            $catalog = new TogglCatalog($this->db, $workspace, $toggl);
            $found = $catalog->project($project['id'] ?? null, $project['name'] ?? null);
            $resolvedTask = $task === null ? null : $catalog->task($found, $task['id'] ?? null, $task['name'] ?? null);
        } catch (TogglError $error) {
            return [$project, $task, ['Toggl could not be asked, so the project and task were kept as given: '.$error->getMessage()]];
        } catch (TimerProblem $problem) {
            throw $problem;
        }

        return [['id' => $found['id'], 'name' => $found['name']], $resolvedTask, []];
    }
}

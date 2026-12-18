<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Timers;

use App\TogglMultiTimer\Workspaces\Workspace;

/**
 * Keeps the project and task as they were given (no Toggl to check them against).
 */
final class AsGivenResolver implements ProjectResolver
{
    public function resolve(Workspace $workspace, ?array $project, ?array $task): array
    {
        return [$project, $task, []];
    }
}

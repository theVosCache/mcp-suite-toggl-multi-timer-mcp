<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Timers;

use App\TogglMultiTimer\Workspaces\Workspace;

/**
 * Turns the project and task an AI or the user gave (a name, an id, or both) into what the workspace's Toggl knows.
 */
interface ProjectResolver
{
    /**
     * @param  array{id: int|null, name: string|null}|null  $project
     * @param  array{id: int|null, name: string|null}|null  $task
     * @return array{0: array{id: int|null, name: string|null}|null, 1: array{id: int|null, name: string|null}|null, 2: list<string>} project, task, warnings
     *
     * @throws TimerProblem when they cannot be resolved (with the candidates)
     */
    public function resolve(Workspace $workspace, ?array $project, ?array $task): array;
}

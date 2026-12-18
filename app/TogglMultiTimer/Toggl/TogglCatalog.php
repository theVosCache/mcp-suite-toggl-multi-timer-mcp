<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Toggl;

use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Timers\TimerProblem;
use App\TogglMultiTimer\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use TheVosCache\McpSuite\Common\Time\LocalTime;

/**
 * One workspace's cache of its Toggl projects and tasks (cache first, as in mdvrc). Toggl is called only when there
 * is no cache, for what is missing (once per lookup), or on refresh(), which checks only what is cached.
 */
final readonly class TogglCatalog
{
    public function __construct(private Database $db, private Workspace $workspace, private TogglClient $toggl) {}

    public function fetchedAt(): ?string
    {
        $at = $this->db->value('SELECT fetched_at FROM toggl_catalogs WHERE workspace = ?', [$this->workspace->slug]);

        return is_string($at) ? $at : null;
    }

    /**
     * A project by id, or by name ("Client / Project", the project's own name, or a part that matches only one).
     * With both, they must agree.
     *
     * @return array{id: int, name: string, billable: bool|null}
     *
     * @throws TimerProblem with the candidates when it is not found or not clear
     * @throws TogglError
     */
    public function project(?int $id, ?string $name): array
    {
        $fetched = $this->fetchedAt() === null;
        if ($fetched) {
            $this->fetchProjects();
        }
        while (true) {
            $found = $this->findProject($this->projects(), $id, $name);
            if (is_array($found) || $fetched) {
                break;
            }
            $this->fetchProjects();
            $fetched = true;
        }

        return is_array($found) ? $found : throw new TimerProblem($found);
    }

    /**
     * A task of a project, by id or name. With both, they must agree.
     *
     * @param  array{id: int, name: string, billable: bool|null}  $project
     * @return array{id: int, name: string}
     *
     * @throws TimerProblem
     * @throws TogglError
     */
    public function task(array $project, ?int $id, ?string $name): array
    {
        $fetched = false;
        if (! $this->tasksFetched($project['id'])) {
            $this->fetchTasks($project['id']);
            $fetched = true;
        }
        while (true) {
            $found = $this->findTask($this->tasks($project['id']), $id, $name, $project['name']);
            if (is_array($found) || $fetched) {
                break;
            }
            $this->fetchTasks($project['id']);
            $fetched = true;
        }

        return is_array($found) ? $found : throw new TimerProblem($found);
    }

    /**
     * Projects whose name holds $search (all without one), with their tasks when those were fetched. When the search
     * matches exactly one project whose tasks were never fetched, they are fetched now.
     *
     * @return array{fetched_at: string|null, projects: list<array{id: int, name: string, billable: bool|null, tasks: list<array{id: int, name: string}>|null}>}
     *
     * @throws TogglError
     */
    public function search(?string $search): array
    {
        $hadCache = $this->fetchedAt() !== null;
        if (! $hadCache) {
            $this->fetchProjects();
        }
        $needle = self::normalise((string) $search);
        $hits = fn (): array => array_values(array_filter($this->projects(), fn (array $project): bool => $needle === '' || str_contains(self::normalise($project['name']), $needle)));
        $found = $hits();
        if ($found === [] && $needle !== '' && $hadCache) {
            $this->fetchProjects();
            $found = $hits();
        } elseif (count($found) === 1 && ! $this->tasksFetched($found[0]['id'])) {
            $this->fetchTasks($found[0]['id']);
        }

        return [
            'fetched_at' => $this->fetchedAt(),
            'projects' => array_map(fn (array $project): array => [
                ...$project,
                'tasks' => $this->tasksFetched($project['id']) ? $this->tasks($project['id']) : null,
            ], $found),
        ];
    }

    /**
     * Checks what is cached against Toggl: cached projects renamed or dropped (closed, deleted), new ones not added,
     * and the task lists fetched before fetched again. Without a cache, the projects are fetched.
     *
     * @return array{projects: int, dropped: int, task_lists: int}
     *
     * @throws TogglError
     */
    public function refresh(): array
    {
        if ($this->fetchedAt() === null) {
            $this->fetchProjects();

            return ['projects' => count($this->projects()), 'dropped' => 0, 'task_lists' => 0];
        }
        $fresh = [];
        foreach ($this->toggl->projects() as $project) {
            if ($project['active']) {
                $fresh[$project['id']] = $project;
            }
        }
        $cached = $this->projects();
        $kept = 0;
        $lists = 0;
        foreach ($cached as $project) {
            if (! isset($fresh[$project['id']])) {
                $this->db->run('DELETE FROM toggl_projects WHERE workspace = ? AND id = ?', [$this->workspace->slug, $project['id']]);

                continue;
            }
            $kept++;
            $this->db->run('UPDATE toggl_projects SET name = ?, billable = ? WHERE workspace = ? AND id = ?', [
                $fresh[$project['id']]['name'], self::bool($fresh[$project['id']]['billable']), $this->workspace->slug, $project['id'],
            ]);
            if ($this->tasksFetched($project['id'])) {
                $this->fetchTasks($project['id']);
                $lists++;
            }
        }
        $this->touch();

        return ['projects' => $kept, 'dropped' => count($cached) - $kept, 'task_lists' => $lists];
    }

    /**
     * @return list<array{id: int, name: string, billable: bool|null}>
     */
    private function projects(): array
    {
        return array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'billable' => $row['billable'] === null ? null : (bool) $row['billable'],
        ], $this->db->rows('SELECT id, name, billable FROM toggl_projects WHERE workspace = ? ORDER BY name, id', [$this->workspace->slug]));
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function tasks(int $projectId): array
    {
        return array_map(
            fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $this->db->rows('SELECT id, name FROM toggl_tasks WHERE workspace = ? AND project_id = ? ORDER BY name, id', [$this->workspace->slug, $projectId]),
        );
    }

    private function tasksFetched(int $projectId): bool
    {
        return $this->db->value('SELECT tasks_fetched_at FROM toggl_projects WHERE workspace = ? AND id = ?', [$this->workspace->slug, $projectId]) !== null;
    }

    /** The active projects from Toggl, keeping the task lists of the ones that stay. */
    private function fetchProjects(): void
    {
        $active = array_values(array_filter($this->toggl->projects(), fn (array $project): bool => $project['active']));
        $this->db->transaction(function () use ($active): void {
            $ids = array_map(fn (array $project): int => $project['id'], $active);
            foreach ($this->projects() as $cached) {
                if (! in_array($cached['id'], $ids, true)) {
                    $this->db->run('DELETE FROM toggl_projects WHERE workspace = ? AND id = ?', [$this->workspace->slug, $cached['id']]);
                }
            }
            foreach ($active as $project) {
                $this->db->run(
                    'INSERT INTO toggl_projects (workspace, id, name, billable) VALUES (?, ?, ?, ?)
                     ON CONFLICT (workspace, id) DO UPDATE SET name = excluded.name, billable = excluded.billable',
                    [$this->workspace->slug, $project['id'], $project['name'], self::bool($project['billable'])],
                );
            }
            $this->touch();
        });
    }

    private function fetchTasks(int $projectId): void
    {
        $tasks = $this->toggl->tasks($projectId);
        $this->db->transaction(function () use ($projectId, $tasks): void {
            $this->db->run('DELETE FROM toggl_tasks WHERE workspace = ? AND project_id = ?', [$this->workspace->slug, $projectId]);
            foreach ($tasks as $task) {
                $this->db->run('INSERT INTO toggl_tasks (workspace, project_id, id, name) VALUES (?, ?, ?, ?)', [$this->workspace->slug, $projectId, $task['id'], $task['name']]);
            }
            $this->db->run('UPDATE toggl_projects SET tasks_fetched_at = ? WHERE workspace = ? AND id = ?', [LocalTime::iso(CarbonImmutable::now()), $this->workspace->slug, $projectId]);
        });
    }

    private function touch(): void
    {
        $this->db->run(
            'INSERT INTO toggl_catalogs (workspace, fetched_at) VALUES (?, ?) ON CONFLICT (workspace) DO UPDATE SET fetched_at = excluded.fetched_at',
            [$this->workspace->slug, LocalTime::iso(CarbonImmutable::now())],
        );
    }

    /**
     * @param  list<array{id: int, name: string, billable: bool|null}>  $projects
     * @return array{id: int, name: string, billable: bool|null}|string the project, or why none
     */
    private function findProject(array $projects, ?int $id, ?string $name): array|string
    {
        $named = $name === null || trim($name) === '' ? null : $name;
        if ($id !== null) {
            foreach ($projects as $project) {
                if ($project['id'] === $id) {
                    if ($named !== null && ! self::nameFits($project['name'], $named)) {
                        return "Toggl project {$id} is '{$project['name']}', not '{$named}'. Check which one is meant.";
                    }

                    return $project;
                }
            }

            return "No active Toggl project has id {$id}.".self::candidates($projects, $named ?? '');
        }
        if ($named === null) {
            return 'Give the Toggl project by name or id.';
        }
        $hits = self::match($projects, $named);
        if (count($hits) === 1) {
            return $hits[0];
        }

        return $hits === []
            ? "No active Toggl project matches '{$named}'.".self::candidates($projects, $named)
            : "'{$named}' matches several Toggl projects; give the id:\n".self::listing($hits);
    }

    /**
     * @param  list<array{id: int, name: string}>  $tasks
     * @return array{id: int, name: string}|string
     */
    private function findTask(array $tasks, ?int $id, ?string $name, string $project): array|string
    {
        $named = $name === null || trim($name) === '' ? null : $name;
        $all = $tasks === [] ? " '{$project}' has no active tasks." : " The active tasks of '{$project}':\n".self::listing($tasks);
        if ($id !== null) {
            foreach ($tasks as $task) {
                if ($task['id'] === $id) {
                    if ($named !== null && ! self::nameFits($task['name'], $named)) {
                        return "Toggl task {$id} is '{$task['name']}', not '{$named}'. Check which one is meant.";
                    }

                    return $task;
                }
            }

            return "'{$project}' has no active task with id {$id}.".$all;
        }
        if ($named === null) {
            return 'Give the Toggl task by name or id.';
        }
        $hits = self::match($tasks, $named);
        if (count($hits) === 1) {
            return $hits[0];
        }

        return $hits === [] ? "No active task of '{$project}' matches '{$named}'.".$all : "'{$named}' matches several tasks of '{$project}'; give the id:\n".self::listing($hits);
    }

    /**
     * Exact matches (the full name, or the part after the client) first, else the ones that hold the text.
     *
     * @template T of array{id: int, name: string}
     *
     * @param  list<T>  $items
     * @return list<T>
     */
    private static function match(array $items, string $name): array
    {
        $needle = self::normalise($name);
        $exact = array_values(array_filter($items, fn (array $item): bool => in_array($needle, [self::normalise($item['name']), self::normalise(self::ownName($item['name']))], true)));

        return $exact !== [] ? $exact : array_values(array_filter($items, fn (array $item): bool => str_contains(self::normalise($item['name']), $needle)));
    }

    private static function nameFits(string $actual, string $given): bool
    {
        $given = self::normalise($given);

        return $given === self::normalise($actual) || $given === self::normalise(self::ownName($actual)) || str_contains(self::normalise($actual), $given);
    }

    /**
     * Up to ten projects that share a word with what was asked, so the AI can ask the user.
     *
     * @param  list<array{id: int, name: string, billable: bool|null}>  $projects
     */
    private static function candidates(array $projects, string $name): string
    {
        $words = array_filter(preg_split('/[\s\/\-]+/', self::normalise($name)) ?: [], fn (string $word): bool => mb_strlen($word) >= 3);
        $close = array_slice(array_values(array_filter($projects, function (array $project) use ($words): bool {
            foreach ($words as $word) {
                if (str_contains(self::normalise($project['name']), $word)) {
                    return true;
                }
            }

            return false;
        })), 0, 10);

        return $close === [] ? ' Use toggl_projects to look for the right one.' : " Close matches:\n".self::listing($close);
    }

    /**
     * @param  list<array{id: int, name: string}>  $items
     */
    private static function listing(array $items): string
    {
        return implode("\n", array_map(fn (array $item): string => "- {$item['id']}: {$item['name']}", array_slice($items, 0, 30)));
    }

    private static function ownName(string $name): string
    {
        return explode(' / ', $name, 2)[1] ?? $name;
    }

    private static function normalise(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s*\/\s*/', ' / ', $text)));
    }

    private static function bool(?bool $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}

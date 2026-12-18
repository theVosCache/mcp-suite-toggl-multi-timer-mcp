<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Toggl;

use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Timers\TimerProblem;
use App\TogglMultiTimer\Timers\Timers;
use App\TogglMultiTimer\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Closure;
use TheVosCache\McpSuite\Common\Time\LocalTime;

/**
 * Shift+R: loads a local day's entries of the workspace's Toggl workspace as booked timers (started by `toggl`), so
 * the day shows whole. Toggl leads: an entry already known (by its Toggl id) that differs in Toggl takes Toggl's
 * description, times, project, task and billable, also over a change made here that never reached Toggl. Entries
 * still running in Toggl are skipped; entries deleted in Toggl stay.
 */
final readonly class DayImport
{
    /**
     * @param  Closure(Workspace): TogglClient  $clients
     */
    public function __construct(private Database $db, private Timers $timers, private Closure $clients) {}

    /**
     * @return array{added: int, updated: int, known: int, running: int}
     *
     * @throws TogglError
     */
    public function day(Workspace $workspace, string $day): array
    {
        if (! $workspace->booksInToggl()) {
            throw new TimerProblem("Workspace {$workspace->slug} books locally: there is nothing to load from Toggl.");
        }
        $toggl = ($this->clients)($workspace);
        $from = CarbonImmutable::parse($day, LocalTime::zone())->startOfDay();
        $counts = ['added' => 0, 'updated' => 0, 'known' => 0, 'running' => 0];
        $catalog = new TogglCatalog($this->db, $workspace, $toggl);

        foreach ($toggl->entries($from, $from->addDay()) as $entry) {
            $start = is_string($entry['start'] ?? null) ? CarbonImmutable::parse($entry['start'])->utc() : null;
            $stop = is_string($entry['stop'] ?? null) ? CarbonImmutable::parse($entry['stop'])->utc() : null;
            if (! $start instanceof CarbonImmutable || LocalTime::format($start, 'Y-m-d') !== $day) {
                continue;
            }
            if (! $stop instanceof CarbonImmutable || (int) ($entry['duration'] ?? 0) < 0) {
                $counts['running']++;

                continue;
            }
            $entryId = (int) ($entry['id'] ?? 0);
            $description = trim((string) preg_replace('/\s+/', ' ', (string) ($entry['description'] ?? '')));
            $projectId = is_numeric($entry['project_id'] ?? null) ? (int) $entry['project_id'] : null;
            $taskId = is_numeric($entry['task_id'] ?? null) ? (int) $entry['task_id'] : null;
            $values = [
                'description' => $description === '' ? '(no description)' : $description,
                'startedAt' => $start,
                'stoppedAt' => $stop,
                'project' => $projectId === null ? null : ['id' => $projectId, 'name' => $this->projectName($catalog, $projectId)],
                'task' => $taskId === null || $projectId === null ? null : ['id' => $taskId, 'name' => $this->taskName($catalog, $projectId, $taskId)],
                'billable' => isset($entry['billable']) ? (bool) $entry['billable'] : null,
                'updatedAt' => CarbonImmutable::now()->utc(),
            ];

            $current = $this->timers->findByEntry($workspace->slug, $entryId);
            if ($current instanceof Timer) {
                if (! $current->needsSync() && ! self::differs($current, $values)) {
                    $counts['known']++;

                    continue;
                }
                $this->timers->save($current->with([...$values, 'syncError' => null]));
                $counts['updated']++;

                continue;
            }
            $this->timers->save(new Timer(...[
                'id' => $this->timers->newId(),
                'workspace' => $workspace->slug,
                ...$values,
                'client' => 'toggl',
                'bookingStatus' => Timer::BOOKED,
                'bookingTarget' => Workspace::TOGGL,
                'entryId' => $entryId,
                'togglWorkspaceId' => $toggl->workspaceId(),
                'bookedAt' => CarbonImmutable::now()->utc(),
                'createdAt' => CarbonImmutable::now()->utc(),
            ]));
            $counts['added']++;
        }

        return $counts;
    }

    /**
     * @param  array{description: string, startedAt: CarbonImmutable, stoppedAt: CarbonImmutable, project: array{id: int, name: string|null}|null, task: array{id: int, name: string|null}|null, billable: bool|null}  $values
     */
    private static function differs(Timer $timer, array $values): bool
    {
        return $timer->description !== $values['description']
            || $timer->startedAt->getTimestamp() !== $values['startedAt']->getTimestamp()
            || $timer->stoppedAt?->getTimestamp() !== $values['stoppedAt']->getTimestamp()
            || ($timer->project['id'] ?? null) !== ($values['project']['id'] ?? null)
            || ($timer->task['id'] ?? null) !== ($values['task']['id'] ?? null)
            // A timer that left billable to the project's default does not differ by it.
            || ($timer->billable !== null && $timer->billable !== $values['billable']);
    }

    private function projectName(TogglCatalog $catalog, int $id): ?string
    {
        try {
            return $catalog->project($id, null)['name'];
        } catch (TimerProblem|TogglError) {
            return null;
        }
    }

    private function taskName(TogglCatalog $catalog, int $projectId, int $taskId): ?string
    {
        try {
            return $catalog->task($catalog->project($projectId, null), $taskId, null)['name'];
        } catch (TimerProblem|TogglError) {
            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Booking;

use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Toggl\TogglCatalog;
use App\TogglMultiTimer\Toggl\TogglClient;
use App\TogglMultiTimer\Toggl\TogglError;
use App\TogglMultiTimer\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Closure;
use Throwable;

/**
 * Books a workspace's stopped timers into its own Toggl workspace, with its own token: one time entry per timer,
 * never twice. A failure stays on the timer; a refused change of a booked timer stays as its sync error.
 */
final readonly class TogglBooker implements Booker
{
    /**
     * @param  Closure(Workspace): TogglClient  $clients
     */
    public function __construct(private Database $db, private Closure $clients) {}

    public function cannotBook(Workspace $workspace, Timer $timer): ?string
    {
        if (! $timer->hasTogglTask()) {
            return 'no Toggl project and task (with ids); set them with timer_update, then the user books it in the timer screen (b).';
        }
        if (! ($this->clients)($workspace)->isConfigured()) {
            return 'the workspace has no Toggl token yet; the user sets it with `togglmultitimer workspace:token '.$workspace->slug.'`.';
        }

        return null;
    }

    public function book(Workspace $workspace, Timer $timer, ?CarbonImmutable $deadline = null): Timer
    {
        if ($timer->isBooked() || ! $timer->stoppedAt instanceof CarbonImmutable) {
            return $timer;
        }
        $left = $deadline instanceof CarbonImmutable ? $deadline->getTimestamp() + $deadline->micro / 1e6 - microtime(true) : null;
        if ($left !== null && $left <= 0) {
            // The service is ending and its time for bookings is up: it stays stopped and unbooked.
            return $timer;
        }
        $toggl = ($this->clients)($workspace);
        try {
            $entryId = $toggl->createEntry($this->entry($workspace, $toggl, $timer), $left);

            return $timer->with([
                'bookingStatus' => Timer::BOOKED,
                'bookingTarget' => Workspace::TOGGL,
                'entryId' => $entryId,
                'togglWorkspaceId' => $toggl->workspaceId(),
                'bookingError' => null,
                'syncError' => null,
                'bookedAt' => CarbonImmutable::now()->utc(),
                'updatedAt' => CarbonImmutable::now()->utc(),
            ]);
        } catch (TogglError $error) {
            return $timer->with(['bookingStatus' => Timer::FAILED, 'bookingError' => $error->getMessage(), 'updatedAt' => CarbonImmutable::now()->utc()]);
        }
    }

    public function sync(Workspace $workspace, Timer $timer): Timer
    {
        if (! $timer->isBookedInToggl() || $timer->entryId === null) {
            return $timer;
        }
        $toggl = ($this->clients)($workspace);
        try {
            $changes = $this->entry($workspace, $toggl, $timer);
            unset($changes['created_with']);
            $toggl->updateEntry($timer->entryId, $changes);

            return $timer->with(['syncError' => null]);
        } catch (TogglError $error) {
            return $timer->with(['syncError' => $error->getMessage()]);
        }
    }

    public function mayDiscardBooked(): bool
    {
        return false;
    }

    /**
     * The time entry Toggl gets: UTC start, the duration in seconds, the project and task, and billable (the
     * timer's own choice, else the project's default).
     *
     * @return array<string, mixed>
     */
    private function entry(Workspace $workspace, TogglClient $toggl, Timer $timer): array
    {
        $stop = $timer->stoppedAt ?? CarbonImmutable::now();
        $entry = [
            'start' => $timer->startedAt->utc()->format('Y-m-d\TH:i:s\Z'),
            'stop' => $stop->utc()->format('Y-m-d\TH:i:s\Z'),
            'duration' => $stop->getTimestamp() - $timer->startedAt->getTimestamp(),
            'description' => $timer->description,
            'project_id' => $timer->project['id'] ?? null,
            'task_id' => $timer->task['id'] ?? null,
            'tags' => [],
        ];
        $billable = $timer->billable;
        $projectId = $timer->project['id'] ?? null;
        if ($billable === null && $projectId !== null) {
            try {
                $billable = (new TogglCatalog($this->db, $workspace, $toggl))->project($projectId, null)['billable'];
            } catch (Throwable) {
                $billable = null;
            }
        }
        if ($billable !== null) {
            $entry['billable'] = $billable;
        }

        return $entry;
    }
}

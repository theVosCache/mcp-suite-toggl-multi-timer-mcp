<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Methods;

use App\TogglMultiTimer\Server\ServiceState;
use App\TogglMultiTimer\Timers\TimerProblem;
use App\TogglMultiTimer\Toggl\DayImport;
use App\TogglMultiTimer\Toggl\TogglError;
use App\TogglMultiTimer\Workspaces\Workspace;
use TheVosCache\McpSuite\Service\Server\Call;
use TheVosCache\McpSuite\Service\Server\Handler;
use TheVosCache\McpSuite\Service\Server\ServiceError;

/**
 * A workspace's Toggl: its cache of projects and tasks (catalog.search, catalog.refresh) and loading a day's
 * entries (toggl.import_day). A local workspace has none.
 */
final readonly class CatalogMethods implements Handler
{
    public function __construct(private ServiceState $state) {}

    public function methods(): array
    {
        return ['catalog.search', 'catalog.refresh', 'toggl.import_day'];
    }

    public function handle(Call $call): array
    {
        $workspace = $this->state->workspaceOf($call);
        if (! $workspace->booksInToggl()) {
            throw ServiceError::invalid("Workspace {$workspace->slug} books locally: it has no Toggl projects or tasks.");
        }
        try {
            $result = match ($call->method) {
                'catalog.search' => $this->state->catalog($workspace)->search(is_string($call->params['search'] ?? null) ? $call->params['search'] : null),
                'catalog.refresh' => $this->refresh($workspace, $call),
                'toggl.import_day' => $this->importDay($workspace, $call),
                default => throw ServiceError::notFound("No method {$call->method}."),
            };
        } catch (TogglError $error) {
            throw new ServiceError('toggl', $error->getMessage());
        } catch (TimerProblem $problem) {
            throw ServiceError::invalid($problem->getMessage());
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function refresh(Workspace $workspace, Call $call): array
    {
        $refreshed = $this->state->catalog($workspace)->refresh();
        $search = $this->state->catalog($workspace)->search(null);
        $call->service->emit('catalog.changed', ['workspace' => $workspace->slug, 'fetched_at' => $search['fetched_at']]);
        $this->state->log->write("catalog.refresh by {$call->connection->kind} in {$workspace->slug} ok.");

        return ['refreshed' => $refreshed, ...$search];
    }

    /**
     * @return array<string, mixed>
     */
    private function importDay(Workspace $workspace, Call $call): array
    {
        $counts = (new DayImport($this->state->db(), $this->state->keeper()->timers, $this->state->clients()))->day($workspace, $call->string('date'));
        $call->service->emit('timer.changed', ['workspace' => $workspace->slug, 'id' => null, 'what' => 'many']);
        $this->state->log->write("toggl.import_day by {$call->connection->kind} in {$workspace->slug} ok.");

        return $counts;
    }
}

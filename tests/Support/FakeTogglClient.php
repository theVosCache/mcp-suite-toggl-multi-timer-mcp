<?php

declare(strict_types=1);

namespace Tests\Support;

use App\TogglMultiTimer\Toggl\TogglClient;
use App\TogglMultiTimer\Toggl\TogglError;
use Carbon\CarbonImmutable;

/**
 * Toggl in memory for one workspace: projects, tasks and entries, counting every call. Never reaches the network.
 */
final class FakeTogglClient implements TogglClient
{
    /** @var array<string, int> */
    public array $calls = [];

    /** @var list<array{id: int, name: string, active: bool, billable: bool|null}> */
    public array $projects = [];

    /** @var array<int, list<array{id: int, name: string}>> */
    public array $tasks = [];

    /** @var array<int, array<string, mixed>> entries by id */
    public array $entries = [];

    public ?string $failWith = null;

    private int $nextId = 9000;

    public function __construct(public int $workspace = 100, public bool $configured = true) {}

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function workspaceId(): int
    {
        return $this->workspace;
    }

    public function me(): array
    {
        $this->call('me');

        return ['default_workspace_id' => $this->workspace];
    }

    public function projects(): array
    {
        $this->call('projects');

        return $this->projects;
    }

    public function tasks(int $projectId): array
    {
        $this->call('tasks');

        return $this->tasks[$projectId] ?? [];
    }

    public function createEntry(array $entry, ?float $timeout = null): int
    {
        $this->call('createEntry');
        $id = $this->nextId++;
        $this->entries[$id] = ['id' => $id, 'workspace_id' => $this->workspace, ...$entry];

        return $id;
    }

    public function updateEntry(int $entryId, array $changes): void
    {
        $this->call('updateEntry');
        $this->entries[$entryId] = [...($this->entries[$entryId] ?? []), ...$changes];
    }

    public function entries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->call('entries');

        return array_values($this->entries);
    }

    public function quota(): ?array
    {
        return ['remaining' => '29', 'resets_in' => '3600'];
    }

    public function count(string $call): int
    {
        return $this->calls[$call] ?? 0;
    }

    private function call(string $name): void
    {
        $this->calls[$name] = ($this->calls[$name] ?? 0) + 1;
        if ($this->failWith !== null) {
            throw new TogglError($this->failWith);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Toggl;

use Carbon\CarbonImmutable;

/**
 * What a workspace asks of its Toggl (Track API v9): one token and one Toggl workspace. HttpTogglClient talks to
 * Toggl; tests use a fake.
 */
interface TogglClient
{
    /** Whether a token is set. Without one nothing is checked or booked. */
    public function isConfigured(): bool;

    /**
     * The Toggl workspace: the one set, or the token's default.
     *
     * @throws TogglError
     */
    public function workspaceId(): int;

    /**
     * The token's user, which also checks the token.
     *
     * @return array{default_workspace_id: int}
     *
     * @throws TogglError
     */
    public function me(): array;

    /**
     * The projects of the Toggl workspace ("Client / Project"), active or not.
     *
     * @return list<array{id: int, name: string, active: bool, billable: bool|null}>
     *
     * @throws TogglError
     */
    public function projects(): array;

    /**
     * The active tasks of a project.
     *
     * @return list<array{id: int, name: string}>
     *
     * @throws TogglError
     */
    public function tasks(int $projectId): array;

    /**
     * Creates a finished time entry; the new entry's id. $timeout limits the request (seconds).
     *
     * @param  array<string, mixed>  $entry
     *
     * @throws TogglError
     */
    public function createEntry(array $entry, ?float $timeout = null): int;

    /**
     * Changes a time entry (PUT); only the fields given change.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws TogglError
     */
    public function updateEntry(int $entryId, array $changes): void;

    /**
     * The entries of the Toggl workspace that started between $from and $to, as Toggl sends them.
     *
     * @return list<array<string, mixed>>
     *
     * @throws TogglError
     */
    public function entries(CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * What Toggl said about the API quota in its last answer.
     *
     * @return array{remaining: string, resets_in: string}|null
     */
    public function quota(): ?array;
}

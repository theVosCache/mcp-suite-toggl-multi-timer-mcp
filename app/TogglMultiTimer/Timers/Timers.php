<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Timers;

use App\TogglMultiTimer\Server\Database\Database;
use Carbon\CarbonImmutable;

/**
 * The timers table. Every read takes its workspace: there is no query over several workspaces, except the ones the
 * service needs for itself (every running timer at its end, and ids, which are unique over the whole table).
 */
final readonly class Timers
{
    private const string ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    public function __construct(private Database $db) {}

    public function find(string $workspace, string $id): ?Timer
    {
        $row = $this->db->row('SELECT * FROM timers WHERE workspace = ? AND id = ?', [$workspace, $id]);

        return $row === null ? null : self::fromRow($row);
    }

    /**
     * @return list<Timer>
     */
    public function running(string $workspace): array
    {
        return $this->many('SELECT * FROM timers WHERE workspace = ? AND stopped_at IS NULL ORDER BY started_at, id', [$workspace]);
    }

    /**
     * Every running timer of every workspace: only for the service's own end and for recovering after a crash.
     *
     * @return list<Timer>
     */
    public function runningEverywhere(): array
    {
        return $this->many('SELECT * FROM timers WHERE stopped_at IS NULL ORDER BY workspace, started_at, id');
    }

    /**
     * The timers of a workspace that ran in [$from, $to): stopped after $from (or running) and started before $to.
     *
     * @return list<Timer>
     */
    public function between(string $workspace, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->many(
            'SELECT * FROM timers WHERE workspace = ? AND started_at < ? AND (stopped_at IS NULL OR stopped_at > ?) ORDER BY started_at, id',
            [$workspace, self::time($to), self::time($from)],
        );
    }

    /**
     * The timers of a workspace that started in [$from, $to).
     *
     * @return list<Timer>
     */
    public function startedBetween(string $workspace, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->many(
            'SELECT * FROM timers WHERE workspace = ? AND started_at >= ? AND started_at < ? ORDER BY started_at, id',
            [$workspace, self::time($from), self::time($to)],
        );
    }

    public function save(Timer $timer): void
    {
        $this->db->run(
            'INSERT INTO timers (id, workspace, description, project_id, project_name, task_id, task_name, billable, started_at,
                stopped_at, client, booking_status, booking_target, entry_id, toggl_workspace_id, booking_error, sync_error,
                booked_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (id) DO UPDATE SET description = excluded.description, project_id = excluded.project_id,
                project_name = excluded.project_name, task_id = excluded.task_id, task_name = excluded.task_name,
                billable = excluded.billable, started_at = excluded.started_at, stopped_at = excluded.stopped_at,
                booking_status = excluded.booking_status, booking_target = excluded.booking_target,
                entry_id = excluded.entry_id, toggl_workspace_id = excluded.toggl_workspace_id,
                booking_error = excluded.booking_error, sync_error = excluded.sync_error, booked_at = excluded.booked_at,
                updated_at = excluded.updated_at',
            [
                $timer->id, $timer->workspace, $timer->description,
                $timer->project['id'] ?? null, $timer->project['name'] ?? null,
                $timer->task['id'] ?? null, $timer->task['name'] ?? null,
                $timer->billable === null ? null : (int) $timer->billable,
                self::time($timer->startedAt), self::time($timer->stoppedAt), $timer->client,
                $timer->bookingStatus, $timer->bookingTarget, $timer->entryId, $timer->togglWorkspaceId,
                $timer->bookingError, $timer->syncError, self::time($timer->bookedAt),
                self::time($timer->createdAt ?? CarbonImmutable::now()), self::time($timer->updatedAt ?? CarbonImmutable::now()),
            ],
        );
    }

    public function delete(string $workspace, string $id): void
    {
        $this->db->run('DELETE FROM timers WHERE workspace = ? AND id = ?', [$workspace, $id]);
    }

    /** A new id: `tm-` and six characters that are easy to read back, never used before in any workspace. */
    public function newId(): string
    {
        do {
            $id = 'tm-';
            for ($i = 0; $i < 6; $i++) {
                $id .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while ($this->db->value('SELECT 1 FROM timers WHERE id = ?', [$id]) !== null);

        return $id;
    }

    public function findByEntry(string $workspace, int $entryId): ?Timer
    {
        $row = $this->db->row('SELECT * FROM timers WHERE workspace = ? AND entry_id = ?', [$workspace, $entryId]);

        return $row === null ? null : self::fromRow($row);
    }

    /**
     * @param  array<int, mixed>  $params
     * @return list<Timer>
     */
    private function many(string $sql, array $params = []): array
    {
        return array_map(self::fromRow(...), $this->db->rows($sql, $params));
    }

    /** Times are stored as UTC ISO strings, which sort in time order. */
    private static function time(?CarbonImmutable $time): ?string
    {
        return $time?->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function fromRow(array $row): Timer
    {
        $time = fn (mixed $value): ?CarbonImmutable => is_string($value) ? CarbonImmutable::parse($value)->utc() : null;
        $int = fn (mixed $value): ?int => $value === null ? null : (int) $value;
        $string = fn (mixed $value): ?string => $value === null ? null : (string) $value;
        $ref = fn (mixed $id, mixed $name): ?array => $id === null && $name === null ? null : ['id' => $int($id), 'name' => $string($name)];

        return new Timer(
            id: (string) $row['id'],
            workspace: (string) $row['workspace'],
            description: (string) $row['description'],
            startedAt: $time($row['started_at']) ?? CarbonImmutable::now()->utc(),
            stoppedAt: $time($row['stopped_at']),
            project: $ref($row['project_id'], $row['project_name']),
            task: $ref($row['task_id'], $row['task_name']),
            billable: $row['billable'] === null ? null : (bool) $row['billable'],
            client: (string) $row['client'],
            bookingStatus: $string($row['booking_status']),
            bookingTarget: $string($row['booking_target']),
            entryId: $int($row['entry_id']),
            togglWorkspaceId: $int($row['toggl_workspace_id']),
            bookingError: $string($row['booking_error']),
            syncError: $string($row['sync_error']),
            bookedAt: $time($row['booked_at']),
            createdAt: $time($row['created_at']),
            updatedAt: $time($row['updated_at']),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Database;

/**
 * The database's schema as numbered steps in code (a PHAR cannot list migration files). A step that shipped never
 * changes: a change is a new step. The step a database reached is its `user_version`.
 */
final class Schema
{
    /**
     * @return array<int, list<string>> step number => its statements
     */
    private static function steps(): array
    {
        return [
            1 => [
                <<<'SQL'
                CREATE TABLE workspaces (
                    slug TEXT PRIMARY KEY,
                    name TEXT NOT NULL,
                    booking TEXT NOT NULL CHECK (booking IN ('toggl', 'local')),
                    toggl_workspace_id INTEGER NULL,
                    closing_time TEXT NULL,
                    removed_at TEXT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )
                SQL,
            ],
            2 => [
                <<<'SQL'
                CREATE TABLE timers (
                    id TEXT PRIMARY KEY,
                    workspace TEXT NOT NULL REFERENCES workspaces (slug),
                    description TEXT NOT NULL,
                    project_id INTEGER NULL,
                    project_name TEXT NULL,
                    task_id INTEGER NULL,
                    task_name TEXT NULL,
                    billable INTEGER NULL,
                    started_at TEXT NOT NULL,
                    stopped_at TEXT NULL,
                    client TEXT NOT NULL,
                    booking_status TEXT NULL CHECK (booking_status IN ('booked', 'failed')),
                    booking_target TEXT NULL CHECK (booking_target IN ('toggl', 'local')),
                    entry_id INTEGER NULL,
                    toggl_workspace_id INTEGER NULL,
                    booking_error TEXT NULL,
                    sync_error TEXT NULL,
                    booked_at TEXT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )
                SQL,
                'CREATE INDEX timers_by_start ON timers (workspace, started_at)',
                'CREATE INDEX timers_by_stop ON timers (workspace, stopped_at)',
                'CREATE TABLE meta (key TEXT PRIMARY KEY, value TEXT NOT NULL)',
            ],
            3 => [
                'CREATE TABLE toggl_catalogs (workspace TEXT PRIMARY KEY REFERENCES workspaces (slug), fetched_at TEXT NOT NULL)',
                <<<'SQL'
                CREATE TABLE toggl_projects (
                    workspace TEXT NOT NULL REFERENCES workspaces (slug),
                    id INTEGER NOT NULL,
                    name TEXT NOT NULL,
                    billable INTEGER NULL,
                    tasks_fetched_at TEXT NULL,
                    PRIMARY KEY (workspace, id)
                )
                SQL,
                <<<'SQL'
                CREATE TABLE toggl_tasks (
                    workspace TEXT NOT NULL,
                    project_id INTEGER NOT NULL,
                    id INTEGER NOT NULL,
                    name TEXT NOT NULL,
                    PRIMARY KEY (workspace, project_id, id),
                    FOREIGN KEY (workspace, project_id) REFERENCES toggl_projects (workspace, id) ON DELETE CASCADE
                )
                SQL,
            ],
            // The order of the workspaces, set by the user in the timer screen's Settings; existing ones in the
            // order they were added.
            4 => [
                'ALTER TABLE workspaces ADD COLUMN position INTEGER NOT NULL DEFAULT 0',
                <<<'SQL'
                UPDATE workspaces SET position = (
                    SELECT COUNT(*) FROM workspaces AS earlier
                    WHERE earlier.created_at < workspaces.created_at
                       OR (earlier.created_at = workspaces.created_at AND earlier.slug <= workspaces.slug)
                )
                SQL,
            ],
        ];
    }

    public static function latest(): int
    {
        // Steps are numbered in order, so the last key is the latest.
        return array_key_last(self::steps()) ?? 0;
    }

    /**
     * Runs the steps after the one the database reached (up to $upTo, for tests); how many ran.
     */
    public static function migrate(Database $db, ?int $upTo = null): int
    {
        $ran = 0;
        foreach (self::steps() as $step => $statements) {
            if ($step <= $db->step() || ($upTo !== null && $step > $upTo)) {
                continue;
            }
            $db->transaction(function () use ($db, $statements, $step): void {
                foreach ($statements as $statement) {
                    $db->exec($statement);
                }
                $db->setStep($step);
            });
            $ran++;
        }

        return $ran;
    }
}

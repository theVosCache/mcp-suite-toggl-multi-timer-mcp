<?php

declare(strict_types=1);

namespace App\Database;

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

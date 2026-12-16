<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Database;
use App\Database\Schema;
use App\Support\ServiceLog;
use App\Workspaces\Workspaces;
use TheVosCache\McpSuite\Common\Secrets\SecretStore;

/**
 * What the service holds: the home, the database (opened when the service boots), the secret store and the log.
 * Only the service process makes one; every client goes through the service API.
 */
final class ServiceState
{
    private ?Database $db = null;

    /** @var list<string> problems found at start, shown in status */
    public array $problems = [];

    public function __construct(
        public readonly string $home,
        public readonly SecretStore $secrets,
        public readonly ServiceLog $log,
    ) {}

    public function databasePath(): string
    {
        return $this->home.'/togglmultitimer.sqlite';
    }

    public function db(): Database
    {
        if (! $this->db instanceof Database) {
            $this->db = Database::open($this->databasePath());
            Schema::migrate($this->db);
        }

        return $this->db;
    }

    public function workspaces(): Workspaces
    {
        return new Workspaces($this->db());
    }

    /** How many timers run in a workspace (none before phase 3 adds timers). */
    public function runningCount(string $slug): int
    {
        return in_array('timers', $this->db()->tables(), true)
            ? (int) $this->db()->value('SELECT COUNT(*) FROM timers WHERE workspace = ? AND stopped_at IS NULL', [$slug])
            : 0;
    }
}

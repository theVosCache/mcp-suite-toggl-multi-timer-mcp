<?php

declare(strict_types=1);

namespace App\Service;

use App\Booking\Bookers;
use App\Database\Database;
use App\Database\Schema;
use App\Support\ServiceLog;
use App\Timers\TimerKeeper;
use App\Workspaces\Workspace;
use App\Workspaces\Workspaces;
use TheVosCache\McpSuite\Common\Secrets\SecretStore;
use TheVosCache\McpSuite\Service\Server\Call;
use TheVosCache\McpSuite\Service\Server\ServiceError;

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
        public readonly Bookers $bookers = new Bookers,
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

    public function keeper(): TimerKeeper
    {
        return new TimerKeeper($this->db(), $this->workspaces(), $this->bookers);
    }

    /** How many timers run in a workspace. */
    public function runningCount(string $slug): int
    {
        return (int) $this->db()->value('SELECT COUNT(*) FROM timers WHERE workspace = ? AND stopped_at IS NULL', [$slug]);
    }

    /**
     * The workspace a call names in `workspace`; no_workspace when it names none or one that does not exist.
     */
    public function workspaceOf(Call $call): Workspace
    {
        $slug = $call->params['workspace'] ?? null;
        $known = array_map(fn (Workspace $workspace): string => $workspace->slug, $this->workspaces()->all());
        $list = $known === [] ? 'There are no workspaces yet: the user adds one.' : 'The workspaces: '.implode(', ', $known).'.';
        if (! is_string($slug) || trim($slug) === '') {
            throw new ServiceError('no_workspace', "{$call->method} needs a workspace. {$list}", ['workspaces' => $known]);
        }

        return $this->workspaces()->find(trim($slug))
            ?? throw new ServiceError('no_workspace', "There is no workspace {$slug}. {$list}", ['workspaces' => $known]);
    }
}

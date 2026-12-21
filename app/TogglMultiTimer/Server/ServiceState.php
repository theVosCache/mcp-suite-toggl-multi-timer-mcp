<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server;

use App\TogglMultiTimer\Booking\Bookers;
use App\TogglMultiTimer\Booking\TogglBooker;
use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Server\Database\Schema;
use App\TogglMultiTimer\Server\Logs\ServiceLog;
use App\TogglMultiTimer\Timers\TimerKeeper;
use App\TogglMultiTimer\Toggl\CatalogResolver;
use App\TogglMultiTimer\Toggl\HttpTogglClient;
use App\TogglMultiTimer\Toggl\TogglCatalog;
use App\TogglMultiTimer\Toggl\TogglClient;
use App\TogglMultiTimer\Workspaces\Workspace;
use App\TogglMultiTimer\Workspaces\Workspaces;
use Closure;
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

    /** The AI calls per workspace, for the timer screen. */
    public readonly Activity $activity;

    public function __construct(
        public readonly string $home,
        public readonly SecretStore $secrets,
        public readonly ServiceLog $log,
        private readonly string $togglUrl = HttpTogglClient::BASE,
    ) {
        $this->activity = new Activity;
    }

    /** @var array<string, array{0: string, 1: TogglClient}> per workspace: what it was made for, and the client */
    private array $clients = [];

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
        return new TimerKeeper(
            $this->db(),
            $this->workspaces(),
            new Bookers(new TogglBooker($this->db(), $this->clients())),
            new CatalogResolver($this->db(), $this->clients()),
        );
    }

    /**
     * Each workspace's Toggl client, with its own token (read from the secret store when it is made) and Toggl
     * workspace. Kept while the token and settings stay the same, so the quota Toggl reported is remembered.
     *
     * @return Closure(Workspace): TogglClient
     */
    public function clients(): Closure
    {
        return $this->toggl(...);
    }

    public function toggl(Workspace $workspace): TogglClient
    {
        $token = $this->secrets->get($workspace->tokenName());
        $key = hash('sha256', ($token ?? '').'|'.$workspace->togglWorkspaceId);
        if (($this->clients[$workspace->slug][0] ?? null) !== $key) {
            $this->clients[$workspace->slug] = [$key, new HttpTogglClient($token, $workspace->togglWorkspaceId, $this->togglUrl)];
        }
        if ($token !== null) {
            sodium_memzero($token);
        }

        return $this->clients[$workspace->slug][1];
    }

    public function togglUrl(): string
    {
        return $this->togglUrl;
    }

    /**
     * The quota Toggl last reported for a workspace's client (null before it was asked).
     *
     * @return array{remaining: string, resets_in: string}|null
     */
    public function quotaOf(Workspace $workspace): ?array
    {
        return isset($this->clients[$workspace->slug]) ? $this->clients[$workspace->slug][1]->quota() : null;
    }

    public function catalog(Workspace $workspace): TogglCatalog
    {
        return new TogglCatalog($this->db(), $workspace, $this->toggl($workspace));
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

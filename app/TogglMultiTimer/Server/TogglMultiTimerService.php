<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server;

use App\TogglMultiTimer\Server\Methods\ActivityMethods;
use App\TogglMultiTimer\Server\Methods\CatalogMethods;
use App\TogglMultiTimer\Server\Methods\RecordsActivity;
use App\TogglMultiTimer\Server\Methods\TimerMethods;
use App\TogglMultiTimer\Server\Methods\TuiMethods;
use App\TogglMultiTimer\Server\Methods\WorkspaceMethods;
use App\TogglMultiTimer\TogglMultiTimer;
use App\TogglMultiTimer\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use RuntimeException;
use TheVosCache\McpSuite\Common\Support\AtomicFile;
use TheVosCache\McpSuite\Service\Client\ServiceClient;
use TheVosCache\McpSuite\Service\Server\Connection;
use TheVosCache\McpSuite\Service\Server\Service;
use TheVosCache\McpSuite\Service\Server\ServiceDefinition;

/**
 * togglmultitimer's service on the shared service package: the socket in the home, API version 1, the client kinds of
 * service_api_v1.md and the methods each may call.
 */
final class TogglMultiTimerService extends ServiceDefinition
{
    public const int API = 1;

    /** What a Unix socket path may hold (macOS: 104 bytes with the end), as the service package checks. */
    public const int MAX_SOCKET_PATH = 100;

    /** What an AI's MCP server may call: never workspace settings or tokens. */
    public const array MCP = [
        'workspace.list',
        'timer.start', 'timer.log', 'timer.update', 'timer.stop', 'timer.discard', 'timer.list',
        'catalog.search', 'catalog.refresh',
    ];

    /** How long the end of the service may wait for bookings in all (decision 15). */
    public const int END_BOOKING_SECONDS = 10;

    /**
     * How long a stop is waited for. The booking that is busy when END_BOOKING_SECONDS pass may still make a few calls to
     * a Toggl that does not answer (the projects, the default workspace, the entry), of at most 10 seconds each.
     */
    public const float STOP_SECONDS = 60.0;

    public function __construct(private readonly ServiceState $state, private readonly string $version) {}

    public function name(): string
    {
        return TogglMultiTimer::NAME;
    }

    public function socketPath(): string
    {
        return $this->socketIn($this->state->home, 'togglmultitimer.sock');
    }

    public function apiVersion(): int
    {
        return self::API;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function clientKinds(): array
    {
        return [
            'cli' => ['*'],
            'tui' => ['*'],
            'mcp' => self::MCP,
        ];
    }

    public function handlers(): array
    {
        return [
            new RecordsActivity(new WorkspaceMethods($this->state), $this->state),
            new RecordsActivity(new TimerMethods($this->state), $this->state),
            new RecordsActivity(new CatalogMethods($this->state), $this->state),
            new TuiMethods($this->state),
            new ActivityMethods($this->state),
        ];
    }

    public function errorCodes(): array
    {
        return ['no_workspace', 'toggl'];
    }

    public function status(Service $service): array
    {
        return [
            'home' => $this->state->home,
            'schema' => $this->state->db()->step(),
            'workspaces' => array_map(
                fn (Workspace $workspace): array => WorkspaceMethods::describe($workspace, $this->state),
                $this->state->workspaces()->all(),
            ),
            'problems' => $this->state->problems,
        ];
    }

    public function boot(Service $service): void
    {
        AtomicFile::ensureDirectory($this->state->home);
        $this->state->db();
        $this->state->log->write('service started (pid '.getmypid().", version {$this->version}).");

        // Every service end stops all timers, so timers still running now were left by a crash (decision 15).
        $recovered = $this->state->keeper()->recover();
        if ($recovered !== []) {
            $this->state->problems[] = 'The service did not end cleanly last time: '.count($recovered).' timer(s) left running were stopped at the last moment it ran ('
                .implode('; ', array_map(fn (array $closed): string => "{$closed['workspace']} {$closed['id']}: {$closed['outcome']}", $recovered)).').';
            $this->state->log->write('recovered '.count($recovered).' timer(s) after an unclean end.');
        }
        $this->state->keeper()->heartbeat();

        // The closing time of every workspace, and the heartbeat that dates a crash.
        $service->timers()->every(15.0, function () use ($service): void {
            $keeper = $this->state->keeper();
            foreach ($keeper->closeOverdue() as $closed) {
                $service->emit('timer.changed', ['workspace' => $closed['workspace'], 'id' => $closed['id'], 'what' => 'stopped']);
                $this->state->log->write("closing time: {$closed['workspace']} {$closed['id']} {$closed['outcome']}.");
            }
            $keeper->heartbeat();
        });
    }

    /**
     * Before it exits: every running timer of every workspace stops now and is booked, with a time limit for
     * bookings that need Toggl (decision 15).
     */
    public function stopping(Service $service): void
    {
        $deadline = CarbonImmutable::now()->addSeconds(self::END_BOOKING_SECONDS);
        foreach ($this->state->keeper()->closeEverything($deadline) as $closed) {
            $this->state->log->write("service end: {$closed['workspace']} {$closed['id']} {$closed['outcome']}.");
        }
        $this->state->secrets->wipe();
        $this->state->log->write('service stopped.');
    }

    public function stopTimeout(): float
    {
        return self::STOP_SECONDS;
    }

    public function disconnected(Connection $connection, Service $service): void
    {
        (new TuiMethods($this->state))->gone($connection, $service);
    }

    /**
     * A client of the service; refused with the reason when the socket path is too long to ever work (a deep home),
     * instead of a service that never answers.
     */
    public function client(array $identity, bool $autostart = true): ServiceClient
    {
        if (strlen($this->socketPath()) > self::MAX_SOCKET_PATH) {
            throw new RuntimeException("The socket path is too long for a Unix socket ({$this->socketPath()}): set TOGGLMULTITIMER_HOME to a shorter folder.");
        }

        return parent::client($identity, $autostart);
    }

    public function serveCommand(): array
    {
        return [...TogglMultiTimer::command(), 'serve:start'];
    }

    public function serviceEnvironment(): array
    {
        // The service it starts runs as this process does, so both find the same socket.
        return ['TOGGLMULTITIMER_HOME' => $this->state->home, 'APP_ENV' => (string) app()->environment()];
    }

    public function logPath(): string
    {
        return $this->state->home.'/log/service.log';
    }
}

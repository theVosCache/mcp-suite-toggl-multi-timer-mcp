<?php

declare(strict_types=1);

namespace App\Service;

use App\TogglMultiTimer;
use App\Workspaces\Workspace;
use TheVosCache\McpSuite\Common\Support\AtomicFile;
use TheVosCache\McpSuite\Service\Server\Service;
use TheVosCache\McpSuite\Service\Server\ServiceDefinition;

/**
 * togglmultitimer's service on the shared service package: the socket in the home, API version 1, the client kinds of
 * service_api_v1.md and the methods each may call.
 */
final class TogglMultiTimerService extends ServiceDefinition
{
    public const int API = 1;

    /** What an AI's MCP server may call: never workspace settings or tokens. */
    public const array MCP = [
        'workspace.list',
    ];

    public function __construct(private readonly ServiceState $state, private readonly string $version) {}

    public function name(): string
    {
        return TogglMultiTimer::NAME;
    }

    public function socketPath(): string
    {
        return $this->state->home.'/run/togglmultitimer.sock';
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
            new WorkspaceMethods($this->state),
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
    }

    public function stopping(Service $service): void
    {
        $this->state->secrets->wipe();
        $this->state->log->write('service stopped.');
    }

    public function serveCommand(): array
    {
        return [...TogglMultiTimer::command(), 'serve'];
    }

    public function serviceEnvironment(): array
    {
        return ['TOGGLMULTITIMER_HOME' => $this->state->home];
    }

    public function logPath(): string
    {
        return $this->state->home.'/log/service.log';
    }
}

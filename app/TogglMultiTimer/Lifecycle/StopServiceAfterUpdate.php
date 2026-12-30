<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Lifecycle;

use Illuminate\Support\Sleep;
use TheVosCache\McpSuite\Common\Update\AfterUpdate;
use TheVosCache\McpSuite\Service\Client\ServiceClient;
use TheVosCache\McpSuite\Service\Server\ServiceDefinition;
use Throwable;

/**
 * After self-update: stops the running service, so the next command or MCP call starts the new version. Stopping it
 * stops and books every running timer (decision 15), which the message says. The connection is opened and used
 * before the swap: after it, only code that is already loaded may run.
 */
final class StopServiceAfterUpdate implements AfterUpdate
{
    private ?ServiceClient $client = null;

    private bool $stopped = false;

    private int $running = 0;

    private float $timeout = 0.0;

    private string $socketPath = '';

    public function __construct(private readonly ServiceDefinition $definition) {}

    public function prepare(): void
    {
        $this->socketPath = $this->definition->socketPath();
        $this->timeout = $this->definition->stopTimeout();
        // Loaded now: after the swap, only classes that are already loaded may be used.
        class_exists(Sleep::class);
        if (! file_exists($this->socketPath)) {
            return;
        }
        try {
            $client = $this->definition->client(['client' => 'cli', 'name' => 'togglmultitimer self-update'], false);
            $status = $client->call('status');
            $this->running = array_sum(array_map(fn (array $workspace): int => (int) $workspace['running'], $status['workspaces'] ?? []));
            $this->client = $client;
        } catch (Throwable) {
            $this->client = null;
        }
    }

    public function afterSwap(): void
    {
        if (! $this->client instanceof ServiceClient) {
            return;
        }
        try {
            $this->client->call('service.stop', [], $this->timeout);
            $this->stopped = true;
        } catch (Throwable) {
            // After the swap the call can fail on a class the new PHAR holds, while the service did stop. The socket
            // going away says so (only built-in functions and classes loaded before the swap).
            $deadline = microtime(true) + 15.0;
            while (file_exists($this->socketPath) && microtime(true) < $deadline) {
                Sleep::usleep(100_000);
            }
            $this->stopped = ! file_exists($this->socketPath);
        }
    }

    public function message(): string
    {
        if (! $this->stopped) {
            return '';
        }

        return 'Stopped the togglmultitimer service; the next command or MCP call starts the new version.'
            .($this->running === 0 ? '' : " It stopped {$this->running} running timer(s) first and booked what it could.")."\n";
    }
}

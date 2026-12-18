<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Methods;

use App\TogglMultiTimer\Server\ServiceState;
use TheVosCache\McpSuite\Service\Server\Call;
use TheVosCache\McpSuite\Service\Server\Connection;
use TheVosCache\McpSuite\Service\Server\Handler;
use TheVosCache\McpSuite\Service\Server\Service;
use TheVosCache\McpSuite\Service\Server\ServiceError;

/**
 * The timer screens (decision 9): a screen says which workspace it shows (tui.show). When the last screen that shows
 * a workspace leaves (tui.leave) or goes away without leaving (a killed terminal), that workspace's running timers
 * stop and are booked. Other workspaces' timers keep running; switching workspace in a screen stops nothing.
 */
final readonly class TuiMethods implements Handler
{
    public const string SHOWS = 'shows';

    public function __construct(private ServiceState $state) {}

    public function methods(): array
    {
        return ['tui.show', 'tui.leave'];
    }

    public function handle(Call $call): array
    {
        return match ($call->method) {
            'tui.show' => $this->show($call),
            'tui.leave' => $this->leave($call->connection, $call->service),
            default => throw ServiceError::notFound("No method {$call->method}."),
        };
    }

    /**
     * A screen's connection ended: the same as leaving, when it showed a workspace.
     */
    public function gone(Connection $connection, Service $service): void
    {
        if (($connection->attributes[self::SHOWS] ?? null) !== null) {
            $this->leave($connection, $service);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function show(Call $call): array
    {
        $workspace = $this->state->workspaceOf($call);
        $call->connection->attributes[self::SHOWS] = $workspace->slug;

        return ['showing' => $workspace->slug];
    }

    /**
     * @return array{closed: list<array<string, string>>, still_shown: bool}
     */
    private function leave(Connection $connection, Service $service): array
    {
        $slug = $connection->attributes[self::SHOWS] ?? null;
        unset($connection->attributes[self::SHOWS]);
        if (! is_string($slug)) {
            return ['closed' => [], 'still_shown' => false];
        }
        foreach ($service->connections() as $other) {
            if ($other !== $connection && ($other->attributes[self::SHOWS] ?? null) === $slug) {
                return ['closed' => [], 'still_shown' => true];
            }
        }
        $workspace = $this->state->workspaces()->find($slug);
        if ($workspace === null) {
            return ['closed' => [], 'still_shown' => false];
        }
        $closed = $this->state->keeper()->closeAll($workspace);
        foreach ($closed as $timer) {
            $service->emit('timer.changed', ['workspace' => $slug, 'id' => $timer['id'], 'what' => 'stopped']);
            $this->state->log->write("timer screen closed: {$slug} {$timer['id']} {$timer['outcome']}.");
        }

        return ['closed' => $closed, 'still_shown' => false];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Support;

use App\TogglMultiTimer\Tui\Backend;

/**
 * A backend for the timer screen with one local workspace (`work`) and its timers in memory, given as the service
 * gives them: by start, then id. Every call is kept.
 */
final class FakeTimers implements Backend
{
    /** @var array<string, array{description: string, start: string, end: ?string, booked: bool}> per id */
    public array $timers = [];

    /** @var list<array{method: string, params: array<string, mixed>}> */
    public array $calls = [];

    private bool $changed = false;

    /** Adds or replaces a timer, as another client would; without an end it runs. */
    public function put(string $id, string $start, ?string $end = null, bool $booked = false): void
    {
        $this->timers[$id] = ['description' => "Work {$id}", 'start' => $start, 'end' => $end, 'booked' => $booked];
        $this->changed = true;
    }

    public function remove(string $id): void
    {
        unset($this->timers[$id]);
        $this->changed = true;
    }

    /** @return list<mixed> the ids the screen sent with a method */
    public function sent(string $method): array
    {
        return array_values(array_map(
            fn (array $call): mixed => $call['params']['id'] ?? null,
            array_filter($this->calls, fn (array $call): bool => $call['method'] === $method),
        ));
    }

    public function call(string $method, array $params = []): array
    {
        $this->calls[] = ['method' => $method, 'params' => $params];
        $id = (string) ($params['id'] ?? '');

        switch ($method) {
            case 'workspace.list':
                return ['workspaces' => [['slug' => 'work', 'name' => 'Work', 'booking' => 'local', 'running' => 0]]];
            case 'activity.list':
                return ['activity' => []];
            case 'timer.list':
                return $this->list();
            case 'timer.start':
                $this->put('tm-new', '12:00');

                return ['timer' => ['id' => 'tm-new']];
            case 'timer.stop':
                $this->timers[$id]['end'] = '12:30';
                break;
            case 'timer.update':
                $this->timers[$id]['start'] = (string) ($params['start'] ?? $this->timers[$id]['start']);
                break;
            case 'timer.book':
                $this->timers[$id]['booked'] = true;
                break;
            case 'timer.discard':
                unset($this->timers[$id]);
                break;
        }

        return [];
    }

    public function events(): array
    {
        $events = $this->changed ? [['event' => 'timer.changed', 'data' => []]] : [];
        $this->changed = false;

        return $events;
    }

    /**
     * @return array<string, mixed>
     */
    private function list(): array
    {
        $ids = array_keys($this->timers);
        usort($ids, fn (string $a, string $b): int => [$this->timers[$a]['start'], $a] <=> [$this->timers[$b]['start'], $b]);
        $rows = array_map(fn (string $id): array => [
            'id' => $id,
            'description' => $this->timers[$id]['description'],
            'started_at' => "2026-12-16T{$this->timers[$id]['start']}:00+01:00",
            'stopped_at' => $this->timers[$id]['end'] === null ? null : "2026-12-16T{$this->timers[$id]['end']}:00+01:00",
            'running' => $this->timers[$id]['end'] === null,
            'duration' => '30m',
            'project' => null,
            'task' => null,
            'booking' => ['status' => $this->timers[$id]['end'] === null ? 'running' : ($this->timers[$id]['booked'] ? 'booked' : 'unbooked')],
            'started_by' => 'you',
        ], $ids);

        return [
            'running' => array_values(array_filter($rows, fn (array $row): bool => $row['running'])),
            'stopped' => array_values(array_filter($rows, fn (array $row): bool => ! $row['running'])),
            'total' => '0m', 'booked' => '0m', 'tracked' => '0m', 'overlap' => '0m',
        ];
    }
}

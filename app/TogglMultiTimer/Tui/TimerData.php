<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui;

use Carbon\CarbonImmutable;
use TheVosCache\McpSuite\Common\Time\LocalTime;
use TheVosCache\McpSuite\Tui\StatusMessage;
use Throwable;

/**
 * What the timer screen shows, loaded through the backend: the workspaces, the one it shows (which it tells the
 * service, so closing the screen stops that workspace's timers), and that workspace's running timers and one day.
 * Loaded again on events and when the minute changes, so running times stay right.
 */
final class TimerData
{
    /** @var list<array<string, mixed>> */
    public array $workspaces = [];

    /** The day shown (YYYY-MM-DD); null is today. */
    public ?string $day = null;

    /** @var array<string, mixed> timer.list of the shown workspace and day */
    public array $list = [];

    /** Raised every time something was loaded again, so a tab knows to redraw. */
    public int $version = 0;

    private bool $dirty = true;

    private string $minute = '';

    public function __construct(private readonly Backend $backend, public readonly StatusMessage $message, public ?string $workspace = null) {}

    public function tick(): bool
    {
        if ($this->backend->events() !== []) {
            $this->dirty = true;
        }
        $minute = CarbonImmutable::now()->format('Y-m-d H:i');
        if ($minute !== $this->minute) {
            $this->minute = $minute;
            $this->dirty = true;
        }
        if (! $this->dirty) {
            return false;
        }
        $this->dirty = false;
        try {
            $this->load();
        } catch (Throwable $exception) {
            $this->dirty = true;
            $this->message->set('The service does not answer: '.$exception->getMessage(), true);
        }
        $this->version++;

        return true;
    }

    /**
     * Shows another workspace (and tells the service).
     */
    public function show(string $slug): void
    {
        if ($this->act('tui.show', ['workspace' => $slug]) !== null) {
            $this->workspace = $slug;
            $this->day = null;
        }
    }

    /** The day shown, as YYYY-MM-DD. */
    public function shownDay(): string
    {
        return $this->day ?? LocalTime::format(CarbonImmutable::now(), 'Y-m-d');
    }

    public function moveDay(int $days): void
    {
        $day = CarbonImmutable::parse($this->shownDay(), LocalTime::zone())->addDays($days)->format('Y-m-d');
        $this->day = $day === LocalTime::format(CarbonImmutable::now(), 'Y-m-d') ? null : $day;
        $this->dirty = true;
    }

    public function today(): void
    {
        $this->day = null;
        $this->dirty = true;
    }

    /**
     * @return array<string, mixed>
     */
    public function current(): array
    {
        foreach ($this->workspaces as $workspace) {
            if ($workspace['slug'] === $this->workspace) {
                return $workspace;
            }
        }

        return [];
    }

    public function booksInToggl(): bool
    {
        return ($this->current()['booking'] ?? '') === 'toggl';
    }

    /**
     * A change through the API; its error goes to the status line.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null null after an error
     */
    public function act(string $method, array $params = [], ?string $done = null): ?array
    {
        try {
            $answer = $this->backend->call($method, $params);
        } catch (Throwable $exception) {
            $this->message->set($exception->getMessage(), true);

            return null;
        }
        if ($done !== null) {
            $this->message->set($done);
        }
        $this->dirty = true;

        return $answer;
    }

    /**
     * Leaves the screen: the service stops the shown workspace's timers when no other screen shows it.
     *
     * @return array<string, mixed>|null
     */
    public function leave(): ?array
    {
        try {
            return $this->backend->call('tui.leave');
        } catch (Throwable) {
            return null;
        }
    }

    private function load(): void
    {
        $this->workspaces = $this->backend->call('workspace.list')['workspaces'];
        $slugs = array_column($this->workspaces, 'slug');
        if ($this->workspace === null || ! in_array($this->workspace, $slugs, true)) {
            $this->workspace = $slugs[0] ?? null;
            if ($this->workspace !== null) {
                $this->backend->call('tui.show', ['workspace' => $this->workspace]);
            }
        }
        $this->list = $this->workspace === null ? [] : $this->backend->call('timer.list', ['workspace' => $this->workspace, 'date' => $this->shownDay()]);
    }

    /**
     * Tells the service the workspace this screen starts on.
     */
    public function start(): void
    {
        if ($this->workspace !== null) {
            $this->act('tui.show', ['workspace' => $this->workspace]);
        }
        $this->tick();
    }
}

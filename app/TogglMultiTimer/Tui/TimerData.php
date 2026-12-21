<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui;

use Carbon\CarbonImmutable;
use Closure;
use TheVosCache\McpSuite\Common\Time\LocalTime;
use TheVosCache\McpSuite\Tui\StatusMessage;
use Throwable;

/**
 * What the timer screen shows, loaded through the backend: the workspaces (in the user's order), the one whose tab
 * is open (which it tells the service, so closing the screen stops that workspace's timers; null on Settings), and
 * that workspace's running timers, one day and its AI calls. Loaded again on events and when the minute changes, so
 * running times stay right.
 */
final class TimerData
{
    /** @var list<array<string, mixed>> */
    public array $workspaces = [];

    /** @var array<string, string> the day shown per workspace (YYYY-MM-DD); missing is today */
    private array $days = [];

    /** @var array<string, array<string, mixed>> timer.list per workspace, of its day */
    private array $lists = [];

    /** @var array<string, list<array<string, mixed>>> activity.list per workspace */
    private array $activity = [];

    /** Raised every time something was loaded again, so a tab knows to redraw. */
    public int $version = 0;

    private bool $dirty = true;

    private string $minute = '';

    /** @var (Closure(): void)|null the screen's: follows the open tab and the workspaces, before each load */
    private ?Closure $follow = null;

    public function __construct(private readonly Backend $backend, public readonly StatusMessage $message, public ?string $workspace = null) {}

    /**
     * @param  Closure(): void  $follow
     */
    public function follow(Closure $follow): void
    {
        $this->follow = $follow;
    }

    public function tick(): bool
    {
        if ($this->follow instanceof Closure) {
            ($this->follow)();
        }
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
     * Opens another workspace's tab (null: Settings) and tells the service.
     */
    public function show(?string $slug): void
    {
        if ($slug === $this->workspace) {
            return;
        }
        if ($this->act('tui.show', $slug === null ? [] : ['workspace' => $slug]) !== null) {
            $this->workspace = $slug;
        }
    }

    /** The day shown in a workspace's tab (the open one by default), as YYYY-MM-DD. */
    public function shownDay(?string $slug = null): string
    {
        return $this->days[$slug ?? (string) $this->workspace] ?? LocalTime::format(CarbonImmutable::now(), 'Y-m-d');
    }

    public function isToday(?string $slug = null): bool
    {
        return ! isset($this->days[$slug ?? (string) $this->workspace]);
    }

    public function moveDay(int $days): void
    {
        if ($this->workspace === null) {
            return;
        }
        $day = CarbonImmutable::parse($this->shownDay(), LocalTime::zone())->addDays($days)->format('Y-m-d');
        if ($day === LocalTime::format(CarbonImmutable::now(), 'Y-m-d')) {
            unset($this->days[$this->workspace]);
        } else {
            $this->days[$this->workspace] = $day;
        }
        $this->dirty = true;
    }

    public function today(): void
    {
        unset($this->days[(string) $this->workspace]);
        $this->dirty = true;
    }

    /**
     * timer.list of a workspace's shown day, as last loaded (empty until its tab was open).
     *
     * @return array<string, mixed>
     */
    public function listOf(string $slug): array
    {
        return $this->lists[$slug] ?? [];
    }

    /**
     * @return list<array<string, mixed>> the AI calls on a workspace, oldest first
     */
    public function activityOf(string $slug): array
    {
        return $this->activity[$slug] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function workspaceOf(string $slug): array
    {
        foreach ($this->workspaces as $workspace) {
            if ($workspace['slug'] === $slug) {
                return $workspace;
            }
        }

        return [];
    }

    public function booksInToggl(string $slug): bool
    {
        return ($this->workspaceOf($slug)['booking'] ?? '') === 'toggl';
    }

    /**
     * @return list<string> the slugs in the user's order
     */
    public function slugs(): array
    {
        return array_map(fn (array $workspace): string => (string) $workspace['slug'], $this->workspaces);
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
     * Leaves the screen: the service stops the open workspace's timers when no other screen has it open.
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
        if ($this->workspace !== null && ! in_array($this->workspace, $this->slugs(), true)) {
            $this->workspace = null; // removed: the screen opens another tab on its next follow
        }
        if ($this->workspace === null) {
            return;
        }
        $this->lists[$this->workspace] = $this->backend->call('timer.list', ['workspace' => $this->workspace, 'date' => $this->shownDay()]);
        $this->activity[$this->workspace] = $this->backend->call('activity.list', ['workspace' => $this->workspace])['activity'];
    }

    /**
     * Loads the workspaces and opens the tab the screen starts on: the one asked for, else the first workspace, else
     * Settings.
     */
    public function start(): void
    {
        try {
            $this->workspaces = $this->backend->call('workspace.list')['workspaces'];
        } catch (Throwable $exception) {
            $this->message->set('The service does not answer: '.$exception->getMessage(), true);
        }
        $wanted = $this->workspace !== null && in_array($this->workspace, $this->slugs(), true) ? $this->workspace : ($this->slugs()[0] ?? null);
        $this->workspace = null;
        $this->show($wanted);
        $this->tick();
    }
}

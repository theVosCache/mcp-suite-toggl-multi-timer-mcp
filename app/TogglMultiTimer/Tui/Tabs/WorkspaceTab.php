<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui\Tabs;

use App\TogglMultiTimer\Tui\TimerData;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use PhpTui\Term\KeyCode;
use PhpTui\Tui\Extension\Core\Widget\Buffer\BufferContext;
use PhpTui\Tui\Extension\Core\Widget\BufferWidget;
use PhpTui\Tui\Extension\Core\Widget\GridWidget;
use PhpTui\Tui\Extension\Core\Widget\ParagraphWidget;
use PhpTui\Tui\Layout\Constraint;
use PhpTui\Tui\Style\Style;
use PhpTui\Tui\Text\Line;
use PhpTui\Tui\Text\Span;
use PhpTui\Tui\Widget\Direction;
use PhpTui\Tui\Widget\Widget;
use TheVosCache\McpSuite\Common\Time\LocalTime;
use TheVosCache\McpSuite\Tui\Form;
use TheVosCache\McpSuite\Tui\Theme;

/**
 * One workspace's tab, as `mdvrc timers`: its running timers on top, one day's stopped timers below, newest first
 * (today unless another day was picked) with the day's totals in the title, the selected timer and the AI calls on
 * this workspace at the bottom. The selection stays on its timer when the list changes. Every change goes through the
 * service.
 */
final class WorkspaceTab extends ListTab
{
    /** The fixed columns of a row: marker, id, time, duration. */
    private const FIXED = 2 + 11 + 13 + 8;

    /** The id of the selected timer; the list's `$selected` is only the row it is on now. */
    private ?string $chosen = null;

    /** The data's version when the timer was chosen: one just started is in the list only after the next load. */
    private int $chosenAt = -1;

    public function __construct(TimerData $data, public readonly string $slug)
    {
        parent::__construct($data);
    }

    /** The workspace's name, with the number of running timers (decision 5). */
    public function title(): string
    {
        $workspace = $this->data->workspaceOf($this->slug);
        $running = (int) ($workspace['running'] ?? 0);

        return (string) ($workspace['name'] ?? $this->slug).($running > 0 ? " ●{$running}" : '');
    }

    public function handle(object $event): void
    {
        $this->followChosen();
        $row = $this->selected;
        parent::handle($event);
        if ($this->selected !== $row) {
            $this->choose($this->timer()['id'] ?? null);
        }
    }

    protected function main(): Widget
    {
        $this->followChosen();
        $running = $this->running();
        $stopped = $this->stopped();

        return GridWidget::default()
            ->direction(Direction::Vertical)
            ->constraints(Constraint::length(max(1, count($running) * $this->rowHeight()) + 2), Constraint::min(5), Constraint::length(8))
            ->widgets(
                Theme::pane('Running ('.count($running).')', $running === []
                    ? Theme::text('No timer runs. An AI starts one with timer_start, or press n.', Theme::muted())
                    : $this->rows($running, 0)),
                Theme::pane($this->dayTitle(), $stopped === []
                    ? Theme::text($this->data->isToday($this->slug) ? 'Nothing stopped today yet.' : 'No timers that day.', Theme::muted())
                    : $this->rows($stopped, count($running))),
                GridWidget::default()
                    ->direction(Direction::Horizontal)
                    ->constraints(Constraint::percentage(55), Constraint::percentage(45))
                    ->widgets(
                        Theme::pane('Selected', Theme::text($this->selectedText())),
                        Theme::pane('AI activity', Theme::text($this->activityText())),
                    ),
            );
    }

    protected function items(): array
    {
        return array_map(fn (array $timer): string => (string) $timer['id'], $this->timers());
    }

    protected function detail(): string
    {
        return $this->selectedText();
    }

    protected function listTitle(): string
    {
        return $this->dayTitle();
    }

    protected function detailTitle(): string
    {
        return 'Selected';
    }

    protected function keys(): string
    {
        return 'Up/Down select · s stop · e edit · n new · b/B book (the day) · d discard · [ ] t day'
            .($this->data->booksInToggl($this->slug) ? ' · r/R Toggl: refresh, load the day.' : '.');
    }

    protected function codedKey(KeyCode $code): void
    {
        match ($code) {
            KeyCode::Left => $this->data->moveDay(-1),
            KeyCode::Right => $this->data->moveDay(1),
            KeyCode::Enter => $this->timer() !== [] ? $this->editForm($this->slug, $this->timer()) : null,
            default => null,
        };
    }

    protected function key(string $char): void
    {
        $timer = $this->timer();
        $workspace = $this->slug;
        match ($char) {
            '[' => $this->data->moveDay(-1),
            ']' => $this->data->moveDay(1),
            't' => $this->data->today(),
            'n' => $this->startForm($workspace),
            's' => $timer !== [] && $timer['running'] ? $this->stopForm($workspace, $timer) : null,
            'e' => $timer !== [] ? $this->editForm($workspace, $timer) : null,
            'b' => $timer !== [] ? $this->data->act('timer.book', ['workspace' => $workspace, 'id' => $timer['id']], "Booked {$timer['id']}.") : null,
            'B' => $this->bookDay($workspace),
            'd' => $timer !== [] ? $this->ask('Discard timer', "Discard {$timer['id']} ({$timer['description']})? It is never booked.", 'Discard', function () use ($workspace, $timer): void {
                $this->data->act('timer.discard', ['workspace' => $workspace, 'id' => $timer['id']], "Discarded {$timer['id']}.");
            }) : null,
            'r' => $this->data->booksInToggl($workspace) ? $this->data->act('catalog.refresh', ['workspace' => $workspace], 'Refreshed the Toggl projects and tasks.') : null,
            'R' => $this->data->booksInToggl($workspace) ? $this->loadDay($workspace) : null,
            default => null,
        };
    }

    private function startForm(string $workspace): void
    {
        $form = (new Form('Start a timer', "In {$workspace}. The start is now unless you give HH:MM."))
            ->text('description', 'Description')
            ->text('start', 'Start (HH:MM)');
        if ($this->data->booksInToggl($this->slug)) {
            $form->text('project', 'Toggl project')->text('task', 'Toggl task');
        }
        $this->openForm($form, function (Form $form) use ($workspace): bool {
            $answer = $this->send('timer.start', $this->values($form, ['workspace' => $workspace]), 'Started a timer.');
            if ($answer === null) {
                return false;
            }
            $this->choose($answer['timer']['id'] ?? null);

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $timer
     */
    private function stopForm(string $workspace, array $timer): void
    {
        $form = (new Form("Stop {$timer['id']}", 'The end is now unless you give HH:MM.'))->text('end', 'End (HH:MM)');
        $this->openForm($form, fn (Form $form): bool => $this->change('timer.stop', $this->values($form, ['workspace' => $workspace, 'id' => $timer['id']]), "Stopped {$timer['id']}."));
    }

    /**
     * @param  array<string, mixed>  $timer
     */
    private function editForm(string $workspace, array $timer): void
    {
        $form = (new Form("Change {$timer['id']}", 'Only what you change is sent.'))
            ->text('description', 'Description', (string) $timer['description'])
            ->text('start', 'Start', self::time($timer['started_at']));
        if (! $timer['running']) {
            $form->text('end', 'End', self::time($timer['stopped_at']));
        }
        if ($this->data->booksInToggl($this->slug)) {
            $form->text('project', 'Toggl project', (string) ($timer['project']['name'] ?? $timer['project']['id'] ?? ''))
                ->text('task', 'Toggl task', (string) ($timer['task']['name'] ?? $timer['task']['id'] ?? ''));
        }
        $original = [
            'description' => (string) $timer['description'],
            'start' => self::time($timer['started_at']),
            'end' => self::time($timer['stopped_at']),
            'project' => (string) ($timer['project']['name'] ?? $timer['project']['id'] ?? ''),
            'task' => (string) ($timer['task']['name'] ?? $timer['task']['id'] ?? ''),
        ];
        $this->openForm($form, function (Form $form) use ($workspace, $timer, $original): bool {
            $changes = array_filter(
                $this->values($form, []),
                fn (mixed $value, string $key): bool => $value !== ($original[$key] ?? null),
                ARRAY_FILTER_USE_BOTH,
            );
            if ($changes === []) {
                return true;
            }

            return $this->change('timer.update', ['workspace' => $workspace, 'id' => $timer['id'], ...$changes], "Changed {$timer['id']}.");
        });
    }

    private function bookDay(string $workspace): void
    {
        $answer = $this->data->act('timer.book_day', ['workspace' => $workspace, 'date' => $this->data->shownDay($this->slug)]);
        if ($answer !== null) {
            $this->data->message->set(count($answer['booked']).' booked, '.count($answer['failed']).' failed, '.count($answer['skipped']).' skipped.', $answer['failed'] !== []);
        }
    }

    private function loadDay(string $workspace): void
    {
        $answer = $this->data->act('toggl.import_day', ['workspace' => $workspace, 'date' => $this->data->shownDay($this->slug)]);
        if ($answer !== null) {
            $this->data->message->set("From Toggl: {$answer['added']} added, {$answer['updated']} updated, {$answer['running']} still running there.");
        }
    }

    /**
     * The form's filled-in values, on top of $params.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function values(Form $form, array $params): array
    {
        foreach (['description', 'start', 'end', 'project', 'task'] as $key) {
            if ($form->has($key) && trim($form->value($key)) !== '') {
                $params[$key] = trim($form->value($key));
            }
        }

        return $params;
    }

    /**
     * The rows of timers, drawn at the width they get: the description and Toggl columns share what the fixed
     * columns leave (the Toggl column what it needs, at most half). In a workspace that books into Toggl a row takes two lines, the Toggl project on the first and
     * its task on the second. The list scrolls to keep the selected timer in sight.
     *
     * @param  list<array<string, mixed>>  $timers
     */
    private function rows(array $timers, int $offset): Widget
    {
        return BufferWidget::new(function (BufferContext $context) use ($timers, $offset): void {
            $toggl = $this->data->booksInToggl($this->slug);
            $height = $this->rowHeight();
            $booking = max(0, ...array_map(fn (array $timer): int => $timer['running'] ? 0 : mb_strwidth(self::booking($timer['booking'])) + 1, $timers));
            $free = max(20, $context->area->width - self::FIXED - $booking);
            // The Toggl column takes what its longest project or task needs, at most half; the description the rest.
            $project = $toggl ? max(12, min(intdiv($free, 2), max(0, ...array_map(self::togglWidth(...), $timers)) + 1)) : 0;
            $description = $free - $project;

            $fits = max(1, intdiv($context->area->height, $height));
            $first = max(0, min($this->selected - $offset, count($timers) - 1) - $fits + 1);

            $lines = [];
            foreach (array_slice($timers, $first, $fits, true) as $index => $timer) {
                $chosen = $index + $offset === $this->selected;
                $time = $timer['running'] ? self::time($timer['started_at']) : self::time($timer['started_at']).'–'.self::time($timer['stopped_at']);
                $spans = [
                    Span::styled($chosen ? '> ' : '  ', $chosen ? Theme::highlight() : Style::default()),
                    Span::styled(self::column((string) $timer['id'], 11), Theme::muted()),
                    Span::fromString(self::column($time, 13)),
                    Span::styled(self::column((string) $timer['duration'], 8), $timer['running'] ? Theme::notice() : Theme::accent()),
                    Span::styled(self::column((string) $timer['description'], $description), $chosen ? Theme::highlight() : Style::default()),
                ];
                if ($toggl) {
                    $spans[] = $this->projectSpan($timer, $project);
                }
                if (! $timer['running']) {
                    $spans[] = Span::styled(self::booking($timer['booking']), self::bookingStyle($timer['booking']));
                }
                $lines[] = Line::fromSpans(...$spans);
                if ($toggl) {
                    $lines[] = Line::fromSpans(
                        Span::fromString(str_repeat(' ', self::FIXED + $description)),
                        $this->taskSpan($timer, $project),
                    );
                }
            }

            $context->draw(ParagraphWidget::fromLines(...$lines));
        });
    }

    /**
     * @param  array<string, mixed>  $timer
     */
    private static function togglWidth(array $timer): int
    {
        if (($timer['project'] ?? null) === null) {
            return mb_strwidth('no Toggl project');
        }

        return max(
            mb_strwidth((string) ($timer['project']['name'] ?? $timer['project']['id'] ?? '?')),
            mb_strwidth('› '.(($timer['task'] ?? null) === null ? 'no task' : ($timer['task']['name'] ?? $timer['task']['id'] ?? '?'))),
        );
    }

    /**
     * A row's lines: two when the workspace books into Toggl (project, then task), else one.
     */
    private function rowHeight(): int
    {
        return $this->data->booksInToggl($this->slug) ? 2 : 1;
    }

    /**
     * @param  array<string, mixed>  $timer
     */
    private function projectSpan(array $timer, int $width): Span
    {
        if (($timer['project'] ?? null) === null) {
            return Span::styled(self::column('no Toggl project', $width), Theme::notice());
        }

        return Span::fromString(self::column((string) ($timer['project']['name'] ?? $timer['project']['id'] ?? '?'), $width));
    }

    /**
     * @param  array<string, mixed>  $timer
     */
    private function taskSpan(array $timer, int $width): Span
    {
        if (($timer['project'] ?? null) === null) {
            return Span::fromString('');
        }
        if (($timer['task'] ?? null) === null) {
            return Span::styled(self::column('› no task', $width), Theme::notice());
        }

        return Span::fromString(self::column('› '.($timer['task']['name'] ?? $timer['task']['id'] ?? '?'), $width));
    }

    private function dayTitle(): string
    {
        $list = $this->data->listOf($this->slug);
        $day = CarbonImmutable::parse($this->data->shownDay($this->slug), LocalTime::zone());
        $title = $day->format('l j F').($this->data->isToday($this->slug) ? ' (today)' : '').' · '.count($this->stopped()).' stopped';
        if ($list === []) {
            return $title;
        }
        $overlap = ($list['overlap'] ?? '0m') === '0m' ? '' : " ({$list['overlap']} overlap)";

        return "{$title} · {$list['total']}, {$list['booked']} booked · tracked {$list['tracked']}{$overlap}";
    }

    private function selectedText(): string
    {
        $timer = $this->timer();
        if ($timer === []) {
            return 'No timers. Press n to start one, or ask an AI.';
        }
        $when = $timer['running']
            ? 'Started '.self::time($timer['started_at']).", running {$timer['duration']}."
            : self::time($timer['started_at']).'–'.self::time($timer['stopped_at']).", {$timer['duration']}.";
        $toggl = null;
        if ($this->data->booksInToggl($this->slug)) {
            $toggl = ($timer['project'] ?? null) === null
                ? 'No Toggl project or task: it is booked once it has both.'
                : 'Toggl project: '.($timer['project']['name'] ?? '?').' ('.($timer['project']['id'] ?? 'no id').")\n"
                    .'Toggl task:    '.(($timer['task'] ?? null) === null ? 'none yet' : ($timer['task']['name'] ?? '?').' ('.($timer['task']['id'] ?? 'no id').')');
        }

        return implode("\n", array_filter([
            "{$timer['id']} · started by {$timer['started_by']}",
            (string) $timer['description'],
            $when,
            $toggl,
            $this->bookingNote($timer),
        ], fn (?string $line): bool => $line !== null && $line !== ''));
    }

    /**
     * @param  array<string, mixed>  $timer
     */
    private function bookingNote(array $timer): string
    {
        $booking = $timer['booking'];

        return match ($booking['status'] ?? '') {
            'running' => ucfirst((string) ($booking['note'] ?? 'booked when it stops')).'.',
            'booked' => isset($booking['sync_error'])
                ? "Booked (entry {$booking['entry_id']}), but the last change did not reach Toggl: {$booking['sync_error']} Press b to send it again."
                : (($booking['target'] ?? '') === 'toggl' ? 'Booked in Toggl'.(isset($booking['entry_id']) ? " (entry {$booking['entry_id']})" : '').'.' : 'Booked here.'),
            'failed' => 'Booking failed: '.($booking['error'] ?? '').' Press b to try again.',
            default => 'Not booked'.(isset($booking['why']) ? ": {$booking['why']}" : '').'.',
        };
    }

    private function activityText(): string
    {
        $entries = array_slice(array_reverse($this->data->activityOf($this->slug)), 0, 6);
        if ($entries === []) {
            return 'No AI calls on this workspace yet. They come in through the togglmultitimer MCP server, after workspace_start.';
        }

        return implode("\n", array_map(
            fn (array $entry): string => self::time((string) $entry['at']).' '.self::column((string) $entry['outcome'], $entry['outcome'] === 'ok' ? 3 : mb_strlen((string) $entry['outcome']) + 1)
                .self::column((string) $entry['client'], 12).self::tool((string) $entry['method']).($entry['timer'] === null ? '' : " {$entry['timer']}"),
            $entries,
        ));
    }

    /** The MCP tool behind a service method, as the AI calls it. */
    private static function tool(string $method): string
    {
        return match ($method) {
            'workspace.list' => 'workspaces_list',
            'catalog.search', 'catalog.refresh' => 'toggl_projects',
            'timer.list' => 'timers_list',
            default => str_replace('.', '_', $method),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function running(): array
    {
        return $this->part('running');
    }

    /**
     * The day's stopped timers, newest first. The service gives them oldest first (by start, then id), and so do the
     * MCP tool and the CLI; only the screen turns them around.
     *
     * @return list<array<string, mixed>>
     */
    private function stopped(): array
    {
        return array_reverse($this->part('stopped'));
    }

    /**
     * One part of the service's timer.list answer: `running` or `stopped`.
     *
     * @return list<array<string, mixed>>
     */
    private function part(string $key): array
    {
        $part = $this->data->listOf($this->slug)[$key] ?? null;
        if (! is_array($part)) {
            return [];
        }

        /** @var list<array<string, mixed>> $timers the service's timer.list answer */
        $timers = array_values($part);

        return $timers;
    }

    private function choose(?string $id): void
    {
        $this->chosen = $id;
        $this->chosenAt = $this->data->version;
    }

    /**
     * Puts the selection on the row its timer is on now: rows move when a timer starts, stops, is loaded from Toggl or
     * gets another start. When the timer is gone (discarded, another day), the one that took its row is chosen.
     */
    private function followChosen(): void
    {
        $timers = $this->timers();
        $row = $this->chosen === null ? false : array_search($this->chosen, array_column($timers, 'id'), true);
        if ($row !== false) {
            $this->selected = $row;

            return;
        }
        $this->selected = min($this->selected, max(0, count($timers) - 1));
        if ($this->chosen === null || $this->chosenAt !== $this->data->version) {
            $this->choose($this->timer()['id'] ?? null);
        }
    }

    /**
     * Running first, then the day's stopped ones, newest first: the order Up/Down walks.
     *
     * @return list<array<string, mixed>>
     */
    private function timers(): array
    {
        return [...$this->running(), ...$this->stopped()];
    }

    /**
     * @return array<string, mixed>
     */
    private function timer(): array
    {
        return $this->timers()[$this->selected] ?? [];
    }

    private static function column(string $text, int $width): string
    {
        $text = mb_strimwidth($text, 0, $width - 1, '…');

        return $text.str_repeat(' ', max(1, $width - mb_strwidth($text)));
    }

    private static function time(?string $iso): string
    {
        return $iso === null ? '' : LocalTime::format(new DateTimeImmutable($iso), 'H:i');
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private static function booking(array $booking): string
    {
        return match ($booking['status'] ?? '') {
            'booked' => isset($booking['sync_error']) ? 'unsynced' : 'booked',
            'failed' => 'failed',
            'running' => 'running',
            default => 'unbooked',
        };
    }

    /**
     * @param  array<string, mixed>  $booking
     */
    private static function bookingStyle(array $booking): Style
    {
        return match (self::booking($booking)) {
            'booked' => Theme::accent(),
            'unsynced', 'failed' => Theme::danger(),
            default => Theme::notice(),
        };
    }
}

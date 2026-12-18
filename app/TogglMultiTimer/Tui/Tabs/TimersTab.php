<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui\Tabs;

use DateTimeImmutable;
use PhpTui\Term\KeyCode;
use TheVosCache\McpSuite\Common\Time\LocalTime;
use TheVosCache\McpSuite\Tui\Form;

/**
 * The timers of the shown workspace: the running ones first, then one day's stopped ones, with the day's totals in
 * the title. Every change goes through the service.
 */
final class TimersTab extends ListTab
{
    public function title(): string
    {
        return 'Timers';
    }

    protected function listTitle(): string
    {
        $list = $this->data->list;
        if ($list === []) {
            return 'Timers';
        }
        $overlap = ($list['overlap'] ?? '0m') === '0m' ? '' : " ({$list['overlap']} overlap)";

        return "{$this->data->workspace} · {$list['day']} · {$list['total']}, {$list['booked']} booked · tracked {$list['tracked']}{$overlap}";
    }

    protected function detailTitle(): string
    {
        return (string) ($this->timer()['id'] ?? 'Timer');
    }

    protected function empty(): string
    {
        return $this->data->workspace === null
            ? 'No workspaces yet: add one in the Workspaces tab (Tab, then n).'
            : 'No timers here: n starts one.';
    }

    protected function items(): array
    {
        return array_map(function (array $timer): string {
            $time = $timer['running'] ? self::time($timer['started_at']) : self::time($timer['started_at']).'-'.self::time($timer['stopped_at']);

            return sprintf('%s %-11s %7s  %-12s %s', $timer['running'] ? '●' : ' ', $time, $timer['duration'], self::booking($timer['booking']), $timer['description']);
        }, $this->timers());
    }

    protected function detail(): string
    {
        $timer = $this->timer();
        $project = trim(($timer['project']['name'] ?? '').' / '.($timer['task']['name'] ?? ''), ' /');

        return implode("\n", array_filter([
            $timer['description'],
            'Started   '.self::time($timer['started_at']).($timer['stopped_at'] === null ? '' : ', stopped '.self::time($timer['stopped_at'])).", {$timer['duration']}",
            $this->data->booksInToggl() ? 'Toggl     '.($project === '' ? 'no project and task' : $project) : null,
            'Booking   '.self::booking($timer['booking']).(isset($timer['booking']['why']) ? ": {$timer['booking']['why']}" : '').(isset($timer['booking']['error']) ? ": {$timer['booking']['error']}" : ''),
            "Started by {$timer['started_by']}",
        ], fn (?string $line): bool => $line !== null));
    }

    protected function keys(): string
    {
        return 'w workspace · n new · s stop · e edit · b book · B book day · d discard · [ ] day · t today'
            .($this->data->booksInToggl() ? ' · r refresh Toggl · R load day' : '').' · Esc Esc quit';
    }

    protected function codedKey(KeyCode $code): void
    {
        match ($code) {
            KeyCode::Left => $this->data->moveDay(-1),
            KeyCode::Right => $this->data->moveDay(1),
            default => null,
        };
    }

    protected function key(string $char): void
    {
        $timer = $this->timer();
        $workspace = (string) $this->data->workspace;
        match ($char) {
            '[' => $this->data->moveDay(-1),
            ']' => $this->data->moveDay(1),
            't' => $this->data->today(),
            'w' => $this->pickWorkspace(),
            'n' => $workspace === '' ? null : $this->startForm($workspace),
            's' => $timer !== [] && $timer['running'] ? $this->stopForm($workspace, $timer) : null,
            'e' => $timer !== [] ? $this->editForm($workspace, $timer) : null,
            'b' => $timer !== [] ? $this->data->act('timer.book', ['workspace' => $workspace, 'id' => $timer['id']], "Booked {$timer['id']}.") : null,
            'B' => $workspace === '' ? null : $this->bookDay($workspace),
            'd' => $timer !== [] ? $this->ask('Discard timer', "Discard {$timer['id']} ({$timer['description']})?", 'Discard', function () use ($workspace, $timer): void {
                $this->data->act('timer.discard', ['workspace' => $workspace, 'id' => $timer['id']], "Discarded {$timer['id']}.");
            }) : null,
            'r' => $this->data->booksInToggl() ? $this->data->act('catalog.refresh', ['workspace' => $workspace], 'Refreshed the Toggl projects and tasks.') : null,
            'R' => $this->data->booksInToggl() ? $this->loadDay($workspace) : null,
            default => null,
        };
    }

    private function pickWorkspace(): void
    {
        $options = [];
        foreach ($this->data->workspaces as $workspace) {
            $options[(string) $workspace['slug']] = "{$workspace['name']} ({$workspace['booking']}, {$workspace['running']} running)";
        }
        if ($options === []) {
            return;
        }
        $this->openForm((new Form('Workspace', 'Left/Right picks the workspace this screen shows.'))->choice('workspace', 'Workspace', $options, $this->data->workspace), function (Form $form): bool {
            $this->data->show($form->value('workspace'));
            $this->selected = 0;

            return true;
        });
    }

    private function startForm(string $workspace): void
    {
        $form = (new Form('Start a timer', "In {$workspace}. The start is now unless you give HH:MM."))
            ->text('description', 'Description')
            ->text('start', 'Start (HH:MM)');
        if ($this->data->booksInToggl()) {
            $form->text('project', 'Toggl project')->text('task', 'Toggl task');
        }
        $this->openForm($form, fn (Form $form): bool => $this->change('timer.start', $this->values($form, ['workspace' => $workspace]), 'Started a timer.'));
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
        if ($this->data->booksInToggl()) {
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
        $answer = $this->data->act('timer.book_day', ['workspace' => $workspace, 'date' => $this->data->shownDay()]);
        if ($answer !== null) {
            $this->data->message->set(count($answer['booked']).' booked, '.count($answer['failed']).' failed, '.count($answer['skipped']).' skipped.', $answer['failed'] !== []);
        }
    }

    private function loadDay(string $workspace): void
    {
        $answer = $this->data->act('toggl.import_day', ['workspace' => $workspace, 'date' => $this->data->shownDay()]);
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
     * @return list<array<string, mixed>>
     */
    private function timers(): array
    {
        $running = is_array($this->data->list['running'] ?? null) ? $this->data->list['running'] : [];
        $stopped = is_array($this->data->list['stopped'] ?? null) ? $this->data->list['stopped'] : [];

        /** @var list<array<string, mixed>> $timers the service's timer.list answer */
        $timers = [...array_values($running), ...array_values($stopped)];

        return $timers;
    }

    /**
     * @return array<string, mixed>
     */
    private function timer(): array
    {
        return $this->timers()[$this->selected] ?? [];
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
}

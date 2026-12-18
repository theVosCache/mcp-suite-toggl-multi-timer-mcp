<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Timers;

use App\TogglMultiTimer\Booking\Bookers;
use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Workspaces\Workspace;
use App\TogglMultiTimer\Workspaces\Workspaces;
use Carbon\CarbonImmutable;
use TheVosCache\McpSuite\Common\Time\LocalTime;
use Throwable;

/**
 * Every rule of the timers (taken from mdvrc's TimerService, now per workspace): start, log, update, stop, discard,
 * book, the closing time, closing all at the end, and recovering after a crash. Times are the user's local time
 * (`HH:MM` is today), stored as UTC whole minutes.
 */
final readonly class TimerKeeper
{
    /** Markdown, quotes, newlines and notes to the user do not belong in a description. */
    private const string CHAT_TEXT = '/\*\*|^>|`|^#|if not booked|\n/mi';

    private const int LONG_MINUTES = 12 * 60;

    public Timers $timers;

    public function __construct(
        private Database $db,
        public Workspaces $workspaces,
        private Bookers $bookers,
        private ProjectResolver $resolver = new AsGivenResolver,
    ) {
        $this->timers = new Timers($db);
    }

    /**
     * @param  array<string, mixed>  $input  description, start, project, task, billable
     * @return array{timer: Timer, warnings: list<string>}
     */
    public function start(Workspace $workspace, array $input, string $client): array
    {
        $description = $this->description($input['description'] ?? null);
        $start = $this->time($input['start'] ?? null, 'start') ?? $this->minute(CarbonImmutable::now());
        [$project, $task, $warnings] = $this->resolve($workspace, $input['project'] ?? null, $input['task'] ?? null);

        $now = CarbonImmutable::now()->utc();
        $timer = new Timer(
            id: $this->timers->newId(),
            workspace: $workspace->slug,
            description: $description,
            startedAt: $start,
            project: $project,
            task: $task,
            billable: $this->billable($input['billable'] ?? null),
            client: $client,
            createdAt: $now,
            updatedAt: $now,
        );
        $this->timers->save($timer);

        return ['timer' => $timer, 'warnings' => $warnings];
    }

    /**
     * Time without running a timer: a stopped timer from a start and an end, booked like a stop.
     *
     * @param  array<string, mixed>  $input  description, start, end, project, task, billable
     * @return array{timer: Timer, warnings: list<string>, overlapped: list<string>}
     */
    public function log(Workspace $workspace, array $input, string $client): array
    {
        throw_if(($input['start'] ?? '') === '' || ($input['end'] ?? '') === '', TimerProblem::class, 'Logging time needs a start and an end (HH:MM).');
        $end = $this->time($input['end'], 'end');
        $start = $this->time($input['start'], 'start');
        throw_if($start === null || $end === null || $end->lessThanOrEqualTo($start), TimerProblem::class, 'The end must come after the start.');
        $started = $this->start($workspace, $input, $client);
        $stopped = $this->stop($workspace, $started['timer']->id, $end);

        return [...$stopped, 'warnings' => [...$started['warnings'], ...$stopped['warnings']]];
    }

    /**
     * Change what was given (description, start, end, project, task, billable). A new project without a task drops
     * the old task. A timer booked in Toggl keeps a project and task and the change goes to Toggl too.
     *
     * @param  array<string, mixed>  $input
     * @return array{timer: Timer, warnings: list<string>}
     */
    public function update(Workspace $workspace, string $id, array $input): array
    {
        $timer = $this->find($workspace, $id);
        $changes = [];
        $warnings = [];

        if (array_key_exists('description', $input)) {
            $changes['description'] = $this->description($input['description']);
        }
        if (array_key_exists('start', $input)) {
            $changes['startedAt'] = $this->time($input['start'], 'start') ?? throw new TimerProblem('Give the start as HH:MM.');
        }
        if (array_key_exists('end', $input)) {
            if ($timer->isRunning()) {
                throw new TimerProblem("Timer {$timer->id} still runs: stop it with an end time instead.");
            }
            $changes['stoppedAt'] = $this->time($input['end'], 'end') ?? throw new TimerProblem('Give the end as HH:MM.');
        }
        $start = $changes['startedAt'] ?? $timer->startedAt;
        $end = $changes['stoppedAt'] ?? $timer->stoppedAt;
        throw_if($end instanceof CarbonImmutable && $end->lessThanOrEqualTo($start), TimerProblem::class, 'The end must come after the start.');
        if (array_key_exists('project', $input) || array_key_exists('task', $input)) {
            $projectRef = array_key_exists('project', $input) ? $input['project'] : $timer->project;
            $taskRef = $input['task'] ?? (array_key_exists('project', $input) ? null : $timer->task);
            [$changes['project'], $changes['task'], $warnings] = $this->resolve($workspace, $projectRef, $taskRef);
        }
        if (array_key_exists('billable', $input)) {
            $changes['billable'] = $this->billable($input['billable']);
        }
        throw_if($changes === [], TimerProblem::class, 'Nothing to change: give description, start, end, project, task or billable.');
        $changes['updatedAt'] = CarbonImmutable::now()->utc();

        if ($timer->isBookedInToggl()) {
            $changed = $timer->with($changes);
            if (! $changed->hasTogglTask()) {
                throw new TimerProblem("Timer {$timer->id} is booked in Toggl, so it keeps a Toggl project and task.");
            }
            $synced = $this->bookers->for($workspace)->sync($workspace, $changed);
            $this->timers->save($synced);
            if ($synced->needsSync()) {
                $warnings[] = "Saved here, but Toggl did not take the change: {$synced->syncError} It is sent again from the timer screen (b).";
            }

            return ['timer' => $synced, 'warnings' => $warnings];
        }

        if (! $timer->isBooked()) {
            // A failed booking is tried again with what was fixed, so its error no longer applies.
            $changes['bookingStatus'] = null;
            $changes['bookingError'] = null;
        }
        $timer = $timer->with($changes);
        $this->timers->save($timer);

        return ['timer' => $timer, 'warnings' => $warnings];
    }

    /**
     * Stop a running timer (now, or at $end) and book it when its workspace can.
     *
     * @return array{timer: Timer, warnings: list<string>, overlapped: list<string>}
     */
    public function stop(Workspace $workspace, string $id, mixed $end = null, ?CarbonImmutable $deadline = null): array
    {
        $timer = $this->find($workspace, $id);
        if (! $timer->isRunning()) {
            throw new TimerProblem("Timer {$timer->id} was stopped already.");
        }
        $stop = $end instanceof CarbonImmutable ? $this->minute($end) : ($this->time($end, 'end') ?? $this->minute(CarbonImmutable::now()));
        if ($stop->lessThan($timer->startedAt)) {
            throw new TimerProblem("The end comes before timer {$timer->id} started (".LocalTime::format($timer->startedAt, 'H:i').').');
        }
        $minutes = intdiv($stop->getTimestamp() - $timer->startedAt->getTimestamp(), 60);
        if ($minutes < 1) {
            throw new TimerProblem("Timer {$timer->id} ran less than a minute. Discard it, or stop it with a later end.");
        }
        $warnings = $minutes > self::LONG_MINUTES ? ['It ran '.Timer::duration($minutes).'. Check that the start and end are right.'] : [];

        $timer = $timer->with(['stoppedAt' => $stop, 'updatedAt' => CarbonImmutable::now()->utc()]);
        $this->timers->save($timer);
        $timer = $this->bookIfPossible($workspace, $timer, $deadline);

        return ['timer' => $timer, 'warnings' => $warnings, 'overlapped' => $this->overlapping($timer)];
    }

    public function discard(Workspace $workspace, string $id): Timer
    {
        $timer = $this->find($workspace, $id);
        if ($timer->isBooked() && ! $this->bookers->for($workspace)->mayDiscardBooked()) {
            throw new TimerProblem("Timer {$timer->id} is booked in Toggl; delete the entry in Toggl instead.");
        }
        $this->timers->delete($workspace->slug, $timer->id);

        return $timer;
    }

    /**
     * Book a stopped timer (again): the user's `b`. A booked one with an unsent change sends that change.
     */
    public function book(Workspace $workspace, string $id): Timer
    {
        $timer = $this->find($workspace, $id);
        if ($timer->isRunning()) {
            throw new TimerProblem("Timer {$timer->id} still runs: stop it first.");
        }
        $booker = $this->bookers->for($workspace);
        if ($timer->needsSync()) {
            $timer = $booker->sync($workspace, $timer);
            $this->timers->save($timer);

            return $timer;
        }
        if ($timer->isBooked()) {
            throw new TimerProblem("Timer {$timer->id} is booked already.");
        }
        $why = $booker->cannotBook($workspace, $timer);
        if ($why !== null) {
            throw new TimerProblem("Timer {$timer->id} cannot be booked: {$why}");
        }
        $timer = $booker->book($workspace, $timer);
        $this->timers->save($timer);

        return $timer;
    }

    /**
     * Book every stopped, unbooked timer of a day (the user's `B`).
     *
     * @return array{booked: list<string>, failed: list<array{id: string, error: string}>, skipped: list<array{id: string, why: string}>}
     */
    public function bookDay(Workspace $workspace, string $day): array
    {
        [$from, $to] = $this->dayRange($day);
        $result = ['booked' => [], 'failed' => [], 'skipped' => []];
        $booker = $this->bookers->for($workspace);
        foreach ($this->timers->startedBetween($workspace->slug, $from, $to) as $timer) {
            if ($timer->isRunning() || ($timer->isBooked() && ! $timer->needsSync())) {
                continue;
            }
            $why = $timer->needsSync() ? null : $booker->cannotBook($workspace, $timer);
            if ($why !== null) {
                $result['skipped'][] = ['id' => $timer->id, 'why' => $why];

                continue;
            }
            $booked = $this->book($workspace, $timer->id);
            if ($booked->bookingFailed() || $booked->needsSync()) {
                $result['failed'][] = ['id' => $booked->id, 'error' => (string) ($booked->bookingError ?? $booked->syncError)];
            } else {
                $result['booked'][] = $booked->id;
            }
        }

        return $result;
    }

    public function find(Workspace $workspace, string $id): Timer
    {
        return $this->timers->find($workspace->slug, trim($id)) ?? throw TimerProblem::notFound(trim($id));
    }

    /**
     * @return list<Timer>
     */
    public function running(Workspace $workspace): array
    {
        return $this->timers->running($workspace->slug);
    }

    /**
     * The ids of other timers of the workspace that ran at the same time as this one.
     *
     * @return list<string>
     */
    public function overlapping(Timer $timer): array
    {
        $end = $timer->stoppedAt ?? CarbonImmutable::now();

        return array_values(array_map(
            fn (Timer $other): string => $other->id,
            array_filter($this->timers->between($timer->workspace, $timer->startedAt, $end), fn (Timer $other): bool => $other->id !== $timer->id),
        ));
    }

    /**
     * The running timers of a workspace and one day's stopped ones, with totals and tracked time.
     *
     * @return array<string, mixed>
     */
    public function list(Workspace $workspace, ?string $date): array
    {
        $now = CarbonImmutable::now();
        $day = $date === null || $date === '' ? LocalTime::format($now, 'Y-m-d') : $date;
        [$from, $to] = $this->dayRange($day);
        $stopped = array_values(array_filter($this->timers->startedBetween($workspace->slug, $from, $to), fn (Timer $timer): bool => ! $timer->isRunning()));
        $time = TrackedTime::forDay($this->timers->between($workspace->slug, $from, $to), $day, $now);

        return [
            'workspace' => $workspace->slug,
            'now' => LocalTime::iso($now),
            'running' => array_map(fn (Timer $timer): array => $this->describe($workspace, $timer), $this->running($workspace)),
            'day' => $day,
            'stopped' => array_map(fn (Timer $timer): array => $this->describe($workspace, $timer), $stopped),
            'total' => Timer::duration(array_sum(array_map(fn (Timer $timer): int => $timer->minutes($now), $stopped))),
            'booked' => Timer::duration(array_sum(array_map(fn (Timer $timer): int => $timer->isBooked() ? $timer->minutes($now) : 0, $stopped))),
            'tracked' => Timer::duration($time['tracked']),
            'overlap' => Timer::duration($time['overlap']),
        ];
    }

    /**
     * A timer as clients read it: local times with their offset, whole minutes, the booking in words.
     *
     * @return array<string, mixed>
     */
    public function describe(Workspace $workspace, Timer $timer): array
    {
        return [
            'id' => $timer->id,
            'workspace' => $timer->workspace,
            'description' => $timer->description,
            'started_at' => LocalTime::iso($timer->startedAt),
            'stopped_at' => $timer->stoppedAt instanceof CarbonImmutable ? LocalTime::iso($timer->stoppedAt) : null,
            'running' => $timer->isRunning(),
            'duration' => Timer::duration($timer->minutes(CarbonImmutable::now())),
            'project' => $timer->project,
            'task' => $timer->task,
            'billable' => $timer->billable,
            'booking' => $this->bookingOf($workspace, $timer),
            'started_by' => $timer->client,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function bookingOf(Workspace $workspace, Timer $timer): array
    {
        $why = $timer->isRunning() || $timer->isBooked() ? null : $this->bookers->for($workspace)->cannotBook($workspace, $timer);

        return match (true) {
            $timer->needsSync() => ['status' => 'booked', 'target' => 'toggl', 'entry_id' => $timer->entryId, 'sync_error' => $timer->syncError, 'retry' => 'the last change did not reach Toggl; the user sends it again in the timer screen (b)'],
            $timer->isBooked() => array_filter(['status' => 'booked', 'target' => $timer->bookingTarget, 'entry_id' => $timer->entryId], fn (mixed $value): bool => $value !== null),
            $timer->bookingFailed() => ['status' => 'failed', 'error' => (string) $timer->bookingError, 'retry' => 'the user books it again in the timer screen (b), or fix it with timer_update'],
            $timer->isRunning() => ['status' => 'running', 'note' => $workspace->booksInToggl() && ! $timer->hasTogglTask() ? 'needs a Toggl project and task to be booked when it stops' : 'booked when it stops'],
            default => ['status' => 'unbooked', 'why' => (string) $why],
        };
    }

    /**
     * Stops the running timers of every workspace that ran past its closing time: a timer that started before the
     * closing time of its day stops then, once that time passed; one left from an earlier day that started after its
     * closing time stops a minute after its start.
     *
     * @return list<array{workspace: string, id: string, description: string, outcome: string}>
     */
    public function closeOverdue(): array
    {
        $now = CarbonImmutable::now();
        $today = LocalTime::format($now, 'Y-m-d');
        $results = [];
        foreach ($this->workspaces->all() as $workspace) {
            if ($workspace->closingTime === null) {
                continue;
            }
            foreach ($this->running($workspace) as $timer) {
                $day = LocalTime::format($timer->startedAt, 'Y-m-d');
                $cutoff = CarbonImmutable::parse($day.' '.$workspace->closingTime, LocalTime::zone())->utc();
                if ($timer->startedAt->lessThan($cutoff) && ($day < $today || $now->greaterThanOrEqualTo($cutoff))) {
                    $results[] = $this->close($workspace, $timer, $cutoff, null);
                } elseif ($day < $today) {
                    $results[] = $this->close($workspace, $timer, $timer->startedAt->addMinute(), null);
                }
            }
        }

        return $results;
    }

    /**
     * Stops (and books) every running timer of one workspace now; one under a minute is discarded. With $deadline,
     * booking gives up once it passed.
     *
     * @return list<array{workspace: string, id: string, description: string, outcome: string}>
     */
    public function closeAll(Workspace $workspace, ?CarbonImmutable $deadline = null): array
    {
        return array_map(
            fn (Timer $timer): array => $this->close($workspace, $timer, CarbonImmutable::now(), $deadline),
            $this->running($workspace),
        );
    }

    /**
     * Stops every running timer of every workspace (the service ends).
     *
     * @return list<array{workspace: string, id: string, description: string, outcome: string}>
     */
    public function closeEverything(?CarbonImmutable $deadline = null): array
    {
        $results = [];
        foreach ($this->workspaces->all() as $workspace) {
            array_push($results, ...$this->closeAll($workspace, $deadline));
        }

        return $results;
    }

    /** Notes that the service ran at this minute. */
    public function heartbeat(): void
    {
        $this->db->run(
            "INSERT INTO meta (key, value) VALUES ('heartbeat', ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value",
            [$this->minute(CarbonImmutable::now())->format('Y-m-d\TH:i:s\Z')],
        );
    }

    /**
     * After a crash (no clean end): stops the timers still running at the last heartbeat, the last moment the service
     * is known to have run.
     *
     * @return list<array{workspace: string, id: string, description: string, outcome: string}>
     */
    public function recover(): array
    {
        $beat = $this->db->value("SELECT value FROM meta WHERE key = 'heartbeat'");
        $results = [];
        foreach ($this->workspaces->all() as $workspace) {
            foreach ($this->running($workspace) as $timer) {
                $at = is_string($beat) ? CarbonImmutable::parse($beat)->utc() : $timer->startedAt;
                $results[] = $this->close($workspace, $timer, $at->greaterThan($timer->startedAt) ? $at : $timer->startedAt, null);
            }
        }

        return $results;
    }

    /**
     * @return array{workspace: string, id: string, description: string, outcome: string}
     */
    private function close(Workspace $workspace, Timer $timer, CarbonImmutable $at, ?CarbonImmutable $deadline): array
    {
        $result = ['workspace' => $workspace->slug, 'id' => $timer->id, 'description' => $timer->description];
        try {
            $closed = $this->stop($workspace, $timer->id, $at, $deadline)['timer'];
        } catch (TimerProblem) {
            $this->timers->delete($workspace->slug, $timer->id);

            return [...$result, 'outcome' => 'discarded (ran less than a minute)'];
        }
        $outcome = 'stopped at '.LocalTime::format($closed->stoppedAt ?? $at, 'H:i').' after '.Timer::duration($closed->minutes($at)).match (true) {
            $closed->isBooked() => ', booked',
            $closed->bookingFailed() => ', booking failed: '.$closed->bookingError,
            default => ', not booked',
        };

        return [...$result, 'outcome' => $outcome];
    }

    private function bookIfPossible(Workspace $workspace, Timer $timer, ?CarbonImmutable $deadline): Timer
    {
        $booker = $this->bookers->for($workspace);
        if ($booker->cannotBook($workspace, $timer) !== null) {
            return $timer;
        }
        try {
            $booked = $booker->book($workspace, $timer, $deadline);
        } catch (Throwable $throwable) {
            $booked = $timer->with(['bookingStatus' => Timer::FAILED, 'bookingError' => $throwable->getMessage()]);
        }
        $this->timers->save($booked);

        return $booked;
    }

    /**
     * @return array{0: array{id: int|null, name: string|null}|null, 1: array{id: int|null, name: string|null}|null, 2: list<string>}
     */
    private function resolve(Workspace $workspace, mixed $projectRef, mixed $taskRef): array
    {
        $project = self::ref($projectRef);
        $task = self::ref($taskRef);
        if ($project === null && $task === null) {
            return [null, null, []];
        }
        if (! $workspace->booksInToggl()) {
            throw new TimerProblem("Workspace {$workspace->slug} books locally: its timers have no project or task (those come only from Toggl).");
        }
        throw_if($project === null, TimerProblem::class, 'A task needs its Toggl project: give the project too.');

        return $this->resolver->resolve($workspace, $project, $task);
    }

    /**
     * A project or task as given: a name, an id, or {id, name}.
     *
     * @return array{id: int|null, name: string|null}|null
     */
    public static function ref(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
            return ['id' => (int) $value, 'name' => null];
        }
        if (is_string($value)) {
            return ['id' => null, 'name' => trim($value)];
        }
        if (is_array($value)) {
            $id = $value['id'] ?? null;
            $name = $value['name'] ?? null;

            return [
                'id' => is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : null,
                'name' => is_string($name) && trim($name) !== '' ? trim($name) : null,
            ];
        }

        throw new TimerProblem('Give a project or task as a name, an id, or both.');
    }

    private function description(mixed $value): string
    {
        $description = is_string($value) ? trim($value) : '';
        throw_if(mb_strlen($description) < 3 || mb_strlen($description) > 200, TimerProblem::class, 'A description is one line of 3 to 200 characters.');
        throw_if(preg_match(self::CHAT_TEXT, $description) === 1, TimerProblem::class, 'The description looks like chat text (markdown, quotes, newlines or notes to the user). Give one plain line, such as "Lankhorst - LAN-1200 - Stock sync fixed".');

        return $description;
    }

    /**
     * A time the AI or the user gave: `HH:MM` today, or a date and time; local unless it says its zone. Whole minutes,
     * never in the future.
     */
    private function time(mixed $value, string $what): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonImmutable) {
            return $this->minute($value);
        }
        $text = is_scalar($value) ? trim((string) $value) : '';
        $now = CarbonImmutable::now();
        $notATime = new TimerProblem("The {$what} '{$text}' is not a time. Give HH:MM (today) or a date and time.");

        if (preg_match('/^(\d{1,2}):(\d{2})$/', $text, $match) === 1) {
            throw_if((int) $match[1] > 23 || (int) $match[2] > 59, $notATime);
            $time = $now->setTimezone(LocalTime::zone())->setTime((int) $match[1], (int) $match[2]);
        } else {
            try {
                $time = CarbonImmutable::parse($text, LocalTime::zone());
            } catch (Throwable) {
                throw $notATime;
            }
        }
        $time = $this->minute($time);
        if ($time->greaterThan($now)) {
            throw new TimerProblem("The {$what} ".LocalTime::format($time, 'H:i').' is in the future.');
        }

        return $time;
    }

    private function minute(CarbonImmutable $time): CarbonImmutable
    {
        return $time->utc()->startOfMinute();
    }

    private function billable(mixed $value): ?bool
    {
        return $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} the local day as UTC moments
     */
    private function dayRange(string $day): array
    {
        throw_if(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]), TimerProblem::class, 'Give the date as YYYY-MM-DD.');
        $start = CarbonImmutable::parse($day, LocalTime::zone())->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }
}

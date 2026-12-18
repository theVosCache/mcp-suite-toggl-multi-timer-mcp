<?php

declare(strict_types=1);

use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Timers\TimerProblem;
use Carbon\CarbonImmutable;
use TheVosCache\McpSuite\Common\Time\LocalTime;

beforeEach(function (): void {
    LocalTime::use('Europe/Amsterdam');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:30:20', 'Europe/Amsterdam'));
    $this->keeper = keeper($this->home);
    $this->ws = $this->keeper->workspaces->add(['slug' => 'epartment', 'booking' => 'toggl']);
    $this->local = $this->keeper->workspaces->add(['slug' => 'private', 'booking' => 'local']);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    LocalTime::reset();
});

it('starts a timer now, in whole minutes, with a readable id', function (): void {
    $started = $this->keeper->start($this->ws, ['description' => 'Stock sync fixed'], 'claude-code');

    expect($started['timer']->id)->toMatch('/^tm-[23456789abcdefghjkmnpqrstuvwxyz]{6}$/')
        ->and(LocalTime::format($started['timer']->startedAt, 'H:i:s'))->toBe('10:30:00')
        ->and($started['timer']->isRunning())->toBeTrue()
        ->and($started['timer']->client)->toBe('claude-code')
        ->and($started['timer']->workspace)->toBe('epartment');
});

it('starts a timer at an earlier time, never in the future', function (): void {
    $earlier = $this->keeper->start($this->ws, ['description' => 'Earlier work', 'start' => '09:15'], 'you');

    expect(LocalTime::format($earlier['timer']->startedAt, 'H:i'))->toBe('09:15')
        ->and(fn () => $this->keeper->start($this->ws, ['description' => 'Later work', 'start' => '11:00'], 'you'))
        ->toThrow(TimerProblem::class, 'is in the future');
});

it('runs timers side by side, also across workspaces', function (): void {
    $a = $this->keeper->start($this->ws, ['description' => 'First thing'], 'you')['timer'];
    $b = $this->keeper->start($this->ws, ['description' => 'Second thing'], 'you')['timer'];
    $c = $this->keeper->start($this->local, ['description' => 'Private thing'], 'you')['timer'];

    expect(array_map(fn (Timer $t) => $t->id, $this->keeper->running($this->ws)))->toEqualCanonicalizing([$a->id, $b->id])
        ->and(array_map(fn (Timer $t) => $t->id, $this->keeper->running($this->local)))->toBe([$c->id]);
});

it('checks the description', function (mixed $description): void {
    $this->keeper->start($this->ws, ['description' => $description], 'you');
})->with([
    'too short' => ['ab'],
    'too long' => [str_repeat('x', 201)],
    'markdown' => ['**Done** the sync'],
    'a newline' => ["one\ntwo"],
    'a note to the user' => ['Sync fixed (if not booked please book)'],
])->throws(TimerProblem::class);

it('stops a timer and books it at once in a local workspace', function (): void {
    $timer = $this->keeper->start($this->local, ['description' => 'Private thing', 'start' => '09:00'], 'you')['timer'];

    $stopped = $this->keeper->stop($this->local, $timer->id);

    expect(LocalTime::format($stopped['timer']->stoppedAt, 'H:i'))->toBe('10:30')
        ->and($stopped['timer']->minutes(CarbonImmutable::now()))->toBe(90)
        ->and($stopped['timer']->isBooked())->toBeTrue()
        ->and($stopped['timer']->bookingTarget)->toBe('local');
});

it('leaves a stopped Toggl timer unbooked with the reason when it cannot be booked', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Toggl thing', 'start' => '09:00'], 'you')['timer'];

    $stopped = $this->keeper->stop($this->ws, $timer->id)['timer'];

    expect($stopped->isBooked())->toBeFalse()
        ->and($this->keeper->bookingOf($this->ws, $stopped))->toMatchArray(['status' => 'unbooked']);
});

it('stops at a given end, refuses an end before the start and a timer under a minute', function (): void {
    $timer = $this->keeper->start($this->local, ['description' => 'Short thing', 'start' => '10:30'], 'you')['timer'];

    expect(fn () => $this->keeper->stop($this->local, $timer->id))->toThrow(TimerProblem::class, 'ran less than a minute')
        ->and(fn () => $this->keeper->stop($this->local, $timer->id, '10:00'))->toThrow(TimerProblem::class, 'before')
        ->and($this->keeper->running($this->local))->toHaveCount(1);
});

it('warns about a timer that ran over 12 hours', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 23:00', 'Europe/Amsterdam'));
    $timer = $this->keeper->start($this->local, ['description' => 'Long thing', 'start' => '2026-12-16 08:00'], 'you')['timer'];

    expect($this->keeper->stop($this->local, $timer->id)['warnings'][0])->toContain('It ran 15h 00m');
});

it('says which timers ran at the same time, in the same workspace only', function (): void {
    $a = $this->keeper->start($this->local, ['description' => 'First thing', 'start' => '09:00'], 'you')['timer'];
    $b = $this->keeper->start($this->local, ['description' => 'Second thing', 'start' => '09:30'], 'you')['timer'];
    $this->keeper->start($this->ws, ['description' => 'Other workspace', 'start' => '09:30'], 'you');

    expect($this->keeper->stop($this->local, $a->id)['overlapped'])->toBe([$b->id]);
});

it('logs time without running a timer', function (): void {
    $logged = $this->keeper->log($this->local, ['description' => 'Meeting', 'start' => '08:00', 'end' => '09:00'], 'you');

    expect($logged['timer']->isRunning())->toBeFalse()
        ->and($logged['timer']->minutes(CarbonImmutable::now()))->toBe(60)
        ->and($logged['timer']->isBooked())->toBeTrue()
        ->and(fn () => $this->keeper->log($this->local, ['description' => 'Meeting', 'start' => '09:00'], 'you'))->toThrow(TimerProblem::class, 'end');
});

it('updates a timer; the end only of a stopped one', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Some thing', 'start' => '09:00'], 'you')['timer'];

    $updated = $this->keeper->update($this->ws, $timer->id, ['description' => 'Better words', 'start' => '08:45'])['timer'];

    expect($updated->description)->toBe('Better words')
        ->and(LocalTime::format($updated->startedAt, 'H:i'))->toBe('08:45')
        ->and(fn () => $this->keeper->update($this->ws, $timer->id, ['end' => '10:00']))->toThrow(TimerProblem::class, 'still runs')
        ->and(fn () => $this->keeper->update($this->ws, $timer->id, []))->toThrow(TimerProblem::class, 'Nothing to change');
});

it('changes and discards a booked local timer', function (): void {
    $timer = $this->keeper->log($this->local, ['description' => 'Meeting', 'start' => '08:00', 'end' => '09:00'], 'you')['timer'];

    $changed = $this->keeper->update($this->local, $timer->id, ['end' => '09:30'])['timer'];
    $this->keeper->discard($this->local, $timer->id);

    expect($changed->isBooked())->toBeTrue()
        ->and($changed->minutes(CarbonImmutable::now()))->toBe(90)
        ->and(fn () => $this->keeper->find($this->local, $timer->id))->toThrow(TimerProblem::class, "There is no timer {$timer->id}");
});

it('refuses a project or task in a local workspace', function (): void {
    $this->keeper->start($this->local, ['description' => 'Private thing', 'project' => 'Lankhorst'], 'you');
})->throws(TimerProblem::class, 'books locally');

it('never finds a timer of another workspace', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Toggl thing'], 'you')['timer'];

    foreach (['find' => fn () => $this->keeper->find($this->local, $timer->id),
        'stop' => fn () => $this->keeper->stop($this->local, $timer->id),
        'update' => fn () => $this->keeper->update($this->local, $timer->id, ['description' => 'Other words']),
        'discard' => fn () => $this->keeper->discard($this->local, $timer->id)] as $what => $call) {
        expect($call)->toThrow(TimerProblem::class, "There is no timer {$timer->id}");
    }
});

it('lists the running timers and one day, with totals and tracked time', function (): void {
    $this->keeper->log($this->local, ['description' => 'Morning one', 'start' => '08:00', 'end' => '09:00'], 'you');
    $this->keeper->log($this->local, ['description' => 'Morning two', 'start' => '08:30', 'end' => '09:30'], 'you');
    $this->keeper->start($this->local, ['description' => 'Now running', 'start' => '10:00'], 'you');
    $this->keeper->log($this->ws, ['description' => 'Other workspace', 'start' => '08:00', 'end' => '09:00'], 'you');

    $list = $this->keeper->list($this->local, null);

    expect($list['day'])->toBe('2026-12-16')
        ->and($list['running'])->toHaveCount(1)
        ->and($list['stopped'])->toHaveCount(2)
        ->and($list['total'])->toBe('2h 00m')
        ->and($list['booked'])->toBe('2h 00m')
        ->and($list['tracked'])->toBe('2h 00m')
        ->and($list['overlap'])->toBe('30m');
});

it('stops the timers that run at each workspace\'s own closing time', function (): void {
    $this->keeper->workspaces->update('private', ['closing_time' => '17:00']);
    $this->keeper->workspaces->update('epartment', ['closing_time' => '18:00']);
    $ws = $this->keeper->workspaces->get('epartment');
    $local = $this->keeper->workspaces->get('private');
    $this->keeper->start($local, ['description' => 'Private thing', 'start' => '09:00'], 'you');
    $this->keeper->start($ws, ['description' => 'Toggl thing', 'start' => '09:00'], 'you');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 17:00:30', 'Europe/Amsterdam'));
    $first = $this->keeper->closeOverdue();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 18:00:30', 'Europe/Amsterdam'));
    $second = $this->keeper->closeOverdue();

    expect(array_column($first, 'workspace'))->toBe(['private'])
        ->and($first[0]['outcome'])->toContain('stopped at 17:00')
        ->and(array_column($second, 'workspace'))->toBe(['epartment'])
        ->and($this->keeper->running($ws))->toBe([]);
});

it('runs on past an empty closing time', function (): void {
    $this->keeper->workspaces->update('private', ['closing_time' => '']);
    $this->keeper->start($this->keeper->workspaces->get('private'), ['description' => 'Late thing', 'start' => '09:00'], 'you');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 23:30', 'Europe/Amsterdam'));

    expect($this->keeper->closeOverdue())->toBe([]);
});

it('stops a timer left from yesterday at yesterday\'s closing time', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 15:00', 'Europe/Amsterdam'));
    $this->keeper->start($this->local, ['description' => 'Yesterday thing', 'start' => '14:00'], 'you');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 08:00', 'Europe/Amsterdam'));

    $closed = $this->keeper->closeOverdue();

    expect($closed[0]['outcome'])->toContain('stopped at 17:00');
});

it('closes every running timer of one workspace, discarding one under a minute', function (): void {
    $this->keeper->start($this->local, ['description' => 'Long enough', 'start' => '09:00'], 'you');
    $this->keeper->start($this->local, ['description' => 'Just started'], 'you');
    $this->keeper->start($this->ws, ['description' => 'Other workspace', 'start' => '09:00'], 'you');

    $closed = $this->keeper->closeAll($this->local);

    expect($closed)->toHaveCount(2)
        ->and(implode(' ', array_column($closed, 'outcome')))->toContain('booked')->toContain('discarded')
        ->and($this->keeper->running($this->local))->toBe([])
        ->and($this->keeper->running($this->ws))->toHaveCount(1);
});

it('stops the timers left running by a crash at the last heartbeat', function (): void {
    $timer = $this->keeper->start($this->local, ['description' => 'Before the crash', 'start' => '09:00'], 'you')['timer'];
    $this->keeper->heartbeat();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 14:00', 'Europe/Amsterdam'));

    $recovered = $this->keeper->recover();

    expect($recovered)->toHaveCount(1)
        ->and(LocalTime::format($this->keeper->find($this->local, $timer->id)->stoppedAt, 'H:i'))->toBe('10:30');
});

it('books a day: what can be booked, and says what was skipped', function (): void {
    $this->keeper->log($this->ws, ['description' => 'Toggl thing', 'start' => '08:00', 'end' => '09:00'], 'you');

    $day = $this->keeper->bookDay($this->ws, '2026-12-16');

    expect($day['booked'])->toBe([])
        ->and($day['skipped'])->toHaveCount(1);
});

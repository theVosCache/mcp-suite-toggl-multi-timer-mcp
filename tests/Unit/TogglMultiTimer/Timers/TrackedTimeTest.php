<?php

declare(strict_types=1);

use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Timers\TrackedTime;
use Carbon\CarbonImmutable;
use TheVosCache\McpSuite\Common\Time\LocalTime;

beforeEach(fn () => LocalTime::use('Europe/Amsterdam'));
afterEach(fn () => LocalTime::reset());

function spanTimer(string $start, ?string $end): Timer
{
    return new Timer(
        id: 'tm-'.substr(md5($start.$end), 0, 6),
        workspace: 'private',
        description: 'Some work',
        startedAt: CarbonImmutable::parse($start, 'Europe/Amsterdam')->utc(),
        stoppedAt: $end === null ? null : CarbonImmutable::parse($end, 'Europe/Amsterdam')->utc(),
    );
}

it('counts nothing without timers', function (): void {
    expect(TrackedTime::forDay([], '2026-12-16', CarbonImmutable::now()))->toBe(['tracked' => 0, 'logged' => 0, 'overlap' => 0]);
});

it('counts timers side by side once, and the overlap', function (): void {
    $timers = [spanTimer('2026-12-16 09:00', '2026-12-16 10:00'), spanTimer('2026-12-16 09:30', '2026-12-16 11:00')];

    expect(TrackedTime::forDay($timers, '2026-12-16', CarbonImmutable::now()))->toBe(['tracked' => 120, 'logged' => 150, 'overlap' => 30]);
});

it('counts a timer inside another once', function (): void {
    $timers = [spanTimer('2026-12-16 09:00', '2026-12-16 12:00'), spanTimer('2026-12-16 10:00', '2026-12-16 11:00')];

    expect(TrackedTime::forDay($timers, '2026-12-16', CarbonImmutable::now())['tracked'])->toBe(180);
});

it('sees no overlap in timers that touch', function (): void {
    $timers = [spanTimer('2026-12-16 10:00', '2026-12-16 11:00'), spanTimer('2026-12-16 11:00', '2026-12-16 12:00')];

    expect(TrackedTime::forDay($timers, '2026-12-16', CarbonImmutable::now()))->toBe(['tracked' => 120, 'logged' => 120, 'overlap' => 0]);
});

it('splits a timer across midnight over both days', function (): void {
    $timers = [spanTimer('2026-12-16 23:00', '2026-12-17 01:30')];

    expect(TrackedTime::forDay($timers, '2026-12-16', CarbonImmutable::now())['tracked'])->toBe(60)
        ->and(TrackedTime::forDay($timers, '2026-12-17', CarbonImmutable::now())['tracked'])->toBe(90);
});

it('counts a running timer up to now, and on a past day up to midnight', function (): void {
    $now = CarbonImmutable::parse('2026-12-17 10:00', 'Europe/Amsterdam');
    $timers = [spanTimer('2026-12-16 22:00', null)];

    expect(TrackedTime::forDay($timers, '2026-12-16', $now)['tracked'])->toBe(120)
        ->and(TrackedTime::forDay($timers, '2026-12-17', $now)['tracked'])->toBe(600);
});

it('knows the DST days are 23 and 25 hours long', function (): void {
    $march = [spanTimer('2026-03-29 00:00', '2026-03-30 00:00')];
    $october = [spanTimer('2026-10-25 00:00', '2026-10-26 00:00')];

    expect(TrackedTime::forDay($march, '2026-03-29', CarbonImmutable::now())['tracked'])->toBe(23 * 60)
        ->and(TrackedTime::forDay($october, '2026-10-25', CarbonImmutable::now())['tracked'])->toBe(25 * 60);
});

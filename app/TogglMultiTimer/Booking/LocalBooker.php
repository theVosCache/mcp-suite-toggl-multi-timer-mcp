<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Booking;

use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Workspaces\Workspace;
use Carbon\CarbonImmutable;

/**
 * Booking without Toggl (decision 6): a stopped timer is booked here at once, without a project or task. A booked
 * local timer may change and be discarded (decision 16): nothing outside holds a copy.
 */
final class LocalBooker implements Booker
{
    public function cannotBook(Workspace $workspace, Timer $timer): ?string
    {
        return null;
    }

    public function book(Workspace $workspace, Timer $timer, ?CarbonImmutable $deadline = null): Timer
    {
        return $timer->with([
            'bookingStatus' => Timer::BOOKED,
            'bookingTarget' => Workspace::LOCAL,
            'bookingError' => null,
            'bookedAt' => CarbonImmutable::now()->utc(),
        ]);
    }

    public function sync(Workspace $workspace, Timer $timer): Timer
    {
        return $timer;
    }

    public function mayDiscardBooked(): bool
    {
        return true;
    }
}

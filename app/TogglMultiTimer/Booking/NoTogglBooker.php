<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Booking;

use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Workspaces\Workspace;
use Carbon\CarbonImmutable;

/**
 * A Toggl workspace without a way to reach Toggl (tests, or a tool built without one): its timers stay unbooked.
 */
final class NoTogglBooker implements Booker
{
    public function cannotBook(Workspace $workspace, Timer $timer): string
    {
        return 'Toggl cannot be reached from here.';
    }

    public function book(Workspace $workspace, Timer $timer, ?CarbonImmutable $deadline = null): Timer
    {
        return $timer;
    }

    public function sync(Workspace $workspace, Timer $timer): Timer
    {
        return $timer;
    }

    public function mayDiscardBooked(): bool
    {
        return false;
    }
}

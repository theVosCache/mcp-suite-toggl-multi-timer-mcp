<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Booking;

use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Workspaces\Workspace;
use Carbon\CarbonImmutable;

/**
 * Where a workspace's stopped timers are booked: in Toggl, or here (local). The timer keeper calls it; it never
 * throws for a booking that failed: the timer comes back with the failure on it.
 */
interface Booker
{
    /**
     * Why this timer cannot be booked now (no project or task, no token), or null when it can.
     */
    public function cannotBook(Workspace $workspace, Timer $timer): ?string;

    /**
     * Books a stopped timer; with $deadline, gives up (leaves it unbooked) once that moment passed.
     */
    public function book(Workspace $workspace, Timer $timer, ?CarbonImmutable $deadline = null): Timer;

    /**
     * Sends a change of a booked timer to where it was booked; a refused change comes back as the timer's sync error.
     */
    public function sync(Workspace $workspace, Timer $timer): Timer;

    /** Whether a booked timer may still be discarded (nothing outside holds a copy). */
    public function mayDiscardBooked(): bool;
}

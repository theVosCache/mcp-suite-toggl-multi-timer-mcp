<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Booking;

use App\TogglMultiTimer\Workspaces\Workspace;

/**
 * Picks the booker of a workspace from its settings.
 */
final readonly class Bookers
{
    public function __construct(private ?Booker $toggl = null) {}

    public function for(Workspace $workspace): Booker
    {
        return $workspace->booksInToggl() ? ($this->toggl ?? new NoTogglBooker) : new LocalBooker;
    }
}

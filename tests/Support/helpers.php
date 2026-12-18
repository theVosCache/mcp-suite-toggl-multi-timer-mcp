<?php

declare(strict_types=1);

use App\TogglMultiTimer\Booking\Bookers;
use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Server\Database\Schema;
use App\TogglMultiTimer\Timers\TimerKeeper;
use App\TogglMultiTimer\Workspaces\Workspaces;
use TheVosCache\McpSuite\Service\Server\ServiceError;

/**
 * The error a service call answered with, as its array (code, message, extra fields); [] when it succeeded.
 *
 * @return array<string, mixed>
 */
function errorOf(callable $call): array
{
    try {
        $call();
    } catch (ServiceError $error) {
        return $error->toArray();
    }

    return [];
}

/**
 * A timer keeper on a fresh database in the test's home, with its workspaces.
 */
function keeper(string $home): TimerKeeper
{
    $db = Database::open($home.'/togglmultitimer.sqlite');
    Schema::migrate($db);

    return new TimerKeeper($db, new Workspaces($db), new Bookers);
}

/** The test home's database, migrated. */
function db(string $home): Database
{
    $db = Database::open($home.'/togglmultitimer.sqlite');
    Schema::migrate($db);

    return $db;
}

/** How many timers run in the test home's database, over every workspace. */
function runningIn(string $home): int
{
    return (int) Database::open($home.'/togglmultitimer.sqlite')->value('SELECT COUNT(*) FROM timers WHERE stopped_at IS NULL');
}

/** How many timers are booked in the test home's database, over every workspace. */
function bookedIn(string $home): int
{
    return (int) Database::open($home.'/togglmultitimer.sqlite')->value("SELECT COUNT(*) FROM timers WHERE booking_status = 'booked'");
}

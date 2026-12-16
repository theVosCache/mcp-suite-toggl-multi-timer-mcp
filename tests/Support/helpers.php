<?php

declare(strict_types=1);

use App\Booking\Bookers;
use App\Database\Database;
use App\Database\Schema;
use App\Timers\TimerKeeper;
use App\Workspaces\Workspaces;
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

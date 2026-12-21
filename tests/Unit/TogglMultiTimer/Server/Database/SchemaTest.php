<?php

declare(strict_types=1);

use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Server\Database\Schema;

it('runs every step on an empty database, privately', function (): void {
    $db = Database::open($this->home.'/togglmultitimer.sqlite');

    $ran = Schema::migrate($db);

    clearstatcache();
    expect($ran)->toBe(Schema::latest())
        ->and($db->step())->toBe(Schema::latest())
        ->and(fileperms($this->home.'/togglmultitimer.sqlite') & 0777)->toBe(0600)
        ->and($db->tables())->toContain('workspaces');
});

it('runs nothing a second time', function (): void {
    $db = Database::open($this->home.'/togglmultitimer.sqlite');
    Schema::migrate($db);

    expect(Schema::migrate(Database::open($this->home.'/togglmultitimer.sqlite')))->toBe(0);
});

it('runs only the steps after the one a database reached', function (): void {
    $db = Database::open($this->home.'/togglmultitimer.sqlite');
    Schema::migrate($db, upTo: 1);

    expect($db->step())->toBe(1)
        ->and(Schema::migrate($db))->toBe(Schema::latest() - 1)
        ->and($db->step())->toBe(Schema::latest());
});

it('has foreign keys on and writes ahead', function (): void {
    $db = Database::open($this->home.'/togglmultitimer.sqlite');

    expect($db->value('PRAGMA foreign_keys'))->toBe(1)
        ->and($db->value('PRAGMA journal_mode'))->toBe('wal');
});

it('numbers the workspaces of an older database in the order they were added', function (): void {
    $db = Database::open($this->home.'/togglmultitimer.sqlite');
    Schema::migrate($db, upTo: 3);
    foreach ([['zeta', '2026-12-16T08:00:00Z'], ['alpha', '2026-12-16T09:00:00Z'], ['gone', '2026-12-16T07:00:00Z']] as [$slug, $at]) {
        $db->run('INSERT INTO workspaces (slug, name, booking, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [$slug, $slug, 'local', $at, $at]);
    }

    Schema::migrate($db);

    expect(array_column($db->rows('SELECT slug FROM workspaces ORDER BY position'), 'slug'))->toBe(['gone', 'zeta', 'alpha']);
});

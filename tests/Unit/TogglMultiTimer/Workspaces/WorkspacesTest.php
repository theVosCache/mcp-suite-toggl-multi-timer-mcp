<?php

declare(strict_types=1);

use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Server\Database\Schema;
use App\TogglMultiTimer\Workspaces\WorkspaceProblem;
use App\TogglMultiTimer\Workspaces\Workspaces;

function workspaces(string $home): Workspaces
{
    $db = Database::open($home.'/togglmultitimer.sqlite');
    Schema::migrate($db);

    return new Workspaces($db);
}

it('adds a workspace with the default closing time', function (): void {
    $workspaces = workspaces($this->home);

    $workspace = $workspaces->add(['slug' => 'epartment', 'name' => 'Epartment', 'booking' => 'toggl']);

    expect($workspace->slug)->toBe('epartment')
        ->and($workspace->name)->toBe('Epartment')
        ->and($workspace->booking)->toBe('toggl')
        ->and($workspace->closingTime)->toBe('17:00')
        ->and($workspace->togglWorkspaceId)->toBeNull()
        ->and(array_map(fn ($w) => $w->slug, $workspaces->all()))->toBe(['epartment']);
});

it('checks every setting', function (array $input, string $message): void {
    expect(fn () => workspaces($this->home)->add($input))->toThrow(WorkspaceProblem::class, $message);
})->with([
    'a bad slug' => [['slug' => 'Bad Slug', 'booking' => 'local'], "'Bad Slug' cannot be a workspace slug"],
    'a one-letter slug' => [['slug' => 'a', 'booking' => 'local'], "'a' cannot be a workspace slug"],
    'an unknown booking' => [['slug' => 'x1', 'booking' => 'paper'], 'booking is toggl or local'],
    'a bad closing time' => [['slug' => 'x1', 'booking' => 'local', 'closing_time' => '25:00'], "'25:00' is not a time"],
    'a bad Toggl workspace' => [['slug' => 'x1', 'booking' => 'toggl', 'toggl_workspace_id' => 'abc'], 'toggl_workspace_id is a number'],
    'a Toggl workspace for local booking' => [['slug' => 'x1', 'booking' => 'local', 'toggl_workspace_id' => 5], 'only for a toggl workspace'],
]);

it('refuses a slug that exists', function (): void {
    $workspaces = workspaces($this->home);
    $workspaces->add(['slug' => 'private', 'booking' => 'local']);

    $workspaces->add(['slug' => 'private', 'booking' => 'local']);
})->throws(WorkspaceProblem::class, 'There already is a workspace private.');

it('turns the closing time off with an empty value', function (): void {
    $workspace = workspaces($this->home)->add(['slug' => 'private', 'booking' => 'local', 'closing_time' => '']);

    expect($workspace->closingTime)->toBeNull();
});

it('updates only what is given', function (): void {
    $workspaces = workspaces($this->home);
    $workspaces->add(['slug' => 'epartment', 'name' => 'Epartment', 'booking' => 'toggl', 'toggl_workspace_id' => 12]);

    $workspace = $workspaces->update('epartment', ['closing_time' => '18:30']);

    expect($workspace->closingTime)->toBe('18:30')
        ->and($workspace->name)->toBe('Epartment')
        ->and($workspace->togglWorkspaceId)->toBe(12);
});

it('drops the Toggl workspace when the booking becomes local', function (): void {
    $workspaces = workspaces($this->home);
    $workspaces->add(['slug' => 'epartment', 'booking' => 'toggl', 'toggl_workspace_id' => 12]);

    expect($workspaces->update('epartment', ['booking' => 'local'])->togglWorkspaceId)->toBeNull();
});

it('marks a removed workspace and keeps its row; adding the slug again brings it back', function (): void {
    $workspaces = workspaces($this->home);
    $workspaces->add(['slug' => 'private', 'name' => 'Private', 'booking' => 'local']);

    $workspaces->remove('private');

    expect($workspaces->all())->toBe([])
        ->and($workspaces->find('private'))->toBeNull()
        ->and(fn () => $workspaces->get('private'))->toThrow(WorkspaceProblem::class, 'There is no workspace private.')
        ->and($workspaces->add(['slug' => 'private', 'name' => 'Again', 'booking' => 'local'])->name)->toBe('Again');
});

it('keeps the workspaces in the order they were added, new ones last', function (): void {
    $workspaces = workspaces($this->home);
    foreach (['zeta', 'alpha', 'mid'] as $slug) {
        $workspaces->add(['slug' => $slug, 'booking' => 'local']);
    }

    expect(array_map(fn ($w) => $w->slug, $workspaces->all()))->toBe(['zeta', 'alpha', 'mid']);
});

it('moves a workspace up and down past its neighbour, and not past the ends', function (): void {
    $workspaces = workspaces($this->home);
    foreach (['one', 'two', 'three'] as $slug) {
        $workspaces->add(['slug' => $slug, 'booking' => 'local']);
    }

    $workspaces->move('three', 'up');
    expect(array_map(fn ($w) => $w->slug, $workspaces->all()))->toBe(['one', 'three', 'two']);

    $workspaces->move('one', 'down');
    expect(array_map(fn ($w) => $w->slug, $workspaces->all()))->toBe(['three', 'one', 'two']);

    $workspaces->move('three', 'up');
    $workspaces->move('two', 'down');
    expect(array_map(fn ($w) => $w->slug, $workspaces->all()))->toBe(['three', 'one', 'two']);
});

it('skips removed workspaces when it moves, and puts a workspace added again last', function (): void {
    $workspaces = workspaces($this->home);
    foreach (['one', 'two', 'three'] as $slug) {
        $workspaces->add(['slug' => $slug, 'booking' => 'local']);
    }
    $workspaces->remove('two');

    $workspaces->move('three', 'up');
    expect(array_map(fn ($w) => $w->slug, $workspaces->all()))->toBe(['three', 'one']);

    $workspaces->add(['slug' => 'two', 'booking' => 'local']);
    expect(array_map(fn ($w) => $w->slug, $workspaces->all()))->toBe(['three', 'one', 'two']);
});

it('refuses a direction that is not up or down, and a workspace it does not know', function (): void {
    $workspaces = workspaces($this->home);
    $workspaces->add(['slug' => 'one', 'booking' => 'local']);

    expect(fn () => $workspaces->move('one', 'left'))->toThrow(WorkspaceProblem::class, 'up or down')
        ->and(fn () => $workspaces->move('nope', 'up'))->toThrow(WorkspaceProblem::class);
});

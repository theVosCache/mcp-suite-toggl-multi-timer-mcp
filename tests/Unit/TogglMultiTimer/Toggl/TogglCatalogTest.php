<?php

declare(strict_types=1);

use App\TogglMultiTimer\Timers\TimerProblem;
use App\TogglMultiTimer\Toggl\TogglCatalog;
use Tests\Support\FakeTogglClient;

beforeEach(function (): void {
    $this->keeper = keeper($this->home);
    $this->ws = $this->keeper->workspaces->add(['slug' => 'epartment', 'booking' => 'toggl']);
    $this->other = $this->keeper->workspaces->add(['slug' => 'conneqt', 'booking' => 'toggl']);
    $this->toggl = new FakeTogglClient;
    $this->toggl->projects = [
        ['id' => 1, 'name' => 'Lankhorst / Support', 'active' => true, 'billable' => true],
        ['id' => 2, 'name' => 'Lankhorst / Development', 'active' => true, 'billable' => true],
        ['id' => 3, 'name' => 'Internal', 'active' => true, 'billable' => false],
    ];
    $this->toggl->tasks = [1 => [['id' => 11, 'name' => 'LAN-1200'], ['id' => 12, 'name' => 'LAN-1300']]];
    $this->catalog = fn ($ws = null, $client = null) => new TogglCatalog(db($this->home), $ws ?? $this->ws, $client ?? $this->toggl);
});

it('fetches once without a cache, then answers from the cache', function (): void {
    ($this->catalog)()->project(1, null);
    ($this->catalog)()->project(null, 'Internal');
    ($this->catalog)()->search('lank');

    expect($this->toggl->count('projects'))->toBe(1);
});

it('fetches exactly once for a project that is not cached', function (): void {
    ($this->catalog)()->project(1, null);
    $this->toggl->projects[] = ['id' => 4, 'name' => 'New one', 'active' => true, 'billable' => null];

    expect(($this->catalog)()->project(4, null)['name'])->toBe('New one')
        ->and($this->toggl->count('projects'))->toBe(2)
        ->and(fn () => ($this->catalog)()->project(5, null))->toThrow(TimerProblem::class, 'No active Toggl project has id 5')
        ->and($this->toggl->count('projects'))->toBe(3);
});

it('resolves names and ids, and refuses what does not fit with the candidates', function (): void {
    $catalog = ($this->catalog)();

    expect($catalog->project(null, 'Support')['id'])->toBe(1)
        ->and($catalog->project(1, 'Lankhorst / Support')['id'])->toBe(1)
        ->and(fn () => $catalog->project(1, 'Internal'))->toThrow(TimerProblem::class, "is 'Lankhorst / Support', not 'Internal'")
        ->and(fn () => $catalog->project(null, 'Lankhorst'))->toThrow(TimerProblem::class, 'matches several Toggl projects')
        ->and($catalog->task($catalog->project(1, null), null, 'LAN-1200')['id'])->toBe(11)
        ->and(fn () => $catalog->task($catalog->project(1, null), 99, null))->toThrow(TimerProblem::class, 'no active task with id 99');
});

it('fetches a project\'s tasks once', function (): void {
    $catalog = ($this->catalog)();
    $project = $catalog->project(1, null);
    $catalog->task($project, 11, null);
    ($this->catalog)()->task($project, 12, null);

    expect($this->toggl->count('tasks'))->toBe(1);
});

it('refreshes only what is cached: renamed projects updated, closed ones dropped, new ones not added', function (): void {
    $catalog = ($this->catalog)();
    $catalog->task($catalog->project(1, null), 11, null);
    $this->toggl->projects = [
        ['id' => 1, 'name' => 'Lankhorst / Support desk', 'active' => true, 'billable' => true],
        ['id' => 2, 'name' => 'Lankhorst / Development', 'active' => false, 'billable' => true],
        ['id' => 3, 'name' => 'Internal', 'active' => true, 'billable' => false],
        ['id' => 9, 'name' => 'Brand new', 'active' => true, 'billable' => null],
    ];

    $result = ($this->catalog)()->refresh();
    $names = array_column(($this->catalog)()->search(null)['projects'], 'name');

    expect($result)->toBe(['projects' => 2, 'dropped' => 1, 'task_lists' => 1])
        ->and($names)->toBe(['Internal', 'Lankhorst / Support desk']);
});

it('keeps each workspace\'s cache apart', function (): void {
    ($this->catalog)()->project(1, null);
    $other = new FakeTogglClient(200);
    $other->projects = [['id' => 50, 'name' => 'Conneqt platform', 'active' => true, 'billable' => true]];

    expect(fn () => ($this->catalog)($this->other, $other)->project(1, null))->toThrow(TimerProblem::class)
        ->and(($this->catalog)($this->other, $other)->project(50, null)['name'])->toBe('Conneqt platform')
        ->and(($this->catalog)()->search('conneqt')['projects'])->toBe([]);
});

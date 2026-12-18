<?php

declare(strict_types=1);

use App\TogglMultiTimer\Booking\Bookers;
use App\TogglMultiTimer\Booking\TogglBooker;
use App\TogglMultiTimer\Server\Database\Database;
use App\TogglMultiTimer\Server\Database\Schema;
use App\TogglMultiTimer\Timers\TimerKeeper;
use App\TogglMultiTimer\Timers\TimerProblem;
use App\TogglMultiTimer\Toggl\CatalogResolver;
use App\TogglMultiTimer\Toggl\DayImport;
use App\TogglMultiTimer\Workspaces\Workspace;
use App\TogglMultiTimer\Workspaces\Workspaces;
use Carbon\CarbonImmutable;
use Tests\Support\FakeTogglClient;
use TheVosCache\McpSuite\Common\Time\LocalTime;

beforeEach(function (): void {
    LocalTime::use('Europe/Amsterdam');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:30', 'Europe/Amsterdam'));
    $this->toggl = new FakeTogglClient;
    $this->toggl->projects = [['id' => 1, 'name' => 'Lankhorst / Support', 'active' => true, 'billable' => true]];
    $this->toggl->tasks = [1 => [['id' => 11, 'name' => 'LAN-1200']]];
    $db = Database::open($this->home.'/togglmultitimer.sqlite');
    Schema::migrate($db);
    $clients = fn (Workspace $workspace): FakeTogglClient => $this->toggl;
    $this->keeper = new TimerKeeper($db, new Workspaces($db), new Bookers(new TogglBooker($db, $clients)), new CatalogResolver($db, $clients));
    $this->ws = $this->keeper->workspaces->add(['slug' => 'epartment', 'booking' => 'toggl']);
    $this->import = new DayImport($db, $this->keeper->timers, $clients);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    LocalTime::reset();
});

it('resolves the project and task by name when a timer starts', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Stock sync', 'project' => 'Support', 'task' => 'LAN-1200'], 'you')['timer'];

    expect($timer->project)->toBe(['id' => 1, 'name' => 'Lankhorst / Support'])
        ->and($timer->task)->toBe(['id' => 11, 'name' => 'LAN-1200']);
});

it('books a stopped timer with project and task into Toggl at once', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Stock sync', 'start' => '09:00', 'project' => 1, 'task' => 11], 'you')['timer'];

    $stopped = $this->keeper->stop($this->ws, $timer->id)['timer'];

    expect($stopped->isBookedInToggl())->toBeTrue()
        ->and($stopped->entryId)->toBe(9000)
        ->and($this->toggl->entries[9000])->toMatchArray(['description' => 'Stock sync', 'duration' => 5400, 'project_id' => 1, 'task_id' => 11, 'billable' => true]);
});

it('leaves a timer without project and task unbooked, saying why', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Stock sync', 'start' => '09:00'], 'you')['timer'];

    $stopped = $this->keeper->stop($this->ws, $timer->id)['timer'];

    expect($stopped->isBooked())->toBeFalse()
        ->and($this->keeper->bookingOf($this->ws, $stopped)['why'])->toContain('no Toggl project and task')
        ->and($this->toggl->count('createEntry'))->toBe(0);
});

it('keeps a failed booking, and books it again by hand', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Stock sync', 'start' => '09:00', 'project' => 1, 'task' => 11], 'you')['timer'];
    $this->toggl->failWith = 'Toggl could not be reached.';

    $failed = $this->keeper->stop($this->ws, $timer->id)['timer'];
    $this->toggl->failWith = null;
    $booked = $this->keeper->book($this->ws, $timer->id);

    expect($failed->bookingFailed())->toBeTrue()
        ->and($failed->bookingError)->toBe('Toggl could not be reached.')
        ->and($booked->isBookedInToggl())->toBeTrue()
        ->and(fn () => $this->keeper->book($this->ws, $timer->id))->toThrow(TimerProblem::class, 'booked already')
        ->and($this->toggl->count('createEntry'))->toBe(2);
});

it('sends a change of a booked timer to Toggl, and keeps a refused one as unsent', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Stock sync', 'start' => '09:00', 'project' => 1, 'task' => 11], 'you')['timer'];
    $booked = $this->keeper->stop($this->ws, $timer->id)['timer'];

    $changed = $this->keeper->update($this->ws, $timer->id, ['description' => 'Stock sync fixed'])['timer'];
    $this->toggl->failWith = 'Toggl answered HTTP 500.';
    $unsent = $this->keeper->update($this->ws, $timer->id, ['description' => 'Stock sync fixed again']);
    $this->toggl->failWith = null;
    $sent = $this->keeper->book($this->ws, $timer->id);

    expect($this->toggl->entries[$booked->entryId]['description'])->toBe('Stock sync fixed again')
        ->and($changed->needsSync())->toBeFalse()
        ->and($unsent['timer']->needsSync())->toBeTrue()
        ->and($unsent['warnings'][0])->toContain('Toggl did not take the change')
        ->and($sent->needsSync())->toBeFalse()
        ->and(fn () => $this->keeper->update($this->ws, $timer->id, ['project' => null]))->toThrow(TimerProblem::class, 'keeps a Toggl project and task')
        ->and(fn () => $this->keeper->discard($this->ws, $timer->id))->toThrow(TimerProblem::class, 'booked in Toggl');
});

it('leaves a timer unbooked once the end-of-service deadline passed', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Stock sync', 'start' => '09:00', 'project' => 1, 'task' => 11], 'you')['timer'];

    $closed = $this->keeper->closeAll($this->ws, CarbonImmutable::now()->subSecond());

    expect($closed[0]['outcome'])->toContain('not booked')
        ->and($this->toggl->count('createEntry'))->toBe(0)
        ->and($this->keeper->find($this->ws, $timer->id)->isRunning())->toBeFalse();
});

it('loads a day\'s entries from Toggl: new ones added, changed ones taken from Toggl, running ones skipped', function (): void {
    $timer = $this->keeper->start($this->ws, ['description' => 'Stock sync', 'start' => '09:00', 'project' => 1, 'task' => 11], 'you')['timer'];
    $booked = $this->keeper->stop($this->ws, $timer->id)['timer'];
    $this->toggl->entries[$booked->entryId]['description'] = 'Renamed in Toggl';
    $this->toggl->entries[500] = ['id' => 500, 'workspace_id' => 100, 'description' => 'Made in Toggl', 'start' => '2026-12-16T06:00:00Z', 'stop' => '2026-12-16T07:00:00Z', 'duration' => 3600, 'project_id' => 1, 'task_id' => 11, 'billable' => true];
    $this->toggl->entries[501] = ['id' => 501, 'workspace_id' => 100, 'description' => 'Still running', 'start' => '2026-12-16T09:00:00Z', 'stop' => null, 'duration' => -1];

    $result = $this->import->day($this->ws, '2026-12-16');
    $list = $this->keeper->list($this->ws, '2026-12-16');

    expect($result)->toBe(['added' => 1, 'updated' => 1, 'known' => 0, 'running' => 1])
        ->and(array_column($list['stopped'], 'description'))->toBe(['Made in Toggl', 'Renamed in Toggl'])
        ->and($list['stopped'][0]['started_by'])->toBe('toggl');
});

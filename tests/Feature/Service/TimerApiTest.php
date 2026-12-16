<?php

declare(strict_types=1);

use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    Tool::serve($this->home);
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl', 'closing_time' => '']);
    $cli->call('workspace.add', ['slug' => 'private', 'booking' => 'local', 'closing_time' => '']);
});

/** A local date and time some minutes ago (tests run in UTC). */
function minutesAgo(int $minutes): string
{
    return gmdate('Y-m-d H:i', time() - $minutes * 60);
}

it('starts, lists, updates, stops and books a timer in a local workspace', function (): void {
    $mcp = Tool::client($this->home, 'mcp', ['name' => 'claude-code']);

    $started = $mcp->call('timer.start', ['workspace' => 'private', 'description' => 'Private work', 'start' => minutesAgo(30)]);
    $listed = $mcp->call('timer.list', ['workspace' => 'private']);
    $updated = $mcp->call('timer.update', ['workspace' => 'private', 'id' => $started['timer']['id'], 'description' => 'Private work, renamed']);
    $stopped = $mcp->call('timer.stop', ['workspace' => 'private', 'id' => $started['timer']['id']]);

    expect($started['timer'])->toMatchArray(['workspace' => 'private', 'running' => true, 'started_by' => 'claude-code'])
        ->and($listed['running'])->toHaveCount(1)
        ->and($updated['timer']['description'])->toBe('Private work, renamed')
        ->and($stopped['timer']['booking'])->toMatchArray(['status' => 'booked', 'target' => 'local'])
        ->and($stopped['timer']['duration'])->toBe('30m')
        ->and($stopped['overlapped'])->toBe([]);
});

it('logs time without running a timer, and discards a local booked one', function (): void {
    $mcp = Tool::client($this->home, 'mcp');

    $logged = $mcp->call('timer.log', ['workspace' => 'private', 'description' => 'A meeting', 'start' => minutesAgo(90), 'end' => minutesAgo(30)]);
    $discarded = $mcp->call('timer.discard', ['workspace' => 'private', 'id' => $logged['timer']['id']]);

    expect($logged['timer']['duration'])->toBe('1h 00m')
        ->and($logged['timer']['booking']['status'])->toBe('booked')
        ->and($discarded)->toBe(['discarded' => true]);
});

it('needs a workspace that exists, and keeps workspaces apart', function (): void {
    $mcp = Tool::client($this->home, 'mcp');
    $timer = $mcp->call('timer.start', ['workspace' => 'epartment', 'description' => 'Toggl work'])['timer'];

    expect(errorOf(fn () => $mcp->call('timer.start', ['description' => 'No workspace']))['code'])->toBe('no_workspace')
        ->and(errorOf(fn () => $mcp->call('timer.list', ['workspace' => 'nope']))['code'])->toBe('no_workspace')
        ->and(errorOf(fn () => $mcp->call('timer.stop', ['workspace' => 'private', 'id' => $timer['id']]))['code'])->toBe('not_found')
        ->and($mcp->call('timer.list', ['workspace' => 'private'])['running'])->toBe([]);
});

it('refuses the user\'s own booking methods to an MCP client', function (): void {
    $mcp = Tool::client($this->home, 'mcp');

    foreach (['timer.book', 'timer.book_day', 'timer.close_all'] as $method) {
        expect(errorOf(fn () => $mcp->call($method, ['workspace' => 'private']))['code'])->toBe('refused', $method);
    }
});

it('tells subscribers what happened to timers', function (): void {
    $tui = Tool::client($this->home, 'tui');
    $tui->call('subscribe', ['events' => ['timer.changed']]);

    $timer = Tool::client($this->home, 'mcp')->call('timer.start', ['workspace' => 'private', 'description' => 'Private work'])['timer'];

    expect($tui->nextEvent(2.0))->toMatchArray(['event' => 'timer.changed', 'data' => ['workspace' => 'private', 'id' => $timer['id'], 'what' => 'started']]);
});

it('closes the running timers of one workspace for the timer screen', function (): void {
    $cli = Tool::client($this->home, 'tui');
    $cli->call('timer.start', ['workspace' => 'private', 'description' => 'Private work', 'start' => minutesAgo(20)]);
    $cli->call('timer.start', ['workspace' => 'epartment', 'description' => 'Toggl work', 'start' => minutesAgo(20)]);

    $closed = $cli->call('timer.close_all', ['workspace' => 'private']);

    expect($closed['closed'])->toHaveCount(1)
        ->and($cli->call('timer.list', ['workspace' => 'private'])['running'])->toBe([])
        ->and($cli->call('timer.list', ['workspace' => 'epartment'])['running'])->toHaveCount(1);
});

it('refuses to remove a workspace with running timers', function (): void {
    Tool::client($this->home)->call('timer.start', ['workspace' => 'private', 'description' => 'Private work']);

    expect(errorOf(fn () => Tool::client($this->home)->call('workspace.remove', ['slug' => 'private']))['message'])->toContain('running timers')
        ->and(Tool::client($this->home)->call('status')['workspaces'][1]['running'])->toBe(1);
});

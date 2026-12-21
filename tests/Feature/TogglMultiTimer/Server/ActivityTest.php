<?php

declare(strict_types=1);

use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    Tool::serve($this->home);
    $cli = Tool::client($this->home);
    foreach (['private', 'other'] as $slug) {
        $cli->call('workspace.add', ['slug' => $slug, 'booking' => 'local', 'closing_time' => '']);
    }
    $this->ai = Tool::client($this->home, 'mcp', ['name' => 'claude-code']);
});

it('keeps an AI call on the workspace it was made in, without its arguments', function (): void {
    $started = $this->ai->call('timer.start', ['workspace' => 'private', 'description' => 'Secret customer work']);
    errorOf(fn () => $this->ai->call('timer.stop', ['workspace' => 'private', 'id' => 'T-NOPE']));

    $activity = Tool::client($this->home, 'tui')->call('activity.list', ['workspace' => 'private'])['activity'];

    expect($activity)->toHaveCount(2)
        ->and($activity[0])->toMatchArray(['client' => 'claude-code', 'method' => 'timer.start', 'outcome' => 'ok', 'timer' => $started['timer']['id']])
        ->and($activity[1])->toMatchArray(['method' => 'timer.stop', 'outcome' => 'not_found'])
        ->and(json_encode($activity))->not->toContain('Secret customer work')
        ->and(Tool::client($this->home, 'tui')->call('activity.list', ['workspace' => 'other'])['activity'])->toBe([]);
});

it('keeps no activity for the user\'s own calls', function (): void {
    Tool::client($this->home)->call('timer.start', ['workspace' => 'private', 'description' => 'By hand']);

    expect(Tool::client($this->home, 'tui')->call('activity.list', ['workspace' => 'private'])['activity'])->toBe([]);
});

it('keeps the last 50 calls of a workspace', function (): void {
    for ($i = 0; $i < 51; $i++) {
        $this->ai->call('timer.list', ['workspace' => 'private']);
    }

    expect(Tool::client($this->home, 'tui')->call('activity.list', ['workspace' => 'private'])['activity'])->toHaveCount(50);
});

it('tells the screens of a new AI call on a workspace', function (): void {
    $screen = Tool::client($this->home, 'tui');
    $screen->call('subscribe', ['events' => ['activity']]);

    $this->ai->call('timer.list', ['workspace' => 'other']);

    expect($screen->nextEvent(2.0))->toMatchArray(['event' => 'activity', 'data' => ['workspace' => 'other']]);
});

<?php

declare(strict_types=1);

use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    Tool::serve($this->home);
    $this->cli = Tool::client($this->home);
    foreach (['one', 'two'] as $slug) {
        $this->cli->call('workspace.add', ['slug' => $slug, 'booking' => 'local', 'closing_time' => '']);
    }
});

it('moves a workspace in the list and tells the screens', function (): void {
    $screen = Tool::client($this->home, 'tui');
    $screen->call('subscribe', ['events' => ['workspace.changed']]);

    $moved = $this->cli->call('workspace.move', ['slug' => 'two', 'direction' => 'up']);

    expect(array_column($moved['workspaces'], 'slug'))->toBe(['two', 'one'])
        ->and(array_column($this->cli->call('workspace.list')['workspaces'], 'slug'))->toBe(['two', 'one'])
        ->and($screen->nextEvent(2.0))->toMatchArray(['event' => 'workspace.changed', 'data' => ['slug' => 'two', 'what' => 'moved']]);
});

it('does not let an AI move workspaces', function (): void {
    $error = errorOf(fn () => Tool::client($this->home, 'mcp')->call('workspace.move', ['slug' => 'two', 'direction' => 'up']));

    expect($error['code'])->toBe('refused');
});

<?php

declare(strict_types=1);

use Tests\Support\FakeToggl;
use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    $this->toggl = new FakeToggl($this->home,
        ['token-epartment-1234' => 100, 'token-conneqt-5678' => 200],
        ['100' => [['id' => 1, 'name' => 'Lankhorst Support']], '200' => [['id' => 50, 'name' => 'Conneqt Platform']]],
        ['1' => [['id' => 11, 'name' => 'LAN-1200']], '50' => [['id' => 51, 'name' => 'CON-7']]],
    );
    Tool::serve($this->home, ['TOGGLMULTITIMER_TOGGL_URL' => $this->toggl->url]);
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl', 'closing_time' => '']);
    $cli->call('workspace.add', ['slug' => 'conneqt', 'booking' => 'toggl', 'closing_time' => '']);
    $cli->call('workspace.add', ['slug' => 'private', 'booking' => 'local', 'closing_time' => '']);
    $cli->call('workspace.token.set', ['slug' => 'epartment', 'token' => 'token-epartment-1234']);
    $cli->call('workspace.token.set', ['slug' => 'conneqt', 'token' => 'token-conneqt-5678']);
});

it('checks a token with Toggl before it stores it, and takes its default Toggl workspace', function (): void {
    $cli = Tool::client($this->home);

    $bad = errorOf(fn () => $cli->call('workspace.token.set', ['slug' => 'epartment', 'token' => 'wrong-token-0000']));
    $list = $cli->call('workspace.list')['workspaces'];

    expect($bad['code'])->toBe('toggl')
        ->and($bad['message'])->toContain('refused the token')->not->toContain('wrong-token-0000')
        ->and(array_column($list, 'toggl_workspace_id', 'slug'))->toMatchArray(['epartment' => 100, 'conneqt' => 200])
        ->and(array_column($list, 'token_set', 'slug'))->toMatchArray(['epartment' => true, 'conneqt' => true]);
});

it('asks each workspace\'s own Toggl with its own token, and keeps the caches apart', function (): void {
    $mcp = Tool::client($this->home, 'mcp');

    $epartment = $mcp->call('catalog.search', ['workspace' => 'epartment', 'search' => '']);
    $conneqt = $mcp->call('catalog.search', ['workspace' => 'conneqt', 'search' => '']);

    $requests = $this->toggl->state()['requests'];
    $tokensFor = fn (string $part): array => array_values(array_unique(array_column(array_filter($requests, fn (array $r): bool => str_contains($r['path'], $part)), 'token')));
    expect(array_column($epartment['projects'], 'name'))->toBe(['Lankhorst Support'])
        ->and(array_column($conneqt['projects'], 'name'))->toBe(['Conneqt Platform'])
        ->and($tokensFor('/projects/1/'))->toBe(['token-epartment-1234'])
        ->and($tokensFor('/projects/50/'))->toBe(['token-conneqt-5678']);
});

it('books a stopped timer into the workspace\'s own Toggl workspace', function (): void {
    $mcp = Tool::client($this->home, 'mcp');
    $timer = $mcp->call('timer.start', ['workspace' => 'conneqt', 'description' => 'Platform work', 'start' => gmdate('Y-m-d H:i', time() - 1800), 'project' => 'Conneqt Platform', 'task' => 'CON-7'])['timer'];

    $stopped = $mcp->call('timer.stop', ['workspace' => 'conneqt', 'id' => $timer['id']])['timer'];
    $entries = array_values($this->toggl->state()['entries']);

    expect($timer['project'])->toBe(['id' => 50, 'name' => 'Conneqt Platform'])
        ->and($stopped['booking'])->toMatchArray(['status' => 'booked', 'target' => 'toggl'])
        ->and($entries)->toHaveCount(1)
        ->and($entries[0])->toMatchArray(['workspace_id' => 200, 'project_id' => 50, 'task_id' => 51, 'description' => 'Platform work', 'created_with' => 'togglmultitimer']);
});

it('loads a day\'s entries from Toggl for the timer screen', function (): void {
    $this->toggl->addEntry(['id' => 77, 'workspace_id' => 100, 'description' => 'Made in Toggl', 'start' => gmdate('Y-m-d\TH:i:00\Z', time() - 7200), 'stop' => gmdate('Y-m-d\TH:i:00\Z', time() - 3600), 'duration' => 3600, 'project_id' => 1, 'task_id' => 11]);
    $tui = Tool::client($this->home, 'tui');

    $result = $tui->call('toggl.import_day', ['workspace' => 'epartment', 'date' => gmdate('Y-m-d', time() - 7200)]);

    expect($result)->toMatchArray(['added' => 1])
        ->and(errorOf(fn () => Tool::client($this->home, 'mcp')->call('toggl.import_day', ['workspace' => 'epartment', 'date' => gmdate('Y-m-d')]))['code'])->toBe('refused');
});

it('has no catalog in a local workspace', function (): void {
    expect(errorOf(fn () => Tool::client($this->home, 'mcp')->call('catalog.search', ['workspace' => 'private']))['message'])->toContain('books locally');
});

it('shows the Toggl quota per workspace in status, and never a token anywhere', function (): void {
    $cli = Tool::client($this->home);
    $cli->call('catalog.refresh', ['workspace' => 'epartment']);

    $status = $cli->call('status');
    $logs = implode('', array_map('file_get_contents', glob($this->home.'/log/*') ?: []));

    expect(collect($status['workspaces'])->firstWhere('slug', 'epartment')['quota'])->toBe(['remaining' => '29', 'resets_in' => '3600'])
        ->and(json_encode($status).$logs)->not->toContain('token-epartment-1234')->not->toContain('token-conneqt-5678');
});

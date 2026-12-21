<?php

declare(strict_types=1);

use Tests\Support\FakeToggl;
use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    $this->toggl = new FakeToggl($this->home, ['tgl_secret_value_1234' => 100]);
    Tool::serve($this->home, ['TOGGLMULTITIMER_TOGGL_URL' => $this->toggl->url]);
});

it('wants hello first, with its API version and a known client kind', function (): void {
    [$before] = Tool::raw($this->home, [['id' => 1, 'method' => 'status']]);
    [$api] = Tool::raw($this->home, [['id' => 1, 'method' => 'hello', 'params' => ['api' => 2, 'client' => 'cli']]]);
    [$kind] = Tool::raw($this->home, [['id' => 1, 'method' => 'hello', 'params' => ['api' => 1, 'client' => 'robot']]]);

    expect($before['error']['code'])->toBe('invalid')
        ->and($api['error']['message'])->toContain('API version 1')
        ->and($kind['error']['message'])->toContain("Unknown client kind 'robot'");
});

it('keeps its socket, database and secrets private', function (): void {
    Tool::client($this->home)->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl']);
    Tool::client($this->home)->call('workspace.token.set', ['slug' => 'epartment', 'token' => 'tgl_secret_value_1234']);

    clearstatcache();
    foreach ([Tool::socket($this->home), $this->home.'/togglmultitimer.sqlite', $this->home.'/secrets.json', $this->home.'/secret.key', $this->home] as $path) {
        expect(fileperms($path) & 0077)->toBe(0, $path);
    }
});

it('says what it holds in status', function (): void {
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl']);
    $cli->call('workspace.add', ['slug' => 'private', 'booking' => 'local']);

    $status = $cli->call('status');

    expect($status)->toHaveKeys(['version', 'pid', 'started_at', 'home', 'schema', 'workspaces', 'problems'])
        ->and($status['home'])->toBe($this->home)
        ->and(array_column($status['workspaces'], 'slug'))->toBe(['epartment', 'private'])
        ->and($status['workspaces'][0])->toMatchArray(['booking' => 'toggl', 'token_set' => false, 'running' => 0]);
});

it('adds, lists, updates and removes workspaces', function (): void {
    $cli = Tool::client($this->home);

    $added = $cli->call('workspace.add', ['slug' => 'epartment', 'name' => 'Epartment', 'booking' => 'toggl', 'closing_time' => '17:30']);
    $updated = $cli->call('workspace.update', ['slug' => 'epartment', 'name' => 'Epartment BV']);
    $list = $cli->call('workspace.list');
    $removed = $cli->call('workspace.remove', ['slug' => 'epartment']);

    expect($added['workspace'])->toMatchArray(['slug' => 'epartment', 'name' => 'Epartment', 'booking' => 'toggl', 'closing_time' => '17:30', 'token_set' => false])
        ->and($updated['workspace']['name'])->toBe('Epartment BV')
        ->and(array_column($list['workspaces'], 'slug'))->toBe(['epartment'])
        ->and($removed)->toBe(['removed' => true])
        ->and($cli->call('workspace.list')['workspaces'])->toBe([]);
});

it('refuses bad settings with a plain message', function (): void {
    $error = errorOf(fn () => Tool::client($this->home)->call('workspace.add', ['slug' => 'Bad Slug', 'booking' => 'local']));

    expect($error['code'])->toBe('invalid')
        ->and($error['message'])->toContain("'Bad Slug' cannot be a workspace slug");
});

it('says an unknown workspace is not found', function (): void {
    expect(errorOf(fn () => Tool::client($this->home)->call('workspace.update', ['slug' => 'nope', 'name' => 'x']))['code'])->toBe('not_found');
});

it('stores a token encrypted and only ever says whether one is set', function (): void {
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl']);
    $cli->call('subscribe', ['events' => ['workspace.changed']]);

    $set = $cli->call('workspace.token.set', ['slug' => 'epartment', 'token' => 'tgl_secret_value_1234']);
    $event = $cli->nextEvent(2.0);
    $list = $cli->call('workspace.list');
    $status = $cli->call('status');
    $forget = $cli->call('workspace.token.forget', ['slug' => 'epartment']);

    $everything = json_encode([$set, $event, $list, $status, $forget])
        .file_get_contents($this->home.'/secrets.json')
        .implode('', array_map('file_get_contents', glob($this->home.'/log/*') ?: []));
    expect($set)->toBe(['set' => true])
        ->and($event)->toMatchArray(['event' => 'workspace.changed', 'data' => ['slug' => 'epartment', 'what' => 'token']])
        ->and($list['workspaces'][0]['token_set'])->toBeTrue()
        ->and($forget)->toBe(['forgotten' => true])
        ->and($cli->call('workspace.list')['workspaces'][0]['token_set'])->toBeFalse()
        ->and($everything)->not->toContain('tgl_secret_value_1234');
});

it('refuses a token for a local workspace', function (): void {
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'private', 'booking' => 'local']);

    expect(errorOf(fn () => $cli->call('workspace.token.set', ['slug' => 'private', 'token' => 'x123456789']))['message'])
        ->toContain('books locally');
});

it('lets an MCP client list workspaces, never change them or their tokens', function (): void {
    Tool::client($this->home)->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl']);
    $mcp = Tool::client($this->home, 'mcp');

    expect($mcp->call('workspace.list')['workspaces'])->toHaveCount(1);
    foreach (['workspace.add', 'workspace.update', 'workspace.remove', 'workspace.token.set', 'workspace.token.forget', 'service.stop'] as $method) {
        expect(errorOf(fn () => $mcp->call($method, ['slug' => 'epartment']))['code'])->toBe('refused', $method);
    }
});

it('tells subscribers when another client changes a workspace', function (): void {
    $tui = Tool::client($this->home, 'tui');
    $tui->call('subscribe', ['events' => ['workspace.changed']]);

    Tool::client($this->home)->call('workspace.add', ['slug' => 'private', 'booking' => 'local']);

    expect($tui->nextEvent(2.0))->toMatchArray(['event' => 'workspace.changed', 'data' => ['slug' => 'private', 'what' => 'added']]);
});

it('keeps running after its clients went away, until it is stopped', function (): void {
    $client = Tool::client($this->home);
    $pid = $client->call('status')['pid'];
    $client->close();
    usleep(300_000);

    expect(Tool::client($this->home)->call('status')['pid'])->toBe($pid);

    $stop = Tool::cli($this->home, ['serve:stop']);

    expect($stop->getExitCode())->toBe(0)
        ->and(file_exists(Tool::socket($this->home)))->toBeFalse();
});

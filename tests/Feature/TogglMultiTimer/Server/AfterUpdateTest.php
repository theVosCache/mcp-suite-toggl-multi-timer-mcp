<?php

declare(strict_types=1);

use App\TogglMultiTimer\Lifecycle\StopServiceAfterUpdate;
use Tests\Support\Processes as Tool;
use TheVosCache\McpSuite\Common\Update\AfterUpdate;

it('stops the running service after the swap, which stops and books the running timers', function (): void {
    $service = Tool::serve($this->home);
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'private', 'booking' => 'local', 'closing_time' => '']);
    $cli->call('timer.start', ['workspace' => 'private', 'description' => 'Before the update', 'start' => gmdate('Y-m-d H:i', time() - 600)]);
    $after = app(AfterUpdate::class);

    $after->prepare();
    $after->afterSwap();
    $service->wait();

    expect($after)->toBeInstanceOf(StopServiceAfterUpdate::class)
        ->and(file_exists(Tool::socket($this->home)))->toBeFalse()
        ->and($after->message())->toContain('Stopped the togglmultitimer service')->toContain('1 running timer(s)')
        ->and(runningIn($this->home))->toBe(0);
});

it('does nothing when no service runs', function (): void {
    $after = app(AfterUpdate::class);

    $after->prepare();
    $after->afterSwap();

    expect($after->message())->toBe('')
        ->and(file_exists(Tool::socket($this->home)))->toBeFalse();
});

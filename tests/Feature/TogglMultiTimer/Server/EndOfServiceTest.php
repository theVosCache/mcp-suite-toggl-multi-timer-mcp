<?php

declare(strict_types=1);

use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    $this->service = Tool::serve($this->home);
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'private', 'booking' => 'local', 'closing_time' => '']);
    $cli->call('workspace.add', ['slug' => 'other', 'booking' => 'local', 'closing_time' => '']);
    $ago = gmdate('Y-m-d H:i', time() - 600);
    $cli->call('timer.start', ['workspace' => 'private', 'description' => 'Private work', 'start' => $ago]);
    $cli->call('timer.start', ['workspace' => 'other', 'description' => 'Other work', 'start' => $ago]);
});

it('stops and books every running timer in every workspace when it is stopped', function (): void {
    Tool::client($this->home)->call('service.stop');
    $this->service->wait();

    expect(runningIn($this->home))->toBe(0)
        ->and(bookedIn($this->home))->toBe(2);
});

it('stops and books every running timer on SIGTERM and SIGHUP', function (int $signal): void {
    $this->service->signal($signal);
    $this->service->wait();

    expect(runningIn($this->home))->toBe(0)
        ->and(bookedIn($this->home))->toBe(2);
})->with(['SIGTERM' => [SIGTERM], 'SIGHUP' => [SIGHUP]]);

it('stops the timers a crash left running at the last heartbeat, and says so in status', function (): void {
    $this->service->signal(SIGKILL);
    $this->service->wait();
    expect(runningIn($this->home))->toBe(2);

    // As a user would: the next command finds a stale socket and starts the service.
    $process = Tool::cli($this->home, ['serve:status', '--json']);
    $status = json_decode($process->getOutput(), true);

    expect(runningIn($this->home))->toBe(0)
        ->and(implode(' ', $status['problems']))->toContain('did not end cleanly');
});

<?php

declare(strict_types=1);

use Tests\Support\Processes;

it('says its name and version', function (): void {
    $process = Processes::cli($this->home, ['--version']);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toContain('togglmultitimer');
});

it('refuses commands until setup ran, and runs them after', function (): void {
    $before = Processes::cli($this->home, ['app:rename', '--help'], ['TOGGLMULTITIMER_SETUP_EXECUTED' => 'false']);
    $after = Processes::cli($this->home, ['app:rename', '--help'], ['TOGGLMULTITIMER_SETUP_EXECUTED' => 'true']);

    expect($before->getExitCode())->toBe(1)
        ->and($before->getOutput())->toBe('')
        ->and($before->getErrorOutput())->toContain('togglmultitimer setup')
        ->and($after->getExitCode())->toBe(0);
});

it('allows setup, list, build and self-update before setup', function (): void {
    $list = Processes::cli($this->home, ['list'], ['TOGGLMULTITIMER_SETUP_EXECUTED' => 'false']);

    expect($list->getExitCode())->toBe(0)
        ->and($list->getOutput())->toContain('setup')
        ->and($list->getOutput())->toContain('build')
        ->and($list->getOutput())->toContain('self-update');
});

it('sets up without asking when the options are given', function (): void {
    // In-process: a checkout's real binary would write the checkout's own .env.
    $this->artisan('setup', ['--timezone' => 'Europe/Amsterdam', '--no-interaction' => true])->assertExitCode(0);

    expect(true)->toBeTrue()
        ->and((string) file_get_contents($this->home.'/.env'))->toContain('TOGGLMULTITIMER_TIMEZONE=Europe/Amsterdam')
        ->and((string) file_get_contents($this->home.'/.env'))->toContain('TOGGLMULTITIMER_SETUP_EXECUTED=true')
        ->and(fileperms($this->home.'/.env') & 0777)->toBe(0600);
});

it('has no launchd agent: the first command or MCP call starts the service', function (): void {
    $list = Processes::cli($this->home, ['list']);

    expect($list->getOutput())->toContain('serve:start')
        ->and($list->getOutput())->toContain('serve:stop')
        ->and($list->getOutput())->toContain('serve:status')
        ->and($list->getOutput())->not->toMatch('/^\s+(serve|stop|status)\s/m')
        ->and($list->getOutput())->not->toContain('service:install')
        ->and($list->getOutput())->not->toContain('service:uninstall');
});

it('says the home is too long for the socket, instead of only that the service is not running', function (): void {
    $long = $this->home.'/'.str_repeat('a-very-long-folder-name/', 4);
    mkdir($long, 0700, true);

    $status = Processes::cli($long, ['serve:status']);

    expect($status->getExitCode())->toBe(1)
        ->and($status->getErrorOutput())->toContain('too long for a Unix socket')->toContain('TOGGLMULTITIMER_HOME');
});

it('stops nothing without a failure when no service runs, also before setup', function (string $setup): void {
    $stop = Processes::cli($this->home, ['serve:stop'], ['TOGGLMULTITIMER_SETUP_EXECUTED' => $setup]);

    expect($stop->getExitCode())->toBe(0)
        ->and($stop->getOutput())->toContain('is not running')
        ->and(file_exists(Processes::socket($this->home)))->toBeFalse();
})->with(['after setup' => ['true'], 'before setup' => ['false']]);

it('puts the dev build\'s socket in ~/.dev/togglmultitimer/, and a test\'s in its home', function (): void {
    $user = $this->home.'/u';
    mkdir($user, 0700);
    $local = ['APP_ENV' => 'local', 'HOME' => $user];

    $status = Processes::cli($this->home, ['serve:status', '--json'], $local);
    $socket = $user.'/.dev/togglmultitimer/togglmultitimer.sock';

    expect($status->getExitCode())->toBe(0)
        ->and(file_exists($socket))->toBeTrue()
        ->and(file_exists(Processes::socket($this->home)))->toBeFalse()
        ->and(Processes::cli($this->home, ['serve:stop'], $local)->getExitCode())->toBe(0)
        ->and(Processes::waitFor(fn (): bool => ! file_exists($socket), 5))->toBeTrue();
});

<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;
use Tests\Support\Processes as Tool;

it('starts exactly one service when two commands find none at the same moment', function (): void {
    $first = Tool::startCli($this->home, ['serve:status', '--json']);
    $second = Tool::startCli($this->home, ['serve:status', '--json']);
    $first->wait();
    $second->wait();

    $pids = array_map(fn (Process $process): mixed => json_decode($process->getOutput(), true)['pid'] ?? null, [$first, $second]);

    expect($first->getExitCode())->toBe(0, $first->getErrorOutput())
        ->and($pids[0])->not->toBeNull()
        ->and($pids[0])->toBe($pids[1]);
});

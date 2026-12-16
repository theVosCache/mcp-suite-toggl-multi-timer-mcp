<?php

declare(strict_types=1);

use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    Tool::cli($this->home, ['workspace:add', 'private', '--booking=local', '--closing-time=']);
});

it('starts, lists and stops a timer from the command line', function (): void {
    $start = Tool::cli($this->home, ['timer:start', 'private', 'Command line work', '--start='.gmdate('Y-m-d H:i', time() - 900)]);
    preg_match('/tm-[a-z0-9]{6}/', $start->getOutput(), $id);
    $list = Tool::cli($this->home, ['timer:list', 'private']);
    $stop = Tool::cli($this->home, ['timer:stop', 'private', $id[0] ?? 'none']);
    $after = Tool::cli($this->home, ['timer:list', 'private']);

    expect($start->getExitCode())->toBe(0, $start->getErrorOutput())
        ->and($id)->not->toBe([])
        ->and($list->getOutput())->toContain('Running')->toContain('Command line work')->toContain('15m')
        ->and($stop->getExitCode())->toBe(0, $stop->getErrorOutput())
        ->and($stop->getOutput())->toContain('booked')
        ->and($after->getOutput())->toContain('booked')->toContain('Tracked: 15m');
});

it('says on stderr when a workspace is missing', function (): void {
    $list = Tool::cli($this->home, ['timer:list', 'nope']);

    expect($list->getExitCode())->toBe(1)
        ->and($list->getErrorOutput())->toContain('There is no workspace nope');
});

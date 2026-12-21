<?php

declare(strict_types=1);

use Tests\Support\FakeToggl;
use Tests\Support\Processes as Tool;

it('adds, lists, updates and removes workspaces through the service', function (): void {
    $add = Tool::cli($this->home, ['workspace:add', 'epartment', '--name=Epartment', '--booking=toggl', '--closing-time=17:30']);
    $local = Tool::cli($this->home, ['workspace:add', 'private', '--booking=local', '--closing-time=']);
    $update = Tool::cli($this->home, ['workspace:update', 'epartment', '--toggl-workspace=123']);
    $list = Tool::cli($this->home, ['workspace:list']);
    $remove = Tool::cli($this->home, ['workspace:remove', 'private', '--yes']);

    expect($add->getExitCode())->toBe(0, $add->getErrorOutput())
        ->and($add->getOutput())->toContain('Added workspace epartment')
        ->and($local->getExitCode())->toBe(0, $local->getErrorOutput())
        ->and($update->getExitCode())->toBe(0, $update->getErrorOutput())
        ->and($list->getOutput())->toContain('epartment')->toContain('Epartment')->toContain('123')->toContain('17:30')
        ->and($list->getOutput())->toContain('private')->toContain('off')
        ->and($remove->getExitCode())->toBe(0, $remove->getErrorOutput())
        ->and(Tool::cli($this->home, ['workspace:list'])->getOutput())->not->toContain('private');
});

it('says what is wrong with a setting on stderr', function (): void {
    $add = Tool::cli($this->home, ['workspace:add', 'Bad Slug', '--booking=local']);

    expect($add->getExitCode())->toBe(1)
        ->and($add->getErrorOutput())->toContain("'Bad Slug' cannot be a workspace slug");
});

it('asks before it removes a workspace', function (): void {
    Tool::cli($this->home, ['workspace:add', 'private', '--booking=local']);

    $no = Tool::cli($this->home, ['workspace:remove', 'private'], [], "no\n");

    expect($no->getExitCode())->toBe(1)
        ->and(Tool::cli($this->home, ['workspace:list'])->getOutput())->toContain('private');
});

it('sets a token from stdin, never from an argument, and forgets it', function (): void {
    $toggl = new FakeToggl($this->home, ['tgl_secret_value_1234' => 100]);
    $env = ['TOGGLMULTITIMER_TOGGL_URL' => $toggl->url];
    Tool::cli($this->home, ['workspace:add', 'epartment', '--booking=toggl'], $env);

    $set = Tool::cli($this->home, ['workspace:token', 'epartment', '--stdin'], $env, "tgl_secret_value_1234\n");
    $list = Tool::cli($this->home, ['workspace:list'], $env);
    $forget = Tool::cli($this->home, ['workspace:token', 'epartment', '--forget'], $env);

    expect($set->getExitCode())->toBe(0, $set->getErrorOutput())
        ->and($set->getOutput().$list->getOutput())->not->toContain('tgl_secret_value_1234')
        ->and($list->getOutput())->toContain('set')
        ->and($forget->getOutput())->toContain('Forgot the Toggl token of epartment');
});

it('shows the status of every workspace', function (): void {
    Tool::cli($this->home, ['workspace:add', 'epartment', '--booking=toggl']);
    Tool::cli($this->home, ['workspace:add', 'private', '--booking=local']);

    $status = Tool::cli($this->home, ['serve:status']);

    expect($status->getOutput())->toContain('epartment: 0 running (Toggl, no token yet)')
        ->and($status->getOutput())->toContain('private: 0 running (local)');
});

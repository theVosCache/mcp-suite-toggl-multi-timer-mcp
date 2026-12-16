<?php

declare(strict_types=1);

use Tests\Support\FakeToggl;
use Tests\Support\Processes as Tool;

it('searches and refreshes a workspace\'s Toggl projects', function (): void {
    $toggl = new FakeToggl($this->home, ['token-epartment-1234' => 100], ['100' => [['id' => 1, 'name' => 'Lankhorst Support']]], ['1' => [['id' => 11, 'name' => 'LAN-1200']]]);
    $env = ['TOGGLMULTITIMER_TOGGL_URL' => $toggl->url];
    Tool::cli($this->home, ['workspace:add', 'epartment', '--booking=toggl'], $env);
    Tool::cli($this->home, ['workspace:token', 'epartment', '--stdin'], $env, "token-epartment-1234\n");

    $search = Tool::cli($this->home, ['catalog:search', 'epartment', 'lank'], $env);
    $refresh = Tool::cli($this->home, ['catalog:refresh', 'epartment'], $env);

    expect($search->getExitCode())->toBe(0, $search->getErrorOutput())
        ->and($search->getOutput())->toContain('1')->toContain('Lankhorst Support')->toContain('11')->toContain('LAN-1200')
        ->and($refresh->getOutput())->toContain('1 project');
});

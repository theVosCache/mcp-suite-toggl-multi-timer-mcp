<?php

declare(strict_types=1);

use Tests\Support\McpSession;
use Tests\Support\Processes as Tool;

const WORKSPACE_TOOLS = ['workspace_start', 'workspaces_list'];
const TIMER_TOOLS = ['timer_discard', 'timer_log', 'timer_start', 'timer_stop', 'timer_update', 'timers_list', 'toggl_projects'];

beforeEach(function (): void {
    Tool::cli($this->home, ['workspace:add', 'private', '--booking=local', '--closing-time=']);
    Tool::cli($this->home, ['workspace:add', 'other', '--booking=local', '--closing-time=']);
});

/** @return list<string> */
function toolNames(McpSession $session): array
{
    $names = array_column($session->tools(), 'name');
    sort($names);

    return $names;
}

it('starts with only the workspace tools, which always load', function (): void {
    $session = new McpSession($this->home);
    $init = $session->initialize();
    $tools = $session->tools();

    expect($init['capabilities']['tools']['listChanged'])->toBeTrue()
        ->and(toolNames($session))->toBe(WORKSPACE_TOOLS)
        ->and(array_column(array_column($tools, '_meta'), 'anthropic/alwaysLoad'))->toBe([true, true]);
});

it('refuses a timer tool before a workspace is started, with the workspaces', function (): void {
    $session = new McpSession($this->home);
    $session->initialize();

    $answer = $session->call('timers_list');

    expect($answer['isError'])->toBeTrue()
        ->and($answer['content'][0]['text'])->toContain('workspace_start')->toContain('private')->toContain('other');
});

it('shows the timer tools after workspace_start, and tells the client', function (): void {
    $session = new McpSession($this->home);
    $session->initialize();

    $started = $session->text('workspace_start', ['workspace' => 'private']);
    $notified = $session->notifications !== [] ? $session->notifications : [$session->receive(2.0)];

    expect($started)->toContain('private')->toContain('locally')
        ->and(array_column($notified, 'method'))->toContain('notifications/tools/list_changed')
        ->and(toolNames($session))->toBe(['timer_discard', 'timer_log', 'timer_start', 'timer_stop', 'timer_update', 'timers_list', 'toggl_projects', 'workspace_start', 'workspaces_list']);
});

it('marks every tool as reading or writing', function (): void {
    $session = new McpSession($this->home);
    $session->initialize();
    $session->call('workspace_start', ['workspace' => 'private']);

    foreach ($session->tools() as $tool) {
        expect(array_key_exists('readOnlyHint', $tool['annotations'] ?? []))->toBeTrue($tool['name']);
    }
});

it('works in the session\'s workspace only, and switches on a second start', function (): void {
    $a = new McpSession($this->home);
    $a->initialize('claude-code');
    $a->call('workspace_start', ['workspace' => 'private']);
    $b = new McpSession($this->home);
    $b->initialize('codex');
    $b->call('workspace_start', ['workspace' => 'other']);

    $started = json_decode($a->text('timer_start', ['description' => 'Private work', 'start' => gmdate('Y-m-d H:i', time() - 600)]), true);
    $fromB = $b->call('timer_stop', ['id' => $started['timer']['id']]);
    $listB = json_decode($b->text('timers_list'), true);
    $b->call('workspace_start', ['workspace' => 'private']);
    $stopped = json_decode($b->text('timer_stop', ['id' => $started['timer']['id']]), true);

    expect($started['timer']['started_by'])->toBe('claude-code')
        ->and($fromB['isError'])->toBeTrue()
        ->and($fromB['content'][0]['text'])->toContain('There is no timer')
        ->and($listB['running'])->toBe([])
        ->and($stopped['timer']['booking']['status'])->toBe('booked');
});

it('logs time in one call', function (): void {
    $session = new McpSession($this->home);
    $session->initialize();
    $session->call('workspace_start', ['workspace' => 'private']);

    $logged = json_decode($session->text('timer_log', ['description' => 'A meeting', 'start' => gmdate('Y-m-d H:i', time() - 3600), 'end' => gmdate('Y-m-d H:i', time() - 1800)]), true);

    expect($logged['timer']['duration'])->toBe('30m');
});

it('ships a skill that names every tool', function (): void {
    $skill = Tool::cli($this->home, ['skill:show']);

    expect($skill->getExitCode())->toBe(0);
    foreach ([...WORKSPACE_TOOLS, ...TIMER_TOOLS] as $tool) {
        expect($skill->getOutput())->toContain($tool);
    }
});

it('installs the skill where it is told', function (): void {
    $install = Tool::cli($this->home, ['skill:install', '--folder='.$this->home.'/skills']);

    expect($install->getExitCode())->toBe(0)
        ->and(file_get_contents($this->home.'/skills/togglmultitimer/SKILL.md'))->toContain('workspace_start');
});

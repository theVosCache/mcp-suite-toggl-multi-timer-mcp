<?php

declare(strict_types=1);

use App\TogglMultiTimer\Tui\ApiBackend;
use App\TogglMultiTimer\Tui\TimerData;
use App\TogglMultiTimer\Tui\TimerScreen;
use Carbon\CarbonImmutable;
use PhpTui\Term\Event\CharKeyEvent;
use PhpTui\Term\KeyCode;
use PhpTui\Term\KeyModifiers;
use Tests\Support\FakeToggl;
use Tests\Support\Processes as Tool;
use TheVosCache\McpSuite\Tui\TabbedViewer;
use TheVosCache\McpSuite\Tui\Testing\Keys;
use TheVosCache\McpSuite\Tui\Testing\Render;

function timerData(string $home, ?string $workspace = null): TimerData
{
    $data = TimerScreen::data(new ApiBackend(Tool::client($home, 'tui')), $workspace);
    $data->start();

    return $data;
}

/** Ticks the screen until its text contains $needle (or the time is up); returns the text. */
function screenUntil(TabbedViewer $viewer, string $needle, int $width = 120, float $seconds = 3.0): string
{
    $deadline = microtime(true) + $seconds;
    do {
        $viewer->tick();
        $text = Render::text($viewer->build(), $width, 30);
        if (str_contains($text, $needle)) {
            return $text;
        }
        usleep(20_000);
    } while (microtime(true) < $deadline);

    return $text;
}

function submit(TabbedViewer $viewer): void
{
    $viewer->handle(CharKeyEvent::new('s', KeyModifiers::CONTROL));
}

beforeEach(function (): void {
    $this->toggl = new FakeToggl($this->home, ['tgl_token_value_1234' => 100]);
    Tool::serve($this->home, ['TOGGLMULTITIMER_TOGGL_URL' => $this->toggl->url]);
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'private', 'name' => 'Private', 'booking' => 'local', 'closing_time' => '']);
    $cli->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl', 'closing_time' => '']);
    $cli->call('timer.start', ['workspace' => 'private', 'description' => 'Writing the plan', 'start' => gmdate('Y-m-d H:i', time() - 3600)]);
});

it('shows the running timers of the workspace, with their running time', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));

    $text = screenUntil($viewer, 'Writing the plan');

    expect($text)->toContain('Timers')->toContain('Workspaces')
        ->and($text)->toContain('Writing the plan')->toContain('1h 00m')->toContain('running')
        ->and($text)->toContain('private · '.gmdate('Y-m-d'));
});

it('fits a terminal about 80 wide', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));

    expect(screenUntil($viewer, 'Writing', 80))->toContain('Writing');
});

it('starts and stops a timer through the service', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));
    screenUntil($viewer, 'Writing');

    Keys::type($viewer, 'n');
    Keys::type($viewer, 'Reviewing code');
    Keys::press($viewer, KeyCode::Tab);
    Keys::type($viewer, gmdate('H:i', time() - 600));
    submit($viewer);
    screenUntil($viewer, 'Reviewing code');

    $running = Tool::client($this->home)->call('timer.list', ['workspace' => 'private'])['running'];
    expect(array_column($running, 'description'))->toContain('Reviewing code');

    Keys::type($viewer, 's');
    submit($viewer);
    $text = screenUntil($viewer, 'booked');

    expect($text)->toContain('booked')
        ->and(Tool::client($this->home)->call('timer.list', ['workspace' => 'private'])['running'])->toHaveCount(1);
});

it('switches the workspace it shows', function (): void {
    $data = timerData($this->home, 'private');
    $viewer = TimerScreen::viewer($data);
    screenUntil($viewer, 'Writing');

    Keys::type($viewer, 'w');
    Keys::press($viewer, KeyCode::Right);
    $viewer->handle(CharKeyEvent::new('s', KeyModifiers::CONTROL));
    $text = screenUntil($viewer, 'epartment ·');

    expect($data->workspace)->toBe('epartment')
        ->and($text)->not->toContain('Writing the plan');
});

it('sets a token typed hidden, and never draws it', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));
    Keys::press($viewer, KeyCode::Tab);
    screenUntil($viewer, 'epartment');

    Keys::type($viewer, 'k');
    Keys::type($viewer, 'tgl_token_value_1234');
    $typing = Render::text($viewer->build(), 120, 30);
    submit($viewer);
    $text = screenUntil($viewer, 'token set');

    expect($typing)->not->toContain('tgl_token_value_1234')
        ->and($text)->toContain('token set')->not->toContain('tgl_token_value_1234');
});

it('leaving stops the shown workspace\'s timers only', function (): void {
    Tool::client($this->home)->call('timer.start', ['workspace' => 'epartment', 'description' => 'Toggl work', 'start' => gmdate('Y-m-d H:i', time() - 600)]);
    $data = timerData($this->home, 'private');

    $left = $data->leave();

    expect($left['closed'])->toHaveCount(1)
        ->and(Tool::client($this->home)->call('timer.list', ['workspace' => 'private'])['running'])->toBe([])
        ->and(Tool::client($this->home)->call('timer.list', ['workspace' => 'epartment'])['running'])->toHaveCount(1);
});

it('loads again when the minute changes, and not before', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:30:05'));
    $data = timerData($this->home, 'private');

    $same = $data->tick();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 10:31:00'));
    $next = $data->tick();
    CarbonImmutable::setTestNow();

    expect($same)->toBeFalse()->and($next)->toBeTrue();
});

it('says it needs a terminal', function (): void {
    $tui = Tool::cli($this->home, ['tui']);

    expect($tui->getExitCode())->toBe(1)
        ->and($tui->getErrorOutput().$tui->getOutput())->toContain('interactive terminal');
});

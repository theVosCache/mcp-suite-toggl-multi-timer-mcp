<?php

declare(strict_types=1);

use App\TogglMultiTimer\Tui\ApiBackend;
use App\TogglMultiTimer\Tui\TimerData;
use App\TogglMultiTimer\Tui\TimerScreen;
use Carbon\CarbonImmutable;
use PhpTui\Term\Event\CharKeyEvent;
use PhpTui\Term\Event\CodedKeyEvent;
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
    $this->toggl = new FakeToggl($this->home, ['tgl_token_value_1234' => 100],
        ['100' => [['id' => 1, 'name' => 'Retail Flowers & Plants / FLW - Algemeen']]],
        ['1' => [['id' => 11, 'name' => 'Support (Support - ESA 80)']]],
    );
    Tool::serve($this->home, ['TOGGLMULTITIMER_TOGGL_URL' => $this->toggl->url]);
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'private', 'name' => 'Private', 'booking' => 'local', 'closing_time' => '']);
    $cli->call('workspace.add', ['slug' => 'epartment', 'booking' => 'toggl', 'closing_time' => '']);
    $cli->call('timer.start', ['workspace' => 'private', 'description' => 'Writing the plan', 'start' => gmdate('Y-m-d H:i', time() - 3600)]);
});

it('has a tab per workspace in the order set, then Settings, in mdvrc\'s layout', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));

    $text = screenUntil($viewer, 'Writing the plan');

    expect($text)->toContain('Private ●1')->toContain('epartment')->toContain('Settings')
        ->and(strpos($text, 'Private ●1'))->toBeLessThan(strpos($text, 'epartment'))
        ->and(strpos($text, 'epartment'))->toBeLessThan(strpos($text, 'Settings'))
        ->and($text)->toContain('Running (1)')->toContain('(today)')->toContain('Selected')->toContain('AI activity')
        ->and($text)->toContain('Writing the plan')->toContain('1h 00m')
        ->and($text)->not->toContain('w workspace');
});

it('fits a terminal about 80 wide', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));

    expect(screenUntil($viewer, 'Writing', 80))->toContain('Writing');
});

it('gives the description and Toggl columns the full width, with the Toggl project and task on two lines', function (): void {
    $cli = Tool::client($this->home);
    $cli->call('workspace.token.set', ['slug' => 'epartment', 'token' => 'tgl_token_value_1234']);
    $description = 'Mattech - MAT-291 - Gewenste orderstatussen bij het afronden van een bestelling';
    Tool::client($this->home, 'mcp')->call('timer.start', ['workspace' => 'epartment', 'description' => $description, 'project' => 'Retail Flowers', 'task' => 'Support']);
    $viewer = TimerScreen::viewer(timerData($this->home, 'epartment'));

    $wide = explode("\n", screenUntil($viewer, 'ESA 80)', 220));
    $row = array_key_first(array_filter($wide, fn (string $line): bool => str_contains($line, $description)));

    expect($row)->not->toBeNull()
        ->and($wide[$row])->toContain('Retail Flowers & Plants / FLW - Algemeen')->not->toContain('›')
        ->and($wide[$row + 1])->toContain('› Support (Support - ESA 80)')
        ->and(mb_strpos($wide[$row + 1], '›'))->toBe(mb_strpos($wide[$row], 'Retail'))
        ->and(screenUntil($viewer, 'Mattech', 100))->not->toContain($description);
});

it('opens on the workspace it is given, and on Settings when there is none', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'epartment'));
    expect(screenUntil($viewer, 'Running (0)'))->toContain('Running (0)');

    $empty = $this->home.'/empty';
    mkdir($empty, 0700);
    Tool::serve($empty);
    $viewer = TimerScreen::viewer(timerData($empty));

    expect(screenUntil($viewer, 'n adds'))->toContain('Settings')->toContain('n adds');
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

it('shows another workspace on its tab, and tells the service which one is open', function (): void {
    Tool::client($this->home)->call('timer.start', ['workspace' => 'epartment', 'description' => 'Toggl work', 'start' => gmdate('Y-m-d H:i', time() - 600)]);
    $data = timerData($this->home, 'private');
    $viewer = TimerScreen::viewer($data);
    screenUntil($viewer, 'Writing');

    Keys::press($viewer, KeyCode::Tab);
    $text = screenUntil($viewer, 'Toggl work');

    expect($data->workspace)->toBe('epartment')
        ->and($text)->not->toContain('Writing the plan');

    $left = $data->leave();

    expect($left['closed'])->toHaveCount(1)
        ->and(Tool::client($this->home)->call('timer.list', ['workspace' => 'epartment'])['running'])->toBe([])
        ->and(Tool::client($this->home)->call('timer.list', ['workspace' => 'private'])['running'])->toHaveCount(1);
});

it('stops nothing when it is closed on Settings', function (): void {
    $data = timerData($this->home, 'private');
    $viewer = TimerScreen::viewer($data);
    screenUntil($viewer, 'Writing');

    Keys::press($viewer, KeyCode::BackTab);
    screenUntil($viewer, 'Workspaces');

    expect($data->workspace)->toBeNull()
        ->and($data->leave()['closed'])->toBe([])
        ->and(Tool::client($this->home)->call('timer.list', ['workspace' => 'private'])['running'])->toHaveCount(1);
});

it('shows the AI calls of the open workspace only', function (): void {
    $ai = Tool::client($this->home, 'mcp', ['name' => 'claude-code']);
    $ai->call('timer.start', ['workspace' => 'epartment', 'description' => 'By the AI']);
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));

    $private = screenUntil($viewer, 'Writing');
    Keys::press($viewer, KeyCode::Tab);
    $epartment = screenUntil($viewer, 'claude-code');

    expect($private)->not->toContain('claude-code')
        ->and($epartment)->toContain('claude-code')->toContain('timer_start');
});

it('adds a workspace in Settings and shows its tab at once', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));
    screenUntil($viewer, 'Writing');
    Keys::press($viewer, KeyCode::BackTab);
    screenUntil($viewer, 'Workspaces');

    Keys::type($viewer, 'n');
    Keys::type($viewer, 'home');
    Keys::press($viewer, KeyCode::Tab);
    Keys::type($viewer, 'Home');
    Keys::press($viewer, KeyCode::Tab);
    Keys::press($viewer, KeyCode::Right);
    submit($viewer);
    $text = screenUntil($viewer, ' Home ');

    expect($text)->toContain(' Home ')
        ->and(strpos($text, ' Home '))->toBeLessThan(strpos($text, 'Settings'))
        ->and(array_column(Tool::client($this->home)->call('workspace.list')['workspaces'], 'slug'))->toBe(['private', 'epartment', 'home'])
        ->and($viewer->activeTab()->title())->toBe('Settings');
});

it('moves a workspace in Settings, and the tabs follow', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));
    screenUntil($viewer, 'Writing');
    Keys::press($viewer, KeyCode::BackTab);
    screenUntil($viewer, 'Workspaces');

    Keys::press($viewer, KeyCode::Down);
    Keys::type($viewer, 'K');
    $text = screenUntil($viewer, 'Moved epartment');

    expect(strpos($text, 'epartment'))->toBeLessThan(strpos($text, 'Private'))
        ->and(array_column(Tool::client($this->home)->call('workspace.list')['workspaces'], 'slug'))->toBe(['epartment', 'private'])
        ->and($viewer->activeTab()->title())->toBe('Settings');

    $viewer->handle(CodedKeyEvent::new(KeyCode::Down, KeyModifiers::SHIFT));
    expect(array_column(Tool::client($this->home)->call('workspace.list')['workspaces'], 'slug'))->toBe(['private', 'epartment']);
});

it('sets a token typed hidden, and never draws it', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));
    Keys::press($viewer, KeyCode::BackTab);
    screenUntil($viewer, 'epartment');
    Keys::press($viewer, KeyCode::Down);

    Keys::type($viewer, 'k');
    Keys::type($viewer, 'tgl_token_value_1234');
    $typing = Render::text($viewer->build(), 120, 30);
    submit($viewer);
    $text = screenUntil($viewer, 'token set');

    expect($typing)->not->toContain('tgl_token_value_1234')
        ->and($text)->toContain('token set')->not->toContain('tgl_token_value_1234');
});

it('asks no Toggl workspace id when adding or changing a workspace, as mdvrc timers', function (): void {
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));
    Keys::press($viewer, KeyCode::BackTab);
    screenUntil($viewer, 'epartment');
    Keys::press($viewer, KeyCode::Down);

    Keys::type($viewer, 'e');
    $edit = Render::text($viewer->build(), 120, 30);
    Keys::press($viewer, KeyCode::Esc);
    Keys::type($viewer, 'n');
    $add = Render::text($viewer->build(), 120, 30);

    expect($edit)->toContain('Change epartment')->not->toContain('Toggl workspace')
        ->and($add)->toContain('Add a workspace')->not->toContain('Toggl workspace');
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

it('lists a day\'s stopped timers newest first, while the service keeps giving them oldest first', function (): void {
    $yesterday = CarbonImmutable::now('UTC')->subDay()->format('Y-m-d');
    $cli = Tool::client($this->home);
    foreach (['Middle' => '10:00', 'Late' => '14:00', 'Early' => '08:00'] as $description => $start) {
        $cli->call('timer.log', ['workspace' => 'private', 'description' => $description, 'start' => "{$yesterday} {$start}", 'end' => "{$yesterday} ".substr($start, 0, 2).':30']);
    }
    $viewer = TimerScreen::viewer(timerData($this->home, 'private'));
    screenUntil($viewer, 'Writing');

    Keys::press($viewer, KeyCode::Left);
    $text = screenUntil($viewer, 'Early');

    expect(strpos($text, 'Writing'))->toBeLessThan(strpos($text, 'Late'))
        ->and(strpos($text, 'Late'))->toBeLessThan(strpos($text, 'Middle'))
        ->and(strpos($text, 'Middle'))->toBeLessThan(strpos($text, 'Early'))
        ->and(array_column($cli->call('timer.list', ['workspace' => 'private', 'date' => $yesterday])['stopped'], 'description'))->toBe(['Early', 'Middle', 'Late']);
});

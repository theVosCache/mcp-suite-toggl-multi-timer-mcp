<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;
use Tests\Support\Processes as Tool;

beforeEach(function (): void {
    Tool::serve($this->home);
    $cli = Tool::client($this->home);
    $cli->call('workspace.add', ['slug' => 'private', 'booking' => 'local', 'closing_time' => '']);
    $cli->call('workspace.add', ['slug' => 'other', 'booking' => 'local', 'closing_time' => '']);
    $ago = gmdate('Y-m-d H:i', time() - 600);
    $cli->call('timer.start', ['workspace' => 'private', 'description' => 'Private work', 'start' => $ago]);
    $cli->call('timer.start', ['workspace' => 'other', 'description' => 'Other work', 'start' => $ago]);
});

function runningOf(string $home, string $workspace): int
{
    return count(Tool::client($home)->call('timer.list', ['workspace' => $workspace])['running']);
}

it('stops and books the shown workspace\'s timers when its last screen leaves, and only those', function (): void {
    $tui = Tool::client($this->home, 'tui');
    $tui->call('tui.show', ['workspace' => 'private']);

    $left = $tui->call('tui.leave');

    expect($left['closed'])->toHaveCount(1)
        ->and($left['closed'][0]['outcome'])->toContain('booked')
        ->and(runningOf($this->home, 'private'))->toBe(0)
        ->and(runningOf($this->home, 'other'))->toBe(1);
});

it('stops nothing while another screen still shows the workspace', function (): void {
    $first = Tool::client($this->home, 'tui');
    $second = Tool::client($this->home, 'tui');
    $first->call('tui.show', ['workspace' => 'private']);
    $second->call('tui.show', ['workspace' => 'private']);

    $left = $first->call('tui.leave');

    expect($left['closed'])->toBe([])
        ->and($left['still_shown'])->toBeTrue()
        ->and(runningOf($this->home, 'private'))->toBe(1)
        ->and($second->call('tui.leave')['closed'])->toHaveCount(1);
});

it('stops the workspace\'s timers when a screen goes away without leaving (a killed terminal)', function (): void {
    $script = sprintf(
        '<?php require %s; $c = new TheVosCache\McpSuite\Service\Client\ServiceClient(%s, ["client" => "tui", "name" => "t"], 1); $c->call("tui.show", ["workspace" => "private"]); echo "shown\n"; sleep(30);',
        var_export(dirname(__DIR__, 4).'/vendor/autoload.php', true),
        var_export(Tool::socket($this->home), true),
    );
    file_put_contents($this->home.'/tui.php', $script);
    $tui = new Process([PHP_BINARY, $this->home.'/tui.php']);
    $tui->start();
    Tool::waitFor(fn (): bool => str_contains($tui->getOutput(), 'shown'), 5);

    $tui->signal(SIGKILL);
    $tui->wait();

    expect(Tool::waitFor(fn (): bool => runningOf($this->home, 'private') === 0, 3))->toBeTrue()
        ->and(runningOf($this->home, 'other'))->toBe(1);
});

it('moves a screen to another workspace without stopping the first one\'s timers', function (): void {
    $tui = Tool::client($this->home, 'tui');
    $tui->call('tui.show', ['workspace' => 'private']);

    $tui->call('tui.show', ['workspace' => 'other']);

    expect(runningOf($this->home, 'private'))->toBe(1);
});

it('stops the timers of the workspace open when the screen leaves, after switching tabs', function (): void {
    $tui = Tool::client($this->home, 'tui');
    $tui->call('tui.show', ['workspace' => 'private']);
    $tui->call('tui.show', ['workspace' => 'other']);

    $left = $tui->call('tui.leave');

    expect($left['closed'])->toHaveCount(1)
        ->and(runningOf($this->home, 'other'))->toBe(0)
        ->and(runningOf($this->home, 'private'))->toBe(1);
});

it('stops nothing when the screen leaves on Settings (no workspace open)', function (): void {
    $tui = Tool::client($this->home, 'tui');
    $tui->call('tui.show', ['workspace' => 'private']);
    $tui->call('tui.show', []);

    $left = $tui->call('tui.leave');

    expect($left['closed'])->toBe([])
        ->and(runningOf($this->home, 'private'))->toBe(1)
        ->and(runningOf($this->home, 'other'))->toBe(1);
});

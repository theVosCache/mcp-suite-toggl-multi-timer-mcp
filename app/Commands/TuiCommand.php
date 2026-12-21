<?php

declare(strict_types=1);

namespace App\Commands;

use App\TogglMultiTimer\Tui\ApiBackend;
use App\TogglMultiTimer\Tui\TimerScreen;
use Illuminate\Console\Command;
use TheVosCache\McpSuite\Common\Home\HomeFolder;
use TheVosCache\McpSuite\Service\Server\ServiceDefinition;
use TheVosCache\McpSuite\Tui\TerminalRunner;
use TheVosCache\McpSuite\Tui\TimingLog;

final class TuiCommand extends Command
{
    protected $signature = 'tui {workspace? : The workspace whose tab opens first}';

    protected $description = 'The timer screen: a tab per workspace, and Settings. Closing it stops the timers of the workspace whose tab is open';

    public function handle(ServiceDefinition $definition, HomeFolder $home): int
    {
        if (! TerminalRunner::isInteractive()) {
            $this->error('The timer screen needs an interactive terminal.');

            return self::FAILURE;
        }

        TimingLog::defaults('TOGGLMULTITIMER', $home->path);
        $argument = $this->argument('workspace');
        $data = TimerScreen::data(new ApiBackend($definition->client(['client' => 'tui', 'name' => 'togglmultitimer tui'])), is_string($argument) ? $argument : null);
        $data->start();
        TimerScreen::viewer($data, TimingLog::fromEnvironment())->run(new TerminalRunner);

        // Closing the screen stops the timers of the workspace whose tab is open, unless another screen has it open
        // (decision 9, as set on 2026-12-21).
        // A screen that dies without this (a closed terminal) is noticed by the service, which does the same.
        $left = $data->leave();
        foreach ($left['closed'] ?? [] as $closed) {
            $this->line("{$closed['id']} {$closed['description']}: {$closed['outcome']}");
        }
        if (($left['still_shown'] ?? false) === true) {
            $this->line("Another timer screen has {$data->workspace} open: its timers keep running.");
        }

        return self::SUCCESS;
    }
}

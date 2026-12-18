<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui;

use App\TogglMultiTimer\Tui\Tabs\TimersTab;
use App\TogglMultiTimer\Tui\Tabs\WorkspacesTab;
use TheVosCache\McpSuite\Tui\StatusMessage;
use TheVosCache\McpSuite\Tui\TabbedViewer;
use TheVosCache\McpSuite\Tui\TimingLog;

/**
 * The tabs of `togglmultitimer tui`: the timers of one workspace, and the workspaces.
 */
final class TimerScreen
{
    public static function viewer(TimerData $data, ?TimingLog $timing = null): TabbedViewer
    {
        return new TabbedViewer(
            fn (): string => 'TogglMultiTimerMcp'.($data->workspace === null ? '' : " · {$data->workspace}"),
            fn (): array => [new TimersTab($data), new WorkspacesTab($data)],
            $data->message,
            $timing,
        );
    }

    public static function data(Backend $backend, ?string $workspace = null): TimerData
    {
        return new TimerData($backend, new StatusMessage, $workspace);
    }
}

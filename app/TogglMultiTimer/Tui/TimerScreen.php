<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui;

use App\TogglMultiTimer\Tui\Tabs\SettingsTab;
use App\TogglMultiTimer\Tui\Tabs\WorkspaceTab;
use PhpTui\Term\Event\CodedKeyEvent;
use PhpTui\Term\KeyCode;
use TheVosCache\McpSuite\Tui\StatusMessage;
use TheVosCache\McpSuite\Tui\TabbedViewer;
use TheVosCache\McpSuite\Tui\TimingLog;

/**
 * `togglmultitimer tui`: a tab per workspace, in the order set in Settings, then Settings. The tab that is open is
 * the workspace the service is told about (closing the screen stops its timers). When workspaces are added, removed
 * or moved the tabs are built again, and the open tab stays open where it still exists.
 */
final class TimerScreen
{
    public static function viewer(TimerData $data, ?TimingLog $timing = null): TabbedViewer
    {
        /** @var array<string, WorkspaceTab> $tabs kept, so a tab keeps its selection when the tabs are built again */
        $tabs = [];
        $settings = new SettingsTab($data);
        $viewer = new TabbedViewer('TogglMultiTimerMcp', function () use ($data, &$tabs, $settings): array {
            $kept = [];
            foreach ($data->slugs() as $slug) {
                $kept[$slug] = $tabs[$slug] ?? new WorkspaceTab($data, $slug);
            }
            $tabs = $kept;

            return [...array_values($tabs), $settings];
        }, $data->message, $timing);

        $built = $data->slugs();
        self::open($viewer, $data->workspace === null ? count($built) : (int) array_search($data->workspace, $built, true));

        $data->follow(function () use ($viewer, $data, &$built): void {
            $active = $viewer->activeTab();
            if ($data->slugs() !== $built && ! $active->isEditing()) {
                $open = $active instanceof WorkspaceTab ? $active->slug : null;
                $viewer->rebuildTabs();
                $built = $data->slugs();
                $at = $open === null ? false : array_search($open, $built, true);
                self::open($viewer, $at === false ? ($open === null ? count($built) : 0) : $at);
                $active = $viewer->activeTab();
            }
            $data->show($active instanceof WorkspaceTab ? $active->slug : null);
        });

        return $viewer;
    }

    public static function data(Backend $backend, ?string $workspace = null): TimerData
    {
        return new TimerData($backend, new StatusMessage, $workspace);
    }

    /**
     * Makes the tab at $index the open one. The viewer has no way to pick a tab but the Tab key, so it is pressed.
     */
    private static function open(TabbedViewer $viewer, int $index): void
    {
        for ($tries = 0; $viewer->activeIndex() !== $index && $tries < 100; $tries++) {
            $viewer->handle(CodedKeyEvent::new($viewer->activeIndex() < $index ? KeyCode::Tab : KeyCode::BackTab));
        }
    }
}

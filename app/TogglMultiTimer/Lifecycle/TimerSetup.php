<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Lifecycle;

use DateTimeZone;
use Illuminate\Console\Command;
use TheVosCache\McpSuite\Common\Setup\Setting;
use TheVosCache\McpSuite\Common\Setup\SetupDefinition;

/**
 * What `togglmultitimer setup` asks: the time zone. Workspaces and their Toggl tokens are set up with the
 * `workspace:*` commands or the TUI, never in the .env.
 */
final class TimerSetup implements SetupDefinition
{
    public function settings(): array
    {
        return [
            new Setting(
                'TOGGLMULTITIMER_TIMEZONE',
                'timezone',
                'Your time zone, for the times togglmultitimer shows and reads (empty: the system zone)',
                default: '',
                check: fn (string $zone): ?string => $zone === '' || in_array($zone, DateTimeZone::listIdentifiers(), true)
                    ? null
                    : "'{$zone}' is not a time zone, such as Europe/Amsterdam.",
            ),
        ];
    }

    /**
     * Nothing to install: the first command or MCP call starts the service, and it keeps running (no launchd agent).
     */
    public function afterSetup(Command $command): bool
    {
        $command->info('The first command or MCP call starts the service. Add a workspace with `togglmultitimer workspace:add`.');

        return true;
    }

    /**
     * The service needs no settings of its own.
     */
    public function allowedBeforeSetup(): array
    {
        return ['serve:start', 'serve:stop'];
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer;

use Phar;
use TheVosCache\McpSuite\Common\Tool;

/**
 * Who this tool is, for the shared packages: the command name, the home folder (~/.togglmultitimer), the settings
 * prefix (TOGGLMULTITIMER_) and where its releases come from.
 */
final class TogglMultiTimer
{
    public const string NAME = 'togglmultitimer';

    public static function tool(): Tool
    {
        return new Tool(
            self::NAME,
            displayName: 'TogglMultiTimerMcp',
            repository: 'theVosCache/mcp-suite-toggl-multi-timer-mcp',
            asset: self::NAME,
        );
    }

    /**
     * How to run this tool again (to start the service): the PHAR, or php with the checkout's entry script.
     *
     * @return list<string>
     */
    public static function command(): array
    {
        $phar = Phar::running(false);

        return $phar !== '' ? [$phar] : [PHP_BINARY, base_path(self::NAME)];
    }
}

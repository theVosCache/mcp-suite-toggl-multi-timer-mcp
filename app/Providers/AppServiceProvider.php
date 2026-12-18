<?php

declare(strict_types=1);

namespace App\Providers;

use App\TogglMultiTimer\Lifecycle\StopServiceAfterUpdate;
use App\TogglMultiTimer\Lifecycle\TimerSetup;
use App\TogglMultiTimer\Mcp\Session\McpSession;
use App\TogglMultiTimer\Server\Logs\ServiceLog;
use App\TogglMultiTimer\Server\ServiceState;
use App\TogglMultiTimer\Server\TogglMultiTimerService;
use App\TogglMultiTimer\TogglMultiTimer;
use Illuminate\Support\ServiceProvider;
use TheVosCache\McpSuite\Common\Home\HomeFolder;
use TheVosCache\McpSuite\Common\Secrets\SecretStore;
use TheVosCache\McpSuite\Common\Setup\SetupDefinition;
use TheVosCache\McpSuite\Common\Tool;
use TheVosCache\McpSuite\Common\Update\AfterUpdate;
use TheVosCache\McpSuite\Service\Server\ServiceDefinition;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance(Tool::class, TogglMultiTimer::tool());
        $this->app->bind(SetupDefinition::class, TimerSetup::class);
        $this->app->bind(AfterUpdate::class, StopServiceAfterUpdate::class);

        $this->app->singleton(ServiceState::class, function (): ServiceState {
            $home = $this->app->make(HomeFolder::class);

            return new ServiceState(
                $home->path,
                SecretStore::inFolder($home->path, TogglMultiTimer::NAME, TogglMultiTimer::NAME.' workspace:token <slug> --forget'),
                new ServiceLog($home->in('log', 'togglmultitimer.log')),
                (string) config('togglmultitimer.toggl_url'),
            );
        });
        $this->app->singleton(McpSession::class);
        $this->app->singleton(ServiceDefinition::class, fn (): TogglMultiTimerService => new TogglMultiTimerService(
            $this->app->make(ServiceState::class),
            (string) config('app.version'),
        ));
    }
}

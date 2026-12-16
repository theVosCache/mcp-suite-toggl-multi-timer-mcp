<?php

declare(strict_types=1);

namespace App\Providers;

use App\Setup\TimerSetup;
use App\TogglMultiTimer;
use Illuminate\Support\ServiceProvider;
use TheVosCache\McpSuite\Common\Setup\SetupDefinition;
use TheVosCache\McpSuite\Common\Tool;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->instance(Tool::class, TogglMultiTimer::tool());
        $this->app->bind(SetupDefinition::class, TimerSetup::class);
    }
}

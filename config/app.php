<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use TheVosCache\McpSuite\Common\CommonServiceProvider;
use TheVosCache\McpSuite\Service\ServiceServiceProvider;

return [

    'name' => 'togglmultitimer',

    // A checkout: the git version; the built PHAR: the version `togglmultitimer build` worked out.
    'version' => app('git.version'),

    'env' => 'development',

    // Laravel Zero does not discover package providers: they are listed here.
    'providers' => [
        AppServiceProvider::class,
        CommonServiceProvider::class,
        ServiceServiceProvider::class,
        // laravel/mcp validates requests with Laravel's validator, which Laravel Zero does not register by itself.
        TranslationServiceProvider::class,
        ValidationServiceProvider::class,
    ],

];

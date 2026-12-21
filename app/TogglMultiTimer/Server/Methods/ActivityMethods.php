<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Methods;

use App\TogglMultiTimer\Server\ServiceState;
use TheVosCache\McpSuite\Service\Server\Call;
use TheVosCache\McpSuite\Service\Server\Handler;

/**
 * activity.list: the AI calls kept for one workspace, oldest first.
 */
final readonly class ActivityMethods implements Handler
{
    public function __construct(private ServiceState $state) {}

    public function methods(): array
    {
        return ['activity.list'];
    }

    public function handle(Call $call): array
    {
        return ['activity' => $this->state->activity->of($this->state->workspaceOf($call)->slug)];
    }
}

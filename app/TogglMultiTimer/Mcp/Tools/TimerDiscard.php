<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('timer_discard')]
#[Description('Remove a timer of this session\'s workspace that the user named and asked to remove. A timer booked in Toggl cannot be removed here (the user deletes the entry in Toggl).')]
#[IsReadOnly(false)]
#[IsDestructive]
final class TimerDiscard extends TimerTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()->description('The timer, such as tm-k7q2m4.')->required()];
    }

    protected function method(): string
    {
        return 'timer.discard';
    }

    protected function passes(): array
    {
        return ['id'];
    }
}

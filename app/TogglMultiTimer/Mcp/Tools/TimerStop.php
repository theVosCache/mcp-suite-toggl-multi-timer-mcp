<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('timer_stop')]
#[Description('Stop a running timer of this session\'s workspace that the user named: now, or at the end the user gave. It is booked at once when its workspace can (locally, or into Toggl with a project and task); the answer says how it went and which timers ran at the same time.')]
#[IsReadOnly(false)]
final class TimerStop extends TimerTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The timer, such as tm-k7q2m4.')->required(),
            'end' => $schema->string()->description('HH:MM today, or a date and time; after the start. Default: now.'),
        ];
    }

    protected function method(): string
    {
        return 'timer.stop';
    }

    protected function passes(): array
    {
        return ['id', 'end'];
    }
}

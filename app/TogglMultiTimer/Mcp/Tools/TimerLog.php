<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('timer_log')]
#[Description('Log time that already happened in this session\'s workspace, without running a timer: a start and an end in one call, only when the user asks for it. It is booked like a stopped timer (in a Toggl workspace: with a Toggl project and task).')]
#[IsReadOnly(false)]
final class TimerLog extends TimerTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'description' => $schema->string()->description('One line, 3 to 200 characters, no markdown.')->required(),
            'start' => $schema->string()->description('HH:MM today, or a date and time (local time).')->required(),
            'end' => $schema->string()->description('HH:MM today, or a date and time; after the start, not in the future.')->required(),
            ...$this->projectAndTask($schema),
        ];
    }

    protected function method(): string
    {
        return 'timer.log';
    }

    protected function passes(): array
    {
        return ['description', 'start', 'end', 'project', 'project_id', 'task', 'task_id', 'billable'];
    }
}

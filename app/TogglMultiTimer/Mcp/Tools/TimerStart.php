<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('timer_start')]
#[Description('Start a timer in this session\'s workspace, only when the user asks for one. It returns the timer\'s id (tm-…): keep it, timer_update and timer_stop need it. Other timers keep running. The start is now unless the user said when they began (HH:MM today, or a date and time; never in the future). In a Toggl workspace give the Toggl project and task when you know them (check with toggl_projects); they are needed to book the timer when it stops and can be added later with timer_update. The description is one plain line, such as "Lankhorst - LAN-1200 - Stock sync fixed".')]
#[IsReadOnly(false)]
final class TimerStart extends TimerTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'description' => $schema->string()->description('One line, 3 to 200 characters, no markdown.')->required(),
            'start' => $schema->string()->description('When it started: HH:MM today, or a date and time (local time). Default: now.'),
            ...$this->projectAndTask($schema),
        ];
    }

    protected function method(): string
    {
        return 'timer.start';
    }

    protected function passes(): array
    {
        return ['description', 'start', 'project', 'project_id', 'task', 'task_id', 'billable'];
    }
}

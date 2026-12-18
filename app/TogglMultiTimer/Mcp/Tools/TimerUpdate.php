<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('timer_update')]
#[Description('Change a timer of this session\'s workspace that the user named: its description, start, end (a stopped timer only), project, task or billable. A new project without a task drops the old task. A timer booked in Toggl is changed in Toggl too and keeps a project and task.')]
#[IsReadOnly(false)]
final class TimerUpdate extends TimerTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The timer, such as tm-k7q2m4.')->required(),
            'description' => $schema->string()->description('One line, 3 to 200 characters, no markdown.'),
            'start' => $schema->string()->description('HH:MM today, or a date and time.'),
            'end' => $schema->string()->description('Only for a stopped timer: HH:MM today, or a date and time.'),
            ...$this->projectAndTask($schema),
        ];
    }

    protected function method(): string
    {
        return 'timer.update';
    }

    protected function passes(): array
    {
        return ['id', 'description', 'start', 'end', 'project', 'project_id', 'task', 'task_id', 'billable'];
    }
}

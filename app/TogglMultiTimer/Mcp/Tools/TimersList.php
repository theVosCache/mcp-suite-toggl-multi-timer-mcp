<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('timers_list')]
#[Description('The running timers of this session\'s workspace and one day\'s stopped timers (default today), with local times, durations and booking. `total` adds every stopped timer; `tracked` is clock time with overlap counted once, and `overlap` the minutes counted more than once: for display only, never book `tracked`.')]
#[IsReadOnly]
final class TimersList extends TimerTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['date' => $schema->string()->description('The day, YYYY-MM-DD. Default: today.')];
    }

    protected function method(): string
    {
        return 'timer.list';
    }

    protected function passes(): array
    {
        return ['date'];
    }
}

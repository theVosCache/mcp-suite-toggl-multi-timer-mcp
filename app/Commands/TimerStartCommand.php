<?php

declare(strict_types=1);

namespace App\Commands;

final class TimerStartCommand extends ToolCommand
{
    protected $signature = 'timer:start {workspace : The workspace} {description : One plain line}
        {--start= : HH:MM (today) or a date and time; default now}
        {--project= : The Toggl project (name or id)}
        {--task= : The Toggl task (name or id)}';

    protected $description = 'Start a timer';

    public function handle(): int
    {
        $params = ['workspace' => (string) $this->argument('workspace'), 'description' => (string) $this->argument('description')];
        foreach (['start', 'project', 'task'] as $option) {
            if ($this->option($option) !== null) {
                $params[$option] = (string) $this->option($option);
            }
        }
        $answer = $this->callService('timer.start', $params);
        if ($answer === null) {
            return self::FAILURE;
        }
        $this->info("Started {$answer['timer']['id']} in {$answer['timer']['workspace']}.");
        foreach ($answer['warnings'] ?? [] as $warning) {
            $this->warn($warning);
        }

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Commands;

final class TimerStopCommand extends ToolCommand
{
    protected $signature = 'timer:stop {workspace : The workspace} {id : The timer, such as tm-k7q2m4}
        {--end= : HH:MM (today) or a date and time; default now}';

    protected $description = 'Stop a timer (and book it when its workspace can)';

    public function handle(): int
    {
        $params = ['workspace' => (string) $this->argument('workspace'), 'id' => (string) $this->argument('id')];
        if ($this->option('end') !== null) {
            $params['end'] = (string) $this->option('end');
        }
        $answer = $this->callService('timer.stop', $params);
        if ($answer === null) {
            return self::FAILURE;
        }
        $timer = $answer['timer'];
        $this->info("Stopped {$timer['id']} after {$timer['duration']}: ".TimerListCommand::bookingText($timer['booking']).'.');
        foreach ($answer['warnings'] ?? [] as $warning) {
            $this->warn($warning);
        }

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Commands;

use DateTimeImmutable;
use TheVosCache\McpSuite\Common\Time\LocalTime;

final class TimerListCommand extends ToolCommand
{
    protected $signature = 'timer:list {workspace : The workspace} {--date= : YYYY-MM-DD (default today)} {--json : As JSON}';

    protected $description = 'List a workspace\'s running timers and one day';

    /**
     * @param  array<string, mixed>  $booking
     */
    public static function bookingText(array $booking): string
    {
        return match ($booking['status'] ?? '') {
            'booked' => isset($booking['sync_error']) ? 'booked, change not sent' : 'booked'.(($booking['target'] ?? '') === 'local' ? ' here' : ' in Toggl'),
            'failed' => 'booking failed: '.($booking['error'] ?? ''),
            'running' => 'running',
            default => 'not booked: '.($booking['why'] ?? ''),
        };
    }

    public function handle(): int
    {
        $params = ['workspace' => (string) $this->argument('workspace')];
        if ($this->option('date') !== null) {
            $params['date'] = (string) $this->option('date');
        }
        $list = $this->callService('timer.list', $params);
        if ($list === null) {
            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->json($list);

            return self::SUCCESS;
        }
        $time = fn (?string $iso): string => $iso === null ? '' : LocalTime::format(new DateTimeImmutable($iso), 'H:i');
        $project = fn (array $timer): string => trim(($timer['project']['name'] ?? '').' / '.($timer['task']['name'] ?? ''), ' /');

        $this->line("Running in {$list['workspace']}:");
        if ($list['running'] === []) {
            $this->line('  none');
        }
        foreach ($list['running'] as $timer) {
            $this->line("  {$timer['id']}  {$time($timer['started_at'])}  {$timer['duration']}  {$timer['description']}  {$project($timer)}");
        }
        $this->line("{$list['day']}:");
        foreach ($list['stopped'] as $timer) {
            $this->line("  {$timer['id']}  {$time($timer['started_at'])}-{$time($timer['stopped_at'])}  {$timer['duration']}  {$timer['description']}  {$project($timer)}  ".self::bookingText($timer['booking']));
        }
        $this->line("Total: {$list['total']}, booked: {$list['booked']}. Tracked: {$list['tracked']}".($list['overlap'] === '0m' ? '' : " ({$list['overlap']} overlap)"));

        return self::SUCCESS;
    }
}

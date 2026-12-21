<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server;

use Carbon\CarbonImmutable;

/**
 * The AI calls the timer screen shows per workspace (decision 3, 2026-12-21): the last 50 of each workspace, in
 * memory only, gone when the service stops. An entry holds who called, the method, the outcome and the timer it
 * was about; never the arguments or the answer.
 */
final class Activity
{
    public const int KEEP = 50;

    /** @var array<string, list<array{at: string, client: string, method: string, outcome: string, timer: ?string}>> */
    private array $entries = [];

    public function record(string $workspace, string $client, string $method, string $outcome, ?string $timer = null): void
    {
        $this->entries[$workspace][] = [
            'at' => CarbonImmutable::now()->toIso8601String(),
            'client' => $client,
            'method' => $method,
            'outcome' => $outcome,
            'timer' => $timer,
        ];
        $this->entries[$workspace] = array_slice($this->entries[$workspace], -self::KEEP);
    }

    /**
     * @return list<array{at: string, client: string, method: string, outcome: string, timer: ?string}> oldest first
     */
    public function of(string $workspace): array
    {
        return $this->entries[$workspace] ?? [];
    }
}

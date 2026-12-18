<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Timers;

use Carbon\CarbonImmutable;

/**
 * One timer of a workspace: running while it has no stop time. Times are UTC, whole minutes. The project and task
 * (Toggl only) are optional; the booking says where and whether it was booked.
 */
final readonly class Timer
{
    public const string BOOKED = 'booked';

    public const string FAILED = 'failed';

    /**
     * @param  array{id: int|null, name: string|null}|null  $project
     * @param  array{id: int|null, name: string|null}|null  $task
     */
    public function __construct(
        public string $id,
        public string $workspace,
        public string $description,
        public CarbonImmutable $startedAt,
        public ?CarbonImmutable $stoppedAt = null,
        public ?array $project = null,
        public ?array $task = null,
        public ?bool $billable = null,
        public string $client = 'you',
        public ?string $bookingStatus = null,
        public ?string $bookingTarget = null,
        public ?int $entryId = null,
        public ?int $togglWorkspaceId = null,
        public ?string $bookingError = null,
        public ?string $syncError = null,
        public ?CarbonImmutable $bookedAt = null,
        public ?CarbonImmutable $createdAt = null,
        public ?CarbonImmutable $updatedAt = null,
    ) {}

    public function isRunning(): bool
    {
        return ! $this->stoppedAt instanceof CarbonImmutable;
    }

    public function isBooked(): bool
    {
        return $this->bookingStatus === self::BOOKED;
    }

    public function isBookedInToggl(): bool
    {
        return $this->isBooked() && $this->bookingTarget === 'toggl';
    }

    public function bookingFailed(): bool
    {
        return $this->bookingStatus === self::FAILED;
    }

    /** Booked in Toggl, but the last change made here did not reach it. */
    public function needsSync(): bool
    {
        return $this->isBookedInToggl() && $this->syncError !== null;
    }

    /** It has what Toggl needs: a project and a task, both with an id. */
    public function hasTogglTask(): bool
    {
        return ($this->project['id'] ?? null) !== null && ($this->task['id'] ?? null) !== null;
    }

    /** Whole minutes from the start to the stop, or to $now while it runs. */
    public function minutes(CarbonImmutable $now): int
    {
        $end = $this->stoppedAt ?? $now;

        return max(0, intdiv($end->getTimestamp() - $this->startedAt->getTimestamp(), 60));
    }

    public static function duration(int $minutes): string
    {
        return $minutes < 60 ? $minutes.'m' : intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    /**
     * A copy with these fields changed (names as in the constructor).
     *
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}

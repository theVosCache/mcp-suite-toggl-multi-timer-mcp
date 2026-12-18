<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Timers;

use RuntimeException;

/**
 * A timer request that cannot be done, as a plain sentence for the user or the AI.
 */
final class TimerProblem extends RuntimeException
{
    public function __construct(string $message, public readonly bool $notFound = false)
    {
        parent::__construct($message);
    }

    public static function notFound(string $id): self
    {
        return new self("There is no timer {$id} in this workspace. timers_list shows them.", true);
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Workspaces;

use RuntimeException;

/**
 * A workspace setting that is not right, or a workspace that is not there, as a plain sentence.
 */
final class WorkspaceProblem extends RuntimeException
{
    public function __construct(string $message, public readonly bool $notFound = false)
    {
        parent::__construct($message);
    }

    public static function notFound(string $slug): self
    {
        return new self("There is no workspace {$slug}.", true);
    }
}

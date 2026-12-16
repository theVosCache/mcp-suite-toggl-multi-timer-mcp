<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Service\Server\ServiceError;

/**
 * The error a service call answered with, as its array (code, message, extra fields); [] when it succeeded.
 *
 * @return array<string, mixed>
 */
function errorOf(callable $call): array
{
    try {
        $call();
    } catch (ServiceError $error) {
        return $error->toArray();
    }

    return [];
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Toggl;

use RuntimeException;

/**
 * Toggl refused or could not be reached, as a plain sentence. Never holds the token.
 */
final class TogglError extends RuntimeException {}

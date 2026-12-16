<?php

declare(strict_types=1);

namespace App\Commands;

final class WorkspaceTokenCommand extends ToolCommand
{
    protected $signature = 'workspace:token {slug : The workspace}
        {--stdin : Read the token from stdin instead of asking}
        {--forget : Forget the token}';

    protected $description = 'Set a workspace\'s Toggl API token (asked hidden; never shown again), or forget it';

    public function handle(): int
    {
        $slug = (string) $this->argument('slug');
        if ($this->option('forget')) {
            if ($this->callService('workspace.token.forget', ['slug' => $slug]) === null) {
                return self::FAILURE;
            }
            $this->info("Forgot the Toggl token of {$slug}.");

            return self::SUCCESS;
        }

        // Never an argument or option: those end up in the shell's history.
        $token = $this->option('stdin')
            ? trim((string) stream_get_contents(STDIN))
            : trim((string) $this->secret("The Toggl API token of {$slug} (hidden; Toggl: Profile settings, API Token)"));
        if ($token === '') {
            $this->sayError('No token given; nothing was set.');

            return self::FAILURE;
        }
        $answer = $this->callService('workspace.token.set', ['slug' => $slug, 'token' => $token]);
        sodium_memzero($token);
        if ($answer === null) {
            return self::FAILURE;
        }
        $this->info("Set the Toggl token of {$slug}.");

        return self::SUCCESS;
    }
}

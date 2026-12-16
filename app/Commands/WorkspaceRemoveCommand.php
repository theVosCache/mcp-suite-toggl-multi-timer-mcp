<?php

declare(strict_types=1);

namespace App\Commands;

final class WorkspaceRemoveCommand extends ToolCommand
{
    protected $signature = 'workspace:remove {slug : The workspace} {--yes : Do not ask}';

    protected $description = 'Remove a workspace (its timers are kept; adding the slug again brings them back)';

    public function handle(): int
    {
        $slug = (string) $this->argument('slug');
        if (! $this->option('yes') && ! $this->confirm("Remove workspace {$slug}? Its timers are kept.")) {
            $this->sayError('Nothing was removed.');

            return self::FAILURE;
        }
        if ($this->callService('workspace.remove', ['slug' => $slug]) === null) {
            return self::FAILURE;
        }
        $this->info("Removed workspace {$slug}.");

        return self::SUCCESS;
    }
}

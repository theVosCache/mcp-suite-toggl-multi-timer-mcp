<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use App\TogglMultiTimer\Mcp\Session\McpSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('toggl_projects')]
#[Description('The Toggl projects of this session\'s workspace with their tasks and ids, from the workspace\'s cache (Toggl is asked only for what is missing). `tasks: null` means not fetched yet: search for that one project to get them. Use `refresh` only when the user asks for fresh Toggl data. Not for a workspace that books locally.')]
#[IsReadOnly]
final class TogglProjects extends TimerTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a project\'s name.'),
            'refresh' => $schema->boolean()->description('Check the cache against Toggl first. Only when the user asks for it.'),
        ];
    }

    protected function method(): string
    {
        return 'catalog.search';
    }

    protected function passes(): array
    {
        return ['search'];
    }

    public function handle(Request $request, McpSession $session): Response
    {
        if (filter_var($request->get('refresh'), FILTER_VALIDATE_BOOLEAN)) {
            $refreshed = $this->callService($session, 'catalog.refresh', []);
            if ($refreshed->isError()) {
                return $refreshed;
            }
        }

        return parent::handle($request, $session);
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use App\TogglMultiTimer\Mcp\Session\McpSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[Name('workspaces_list')]
#[Description('The user\'s timer workspaces: slug, name, whether it books into Toggl or locally, whether Toggl is set up, how many timers run, and which one this session uses. Start one with workspace_start before using timers.')]
#[IsReadOnly]
final class WorkspacesList extends Tool
{
    /** @var array<string, mixed>|null */
    protected ?array $meta = ['anthropic/alwaysLoad' => true];

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(McpSession $session): Response
    {
        try {
            $data = $session->call('workspace.list');
        } catch (RuntimeException $exception) {
            return Response::error('The togglmultitimer service could not be reached: '.$exception->getMessage().' Tell the user.');
        }

        return Response::text((string) json_encode(['session_workspace' => $session->workspace, ...$data], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use App\TogglMultiTimer\Mcp\Session\McpSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[Name('workspace_start')]
#[Description('Start a timer workspace in this session; the timer tools then work in it (and only in it). Ask the user which workspace when it is not clear. A second call switches to another workspace. Changes only this session, nothing of the user\'s.')]
#[IsReadOnly(false)]
final class WorkspaceStart extends Tool
{
    /** @var array<string, mixed>|null */
    protected ?array $meta = ['anthropic/alwaysLoad' => true];

    public function schema(JsonSchema $schema): array
    {
        return [
            'workspace' => $schema->string()->description('The workspace\'s slug, from workspaces_list.')->required(),
        ];
    }

    public function handle(Request $request, McpSession $session): Response
    {
        $slug = trim((string) $request->get('workspace'));
        try {
            $workspaces = $session->call('workspace.list')['workspaces'];
        } catch (RuntimeException $exception) {
            return Response::error('The togglmultitimer service could not be reached: '.$exception->getMessage());
        }
        /** @var list<array<string, mixed>> $workspaces */
        $matches = array_values(array_filter($workspaces, fn (array $workspace): bool => $workspace['slug'] === $slug));
        if ($matches === []) {
            return Response::error("There is no workspace '{$slug}'. The workspaces: ".implode(', ', array_column($workspaces, 'slug')).'.');
        }
        $workspace = $matches[0];

        $first = $session->workspace === null;
        $session->workspace = $slug;
        $session->listChanged = $first;

        $booking = $workspace['booking'] === 'toggl'
            ? ($workspace['token_set']
                ? 'It books into Toggl: give a Toggl project and task (toggl_projects lists them) so a stopped timer is booked.'
                : 'It books into Toggl, but its Toggl token is not set yet: timers run, and are booked once the user sets the token.')
            : 'It books locally, without Toggl: timers have no project or task.';

        return Response::text("Workspace {$slug} ({$workspace['name']}) is started in this session; {$workspace['running']} timer(s) run in it. {$booking}"
            .($first ? ' The timer tools are listed now (timers_list, timer_start, timer_log, timer_update, timer_stop, timer_discard, toggl_projects).' : ''));
    }
}

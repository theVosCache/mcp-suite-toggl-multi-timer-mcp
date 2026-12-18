<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp;

use App\TogglMultiTimer\Mcp\Session\McpSession;
use App\TogglMultiTimer\Mcp\Session\SessionListTools;
use App\TogglMultiTimer\Mcp\Tools\TimerDiscard;
use App\TogglMultiTimer\Mcp\Tools\TimerLog;
use App\TogglMultiTimer\Mcp\Tools\TimersList;
use App\TogglMultiTimer\Mcp\Tools\TimerStart;
use App\TogglMultiTimer\Mcp\Tools\TimerStop;
use App\TogglMultiTimer\Mcp\Tools\TimerUpdate;
use App\TogglMultiTimer\Mcp\Tools\TogglProjects;
use App\TogglMultiTimer\Mcp\Tools\WorkspacesList;
use App\TogglMultiTimer\Mcp\Tools\WorkspaceStart;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;

/**
 * togglmultitimer's MCP server, one per AI session (`togglmultitimer mcp`). It starts with the workspace tools; after
 * workspace_start it lists the timer tools too and tells the client (tools/list_changed). Every tool is one call to
 * the service, which the first call starts when it is not running.
 */
final class TimerMcpServer extends Server
{
    public const array TOOLS = [
        WorkspacesList::class,
        WorkspaceStart::class,
        TimersList::class,
        TogglProjects::class,
        TimerStart::class,
        TimerLog::class,
        TimerUpdate::class,
        TimerStop::class,
        TimerDiscard::class,
    ];

    protected string $name = 'togglmultitimer';

    protected string $instructions = <<<'MARKDOWN'
        The user's timers (TogglMultiTimerMcp), kept in workspaces that run side by side. Start a workspace first with
        `workspace_start` (`workspaces_list` shows them; ask the user which one when it is not clear); the timer tools
        then work in that workspace only. A Toggl workspace books a stopped timer into Toggl when it has a Toggl project
        and task (`toggl_projects` lists them); a local workspace books it here, without project or task.

        Start a timer with `timer_start` only when the user asks for one, with a short one-line description. Keep the id
        it returns: `timer_update` changes a timer, `timer_stop` stops it (now, or at the end the user gave),
        `timer_log` logs time that already happened. Never stop, change or discard a timer the user did not name.
        Times are the user's local time: HH:MM means today. Timers stop at the workspace's closing time, when the user's
        timer screen for that workspace closes, and when the service ends. Never set up workspaces or tokens: the user
        does that.
        MARKDOWN;

    protected array $capabilities = [
        self::CAPABILITY_TOOLS => ['listChanged' => true],
    ];

    protected array $tools = self::TOOLS;

    protected function boot(): void
    {
        $this->version = (string) config('app.version');
        $this->addMethod('tools/list', SessionListTools::class);
    }

    /**
     * Remembers the client's name (from initialize, or the `_meta` of a stateless request; shown, never trusted), and
     * after an answer tells the client when its tool list changed.
     */
    protected function handleMessage(JsonRpcRequest $request, ServerContext $context): void
    {
        $session = resolve(McpSession::class);
        $name = $request->method === 'initialize'
            ? ($request->params['clientInfo']['name'] ?? null)
            : ($request->meta()[MetaKey::CLIENT_INFO->value]['name'] ?? null);
        if (is_string($name) && trim($name) !== '') {
            $session->client = mb_substr(trim($name), 0, 60);
        }

        parent::handleMessage($request, $context);

        if ($session->listChanged) {
            $session->listChanged = false;
            $this->transport->send((string) json_encode(['jsonrpc' => '2.0', 'method' => 'notifications/tools/list_changed']));
        }
    }
}

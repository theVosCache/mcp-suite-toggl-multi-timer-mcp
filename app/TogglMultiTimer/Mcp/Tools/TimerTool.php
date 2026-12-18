<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use App\TogglMultiTimer\Mcp\Session\McpSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * A tool that works in the session's workspace: one service call with the session's workspace. Project and task may
 * be given as a name (`project`), an id (`project_id`) or both, which are joined for the service.
 */
abstract class TimerTool extends Tool implements NeedsWorkspace
{
    use CallsService;

    /** The service method this tool calls. */
    abstract protected function method(): string;

    /**
     * The arguments it passes on.
     *
     * @return list<string>
     */
    abstract protected function passes(): array;

    public function handle(Request $request, McpSession $session): Response
    {
        $params = $this->arguments($request, $this->passes());
        foreach (['project', 'task'] as $ref) {
            $id = $request->get($ref.'_id');
            if ($id !== null && $id !== '') {
                $params[$ref] = ['id' => $id, 'name' => $params[$ref] ?? null];
            }
            unset($params[$ref.'_id']);
        }

        return $this->callService($session, $this->method(), $params);
    }

    /**
     * The schema of a project and task, for the tools that take them.
     *
     * @return array<string, mixed>
     */
    protected function projectAndTask(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('The Toggl project: a name ("Client / Project" or a part that matches only one) or an id. Only in a workspace that books into Toggl.'),
            'project_id' => $schema->integer()->description('The Toggl project id; with `project` as well, both must point at the same project.'),
            'task' => $schema->string()->description('The Toggl task of that project: a name or an id.'),
            'task_id' => $schema->integer()->description('The Toggl task id; with `task` as well, both must point at the same task.'),
            'billable' => $schema->boolean()->description('Only when the user says so; default: the project\'s setting.'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Tools;

use App\TogglMultiTimer\Mcp\Session\McpSession;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use RuntimeException;
use TheVosCache\McpSuite\Service\Server\ServiceError;

/**
 * A tool that is one service call. A timer tool adds the session's workspace; before workspace_start it answers with
 * the workspaces to pick from. The service's plain sentences go to the AI as they are.
 */
trait CallsService
{
    /**
     * @param  array<string, mixed>  $params
     */
    protected function callService(McpSession $session, string $method, array $params, bool $inWorkspace = true): Response
    {
        try {
            if ($inWorkspace) {
                if ($session->workspace === null) {
                    return Response::error($this->noWorkspace($session));
                }
                $params = ['workspace' => $session->workspace, ...$params];
            }

            return Response::text((string) json_encode($session->call($method, $params), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (ServiceError $error) {
            return Response::error($error->getMessage());
        } catch (RuntimeException $exception) {
            return Response::error('The togglmultitimer service could not be reached: '.$exception->getMessage().' Tell the user.');
        }
    }

    /**
     * The arguments the AI gave, without empty ones.
     *
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    protected function arguments(Request $request, array $names): array
    {
        $arguments = [];
        foreach ($names as $name) {
            $value = $request->get($name);
            if ($value !== null && $value !== '') {
                $arguments[$name] = $value;
            }
        }

        return $arguments;
    }

    private function noWorkspace(McpSession $session): string
    {
        try {
            $slugs = array_column($session->call('workspace.list')['workspaces'], 'slug');
        } catch (RuntimeException) {
            $slugs = [];
        }

        return 'No workspace is started in this session: call workspace_start first'
            .($slugs === [] ? ' (there are no workspaces yet: the user adds one).' : ' with one of: '.implode(', ', $slugs).'. Ask the user which one when it is not clear.');
    }
}

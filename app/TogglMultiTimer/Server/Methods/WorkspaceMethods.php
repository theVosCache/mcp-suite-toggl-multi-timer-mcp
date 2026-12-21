<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Methods;

use App\TogglMultiTimer\Server\ServiceState;
use App\TogglMultiTimer\Toggl\HttpTogglClient;
use App\TogglMultiTimer\Toggl\TogglError;
use App\TogglMultiTimer\Workspaces\Workspace;
use App\TogglMultiTimer\Workspaces\WorkspaceProblem;
use TheVosCache\McpSuite\Common\Secrets\SecretProblem;
use TheVosCache\McpSuite\Service\Server\Call;
use TheVosCache\McpSuite\Service\Server\Handler;
use TheVosCache\McpSuite\Service\Server\ServiceError;

/**
 * workspace.list (in the user's order), add, update, move, remove and the Toggl token of a workspace. A token goes into the secret store and is
 * never answered, logged or sent in an event: only whether one is set.
 */
final readonly class WorkspaceMethods implements Handler
{
    public function __construct(private ServiceState $state) {}

    public function methods(): array
    {
        return ['workspace.list', 'workspace.add', 'workspace.update', 'workspace.move', 'workspace.remove', 'workspace.token.set', 'workspace.token.forget'];
    }

    public function handle(Call $call): array
    {
        try {
            $result = match ($call->method) {
                'workspace.list' => $this->list(),
                'workspace.add' => $this->add($call),
                'workspace.update' => $this->update($call),
                'workspace.move' => $this->move($call),
                'workspace.remove' => $this->remove($call),
                'workspace.token.set' => $this->setToken($call),
                'workspace.token.forget' => $this->forgetToken($call),
                default => throw ServiceError::notFound("No method {$call->method}."),
            };
        } catch (WorkspaceProblem $problem) {
            throw $problem->notFound ? ServiceError::notFound($problem->getMessage()) : ServiceError::invalid($problem->getMessage());
        } catch (SecretProblem $problem) {
            throw ServiceError::invalid($problem->getMessage());
        }
        $this->state->log->write("{$call->method} by {$call->connection->kind} ok.");

        return $result;
    }

    /**
     * A workspace as clients see it: its settings, whether a token is set (never the token) and how many timers run.
     *
     * @return array<string, mixed>
     */
    public static function describe(Workspace $workspace, ServiceState $state): array
    {
        return [
            ...$workspace->toArray(),
            'token_set' => $state->secrets->has($workspace->tokenName()),
            'running' => $state->runningCount($workspace->slug),
            'quota' => $workspace->booksInToggl() ? $state->quotaOf($workspace) : null,
        ];
    }

    /**
     * @return array{workspaces: list<array<string, mixed>>}
     */
    private function list(): array
    {
        return ['workspaces' => array_map(
            fn (Workspace $workspace): array => self::describe($workspace, $this->state),
            $this->state->workspaces()->all(),
        )];
    }

    /**
     * The tab order of the timer screens: a workspace one place up or down.
     *
     * @return array{workspaces: list<array<string, mixed>>}
     */
    private function move(Call $call): array
    {
        $slug = $call->string('slug');
        $this->state->workspaces()->move($slug, $call->params['direction'] ?? null);
        $call->service->emit('workspace.changed', ['slug' => $slug, 'what' => 'moved']);

        return $this->list();
    }

    /**
     * @return array<string, mixed>
     */
    private function add(Call $call): array
    {
        $workspace = $this->state->workspaces()->add($call->params);
        $call->service->emit('workspace.changed', ['slug' => $workspace->slug, 'what' => 'added']);

        return ['workspace' => self::describe($workspace, $this->state)];
    }

    /**
     * @return array<string, mixed>
     */
    private function update(Call $call): array
    {
        $slug = $call->string('slug');
        $changes = array_diff_key($call->params, ['slug' => true]);
        $workspace = $this->state->workspaces()->update($slug, $changes);
        $call->service->emit('workspace.changed', ['slug' => $slug, 'what' => 'updated']);

        return ['workspace' => self::describe($workspace, $this->state)];
    }

    /**
     * @return array<string, mixed>
     */
    private function remove(Call $call): array
    {
        $slug = $call->string('slug');
        if ($this->state->runningCount($slug) > 0) {
            throw ServiceError::refused("Workspace {$slug} has running timers: stop them first.");
        }
        $this->state->workspaces()->remove($slug);
        $call->service->emit('workspace.changed', ['slug' => $slug, 'what' => 'removed']);

        return ['removed' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private function setToken(Call $call): array
    {
        $workspace = $this->state->workspaces()->get($call->string('slug'));
        if (! $workspace->booksInToggl()) {
            throw ServiceError::invalid("Workspace {$workspace->slug} books locally: it has no Toggl token.");
        }
        $token = $call->string('token');
        // Checked with Toggl first: a token Toggl refuses is not stored.
        try {
            $me = (new HttpTogglClient($token, $workspace->togglWorkspaceId, $this->state->togglUrl()))->me();
        } catch (TogglError $error) {
            sodium_memzero($token);

            throw new ServiceError('toggl', $error->getMessage());
        }
        $this->state->secrets->set($workspace->tokenName(), $token);
        sodium_memzero($token);
        if ($workspace->togglWorkspaceId === null) {
            $this->state->workspaces()->update($workspace->slug, ['toggl_workspace_id' => $me['default_workspace_id']]);
        }
        $call->service->emit('workspace.changed', ['slug' => $workspace->slug, 'what' => 'token']);

        return ['set' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private function forgetToken(Call $call): array
    {
        $workspace = $this->state->workspaces()->get($call->string('slug'));
        $this->state->secrets->forget($workspace->tokenName());
        $call->service->emit('workspace.changed', ['slug' => $workspace->slug, 'what' => 'token']);

        return ['forgotten' => true];
    }
}

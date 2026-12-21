<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Methods;

use App\TogglMultiTimer\Server\ServiceState;
use App\TogglMultiTimer\Workspaces\Workspace;
use TheVosCache\McpSuite\Service\Server\Call;
use TheVosCache\McpSuite\Service\Server\Deferred;
use TheVosCache\McpSuite\Service\Server\Handler;
use TheVosCache\McpSuite\Service\Server\ServiceError;
use Throwable;

/**
 * Around the method handlers: every call of an AI's MCP server on a workspace goes into the activity of that
 * workspace (ok, or the error code), and the screens hear of it (`activity` event). The user's own calls (cli, tui)
 * are not kept.
 */
final readonly class RecordsActivity implements Handler
{
    public function __construct(private Handler $inner, private ServiceState $state) {}

    public function methods(): array
    {
        return $this->inner->methods();
    }

    public function handle(Call $call): array|Deferred
    {
        try {
            $result = $this->inner->handle($call);
        } catch (ServiceError $error) {
            $this->record($call, $error->errorCode, null);

            throw $error;
        } catch (Throwable $error) {
            $this->record($call, ServiceError::INTERNAL, null);

            throw $error;
        }
        $timer = is_array($result) ? ($result['timer']['id'] ?? null) : null;
        $this->record($call, 'ok', is_string($timer) ? $timer : null);

        return $result;
    }

    private function record(Call $call, string $outcome, ?string $timer): void
    {
        $slug = $call->params['workspace'] ?? null;
        if ($call->connection->kind !== 'mcp' || ! is_string($slug) || ! $this->state->workspaces()->find($slug) instanceof Workspace) {
            return;
        }
        $this->state->activity->record($slug, $call->connection->name ?? 'an AI', $call->method, $outcome, $timer);
        $call->service->emit('activity', ['workspace' => $slug]);
    }
}

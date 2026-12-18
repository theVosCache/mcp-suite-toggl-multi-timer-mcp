<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Methods;

use App\TogglMultiTimer\Server\ServiceState;
use App\TogglMultiTimer\Timers\Timer;
use App\TogglMultiTimer\Timers\TimerProblem;
use App\TogglMultiTimer\Workspaces\Workspace;
use TheVosCache\McpSuite\Service\Server\Call;
use TheVosCache\McpSuite\Service\Server\Handler;
use TheVosCache\McpSuite\Service\Server\ServiceError;

/**
 * The timer.* methods. Each takes its workspace and works in that workspace only; an id of another workspace is not
 * found. Events carry the workspace, the id and what happened, nothing more.
 */
final readonly class TimerMethods implements Handler
{
    public function __construct(private ServiceState $state) {}

    public function methods(): array
    {
        return ['timer.start', 'timer.log', 'timer.update', 'timer.stop', 'timer.discard', 'timer.list', 'timer.book', 'timer.book_day', 'timer.close_all'];
    }

    public function handle(Call $call): array
    {
        $workspace = $this->state->workspaceOf($call);
        $keeper = $this->state->keeper();
        $client = $call->connection->kind === 'mcp' ? ($call->connection->name ?? 'an AI') : 'you';
        try {
            $result = match ($call->method) {
                'timer.start' => $this->answer($workspace, $keeper->start($workspace, $call->params, $client)),
                'timer.log' => $this->answer($workspace, $keeper->log($workspace, $call->params, $client)),
                'timer.update' => $this->answer($workspace, $keeper->update($workspace, $call->string('id'), $call->params)),
                'timer.stop' => $this->answer($workspace, $keeper->stop($workspace, $call->string('id'), $call->params['end'] ?? null)),
                'timer.discard' => $this->discard($workspace, $call),
                'timer.list' => $keeper->list($workspace, is_string($call->params['date'] ?? null) ? $call->params['date'] : null),
                'timer.book' => ['timer' => $keeper->describe($workspace, $keeper->book($workspace, $call->string('id')))],
                'timer.book_day' => $keeper->bookDay($workspace, $call->string('date')),
                'timer.close_all' => ['closed' => $keeper->closeAll($workspace)],
                default => throw ServiceError::notFound("No method {$call->method}."),
            };
        } catch (TimerProblem $problem) {
            throw $problem->notFound ? ServiceError::notFound($problem->getMessage()) : ServiceError::invalid($problem->getMessage());
        }
        $this->tell($call, $workspace, $result);

        return $result;
    }

    /**
     * @param  array{timer: Timer, warnings: list<string>, overlapped?: list<string>}  $result
     * @return array<string, mixed>
     */
    private function answer(Workspace $workspace, array $result): array
    {
        return array_filter([
            'timer' => $this->state->keeper()->describe($workspace, $result['timer']),
            'overlapped' => $result['overlapped'] ?? null,
            'warnings' => $result['warnings'] === [] ? null : $result['warnings'],
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function discard(Workspace $workspace, Call $call): array
    {
        $this->state->keeper()->discard($workspace, $call->string('id'));

        return ['discarded' => true];
    }

    /**
     * Events for what changed, and a log line (method, client kind, workspace; never the parameters).
     *
     * @param  array<string, mixed>  $result
     */
    private function tell(Call $call, Workspace $workspace, array $result): void
    {
        $what = [
            'timer.start' => 'started', 'timer.log' => 'stopped', 'timer.update' => 'updated', 'timer.stop' => 'stopped',
            'timer.discard' => 'discarded', 'timer.book' => 'booked',
        ][$call->method] ?? null;
        if ($what !== null) {
            $id = $result['timer']['id'] ?? $call->params['id'] ?? null;
            $call->service->emit('timer.changed', ['workspace' => $workspace->slug, 'id' => $id, 'what' => $what]);
            $booking = $result['timer']['booking'] ?? [];
            if (($booking['status'] ?? null) === 'failed') {
                $call->service->emit('booking.failed', ['workspace' => $workspace->slug, 'id' => $id, 'error' => $booking['error'] ?? '']);
            }
        }
        if (in_array($call->method, ['timer.book_day', 'timer.close_all'], true)) {
            $call->service->emit('timer.changed', ['workspace' => $workspace->slug, 'id' => null, 'what' => 'many']);
        }
        if ($call->method !== 'timer.list') {
            $this->state->log->write("{$call->method} by {$call->connection->kind} in {$workspace->slug} ok.");
        }
    }
}

<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Toggl;

use App\TogglMultiTimer\TogglMultiTimer;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * Toggl Track's API v9 for one workspace's token and Toggl workspace. Calls are short (5 s to connect, 10 s at
 * most); nothing is retried or polled. The token is never logged, shown or put in an error.
 */
final class HttpTogglClient implements TogglClient
{
    public const string BASE = 'https://api.track.toggl.com/api/v9';

    /** @var array{remaining: string, resets_in: string}|null */
    private ?array $quota = null;

    public function __construct(
        #[SensitiveParameter]
        private readonly ?string $token,
        private ?int $workspace,
        private readonly string $base = self::BASE
    ) {}

    public function isConfigured(): bool
    {
        return $this->token !== null && trim($this->token) !== '';
    }

    public function workspaceId(): int
    {
        return $this->workspace ??= $this->me()['default_workspace_id'];
    }

    public function me(): array
    {
        $me = $this->get('/me');
        $default = is_numeric($me['default_workspace_id'] ?? null) ? (int) $me['default_workspace_id'] : 0;
        throw_if($default === 0, TogglError::class, 'Toggl did not say which workspace is the default; set the workspace\'s Toggl workspace id.');

        return ['default_workspace_id' => $default];
    }

    public function projects(): array
    {
        $me = $this->get('/me', ['with_related_data' => 'true']);
        $this->workspace ??= is_numeric($me['default_workspace_id'] ?? null) ? (int) $me['default_workspace_id'] : null;
        $workspace = $this->workspaceId();

        $clients = [];
        foreach (is_array($me['clients'] ?? null) ? $me['clients'] : [] as $client) {
            if (is_array($client)) {
                $clients[(int) $client['id']] = (string) $client['name'];
            }
        }
        $found = is_array($me['projects'] ?? null) ? $me['projects'] : [];
        // Some accounts get no projects with the related data (the toggl-hours skill found): read them per page.
        if ($found === []) {
            for ($page = 1; ; $page++) {
                $batch = $this->get("/workspaces/{$workspace}/projects", ['active' => 'both', 'per_page' => '200', 'page' => (string) $page]);
                foreach ($batch as $project) {
                    $found[] = (array) $project + ['workspace_id' => $workspace];
                }
                if (count($batch) < 200) {
                    break;
                }
            }
        }

        $projects = [];
        foreach ($found as $project) {
            if (! is_array($project) || (int) ($project['workspace_id'] ?? $project['wid'] ?? $workspace) !== $workspace) {
                continue;
            }
            $client = $clients[(int) ($project['client_id'] ?? 0)] ?? null;
            $projects[] = [
                'id' => (int) $project['id'],
                'name' => ($client === null ? '' : $client.' / ').$project['name'],
                'active' => (bool) ($project['active'] ?? true),
                'billable' => isset($project['billable']) ? (bool) $project['billable'] : null,
            ];
        }

        return $projects;
    }

    public function tasks(int $projectId): array
    {
        $tasks = $this->get("/workspaces/{$this->workspaceId()}/projects/{$projectId}/tasks", ['active' => 'true']);

        return array_values(array_map(
            fn (array $task): array => ['id' => (int) $task['id'], 'name' => (string) $task['name']],
            array_filter($tasks, is_array(...)),
        ));
    }

    public function createEntry(array $entry, ?float $timeout = null): int
    {
        $workspace = $this->workspaceId();
        $created = $this->send(fn (PendingRequest $request): Response => $request->post("/workspaces/{$workspace}/time_entries", [
            'created_with' => TogglMultiTimer::NAME,
            'workspace_id' => $workspace,
            ...$entry,
        ]), $timeout);
        $id = is_numeric($created['id'] ?? null) ? (int) $created['id'] : 0;

        return $id !== 0 ? $id : throw new TogglError('Toggl did not return the new entry.');
    }

    public function updateEntry(int $entryId, array $changes): void
    {
        $workspace = $this->workspaceId();
        $this->send(fn (PendingRequest $request): Response => $request->put("/workspaces/{$workspace}/time_entries/{$entryId}", $changes));
    }

    public function entries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $workspace = $this->workspaceId();
        $entries = $this->get('/me/time_entries', [
            'start_date' => $from->utc()->format('Y-m-d\TH:i:s\Z'),
            'end_date' => $to->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);

        return array_values(array_filter(
            $entries,
            fn (mixed $entry): bool => is_array($entry) && (int) ($entry['workspace_id'] ?? $entry['wid'] ?? 0) === $workspace,
        ));
    }

    public function quota(): ?array
    {
        return $this->quota;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return $this->send(fn (PendingRequest $request): Response => $request->get($path, $query));
    }

    /**
     * @param  Closure(PendingRequest): Response  $call
     * @return array<mixed>
     */
    private function send(Closure $call, ?float $timeout = null): array
    {
        throw_unless($this->isConfigured(), TogglError::class, 'This workspace has no Toggl token: the user sets it with `togglmultitimer workspace:token`.');
        $limit = $timeout === null ? 10.0 : max(0.5, min(10.0, $timeout));
        try {
            $response = $call(Http::baseUrl($this->base)
                ->withBasicAuth(trim((string) $this->token), 'api_token')
                ->acceptJson()
                ->connectTimeout((int) min(5, ceil($limit)))
                ->timeout((int) ceil($limit)));
        } catch (ConnectionException) {
            throw new TogglError('Toggl could not be reached. Check the connection and try again.');
        }

        if ($response->header('X-Toggl-Quota-Remaining') !== '') {
            $this->quota = ['remaining' => $response->header('X-Toggl-Quota-Remaining'), 'resets_in' => $response->header('X-Toggl-Quota-Resets-In')];
        }
        $status = $response->status();
        throw_if(in_array($status, [401, 403], true), TogglError::class, "Toggl refused the token of this workspace (HTTP {$status}): the user sets a new one with `togglmultitimer workspace:token`.");
        if (in_array($status, [402, 429], true)) {
            $reset = $response->header('X-Toggl-Quota-Resets-In');

            throw new TogglError("Toggl's API limit is reached (HTTP {$status})".($reset === '' ? '' : ", it resets in {$reset} s").'. Try again later.');
        }
        if (! $response->successful()) {
            throw new TogglError("Toggl answered HTTP {$status}: ".mb_substr(trim($response->body()), 0, 300));
        }
        $data = $response->json();

        return is_array($data) ? $data : [];
    }
}

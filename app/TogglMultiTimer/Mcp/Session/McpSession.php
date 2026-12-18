<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Mcp\Session;

use RuntimeException;
use TheVosCache\McpSuite\Service\Client\ServiceClient;
use TheVosCache\McpSuite\Service\Server\ServiceDefinition;

/**
 * The state of one `togglmultitimer mcp` process, which is one AI session: the client's name, the workspace the
 * session started (none until workspace_start), and its connection to the service (started when it is not running).
 */
final class McpSession
{
    public ?string $workspace = null;

    public string $client = 'an AI';

    /** Set when the session's tool list changed; the server tells the client after its answer. */
    public bool $listChanged = false;

    private ?ServiceClient $service = null;

    public function __construct(private readonly ServiceDefinition $definition) {}

    /**
     * Calls the service as an `mcp` client.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     *
     * @throws RuntimeException when the service cannot be reached
     */
    public function call(string $method, array $params = []): array
    {
        $this->service ??= $this->definition->client(['client' => 'mcp', 'name' => $this->client]);

        return $this->service->call($method, $params, 45.0);
    }
}

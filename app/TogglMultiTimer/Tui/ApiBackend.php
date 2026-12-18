<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui;

use TheVosCache\McpSuite\Service\Client\ServiceClient;
use Throwable;

/**
 * The TUI's backend on the service API: a `tui` client subscribed to every event.
 */
final class ApiBackend implements Backend
{
    private bool $subscribed = false;

    public function __construct(private readonly ServiceClient $client) {}

    public function call(string $method, array $params = []): array
    {
        $this->subscribe();

        return $this->client->call($method, $params);
    }

    public function events(): array
    {
        $this->subscribe();
        $events = [];
        try {
            while (($event = $this->client->nextEvent(0.001)) !== null) {
                $events[] = $event;
            }
        } catch (Throwable) {
            $this->subscribed = false; // the service restarted: subscribe again on the next call
        }

        return $events;
    }

    private function subscribe(): void
    {
        if ($this->subscribed) {
            return;
        }
        $this->subscribed = true;
        try {
            $this->client->call('subscribe', ['events' => ['*']]);
        } catch (Throwable) {
            $this->subscribed = false;
        }
    }
}

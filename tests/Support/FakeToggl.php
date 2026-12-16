<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * The fake Toggl (fake-toggl.php) on a free local port, with its state in a file in the test's home. The service
 * reaches it through TOGGLMULTITIMER_TOGGL_URL.
 */
final class FakeToggl
{
    private Process $process;

    public readonly string $url;

    private readonly string $statePath;

    /**
     * @param  array<string, int>  $tokens  token => its default Toggl workspace
     * @param  array<string, list<array{id: int, name: string}>>  $projects  Toggl workspace => projects
     * @param  array<string, list<array{id: int, name: string}>>  $tasks  project => tasks
     */
    public function __construct(string $home, array $tokens, array $projects = [], array $tasks = [])
    {
        $this->statePath = $home.'/fake-toggl.json';
        file_put_contents($this->statePath, json_encode(['tokens' => $tokens, 'projects' => $projects, 'tasks' => $tasks, 'entries' => [], 'requests' => []]));
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            throw new RuntimeException('No free port.');
        }
        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $this->url = "http://127.0.0.1:{$port}/api/v9";
        $this->process = new Process([PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__.'/fake-toggl.php'], null, ['FAKE_TOGGL_STATE' => $this->statePath]);
        $this->process->start();
        Processes::waitFor(function () use ($port): bool {
            $socket = @stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $error, 0.2);
            if ($socket === false) {
                return false;
            }
            fclose($socket);

            return true;
        }, 5);
    }

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return (array) json_decode((string) file_get_contents($this->statePath), true);
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public function addEntry(array $entry): void
    {
        $state = $this->state();
        $state['entries'][(string) $entry['id']] = $entry;
        file_put_contents($this->statePath, json_encode($state));
    }

    public function __destruct()
    {
        $this->process->stop(1);
    }
}

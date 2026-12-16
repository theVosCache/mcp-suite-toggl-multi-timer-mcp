<?php

declare(strict_types=1);

/*
 * A fake Toggl Track API v9 for tests, run with `php -S` (FakeToggl). Its state is a JSON file (FAKE_TOGGL_STATE):
 * tokens (token => default workspace), projects and tasks per Toggl workspace, entries, and every request it got
 * (the token it came with, the method and the path). Never reaches the real Toggl.
 */

$statePath = (string) getenv('FAKE_TOGGL_STATE');
$state = json_decode((string) file_get_contents($statePath), true);
$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = [];
parse_str((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
$method = (string) $_SERVER['REQUEST_METHOD'];
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$token = str_starts_with($auth, 'Basic ') ? explode(':', (string) base64_decode(substr($auth, 6)), 2)[0] : '';
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];

$state['requests'][] = ['token' => $token, 'method' => $method, 'path' => $path];
$answer = function (int $status, mixed $data) use (&$state, $statePath): never {
    file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT));
    http_response_code($status);
    header('Content-Type: application/json');
    header('X-Toggl-Quota-Remaining: 29');
    header('X-Toggl-Quota-Resets-In: 3600');
    echo json_encode($data);
    exit;
};

if (! isset($state['tokens'][$token])) {
    $answer(403, 'Incorrect username and/or password');
}
$default = (int) $state['tokens'][$token];
$path = preg_replace('#^/api/v9#', '', $path);

if ($method === 'GET' && $path === '/me') {
    $answer(200, ['default_workspace_id' => $default] + (($query['with_related_data'] ?? '') === 'true' ? [
        'clients' => [],
        'projects' => array_merge(...array_values(array_map(
            fn (array $projects, string $wid): array => array_map(fn (array $p): array => $p + ['workspace_id' => (int) $wid, 'active' => true], $projects),
            $state['projects'],
            array_keys($state['projects']),
        )) ?: [[]]),
    ] : []));
}
if ($method === 'GET' && preg_match('#^/workspaces/(\d+)/projects/(\d+)/tasks$#', $path, $m) === 1) {
    $answer(200, $state['tasks'][$m[2]] ?? []);
}
if ($method === 'POST' && preg_match('#^/workspaces/(\d+)/time_entries$#', $path, $m) === 1) {
    $id = 1000 + count($state['entries'] ?? []);
    $state['entries'][(string) $id] = ['id' => $id, 'workspace_id' => (int) $m[1]] + $body;
    $answer(200, ['id' => $id]);
}
if ($method === 'PUT' && preg_match('#^/workspaces/(\d+)/time_entries/(\d+)$#', $path, $m) === 1) {
    $state['entries'][$m[2]] = array_merge($state['entries'][$m[2]] ?? [], $body);
    $answer(200, $state['entries'][$m[2]]);
}
if ($method === 'GET' && $path === '/me/time_entries') {
    $answer(200, array_values($state['entries'] ?? []));
}
$answer(404, 'Not found');

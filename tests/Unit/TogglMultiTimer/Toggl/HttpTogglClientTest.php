<?php

declare(strict_types=1);

use App\TogglMultiTimer\Toggl\HttpTogglClient;
use App\TogglMultiTimer\Toggl\TogglError;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const TOGGL = 'https://api.track.toggl.com/api/v9';

it('asks Toggl with its own token, and works out the default workspace', function (): void {
    Http::fake([TOGGL.'/me' => Http::response(['default_workspace_id' => 77], 200, ['X-Toggl-Quota-Remaining' => '29', 'X-Toggl-Quota-Resets-In' => '3500'])]);
    $client = new HttpTogglClient('token-a', null, TOGGL);

    expect($client->workspaceId())->toBe(77)
        ->and($client->quota())->toBe(['remaining' => '29', 'resets_in' => '3500']);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('token-a:api_token')));
});

it('lists the active projects of its own Toggl workspace only, with the client in front', function (): void {
    Http::fake([TOGGL.'/me?with_related_data=true' => Http::response([
        'default_workspace_id' => 77,
        'clients' => [['id' => 5, 'name' => 'Lankhorst']],
        'projects' => [
            ['id' => 1, 'name' => 'Support', 'client_id' => 5, 'workspace_id' => 77, 'active' => true, 'billable' => true],
            ['id' => 2, 'name' => 'Elsewhere', 'workspace_id' => 88, 'active' => true],
            ['id' => 3, 'name' => 'Closed', 'workspace_id' => 77, 'active' => false],
        ],
    ])]);

    $projects = (new HttpTogglClient('token-a', 77, TOGGL))->projects();

    expect($projects)->toBe([
        ['id' => 1, 'name' => 'Lankhorst / Support', 'active' => true, 'billable' => true],
        ['id' => 3, 'name' => 'Closed', 'active' => false, 'billable' => null],
    ]);
});

it('creates an entry in its own Toggl workspace', function (): void {
    Http::fake([TOGGL.'/workspaces/77/time_entries' => Http::response(['id' => 555])]);

    $id = (new HttpTogglClient('token-a', 77, TOGGL))->createEntry(['description' => 'Work', 'duration' => 600]);

    expect($id)->toBe(555);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['description'] === 'Work' && $request['created_with'] === 'togglmultitimer' && $request['workspace_id'] === 77);
});

it('keeps only the entries of its own Toggl workspace', function (): void {
    Http::fake([TOGGL.'/me/time_entries*' => Http::response([
        ['id' => 1, 'workspace_id' => 77, 'description' => 'Mine'],
        ['id' => 2, 'workspace_id' => 88, 'description' => 'Other'],
    ])]);

    $entries = (new HttpTogglClient('token-a', 77, TOGGL))->entries(CarbonImmutable::now()->subDay(), CarbonImmutable::now());

    expect(array_column($entries, 'description'))->toBe(['Mine']);
});

it('says plainly when Toggl refuses the token or the limit is reached, never with the token', function (int $status, string $message): void {
    Http::fake([TOGGL.'/*' => Http::response('no', $status, ['X-Toggl-Quota-Resets-In' => '60'])]);

    try {
        (new HttpTogglClient('secret-token-xyz', 77, TOGGL))->tasks(1);
        $this->fail('No error');
    } catch (TogglError $error) {
        expect($error->getMessage())->toContain($message)->not->toContain('secret-token-xyz');
    }
})->with([
    '401' => [401, 'Toggl refused the token'],
    '403' => [403, 'Toggl refused the token'],
    '402' => [402, 'API limit'],
    '429' => [429, 'resets in 60 s'],
    '500' => [500, 'HTTP 500'],
]);

it('says when there is no token', function (): void {
    (new HttpTogglClient(null, 77, TOGGL))->tasks(1);
})->throws(TogglError::class, 'has no Toggl token');

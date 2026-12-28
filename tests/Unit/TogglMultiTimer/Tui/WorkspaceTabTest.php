<?php

declare(strict_types=1);

use App\TogglMultiTimer\Tui\TimerScreen;
use Carbon\CarbonImmutable;
use PhpTui\Term\Event\CharKeyEvent;
use PhpTui\Term\KeyCode;
use PhpTui\Term\KeyModifiers;
use Tests\Support\FakeTimers;
use TheVosCache\McpSuite\Tui\TabbedViewer;
use TheVosCache\McpSuite\Tui\Testing\Keys;
use TheVosCache\McpSuite\Tui\Testing\Render;

/**
 * The tab after a tick.
 *
 * @return array{rows: list<string>, selected: ?string, detail: ?string} the ids top to bottom, the marked one, and
 *                                                                       the one in the Selected pane
 */
function tab(TabbedViewer $viewer, int $height = 40): array
{
    $viewer->tick();
    $text = Render::text($viewer->build(), 120, $height);
    preg_match_all('/([> ]) (tm-\w+) +\d\d:\d\d/u', $text, $rows);
    $marked = array_search('>', $rows[1], true);
    preg_match('/(tm-\w+) · started by/u', $text, $detail);

    return ['rows' => $rows[2], 'selected' => $marked === false ? null : $rows[2][$marked], 'detail' => $detail[1] ?? null];
}

function press(TabbedViewer $viewer, KeyCode $key, int $times = 1): void
{
    for ($i = 0; $i < $times; $i++) {
        Keys::press($viewer, $key);
    }
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 13:00', 'Europe/Amsterdam'));
    $this->service = new FakeTimers;
    $this->service->put('tm-b', '10:00', '10:30');
    $this->service->put('tm-a', '09:00', '09:30');
    $this->service->put('tm-c', '10:00', '10:45');
    $this->open = function (): TabbedViewer {
        $data = TimerScreen::data($this->service, 'work');
        $data->start();

        return TimerScreen::viewer($data);
    };
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('lists the stopped timers newest first, the highest id first on a tie, under the running ones in their order', function (): void {
    $this->service->put('tm-y', '08:00');
    $this->service->put('tm-x', '11:00');

    expect(tab(($this->open)())['rows'])->toBe(['tm-y', 'tm-x', 'tm-c', 'tm-b', 'tm-a']);
});

it('starts on the first running timer, and without one on the newest stopped', function (): void {
    expect(tab(($this->open)()))->toMatchArray(['selected' => 'tm-c', 'detail' => 'tm-c']);

    $this->service->put('tm-x', '11:00');

    expect(tab(($this->open)()))->toMatchArray(['selected' => 'tm-x', 'detail' => 'tm-x']);
});

it('walks the rows as they are shown, and stops at both ends', function (): void {
    $this->service->put('tm-x', '11:00');
    $viewer = ($this->open)();
    $seen = [tab($viewer)['selected']];
    for ($i = 0; $i < 4; $i++) {
        press($viewer, KeyCode::Down);
        $seen[] = tab($viewer)['selected'];
    }
    press($viewer, KeyCode::Up);
    $seen[] = tab($viewer)['selected'];

    expect($seen)->toBe(['tm-x', 'tm-c', 'tm-b', 'tm-a', 'tm-a', 'tm-b']);
});

it('acts on the timer that is marked', function (string $key, string $method): void {
    $viewer = ($this->open)();
    tab($viewer);
    press($viewer, KeyCode::Down);
    $marked = tab($viewer)['selected'];

    Keys::type($viewer, $key);
    if ($key === 'e') {
        press($viewer, KeyCode::Tab);
        Keys::type($viewer, '9');
        $viewer->handle(CharKeyEvent::new('s', KeyModifiers::CONTROL));
    } elseif ($key === 'd') {
        press($viewer, KeyCode::Right);
        press($viewer, KeyCode::Enter);
    }

    expect($marked)->toBe('tm-b')->and($this->service->sent($method))->toBe(['tm-b']);
})->with([['b', 'timer.book'], ['e', 'timer.update'], ['d', 'timer.discard']]);

it('scrolls to keep the selected timer in sight', function (): void {
    for ($hour = 11; $hour <= 22; $hour++) {
        $this->service->put("tm-h{$hour}", "{$hour}:00", "{$hour}:30");
    }
    $viewer = ($this->open)();

    $top = tab($viewer, 26);
    press($viewer, KeyCode::Down, 14);
    $bottom = tab($viewer, 26);

    expect($top['rows'][0])->toBe('tm-h22')->and($top['rows'])->not->toContain('tm-a')
        ->and($bottom['selected'])->toBe('tm-a')->and(end($bottom['rows']))->toBe('tm-a')
        ->and($bottom['rows'])->not->toContain('tm-h22');
});

it('keeps its timer selected when others start, stop, are added or removed', function (): void {
    $this->service->put('tm-x', '11:00');
    $viewer = ($this->open)();
    tab($viewer);
    press($viewer, KeyCode::Down, 2);
    $seen = [tab($viewer)['selected']];

    $this->service->put('tm-w', '11:30');
    $seen[] = tab($viewer)['selected'];
    $this->service->put('tm-x', '11:00', '11:45');
    $seen[] = tab($viewer)['selected'];
    $this->service->put('tm-early', '07:00', '07:30');
    $seen[] = tab($viewer)['selected'];
    $this->service->remove('tm-c');
    $seen[] = tab($viewer)['selected'];
    Keys::type($viewer, 'b');

    expect($seen)->toBe(array_fill(0, 5, 'tm-b'))->and($this->service->sent('timer.book'))->toBe(['tm-b']);
});

it('follows a timer it stops into the day, and then books that one', function (): void {
    $this->service->put('tm-x', '08:00');
    $this->service->put('tm-y', '11:00');
    $viewer = ($this->open)();
    tab($viewer);

    Keys::type($viewer, 's');
    $viewer->handle(CharKeyEvent::new('s', KeyModifiers::CONTROL));
    $stopped = tab($viewer);
    Keys::type($viewer, 'b');
    $booked = tab($viewer);

    expect($stopped)->toMatchArray(['rows' => ['tm-y', 'tm-c', 'tm-b', 'tm-a', 'tm-x'], 'selected' => 'tm-x'])
        ->and($booked['selected'])->toBe('tm-x')
        ->and($this->service->sent('timer.stop'))->toBe(['tm-x'])
        ->and($this->service->sent('timer.book'))->toBe(['tm-x']);
});

it('selects the timer it starts, so s stops that one', function (): void {
    $viewer = ($this->open)();
    tab($viewer);
    press($viewer, KeyCode::Down);

    Keys::type($viewer, 'n');
    Keys::type($viewer, 'New work');
    $viewer->handle(CharKeyEvent::new('s', KeyModifiers::CONTROL));
    $viewer->build(); // drawn before the new timer is loaded
    $started = tab($viewer);
    Keys::type($viewer, 's');
    $viewer->handle(CharKeyEvent::new('s', KeyModifiers::CONTROL));

    expect($started['selected'])->toBe('tm-new')->and($this->service->sent('timer.stop'))->toBe(['tm-new']);
});

it('selects the timer that takes the row of one that is gone', function (): void {
    $viewer = ($this->open)();
    tab($viewer);
    press($viewer, KeyCode::Down);
    $seen = [tab($viewer)['selected']];

    $this->service->remove('tm-b');
    $seen[] = tab($viewer)['selected'];
    $this->service->put('tm-x', '11:00', '11:30');
    $seen[] = tab($viewer)['selected'];
    $this->service->remove('tm-a');
    $seen[] = tab($viewer)['selected'];

    expect($seen)->toBe(['tm-b', 'tm-a', 'tm-a', 'tm-c']);
});

it('acts on its timer when a key comes after the list changed, before it is drawn again', function (): void {
    $viewer = ($this->open)();
    tab($viewer);
    press($viewer, KeyCode::Down);
    $marked = tab($viewer)['selected'];

    $this->service->put('tm-x', '11:00', '11:30');
    $viewer->tick();
    Keys::type($viewer, 'b');

    expect($marked)->toBe('tm-b')->and($this->service->sent('timer.book'))->toBe(['tm-b']);
});

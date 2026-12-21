<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui\Tabs;

use PhpTui\Term\KeyCode;
use TheVosCache\McpSuite\Tui\Form;

/**
 * Settings, the last tab: the local workspaces, each set up as `mdvrc timers` is (its own Toggl token and Toggl
 * workspace, or booking without Toggl), and their order, which is the order of the tabs. The token is typed hidden,
 * checked with Toggl and never drawn.
 */
final class SettingsTab extends ListTab
{
    public function title(): string
    {
        return 'Settings';
    }

    protected function listTitle(): string
    {
        return 'Workspaces';
    }

    protected function detailTitle(): string
    {
        return (string) ($this->current()['name'] ?? 'Workspace');
    }

    protected function empty(): string
    {
        return 'No workspaces yet: n adds one. Each gets its own tab.';
    }

    protected function items(): array
    {
        return array_map(fn (array $w): string => sprintf('%-14s %-6s %d running', $w['slug'], $w['booking'], $w['running']), $this->data->workspaces);
    }

    protected function detail(): string
    {
        $w = $this->current();

        return implode("\n", array_filter([
            "Name          {$w['name']}",
            'Booking       '.($w['booking'] === 'toggl' ? 'into Toggl' : 'here, without Toggl'),
            $w['booking'] === 'toggl' ? 'Toggl         workspace '.($w['toggl_workspace_id'] ?? 'the token\'s default').', token '.($w['token_set'] ? 'set' : 'not set (k sets it)') : null,
            'Closing time  '.($w['closing_time'] ?? 'off'),
            "Running       {$w['running']}",
        ], fn (?string $line): bool => $line !== null));
    }

    protected function keys(): string
    {
        return '↑↓ choose · Shift+↑↓ or K/J move (the tab order) · n add · e edit · k Toggl token · d remove.';
    }

    protected function shiftedKey(KeyCode $code): void
    {
        $this->move($code === KeyCode::Up ? 'up' : 'down');
    }

    protected function key(string $char): void
    {
        $w = $this->current();
        match ($char) {
            'K' => $this->move('up'),
            'J' => $this->move('down'),
            'n' => $this->openForm(
                (new Form('Add a workspace', 'A slug of lowercase letters, digits and -, such as epartment. Toggl workspace: its id, or empty for the token\'s default.'))
                    ->text('slug', 'Slug')
                    ->text('name', 'Name')
                    ->choice('booking', 'Booking', ['toggl' => 'into Toggl', 'local' => 'here, without Toggl'])
                    ->text('toggl_workspace_id', 'Toggl workspace')
                    ->text('closing_time', 'Closing time', '17:00'),
                fn (Form $form): bool => $this->change('workspace.add', array_filter([
                    'slug' => trim($form->value('slug')),
                    'name' => trim($form->value('name')),
                    'booking' => $form->value('booking'),
                    'toggl_workspace_id' => $form->value('booking') === 'toggl' ? trim($form->value('toggl_workspace_id')) : '',
                    'closing_time' => trim($form->value('closing_time')),
                ], fn (string $value, string $key): bool => $value !== '' || $key === 'closing_time', ARRAY_FILTER_USE_BOTH), 'Added the workspace.'),
            ),
            'e' => $w === [] ? null : $this->editForm($w),
            'k' => $w === [] || $w['booking'] !== 'toggl' ? null : $this->openForm(
                (new Form("Toggl token of {$w['slug']}", 'Toggl: Profile settings, API Token. It is checked with Toggl, kept encrypted and never shown again.'))
                    ->secret('token', 'Token'),
                function (Form $form) use ($w): bool {
                    $saved = $this->change('workspace.token.set', ['slug' => $w['slug'], 'token' => trim($form->value('token'))], "Set the Toggl token of {$w['slug']}.");
                    $form->clearSecrets();

                    return $saved;
                },
            ),
            'd' => $w === [] ? null : $this->ask('Remove workspace', "Remove {$w['slug']}? Its timers are kept; adding the slug again brings them back.", 'Remove', function () use ($w): void {
                $this->data->act('workspace.remove', ['slug' => $w['slug']], "Removed {$w['slug']}.");
            }),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $w
     */
    private function editForm(array $w): void
    {
        $form = (new Form("Change {$w['slug']}", 'An empty closing time turns it off; an empty Toggl workspace is the token\'s default.'))
            ->text('name', 'Name', (string) $w['name']);
        if ($w['booking'] === 'toggl') {
            $form->text('toggl_workspace_id', 'Toggl workspace', (string) ($w['toggl_workspace_id'] ?? ''));
        }
        $form->text('closing_time', 'Closing time', (string) ($w['closing_time'] ?? ''));
        $this->openForm($form, fn (Form $form): bool => $this->change('workspace.update', [
            'slug' => $w['slug'],
            'name' => trim($form->value('name')),
            ...($form->has('toggl_workspace_id') ? ['toggl_workspace_id' => trim($form->value('toggl_workspace_id'))] : []),
            'closing_time' => trim($form->value('closing_time')),
        ], "Changed {$w['slug']}."));
    }

    /**
     * Moves the chosen workspace one place; the selection goes with it.
     */
    private function move(string $direction): void
    {
        $w = $this->current();
        if ($w === [] || $this->data->act('workspace.move', ['slug' => $w['slug'], 'direction' => $direction], "Moved {$w['slug']} {$direction}.") === null) {
            return;
        }
        $this->selected = max(0, min(count($this->data->workspaces) - 1, $this->selected + ($direction === 'up' ? -1 : 1)));
    }

    /**
     * @return array<string, mixed>
     */
    private function current(): array
    {
        return $this->data->workspaces[$this->selected] ?? [];
    }
}

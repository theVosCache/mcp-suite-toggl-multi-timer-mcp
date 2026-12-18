<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Tui\Tabs;

use TheVosCache\McpSuite\Tui\Form;

/**
 * The workspaces: their settings, whether a Toggl token is set (typed hidden here, never drawn), add and remove.
 */
final class WorkspacesTab extends ListTab
{
    public function title(): string
    {
        return 'Workspaces';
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
        return 'No workspaces yet: n adds one.';
    }

    protected function items(): array
    {
        return array_map(fn (array $w): string => sprintf('%-14s %-6s %d running%s', $w['slug'], $w['booking'], $w['running'], $w['slug'] === $this->data->workspace ? '  (shown)' : ''), $this->data->workspaces);
    }

    protected function detail(): string
    {
        $w = $this->current();

        return implode("\n", array_filter([
            "Name          {$w['name']}",
            'Booking       '.($w['booking'] === 'toggl' ? 'into Toggl' : 'here, without Toggl'),
            $w['booking'] === 'toggl' ? 'Toggl         workspace '.($w['toggl_workspace_id'] ?? 'default').', token '.($w['token_set'] ? 'set' : 'not set (k sets it)') : null,
            'Closing time  '.($w['closing_time'] ?? 'off'),
            "Running       {$w['running']}",
        ], fn (?string $line): bool => $line !== null));
    }

    protected function keys(): string
    {
        return '↑↓ choose · n add · e edit · k Toggl token (typed hidden) · d remove (asks) · Esc Esc quit';
    }

    protected function key(string $char): void
    {
        $w = $this->current();
        match ($char) {
            'n' => $this->openForm(
                (new Form('Add a workspace', 'A slug of lowercase letters, digits and -, such as epartment.'))
                    ->text('slug', 'Slug')
                    ->text('name', 'Name')
                    ->choice('booking', 'Booking', ['toggl' => 'into Toggl', 'local' => 'here, without Toggl'])
                    ->text('closing_time', 'Closing time', '17:00'),
                fn (Form $form): bool => $this->change('workspace.add', [
                    'slug' => trim($form->value('slug')),
                    'name' => trim($form->value('name')),
                    'booking' => $form->value('booking'),
                    'closing_time' => trim($form->value('closing_time')),
                ], 'Added the workspace.'),
            ),
            'e' => $w === [] ? null : $this->openForm(
                (new Form("Change {$w['slug']}", 'An empty closing time turns it off.'))
                    ->text('name', 'Name', (string) $w['name'])
                    ->text('closing_time', 'Closing time', (string) ($w['closing_time'] ?? '')),
                fn (Form $form): bool => $this->change('workspace.update', [
                    'slug' => $w['slug'],
                    'name' => trim($form->value('name')),
                    'closing_time' => trim($form->value('closing_time')),
                ], "Changed {$w['slug']}."),
            ),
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
     * @return array<string, mixed>
     */
    private function current(): array
    {
        return $this->data->workspaces[$this->selected] ?? [];
    }
}

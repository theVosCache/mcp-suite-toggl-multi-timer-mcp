<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Workspaces;

use App\TogglMultiTimer\Server\Database\Database;

/**
 * The workspaces table: add, update, move, remove (marked removed, the row and everything of it kept) and read.
 * Every setting is checked here. The workspaces are kept in the user's order (`position`); a new one goes last.
 */
final readonly class Workspaces
{
    public const string DEFAULT_CLOSING_TIME = '17:00';

    public function __construct(private Database $db) {}

    /**
     * @return list<Workspace> the workspaces that are not removed, in the user's order
     */
    public function all(): array
    {
        return array_map(Workspace::fromRow(...), $this->db->rows('SELECT * FROM workspaces WHERE removed_at IS NULL ORDER BY position, slug'));
    }

    public function find(string $slug): ?Workspace
    {
        $row = $this->db->row('SELECT * FROM workspaces WHERE slug = ? AND removed_at IS NULL', [$slug]);

        return $row === null ? null : Workspace::fromRow($row);
    }

    public function get(string $slug): Workspace
    {
        return $this->find($slug) ?? throw WorkspaceProblem::notFound($slug);
    }

    /**
     * @param  array<string, mixed>  $input  slug, booking, optional name, toggl_workspace_id, closing_time
     */
    public function add(array $input): Workspace
    {
        $slug = $this->slug($input['slug'] ?? null);
        throw_if($this->find($slug) instanceof Workspace, WorkspaceProblem::class, "There already is a workspace {$slug}.");
        $booking = $this->booking($input['booking'] ?? null);
        $workspace = new Workspace(
            $slug,
            $this->name($input['name'] ?? null, $slug),
            $booking,
            $this->togglWorkspace($input['toggl_workspace_id'] ?? null, $booking),
            array_key_exists('closing_time', $input) ? $this->closingTime($input['closing_time']) : self::DEFAULT_CLOSING_TIME,
        );
        $now = gmdate('Y-m-d\TH:i:s\Z');
        // A removed workspace of the same slug comes back with the new settings (its rows were kept).
        $this->db->run(
            'INSERT INTO workspaces (slug, name, booking, toggl_workspace_id, closing_time, position, removed_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?)
             ON CONFLICT (slug) DO UPDATE SET name = excluded.name, booking = excluded.booking,
                toggl_workspace_id = excluded.toggl_workspace_id, closing_time = excluded.closing_time,
                position = excluded.position, removed_at = NULL, updated_at = excluded.updated_at',
            [$workspace->slug, $workspace->name, $workspace->booking, $workspace->togglWorkspaceId, $workspace->closingTime, $this->lastPosition() + 1, $now, $now],
        );

        return $workspace;
    }

    /**
     * @param  array<string, mixed>  $input  any of name, booking, toggl_workspace_id, closing_time
     */
    public function update(string $slug, array $input): Workspace
    {
        $current = $this->get($slug);
        $booking = array_key_exists('booking', $input) ? $this->booking($input['booking']) : $current->booking;
        $togglWorkspace = array_key_exists('toggl_workspace_id', $input) ? $input['toggl_workspace_id'] : $current->togglWorkspaceId;
        $workspace = new Workspace(
            $current->slug,
            array_key_exists('name', $input) ? $this->name($input['name'], $slug) : $current->name,
            $booking,
            $booking === Workspace::LOCAL && ! array_key_exists('toggl_workspace_id', $input) ? null : $this->togglWorkspace($togglWorkspace, $booking),
            array_key_exists('closing_time', $input) ? $this->closingTime($input['closing_time']) : $current->closingTime,
        );
        $this->db->run(
            'UPDATE workspaces SET name = ?, booking = ?, toggl_workspace_id = ?, closing_time = ?, updated_at = ? WHERE slug = ?',
            [$workspace->name, $workspace->booking, $workspace->togglWorkspaceId, $workspace->closingTime, gmdate('Y-m-d\TH:i:s\Z'), $slug],
        );

        return $workspace;
    }

    /**
     * Swaps a workspace with its neighbour above or below (removed ones skipped); at an end nothing moves.
     */
    public function move(string $slug, mixed $direction): void
    {
        throw_unless(in_array($direction, ['up', 'down'], true), WorkspaceProblem::class, 'A workspace moves up or down.');
        $this->get($slug);
        $order = array_map(fn (Workspace $workspace): string => $workspace->slug, $this->all());
        $at = (int) array_search($slug, $order, true);
        $to = $direction === 'up' ? $at - 1 : $at + 1;
        if ($to < 0 || $to >= count($order)) {
            return;
        }
        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];
        $this->db->transaction(function () use ($order): void {
            foreach ($order as $position => $each) {
                $this->db->run('UPDATE workspaces SET position = ? WHERE slug = ?', [$position + 1, $each]);
            }
        });
    }

    public function remove(string $slug): void
    {
        $this->get($slug);
        $this->db->run('UPDATE workspaces SET removed_at = ? WHERE slug = ?', [gmdate('Y-m-d\TH:i:s\Z'), $slug]);
    }

    private function lastPosition(): int
    {
        $last = $this->db->value('SELECT MAX(position) FROM workspaces WHERE removed_at IS NULL');

        return is_int($last) ? $last : 0;
    }

    private function slug(mixed $value): string
    {
        $slug = is_string($value) ? trim($value) : '';
        throw_if(preg_match('/^[a-z0-9][a-z0-9-]{1,31}$/', $slug) !== 1, WorkspaceProblem::class, "'{$slug}' cannot be a workspace slug: 2 to 32 lowercase letters, digits and -, such as epartment.");

        return $slug;
    }

    private function name(mixed $value, string $slug): string
    {
        $name = is_string($value) ? trim($value) : '';
        throw_if(mb_strlen($name) > 80 || preg_match('/[\r\n]/', $name) === 1, WorkspaceProblem::class, 'A workspace name is one line of at most 80 characters.');

        return $name === '' ? $slug : $name;
    }

    private function booking(mixed $value): string
    {
        throw_unless(in_array($value, [Workspace::TOGGL, Workspace::LOCAL], true), WorkspaceProblem::class, 'A workspace\'s booking is toggl or local.');

        return $value;
    }

    private function togglWorkspace(mixed $value, string $booking): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        throw_if($booking !== Workspace::TOGGL, WorkspaceProblem::class, 'A Toggl workspace is only for a toggl workspace.');
        throw_if(! is_int($value) && ! (is_string($value) && ctype_digit($value)), WorkspaceProblem::class, 'toggl_workspace_id is a number (the Toggl workspace\'s id).');

        return (int) $value;
    }

    private function closingTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $time = is_string($value) ? trim($value) : '';
        throw_if(preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1, WorkspaceProblem::class, "'{$time}' is not a time: give HH:MM, such as 17:00, or nothing to turn it off.");

        return $time;
    }
}

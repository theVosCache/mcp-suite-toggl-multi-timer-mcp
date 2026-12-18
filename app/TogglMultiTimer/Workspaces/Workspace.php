<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Workspaces;

/**
 * One workspace: its settings. Its timers, catalog and token belong to it alone.
 */
final readonly class Workspace
{
    public const string TOGGL = 'toggl';

    public const string LOCAL = 'local';

    public function __construct(
        public string $slug,
        public string $name,
        public string $booking,
        public ?int $togglWorkspaceId,
        public ?string $closingTime,
    ) {}

    public function booksInToggl(): bool
    {
        return $this->booking === self::TOGGL;
    }

    /** The name of its Toggl token in the secret store. */
    public function tokenName(): string
    {
        return self::tokenNameOf($this->slug);
    }

    public static function tokenNameOf(string $slug): string
    {
        return "workspace.{$slug}.toggl";
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (string) $row['slug'],
            (string) $row['name'],
            (string) $row['booking'],
            $row['toggl_workspace_id'] === null ? null : (int) $row['toggl_workspace_id'],
            $row['closing_time'] === null ? null : (string) $row['closing_time'],
        );
    }

    /**
     * @return array{slug: string, name: string, booking: string, toggl_workspace_id: int|null, closing_time: string|null}
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'booking' => $this->booking,
            'toggl_workspace_id' => $this->togglWorkspaceId,
            'closing_time' => $this->closingTime,
        ];
    }
}

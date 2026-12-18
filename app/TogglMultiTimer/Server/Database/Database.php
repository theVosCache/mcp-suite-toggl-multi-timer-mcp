<?php

declare(strict_types=1);

namespace App\TogglMultiTimer\Server\Database;

use Closure;
use PDO;
use TheVosCache\McpSuite\Common\Support\AtomicFile;
use Throwable;

/**
 * The tool's SQLite database (`<home>/togglmultitimer.sqlite`, 0600), opened by the service only. A thin layer over
 * PDO: prepared statements, rows as arrays, a transaction helper, and the schema step in `PRAGMA user_version`.
 */
final readonly class Database
{
    private function __construct(private PDO $pdo, public string $path) {}

    public static function open(string $path): self
    {
        AtomicFile::ensureDirectory(dirname($path));
        if (! file_exists($path)) {
            // Made private before SQLite writes anything into it.
            $umask = umask(0077);
            try {
                touch($path);
            } finally {
                umask($umask);
            }
            chmod($path, 0600);
        }
        $pdo = new PDO('sqlite:'.$path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return new self($pdo, $path);
    }

    /**
     * Runs a statement; the number of rows it changed.
     *
     * @param  array<string|int, mixed>  $params
     */
    public function run(string $sql, array $params = []): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount();
    }

    /**
     * @param  array<string|int, mixed>  $params
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param  array<string|int, mixed>  $params
     * @return array<string, mixed>|null
     */
    public function row(string $sql, array $params = []): ?array
    {
        return $this->rows($sql, $params)[0] ?? null;
    }

    /**
     * The first column of the first row.
     *
     * @param  array<string|int, mixed>  $params
     */
    public function value(string $sql, array $params = []): mixed
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $value = $statement->fetchColumn();

        return $value === false ? null : $value;
    }

    /** Runs SQL without parameters (schema steps). */
    public function exec(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    /**
     * Runs $work in one transaction: all of it, or nothing.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function transaction(Closure $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $throwable) {
            $this->pdo->rollBack();

            throw $throwable;
        }
    }

    /** The schema step this database reached. */
    public function step(): int
    {
        return (int) $this->value('PRAGMA user_version');
    }

    public function setStep(int $step): void
    {
        $this->pdo->exec('PRAGMA user_version = '.$step);
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        return array_map(strval(...), array_column($this->rows("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"), 'name'));
    }
}

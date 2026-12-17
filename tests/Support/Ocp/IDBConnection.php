<?php

declare(strict_types=1);

namespace OCP;

/** Test-only subset of the native Nextcloud interface. */
interface IDBConnection
{
    public function getQueryBuilder();
    public function beginTransaction(): void;
    public function inTransaction(): bool;
    public function commit(): void;
    public function rollBack(): void;
    public function lastInsertId(string $table): int;
}

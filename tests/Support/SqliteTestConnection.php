<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Tests\Support;

use FFI;
use OCP\IDBConnection;
use RuntimeException;

/**
 * Test-only DB port backed by the installed SQLite engine through PHP FFI.
 * Statements, binding, affected rows and transactions are real SQLite;
 * the small QueryBuilder port is not a Nextcloud-DI compatibility proof.
 */
final class SqliteTestConnection implements IDBConnection
{
    private FFI $sqlite;
    private \FFI\CData $connection;
    public bool $failRollback = false;

    public function __construct(string $filename)
    {
        $this->sqlite = FFI::cdef(<<<'C'
typedef struct sqlite3 sqlite3;
typedef struct sqlite3_stmt sqlite3_stmt;
int sqlite3_open(const char *, sqlite3 **);
int sqlite3_close(sqlite3 *);
const char *sqlite3_errmsg(sqlite3 *);
int sqlite3_prepare_v2(sqlite3 *, const char *, int, sqlite3_stmt **, const char **);
int sqlite3_bind_parameter_index(sqlite3_stmt *, const char *);
int sqlite3_bind_int64(sqlite3_stmt *, int, long long);
int sqlite3_bind_null(sqlite3_stmt *, int);
int sqlite3_bind_text(sqlite3_stmt *, int, const char *, int, void *);
int sqlite3_step(sqlite3_stmt *);
int sqlite3_column_count(sqlite3_stmt *);
const char *sqlite3_column_name(sqlite3_stmt *, int);
int sqlite3_column_type(sqlite3_stmt *, int);
long long sqlite3_column_int64(sqlite3_stmt *, int);
const unsigned char *sqlite3_column_text(sqlite3_stmt *, int);
int sqlite3_column_bytes(sqlite3_stmt *, int);
int sqlite3_finalize(sqlite3_stmt *);
int sqlite3_changes(sqlite3 *);
int sqlite3_get_autocommit(sqlite3 *);
long long sqlite3_last_insert_rowid(sqlite3 *);
C, 'libsqlite3.so.0');
        $pointer = $this->sqlite->new('sqlite3 *');
        if ($this->sqlite->sqlite3_open($filename, FFI::addr($pointer)) !== 0)
        {
            throw new RuntimeException('Die synthetische SQLite-Testdatenbank konnte nicht geöffnet werden.');
        }
        $this->connection = $pointer;
    }

    public function __destruct()
    {
        if (isset($this->connection))
        {
            $this->sqlite->sqlite3_close($this->connection);
        }
    }

    public function getQueryBuilder(): SqliteTestQueryBuilder
    {
        return new SqliteTestQueryBuilder($this);
    }

    public function beginTransaction(): void
    {
        $this->rows('BEGIN');
    }

    public function inTransaction(): bool
    {
        return $this->sqlite->sqlite3_get_autocommit($this->connection) === 0;
    }

    public function commit(): void
    {
        $this->rows('COMMIT');
    }

    public function rollBack(): void
    {
        if ($this->failRollback)
        {
            throw new RuntimeException('synthetic rollback unavailable');
        }
        $this->rows('ROLLBACK');
    }

    public function lastInsertId(string $table): int
    {
        return $this->sqlite->sqlite3_last_insert_rowid($this->connection);
    }

    public function execute(string $sql, array $parameters = []): int
    {
        $this->rows($sql, $parameters);
        return $this->sqlite->sqlite3_changes($this->connection);
    }

    public function rows(string $sql, array $parameters = []): array
    {
        $statement = $this->sqlite->new('sqlite3_stmt *');
        if ($this->sqlite->sqlite3_prepare_v2($this->connection, $sql, -1, FFI::addr($statement), null) !== 0)
        {
            throw new RuntimeException($this->sqlite->sqlite3_errmsg($this->connection));
        }
        try
        {
            foreach ($parameters as $name => $value)
            {
                $index = $this->sqlite->sqlite3_bind_parameter_index($statement, $name);
                $result = match (true)
                {
                    $value === null => $this->sqlite->sqlite3_bind_null($statement, $index),
                    is_int($value) => $this->sqlite->sqlite3_bind_int64($statement, $index, $value),
                    is_string($value) => $this->sqlite->sqlite3_bind_text($statement, $index, $value, strlen($value), FFI::cast('void *', -1)),
                    default => throw new RuntimeException('Ungültiger synthetischer SQL-Parameter.'),
                };
                if ($index === 0 || $result !== 0)
                {
                    throw new RuntimeException('Ein synthetischer SQL-Parameter konnte nicht gebunden werden.');
                }
            }
            $rows = [];
            while (($result = $this->sqlite->sqlite3_step($statement)) === 100)
            {
                $row = [];
                for ($column = 0; $column < $this->sqlite->sqlite3_column_count($statement); $column++)
                {
                    $name = $this->sqlite->sqlite3_column_name($statement, $column);
                    $type = $this->sqlite->sqlite3_column_type($statement, $column);
                    $row[$name] = match ($type)
                    {
                        1 => $this->sqlite->sqlite3_column_int64($statement, $column),
                        5 => null,
                        3 => FFI::string(
                            FFI::cast('char *', $this->sqlite->sqlite3_column_text($statement, $column)),
                            $this->sqlite->sqlite3_column_bytes($statement, $column),
                        ),
                        default => throw new RuntimeException('Unerwarteter Datentyp in der synthetischen Testdatenbank.'),
                    };
                }
                $rows[] = $row;
            }
            if ($result !== 101)
            {
                throw new RuntimeException($this->sqlite->sqlite3_errmsg($this->connection));
            }
            return $rows;
        }
        finally
        {
            $this->sqlite->sqlite3_finalize($statement);
        }
    }
}

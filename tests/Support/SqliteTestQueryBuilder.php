<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Tests\Support;

use InvalidArgumentException;

/** Small test port for the native operations used by CaseRepository. */
final class SqliteTestQueryBuilder
{
    private string $operation = '';
    private string $table = '';
    private array $columns = [];
    private array $values = [];
    private array $predicates = [];
    private array $parameters = [];
    private array $orderings = [];

    private int $maxResults = 0;
    private int $firstResult = 0;

    public function __construct(private readonly SqliteTestConnection $connection)
    {
    }

    public function select(string ...$columns): self
    {
        $this->operation = 'SELECT';
        $this->columns = $columns;
        return $this;
    }

    public function from(string $table): self
    {
        $this->table = self::identifier($table);
        return $this;
    }

    public function insert(string $table): self
    {
        $this->operation = 'INSERT';
        return $this->from($table);
    }

    public function update(string $table): self
    {
        $this->operation = 'UPDATE';
        return $this->from($table);
    }

    public function delete(string $table): self
    {
        $this->operation = 'DELETE';
        return $this->from($table);
    }

    public function values(array $values): self
    {
        $this->values = $values;
        return $this;
    }

    public function set(string $column, string $value): self
    {
        $this->values[$column] = $value;
        return $this;
    }

    public function expr(): self
    {
        return $this;
    }

    public function eq(string $column, string $parameter): string
    {
        return self::identifier($column) . ' = ' . $parameter;
    }

    public function lt(string $column, string $parameter): string
    {
        return self::identifier($column) . ' < ' . $parameter;
    }

    /** @param list<string> $parameters */
    public function in(string $column, array $parameters): string
    {
        return self::identifier($column) . ' IN (' . implode(', ', $parameters) . ')';
    }

    public function where(string $predicate): self
    {
        $this->predicates = [$predicate];
        return $this;
    }

    public function andWhere(string $predicate): self
    {
        $this->predicates[] = $predicate;
        return $this;
    }

    public function createNamedParameter(mixed $value, mixed $type = null): string
    {
        $name = ':parameter' . (count($this->parameters) + 1);
        $this->parameters[$name] = $value;
        return $name;
    }

    public function setMaxResults(int $limit): self
    {
        $this->maxResults = $limit;
        return $this;
    }

    public function setFirstResult(int $offset): self
    {
        $this->firstResult = $offset;
        return $this;
    }

    public function func(): SqliteTestFunc
    {
        return new SqliteTestFunc();
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orderings[] = self::identifier($column) . ' ' . $direction;
        return $this;
    }

    public function executeStatement(): int
    {
        return $this->connection->execute($this->sql(), $this->parameters);
    }

    public function getLastInsertId(): int
    {
        return $this->connection->lastInsertId($this->table);
    }

    public function executeQuery(): SqliteTestResult
    {
        return new SqliteTestResult($this->connection->rows($this->sql(), $this->parameters));
    }

    private function sql(): string
    {
        $sql = match ($this->operation)
        {
            'SELECT' => 'SELECT ' . implode(', ', array_map(self::column(...), $this->columns)) . ' FROM ' . $this->table,
            'INSERT' => 'INSERT INTO ' . $this->table . ' (' . implode(', ', array_map(self::identifier(...), array_keys($this->values))) . ') VALUES (' . implode(', ', $this->values) . ')',
            'UPDATE' => 'UPDATE ' . $this->table . ' SET ' . implode(', ', array_map(
                static fn (string $column, string $value): string => self::identifier($column) . ' = ' . $value,
                array_keys($this->values),
                array_values($this->values),
            )),
            'DELETE' => 'DELETE FROM ' . $this->table,
            default => throw new InvalidArgumentException('Unbekannte synthetische QueryBuilder-Operation.'),
        };
        if ($this->predicates !== [])
        {
            $sql .= ' WHERE ' . implode(' AND ', $this->predicates);
        }
        if ($this->orderings !== [])
        {
            $sql .= ' ORDER BY ' . implode(', ', $this->orderings);
        }
        if ($this->maxResults > 0)
        {
            $sql .= ' LIMIT ' . $this->maxResults;
        }
        if ($this->firstResult > 0)
        {
            $sql .= ' OFFSET ' . $this->firstResult;
        }
        return $sql;
    }

    private static function column(string $value): string
    {
        // Interne Funktionsausdrücke (z. B. COUNT(*) AS "cnt") kommen nur aus func() und bleiben roh
        if (str_contains($value, '('))
        {
            return $value;
        }
        return self::identifier($value);
    }

    public static function identifier(string $value): string
    {
        if (preg_match('/\A[a-z_][a-z0-9_]*\z/', $value) !== 1)
        {
            throw new InvalidArgumentException('Ungültiger synthetischer SQL-Bezeichner.');
        }
        return '"' . $value . '"';
    }
}


final class SqliteTestFunc
{
    public function count(string $expression = '*', ?string $alias = null): string
    {
        $expr = 'COUNT(' . ($expression === '*' ? '*' : SqliteTestQueryBuilder::identifier($expression)) . ')';
        return $alias !== null ? $expr . ' AS ' . SqliteTestQueryBuilder::identifier($alias) : $expr;
    }
}


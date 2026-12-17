<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Tests\Support;

final class SqliteTestResult
{
    public function __construct(private array $rows)
    {
    }

    public function fetchAssociative(): array | false
    {
        return array_shift($this->rows) ?? false;
    }

    public function closeCursor(): bool
    {
        $this->rows = [];
        return true;
    }
}

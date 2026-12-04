<?php

declare(strict_types=1);

namespace OCP\DB\QueryBuilder;

/** Test-only parameter identifiers, not a second production query builder. */
interface IQueryBuilder
{
    public const PARAM_INT = 1;
    public const PARAM_STR = 2;
    public const PARAM_NULL = 0;
}

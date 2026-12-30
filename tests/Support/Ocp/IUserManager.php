<?php

declare(strict_types=1);

namespace OCP;

interface IUserManager
{
    public function get(string $userId): ?IUser;
    public function userExists(string $userId): bool;
    /** @return list<IUser> */
    public function search(string $pattern, ?int $limit = null, ?int $offset = null): array;
}

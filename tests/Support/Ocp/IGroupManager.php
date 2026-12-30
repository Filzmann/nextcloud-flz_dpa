<?php

declare(strict_types=1);

namespace OCP;

/** Test-only subset of the native Nextcloud interface. */
interface IGroupManager
{
    public function groupExists($gid);
    public function isInGroup($userId, $group);
    public function isAdmin(string $userId): bool;
    /** @return list<string> */
    public function getUserGroupIds(IUser $user): array;
}

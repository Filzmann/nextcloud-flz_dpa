<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

interface DetailedPermissionChangeHandler extends PermissionChangeHandler {
    public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool;
    public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
    public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array;
}

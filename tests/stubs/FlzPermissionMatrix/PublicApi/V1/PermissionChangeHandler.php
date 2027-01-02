<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

interface PermissionChangeHandler {
    public function descriptor(): PermissionChangeHandlerDescriptor;
    public function supports(string $objectType, string $object, string $appId): bool;
    public function grant(string $object, string $appId, string $group): array;
    public function revoke(string $object, string $appId, string $group): array;
}

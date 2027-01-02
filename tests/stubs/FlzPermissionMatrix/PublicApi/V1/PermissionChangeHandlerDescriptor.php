<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

final class PermissionChangeHandlerDescriptor {
    public function __construct(
        private string $appId,
        private string $displayName,
        private string $contractVersion,
        private array $capabilities,
    ) {}

    public function appId(): string { return $this->appId; }
    public function displayName(): string { return $this->displayName; }
    public function contractVersion(): string { return $this->contractVersion; }
    public function capabilities(): array { return $this->capabilities; }
}

<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\PublicApi\V1;

use InvalidArgumentException;

final class ProviderDescriptor {
    public function __construct(
        private string $appId,
        private string $displayName,
        private string $contractVersion,
        private array $subjectTypes,
        private array $capabilities,
        private int $maxPageSize,
    ) {
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $appId)) {
            throw new InvalidArgumentException('Ungültige Provider-App-ID.');
        }
    }
    public function appId(): string { return $this->appId; }
    public function displayName(): string { return $this->displayName; }
    public function contractVersion(): string { return $this->contractVersion; }
    public function subjectTypes(): array { return $this->subjectTypes; }
    public function supportsSubjectType(string $subjectType): bool { return in_array($subjectType, $this->subjectTypes, true); }
    public function capabilities(): array { return $this->capabilities; }
    public function maxPageSize(): int { return $this->maxPageSize; }
}

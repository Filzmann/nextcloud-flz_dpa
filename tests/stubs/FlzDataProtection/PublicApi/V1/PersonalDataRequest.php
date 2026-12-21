<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\PublicApi\V1;

use InvalidArgumentException;

final class PersonalDataRequest {
    public function __construct(
        private DataSubjectRef $subject,
        private string $language,
        private string $purpose,
        private int $pageLimit,
        private array $providerCursors = [],
    ) {
        if ($language === '' || $purpose === '' || $pageLimit < 1 || $pageLimit > 1000) {
            throw new InvalidArgumentException('Ungültige personenbezogene Datenanfrage.');
        }
    }
    public function subject(): DataSubjectRef { return $this->subject; }
    public function language(): string { return $this->language; }
    public function purpose(): string { return $this->purpose; }
    public function pageLimit(): int { return $this->pageLimit; }
    public function cursor(): ?string { return $this->providerCursors['flz_dpa'] ?? null; }
}

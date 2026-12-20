<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\PublicApi\V1;

use InvalidArgumentException;

final class PersonalDataEntry {
    public function __construct(
        private string $categoryId,
        private string $categoryLabel,
        private string $reference,
        private string $summary,
        private string $purpose,
        private string $source,
        private array $recipientCategories,
        private string $retention,
        private string $thirdCountryTransfer,
        private string $automatedDecision,
        private ?string $thirdPartyContentNotice,
        private array $attributes,
    ) {
        foreach ([$categoryId, $categoryLabel, $reference, $summary, $purpose, $source, $retention, $thirdCountryTransfer, $automatedDecision] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Erforderliche personenbezogene Metadaten fehlen.');
            }
        }
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $categoryId) || $recipientCategories === []) {
            throw new InvalidArgumentException('Ungültige personenbezogene Datenkategorie oder -Empfänger.');
        }
    }
    public function categoryId(): string { return $this->categoryId; }
    public function categoryLabel(): string { return $this->categoryLabel; }
    public function reference(): string { return $this->reference; }
    public function summary(): string { return $this->summary; }
    public function purpose(): string { return $this->purpose; }
    public function source(): string { return $this->source; }
    public function recipientCategories(): array { return $this->recipientCategories; }
    public function retention(): string { return $this->retention; }
    public function thirdCountryTransfer(): string { return $this->thirdCountryTransfer; }
    public function automatedDecision(): string { return $this->automatedDecision; }
    public function thirdPartyContentNotice(): ?string { return $this->thirdPartyContentNotice; }
    public function attributes(): array { return $this->attributes; }
}

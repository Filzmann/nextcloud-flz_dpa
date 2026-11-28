<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Privacy;

use DomainException;
use InvalidArgumentException;
use JsonException;
use OCA\FlzDataProtection\PublicApi\V1\ProcessingMetadataCatalog;
use OCA\FlzDataProtection\PublicApi\V1\ProcessingMetadataProvider;
use OCA\FlzDataProtection\PublicApi\V1\ProcessingMetadataProviderDescriptor;

final class FlzDpaProcessingMetadataProvider implements ProcessingMetadataProvider {
    public function __construct(private ?string $catalogFile = null) {}

    public function descriptor(): ProcessingMetadataProviderDescriptor {
        return new ProcessingMetadataProviderDescriptor('flz_dpa', 'Datenschutz-Center', '1.0');
    }

    public function catalog(): ProcessingMetadataCatalog {
        $path = $this->catalogFile ?? dirname(__DIR__, 2) . '/resources/privacy-processing.json';
        if (!is_file($path)) {
            throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist nicht verfügbar.');
        }

        try {
            $content = file_get_contents($path);
            if ($content === false) {
                throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist nicht verfügbar.');
            }
            $payload = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($payload)) {
                throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist ungültig.');
            }
            return ProcessingMetadataCatalog::fromArray($payload);
        } catch (JsonException|InvalidArgumentException) {
            throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist ungültig.');
        }
    }
}

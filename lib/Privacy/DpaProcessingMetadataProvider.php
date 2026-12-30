<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Privacy;

use DomainException;
use InvalidArgumentException;
use JsonException;
use OCA\FlzDataProtection\PublicApi\V1\ProcessingMetadataCatalog;
use OCA\FlzDataProtection\PublicApi\V1\ProcessingMetadataProvider;
use OCA\FlzDataProtection\PublicApi\V1\ProcessingMetadataProviderDescriptor;

/**
 * Veröffentlicht den app-eigenen Verarbeitungskatalog
 * (resources/privacy-processing.json) als kanonische Quelle der fachlichen
 * Metadaten. Der Katalog enthält niemals personenbezogene Laufzeitdaten.
 */
final class DpaProcessingMetadataProvider implements ProcessingMetadataProvider
{
    public function __construct(private readonly ?string $catalogFile = null)
    {
    }

    public function descriptor(): ProcessingMetadataProviderDescriptor
    {
        return new ProcessingMetadataProviderDescriptor('flz_dpa', 'DPA-Fallsteuerung', '1.0');
    }

    public function catalog(): ProcessingMetadataCatalog
    {
        $path = $this->catalogFile ?? dirname(__DIR__, 2) . '/resources/privacy-processing.json';
        if (!is_file($path))
        {
            throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist nicht verfügbar.');
        }

        try
        {
            $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($payload))
            {
                throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist ungültig.');
            }
            return ProcessingMetadataCatalog::fromArray($payload);
        }
        catch (JsonException | InvalidArgumentException)
        {
            throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist ungültig.');
        }
    }
}

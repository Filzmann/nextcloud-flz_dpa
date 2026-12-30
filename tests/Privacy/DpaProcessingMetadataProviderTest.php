<?php

declare(strict_types=1);

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDpa\Privacy\DpaProcessingMetadataProvider;
    use OCA\FlzDpa\Privacy\DpaProcessingMetadataProviderListener;
    use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;

    /*
     * Invariante: Der Verarbeitungskatalog ist schema-konform (alle Pflichtfelder
     * des Vertrags docs/contracts/privacy-processing-metadata.schema.json),
     * nennt die beschlossene Löschfrist (P6M ab endgültigem Abschluss, Aktion
     * delete) und weist die kundenlokale Rechtsgrundlage als blockierende
     * PRIVACY-DECISION-REQUIRED aus, statt eine technische Default-Rechtsgrundlage
     * zu behaupten. Der Katalog enthält keine personenbezogenen Laufzeitdaten.
     */

    $provider = new DpaProcessingMetadataProvider();
    $descriptor = $provider->descriptor();
    if ($descriptor->appId() !== 'flz_dpa' || $descriptor->contractVersion() !== '1.0')
    {
        throw new RuntimeException('Der Provider-Deskriptor muss flz_dpa in Vertragsversion 1.0 liefern.');
    }

    $catalog = $provider->catalog();
    if ($catalog->appId() !== 'flz_dpa')
    {
        throw new RuntimeException('Der Katalog muss die App-ID flz_dpa tragen.');
    }
    $payload = $catalog->toArray();
    if ($payload['schema_version'] !== '1.0')
    {
        throw new RuntimeException('schema_version muss 1.0 sein.');
    }
    if (array_keys($payload) !== ['schema_version', 'app_id', 'processings'])
    {
        throw new RuntimeException('Der Katalog darf keine zusätzlichen Top-Level-Felder enthalten (personal_runtime_data ist verboten).');
    }
    $ids = $catalog->processingIds();
    sort($ids);
    if ($ids !== ['dpa_faelle', 'dpa_fall_audit', 'dpa_fall_dokumentation'])
    {
        throw new RuntimeException('Erwartete processing_ids dpa_faelle, dpa_fall_audit und dpa_fall_dokumentation, erhalten: ' . implode(', ', $ids));
    }

    $requiredKeys = [
        'processing_id', 'name', 'controller', 'data_categories', 'data_subjects', 'purposes',
        'access_roles', 'recipients', 'data_sources', 'legal_basis', 'retention', 'logging',
        'backup', 'exports_and_reports', 'data_subject_rights', 'international_transfers',
        'automated_decisions', 'special_safeguards', 'systems',
    ];
    foreach ($payload['processings'] as $processing)
    {
        $missing = array_diff($requiredKeys, array_keys($processing));
        if ($missing !== [])
        {
            throw new RuntimeException('Der Verarbeitung ' . $processing['processing_id'] . ' fehlen Pflichtfelder: ' . implode(', ', $missing));
        }
        if (!preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $processing['processing_id']))
        {
            throw new RuntimeException('Ungültige processing_id: ' . $processing['processing_id']);
        }
        if (array_keys($processing['controller']) !== ['component', 'business_owner'])
        {
            throw new RuntimeException('Controller der Verarbeitung ' . $processing['processing_id'] . ' ist ungültig.');
        }
        $retention = $processing['retention'];
        if (($retention['action'] ?? null) !== 'delete' || ($retention['duration_or_deadline'] ?? '') !== 'P6M (sechs Monate nach dem endgültigen Abschluss)' && !str_starts_with((string)($retention['duration_or_deadline'] ?? ''), 'P6M'))
        {
            throw new RuntimeException('Die Retention der Verarbeitung ' . $processing['processing_id'] . ' muss delete nach P6M sein.');
        }
        $legalBasis = $processing['legal_basis'];
        if (!is_array($legalBasis) || ($legalBasis['status'] ?? null) !== 'PRIVACY-DECISION-REQUIRED' || ($legalBasis['blocking'] ?? null) !== true)
        {
            throw new RuntimeException('Die kundenlokale Rechtsgrundlage muss als blockierende PRIVACY-DECISION-REQUIRED ausgewiesen sein: ' . $processing['processing_id']);
        }
        foreach (['article_15', 'rectification', 'restriction', 'erasure_or_anonymization'] as $right)
        {
            if (!isset($processing['data_subject_rights'][$right]))
            {
                throw new RuntimeException('Recht ' . $right . ' fehlt in ' . $processing['processing_id']);
            }
        }
    }

    // Listener registriert den Provider am Event.
    $event = new RegisterProcessingMetadataProvidersEvent();
    (new DpaProcessingMetadataProviderListener($provider))->handle($event);
    if (($event->providers()['flz_dpa'] ?? null) !== $provider)
    {
        throw new RuntimeException('Der Listener muss den Provider am Registrierungs-Event anmelden.');
    }

    // Ungültiger Katalogpfad wird sichtbar als DomainException gemeldet (kein Fallback).
    try
    {
        (new DpaProcessingMetadataProvider('/nonexistent/privacy-processing.json'))->catalog();
        throw new RuntimeException('Ein fehlender Katalog darf nicht still akzeptiert werden.');
    }
    catch (DomainException)
    {
    }

    echo "DpaProcessingMetadataProviderTest: OK\n";
}

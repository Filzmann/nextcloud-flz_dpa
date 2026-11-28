<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event { public function __construct() {} }
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace {
    require_once __DIR__ . '/bootstrap.php';

    use OCA\FlzDpa\Privacy\FlzDpaProcessingMetadataProvider;
    use OCA\FlzDpa\Privacy\FlzDpaProcessingMetadataProviderListener;
    use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
    use OCP\EventDispatcher\Event;

    $provider = new FlzDpaProcessingMetadataProvider();
    $catalog = $provider->catalog();
    $descriptor = $provider->descriptor();
    if ($descriptor->appId() !== 'flz_dpa' || $descriptor->displayName() !== 'Datenschutz-Center' || $descriptor->contractVersion() !== '1.0') {
        throw new RuntimeException('Der Processing-Metadata-Provider beschreibt Datenschutz-Center nicht korrekt.');
    }
    if ($catalog->appId() !== 'flz_dpa') {
        throw new RuntimeException('Processing-Metadata-Provider und Katalog verwenden nicht die kanonische App-ID.');
    }
    if ($catalog->processingIds() !== ["provider_registry_and_subject_reports"]) {
        throw new RuntimeException('Der app-lokale Processing-Katalog ist unvollständig.');
    }
    if (array_key_exists('personal_runtime_data', $catalog->toArray())) {
        throw new RuntimeException('Der Processing-Katalog enthält personenbezogene Laufzeitdaten.');
    }

    $missing = new FlzDpaProcessingMetadataProvider('/nicht/vorhanden.json');
    try {
        $missing->catalog();
        throw new RuntimeException('Ein fehlender Katalog muss eine DomainException werfen.');
    } catch (DomainException $e) {
        if (!str_contains($e->getMessage(), 'nicht verfügbar')) throw $e;
    }

    $tmpInvalid = tempnam(sys_get_temp_dir(), 'catalog');
    file_put_contents($tmpInvalid, '{ungültig');
    try {
        (new FlzDpaProcessingMetadataProvider($tmpInvalid))->catalog();
        throw new RuntimeException('Ungültiges JSON muss eine DomainException werfen.');
    } catch (DomainException $e) {
        if (!str_contains($e->getMessage(), 'ungültig')) throw $e;
    } finally {
        unlink($tmpInvalid);
    }

    $tmpScalar = tempnam(sys_get_temp_dir(), 'catalog');
    file_put_contents($tmpScalar, '"nur text"');
    try {
        (new FlzDpaProcessingMetadataProvider($tmpScalar))->catalog();
        throw new RuntimeException('Eine nicht-objektartige Wurzel muss eine DomainException werfen.');
    } catch (DomainException $e) {
        if (!str_contains($e->getMessage(), 'ungültig')) throw $e;
    } finally {
        unlink($tmpScalar);
    }

    $registration = new RegisterProcessingMetadataProvidersEvent();
    $listener = new FlzDpaProcessingMetadataProviderListener($provider);
    $listener->handle(new Event());
    if ($registration->providers() !== []) {
        throw new RuntimeException('Ein fremdes Event registriert den Processing-Metadata-Provider.');
    }
    $listener->handle($registration);
    if (($registration->providers()['flz_dpa'] ?? null) !== $provider) {
        throw new RuntimeException('Der Processing-Metadata-Provider wird nicht lazy registriert.');
    }

    $application = (string)file_get_contents(dirname(__DIR__) . '/lib/AppInfo/Application.php');
    if (!str_contains($application, 'RegisterProcessingMetadataProvidersEvent::class')) {
        throw new RuntimeException('Der Processing-Metadata-Provider ist nicht im App-Bootstrap registriert.');
    }

    echo "FlzDpaProcessingMetadataProviderTest: OK\n";
}

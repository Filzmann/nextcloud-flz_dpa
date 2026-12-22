<?php

declare(strict_types=1);

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDpa\Db\CaseAuditAction;
    use OCA\FlzDpa\Db\CaseRepository;
    use OCA\FlzDpa\Domain\CaseField;
    use OCA\FlzDpa\Domain\CaseFile;
    use OCA\FlzDpa\Domain\DpaActor;
    use OCA\FlzDpa\Domain\DpaParty;
    use OCA\FlzDpa\Privacy\DpaPersonalDataProvider;
    use OCA\FlzDpa\Privacy\DpaPersonalDataProviderListener;
    use OCA\FlzDpa\Privacy\DpaProcessingMetadataProvider;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCA\FlzDpa\Tests\Support\SqliteTestConnection;
    use OCA\FlzDataProtection\PublicApi\V1\DataSubjectRef;
    use OCA\FlzDataProtection\PublicApi\V1\PersonalDataRequest;
    use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;

    /*
     * Invariante (Art. 15): Die Auskunft liefert ausschließlich eigene Fälle
     * (betroffene Assistenzkraft oder eröffnende Person), niemals Fremdfälle.
     * Beitrags-Freitexte und Audit-Inhalte werden nicht ausgegeben
     * (Drittpersonenschutz); der Status ist daher immer 'partial'.
     * Persistenz läuft auf echter SQLite (FFI).
     */
    if (!extension_loaded('FFI'))
    {
        fwrite(STDERR, "DpaPersonalDataProviderTest: nicht vollständig verifiziert (PHP-FFI fehlt).\n");
        exit(2);
    }

    $context = new DpaTestContext();
    $filename = tempnam(sys_get_temp_dir(), 'flz_dpa_privacy_') . '.sqlite';
    $db = new SqliteTestConnection($filename);
    $db->execute('CREATE TABLE flz_dpa_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_uid TEXT NOT NULL, revision INTEGER NOT NULL, state TEXT NOT NULL, closed_at INTEGER NULL, payload TEXT NOT NULL)');
    $db->execute('CREATE TABLE flz_dpa_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, actor_uid TEXT NOT NULL, actor_party TEXT NOT NULL, action TEXT NOT NULL, occurred_at INTEGER NOT NULL, from_revision INTEGER NOT NULL, to_revision INTEGER NOT NULL, from_state TEXT NULL, to_state TEXT NOT NULL, closure_reason TEXT NULL)');
    $db->execute('CREATE TABLE flz_dpa_case_log (id INTEGER PRIMARY KEY AUTOINCREMENT, case_id INTEGER NOT NULL, kind TEXT NOT NULL, occurred_at TEXT NULL, result TEXT NULL, note TEXT NULL, actor_uid TEXT NOT NULL, created_at INTEGER NOT NULL)');
    $repository = new CaseRepository($db);
    $brActor = new DpaActor('br-user', DpaParty::BR);
    $aliceBrActor = new DpaActor('alice', DpaParty::BR);
    $now = new DateTimeImmutable('@' . $context->clock->getTime());

    // Synthetischer Marker, der ausschließlich im Freitext-Beitrag der Testdaten landet.
    $marker = 'SYNTH-FREITEXT-MARKER-9f27c1e4';

    // Fall A: alice ist die betroffene Assistenzkraft, br-user eröffnet, Beitrag mit Marker + BR-Stunden.
    $caseA = new CaseFile('alice', $now, $brActor, [], ['assistenten-demo'], 'eb-demo');
    $storedA = $repository->create($caseA, $brActor, $now);
    $caseA->addContribution($brActor, $storedA->revision, CaseField::NEGOTIATION, 'Verhandlung geheim ' . $marker);
    $caseA->recordBrHours($brActor, $storedA->revision + 1, '2026-11', 500);
    $storedA = $repository->save($storedA, $brActor, CaseAuditAction::UPDATE, $now);

    // Fall B: bob ist betroffen — Fremdfall für alice.
    $repository->create(new CaseFile('bob', $now, $brActor, [], ['assistenten-demo'], 'eb-demo'), $brActor, $now);

    // Fall C: alice eröffnet selbst einen Fall für carol.
    $storedC = $repository->create(new CaseFile('carol', $now, $aliceBrActor, [], ['assistenten-demo'], 'eb-demo'), $aliceBrActor, $now);

    $provider = new DpaPersonalDataProvider($repository, new DpaProcessingMetadataProvider());

    // Descriptor
    $d = $provider->descriptor();
    if ($d->appId() !== 'flz_dpa' || !$d->supportsSubjectType('nextcloud-user'))
    {
        throw new RuntimeException('Descriptor muss appId und nextcloud-user liefern.');
    }

    // Positiv: alice sieht genau ihre beiden Fälle (A als Betroffene, C als Eröffnerin), nicht den Fall B.
    $page = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'alice'), 'de', 'Auskunft', 100));
    if ($page->status() !== 'partial')
    {
        throw new RuntimeException('Status muss partial sein (Freitext-Ausschluss).');
    }
    $references = array_map(static fn($e) => $e->reference(), $page->entries());
    sort($references);
    if ($references !== ['fall:' . $storedA->id, 'fall:' . $storedC->id])
    {
        throw new RuntimeException('Genau die eigenen Fälle erwarten, erhalten: ' . implode(', ', $references));
    }
    if (count($page->restrictions()) < 3)
    {
        throw new RuntimeException('Restrictions müssen den Freitext- und Audit-Ausschluss erklären.');
    }

    $entryA = null;
    $entryC = null;
    foreach ($page->entries() as $entry)
    {
        if ($entry->reference() === 'fall:' . $storedA->id)
        {
            $entryA = $entry;
        }
        else
        {
            $entryC = $entry;
        }
    }
    $attrsA = $entryA->attributes();
    if (($attrsA['Anzahl Beiträge'] ?? null) !== 1 || ($attrsA['Anzahl Stunden-Einträge'] ?? null) !== 1 || ($attrsA['Anzahl Audit-Einträge'] ?? 0) < 1)
    {
        throw new RuntimeException('Attribute müssen Anzahlen enthalten: ' . json_encode($attrsA));
    }
    if (array_key_exists('Eröffnet von', $attrsA))
    {
        throw new RuntimeException('Fall A wurde von br-user eröffnet; "Eröffnet von" darf für alice nicht erscheinen.');
    }
    if (($entryC->attributes()['Eröffnet von'] ?? null) !== 'alice')
    {
        throw new RuntimeException('Fall C wurde von alice eröffnet; "Eröffnet von" muss erscheinen.');
    }
    $categories = $entryA->recipientCategories();
    if ($categories === [] || !str_contains(implode(' ', $categories), 'Fallbeteiligte'))
    {
        throw new RuntimeException('Die Empfängerkategorien müssen aus dem Verarbeitungskatalog stammen.');
    }
    if (!str_contains($entryA->retention(), 'P6M'))
    {
        throw new RuntimeException('Die Retention muss die beschlossene Frist P6M nennen.');
    }

    // Positivkontrolle: Der Marker liegt tatsächlich im Freitext-Rohdaten des Falls A.
    $rawA = (string)$repository->rowFor($storedA->id)['payload'];
    if (!str_contains($rawA, $marker))
    {
        throw new RuntimeException('Positivkontrolle fehlgeschlagen: Marker fehlt in den Test-Rohdaten.');
    }
    // Negativ: Der Marker darf nirgends in der gesamten Auskunft erscheinen.
    $export = json_encode([
        'status' => $page->status(),
        'restrictions' => $page->restrictions(),
        'nextCursor' => $page->nextCursor(),
        'entries' => array_map(static fn($e) => [
            'categoryId' => $e->categoryId(),
            'categoryLabel' => $e->categoryLabel(),
            'reference' => $e->reference(),
            'summary' => $e->summary(),
            'purpose' => $e->purpose(),
            'source' => $e->source(),
            'recipientCategories' => $e->recipientCategories(),
            'retention' => $e->retention(),
            'thirdCountryTransfer' => $e->thirdCountryTransfer(),
            'automatedDecision' => $e->automatedDecision(),
            'thirdPartyContentNotice' => $e->thirdPartyContentNotice(),
            'attributes' => $e->attributes(),
        ], $page->entries()),
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (str_contains($export, $marker) || str_contains($export, 'Verhandlung geheim'))
    {
        throw new RuntimeException('Freitext darf nicht in der Auskunft erscheinen.');
    }

    // Negativ: bob sieht nur seinen eigenen Fall.
    $pageBob = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'bob'), 'de', 'Auskunft', 100));
    if (count($pageBob->entries()) !== 1)
    {
        throw new RuntimeException('Bob darf nur seinen eigenen Fall sehen.');
    }
    // Negativ: unbekannte Person erhält keine Einträge.
    $pageNobody = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'nobody'), 'de', 'Auskunft', 100));
    if ($pageNobody->entries() !== [])
    {
        throw new RuntimeException('Eine unbekannte Person darf keine Fälle erhalten.');
    }
    // Negativ: fremder Subjekttyp ist nicht anwendbar.
    $pageOther = $provider->collect(new PersonalDataRequest(new DataSubjectRef('company-contact', 'alice'), 'de', 'Auskunft', 100));
    if ($pageOther->status() !== 'not_applicable')
    {
        throw new RuntimeException('Ein fremder Subjekttyp muss not_applicable liefern.');
    }
    // Negativ: Cursor-Paging wird abgelehnt.
    try
    {
        $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'alice'), 'de', 'Auskunft', 100, ['flz_dpa' => 'cursor-1']));
        throw new RuntimeException('Cursor-Paging darf nicht akzeptiert werden.');
    }
    catch (InvalidArgumentException)
    {
    }
    // Ausgabelimit: Seite mit Limit 1 meldet Einschränkung.
    $limited = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'alice'), 'de', 'Auskunft', 1));
    if (count($limited->entries()) !== 1 || !in_array('Ausgabelimit erreicht; weitere eigene Fälle können vorhanden sein.', $limited->restrictions(), true))
    {
        throw new RuntimeException('Das Ausgabelimit muss sichtbar gemeldet werden.');
    }

    // Listener registriert den Provider am Event.
    $event = new RegisterPersonalDataProvidersEvent();
    (new DpaPersonalDataProviderListener($provider))->handle($event);
    if (($event->providers()['flz_dpa'] ?? null) !== $provider)
    {
        throw new RuntimeException('Der Listener muss den Provider am Registrierungs-Event anmelden.');
    }

    echo "DpaPersonalDataProviderTest: OK\n";
}

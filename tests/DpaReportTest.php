<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Service\DpaCaseService;
use OCA\FlzDpa\Tests\Support\DpaTestContext;

/*
 * Invariante Ablaufbericht: Es gibt genau einen Ablaufbericht BR (report_br) und
 * einen der GF (report_gf). Jeder Bericht wird nur von seiner Partei befüllt;
 * Einträge sind append-only (reviseContribution verweigert Berichtsfelder) und
 * tragen ein Erfassungsdatum (created_at). Der BR sieht beide Berichte, die GF
 * nur ihren eigenen; Berichtsfelder sind nicht freigebbar. Alt-Snapshots ohne
 * created_at hydratisieren mit null. In-Memory-Service-Test; beweist weder DB noch HTTP.
 */
function reportAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

function reportExpectRejection(callable $operation, string $message): void
{
    try
    {
        $operation();
    }
    catch (DomainException | InvalidArgumentException)
    {
        return;
    }
    throw new RuntimeException($message);
}

$context = new DpaTestContext();
$service = new DpaCaseService($context->resolver(), $context->timezone(), $context->clock);
// Testuhr: 2026-12-04T09:00:00Z
$case = $service->openCase('employee-demo', 'assistenten-demo', 'eb-demo', new DateTimeImmutable('2026-12-01T09:00:00+00:00'));

// Allow: BR hängt einen Eintrag an den Ablaufbericht BR an; created_at ist gesetzt.
$brEntryId = $service->addContribution($case, $case->revision(), CaseField::REPORT_BR, 'Erster BR-Eintrag');
$brEntry = $case->snapshot()['contributions'][$brEntryId - 1] ?? null;
reportAssertSame('report_br', $brEntry['field'] ?? null, 'Der BR-Eintrag muss im Feld report_br landen.');
reportAssertSame('2026-12-04T09:00:00.000000+00:00', $brEntry['created_at'] ?? null, 'Ein Berichtseintrag muss ein Erfassungsdatum tragen.');

// Deny: GF darf report_br nicht befüllen, BR nicht report_gf.
$context->user->uid = 'gf-user';
reportExpectRejection(fn () => $service->addContribution($case, $case->revision(), CaseField::REPORT_BR, 'GF tut BR-Bericht'), 'Die GF darf den BR-Ablaufbericht nicht befüllen.');
$context->user->uid = 'br-user';
reportExpectRejection(fn () => $service->addContribution($case, $case->revision(), CaseField::REPORT_GF, 'BR tut GF-Bericht'), 'Der BR darf den GF-Ablaufbericht nicht befüllen.');

// Allow: GF befüllt ihren eigenen Bericht.
$context->user->uid = 'gf-user';
$gfEntryId = $service->addContribution($case, $case->revision(), CaseField::REPORT_GF, 'Erster GF-Eintrag');
$context->user->uid = 'br-user';

// Allow: BR sieht beide Berichte mit Datum; GF sieht nur report_gf.
$brView = $service->view($case);
reportAssertSame('Erster BR-Eintrag', $brView['report_br'][0]['text'] ?? null, 'Der BR muss seinen Ablaufbericht sehen.');
reportAssertSame('Erster GF-Eintrag', $brView['report_gf'][0]['text'] ?? null, 'Der BR muss auch den GF-Ablaufbericht sehen.');
reportAssertSame('2026-12-04T10:00:00+01:00', $brView['report_br'][0]['created_at'] ?? null, 'Die Ansicht muss das Datum in der Instanz-Zeitzone zeigen.');
$context->user->uid = 'gf-user';
$gfView = $service->view($case);
reportAssertSame('Erster GF-Eintrag', $gfView['report_gf'][0]['text'] ?? null, 'Die GF muss ihren eigenen Ablaufbericht sehen.');
reportAssertSame(null, $gfView['report_br'][0]['text'] ?? null, 'Die GF darf den BR-Ablaufbericht nicht sehen.');
$context->user->uid = 'br-user';

// Deny: Berichtseinträge sind unveränderlich (append-only), auch für den Autor.
reportExpectRejection(fn () => $service->reviseContribution($case, $case->revision(), $brEntryId, 'Umgeschrieben'), 'BR-Berichtseintrag darf nicht änderbar sein.');
$context->user->uid = 'gf-user';
reportExpectRejection(fn () => $service->reviseContribution($case, $case->revision(), $gfEntryId, 'Umgeschrieben'), 'GF-Berichtseintrag darf nicht änderbar sein.');
$context->user->uid = 'br-user';
reportAssertSame('Erster BR-Eintrag', $case->snapshot()['contributions'][$brEntryId - 1]['text'], 'Ein verweigerter Berichtigungsversuch darf den Eintrag nicht ändern.');

// Deny: Berichtsfelder sind nicht freigebbar (BR-interne / parteispezifische Berichte bleiben getrennt).
reportExpectRejection(fn () => $case->releaseField(new DpaActor('br-user', DpaParty::BR), $case->revision(), CaseField::REPORT_BR), 'report_br darf nicht freigegeben werden.');
reportExpectRejection(fn () => $case->releaseField(new DpaActor('br-user', DpaParty::BR), $case->revision(), CaseField::REPORT_GF), 'report_gf darf nicht freigegeben werden.');

// Allow: Alt-Snapshot ohne created_at in Beiträgen hydratisiert mit null.
$legacy = $case->snapshot();
foreach ($legacy['contributions'] as $i => $entry)
{
    unset($legacy['contributions'][$i]['created_at']);
}
$restored = CaseFile::fromSnapshot($legacy);
reportAssertSame(null, $restored->snapshot()['contributions'][$brEntryId - 1]['created_at'] ?? null, 'Legacy-Beiträge ohne created_at müssen mit null hydratisieren.');
reportAssertSame('Erster BR-Eintrag', $restored->snapshot()['contributions'][$brEntryId - 1]['text'], 'Legacy-Beitragsinhalt muss erhalten bleiben.');

echo "DpaReportTest: OK\n";

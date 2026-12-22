<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Domain\CaseMonthlyHours;

/*
 * Invariante: BR- und GF-Werte bleiben je Kalendermonat getrennt; null bedeutet
 * unbekannt und unterscheidet sich von null Stunden. Integer-Hundertstel
 * verhindern unbemerkte Gleitkommarundung. Der Unit-Test beweist den
 * In-Memory-Verlauf und atomare Validierung, keine Autorisierung/Persistenz.
 */
function assertMonthlyHoursSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

function expectMonthlyHoursRejection(callable $operation): void
{
    try
    {
        $operation();
    }
    catch (InvalidArgumentException)
    {
        return;
    }
    throw new RuntimeException('Ungültige Monatswerte wurden akzeptiert.');
}

$history = new CaseMonthlyHours();
assertMonthlyHoursSame([], $history->months(), 'Ein neuer Fall besitzt keine erfundenen Monatswerte.');
assertMonthlyHoursSame(null, $history->forMonth('2026-12'), 'Ein fehlender Monat ist nicht ein Monat mit null Stunden.');
$history->recordBrHours('2026-12', 12345);
assertMonthlyHoursSame(
    ['br_hundredths' => 12345, 'gf_hundredths' => null, 'br_determined_at' => null, 'gf_determined_at' => null],
    $history->forMonth('2026-12'),
    'BR-Stunden müssen exakt erhalten bleiben, ohne einen GF-Wert zu erfinden.',
);
$history->recordGfHours('2026-12', 10000);
$history->recordGfHours('2027-01', 0);
$history->recordBrHours('2026-11', 11111);
assertMonthlyHoursSame(['2026-11', '2026-12', '2027-01'], $history->months(), 'Monate werden chronologisch geordnet.');
assertMonthlyHoursSame(
    ['br_hundredths' => null, 'gf_hundredths' => 0, 'br_determined_at' => null, 'gf_determined_at' => null],
    $history->forMonth('2027-01'),
    'Null Stunden sind ein bekannter Wert; der BR-Wert bleibt unbekannt.',
);
$history->recordBrHours('2026-12', 12500);
assertMonthlyHoursSame(
    ['br_hundredths' => 12500, 'gf_hundredths' => 10000, 'br_determined_at' => null, 'gf_determined_at' => null],
    $history->forMonth('2026-12'),
    'Eine BR-Korrektur darf den unabhängigen GF-Wert nicht ersetzen.',
);
assertMonthlyHoursSame(
    ['br_hundredths' => 11111, 'gf_hundredths' => null, 'br_determined_at' => null, 'gf_determined_at' => null],
    $history->forMonth('2026-11'),
    'Eine Korrektur darf frühere Monate nicht verändern.',
);

$snapshot = serialize($history);
foreach (['', '2026-00', '2026-13', '2026-2', '0000-01', '2026-12-01', '../2026-12'] as $month)
{
    expectMonthlyHoursRejection(fn () => $history->recordBrHours($month, 100));
    expectMonthlyHoursRejection(fn () => $history->recordGfHours($month, 100));
    expectMonthlyHoursRejection(fn () => $history->forMonth($month));
    assertMonthlyHoursSame($snapshot, serialize($history), 'Ein ungültiger Monat darf keine Einträge verändern.');
}
expectMonthlyHoursRejection(fn () => $history->recordBrHours('2026-12', -1));
expectMonthlyHoursRejection(fn () => $history->recordGfHours('2027-02', -1));
assertMonthlyHoursSame($snapshot, serialize($history), 'Negative Stunden dürfen weder bestehende Werte ändern noch Monate anlegen.');

$history->recordBrHours('2026-12', 12500);
assertMonthlyHoursSame($snapshot, serialize($history), 'Eine wiederholte identische Eingabe verändert den Verlauf nicht.');

// Ermittlungszeitpunkt (Stundenermittlung HyCare): optional, ISO-8601, parteigetrennt, Snapshot-rundtrip.
$history->recordBrHours('2026-12', 12500, '2026-12-22T06:30');
assertMonthlyHoursSame(
    ['br_hundredths' => 12500, 'gf_hundredths' => 10000, 'br_determined_at' => '2026-12-22T06:30:00+00:00', 'gf_determined_at' => null],
    $history->forMonth('2026-12'),
    'Der Ermittlungszeitpunkt wird parteigetrennt normalisiert gespeichert.',
);
$history->recordGfHours('2026-12', 10000, '2026-12-22T07:00:00+01:00');
assertMonthlyHoursSame(
    '2026-12-22T07:00:00+01:00',
    $history->forMonth('2026-12')['gf_determined_at'],
    'GF-Ermittlungszeitpunkt bleibt unabhängig vom BR-Wert.',
);
expectMonthlyHoursRejection(fn () => $history->recordBrHours('2027-03', 100, 'kein-datum'));
assertMonthlyHoursSame(null, $history->forMonth('2027-03'), 'Ein ungültiger Ermittlungszeitpunkt darf keinen Monat anlegen.');
$restored = CaseMonthlyHours::fromSnapshot($history->snapshot());
assertMonthlyHoursSame($history->snapshot(), $restored->snapshot(), 'Snapshot-Roundtrip erhält Ermittlungszeitpunkte.');
$legacy = CaseMonthlyHours::fromSnapshot(['2026-12' => ['br_hundredths' => 12345, 'gf_hundredths' => null]]);
assertMonthlyHoursSame(
    ['br_hundredths' => 12345, 'gf_hundredths' => null, 'br_determined_at' => null, 'gf_determined_at' => null],
    $legacy->forMonth('2026-12'),
    'Legacy-Snapshots ohne Ermittlungszeitpunkt bleiben gültig.',
);

echo "CaseMonthlyHoursTest: OK\n";

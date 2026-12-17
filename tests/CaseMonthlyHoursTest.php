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
    ['br_hundredths' => 12345, 'gf_hundredths' => null],
    $history->forMonth('2026-12'),
    'BR-Stunden müssen exakt erhalten bleiben, ohne einen GF-Wert zu erfinden.',
);
$history->recordGfHours('2026-12', 10000);
$history->recordGfHours('2027-01', 0);
$history->recordBrHours('2026-11', 11111);
assertMonthlyHoursSame(['2026-11', '2026-12', '2027-01'], $history->months(), 'Monate werden chronologisch geordnet.');
assertMonthlyHoursSame(
    ['br_hundredths' => null, 'gf_hundredths' => 0],
    $history->forMonth('2027-01'),
    'Null Stunden sind ein bekannter Wert; der BR-Wert bleibt unbekannt.',
);
$history->recordBrHours('2026-12', 12500);
assertMonthlyHoursSame(
    ['br_hundredths' => 12500, 'gf_hundredths' => 10000],
    $history->forMonth('2026-12'),
    'Eine BR-Korrektur darf den unabhängigen GF-Wert nicht ersetzen.',
);
assertMonthlyHoursSame(
    ['br_hundredths' => 11111, 'gf_hundredths' => null],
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

echo "CaseMonthlyHoursTest: OK\n";

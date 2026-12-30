<?php

declare(strict_types=1);

if (!defined('OC_CONSOLE')) define('OC_CONSOLE', true);
require dirname(__DIR__, 4) . '/lib/base.php';

use OCA\FlzDpa\Db\CaseAuditAction;
use OCA\FlzDpa\Db\CaseConflictException;
use OCA\FlzDpa\Db\CaseNotFoundException;
use OCA\FlzDpa\Db\CaseRepository;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;

/**
 * Reale DDEV-Persistenzprüfung (MariaDB, kanonisches Installationsschema aus
 * lib/Migration): CaseRepository arbeitet über Nextcloud-DI und QueryBuilder
 * transaktional mit Compare-and-swap; ein veralteter Stand wird als
 * CaseConflictException abgewiesen und verändert weder Fall noch Audit.
 * Synthetische Daten, vollständige Bereinigung am Ende.
 */

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$db = Server::get(IDBConnection::class);
$repository = Server::get(CaseRepository::class);
$actor = new DpaActor('ddev-smoke-user', DpaParty::BR);
$at = new DateTimeImmutable('@' . Server::get(ITimeFactory::class)->getTime());
$suffix = 'ddev-smoke-' . date('His');

$countWhere = static function (string $table, string $column, string $value) use ($db): int {
    $qb = $db->getQueryBuilder();
    return (int)$qb->select($qb->func()->count('*'))->from($table)
        ->where($qb->expr()->eq($column, $qb->createNamedParameter($value)))
        ->executeQuery()->fetchOne();
};
$deleteWhere = static function (string $table, string $column, string $value) use ($db): void {
    $qb = $db->getQueryBuilder();
    $qb->delete($table)->where($qb->expr()->eq($column, $qb->createNamedParameter($value)))->executeStatement();
};

$employeeUid = 'employee-' . $suffix;
$createdId = null;
try {
    $case = new CaseFile($employeeUid, $at, $actor, [], ['assistenten-demo'], 'eb-demo');
    $stored = $repository->create($case, $actor, $at);
    $createdId = $stored->id;
    $assert($countWhere('flz_dpa_cases', 'employee_uid', $employeeUid) === 1, 'Der neue Fall fehlt in flz_dpa_cases.');
    $assert($countWhere('flz_dpa_audit', 'case_id', (string)$createdId) === 1, 'Die Fallanlage erzeugte keinen Audit-Eintrag.');

    $loaded = $repository->load($createdId, $actor, $at);
    $assert($loaded->case->snapshot() === $case->snapshot(), 'Der geladene Fall weicht vom angelegten Zustand ab.');
    $assert($countWhere('flz_dpa_audit', 'case_id', (string)$createdId) === 2, 'Das Lesen wurde nicht auditiert.');

    $loaded->case->recordBrHours($actor, $loaded->case->revision(), '2026-12', 12345);
    $saved = $repository->save($loaded, $actor, CaseAuditAction::UPDATE, $at);
    $assert($saved->revision === $loaded->case->revision(), 'Der Commit gab nicht die neue Revision zurück.');
    $assert($countWhere('flz_dpa_audit', 'case_id', (string)$createdId) === 3, 'Das Update wurde nicht auditiert.');

    // Veralteter Stand aus einem früheren Load darf nicht gewinnen (CAS).
    $stale = $repository->load($createdId, $actor, $at);
    $fresh = $repository->load($createdId, $actor, $at);
    $fresh->case->recordBrHours($actor, $fresh->case->revision(), '2026-12', 13000);
    $repository->save($fresh, $actor, CaseAuditAction::UPDATE, $at);
    $stale->case->recordBrHours($actor, $stale->case->revision(), '2026-12', 14000);
    $conflict = null;
    try {
        $repository->save($stale, $actor, CaseAuditAction::UPDATE, $at);
    } catch (CaseConflictException $exception) {
        $conflict = $exception;
    }
    $assert($conflict instanceof CaseConflictException, 'Ein veralteter Stand wurde nicht als Konflikt abgewiesen.');
    $qb = $db->getQueryBuilder();
    $revision = (int)$qb->select('revision')->from('flz_dpa_cases')
        ->where($qb->expr()->eq('id', $qb->createNamedParameter($createdId, IQueryBuilder::PARAM_INT)))
        ->executeQuery()->fetchOne();
    $assert($revision === $fresh->case->revision(), 'Der Konflikt darf weder Fall noch Revision verändern.');

    $notFound = null;
    try {
        $repository->load(99999999, $actor, $at);
    } catch (CaseNotFoundException $exception) {
        $notFound = $exception;
    }
    $assert($notFound instanceof CaseNotFoundException, 'Eine unbekannte Fall-ID wurde nicht als CaseNotFoundException gemeldet.');

    echo "CaseRepositoryDdevSmoke: OK (MariaDB via Nextcloud DI/QueryBuilder, CAS conflict rejected, cleanup follows)\n";
} finally {
    if ($createdId !== null) {
        $deleteWhere('flz_dpa_audit', 'case_id', (string)$createdId);
        $deleteWhere('flz_dpa_cases', 'id', (string)$createdId);
    }
    $assert($countWhere('flz_dpa_cases', 'employee_uid', $employeeUid) === 0, 'Bereinigung: Fallzeile verblieben.');
    if ($createdId !== null) {
        $assert($countWhere('flz_dpa_audit', 'case_id', (string)$createdId) === 0, 'Bereinigung: Auditzeilen verblieben.');
    }
}

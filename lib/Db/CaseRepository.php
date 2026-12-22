<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Db;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use JsonException;
use OCA\FlzDpa\Domain\CaseFile;
use OCA\FlzDpa\Domain\DpaActor;
use OCA\FlzDpa\Domain\DpaParty;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Interner Speicheradapter, noch ohne Migration oder Runtime-Verdrahtung.
 * Aufrufende müssen den aktuellen Akteur serverseitig berechtigen und dürfen
 * weder das Repository noch vollständige Snapshots als öffentliche API nutzen.
 * Fall- und Auditänderung werden nur in einer eigenen Transaktion bestätigt.
 */
final class CaseRepository
{
    private const CASES = 'flz_dpa_cases';
    private const AUDIT = 'flz_dpa_audit';
    private const LOG = 'flz_dpa_case_log';

    public function __construct(
        private readonly IDBConnection $connection,
        private readonly array $additionalStatuses = [],
    )
    {
    }

    public function create(CaseFile $case, DpaActor $actor, DateTimeImmutable $at): StoredCase
    {
        if ($actor->party !== DpaParty::BR || $case->snapshot()['opened_by'] !== $actor->uid)
        {
            throw new DomainException('Die Fallanlage und ihr Audit müssen demselben eröffnenden BR-Akteur zugeordnet sein.');
        }
        $columns = $this->columns($case);
        return $this->transaction(function () use ($case, $actor, $at, $columns): StoredCase
        {
            $query = $this->connection->getQueryBuilder();
            $values = [];
            foreach ($columns as $column => $value)
            {
                $values[$column] = $query->createNamedParameter($value, $this->parameterType($value));
            }
            $query->insert(self::CASES)->values($values)->executeStatement();
            $stored = new StoredCase($query->getLastInsertId(), $case);
            $this->appendAudit($stored, $actor, CaseAuditAction::CREATE, $at, 0, null);
            return $stored;
        });
    }

    public function load(int $id, DpaActor $actor, DateTimeImmutable $at): StoredCase
    {
        if ($id < 1)
        {
            throw new InvalidArgumentException('Ein Fall benötigt eine gültige Kennung.');
        }
        return $this->transaction(function () use ($id, $actor, $at): StoredCase
        {
            $query = $this->connection->getQueryBuilder();
            $result = $query->select('id', 'employee_uid', 'revision', 'state', 'closed_at', 'payload')
                ->from(self::CASES)
                ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                ->executeQuery();
            try
            {
                $row = $result->fetchAssociative();
            }
            finally
            {
                $result->closeCursor();
            }
            if ($row === false)
            {
                throw new CaseNotFoundException('Der angeforderte Fall ist nicht vorhanden.');
            }
            $stored = $this->hydrate($row);
            $this->appendAudit($stored, $actor, CaseAuditAction::READ, $at, $stored->revision, $stored->status);
            return $stored;
        });
    }

    public function save(StoredCase $loaded, DpaActor $actor, CaseAuditAction $action, DateTimeImmutable $at): StoredCase
    {
        if ($loaded->case->revision() <= $loaded->revision || $action === CaseAuditAction::CREATE || $action === CaseAuditAction::READ)
        {
            throw new InvalidArgumentException('Eine Speicherung benötigt einen fortgeschriebenen Fallstand und eine passende Änderungsaktion.');
        }
        $columns = $this->columns($loaded->case);
        return $this->transaction(function () use ($loaded, $actor, $action, $at, $columns): StoredCase
        {
            $query = $this->connection->getQueryBuilder();
            $query->update(self::CASES);
            foreach ($columns as $column => $value)
            {
                $query->set($column, $query->createNamedParameter($value, $this->parameterType($value)));
            }
            $changed = $query->where($query->expr()->eq('id', $query->createNamedParameter($loaded->id, IQueryBuilder::PARAM_INT)))
                ->andWhere($query->expr()->eq('revision', $query->createNamedParameter($loaded->revision, IQueryBuilder::PARAM_INT)))
                ->executeStatement();
            if ($changed !== 1)
            {
                throw new CaseConflictException('Der Fallstand wurde zwischenzeitlich geändert oder entfernt.');
            }
            $stored = new StoredCase($loaded->id, $loaded->case);
            $this->appendAudit($stored, $actor, $action, $at, $loaded->revision, $loaded->status);
            return $stored;
        });
    }

    /**
     * IDs aller Fälle, die vom gegebenen Akteur eröffnet wurden (opened_by im Payload).
     * Wird vom Demo-Pack genutzt, um ausschließlich app-eigene Demo-Fälle zu adressieren.
     *
     * @return list<int>
     */
    /** Alle Fallkennungen in stabiler Reihenfolge; das Leseaudit erfolgt pro Fall in load(). */
    /**
     * Alle Fall-Snapshots ohne Audit und ohne Akteur; ausschließlich für
     * server-seitige Vertragspartner (z. B. DpaCapacityProvider), nie als
     * öffentliche API. Der Consumer-Ausschnitt wird im Provider gefiltert.
     *
     * @return list<array{id:int,payload:array<string,mixed>}>
     */
    public function listPayloads(): array
    {
        $query = $this->connection->getQueryBuilder();
        $result = $query->select('id', 'payload')->from(self::CASES)->orderBy('id', 'ASC')->executeQuery();
        $rows = [];
        try
        {
            while (($row = $result->fetchAssociative()) !== false)
            {
                try
                {
                    $payload = json_decode((string)$row['payload'], true, 512, JSON_THROW_ON_ERROR);
                }
                catch (JsonException)
                {
                    throw new \RuntimeException('Ein persistierter Fall enthält kein gültiges JSON.');
                }
                if (!is_array($payload))
                {
                    throw new \RuntimeException('Ein persistierter Fall enthält kein gültiges JSON-Objekt.');
                }
                $rows[] = ['id' => $this->integerColumn($row['id']), 'payload' => $payload];
            }
        }
        finally
        {
            $result->closeCursor();
        }
        return $rows;
    }

    /**
     * @param int $limit 0 = alle
     * @return list<int>
     */
    public function listIds(int $limit = 0, int $offset = 0): array
    {
        $query = $this->connection->getQueryBuilder();
        $query->select('id')->from(self::CASES)->orderBy('id', 'ASC');
        if ($limit > 0)
        {
            $query->setMaxResults($limit);
        }
        if ($offset > 0)
        {
            $query->setFirstResult($offset);
        }
        $result = $query->executeQuery();
        $ids = [];
        try
        {
            while (($row = $result->fetchAssociative()) !== false)
            {
                $ids[] = $this->integerColumn($row['id']);
            }
        }
        finally
        {
            $result->closeCursor();
        }
        return $ids;
    }

    public function countCases(): int
    {
        $query = $this->connection->getQueryBuilder();
        $result = $query->select($query->func()->count('*', 'cnt'))->from(self::CASES)->executeQuery();
        try
        {
            $row = $result->fetchAssociative();
        }
        finally
        {
            $result->closeCursor();
        }
        return $row === false ? 0 : $this->integerColumn($row['cnt']);
    }

    public function idsOwnedBy(string $openedByUid): array
    {
        if (trim($openedByUid) === '')
        {
            throw new InvalidArgumentException('Ein Fallbesitzer benötigt eine gültige Kennung.');
        }
        $query = $this->connection->getQueryBuilder();
        $result = $query->select('id', 'payload')->from(self::CASES)->executeQuery();
        $ids = [];
        try
        {
            while (($row = $result->fetchAssociative()) !== false)
            {
                try
                {
                    $payload = json_decode((string)$row['payload'], true, 512, JSON_THROW_ON_ERROR);
                }
                catch (JsonException)
                {
                    continue;
                }
                if (is_array($payload) && ($payload['opened_by'] ?? null) === $openedByUid)
                {
                    $ids[] = $this->integerColumn($row['id']);
                }
            }
        }
        finally
        {
            $result->closeCursor();
        }
        return $ids;
    }

    /**
     * Alle Fallkennungen, in denen die gegebene Kennung die betroffene
     * Assistenzkraft ist; ohne Treffer leer.
     *
     * @return list<int>
     */
    public function idsForEmployee(string $employeeUid): array
    {
        if (trim($employeeUid) === '')
        {
            throw new InvalidArgumentException('Eine betroffene Person benötigt eine gültige Kennung.');
        }
        $query = $this->connection->getQueryBuilder();
        $result = $query->select('id', 'payload')->from(self::CASES)->executeQuery();
        $ids = [];
        try
        {
            while (($row = $result->fetchAssociative()) !== false)
            {
                try
                {
                    $payload = json_decode((string)$row['payload'], true, 512, JSON_THROW_ON_ERROR);
                }
                catch (JsonException)
                {
                    continue;
                }
                if (is_array($payload) && ($payload['employee_uid'] ?? null) === $employeeUid)
                {
                    $ids[] = $this->integerColumn($row['id']);
                }
            }
        }
        finally
        {
            $result->closeCursor();
        }
        return $ids;
    }

    /**
     * Rohe Persistenzzeile eines Falls (ohne Audit-Schreibzugriff, ohne Hydration);
     * null bei unbekannter Kennung. Nur für app-interne Auswertungen (z. B. Auskunft).
     *
     * @return array<string, mixed>|null
     */
    public function rowFor(int $id): ?array
    {
        if ($id < 1)
        {
            throw new InvalidArgumentException('Eine Fallkennung muss positiv sein.');
        }
        $query = $this->connection->getQueryBuilder();
        $result = $query->select('id', 'employee_uid', 'revision', 'state', 'closed_at', 'payload')->from(self::CASES)
            ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeQuery();
        try
        {
            $row = $result->fetchAssociative();
        }
        finally
        {
            $result->closeCursor();
        }
        return $row === false ? null : $row;
    }

    /**
     * Anzahl der Audit-Einträge eines Falls; 0 bei unbekannter Kennung.
     */
    public function countAuditForCase(int $caseId): int
    {
        if ($caseId < 1)
        {
            throw new InvalidArgumentException('Eine Fallkennung muss positiv sein.');
        }
        $query = $this->connection->getQueryBuilder();
        $result = $query->select('case_id')->from(self::AUDIT)
            ->where($query->expr()->eq('case_id', $query->createNamedParameter($caseId, IQueryBuilder::PARAM_INT)))
            ->executeQuery();
        $count = 0;
        try
        {
            while ($result->fetchAssociative() !== false)
            {
                $count++;
            }
        }
        finally
        {
            $result->closeCursor();
        }
        return $count;
    }

    /**
     * Entfernt alle Fälle des gegebenen Eröffners samt ihrer Audit-Einträge in einer
     * Transaktion. Fremdfälle und Fremd-Audit bleiben unberührt; ohne Treffer ist die
     * Operation eine schadlose No-Op (idempotent).
     *
     * @return int Anzahl entfernter Fälle
     */
    /**
     * Löscht abgeschlossene Fälle samt fallbezogenem Audit, deren Abschluss vor
     * dem Schwellwert lag, in einer Transaktion. Idempotent.
     */
    public function deleteClosedBefore(DateTimeImmutable $threshold): int
    {
        return $this->transaction(function () use ($threshold): int
        {
            $query = $this->connection->getQueryBuilder();
            $result = $query->select('id')->from(self::CASES)
                ->where($query->expr()->eq('state', $query->createNamedParameter('closed')))
                ->andWhere($query->expr()->lt('closed_at', $query->createNamedParameter($threshold->getTimestamp(), IQueryBuilder::PARAM_INT)))
                ->executeQuery();
            $ids = [];
            try
            {
                while (($row = $result->fetchAssociative()) !== false)
                {
                    $ids[] = $this->integerColumn($row['id']);
                }
            }
            finally
            {
                $result->closeCursor();
            }
            if ($ids === [])
            {
                return 0;
            }
            $query = $this->connection->getQueryBuilder();
            $auditParameters = [];
            foreach ($ids as $id)
            {
                $auditParameters[] = $query->createNamedParameter($id, IQueryBuilder::PARAM_INT);
            }
            $query->delete(self::AUDIT)
                ->where($query->expr()->in('case_id', $auditParameters))
                ->executeStatement();
            $query = $this->connection->getQueryBuilder();
            $logParameters = [];
            foreach ($ids as $id)
            {
                $logParameters[] = $query->createNamedParameter($id, IQueryBuilder::PARAM_INT);
            }
            $query->delete(self::LOG)
                ->where($query->expr()->in('case_id', $logParameters))
                ->executeStatement();
            $query = $this->connection->getQueryBuilder();
            $caseParameters = [];
            foreach ($ids as $id)
            {
                $caseParameters[] = $query->createNamedParameter($id, IQueryBuilder::PARAM_INT);
            }
            $query->delete(self::CASES)
                ->where($query->expr()->in('id', $caseParameters))
                ->executeStatement();
            return count($ids);
        });
    }

    public function deleteOwnedBy(string $openedByUid): int
    {
        return $this->transaction(function () use ($openedByUid): int
        {
            $ids = $this->idsOwnedBy($openedByUid);
            if ($ids === [])
            {
                return 0;
            }
            foreach ($ids as $id)
            {
                $query = $this->connection->getQueryBuilder();
                $query->delete(self::AUDIT)
                    ->where($query->expr()->eq('case_id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                    ->executeStatement();
                $query = $this->connection->getQueryBuilder();
                $query->delete(self::LOG)
                    ->where($query->expr()->eq('case_id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                    ->executeStatement();
                $query = $this->connection->getQueryBuilder();
                $query->delete(self::CASES)
                    ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                    ->executeStatement();
            }
            return count($ids);
        });
    }

    private function columns(CaseFile $case): array
    {
        $state = $case->snapshot();
        return [
            'employee_uid' => $state['employee_uid'],
            'revision' => $case->revision(),
            'state' => $state['lifecycle']['status'],
            'closed_at' => $state['lifecycle']['closed_at'] !== null ? (new DateTimeImmutable($state['lifecycle']['closed_at']))->getTimestamp() : null,
            'payload' => json_encode($state, JSON_THROW_ON_ERROR),
        ];
    }

    private function hydrate(array $row): StoredCase
    {
        try
        {
            if (!is_string($row['payload'] ?? null))
            {
                throw new InvalidArgumentException('Der persistierte Fall besitzt keine JSON-Repräsentation.');
            }
            $state = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($state))
            {
                throw new InvalidArgumentException('Die persistierte JSON-Repräsentation besitzt eine falsche Struktur.');
            }
            $case = CaseFile::fromSnapshot($state, $this->additionalStatuses);
            $columns = $this->columns($case);
            if (
                $row['employee_uid'] !== $columns['employee_uid']
                || $row['state'] !== $columns['state']
                || $this->integerColumn($row['revision']) !== $columns['revision']
                || ($row['closed_at'] !== null ? $this->integerColumn($row['closed_at']) : null) !== $columns['closed_at']
            )
            {
                throw new InvalidArgumentException('Der Fallinhalt und seine abgeleiteten Indexwerte widersprechen sich.');
            }
            return new StoredCase($this->integerColumn($row['id']), $case);
        }
        catch (JsonException | InvalidArgumentException $exception)
        {
            throw new CaseStorageException('Der gespeicherte Fallzustand ist ungültig.', 0, $exception);
        }
    }

    private function integerColumn(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || filter_var($value, FILTER_VALIDATE_INT) === false)
        {
            throw new InvalidArgumentException('Eine persistierte Ganzzahl ist ungültig.');
        }
        return (int)$value;
    }

    /**
     * Audit-Eintrag für eine Änderung außerhalb des Fallstands (z. B. manueller
     * Dokumentationseintrag): from_revision == to_revision == aktuelle Revision.
     */
    public function auditLogEntry(StoredCase $stored, DpaActor $actor, DateTimeImmutable $at): void
    {
        $this->appendAudit($stored, $actor, CaseAuditAction::LOG_ENTRY_ADDED, $at, $stored->revision, $stored->status);
    }

    private function appendAudit(StoredCase $stored, DpaActor $actor, CaseAuditAction $action, DateTimeImmutable $at, int $fromRevision, ?string $fromState): void
    {
        $query = $this->connection->getQueryBuilder();
        $state = $stored->case->snapshot();
        $metadata = [
            'case_id' => $stored->id,
            'actor_uid' => $actor->uid,
            'actor_party' => $actor->party->value,
            'action' => $action->value,
            'occurred_at' => $at->getTimestamp(),
            'from_revision' => $fromRevision,
            'to_revision' => $stored->revision,
            'from_state' => $fromState,
            'to_state' => $stored->status,
            'closure_reason' => $state['closure_reason'],
        ];
        $values = [];
        foreach ($metadata as $column => $value)
        {
            $values[$column] = $query->createNamedParameter($value, $this->parameterType($value));
        }
        $query->insert(self::AUDIT)->values($values)->executeStatement();
    }

    private function parameterType(mixed $value): mixed
    {
        return match (true)
        {
            $value === null => IQueryBuilder::PARAM_NULL,
            is_int($value) => IQueryBuilder::PARAM_INT,
            default => IQueryBuilder::PARAM_STR,
        };
    }

    private function transaction(callable $operation): mixed
    {
        if ($this->connection->inTransaction())
        {
            throw new CaseStorageException('Der Speicheradapter benötigt eine eigene Transaktionsgrenze.');
        }
        $this->connection->beginTransaction();
        try
        {
            $result = $operation();
            $this->connection->commit();
            return $result;
        }
        catch (Throwable $exception)
        {
            try
            {
                $this->connection->rollBack();
            }
            catch (Throwable $rollbackFailure)
            {
                throw new CaseRollbackException($exception, $rollbackFailure);
            }
            throw $exception;
        }
    }
}

<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Db;

use DateTimeImmutable;
use OCP\IDBConnection;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Persistenz der manuellen Falldokumentation (flz_dpa_case_log).
 * Einträge werden ausschließlich app-intern über DpaCaseLogService geschrieben
 * und zusammen mit dem Fall gelöscht (deleteForCaseIds aus den bestehenden
 * Löschpfaden für Fälle).
 */
final class CaseLogRepository
{
    private const TABLE = 'flz_dpa_case_log';

    public function __construct(
        private readonly IDBConnection $connection,
    )
    {
    }

    /**
     * @param array{kind:string,occurred_at:?string,result:?string,note:?string} $entry
     * @return array<string,mixed> die gespeicherte Zeile
     */
    public function add(int $caseId, array $entry, string $actorUid, DateTimeImmutable $at): array
    {
        $query = $this->connection->getQueryBuilder();
        $query->insert(self::TABLE)
            ->values([
                'case_id' => $query->createNamedParameter($caseId, IQueryBuilder::PARAM_INT),
                'kind' => $query->createNamedParameter($entry['kind']),
                'occurred_at' => $query->createNamedParameter($entry['occurred_at']),
                'result' => $query->createNamedParameter($entry['result']),
                'note' => $query->createNamedParameter($entry['note']),
                'actor_uid' => $query->createNamedParameter($actorUid),
                'created_at' => $query->createNamedParameter($at->getTimestamp(), IQueryBuilder::PARAM_INT),
            ])
            ->executeStatement();
        $id = (int)$this->connection->lastInsertId(self::TABLE);
        return [
            'id' => $id,
            'case_id' => $caseId,
            'kind' => $entry['kind'],
            'occurred_at' => $entry['occurred_at'],
            'result' => $entry['result'],
            'note' => $entry['note'],
            'actor_uid' => $actorUid,
            'created_at' => $at->getTimestamp(),
        ];
    }

    /**
     * @return list<array<string,mixed>> alle Einträge eines Falls in Erfassungsreihenfolge
     */
    public function listForCase(int $caseId): array
    {
        $query = $this->connection->getQueryBuilder();
        $result = $query->select('id', 'case_id', 'kind', 'occurred_at', 'result', 'note', 'actor_uid', 'created_at')
            ->from(self::TABLE)
            ->where($query->expr()->eq('case_id', $query->createNamedParameter($caseId, IQueryBuilder::PARAM_INT)))
            ->orderBy('id', 'ASC')
            ->executeQuery();
        $rows = [];
        try
        {
            while (($row = $result->fetchAssociative()) !== false)
            {
                $rows[] = $row;
            }
        }
        finally
        {
            $result->closeCursor();
        }
        return $rows;
    }

    public function countForCase(int $caseId): int
    {
        $query = $this->connection->getQueryBuilder();
        $result = $query->select($query->func()->count('*', 'c'))
            ->from(self::TABLE)
            ->where($query->expr()->eq('case_id', $query->createNamedParameter($caseId, IQueryBuilder::PARAM_INT)))
            ->executeQuery();
        try
        {
            $row = $result->fetchAssociative();
        }
        finally
        {
            $result->closeCursor();
        }
        return (int)($row['c'] ?? 0);
    }

    /** Löscht alle Dokumentationseinträge der gegebenen Fälle (Retention/Demo-Bereinigung). */
    public function deleteForCaseIds(array $ids): void
    {
        if ($ids === [])
        {
            return;
        }
        $query = $this->connection->getQueryBuilder();
        $parameters = [];
        foreach ($ids as $id)
        {
            $parameters[] = $query->createNamedParameter((int)$id, IQueryBuilder::PARAM_INT);
        }
        $query->delete(self::TABLE)
            ->where($query->expr()->in('case_id', $parameters))
            ->executeStatement();
    }
}

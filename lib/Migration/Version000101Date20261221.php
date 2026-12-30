<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Manuelle Falldokumentation durch die Einsatzbegleitung (Merkmal „D“):
 * flz_dpa_case_log hält Nachtragseinträge je Fall (Einsatz angeboten,
 * Vorstellung erfolgt am, Ergebnis). Die Einträge werden zusammen mit dem
 * Fall gelöscht (Retention bzw. Demo-Bereinigung über flz_dpa_cases).
 */
final class Version000101Date20261221 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();

        if (!$schema->hasTable('flz_dpa_case_log'))
        {
            $table = $schema->createTable('flz_dpa_case_log');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('case_id', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('kind', Types::STRING, [
                'length' => 32,
                'notnull' => true,
            ]);
            $table->addColumn('occurred_at', Types::STRING, [
                'length' => 32,
                'notnull' => false,
            ]);
            $table->addColumn('result', Types::STRING, [
                'length' => 32,
                'notnull' => false,
            ]);
            $table->addColumn('note', Types::TEXT, [
                'notnull' => false,
            ]);
            $table->addColumn('actor_uid', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('created_at', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['case_id'], 'flz_dpa_case_log_case');
        }

        return $schema;
    }
}

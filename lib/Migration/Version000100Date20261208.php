<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Kanonisches Installationsschema der ersten Ausbaustufe (ZM-02):
 * flz_dpa_cases (persistierter Fall als validierte JSON-Repräsentation +
 * fachliche Kernspalten) und flz_dpa_audit (app-lokales Audit je Fall).
 */
final class Version000100Date20261208 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();

        if (!$schema->hasTable('flz_dpa_cases'))
        {
            $table = $schema->createTable('flz_dpa_cases');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('employee_uid', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('revision', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
                'default' => 1,
            ]);
            $table->addColumn('state', Types::STRING, [
                'length' => 64,
                'notnull' => true,
            ]);
            $table->addColumn('closed_at', Types::BIGINT, [
                'notnull' => false,
                'unsigned' => true,
            ]);
            $table->addColumn('payload', Types::TEXT, [
                'notnull' => true,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['employee_uid'], 'flz_dpa_cases_employee');
        }

        if (!$schema->hasTable('flz_dpa_audit'))
        {
            $table = $schema->createTable('flz_dpa_audit');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('case_id', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('actor_uid', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('actor_party', Types::STRING, [
                'length' => 16,
                'notnull' => true,
            ]);
            $table->addColumn('action', Types::STRING, [
                'length' => 32,
                'notnull' => true,
            ]);
            $table->addColumn('occurred_at', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('from_revision', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('to_revision', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('from_state', Types::STRING, [
                'length' => 64,
                'notnull' => false,
            ]);
            $table->addColumn('to_state', Types::STRING, [
                'length' => 64,
                'notnull' => true,
            ]);
            $table->addColumn('closure_reason', Types::STRING, [
                'length' => 255,
                'notnull' => false,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['case_id', 'occurred_at'], 'flz_dpa_audit_case_time');
        }

        return $schema;
    }
}

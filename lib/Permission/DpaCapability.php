<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Permission;

/**
 * Kanonische Capability-Schlüssel der DPA-Fallsteuerung. Dieselben Konstanten
 * werden vom PermissionProvider (Projektion in die Berechtigungsmatrix) und vom
 * DpaCapabilityService (serverseitige Durchsetzung je Aktion) verwendet; so
 * greifen die in der Matrix gezeigten Berechtigungen wirklich im Runtime-Pfad.
 */
final class DpaCapability
{
    public const CASE_LIST = 'flz_dpa.case.list';
    public const CASE_CREATE = 'flz_dpa.case.create';
    public const CASE_READ = 'flz_dpa.case.read';
    public const CASE_MANAGE_WRITE = 'flz_dpa.case.manage.write';
    public const CASE_MANAGE_EXECUTE = 'flz_dpa.case.manage.execute';
    public const CASE_MANAGE_DELETE = 'flz_dpa.case.manage.delete';
    public const RECORD_BR_HOURS = 'flz_dpa.case.record-br-hours';
    public const RECORD_GF_HOURS = 'flz_dpa.case.record-gf-hours';
    public const CONTRIBUTE_WRITE = 'flz_dpa.case.contribute.write';
    public const CONTRIBUTE_EXECUTE = 'flz_dpa.case.contribute.execute';
    public const EB_STATEMENT = 'flz_dpa.case.eb-statement';
    public const ROLES_CONFIGURE = 'flz_dpa.roles.configure';
    public const STATUSES_CONFIGURE = 'flz_dpa.statuses.configure';

    private function __construct()
    {
    }
}

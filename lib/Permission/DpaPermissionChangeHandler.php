<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Permission;

use DomainException;
use InvalidArgumentException;
use OCA\FlzPermissionMatrix\PublicApi\V1\DetailedPermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandlerDescriptor;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * Schreib-Durchreichung für die Berechtigungsmatrix (right-change).
 *
 * Native Ablage: je Fallrolle genau eine Gruppe in AppConfig (`role_group_<role>`).
 * grant/revoke setzt bzw. leert diese Zuordnung. Nur Zeilen, deren Bedingung genau
 * einer Fallrolle folgt, sind schreibbar (br/gf/dpa/eb); Mehrparteien-Zeilen
 * (Fall lesen, Abschluss mitbestätigen) und Admin-/DPO-Zeilen bleiben read-only.
 */
final class DpaPermissionChangeHandler implements DetailedPermissionChangeHandler
{
    private const APP_ID = 'flz_dpa';
    /** @var array<string, string> Permission-Key -> Fallrolle */
    private const PERMISSION_ROLE = [
        DpaCapability::CASE_LIST => 'br',
        DpaCapability::CASE_CREATE => 'br',
        DpaCapability::CASE_MANAGE_WRITE => 'br',
        DpaCapability::CASE_MANAGE_EXECUTE => 'br',
        DpaCapability::CASE_MANAGE_DELETE => 'br',
        DpaCapability::RECORD_BR_HOURS => 'br',
        DpaCapability::RECORD_GF_HOURS => 'gf',
        DpaCapability::CONTRIBUTE_WRITE => 'dpa',
        DpaCapability::EB_STATEMENT => 'eb',
    ];

    public function __construct(
        private IAppConfig $config,
        private IGroupManager $groups,
    ) {
    }

    public function descriptor(): PermissionChangeHandlerDescriptor
    {
        return new PermissionChangeHandlerDescriptor('flz_dpa', 'DPA-Fallsteuerung', '1.0', ['right-change']);
    }

    public function supports(string $objectType, string $object, string $appId): bool
    {
        return $appId === 'flz_dpa';
    }

    public function supportsDetailed(string $objectType, string $object, string $permission, string $appId): bool
    {
        return $appId === 'flz_dpa' && isset(self::PERMISSION_ROLE[$permission]);
    }

    public function grant(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function revoke(string $object, string $appId, string $group): array
    {
        throw new DomainException('Ohne Permission-Key ist die Zeile nicht eindeutig; Detailed-Methode verwenden.');
    }

    public function grantDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        return $this->setRoleGroup($permission, $group);
    }

    public function revokeDetailed(string $objectType, string $object, string $permission, string $appId, string $group): array
    {
        $role = self::PERMISSION_ROLE[$permission] ?? null;
        if ($role === null) throw new InvalidArgumentException('Unbekanntes DPA-Recht.');
        $current = $this->roleGroup($role);
        if ($current === $group) {
            return $this->setRoleGroup($permission, '');
        }
        return ['before' => $current === '' ? [] : [$current], 'after' => $current === '' ? [] : [$current]];
    }

    /** @return array{before:list<string>,after:list<string>} */
    private function setRoleGroup(string $permission, string $group): array
    {
        $role = self::PERMISSION_ROLE[$permission] ?? null;
        if ($role === null) throw new InvalidArgumentException('Unbekanntes DPA-Recht.');
        if ($group !== '' && !$this->groups->groupExists($group)) {
            throw new InvalidArgumentException('Unbekannte Nextcloud-Gruppe: ' . $group);
        }
        $before = $this->roleGroup($role);
        $this->config->setValueString(self::APP_ID, 'role_group_' . $role, $group);
        $after = $this->roleGroup($role);
        return [
            'before' => $before === '' ? [] : [$before],
            'after' => $after === '' ? [] : [$after],
        ];
    }

    private function roleGroup(string $role): string
    {
        return trim($this->config->getValueString(self::APP_ID, 'role_group_' . $role, ''));
    }
}

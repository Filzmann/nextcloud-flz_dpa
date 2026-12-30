<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Permission;

use OCA\FlzDpa\Service\DpaRoleResolver;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionCondition;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProvider;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderDescriptor;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderResult;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionRule;
use OCP\IL10N;

/**
 * Projiziert die fachlichen Fallrechte der DPA-Fallsteuerung in die
 * Berechtigungsmatrix. Die app-eigene native Gruppenwahl (AppConfig
 * role_group_{dpa,br,gf,dpo}) bleibt Rechtequelle; eine nicht zugeordnete
 * Rolle wird nicht projiziert, sondern als Warnung sichtbar (fail-closed).
 */
final class DpaPermissionProvider implements PermissionProvider
{
    public function __construct(
        private readonly DpaRoleResolver $roles,
        private readonly ?IL10N $l10n = null,
    )
    {
    }

    private function t(string $text, array $parameters = []): string
    {
        if ($this->l10n !== null)
        {
            return $this->l10n->t($text, $parameters);
        }
        return strtr($text, array_map(static fn($value): string => (string)$value, $parameters));
    }

    public function descriptor(): PermissionProviderDescriptor
    {
        return new PermissionProviderDescriptor('flz_dpa', 'DPA-Fallsteuerung', '1.0', ['permissions']);
    }

    public function collect(): PermissionProviderResult
    {
        $groupIds = $this->roles->configuredGroupIds();
        $groups = [];
        $warnings = [];
        foreach (['dpa', 'br', 'gf', 'dpo', 'eb'] as $role)
        {
            $groupId = $groupIds[$role] ?? '';
            if (is_string($groupId) && trim($groupId) !== '')
            {
                $groups[$role] = trim($groupId);
            }
            else
            {
                $warnings[] = $this->t('Die Fallrolle {role} hat keine gültige Gruppenzuordnung; ihre fachlichen Rechte bleiben gesperrt.', ['role' => $role]);
            }
        }

        $rules = [];
        if (isset($groups['br']))
        {
            $br = PermissionCondition::group($groups['br']);
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Fallliste'),
                $this->t('Die Liste aller DPA-Fälle mit Kennung, Status und betroffener Person lesen'),
                DpaCapability::CASE_LIST,
                $this->t('Fallliste lesen'),
                'all-cases',
                $br,
            );
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Fall eröffnen'),
                $this->t('Einen DPA-Fall auf Wunsch der Assistenzkraft eröffnen'),
                DpaCapability::CASE_CREATE,
                $this->t('Fall eröffnen'),
                'all-cases',
                $br,
            );
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Fall verwalten'),
                $this->t('Beiträge bearbeiten sowie Fallfelder freigeben und widerrufen'),
                DpaCapability::CASE_MANAGE_WRITE,
                $this->t('Fall verwalten (ändern)'),
                'all-cases',
                $br,
            );
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Fall verwalten'),
                $this->t('Status setzen, pausieren und fortsetzen'),
                DpaCapability::CASE_MANAGE_EXECUTE,
                $this->t('Fallstatus ausführen'),
                'all-cases',
                $br,
            );
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Fall verwalten'),
                $this->t('Offene Bestätigungen zurücknehmen'),
                DpaCapability::CASE_MANAGE_DELETE,
                $this->t('Bestätigungen zurücknehmen'),
                'all-cases',
                $br,
            );
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('BR-Stunden erfassen'),
                $this->t('Monatliche BR-Stundenabsicherung je Fall erfassen'),
                DpaCapability::RECORD_BR_HOURS,
                $this->t('BR-Stunden erfassen'),
                'all-cases',
                $br,
            );
        }
        if (isset($groups['gf']))
        {
            // Runtime: GF-Stunden erfassen die Entscheidungsparteien (BR oder GF).
            $gfHourParties = [PermissionCondition::group($groups['gf'])];
            if (isset($groups['br']))
            {
                $gfHourParties[] = PermissionCondition::group($groups['br']);
            }
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('GF-Stunden erfassen'),
                $this->t('Monatliche GF-Stundenabsicherung je Fall erfassen'),
                DpaCapability::RECORD_GF_HOURS,
                $this->t('GF-Stunden erfassen'),
                'all-cases',
                count($gfHourParties) === 1 ? $gfHourParties[0] : PermissionCondition::any($gfHourParties),
            );
        }
        $readParties = [];
        foreach (['dpa', 'br', 'gf', 'eb'] as $role)
        {
            if (isset($groups[$role]))
            {
                $readParties[] = PermissionCondition::group($groups[$role]);
            }
        }
        if ($readParties !== [])
        {
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Fälle lesen'),
                $this->t('DPA-Fälle im Detail lesen; die sichtbaren Fallfelder richten sich nach der fallbezogenen Feldfreigabe'),
                DpaCapability::CASE_READ,
                $this->t('Fälle lesen'),
                'all-cases',
                count($readParties) === 1 ? $readParties[0] : PermissionCondition::any($readParties),
            );
        }
        if (isset($groups['dpa']))
        {
            $dpaSelf = PermissionCondition::all([PermissionCondition::group($groups['dpa']), PermissionCondition::self()]);
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Eigene Beiträge'),
                $this->t('Beiträge zu freigegebenen Fallfeldern des eigenen Falls erfassen (objektbezogen, die App prüft den Fallbezug serverseitig pro Objekt)'),
                DpaCapability::CONTRIBUTE_WRITE,
                $this->t('Beiträge erfassen'),
                'own-cases',
                $dpaSelf,
            );
        }
        // Runtime: Abschluss/Wiedereröffnung bestätigen die Entscheidungsparteien (BR/GF).
        $confirmParties = [];
        foreach (['br', 'gf'] as $role)
        {
            if (isset($groups[$role]))
            {
                $confirmParties[] = PermissionCondition::group($groups[$role]);
            }
        }
        if ($confirmParties !== [])
        {
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('Fallabschluss mitbestätigen'),
                $this->t('Abschluss und Wiedereröffnung eines Falls mitbestätigen (Entscheidungsparteien BR und GF)'),
                DpaCapability::CONTRIBUTE_EXECUTE,
                $this->t('Abschluss mitbestätigen'),
                'all-cases',
                count($confirmParties) === 1 ? $confirmParties[0] : PermissionCondition::any($confirmParties),
            );
        }
        if (isset($groups['eb']))
        {
            $rules[] = $this->rule(
                $this->t('DPA-Fallsteuerung'),
                $this->t('EB-Stellungnahme'),
                $this->t('Als im Fall festgehaltene Einsatzbegleitung die Stellungnahme (eb_statement) zu Fällen abgeben, in denen man zuständig ist (objektbezogen, die App prüft den Fallbezug serverseitig pro Objekt)'),
                DpaCapability::EB_STATEMENT,
                $this->t('EB-Stellungnahme abgeben'),
                'assigned-cases',
                PermissionCondition::group($groups['eb']),
            );
        }
        $rules = array_merge($rules, $this->administrationRules());
        $complete = !in_array(true, array_map(
            static fn (string $role): bool => !isset($groups[$role]),
            ['dpa', 'br', 'gf', 'dpo', 'eb'],
        ), true);
        return new PermissionProviderResult($rules, $complete, $warnings);
    }

    /** @return list<PermissionRule> */
    private function administrationRules(): array
    {
        return [
            $this->rule(
                $this->t('Administration'),
                $this->t('Fallrollen konfigurieren'),
                $this->t('Die app-lokalen Nextcloud-Gruppen für DPA, BR, GF und DSB zuordnen; dies gewährt keinen fachlichen Vollzugriff'),
                DpaCapability::ROLES_CONFIGURE,
                $this->t('Fallrollen konfigurieren'),
                'app-settings',
                PermissionCondition::nextcloudAdmin(),
            ),
            $this->rule(
                $this->t('Administration'),
                $this->t('Zusätzliche Fallstatus konfigurieren'),
                $this->t('Zusätzliche Fallstatus (alle außer dem Systemstatus) für die Fallbearbeitung festlegen'),
                DpaCapability::STATUSES_CONFIGURE,
                $this->t('Zusätzliche Status konfigurieren'),
                'app-settings',
                PermissionCondition::nextcloudAdmin(),
            ),
        ];
    }

    private function rule(string $type, string $name, string $detail, string $key, string $label, string $scope, PermissionCondition $condition): PermissionRule
    {
        return new PermissionRule($type, $name, $detail, $key, $label, 'allow', $scope, $condition, 'flz_dpa:DpaRoleResolver', 'high');
    }
}

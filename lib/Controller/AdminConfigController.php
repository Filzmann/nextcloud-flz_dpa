<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Controller;

use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\Service\DpaRoleResolver;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Native administrative Gruppenkonfiguration der Fallrollen (ZM-02): schreibt
 * ausschließlich die AppConfig-Schlüssel role_group_{dpa,br,gf,dpo}. Serverseitiger
 * Admin-Check in der Aktion, CSRF-Schutz durch das Framework (keine Attribute).
 * Nicht leere Gruppen-IDs müssen nativ existieren; leer entfernt die Zuordnung,
 * sodass ohne gültige Zuordnung keine Fallrolle entsteht (deny by default).
 */
final class AdminConfigController extends Controller {
    private const ROLES = ['dpa', 'br', 'gf', 'dpo', 'eb'];

    public function __construct(
        private IUserSession $session,
        private IGroupManager $groups,
        private IAppConfig $config,
        private DpaRoleResolver $roles,
        IRequest $request,
        private ?IL10N $l10n = null,
    ) { parent::__construct(Application::APP_ID, $request); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    public function setRoleGroups(mixed $groups = null): JSONResponse {
        if (!$this->isAdmin()) return new JSONResponse(['error' => $this->t('Keine Berechtigung.')], Http::STATUS_FORBIDDEN);
        if (!is_array($groups) || array_keys($groups) !== self::ROLES) {
            return new JSONResponse(['error' => $this->t('Es müssen genau die Rollen dpa, br, gf, dpo und eb übergeben werden.')], Http::STATUS_BAD_REQUEST);
        }
        foreach ($groups as $role => $groupId) {
            if (!is_string($groupId)) {
                return new JSONResponse(['error' => $this->t('Gruppen-IDs müssen als Text übergeben werden.')], Http::STATUS_BAD_REQUEST);
            }
            if ($groupId !== '' && !$this->groups->groupExists($groupId)) {
                return new JSONResponse(['error' => $this->t('Die Gruppe existiert nicht: %s', [$groupId])], Http::STATUS_BAD_REQUEST);
            }
        }
        foreach ($groups as $role => $groupId) {
            $this->config->setValueString(Application::APP_ID, 'role_group_' . $role, $groupId);
        }
        return new JSONResponse(['roleGroups' => $groups]);
    }

    /**
     * Konfiguriert zusätzliche Fallstatus (AppConfig additional_statuses,
     * komma-separiert). "active", "paused" und "closed" bleiben Systemstatus.
     */
    public function setAdditionalStatuses(mixed $statuses = null): JSONResponse {
        if (!$this->isAdmin()) return new JSONResponse(['error' => $this->t('Keine Berechtigung.')], Http::STATUS_FORBIDDEN);
        if (!is_array($statuses) || !array_is_list($statuses)) {
            return new JSONResponse(['error' => $this->t('Die Zusatzstatus müssen als Liste übergeben werden.')], Http::STATUS_BAD_REQUEST);
        }
        $clean = [];
        foreach ($statuses as $status) {
            if (!is_string($status) || preg_match('/^[a-z0-9][a-z0-9_-]{1,31}$/', $status) !== 1) {
                return new JSONResponse(['error' => $this->t('Ungültiger Zusatzstatus: %s', [$status ?? ''])] , Http::STATUS_BAD_REQUEST);
            }
            if (in_array($status, ['active', 'paused', 'closed'], true)) {
                return new JSONResponse(['error' => $this->t('Systemstatus dürfen nicht als Zusatzstatus konfiguriert werden: %s', [$status])], Http::STATUS_BAD_REQUEST);
            }
            if (in_array($status, $clean, true)) {
                return new JSONResponse(['error' => $this->t('Doppelter Zusatzstatus: %s', [$status])], Http::STATUS_BAD_REQUEST);
            }
            $clean[] = $status;
        }
        $this->config->setValueString(Application::APP_ID, 'additional_statuses', implode(',', $clean));
        return new JSONResponse(['additionalStatuses' => $clean]);
    }

    /**
     * Whitelist der Assistenzgruppen, die als Fall geführt werden dürfen
     * (AppConfig case_groups, komma-separiert). Administence durch den DSB;
     * Fallback auf den Nextcloud-Admin, wenn kein DSB benannt ist
     * (Fachentscheidung Simon, 2026-12-20). Nicht leere Gruppen-IDs müssen
     * nativ existieren.
     */
    public function setCaseGroups(mixed $groups = null): JSONResponse {
        if (!$this->canManageCaseGroups()) return new JSONResponse(['error' => $this->t('Keine Berechtigung.')], Http::STATUS_FORBIDDEN);
        if (!is_array($groups) || !array_is_list($groups)) {
            return new JSONResponse(['error' => $this->t('Die Fallgruppen müssen als Liste übergeben werden.')], Http::STATUS_BAD_REQUEST);
        }
        $clean = [];
        foreach ($groups as $groupId) {
            if (!is_string($groupId) || trim($groupId) === '') {
                return new JSONResponse(['error' => $this->t('Gruppen-IDs müssen als nicht leere Texte übergeben werden.')], Http::STATUS_BAD_REQUEST);
            }
            $groupId = trim($groupId);
            if (!$this->groups->groupExists($groupId)) {
                return new JSONResponse(['error' => $this->t('Die Gruppe existiert nicht: %s', [$groupId])], Http::STATUS_BAD_REQUEST);
            }
            if (in_array($groupId, $clean, true)) {
                return new JSONResponse(['error' => $this->t('Doppelte Fallgruppe: %s', [$groupId])], Http::STATUS_BAD_REQUEST);
            }
            $clean[] = $groupId;
        }
        $this->config->setValueString(Application::APP_ID, 'case_groups', implode(',', $clean));
        return new JSONResponse(['caseGroups' => $clean]);
    }

    /**
     * Stichtag (Tag des Monats, 1–28) für den Geltungsmonat von Verlängerungen
     * (AppConfig extension_cutoff_day, Default 15): bis Stichtag gilt die Verlängerung
     * für den aktuellen Monat, danach für den Folgemonat.
     */
    public function setExtensionCutoffDay(mixed $day = null): JSONResponse {
        if (!$this->isAdmin()) return new JSONResponse(['error' => $this->t('Keine Berechtigung.')], Http::STATUS_FORBIDDEN);
        if (!is_int($day) && !(is_string($day) && preg_match('/^\d+$/', $day) === 1)) {
            return new JSONResponse(['error' => $this->t('Der Stichtag muss als ganze Zahl übergeben werden.')], Http::STATUS_BAD_REQUEST);
        }
        $day = (int)$day;
        if ($day < 1 || $day > 28) {
            return new JSONResponse(['error' => $this->t('Der Stichtag muss zwischen 1 und 28 liegen.')], Http::STATUS_BAD_REQUEST);
        }
        $this->config->setValueString(Application::APP_ID, 'extension_cutoff_day', (string)$day);
        return new JSONResponse(['extensionCutoffDay' => $day]);
    }

    /** Aktueller Stichtag für die Admin-Oberfläche. */
    public function extensionCutoffDay(): int {
        return min(28, max(1, (int)$this->config->getValueString(Application::APP_ID, 'extension_cutoff_day', '15')));
    }

    /**
     * Anzahl der Monate (1–24) für den Vergleich „Absicherung vs. durchschnittlich
     * tatsächlich gearbeitete Stunden" bei weitergeführten Fällen (AppConfig
     * comparison_months, Default 6).
     */
    public function setComparisonMonths(mixed $months = null): JSONResponse {
        if (!$this->isAdmin()) return new JSONResponse(['error' => $this->t('Keine Berechtigung.')], Http::STATUS_FORBIDDEN);
        if (!is_int($months) && !(is_string($months) && preg_match('/^\d+$/', $months) === 1)) {
            return new JSONResponse(['error' => $this->t('Die Monatsanzahl muss als ganze Zahl übergeben werden.')], Http::STATUS_BAD_REQUEST);
        }
        $months = (int)$months;
        if ($months < 1 || $months > 24) {
            return new JSONResponse(['error' => $this->t('Die Monatsanzahl muss zwischen 1 und 24 liegen.')], Http::STATUS_BAD_REQUEST);
        }
        $this->config->setValueString(Application::APP_ID, 'comparison_months', (string)$months);
        return new JSONResponse(['comparisonMonths' => $months]);
    }

    /** Aktuelle Monatsanzahl für die Admin-Oberfläche. */
    public function comparisonMonths(): int {
        return min(24, max(1, (int)$this->config->getValueString(Application::APP_ID, 'comparison_months', '6')));
    }

    /** Alle aktuell zugeordneten Gruppen-IDs für die Admin-Oberfläche. */
    public function roleGroups(): array {
        $groups = [];
        foreach (self::ROLES as $role) {
            $groups[$role] = $this->config->getValueString(Application::APP_ID, 'role_group_' . $role, '');
        }
        return $groups;
    }

    /** Alle konfigurierten Fallgruppen (Whitelist) für die Admin-Oberfläche. */
    public function caseGroups(): array {
        $raw = $this->config->getValueString(Application::APP_ID, 'case_groups', '');
        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $s): bool => $s !== ''));
    }

    /** Alle konfigurierten zusätzlichen Fallstatus für die Admin-Oberfläche. */
    public function additionalStatuses(): array {
        $raw = $this->config->getValueString(Application::APP_ID, 'additional_statuses', '');
        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $s): bool => $s !== ''));
    }

    private function isAdmin(): bool {
        $user = $this->session->getUser();
        return $user !== null && $this->groups->isAdmin($user->getUID());
    }

    /**
     * DSB administriert die Fallgruppen-Whitelist; Fallback auf den Admin,
     * wenn keine gültige DSB-Gruppe benannt ist (role_group_dpo leer oder
     * die Gruppe existiert nicht mehr nativ).
     */
    private function canManageCaseGroups(): bool {
        $groupIds = $this->roles->configuredGroupIds();
        $dpoGroup = $groupIds['dpo'] ?? '';
        if (is_string($dpoGroup) && $dpoGroup !== '' && $this->groups->groupExists($dpoGroup)) {
            return $this->roles->canManageLegalBasis();
        }
        return $this->isAdmin();
    }
}

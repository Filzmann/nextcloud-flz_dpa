<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Controller;

use OCA\FlzDpa\AppInfo\Application;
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
    private const ROLES = ['dpa', 'br', 'gf', 'dpo'];

    public function __construct(
        private IUserSession $session,
        private IGroupManager $groups,
        private IAppConfig $config,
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
            return new JSONResponse(['error' => $this->t('Es müssen genau die Rollen dpa, br, gf und dpo übergeben werden.')], Http::STATUS_BAD_REQUEST);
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

    /** Alle aktuell zugeordneten Gruppen-IDs für die Admin-Oberfläche. */
    public function roleGroups(): array {
        $groups = [];
        foreach (self::ROLES as $role) {
            $groups[$role] = $this->config->getValueString(Application::APP_ID, 'role_group_' . $role, '');
        }
        return $groups;
    }

    private function isAdmin(): bool {
        $user = $this->session->getUser();
        return $user !== null && $this->groups->isAdmin($user->getUID());
    }
}

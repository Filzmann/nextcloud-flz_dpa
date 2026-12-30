<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Controller;

use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\Service\DpaRoleResolver;
use OCP\AppFramework\Controller;
use OCP\IAppConfig;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUserSession;

final class PageController extends Controller {
    public function __construct(
        IRequest $request,
        private DpaRoleResolver $roles,
        private IAppConfig $config,
        private IUserSession $userSession,
    ) { parent::__construct(Application::APP_ID, $request); }

    #[NoAdminRequired, NoCSRFRequired]
    public function index(): TemplateResponse {
        // Partei nur zur kosmetischen Steuerung der sichtbaren Formulare;
        // alle Berechtigungen werden serverseitig in der API geprüft.
        // Die Fallgruppen-Whitelist ist nur die Auswahlliste für das
        // Eröffnen-Formular; die serverseitige Whitelist-Prüfung liegt in der API.
        $raw = $this->config->getValueString(Application::APP_ID, 'case_groups', '');
        $comparisonMonths = min(24, max(1, (int)$this->config->getValueString(Application::APP_ID, 'comparison_months', '6')));
        return new TemplateResponse(Application::APP_ID, 'index', [
            'party' => $this->roles->caseParty()?->value ?? '',
            'caseGroups' => array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $s): bool => $s !== '')),
            'comparisonMonths' => $comparisonMonths,
            // „Beschwerde aufgenommen von" ist das eröffnende BR-Mitglied (nur BR sieht das Overlay).
            'currentUserUid' => $this->userSession->getUser()?->getUID() ?? '',
        ]);
    }
}

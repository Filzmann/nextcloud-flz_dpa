<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Controller;

use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\Service\DpaRoleResolver;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

final class PageController extends Controller {
    public function __construct(
        IRequest $request,
        private DpaRoleResolver $roles,
    ) { parent::__construct(Application::APP_ID, $request); }

    #[NoAdminRequired, NoCSRFRequired]
    public function index(): TemplateResponse {
        // Partei nur zur kosmetischen Steuerung der sichtbaren Formulare;
        // alle Berechtigungen werden serverseitig in der API geprüft.
        return new TemplateResponse(Application::APP_ID, 'index', [
            'party' => $this->roles->caseParty()?->value ?? '',
        ]);
    }
}

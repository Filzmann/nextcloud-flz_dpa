<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Settings;

use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\ISettings;

final class Admin implements ISettings {
    public function __construct(
        private ?DemoContentPackInterface $demoPack = null,
    ) {}

    public function getForm(): TemplateResponse {
        return new TemplateResponse(Application::APP_ID, 'admin', [
            'demoActive' => $this->demoPack?->isActive() ?? false,
        ]);
    }
    public function getSection(): string { return Application::APP_ID; }
    public function getPriority(): int { return 30; }
}

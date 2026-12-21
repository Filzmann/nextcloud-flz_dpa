<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Settings;

use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IAppConfig;
use OCP\Settings\ISettings;

final class Admin implements ISettings {
    private const ROLES = ['dpa', 'br', 'gf', 'dpo', 'eb'];

    public function __construct(
        private ?DemoContentPackInterface $demoPack = null,
        private ?IAppConfig $config = null,
    ) {}

    public function getForm(): TemplateResponse {
        $roleGroups = [];
        foreach (self::ROLES as $role) {
            $roleGroups[$role] = $this->config?->getValueString(Application::APP_ID, 'role_group_' . $role, '') ?? '';
        }
        $raw = $this->config?->getValueString(Application::APP_ID, 'additional_statuses', '') ?? '';
        $caseGroupsRaw = $this->config?->getValueString(Application::APP_ID, 'case_groups', '') ?? '';
        return new TemplateResponse(Application::APP_ID, 'admin', [
            'demoActive' => $this->demoPack?->isActive() ?? false,
            'roleGroups' => $roleGroups,
            'additionalStatuses' => array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $s): bool => $s !== '')),
            'caseGroups' => array_values(array_filter(array_map('trim', explode(',', $caseGroupsRaw)), static fn (string $s): bool => $s !== '')),
        ]);
    }
    public function getSection(): string { return Application::APP_ID; }
    public function getPriority(): int { return 30; }
}

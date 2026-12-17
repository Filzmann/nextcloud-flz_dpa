<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Capability;

use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\ProductFamily\ProductFamily;
use OCP\Capabilities\ICapability;

/**
 * Veröffentlicht die app-lokale Produktfamilie als Capability (ProductFamily-V1-Vertrag).
 * Payload: ['<appId>' => ['product_family' => ['family' => string, 'navigationLabel' => string,
 * 'order' => int, 'route' => string, 'menu' => bool]]]. OrgSuite liest nur aus.
 */
final class ProductFamilyCapability implements ICapability {
    public function getCapabilities(): array {
        return [
            Application::APP_ID => [
                'product_family' => [
                    'family' => ProductFamily::FAMILY,
                    'navigationLabel' => ProductFamily::NAVIGATION_LABEL,
                    'order' => ProductFamily::ORDER,
                    'route' => ProductFamily::ROUTE,
                    'menu' => ProductFamily::MENU,
                ],
            ],
        ];
    }
}

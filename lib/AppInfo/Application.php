<?php

declare(strict_types=1);

namespace OCA\FlzDpa\AppInfo;

use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCA\FlzDpa\Privacy\FlzDpaProcessingMetadataProviderListener;

use OCA\FlzDpa\Listener\StandaloneNavigationListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

final class Application extends App implements IBootstrap {
    public const APP_ID = 'flz_dpa';

    public function __construct(array $urlParams = []) { parent::__construct(self::APP_ID, $urlParams); }

    public function register(IRegistrationContext $context): void {
        $context->registerEventListener(RegisterProcessingMetadataProvidersEvent::class, FlzDpaProcessingMetadataProviderListener::class);
        $context->registerEventListener(LoadAdditionalEntriesEvent::class, StandaloneNavigationListener::class);
    }

    public function boot(\OCP\AppFramework\Bootstrap\IBootContext $context): void {}
}

<?php

declare(strict_types=1);

namespace OCP\AppFramework\Utility;

/** Test-only subset of the native Nextcloud interface. */
interface ITimeFactory
{
    public function getTime(): int;
}

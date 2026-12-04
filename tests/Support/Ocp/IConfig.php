<?php

declare(strict_types=1);

namespace OCP;

/** Test-only subset of the native Nextcloud interface. */
interface IConfig
{
    public function getSystemValueString(string $key, string $default = ''): string;
}

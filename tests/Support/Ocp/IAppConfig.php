<?php

declare(strict_types=1);

namespace OCP;

/** Test-only subset of the native Nextcloud interface. */
interface IAppConfig
{
    public function getValueString(string $app, string $key, string $default = ''): string;
    public function setValueString(string $app, string $key, string $value): void;
}

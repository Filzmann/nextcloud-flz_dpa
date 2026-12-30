<?php

declare(strict_types=1);

namespace OCP;

/** Test-only subset of the native Nextcloud interface. */
interface IUser
{
    public function getUID();
    public function getDisplayName();
    public function isEnabled();
}

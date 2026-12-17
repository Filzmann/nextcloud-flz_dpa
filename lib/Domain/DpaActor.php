<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

use InvalidArgumentException;

final readonly class DpaActor
{
    public function __construct(public string $uid, public DpaParty $party)
    {
        if ($uid === '')
        {
            throw new InvalidArgumentException('Ein DPA-Akteur benötigt eine Benutzerkennung.');
        }
    }
}

<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

enum DpaParty: string
{
    case BR = 'br';
    case GF = 'gf';
    case EB = 'eb';
    case OTHER = 'other';
    /** Systemaktionen (z. B. automatische Pausierung) ohne angemeldeten Nutzer. */
    case SYSTEM = 'system';
}

<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Db;

use InvalidArgumentException;
use OCA\FlzDpa\Domain\CaseFile;

/** Die geladene Revision bleibt beim Bearbeiten des Domainobjekts unverändert. */
final readonly class StoredCase
{
    public int $revision;
    public string $status;

    public function __construct(public int $id, public CaseFile $case)
    {
        if ($id < 1)
        {
            throw new InvalidArgumentException('Ein gespeicherter Fall benötigt eine gültige Kennung.');
        }
        $this->revision = $case->revision();
        $this->status = $case->snapshot()['lifecycle']['status'];
    }
}

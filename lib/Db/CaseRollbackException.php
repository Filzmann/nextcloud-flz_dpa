<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Db;

use Throwable;

final class CaseRollbackException extends CaseStorageException
{
    public function __construct(Throwable $operationFailure, public readonly Throwable $rollbackFailure)
    {
        parent::__construct('Die Falltransaktion ist fehlgeschlagen und ihr Rückbau konnte nicht bestätigt werden.', 0, $operationFailure);
    }
}

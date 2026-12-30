<?php

declare(strict_types=1);

namespace OCA\FlzDpa\BackgroundJob;

use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Täglicher Lauf: aktive Fälle ohne DPA-Verlängerung für den laufenden Monat
 * werden automatisch im Folgemonat nach dem Beschwerdezeitpunkt pausiert.
 * Die Fälligkeit wird bei jedem Lauf neu bestimmt; der Lauf ist damit idempotent
 * sowie nach einem Restore erneut wirksam.
 */
final class DpaAutoPauseJob extends TimedJob
{
    public function __construct(
        ITimeFactory $time,
        private readonly DpaCaseStoreService $cases,
        private readonly LoggerInterface $logger,
    )
    {
        parent::__construct($time);
        $this->setInterval(24 * 60 * 60);
    }

    protected function run($argument): void
    {
        $paused = $this->cases->autoPauseDueCases();
        if ($paused > 0)
        {
            $this->logger->info('DPA-Auto-Pause: fällige aktive Fälle ohne Verlängerung wurden pausiert.', ['paused' => $paused]);
        }
    }
}

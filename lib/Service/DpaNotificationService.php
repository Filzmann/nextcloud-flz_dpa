<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use DateTimeImmutable;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;

/**
 * Best-effort-Benachrichtigungen an die Einsatzbegleitung (EB): neuer DPA-Fall
 * und DPA-Verlängerung lösen eine Aufforderung zur Stellungnahme aus.
 * Ausfälle der Notification-API dürfen die fachliche Mutation nie blockieren.
 */
final class DpaNotificationService
{
    public function __construct(
        private readonly IManager $manager,
        private readonly LoggerInterface $logger,
    )
    {
    }

    public function notifyEbNewCase(string $ebUid, int $caseId): void
    {
        $this->send($ebUid, 'case', (string)$caseId, 'Neuer DPA-Fall: Stellungnahme angefordert', ['case' => $caseId]);
    }

    public function notifyEbExtension(string $ebUid, int $caseId): void
    {
        $this->send($ebUid, 'case', (string)$caseId, 'DPA-Verlängerung: Stellungnahme angefordert', ['case' => $caseId]);
    }

    private function send(string $user, string $objectType, string $objectId, string $subject, array $params): void
    {
        try
        {
            $notification = $this->manager->createNotification();
            $notification->setApp('flz_dpa')
                ->setUser($user)
                ->setDateTime(new DateTimeImmutable())
                ->setObject($objectType, $objectId)
                ->setSubject($subject, $params);
            $this->manager->notify($notification);
        }
        catch (\Throwable $error)
        {
            $this->logger->warning('DPA-Benachrichtigung an {user} fehlgeschlagen: {message}', [
                'user' => $user,
                'message' => $error->getMessage(),
                'exception' => $error,
            ]);
        }
    }
}

<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;

/**
 * Gemeinsamer Abschluss und gemeinsame Wiederöffnung ohne Datenzugriff.
 * Aufrufende müssen die Partei serverseitig aus dem berechtigten Akteur
 * bestimmen; die Parteibezeichnung selbst ist kein Berechtigungsnachweis.
 */
final class CaseLifecycle
{
    public function snapshot(): array
    {
        return [
            'status' => $this->status,
            'closed_at' => $this->closedAt?->format('Y-m-d\TH:i:s.uP'),
            'first_confirmation_at' => $this->firstClosureConfirmationAt?->format('Y-m-d\TH:i:s.uP'),
            'pending_parties' => $this->pendingParties(),
        ];
    }

    public static function fromSnapshot(array $state): self
    {
        SnapshotValidator::keys($state, ['status', 'closed_at', 'first_confirmation_at', 'pending_parties']);
        $status = SnapshotValidator::text($state['status'], 'status');
        $parties = SnapshotValidator::array($state['pending_parties'], 'pending_parties');
        $closedAt = SnapshotValidator::instant($state['closed_at'], 'closed_at');
        $firstConfirmationAt = SnapshotValidator::instant($state['first_confirmation_at'], 'first_confirmation_at');
        if (!in_array($status, ['active', 'paused', 'closed'], true) || !array_is_list($parties) || count($parties) > 1)
        {
            throw new InvalidArgumentException('Ungültiger persistenter Fallstatus oder Bestätigungsstand.');
        }
        foreach ($parties as $party)
        {
            if ($party !== DpaParty::BR->value && $party !== DpaParty::GF->value)
            {
                throw new InvalidArgumentException('Eine persistierte Bestätigung besitzt keine gültige DPA-Partei.');
            }
        }
        if (
            ($status === 'closed') !== ($closedAt !== null)
            || ($status === 'closed' && $firstConfirmationAt !== null)
            || ($status !== 'closed' && (($parties !== []) !== ($firstConfirmationAt !== null)))
        )
        {
            throw new InvalidArgumentException('Persistierter Status, Abschluss und Bestätigungszeit widersprechen sich.');
        }

        $case = new self();
        $case->status = $status;
        $case->closedAt = $closedAt;
        $case->firstClosureConfirmationAt = $firstConfirmationAt;
        $case->pendingParties = array_fill_keys($parties, true);
        return $case;
    }

    private string $status = 'active';
    private ?DateTimeImmutable $closedAt = null;
    private ?DateTimeImmutable $firstClosureConfirmationAt = null;

    /** @var array<string, true> */
    private array $pendingParties = [];

    public function status(): string
    {
        return $this->status;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function pendingParties(): array
    {
        return array_keys($this->pendingParties);
    }

    public function discardPendingConfirmations(): void
    {
        $this->clearConfirmations();
    }

    public function pause(): void
    {
        $this->assertNotClosed();
        if ($this->status === 'paused')
        {
            return;
        }
        $this->status = 'paused';
        $this->clearConfirmations();
    }

    public function resume(): void
    {
        $this->assertNotClosed();
        if ($this->status === 'active')
        {
            return;
        }
        $this->status = 'active';
        $this->clearConfirmations();
    }

    public function confirmClosure(string $party, DateTimeImmutable $confirmedAt): void
    {
        $this->assertParty($party);
        $this->assertNotClosed();
        if (isset($this->pendingParties[$party]))
        {
            return;
        }
        if ($this->firstClosureConfirmationAt !== null && $confirmedAt < $this->firstClosureConfirmationAt)
        {
            throw new DomainException('Eine Bestätigung darf nicht vor der ersten Bestätigung liegen.');
        }

        $this->firstClosureConfirmationAt ??= $confirmedAt;
        $this->pendingParties[$party] = true;
        if (count($this->pendingParties) === 2)
        {
            $this->status = 'closed';
            $this->closedAt = $confirmedAt;
            $this->clearConfirmations();
        }
    }

    public function confirmReopening(string $party): void
    {
        $this->assertParty($party);
        if ($this->status !== 'closed')
        {
            throw new DomainException('Nur ein abgeschlossener Fall kann wieder geöffnet werden.');
        }

        $this->pendingParties[$party] = true;
        if (count($this->pendingParties) === 2)
        {
            $this->status = 'active';
            $this->closedAt = null;
            $this->clearConfirmations();
        }
    }

    private function assertParty(string $party): void
    {
        $resolvedParty = DpaParty::tryFrom($party);
        if ($resolvedParty !== DpaParty::BR && $resolvedParty !== DpaParty::GF)
        {
            throw new InvalidArgumentException('Eine Bestätigung muss vom BR oder von der Geschäftsführung stammen.');
        }
    }

    private function assertNotClosed(): void
    {
        if ($this->status === 'closed')
        {
            throw new DomainException('Ein abgeschlossener Fall muss vor dieser Änderung gemeinsam wieder geöffnet werden.');
        }
    }

    private function clearConfirmations(): void
    {
        $this->pendingParties = [];
        $this->firstClosureConfirmationAt = null;
    }
}

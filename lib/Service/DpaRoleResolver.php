<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Domain\DpaActor;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Ermittelt ausschließlich die aktuelle Session-Rolle aus nativen Gruppen.
 * Die Konfiguration enthält Gruppen-IDs; Benutzerlisten werden nicht geführt.
 * Eine Fallrolle ersetzt weder Objektzugriff noch Feldfreigabe.
 */
final class DpaRoleResolver
{
    public function __construct(
        private readonly IUserSession $session,
        private readonly IGroupManager $groups,
        private readonly array $groupIds,
    )
    {
    }

    public function caseParty(): ?DpaParty
    {
        return $this->currentActor()?->party;
    }

    public function currentActor(): ?DpaActor
    {
        $uid = $this->activeUid();
        if ($uid === null || !$this->belongsTo($uid, 'dpa'))
        {
            return null;
        }

        $isBr = $this->belongsTo($uid, DpaParty::BR->value);
        $isGf = $this->belongsTo($uid, DpaParty::GF->value);
        if ($isBr && $isGf)
        {
            return null;
        }
        if ($isBr)
        {
            return new DpaActor($uid, DpaParty::BR);
        }
        return new DpaActor($uid, $isGf ? DpaParty::GF : DpaParty::OTHER);
    }

    public function canManageLegalBasis(): bool
    {
        $uid = $this->activeUid();
        return $uid !== null && $this->belongsTo($uid, 'dpo');
    }

    /**
     * Die konfigurierten Gruppen-IDs je Fallrolle (leer = nicht zugeordnet);
     * nur für app-interne Projektionen (z. B. PermissionProvider).
     *
     * @return array<string, string>
     */
    public function configuredGroupIds(): array
    {
        return $this->groupIds;
    }

    private function activeUid(): ?string
    {
        $user = $this->session->getUser();
        if ($user === null || !$user->isEnabled())
        {
            return null;
        }
        $uid = $user->getUID();
        return $uid !== '' ? $uid : null;
    }

    private function belongsTo(string $uid, string $role): bool
    {
        $groupId = $this->groupIds[$role] ?? null;
        return is_string($groupId)
            && $groupId !== ''
            && $this->groups->groupExists($groupId)
            && $this->groups->isInGroup($uid, $groupId);
    }
}

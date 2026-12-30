<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Domain\DpaActor;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Ermittelt die Fallrolle eines aktiven Kontos aus nativen Gruppen.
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
        return $this->actorFor($this->session->getUser());
    }

    public function actorFor(?\OCP\IUser $user): ?DpaActor
    {
        $uid = $this->activeUid($user);
        if ($uid === null)
        {
            return null;
        }

        // BR und GF setzen die DPA-Mitgliedschaft voraus; die EB-Gruppe allein genügt für EB.
        $isDpa = $this->belongsTo($uid, 'dpa');
        $isBr = $isDpa && $this->belongsTo($uid, DpaParty::BR->value);
        $isGf = $isDpa && $this->belongsTo($uid, DpaParty::GF->value);
        $isEb = $this->belongsTo($uid, DpaParty::EB->value);
        // Widersprüchliche Mehrfachrollen (inkl. EB zusammen mit BR/GF) erteilen keine Fallrolle.
        if (($isBr && $isGf) || ($isEb && ($isBr || $isGf)))
        {
            return null;
        }
        if ($isBr)
        {
            return new DpaActor($uid, DpaParty::BR);
        }
        if ($isGf)
        {
            return new DpaActor($uid, DpaParty::GF);
        }
        if ($isEb)
        {
            return new DpaActor($uid, DpaParty::EB);
        }
        if (!$isDpa)
        {
            return null;
        }
        return new DpaActor($uid, DpaParty::OTHER);
    }

    public function canManageLegalBasis(): bool
    {
        $uid = $this->activeUid($this->session->getUser());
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

    private function activeUid(?\OCP\IUser $user): ?string
    {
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

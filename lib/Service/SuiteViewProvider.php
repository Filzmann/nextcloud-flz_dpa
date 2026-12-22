<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Service;

use OCA\FlzDpa\Domain\DpaParty;
use OCP\IL10N;
use OCP\IUser;

/** Nur Berechtigungen und statische UI-Texte für die OrgSuite-Vorschau. */
final class SuiteViewProvider
{
    public function __construct(
        private DpaRoleResolver $roles,
        private IL10N $l10n,
    )
    {
    }

    /** @return array{visible:bool,sections:list<array{label:string,controls:list<string>}>,complete:bool} */
    public function __invoke(IUser $target, bool $includeControls): array
    {
        $actor = $this->roles->actorFor($target);
        $sections = [];
        if ($actor !== null && $includeControls)
        {
            $sections[] = [
                'label' => $this->l10n->t('DPA-Fälle'),
                'controls' => $actor->party === DpaParty::BR ? [$this->l10n->t('Fall eröffnen')] : [],
            ];
        }
        return ['visible' => $actor !== null, 'sections' => $sections, 'complete' => $actor === null];
    }
}

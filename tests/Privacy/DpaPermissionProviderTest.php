<?php

declare(strict_types=1);

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\FlzDpa\Permission\DpaPermissionProvider;
    use OCA\FlzDpa\Permission\DpaPermissionProviderListener;
    use OCA\FlzDpa\Service\DpaRoleResolver;
    use OCA\FlzDpa\Tests\Support\DpaTestContext;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;

    /*
     * Invariante: Die Berechtigungsprojektion bildet ausschließlich die nativ
     * zugeordneten Gruppen (role_group_*) ab; eine nicht zugeordnete Fallrolle
     * wird nicht projiziert, sondern fail-closed als Warnung sichtbar.
     */

    $context = new DpaTestContext();
    $provider = new DpaPermissionProvider($context->resolver());

    $descriptor = $provider->descriptor();
    if ($descriptor->appId() !== 'flz_dpa' || $descriptor->contractVersion() !== '1.0' || $descriptor->capabilities() !== ['permissions'])
    {
        throw new RuntimeException('Der PermissionProvider-Deskriptor ist ungültig.');
    }

    // Positiv: alle fünf Rollen konfiguriert — vollständige Projektion ohne Warnungen.
    $result = $provider->collect();
    if (!$result->complete())
    {
        throw new RuntimeException('Bei vollständiger Gruppenzuordnung muss das Ergebnis complete sein.');
    }
    if ($result->warnings() !== [])
    {
        throw new RuntimeException('Bei vollständiger Zuordnung dürfen keine Warnungen auftreten: ' . json_encode($result->warnings()));
    }
    $byKey = [];
    foreach ($result->rules() as $rule)
    {
        $byKey[$rule->permission()] = $rule;
    }
    foreach (['flz_dpa.case.read', 'flz_dpa.case.list', 'flz_dpa.case.create', 'flz_dpa.case.manage.write', 'flz_dpa.case.manage.execute', 'flz_dpa.case.manage.delete', 'flz_dpa.case.record-br-hours', 'flz_dpa.case.record-gf-hours', 'flz_dpa.case.contribute.write', 'flz_dpa.case.contribute.execute', 'flz_dpa.case.eb-statement', 'flz_dpa.roles.configure', 'flz_dpa.statuses.configure'] as $key)
    {
        if (!isset($byKey[$key]))
        {
            throw new RuntimeException('Die Regel fehlt: ' . $key);
        }
        if ($byKey[$key]->effect() !== 'allow')
        {
            throw new RuntimeException('Alle projizierten Regeln müssen allow sein: ' . $key);
        }
    }
    if ($byKey['flz_dpa.case.list']->condition()->toArray() !== ['operator' => 'group', 'group_id' => 'br-members'])
    {
        throw new RuntimeException('Fallliste und Eröffnen müssen an die BR-Gruppe gebunden sein.');
    }
    if ($byKey['flz_dpa.case.create']->condition()->toArray() !== ['operator' => 'group', 'group_id' => 'br-members'])
    {
        throw new RuntimeException('Falleröffnung muss an die BR-Gruppe gebunden sein.');
    }
    $gfHoursCondition = $byKey['flz_dpa.case.record-gf-hours']->condition()->toArray();
    if ($gfHoursCondition !== ['operator' => 'any', 'children' => [['operator' => 'group', 'group_id' => 'gf-members'], ['operator' => 'group', 'group_id' => 'br-members']]])
    {
        throw new RuntimeException('GF-Stunden müssen an die Entscheidungsparteien GF und BR (any) gebunden sein.');
    }
    $readCondition = $byKey['flz_dpa.case.read']->condition()->toArray();
    if ($readCondition['operator'] !== 'any' || count($readCondition['children']) !== 4)
    {
        throw new RuntimeException('Falllesen muss über DPA, BR, GF und EB (any) projiziert werden.');
    }
    if ($byKey['flz_dpa.case.eb-statement']->condition()->toArray() !== ['operator' => 'group', 'group_id' => 'eb-members'])
    {
        throw new RuntimeException('Die EB-Stellungnahme-Regel muss an die EB-Gruppe gebunden sein.');
    }
    if ($byKey['flz_dpa.case.eb-statement']->scope() !== 'assigned-cases')
    {
        throw new RuntimeException('Die EB-Stellungnahme-Regel muss objektbezogen (assigned-cases) bleiben.');
    }
    $contributeWriteCondition = $byKey['flz_dpa.case.contribute.write']->condition()->toArray();
    if ($contributeWriteCondition['operator'] !== 'all' || $contributeWriteCondition['children'][0] !== ['operator' => 'group', 'group_id' => 'dpa-members'] || $contributeWriteCondition['children'][1] !== ['operator' => 'self'])
    {
        throw new RuntimeException('Beitragen muss an die DPA-Gruppe und den eigenen Fall (self) gebunden sein: flz_dpa.case.contribute.write');
    }
    // Abschluss/Wiedereröffnung bestätigen die Entscheidungsparteien (BR/GF) — wie im Runtime.
    $confirmCondition = $byKey['flz_dpa.case.contribute.execute']->condition()->toArray();
    if ($confirmCondition !== ['operator' => 'any', 'children' => [['operator' => 'group', 'group_id' => 'br-members'], ['operator' => 'group', 'group_id' => 'gf-members']]]
        || $byKey['flz_dpa.case.contribute.execute']->scope() !== 'all-cases')
    {
        throw new RuntimeException('Mitbestätigen muss an die Entscheidungsparteien BR und GF (any) gebunden sein: flz_dpa.case.contribute.execute');
    }
    foreach (['flz_dpa.roles.configure', 'flz_dpa.statuses.configure'] as $adminKey)
    {
        if ($byKey[$adminKey]->condition()->toArray() !== ['operator' => 'nextcloud-admin'] || $byKey[$adminKey]->scope() !== 'app-settings')
        {
            throw new RuntimeException('Administrationsregeln dürfen nur dem Nextcloud-Admin gelten: ' . $adminKey);
        }
    }

    // Negativ: keine Gruppenzuordnung — fail-closed, unvollständig, Warnungen sichtbar.
    $unconfigured = new DpaPermissionProvider(new DpaRoleResolver($context->session, $context->groups, []));
    $emptyResult = $unconfigured->collect();
    if ($emptyResult->complete())
    {
        throw new RuntimeException('Ohne Gruppenzuordnung darf das Ergebnis nicht complete sein.');
    }
    if (count($emptyResult->warnings()) !== 5)
    {
        throw new RuntimeException('Jede nicht zugeordnete Rolle muss eine Warnung erzeugen.');
    }
    $emptyKeys = array_map(static fn($rule) => $rule->permission(), $emptyResult->rules());
    if ($emptyKeys !== ['flz_dpa.roles.configure', 'flz_dpa.statuses.configure'])
    {
        throw new RuntimeException('Ohne Gruppenzuordnung dürfen keine Fallregeln projiziert werden: ' . implode(', ', $emptyKeys));
    }

    // Negativ: nur BR zugeordnet — GF/DPA/EB-Regeln fehlen, Warnungen für dpa/gf/dpo/eb.
    $partial = new DpaPermissionProvider(new DpaRoleResolver($context->session, $context->groups, ['br' => 'br-members']));
    $partialResult = $partial->collect();
    if ($partialResult->complete() || count($partialResult->warnings()) !== 4)
    {
        throw new RuntimeException('Teilzuordnung muss unvollständig mit vier Warnungen gemeldet werden.');
    }
    $partialKeys = array_map(static fn($rule) => $rule->permission(), $partialResult->rules());
    if (in_array('flz_dpa.case.record-gf-hours', $partialKeys, true) || in_array('flz_dpa.case.contribute.write', $partialKeys, true))
    {
        throw new RuntimeException('Nicht zugeordnete Rollen dürfen keine Regeln erhalten.');
    }
    // BR allein darf sehr wohl Abschluss/Wiedereröffnung mitbestätigen (Runtime: Entscheidungsparteien).
    if (!in_array('flz_dpa.case.contribute.execute', $partialKeys, true))
    {
        throw new RuntimeException('Bei nur BR-Zuordnung muss die Mitbestätigen-Regel für BR projiziert werden.');
    }

    // Listener registriert den Provider am Event (Vertragsversion 1.0, Fähigkeit permissions).
    $event = new RegisterPermissionProvidersEvent();
    (new DpaPermissionProviderListener($provider))->handle($event);
    if (($event->providers()['flz_dpa'] ?? null) !== $provider || $event->registrationFailures() !== [])
    {
        throw new RuntimeException('Der Listener muss den Provider am Registrierungs-Event anmelden.');
    }

    echo "DpaPermissionProviderTest: OK\n";
}

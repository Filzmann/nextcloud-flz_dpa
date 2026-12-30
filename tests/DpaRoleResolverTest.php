<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\FlzDpa\Domain\DpaParty;
use OCA\FlzDpa\Service\DpaRoleResolver;
use OCA\FlzDpa\Tests\Support\DpaTestContext;

/*
 * Invariante: DPA-Fachrollen stammen aus der aktuellen nativen Session
 * und Gruppenmitgliedschaft; fehlende oder widersprüchliche Zuordnung
 * erteilt keine Fallrolle. Isolierter Adaptertest mit kleinen OCP-Stubs;
 * er beweist weder echte Nextcloud-DI noch Endpoint-Autorisierung.
 */
function assertRoleSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message);
    }
}

$context = new DpaTestContext();
$user = $context->user;
$session = $context->session;
$groups = $context->groups;
$configuration = $context->configuration;
$resolver = new DpaRoleResolver($session, $groups, $configuration);
assertRoleSame(DpaParty::BR, $resolver->caseParty(), 'Ein BR-Mitglied im DPA muss als BR erkannt werden.');

$previewL10n = new class implements \OCP\IL10N
{
    public function t(string $text, array $parameters = []): string
    {
        return $text;
    }
};
$preview = new \OCA\FlzDpa\Service\SuiteViewProvider($resolver, $previewL10n);
$target = clone $user;
$target->uid = 'gf-user';
assertRoleSame([], $preview($target, true)['sections'][0]['controls'], 'Nur BR sieht die Eröffnung.');
assertRoleSame(['Fall eröffnen'], $preview($user, true)['sections'][0]['controls'], 'BR darf einen Fall eröffnen.');
assertRoleSame([], $preview($user, false)['sections'], 'Menüprüfung liefert keine Falldetails.');
$target->uid = 'ambiguous-user';
assertRoleSame(false, $preview($target, true)['visible'], 'Widersprüchliche Fallrollen müssen schließen.');
assertRoleSame([], $preview($target, true)['sections'], 'Keine Bedienelemente bei unklarer Rolle.');
assertRoleSame(DpaParty::BR, $resolver->caseParty(), 'Vorschau verändert keine Session.');


foreach ([
    'gf-user' => DpaParty::GF,
    'other-user' => DpaParty::OTHER,
    'privacy-user' => null,
    'admin-user' => null,
    'outsider' => null,
    'ambiguous-user' => null,
    'eb-user' => DpaParty::EB,
] as $uid => $expected)
{
    $user->uid = $uid;
    assertRoleSame($expected, $resolver->caseParty(), 'Die Session und aktuelle Gruppen müssen die Fachrolle begrenzen.');
    assertRoleSame($uid === 'privacy-user', $resolver->canManageLegalBasis(), 'Die DSB-Rolle ist vom Fallzugriff getrennt.');
}

$user->uid = 'br-user';
$groups->memberships['br-user'] = ['br-members'];
assertRoleSame(null, $resolver->caseParty(), 'Entzug der DPA-Mitgliedschaft muss sofort wirken.');
$groups->memberships['br-user'] = ['dpa-members', 'br-members'];
assertRoleSame(DpaParty::BR, $resolver->caseParty(), 'Aktuelle Mitgliedschaft darf nicht durch einen alten Cache verdeckt werden.');
$groups->existing = ['br-members', 'gf-members', 'privacy-members'];
assertRoleSame(null, $resolver->caseParty(), 'Eine gelöschte DPA-Gruppe darf keinen Zugriff erteilen.');
$groups->existing[] = 'dpa-members';

foreach ([[], ['dpa' => ''], ['dpa' => []], ['dpa' => 'missing']] as $invalidConfiguration)
{
    $unconfigured = new DpaRoleResolver($session, $groups, $invalidConfiguration);
    assertRoleSame(null, $unconfigured->caseParty(), 'Fehlende oder ungültige Gruppen-Konfiguration muss schließen.');
    assertRoleSame(false, $unconfigured->canManageLegalBasis(), 'Fehlende Datenschutz-Konfiguration darf keine Änderungsbefugnis erteilen.');
}
$user->enabled = false;
assertRoleSame(null, $resolver->caseParty(), 'Ein deaktiviertes Konto darf keine Fachrolle erhalten.');
$user->uid = 'privacy-user';
assertRoleSame(false, $resolver->canManageLegalBasis(), 'Ein deaktiviertes DSB-Konto darf keine Änderungsbefugnis erhalten.');
$user->enabled = true;
$user->uid = '';
assertRoleSame(null, $resolver->caseParty(), 'Eine leere Benutzerkennung darf keine Rolle erhalten.');
assertRoleSame(false, $resolver->canManageLegalBasis(), 'Eine leere Benutzerkennung darf keine DSB-Befugnis erhalten.');
$session->user = null;
assertRoleSame(null, $resolver->caseParty(), 'Ohne Session besteht keine Fachrolle.');
assertRoleSame(false, $resolver->canManageLegalBasis(), 'Ohne Session besteht keine DSB-Befugnis.');

// EB allein (ohne DPA-Mitgliedschaft) erhält die Partei EB; EB zusammen mit BR/GF ist widersprüchlich und ergibt keine Rolle.
$session->user = $user;
$groups->existing[] = 'eb-members';
$user->uid = 'eb-user';
assertRoleSame(DpaParty::EB, $resolver->caseParty(), 'Ein reines EB-Mitglied muss als EB erkannt werden.');
$groups->memberships['eb-user'] = ['eb-members', 'dpa-members', 'br-members'];
assertRoleSame(null, $resolver->caseParty(), 'EB zusammen mit BR darf keine Fallrolle ergeben.');
$groups->memberships['eb-user'] = ['eb-members', 'dpa-members', 'gf-members'];
assertRoleSame(null, $resolver->caseParty(), 'EB zusammen mit GF darf keine Fallrolle ergeben.');
$groups->memberships['eb-user'] = ['eb-members', 'dpa-members'];
assertRoleSame(DpaParty::EB, $resolver->caseParty(), 'EB zusammen mit reiner DPA-Mitgliedschaft muss als EB erkannt werden.');
$groups->memberships['eb-user'] = [];
assertRoleSame(null, $resolver->caseParty(), 'Ohne EB-Mitgliedschaft darf EB keine Rolle erhalten.');

echo "DpaRoleResolverTest: OK\n";

<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Controller;

use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use InvalidArgumentException;
use OCA\FlzDpa\AppInfo\Application;
use OCA\FlzDpa\Db\CaseConflictException;
use OCA\FlzDpa\Db\CaseNotFoundException;
use OCA\FlzDpa\Db\StoredCase;
use OCA\FlzDpa\Domain\CaseField;
use OCA\FlzDpa\Service\DpaCaseStoreService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dünne JSON-API über dem persistenten Anwendungsservice (erste Ausbaustufe ZM-02).
 * Alle Routen prüfen den Akteur serverseitig über die native Session im Service;
 * Browserdaten liefern niemals einen Akteur. Schreibrouten tragen kein
 * NoCSRFRequired (CSRF-Schutz durch das Framework); die Lese-Route show ist
 * read-only und trägt daher das begründete NoCSRFRequired wie die Einstiegsseite.
 */
final class CaseApiController extends Controller {
    public function __construct(
        IRequest $request,
        private DpaCaseStoreService $store,
        private \OCA\FlzDpa\Service\DpaCaseLogService $logService,
        private LoggerInterface $logger,
        private ?IL10N $l10n = null,
    ) { parent::__construct(Application::APP_ID, $request); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    #[NoAdminRequired]
    public function create(mixed $employeeUid = null, mixed $employeeGroup = null, mixed $ebUid = null, mixed $reportedAt = null, mixed $dMarked = null, mixed $complaintAbout = null, mixed $problemKind = null, mixed $keywords = null, mixed $recordedBy = null, mixed $employeeGroups = null, mixed $continuationOf = null): JSONResponse {
        if (!is_string($employeeUid) || $employeeUid === '') {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die betroffene Person muss als Kennung übergeben werden.');
        }
        $groups = null;
        if ($employeeGroups !== null) {
            if (!is_array($employeeGroups) || array_is_list($employeeGroups) === false || $employeeGroups === []
                || array_filter($employeeGroups, static fn ($v) => !is_string($v) || trim($v) === '') !== []) {
                return $this->error(Http::STATUS_BAD_REQUEST, 'Die AS-Teams müssen als nicht-leere Liste von Texten übergeben werden.');
            }
            $groups = array_values(array_unique(array_map(static fn (string $v): string => trim($v), $employeeGroups)));
        }
        if ($groups === null) {
            if (!is_string($employeeGroup) || trim($employeeGroup) === '') {
                return $this->error(Http::STATUS_BAD_REQUEST, 'Die Assistenzgruppe muss als Kennung übergeben werden.');
            }
            $groups = [trim($employeeGroup)];
        }
        if (!is_string($ebUid) || trim($ebUid) === '') {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die zuständige Einsatzbegleitung muss als Kennung übergeben werden.');
        }
        $reported = null;
        if ($reportedAt !== null && $reportedAt !== '') {
            if (!is_string($reportedAt)) {
                return $this->error(Http::STATUS_BAD_REQUEST, 'Der Beschwerdezeitpunkt muss als ISO-8601-String übergeben werden.');
            }
            try {
                $reported = new DateTimeImmutable($reportedAt);
            } catch (Throwable) {
                return $this->error(Http::STATUS_BAD_REQUEST, 'Der Beschwerdezeitpunkt ist kein gültiger ISO-8601-Wert.');
            }
        }
        if ($dMarked !== null && !is_bool($dMarked)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Das D-Merkmal muss als Boolean übergeben werden.');
        }
        if ($complaintAbout !== null && (!is_array($complaintAbout) || array_is_list($complaintAbout) === false || array_filter($complaintAbout, static fn ($v) => !is_string($v)) !== [])) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die Beschwerde-über-Kategorien müssen als Liste von Texten übergeben werden.');
        }
        if ($problemKind !== null && !is_string($problemKind)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die Problemart muss als Text übergeben werden.');
        }
        foreach (['keywords' => $keywords, 'recordedBy' => $recordedBy] as $name => $value) {
            if ($value !== null && !is_string($value)) {
                return $this->error(Http::STATUS_BAD_REQUEST, 'Das Feld ' . $name . ' muss als Text übergeben werden.');
            }
        }
        $intake = [
            'complaint_about' => $complaintAbout ?? [],
            'problem_kind' => $problemKind,
            'keywords' => $keywords,
            'recorded_by' => $recordedBy,
        ];
        if ($continuationOf !== null && (!is_int($continuationOf) || $continuationOf < 1)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die Weiterführung muss als positive Fallkennung (Ganzzahl) übergeben werden.');
        }
        return $this->respond(fn () => $this->summary($this->store->openCase($employeeUid, $groups, trim($ebUid), $reported, $dMarked ?? false, $intake, $continuationOf)), Http::STATUS_CREATED);
    }

    #[NoAdminRequired, NoCSRFRequired] // read-only; keine Zustandsänderung
    public function show(int $id): JSONResponse {
        return $this->respond(fn () => $this->store->view($id));
    }

    #[NoAdminRequired, NoCSRFRequired] // read-only; keine Zustandsänderung
    public function log(int $id): JSONResponse {
        return $this->respond(fn () => ['entries' => $this->logService->listForCase($id)]);
    }

    #[NoAdminRequired]
    public function addLog(int $id, mixed $kind = null, mixed $occurredAt = null, mixed $result = null, mixed $note = null): JSONResponse {
        if (!is_string($kind) || $kind === '') {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die Eintragsart muss als Text übergeben werden.');
        }
        foreach (['occurredAt' => $occurredAt, 'result' => $result, 'note' => $note] as $name => $value) {
            if ($value !== null && !is_string($value)) {
                return $this->error(Http::STATUS_BAD_REQUEST, 'Das Feld ' . $name . ' muss als Text übergeben werden.');
            }
        }
        return $this->respond(fn () => ['entry' => $this->logService->addEntry($id, $kind, $occurredAt, $result, $note)], Http::STATUS_CREATED);
    }

    #[NoAdminRequired, NoCSRFRequired] // read-only; keine Zustandsänderung
    public function list(mixed $limit = null, mixed $offset = null): JSONResponse {
        $limit = is_int($limit) && $limit > 0 ? min($limit, 200) : 50;
        $offset = is_int($offset) && $offset > 0 ? $offset : 0;
        return $this->respond(fn () => $this->store->listPage($limit, $offset));
    }

    #[NoAdminRequired, NoCSRFRequired] // read-only; keine Zustandsänderung
    public function userSearch(string $query = '', string $onlyEb = '0'): JSONResponse {
        return $this->respond(fn () => ['users' => $this->store->searchUsers($query, $onlyEb === '1')]);
    }

    #[NoAdminRequired]
    public function brHours(int $id, mixed $revision = null, mixed $month = null, mixed $hundredths = null, mixed $determinedAt = null): JSONResponse {
        $hours = $this->hours($revision, $month, $hundredths, $determinedAt);
        if ($hours instanceof JSONResponse) return $hours;
        return $this->respond(fn () => $this->summary($this->store->recordBrHours($id, $hours[0], $hours[1], $hours[2], $hours[3])));
    }

    #[NoAdminRequired]
    public function gfHours(int $id, mixed $revision = null, mixed $month = null, mixed $hundredths = null, mixed $determinedAt = null): JSONResponse {
        $hours = $this->hours($revision, $month, $hundredths, $determinedAt);
        if ($hours instanceof JSONResponse) return $hours;
        return $this->respond(fn () => $this->summary($this->store->recordGfHours($id, $hours[0], $hours[1], $hours[2], $hours[3])));
    }

    #[NoAdminRequired]
    public function addContribution(int $id, mixed $revision = null, mixed $field = null, mixed $text = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        $caseField = $this->field($field);
        if ($caseField instanceof JSONResponse) return $caseField;
        if (!is_string($text) || $text === '') {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Ein Beitrag benötigt einen nicht leeren Text.');
        }
        return $this->respond(fn () => $this->summary($this->store->addContribution($id, $input, $caseField, $text)));
    }

    #[NoAdminRequired]
    public function reviseContribution(int $id, int $contributionId, mixed $revision = null, mixed $text = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if (!is_string($text) || $text === '') {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Ein Beitrag benötigt einen nicht leeren Text.');
        }
        return $this->respond(fn () => $this->summary($this->store->reviseContribution($id, $input, $contributionId, $text)));
    }

    #[NoAdminRequired]
    public function setDocumentation(int $id, mixed $revision = null, mixed $required = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if (!is_bool($required)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Das Dokumentationsmerkmal muss als Boolean übergeben werden.');
        }
        return $this->respond(fn () => $this->summary($this->store->setDocumentationRequired($id, $input, $required)));
    }

    #[NoAdminRequired]
    public function release(int $id, mixed $revision = null, mixed $field = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        $caseField = $this->field($field);
        if ($caseField instanceof JSONResponse) return $caseField;
        return $this->respond(fn () => $this->summary($this->store->releaseField($id, $input, $caseField)));
    }

    #[NoAdminRequired]
    public function revoke(int $id, mixed $revision = null, mixed $field = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        $caseField = $this->field($field);
        if ($caseField instanceof JSONResponse) return $caseField;
        return $this->respond(fn () => $this->summary($this->store->revokeField($id, $input, $caseField)));
    }

    #[NoAdminRequired]
    public function confirmClosure(int $id, mixed $revision = null, mixed $reason = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if (!is_string($reason) || $reason === '') {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Ein Abschlussgrund muss übergeben werden.');
        }
        return $this->respond(fn () => $this->summary($this->store->confirmClosure($id, $input, $reason)));
    }

    #[NoAdminRequired]
    public function confirmReopening(int $id, mixed $revision = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        return $this->respond(fn () => $this->summary($this->store->confirmReopening($id, $input)));
    }

    #[NoAdminRequired]
    public function withdrawConfirmation(int $id, mixed $revision = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        return $this->respond(fn () => $this->summary($this->store->withdrawConfirmation($id, $input)));
    }

    #[NoAdminRequired]
    public function setStatus(int $id, mixed $revision = null, mixed $status = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if (!is_string($status) || $status === '') {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Der Status muss als Text übergeben werden.');
        }
        return $this->respond(fn () => $this->summary($this->store->setCaseStatus($id, $input, $status)));
    }

    #[NoAdminRequired]
    public function setDMark(int $id, mixed $revision = null, mixed $marked = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if (!is_bool($marked)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Das D-Merkmal muss als Boolean übergeben werden.');
        }
        return $this->respond(fn () => $this->summary($this->store->setDMarked($id, $input, $marked)));
    }

    #[NoAdminRequired]
    public function setSecurity(int $id, mixed $revision = null, mixed $type = null, mixed $hoursHundredths = null, mixed $grossCents = null, mixed $capacityHundredths = null, mixed $vacationDayHundredths = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if ($type === null) {
            // Absicherung entfernen
            return $this->respond(fn () => $this->summary($this->store->setSecurity($id, $input, null)));
        }
        if (!is_string($type) || !in_array($type, ['hours', 'gross'], true)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die Absicherung muss als Stunden- (hours) oder Bruttolohn-Absicherung (gross) übergeben werden.');
        }
        foreach (['hoursHundredths' => $hoursHundredths, 'grossCents' => $grossCents, 'capacityHundredths' => $capacityHundredths, 'vacationDayHundredths' => $vacationDayHundredths] as $name => $value) {
            if ($value !== null && !is_int($value)) {
                return $this->error(Http::STATUS_BAD_REQUEST, 'Absicherungswerte müssen als Ganzzahlen (Hundertstel bzw. Cent) übergeben werden: ' . $name);
            }
        }
        $security = [
            'type' => $type,
            'hours_hundredths' => $hoursHundredths,
            'gross_cents' => $grossCents,
            'capacity_hundredths' => $capacityHundredths,
            'vacation_day_hundredths' => $vacationDayHundredths,
        ];
        return $this->respond(fn () => $this->summary($this->store->setSecurity($id, $input, $security)));
    }

    #[NoAdminRequired]
    public function addExtension(int $id, mixed $revision = null, mixed $note = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if (!is_string($note)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die Notiz zur Verlängerung muss als Text übergeben werden.');
        }
        return $this->respond(function () use ($id, $input, $note) {
            $stored = $this->store->addExtension($id, $input, $note);
            $extensions = $stored->case->snapshot()['extensions'] ?? [];
            return [
                'id' => $stored->id,
                'revision' => $stored->revision,
                'status' => $stored->status,
                'extension' => end($extensions) ?: null,
            ];
        }, Http::STATUS_CREATED);
    }

    #[NoAdminRequired]
    public function pause(int $id, mixed $revision = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        return $this->respond(fn () => $this->summary($this->store->pauseCase($id, $input)));
    }

    #[NoAdminRequired]
    public function resume(int $id, mixed $revision = null): JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        return $this->respond(fn () => $this->summary($this->store->resumeCase($id, $input)));
    }

    /** @return array{0:int,1:string,2:int,3:?string}|JSONResponse */
    private function hours(mixed $revision, mixed $month, mixed $hundredths, mixed $determinedAt = null): array|JSONResponse {
        $input = $this->revision($revision);
        if ($input instanceof JSONResponse) return $input;
        if (!is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Der Monat muss als YYYY-MM übergeben werden.');
        }
        if (!is_int($hundredths)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Stunden müssen als ganzzahlige Hundertstel übergeben werden.');
        }
        if ($determinedAt !== null && (!is_string($determinedAt) || DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $determinedAt) === false && DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $determinedAt) === false)) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Der Ermittlungszeitpunkt muss als ISO-8601-Datum übergeben werden.');
        }
        return [$input, $month, $hundredths, $determinedAt === null ? null : (string)$determinedAt];
    }

    private function revision(mixed $revision): int|JSONResponse {
        if (!is_int($revision) || $revision < 1) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Die erwartete Revision muss als positive Ganzahl übergeben werden.');
        }
        return $revision;
    }

    private function field(mixed $field): CaseField|JSONResponse {
        if (!is_string($field) || ($caseField = CaseField::tryFrom($field)) === null) {
            return $this->error(Http::STATUS_BAD_REQUEST, 'Unbekanntes Fallfeld.');
        }
        return $caseField;
    }

    /** @return array{id:int,revision:int,status:string} */
    private function summary(StoredCase $stored): array {
        return ['id' => $stored->id, 'revision' => $stored->revision, 'status' => $stored->status];
    }

    private function respond(callable $operation, int $successStatus = Http::STATUS_OK): JSONResponse {
        try {
            return new JSONResponse($operation(), $successStatus);
        } catch (CaseNotFoundException) {
            return $this->error(Http::STATUS_NOT_FOUND, 'Der angeforderte Fall ist nicht vorhanden.');
        } catch (CaseConflictException) {
            return $this->error(Http::STATUS_CONFLICT, 'Die übergebene Revision ist nicht der aktuelle Fallstand.');
        } catch (InvalidArgumentException $error) {
            return $this->error(Http::STATUS_BAD_REQUEST, $error->getMessage());
        } catch (DomainException $error) {
            return $this->error(Http::STATUS_FORBIDDEN, $error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('DPA-Fall-API fehlgeschlagen.', ['exception' => $error]);
            return $this->error(Http::STATUS_INTERNAL_SERVER_ERROR, 'Die Anfrage konnte nicht verarbeitet werden.');
        }
    }

    private function error(int $status, string $message): JSONResponse {
        return new JSONResponse(['error' => $this->t($message)], $status);
    }
}

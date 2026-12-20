---
name: work-in-nextcloud-app
description: Work safely in one existing, separately versioned Nextcloud app repository. Use when inspecting or changing an existing app from its own repository root; do not use for Parent-only work, new-app creation, release delivery, or an unauthorized cross-app change.
---

# Work safely in one existing Nextcloud app

This skill is intentionally self-contained. A direct start in an app repository must not depend on a Parent `AGENTS.md`, Parent skill, global skill, symlink, or user-level Codex configuration.

## Start and repository boundary

1. Work from the app repository root. Read its complete local `AGENTS.md` and every locally referenced skill before acting.
2. Run `git status --short` before changes. Preserve unrelated and pre-existing work; never stage, commit, discard, or rewrite another person's changes.
3. Change only the explicitly commissioned repository and scope. Parent files and sibling repositories are out of scope unless the request names the cross-repository change explicitly.
4. Keep changes small, testable, and reversible. For a larger refactoring, new data model, or new service, propose a dedicated branch before commit work unless the request already defines the branch strategy.

## Stop gates

If the concrete request does not already and explicitly include the affected risk area, stop before implementation, name the risk, affected files, tests, and rollback, and obtain approval for:

- database schemas, migrations, or existing production data;
- permissions, group logic, roles, CSRF, authentication, or access protection;
- public flz_shared/PublicApi-V1 contracts or changes spanning more than one repository;
- file storage, **file paths**, uploads, downloads, or document generation;
- deletion, renaming, or movement of larger code areas;
- DDEV, Docker, Nextcloud, or `occ` configuration;
- broad refactoring undertaken to repair red tests.

The rollback path being unclear is a separate stop reason. Without approval, only read-only analysis and a minimal change plan are allowed for these areas.

Also stop before a structural change when competing sources exist and their future authority is unclear, no safe migration or roll-forward path is evident, existing data would be destructively or irreversibly endangered, or missing diagnostics make a critical protection boundary impossible to implement or verify safely. Report the concrete locations, conflict, options, effects, recommendation, and required decision rather than asking an unanalysed question.

Stop immediately if production systems, Git history rewriting, new production dependencies, changes outside the commissioned repositories, or loss of a binding domain rule would be required. Unexpectedly required external services also trigger a stop. An explicitly commissioned access to a named staging or hosting system is not unexpected, but remains limited to the approved system, operation, and credentials scope.

## Architecture, rights, and data safety

- Keep controllers thin and separate domain logic, data access, rendering, document generation, and file storage. Use repositories, mappers, stores, or services for data access; keep JavaScript API adapters, models/view-models, workflows, and rendering/event binding separated.
- Apply DRY and KISS together. Extract shared code or test helpers only after at least two repositories need the same contract, assertions, fakes, fixtures, or setup steps **semantically identically**, and the shared contract is testable.
- Before implementing any new feature, check the shared inventory first: the bundled `vendor/flz-shared` library and the `flz_shared` runtime/browser modules. Reuse an existing suitable element instead of rebuilding it; identical functionality is implemented once, identically and sparingly, in shared code and consumed by every app, never duplicated per app. Whether new code is added to shared is decided per the `classify-shared-code` skill (at least two apps with identical semantics and a cross-app testable contract). The same inventory check runs in `create-nextcloud-app` before a new app is scaffolded.
- For each relevant domain or technical fact, identify and reuse the existing canonical source. Derive or validate projections from it instead of independently maintaining roles, permissions, configuration, status, schema/version, navigation, repository lists, mappings, synchronized data, or shared constants twice. Deliberately independent local data stays local; code duplication alone does not justify an abstraction.
- Nextcloud-native group, user, session, AppConfig, share, file, capability, configuration, and request mechanisms must be used by default. A parallel custom mechanism is allowed only when the native option is demonstrably insufficient, the deviation is documented as a reasoned architecture decision, its effects on permissions, migration, maintenance, and interoperability have been checked, and the decision was approved before implementation. Without that documented, checked, and pre-approved architecture decision, stop before implementation.
- Enforce deny by default, least privilege, and server-side first. UI visibility and navigation never grant rights. Centralize permission decisions and scope repository/service results to the actor. Formulate permissions exclusively positively: every permission names a concrete ability ("see", "edit", "export"), never a lack or exception ("without this right only ..."); existing negative formulations are converted to positive ones on touch within the same change.
- Distinguish Nextcloud admin, app admin, group membership, ordinary users, read-only/edit roles, shares/capabilities, and background jobs. Validate and type requests, bind QueryBuilder values, escape output, protect writes with CSRF, and justify `NoCSRFRequired` explicitly.
- Temporary local permission simplifications are allowed only when named as pre-production constraints and when they do not obstruct a later granular rights architecture.
- Never construct SQL fragments from request data. Use synthetic, neutral, privacy-sparse data in tests, fixtures, screenshots, logs, examples, and documentation; do not reuse real employee, works-council, customer, mail, health, conflict, decision, or internal-document data.
- Normalize file paths and never compose them unchecked from input. Keep secrets and unnecessary personal data out of repositories, logs, documentation, and test fixtures.
- For every new or changed failure state, check how it is detected, reproduced, narrowed down, and verified after a fix. Reuse Nextcloud or project error handling and logging; prefer specific exceptions, stable domain error states or codes, and minimal structured context. Do not silently swallow exceptions or log passwords, tokens, secrets, full sensitive requests, or unnecessary personal data. Add no logging or telemetry architecture without concrete need.

Apply these decisions proportionately during relevant implementation: reuse the existing architecture and platform, avoid a parallel source or mechanism, account for persistent existing data, prove meaningful positive and negative boundaries, keep failures diagnosable, and choose the smallest clean solution. Do not turn this into ceremony for a trivial change, speculative infrastructure, or adjacent refactoring.

## UI and accessibility contract

- Use real German umlauts and `ß` in user-visible text; do not change technical IDs, URLs, or machine contracts for typography.
- Use semantic HTML, complete keyboard operation, visible focus, meaningful labels, understandable errors, responsive layouts, and no meaning conveyed only by color, hover, or pointer interaction. Avoid keyboard traps and unnecessary modal flows; use ARIA only where native semantics are insufficient.
- Personal settings in a navigable domain app belong in their own semantic `Einstellungen` tab. App administration belongs in that app's admin section; cross-app organization settings belong in the responsible suite admin section. Small contextual options may remain near their subject, but must not replace required settings or admin surfaces.
- A tab UI uses consistent `role="tablist"`, `role="tab"`, and `role="tabpanel"`, correct `aria-controls`/`aria-labelledby`, maintained `aria-selected`, keyboard activation, and visible focus. Endpoint authorization remains server-side regardless of tab visibility. New or materially changed tabs need a tab/accessibility smoke.
- The direct app root is the vertical scroll container with `height: 100%`, `min-height: 0`, `overflow-y: auto`, `box-sizing: border-box`, and an opaque Nextcloud-compatible background. Wide tables scroll horizontally only inside an inner wrapper. Flex/grid children receive required `min-height: 0` or `min-width: 0`; app layouts do not impose an unjustified global `max-width`.
- Do not override `body` or global Nextcloud core selectors. New apps and material UI/layout changes need suitable keyboard, focus, accessibility, tab, responsive, and scroll smokes; report anything not visually or interactively checked as not fully verified.
- Template partials are mandatory (decided 2026-12-19): render surfaces via semantically named partials under `templates/partials/<area>/<name>.php` — area e.g. `frontend`, `backend` (server-side preparation before rendering), `shared`; functional suffixes `*-overlay`, `*-form`, `*-panel`, `*-list`, `*-table`. Monolithic multi-section `templates/index.php` files are not permitted; existing ones have been split retroactively. Pass data into partials only through template variables (`$_['...']`) and include them via `require __DIR__ . '/partials/...'`; a template with a single section may remain one file.

### Operational stability: "What works may stay" (Bedienungsbeständigkeit)

Binding development principle since 2026-12-04: proven operation is a quality feature, not an absolute guarantee of immutability. A new version does not have to look different; users should be able to complete their familiar tasks after an update without retraining. This is a new development rule, not a retroactively evidenced property of already released versions.

- Preserve proven navigation, position and order of frequently used controls, labels, icons, semantic colors, default values and interactions, including keyboard operation, focus order, error messages, responsive layout and existing roles.
- New features must not unnecessarily change existing workflows or learned usage patterns and show only what the task and role require. Server-side permission checks remain binding regardless of the UI.
- Reuse existing suitable UI components and platform-conformant patterns. Shared components (flz_shared) enable consistent operation; changes to them must not silently propagate to several apps. No redesign merely for uniformity, a design trend, or a version change; refactoring, maintenance, and technical modernization should avoid changes to the visible operation. No new AI feature or configuration option as an end in itself.
- Visible changes are allowed with a concrete benefit for usability, accessibility, domain correctness, security, privacy, or required platform compatibility; choose the smallest effective change, mark adopted platform changes as such, and never let UI approvals delay urgent security fixes — document unavoidable deviations promptly.
- Before a substantial planned change to the learned workflow, present the current and planned flow, affected roles, the concrete reason, alternatives, consequences, and any transition/migration, and obtain Simon's explicit approval before the change is regularly implemented or published. Never infer approval from earlier releases; announce unavoidable changes understandably before regular publication.

Release gate "Bedienungsregression" (complements, never replaces, existing release gates): every release requires a traceable impact analysis — reference state (release/tag/commit and platform version; if no released state exists, a clearly marked development reference state that must not be presented as released), affected roles and core flows. Check existing tasks by stable semantic markers: required actions findable, labels and order comprehensible, navigation and core flows preserved, permission boundaries correct; for relevant changes also keyboard/focus, responsive view, error situations, and domain default values. Extend existing interaction/E2E, component, integration, and accessibility tests where useful; visual baselines only with synthetic test data and after conscious review, never automatically to suppress a failure. Document each affected flow as bestanden / fehlgeschlagen / nicht geprüft / nicht betroffen (with reason) — existing project-specific status terms take precedence. Unjustified operational regressions or missing mandatory evidence block the regular release; old passing tests are no evidence for new versions when their test basis is affected. The per-release record lives in the app's `docs/manual-acceptance.md` (section "Bedienungsregression"); for allowed changes, update manual, relevant screenshots, and release notes per version (what was before, what is different now, why, what to do).

## Test-first and coverage

- Use the locally available sibling skill `test-driven-change` for every new feature, bug fix, domain rule, permission change, API behavior, data change, or contract change. It is the sole detailed Red–Green–Refactor workflow; this section adds only Nextcloud-app test selection and coverage requirements.
- API changes cover success, validation failure, and typical Allow/Deny cases. For every affected domain or security boundary, test a meaningful denied, invalid, manipulated, foreign-object, or failure path and the absence of forbidden side effects; do not invent a negative test where no meaningful negative state exists. If a relevant path cannot be automated, name the gap and the suitable integration or manual check. Cross-app contracts have provider and consumer contract tests. Use integration/DDEV tests for migrations and repository behavior when unit tests cannot represent the real contract.
- Develop executable UI logic test-first; additionally cover layout, accessibility, and Nextcloud integration with suitable smoke or browser checks.
- Treat a time-boxed exploratory spike or hard-to-isolate Nextcloud integration as an explicitly justified deviation. Discard spike code or characterize it before adoption; choose the truthful broader integration level when isolation would hide the real contract.
- Use the local fast entries named by `AGENTS.md`, normally `php tests/run.php` and `node tests/run-js.mjs`; dependency-light PHP smokes run in isolated processes. Run flz_shared and every affected consumer contract/smoke suite after a shared contract change.
- PHP classes must not remain coupled through distributed relative `require` or `require_once` chains. Production classes under `lib/` use Nextcloud's PSR-4 app autoloader; a bundled category-A dependency uses exactly one reproducibly generated, app-local, namespace-isolated Composer autoloader. Never use a shared workspace autoloader, shared cross-app `vendor/`, or neighboring production repository path as a delivery mechanism. Category-B services remain separate runtime apps and are consumed only through their public activation- and version-aware contracts.
- Every app uses one central app-local test bootstrap/autoloader for dependency-light PHP tests. It may resolve a test-only shared helper through exactly one central transition point until a versioned development dependency exists, but individual tests must not retain direct relative shared-class paths after migration. Nextcloud integration tests may load the documented Nextcloud test bootstrap; template partials, explicit process/test entrypoints, and the one-time bootstrap of a bundled Composer autoloader remain justified includes rather than class-load chains.
- When a writing task first touches executable PHP or PHP tests in an app that has not yet migrated, include that app's complete autoload migration as a separate preparatory step in the same app scope. An app is complete only when distributed manual class requires and production fallback requires are gone, allowed includes are limited and reviewable, relevant app and provider/consumer PHP tests are green, and release checks contain neither development dependencies nor foreign repository paths. Documentation-only, formatting-only, and JavaScript-only work does not trigger an artificial PHP migration.
- Known overall and app coverage must not decline unnoticed. Aim for at least 85 percent line coverage for new or materially changed executable code, report PHP and JavaScript separately, and fully cover security invariants regardless of percentages. Coverage is a warning and delivery indicator, not a substitute for meaningful assertions.
- Do not prepare a commit or release with red relevant fast tests, contract tests, security checks, coverage gates, or delivery gates.

## Persistent state and migrations

Apply the development-phase decision projected into the local `AGENTS.md`
before selecting preservation work. Upgrade, backfill and immutable historical
migration requirements below apply only to a concretely justified state that
must be preserved. For an approved development reset, verify the canonical
target schema, necessary test-data recovery, fresh installation/reinstall,
integrity and application behavior instead. Platform compatibility and domain
state invariants still apply.

- Before implementing a feature that changes persistent domain objects, determine the complete state model: allowed and forbidden starting states, preconditions, target state, side effects, error states, retry or repetition behavior, and relevant concurrency conflicts.
- Do not expose unrestricted generic setters for status changes governed by domain transition rules. Encapsulate allowed transitions in the domain model or one clearly responsible application service and cover positive, negative, and failure cases.
- Before a database change that can encounter existing data, document the old and new schema, transformation rules, known existing-data variants including `NULL`, special, and partially migrated states, integrity conditions, schema/code compatibility, transaction boundary, resumability, repeatability, backfill strategy, and roll-forward and rollback limits.
- For a non-trivial structural change, prefer and verify an additive Expand, controlled Migrate/Backfill, then Contract sequence, retaining temporary compatibility where needed and removing the old structure only after code and data are verified. Do not force this sequence onto a trivial additive migration.
- Such a database change requires at least a fresh-install test, an upgrade test from the relevant previous version with synthetic existing data, domain data- and relationship-integrity checks, handling of invalid or contradictory legacy data, and an application test on the migrated schema.
- Never modify a migration for a productive or otherwise concretely preserved state after the fact. Correct it with a new migration. Purely internal development revisions follow the phase decision in local `AGENTS.md`.

## DDEV, Nextcloud, and hosting safety

- Prefer local PHP/Node checks and batch DDEV checks. Control the shared DDEV project only from its documented `nextcloud-dev` root when that separate Parent workspace is actually available.
- DDEV paths, DDEV users, container paths, PHP binaries, database credentials, and other local assumptions must never be transferred to a production or hosting environment. Determine production paths, users, `apps_paths`, the PHP binary, and the CLI memory limit separately in the target environment. A switch between DDEV and production is an environment boundary and must be named explicitly. If the target environment is unclear, stop before proceeding.
- Treat Docker/stream-FD errors in a normal sandbox as environment limitations, not automatically as app defects. Read-only diagnostics may be retried with narrowly scoped escalation. State-changing DDEV, Docker, Nextcloud, `occ`, migration, installation, or cleanup commands require the concrete request or explicit approval.
- Nextcloud 34 has no local `occ migrations:migrate` command. App migrations run through `occ app:enable <app-id>` or `occ upgrade` when `needsDbUpgrade: true` is reported.
- On hosting panels, derive the real Nextcloud root, domain user, static-webserver context, CLI-PHP binary, and required CLI memory limit from actual configuration. Do not assume `/var/www/nextcloud`, `www-data`, system `php`, or a default memory limit.
- Verify the real `apps_paths`: Nextcloud core paths stay read-only and the intended `custom_apps` path is writable by the required runtime/CLI context. Preserve configured paths and use the smallest ownership/group/mode correction; never use blanket `chmod 777`.
- Verify separately that the PHP-FPM/domain user can write only where required and that the static-webserver context can read assets and traverse the necessary directories. Diagnose an HTTPS asset `403` against the real path, ownership, group, traversal, and server context rather than broadening permissions blindly.
- An installation is delivered only after status and migration checks, at least one CSS and one JavaScript asset in the static-webserver context and over HTTPS with the correct content type, and the visible UI. An `occ` success alone is insufficient.

## Git and completion report

- When Simon asks for the next open steps, priorities, remaining work, or a similar outlook, include every applicable pending migration and unresolved decision from accepted ADRs and documented rollout plans. Report its current status, trigger, and required approval gate, and distinguish work executable now from work triggered by a later app change and work that is currently undecidable. Mentioning an item does not expand the current write scope or authorize a gated change.
- Do not commit, push, release, deploy, or use `git add .` without Simon's explicit authorization. Stage individual files only when staging was requested.
- Before a commit, show `git status --short`, `git diff --stat`, and `git diff --name-only`. Never use `git reset --hard`, `git clean`, force-push, history rewrite, or versioned backup copies.
- Run relevant local tests, `git diff --check`, and the repository's own structure/fast check. For an explicitly authorized cross-app contract change, validate every provider and consumer repository from its own root and use the Parent workspace check only as an additional coordinator.
- Finish with the repository root, loaded local instruction chain, locally resolved skills, checks with results, skipped checks with reasons, remaining risks, and the final `git status --short`, diff statistics, and complete changed-file list. Where actually relevant, fold canonical-source decisions or conflicts, existing-data/migration evidence, tested negative boundaries, diagnosability of changed failure states, and additional learning candidates into that report without adding empty checklist noise.

## Learning candidates

Do not turn observations automatically into rules. A candidate must be reproducible or evidenced, reusable in future work, and assigned to the correct level. One-off state, guesses, temporary workarounds, task-specific to-dos, sensitive content, and details better enforced by tests, scripts, code comments, or ordinary documentation are not durable rules.

Classify a valid observation as a local app rule, executable test/script/check, or cross-app candidate. Keep it explicitly unconfirmed until Simon approves it. A cross-app candidate may be proposed to the Parent, but a direct app run must not edit or depend on Parent files merely to record it.

If an out-of-scope duplicate source is discovered, do not widen the implementation scope. Report its concrete benefit and correct target and evaluate it as a learning candidate only when the observation is evidenced and reusable.

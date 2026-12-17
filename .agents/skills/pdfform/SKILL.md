---
name: pdfform
description: Working conventions for pdfform, the Dolibarr module that
  fills PDF AcroForm templates with company and thirdparty data.
  Load before any work on this repository: specification location,
  action log, TODO.md and PLAN.md discipline, git through the hosting
  API connector, issues/work items, and sub-agent usage.
---

# Working conventions for pdfform

Load and follow this file before touching anything in this repository.

## Locations

- Specification (single source of truth): docs/SPECIFICATION.md.
  Never build a feature that is not in it; when the scope changes,
  update it in the same commit as the code, with the FR number in
  the commit message.
- Plan and phasing: PLAN.md, with a short "Done" paragraph appended
  under each item as it is delivered.
- Steps in progress only: TODO.md. Update after each completed step,
  not at the end of the session; purge once done: completed work
  lives in the git history and in the action log. Anything not yet
  actionable goes to the issue tracker, not TODO.
- File manifest: MANIFEST.md at the root, a Markdown table with one
  row per file (backticked path, short description), updated in the
  same commit as any file addition, deletion or move, and excluded
  from mdformat (the harness parses the rows).
- Local tooling: tools/pdfform_check/harness.py (structural harness,
  required; its manifest coverage check enforces MANIFEST.md) and
  build.sh (the local mirror of the CI lint job). The harness runs
  as `python3 tools/pdfform_check/harness.py --selftest` then
  `python3 tools/pdfform_check/harness.py`.
- CI: .github/workflows/lint.yml (php -l + pre-commit + harness),
  analyse.yml (phpstan then phan, self-committing baselines),
  test.yml (Dolibarr 24.0.4 demo instance, page smoke), ai-analysis.yml
  (tracker followup). Analyser configs: phpstan.neon.dist,
  phpstan-baseline.neon, .phan/config.php, .phan/baseline.txt.

## Pinned references

- Analysis against the Dolibarr 24.0 branch; test instance at the
  exact release 24.0.4 built from the demo dump (retagged with
  install/step5.php by .ci/scripts/setup-test-instance.sh).
- PHP 8.3 in the CI jobs; the module floor is PHP 7.4
  (docs/SPECIFICATION.md, NFR-10).
- One test file per process (test.yml): a fatal in one file takes that
  file down, not the suite.

## Commit discipline

- Factual commit messages. Work happens outside a developer clone:
  record it through the GitHub hosting API connector
  (github_app.push_files, one commit per change set), and verify the
  pushed content byte for byte after every push: the blob SHA the
  host reports must equal the locally computed git blob hash
  ({ printf 'blob %s\0' "$(wc -c < file)"; cat file; } | sha1sum);
  on a mismatch, redo the push through the base64 route, never
  "fix" the local file to match the corruption.
- Never leave completed work uncommitted "because it is only
  documentation": specification, plan, TODO and code all land in
  commits.
- Build and push in the same turn: never end a turn with a built
  deliverable left unpushed, never push a change that leaves the
  built artifacts stale.

## Repo hygiene (.gitignore)

- Any file downloaded or generated for testing or CI is added to
  .gitignore: the Dolibarr sources and archive (dolibarr/,
  dolibarr.tar.gz), downloaded tool phars (*.phar), editor swap
  files (*.swp), server logs (*.log). The check: git status stays
  clean after a full local test run; an untracked residue means the
  .gitignore entry is missing.

## Action log

- One entry per session (date, actor, goal, actions, files and
  objects touched, decisions, open questions, next step) on the
  Action-Log page of the maintainer's private wiki, outside this
  repository. Append only: never rewrite or delete a past entry.
  Update the page at the end of each session, and when a session
  spans phases, after each phase.

## Issues / work items

- Any problem or task not tracked in TODO.md or PLAN.md becomes a
  GitHub issue with a short factual title and labels (bug, feature,
  spec, infra, security, question). When picked up, mirror it in
  TODO.md and reference the issue number in commits. A security
  finding is an issue with the security label, never a code comment
  that silently documents a weakness.

## Sub-agents

- Bounded written objectives (files, sections, checks); each
  sub-agent follows these same conventions and the main agent
  consolidates, commits and writes the action log entry; the action
  log states which sub-agent produced what.

## Development constraints (quick reference)

- No Dolibarr core file modification: hooks, triggers and module
  pages only; a needed core change goes upstream instead.
- Every web entry page includes core/bootstrap.php through a
  __DIR__-relative path; no page resolves main.inc.php itself
  (test/phpunit/BootstrapIncludeTest.php enforces it).
- Every UI string lives in the lang files (langs/fr_FR first,
  then en_US); never hardcoded.
- Token on every POST (hidden input newToken()); sensitive GET
  actions carry urlencode(newToken()).
- sql/ statements stay idempotent: the activation replays them on
  every off/on cycle.
- The analysers never execute the Dolibarr entry script: runtime
  symbols go into .ci/dolibarr-runtime.php (copied signatures), not
  into silenced analyser rules.
- Uploads: PDF magic header + size cap + documents-tree storage
  (docs/SPECIFICATION.md, NFR-1).
- MANIFEST.md: one row per file, same commit as any tree change;
  the harness coverage check fails the lint job on drift.

## Definition of done

- Every rule above holds for this change: SPECIFICATION, PLAN and
  TODO exist and are committed; the pipeline is green end to end
  (lint, pre-commit, analysis, tests) on every run; the work is
  committed and pushed, TODO purged, the action log entry appended;
  the file manifest matches the tree (every added, deleted or moved
  file has its MANIFEST.md edit in the same commit, and the scripted
  coverage check passes); and follow-up work is in TODO.md, in
  PLAN.md, or filed as an issue.
- Four verification passes ran with the task, each leaving evidence
  that is a fix or a tracked issue; "it works" alone is never
  enough:
  - Tests: the new or changed behavior is covered by a test that
    fails without it ("it is not tested"), the full local test run
    passes, and the CI tests are green.
  - Failure analysis: the ways the change can go wrong are
    enumerated and examined (edge cases and invalid or hostile
    input, error and partial-failure paths, repeated or concurrent
    execution, a missing or slow dependency, the setup's own
    documented pitfalls), and each identified failure mode is fixed
    or tracked as an issue naming the failure it covers ("it does
    not fail safely").
  - Page smoke: absolutely every page the module has an impact on,
    admin pages included; a page the module adds or changes is
    smoke-tested itself, and for an impact through a hook two pages
    are enough (one where the hook is not active, one where it is
    active and executes functionally); each check requires status
    200 and no (Fatal|Parse|Uncaught) error in the body or the
    server log.
  - Security audit: what the delivered surface exposes, who may
    reach it, who must not (verified as a failing forbidden case),
    inputs validated, outputs escaped, data isolated ("it is not
    safe").

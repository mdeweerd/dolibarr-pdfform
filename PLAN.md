# Plan of dolibarr-pdfform

Phases group the FRs (docs/SPECIFICATION.md) by value and dependency.
When a phase item is delivered, a short "Done" paragraph is appended
under it: what exists now, what is deliberately left, in which commit.
The plan stays the map, the git history the road.

## Phase 0 - Environment and scaffolding

Repository bootstrap per the setup-new-project skill: specification,
plan, TODO, project skill, manifest, structural harness, module
skeleton with the centralized bootstrap pattern (core/bootstrap.php),
CI baseline.

- SPECIFICATION.md, PLAN.md, TODO.md, MANIFEST.md, project skill
  (.agents/skills/pdfform/SKILL.md), harness
  (tools/pdfform_check/harness.py, manifest coverage + structural
  checks), build.sh mirror.
- Module skeleton: descriptor (modPdfForm), sql/ (idempotent tables),
  langs (fr_FR first, en_US), module home (index.php), setup page
  (admin/setup.php), bootstrap include pattern on every entry page,
  BootstrapIncludeTest.
- CI: lint.yml (php -l + pre-commit + harness), analyse.yml (phpstan
  then phan, self-committing baselines), test.yml (Dolibarr 24.0.4
  demo instance, module deployed as a real copy, activation with
  rights grant, one process per test file, page smoke).
- Tracker: issue forms, PR template, AI analysis workflow (needs the
  MISTRAL_API_KEY repository secret, owner-set).

Acceptance line: the pipeline is green end to end on main (lint,
analysis with landed baselines, instance tests, page smoke); the
activation replay of the sql/ files is proven by the disable/enable
test of Phase 1 (the phase 0 instance check proves activation itself);
security pass: the phase 0 surface is two gated pages, nothing else
exposed, no upload path yet.

## Phase 1 - Templates: upload, fieldmap, FPDM fill (FR-1, FR-2, FR-3, FR-7, FR-8)

- Vendor FPDM (tmw/fpdm, MIT) with the checkbox/radio fixes of the
  closed Dolibarr PR #41258; a LICENSE file in the vendored directory
  names the MIT origin.
- Tag dictionary and reference test template (FR-8): a committed
  generator extracts every substitution tag of the pinned analysis
  ref from the Dolibarr sources, a second generator renders the
  all-tags AcroForm PDF; both artifacts are committed with their
  generators, and the parser/fill tests of Phase 2 run against the
  reference template.
- Upload page and field listing; mapping CRUD; generation for a
  thirdparty with FPDM; free-value prefill page; download and
  attachment to the thirdparty.
- Tests: upload validation (NFR-1 failing cases: non-PDF, oversized),
  entity isolation (NFR-2), activation replay disable/enable (FR-7).

Acceptance line: FR-1, FR-2, FR-3, FR-7 and FR-8 pass on the CI
instance; security pass over the upload path (magic, size, storage,
sanitized names, forbidden rightless access); page smoke covers the
new pages.

## Phase 2 - Built-in parser and AI proposal (FR-4, FR-5)

- Built-in pure-PHP AcroForm engine (field listing, value reading,
  fill through an incremental update): the second engine of the
  dual-engine decision, scope of v1 = classic xref tables, no
  object streams, no encryption, anything else is a reported
  limitation, never a silent failure.
- Disagreement detection between the two filled outputs, the
  on-page notification formatted as an LLM instruction, the full
  syslog entry (NFR-5), the PDFFORM_DUAL_ENGINE toggle.
- AI mapping proposal through modAi with manual mapping as full
  fallback (FR-5).

Acceptance line: FR-4 and FR-5 pass; a synthetic disagreement
(driven by a fixture) produces the notification and the syslog entry;
the AI-off case stays green.

## Phase 3 - Extraction (FR-6)

- AcroForm value extraction from an uploaded filled PDF (text PDFs),
  prefill of the free values; scanned PDFs through the modAi
  file-to-text conversion on explicit request.

Acceptance line: FR-6 passes; read failures are reported, never
silent.

## Phase 4 - Integration surface

- Thirdparty card button (hook addMoreActionsButtons or a tab) to
  generate from there; attachment flow polish; the hook context
  lands in module_parts['hooks'] with the code that uses it.

Acceptance line: page smoke covers the hooked pages (one page where
the hook is not active, one where it is); no core file touched.

## Later / on demand

- Objects beyond the company and thirdparty (invoice, order, ...).
- Matrix legs at the claimed floors (Dolibarr 24.0 floor leg, newest
  release leg, develop leg) once the module is installable outside
  CI (NFR-10).
- DoliStore packaging; upstream contribution of generic fixes.

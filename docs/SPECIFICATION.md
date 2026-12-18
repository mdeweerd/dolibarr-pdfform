# Specification of module pdfform (dolibarr-pdfform)

Single source of truth. Never build a feature that is not in this
file; when the scope changes, update this file in the same commit as
the code, with the FR number in the commit message.

## Purpose and context

Dolibarr generates documents (invoices, orders, ...) from its own
models, but it cannot fill an existing PDF AcroForm (a "fillable PDF":
DGA, Cerfa, insurance forms, DPAs, attestations). This module lets a
user upload such a PDF once, map its fields to Dolibarr data tags
(company, thirdparty) or to free values, then generate a filled copy
for any thirdparty, with the filled file attached to the thirdparty.

The module targets Dolibarr 24.x, is deployed in htdocs/custom/pdfform,
and uses no modified core file: pages, hooks and its own tables only.

Validated decisions (2026-12-17):

- Filling engines: BOTH FPDM (tmw/fpdm, MIT, vendored with the
  checkbox/radio fixes of the closed Dolibarr PR #41258) AND a
  built-in pure-PHP parser; the two results are compared on every fill.
- AI mapping proposals go through the Dolibarr AI module (modAi)
  already configured on the instance.
- Repository: GitHub mdeweerd/dolibarr-pdfform, public, GPL v3+.

## Roles

- Administrator: sets up the module (upload limit, dual-engine toggle),
  activates it, grants its rights.
- Template manager (right pdfform:write): uploads templates, maps
  fields, validates or adjusts AI mapping proposals.
- Reader (right pdfform:read): opens the module pages, generates a
  filled PDF for a thirdparty.

## Functional requirements

Each FR carries its acceptance criteria; the phases that deliver them
are in PLAN.md.

### FR-1 Template upload and field listing

The manager uploads an AcroForm PDF (multipart POST). The module lists
its form fields (name, type, page) and stores the file.

- Acceptance: a PDF without AcroForm fields is refused with a clear
  message; the file is stored under the module documents directory
  (NFR-1), never inside htdocs; a second upload of the same ref
  replaces the file and keeps the fieldmap of the fields that still
  exist.

### FR-2 Field mapping

For each listed field, the manager chooses: a Dolibarr substitution
tag of the committed tag dictionary (FR-8) or a free value. A field
whose name is exactly a known tag (leading and trailing underscores
included, for example a field named __THIRDPARTY_NAME__) is proposed
with that tag preselected; every other mapping is explicit. The
mapping is memorized per template in llx_pdfform_fieldmap and reused
on every generation.

- Acceptance: the mapping survives an off/on cycle of the module
  (data, not activation state); an unmapped field stays empty in the
  filled PDF, not filled with a placeholder.

### FR-3 Generation for a thirdparty

The user picks a template and a thirdparty. Tags resolve from the
company and thirdparty records; free values are prefilled into an
editable page before the fill; the filled PDF is proposed for download
and attached to the thirdparty's documents.

- Acceptance: the filled PDF opens in a viewer with the fields set;
  the attachment is visible on the thirdparty's Documents tab;
  entity isolation holds (a template of entity A is not usable from
  entity B).

### FR-4 Dual-engine fill and disagreement handling

Every fill runs through BOTH engines (FPDM and the built-in parser).
When the two outputs disagree on a field's written value, the fill
page shows a notification that names the field, the two values and the
engine, formatted as an instruction an LLM can act on to update the
built-in parser or to report the bug on the FPDM side; the full
context of the disagreement is written to syslog (dol_syslog) with
the module line prefix.

- Acceptance: a disagreement blocks the download only when the
  disagreement affects a mapped field with different values; the
  notification block is a single, copyable text block; the syslog
  entry carries the template ref, the field name, both engine values
  and the PHP/FPDM versions; the PDFFORM_DUAL_ENGINE constant turns
  the comparison off (single-engine fill, no notification).

### FR-5 AI mapping proposal

On the mapping page, the manager triggers a proposal: the field list
and the tag vocabulary are sent to the Dolibarr AI module
(Ai::generateContent), which answers a JSON mapping. The proposal is
displayed as a prefill; nothing is saved until the manager validates.

- Acceptance: with the AI module off or without a usable provider,
  the button answers "AI module not available" and manual mapping
  stays fully functional (no hard dependency); a proposal never
  writes to llx_pdfform_fieldmap by itself.

### FR-6 Value extraction from an existing PDF

The manager uploads a filled PDF and the module reads the values of
its AcroForm fields (text PDFs) to prefill the free values of the
current template's mapping. Scanned PDFs (no AcroForm, image-only)
go through the AI module's file-to-text conversion when the manager
asks for it.

- Acceptance: values extracted from a text PDF land in the free-value
  inputs, never directly in the database; a read failure is reported,
  never silently ignored.

### FR-7 Idempotent activation replay

The sql/ statements replay at every activation (off/on cycles are a
normal admin action) without error and without data loss.

- Acceptance: a disable/enable cycle on the CI instance leaves the
  templates and fieldmaps intact and replays cleanly (tested, not
  assumed).

### FR-8 Reference test template (all known tags)

The repository ships a tag dictionary and a generated AcroForm PDF
reference template. The dictionary carries every substitution tag
known to the pinned analysis ref (Dolibarr 24.0), extracted from
getCommonSubstitutionArray() in htdocs/core/lib/functions.lib.php and
the element-specific blocks of the same function, grouped by
category: general (user, mycompany, object, thirdparty, date,
system, objectamount) then member, ticket, recruitment, holiday,
project, contract, propal, intervention, shipping, reception,
attendee, agenda, invoice and the supplier families. The reference
PDF carries one text field per tag, named exactly like the tag, on a
page per category. Committed generators produce both artifacts
deterministically; they are regenerated and recommitted whenever the
dictionary changes.

- Acceptance: every dictionary tag appears exactly once as a field
  of the reference PDF, named exactly like the tag; the parser test
  proves the built-in parser reads every field back; the fill test
  proves that after a fill run every field carries the value the
  engine wrote, re-read from the produced file; the generators are
  byte-deterministic (two runs, identical output).

### FR-9 In-configuration documentation

The module configuration page (admin/setup.php) carries a
documentation tab that tells the user how to use the module without
guessing: how to upload a PDF template and its constraints (FR-1),
how to add or update the tag mapping of a template (FR-2), how to
generate a filled PDF for a thirdparty (FR-3), what the dual-engine
toggle does (FR-4), the AI mapping proposal and the value extraction
(FR-5, FR-6), the module rights, and where the files are stored.

- Acceptance: the tab is reachable from the module setup page and
  rendered in the user's language (fr_FR and en_US keys committed);
  the page smoke covers the setup page and the documentation tab.

## Data model

- llx_pdfform_template: rowid, entity, ref, label, filename, active,
  note, fk_user_author, datec, tms. The PDF file itself is stored in
  the module documents directory (DOL_DATA_ROOT/pdfform/templates),
  its name in the row.
- llx_pdfform_fieldmap: rowid, fk_template, fieldname, fieldtype,
  mapping_type ('tag'|'free'), tag, free_value, position, tms.

## Non-functional requirements

- NFR-1 Upload security: PDF only (magic header %PDF-), size capped by
  the PDFFORM_MAX_UPLOAD_SIZE constant, stored under the documents
  tree, never executed, original filename sanitized. Acceptance: a
  non-PDF upload and an oversized upload are both refused with a
  message, tested as failing cases.
- NFR-2 Permissions: module pages gate on the module rights
  (read/write), the setup page on $user->admin; template rows are
  filtered by entity. Acceptance: the page smoke asserts a forbidden
  case (a rightless user must be refused), never a 200-with-error.
- NFR-3 CSRF: every POST carries the token (hidden input newToken());
  sensitive GET actions carry the token in their URL.
- NFR-4 Output escaping: database values pass through
  dol_escape_htmltag exactly once; trans() output is not escaped a
  second time.
- NFR-5 Journaling: every engine disagreement writes a complete
  syslog entry (template, field, both values, versions).
- NFR-6 Manifest: MANIFEST.md is updated in the same commit as any
  file addition, deletion or move; the harness coverage check
  (tools/pdfform_check/harness.py) enforces it in the lint job.
- NFR-7 No core modification: hooks, triggers and module pages only;
  a core change goes upstream instead.
- NFR-8 Tracker: the repository is not a fork, so the AI analysis
  workflow (.github/workflows/ai-analysis.yml) is installed and needs
  the MISTRAL_API_KEY repository secret, set by the owner; without
  it the workflow fails explicitly.
- NFR-9 Personal data: templates and filled PDFs may hold personal
  data; they stay under the Dolibarr documents tree; the only external
  transmission is the AI provider configured in modAi, and only when
  the manager explicitly triggers a proposal or an extraction.
- NFR-10 Two pinned versions: the analysis jobs run against the
  Dolibarr 24.0 branch, the test instance runs the exact release
  24.0.4 (DOLIBARR_REF / DOLIBARR_TEST_REF in the workflows). The
  claimed floors (Dolibarr 24.0, PHP 7.4) are proven by matrix legs
  when the module becomes installable outside CI (PLAN.md, Later).

## Out of scope (deliberately not built)

- Filling objects beyond the company and the thirdparty: the tag
  vocabulary and the reference template of FR-8 already cover every
  category, but resolving the tags of invoice, order and the other
  object families needs their records at fill time; that phase comes
  later (PLAN.md, Later).
- Generating PDFs from scratch: Dolibarr document models already do
  that.
- ODT templates, signature and picture AcroForm fields.
- OCR of scanned PDFs by default: only through modAi, on explicit
  request (FR-6).
- A module-specific AI provider configuration: modAi carries it.
- Multi-entity management UI: standard entity filtering only.
- DoliStore packaging in the first phases.

## Acceptance criteria summary

The phases of PLAN.md close their own test and security passes; the
module is done when FR-1..FR-9 pass their acceptance criteria on the
CI instance (Dolibarr 24.0.4, demo dataset) and the page smoke covers
every page the module adds.

# dolibarr-pdfform

Dolibarr module `pdfform`: fill existing PDF AcroForm templates
("fillable PDFs": administrative forms, DPAs, attestations) with
Dolibarr company and thirdparty data, from Dolibarr itself.

- Upload an AcroForm PDF once, list its fields, map each field to a
  Dolibarr substitution tag (`__THIRDPARTY_NAME__`, `__MYCOMPANY_*__`,
  ...) or to a free value.
- Generate the filled PDF for a thirdparty; free values are prefilled
  and editable before the fill; the result is attached to the
  thirdparty's documents.
- The fill runs through two engines (FPDM and the built-in parser) and
  compares their output; a disagreement is reported on the page,
  formatted as an instruction an LLM can act on, and written to syslog.
- Optional: a mapping proposal from the Dolibarr AI module (modAi),
  validated by a human before anything is saved.

Status: phase 0 (scaffolding and CI baseline). The specification is
[docs/SPECIFICATION.md](docs/SPECIFICATION.md); the phases are in
[PLAN.md](PLAN.md).

Targets Dolibarr 24.x, PHP 7.4+. License: GPL v3 or later (see
[COPYING](COPYING)). Development conventions:
[.agents/skills/pdfform/SKILL.md](.agents/skills/pdfform/SKILL.md).

# MANIFEST

One row per file, updated in the same commit as any file addition,
deletion or move (enforced by the harness:
`python3 tools/pdfform_check/harness.py`).

| File | Role |
| ---- | ---- |
| `MANIFEST.md` | this file manifest. |
| `README.md` | repository overview and entry links. |
| `COPYING` | GPL v3 license text. |
| `PLAN.md` | delivery phases with their acceptance lines. |
| `TODO.md` | steps in progress only. |
| `build.sh` | local mirror of the CI lint job. |
| `.gitignore` | keeps the tree clean of test and CI artifacts. |
| `.pre-commit-config.yaml` | pre-commit hooks, run in lint.yml. |
| `.agents/skills/pdfform/SKILL.md` | working conventions of the project. |
| `.ci/dolibarr-runtime.php` | runtime symbols for the static analysers. |
| `.ci/phpstan-bootstrap.php` | PHPStan bootstrap. |
| `.ci/scripts/activate-module.php` | activates the module on the CI instance, grants its rights. |
| `.ci/scripts/setup-test-instance.sh` | loads the Dolibarr demo database, writes conf.php, retags with step5.php. |
| `.ci/scripts/smoke-pages.sh` | serves the instance, opens the pages, asserts markers. |
| `.ci/scripts/smoke-precheck.php` | prints the module state the page smoke gates on. |
| `.ci/scripts/smoke-router.php` | router of the built-in smoke server. |
| `.github/ISSUE_TEMPLATE/bug_report.yml` | issue form carrying the reporting contract. |
| `.github/ISSUE_TEMPLATE/config.yml` | keeps blank issues open. |
| `.github/ISSUE_TEMPLATE/feature_request.yml` | feature request form. |
| `.github/pull_request_template.md` | PR reporting contract. |
| `.github/workflows/ai-analysis.yml` | AI analysis followup on issues and PRs. |
| `.github/workflows/analyse.yml` | phpstan then phan against the Dolibarr core. |
| `.github/workflows/lint.yml` | harness, php -l, pre-commit. |
| `.github/workflows/test.yml` | instance tests and page smoke. |
| `.phan/baseline.txt` | phan findings snapshot (placeholder until the first run). |
| `.phan/config.php` | phan configuration. |
| `phpstan-baseline.neon` | phpstan findings snapshot (placeholder until the first run). |
| `phpstan.neon.dist` | phpstan configuration. |
| `admin/setup.php` | module setup page. |
| `core/bootstrap.php` | single entry point loading main.inc.php for every page. |
| `core/modules/modPdfForm.class.php` | module descriptor. |
| `core/class/actions_pdfform.class.php` | hook class: "generate a filled PDF" button on the thirdparty card. |
| `core/modules/pdfform/mod_pdfform_simple.class.php` | numbering model of the template refs (mask PDFFORM_TEMPLATE_MASK). |
| `docs/SPECIFICATION.md` | specification, single source of truth. |
| `index.php` | module home page: the template list. |
| `upload.php` | upload page of a PDF template (FR-1). |
| `generate.php` | generation page: pick a template and a thirdparty, fill, download, attach (FR-3). |
| `mapping.php` | field mapping page of a template (FR-2) with the AI proposal button (FR-5). |
| `langs/en_US/pdfform.lang` | English translations. |
| `langs/fr_FR/pdfform.lang` | French translations. |
| `sql/llx_pdfform.sql` | module tables, idempotent statements (llx_ name played by DolibarrModules::_load_tables). |
| `class/pdfformtags.class.php` | generated dictionary of the Dolibarr substitution tags, by category (FR-8). |
| `class/pdfformparser.class.php` | built-in AcroForm reader: classic xref chain, /Fields walk, string decoding (FR-1, FR-4). |
| `class/pdfformfiller.class.php` | built-in AcroForm writer: incremental update with /NeedAppearances (FR-2, FR-4). |
| `test/phpunit/BootstrapIncludeTest.php` | structural tests of the bootstrap include pattern. |
| `test/phpunit/PdfFormParserTest.php` | tests of the AcroForm reader against the reference template (FR-8) and its scope refusals. |
| `test/phpunit/PdfFormFillTest.php` | fill-then-read-back tests of the AcroForm writer on the reference template (FR-8). |
| `tools/pdfform_check/harness.py` | structural harness: manifest coverage, project checks. |
| `tools/pdfform_check/gen_tag_dictionary.py` | regenerates the tag dictionary from the Dolibarr sources (FR-8). |
| `tools/pdfform_check/gen_test_pdf.py` | regenerates the all-tags reference PDF from the dictionary (FR-8). |
| `test/fixtures/pdfform_all_tags.pdf` | generated AcroForm reference template: one text field per dictionary tag (FR-8). |

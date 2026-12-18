#!/usr/bin/env python3
"""Structural harness for pdfform (the dolibarr-pdfform repository).

Checks the committed structure without the platform:

  manifest  MANIFEST.md lists every file of the repository as a
             table (always runs)
  project    pdfform structural checks: every web entry page
             includes core/bootstrap.php through a __DIR__-relative
             path and never references main.inc.php itself, and the
             module's required files exist (descriptor, lang files,
             sql file, license)

Platform semantics (PHP behaviour, Dolibarr activation, licences of
vendored code) stay with the platform build and its tests. A tree
change without its MANIFEST.md edit fails. Usage:

  python3 tools/pdfform_check/harness.py [--root DIR] [--selftest]
"""
import argparse
import re
import sys
from pathlib import Path

SKIP_DIRS = {".git", "__pycache__", ".venv", "dolibarr"}
SKIP_SUFFIXES = (".phar", ".log", ".swp")
SKIP_NAMES = {"config.php"}
MANIFEST_ROW_RE = re.compile(r"^\|\s*`([^`]+)`")
BOOTSTRAP_INCLUDE_RE = re.compile(
    r"require_once __DIR__\.'(?:/[\w.-]+)*\/core\/bootstrap\.php';"
)


def repo_root() -> Path:
    return Path(__file__).resolve().parents[2]


def walk_files(root: Path) -> list:
    """Every tracked-layout file under root, excluding build, cache and
    locally generated artifacts (the .gitignore targets)."""
    out = []
    for p in sorted(root.rglob("*")):
        if not p.is_file():
            continue
        rel = p.relative_to(root)
        if any(part in SKIP_DIRS for part in rel.parts):
            continue
        if rel.suffix in SKIP_SUFFIXES or (len(rel.parts) == 1
                                            and rel.name in SKIP_NAMES):
            continue
        out.append(p)
    return out


def read_text(path: Path) -> str:
    try:
        return path.read_text(encoding="utf-8", errors="replace")
    except OSError:
        return ""


def check_manifest(root: Path) -> tuple:
    """MANIFEST.md lists every file of the tree. Runs in every phase."""
    info: list = []
    problems: list = []
    mf = root / "MANIFEST.md"
    if not mf.is_file():
        info.append("manifest: no MANIFEST.md at the root")
        problems.append(
            "manifest: no MANIFEST.md at the root "
            "(one table row per file: backticked path, "
            "short description)")
        return info, problems
    listed = []
    for line in read_text(mf).splitlines():
        m = MANIFEST_ROW_RE.match(line.strip())
        if m:
            listed.append(m.group(1))
    actual = [p.relative_to(root).as_posix() for p in walk_files(root)]
    missing = [a for a in actual if a not in listed]
    ghosts = [l for l in listed if l not in actual]
    for a in missing:
        problems.append(f"manifest: {a} not listed in MANIFEST.md")
    for g in ghosts:
        problems.append(f"manifest: MANIFEST.md lists {g}, which does not exist")
    info.append(f"manifest: {len(actual) - len(missing)}/{len(actual)}"
                f" file(s) listed, {len(ghosts)} ghost entry(ies)")
    return info, problems


def web_entry_pages(root: Path) -> list:
    pages = list(root.glob("*.php")) + list(root.glob("admin/*.php"))
    return [p for p in pages if p.is_file()]


def check_project(root: Path) -> tuple:
    """pdfform structural checks, valid from phase 0 on."""
    info: list = []
    problems: list = []

    # Required files of the module skeleton.
    required = [
        "core/modules/modPdfForm.class.php",
        "core/bootstrap.php",
        "langs/fr_FR/pdfform.lang",
        "langs/en_US/pdfform.lang",
        "sql/llx_pdfform.sql",
        "COPYING",
    ]
    for rel in required:
        if not (root / rel).is_file():
            problems.append(f"project: missing required file {rel}")
    info.append(f"project: {len(required)} required file(s) checked")

    # Every web entry page includes the centralized bootstrap and never
    # resolves main.inc.php itself (same rule as
    # test/phpunit/BootstrapIncludeTest.php, checked offline here).
    pages = web_entry_pages(root)
    if not pages:
        problems.append("project: no web entry page found (root *.php)")
    for page in pages:
        rel = page.relative_to(root).as_posix()
        code = read_text(page)
        if not BOOTSTRAP_INCLUDE_RE.search(code):
            problems.append(
                f"project: {rel} does not include core/bootstrap.php "
                "through a __DIR__-relative path")
        if "main.inc.php" in code:
            problems.append(
                f"project: {rel} references main.inc.php itself: "
                "the centralized bootstrap must do the resolution")
    info.append(f"project: {len(pages)} web entry page(s) checked")
    return info, problems


def run_checks(root: Path) -> tuple:
    info, problems = check_manifest(root)
    i2, p2 = check_project(root)
    return info + i2, problems + p2


def selftest() -> None:
    import tempfile

    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        (root / "admin").mkdir(parents=True)
        (root / "core").mkdir(parents=True)
        (root / "core" / "modules").mkdir(parents=True)
        (root / "langs").mkdir(parents=True)
        (root / "sql").mkdir(parents=True)
        for rel in ["core/modules/modPdfForm.class.php", "langs/fr_FR/pdfform.lang",
                    "langs/en_US/pdfform.lang", "sql/llx_pdfform.sql", "COPYING",
                    "core/bootstrap.php"]:
            (root / rel).parent.mkdir(parents=True, exist_ok=True)
            (root / rel).write_text("x", encoding="utf-8")
        (root / "index.php").write_text(
            "<?php require_once __DIR__.'/core/bootstrap.php';\n", encoding="utf-8")
        (root / "admin" / "setup.php").write_text(
            "<?php require_once __DIR__.'/../core/bootstrap.php';\n", encoding="utf-8")
        (root / "MANIFEST.md").write_text(
            "# MANIFEST\n\n"
            "| File | Role |\n"
            "| ---- | ---- |\n"
            + "".join(f"| `{p}` | row. |\n" for p in
                      ["MANIFEST.md", "index.php", "admin/setup.php",
                       "core/bootstrap.php", "core/modules/modPdfForm.class.php",
                       "langs/fr_FR/pdfform.lang", "langs/en_US/pdfform.lang",
                       "sql/llx_pdfform.sql", "COPYING"]),
            encoding="utf-8")
        _, problems = run_checks(root)
        assert not problems, f"clean fixture must pass, got {problems}"

        # A tree change without its manifest edit fails.
        (root / "class" / "new.php").parent.mkdir(parents=True, exist_ok=True)
        (root / "class" / "new.php").write_text("y", encoding="utf-8")
        _, problems = run_checks(root)
        assert any("new.php not listed" in p for p in problems), problems
        (root / "class" / "new.php").unlink()

        # A ghost manifest entry fails.
        mf = root / "MANIFEST.md"
        mf.write_text(mf.read_text(encoding="utf-8")
                      + "| `gone.txt` | ghost |\n", encoding="utf-8")
        _, problems = run_checks(root)
        assert any("gone.txt" in p for p in problems), problems

        # A page that resolves main.inc.php itself fails.
        (root / "bad.php").write_text(
            "<?php @include '../../main.inc.php';\n", encoding="utf-8")
        _, problems = run_checks(root)
        assert any("main.inc.php" in p for p in problems), problems

        # A page without the bootstrap include fails.
        (root / "noinclude.php").write_text("<?php\n", encoding="utf-8")
        _, problems = run_checks(root)
        assert any("does not include core/bootstrap.php" in p for p in problems), problems

    print("harness.py: selftest OK")


def main(argv: list) -> int:
    ap = argparse.ArgumentParser(
        description="Structural checks (manifest coverage first).")
    ap.add_argument("--root", default=str(repo_root()),
                    help="repository root (default: auto-detected)")
    ap.add_argument("--selftest", action="store_true",
                    help="run the built-in asserts and exit")
    args = ap.parse_args(argv)
    if args.selftest:
        selftest()
        return 0
    info, problems = run_checks(Path(args.root).resolve())
    for line in info:
        print(f"harness: {line}")
    for p in problems:
        print(f"harness: ERROR: {p}", file=sys.stderr)
    if problems:
        print(f"harness: {len(problems)} problem(s)", file=sys.stderr)
        return 1
    print("harness: checks OK")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))

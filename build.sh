#!/usr/bin/env bash
# build.sh - local mirror of the CI lint job of this repository
# (.github/workflows/lint.yml): structural harness (selftest, then the
# real run), then the PHP syntax check when a PHP interpreter is
# available. The CI job and the local run share the same checks; a
# local-only copy of the build logic would rot.
#
# Usage: bash build.sh
set -u
cd "$(dirname "$0")" || exit 1

echo "== structural harness (selftest, then the real run)"
python3 tools/pdfform_check/harness.py --selftest || exit 1
python3 tools/pdfform_check/harness.py || exit 1

if command -v php >/dev/null 2>&1; then
	echo "== php -l over the module layout"
	{ find . -maxdepth 1 -type f -name '*.php' -print0; \
		find admin class core sql test .ci/scripts -type f -name '*.php' -print0; } \
		| xargs -0 -r -n1 php -l || exit 1
else
	echo "== php -l skipped: no PHP interpreter on this host (the CI lint job runs it)"
fi

echo "build.sh: all checks OK"

# Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 3 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with this program. If not, see <https://www.gnu.org/licenses/>.
# Serves the CI instance and opens the pages the module adds, requiring
# each one to answer 200, hold no PHP error, and carry the marker of its
# feature: a page that answers 200 with the error inside (or a forbidden
# zone, which Dolibarr also answers with 200) is a failure, not a pass.
# Adapted from the Dolibarr community-modules smoke action.
set -uo pipefail

htdocs="${DOLIBARR_HTDOCS:?DOLIBARR_HTDOCS must point at the htdocs directory}"
port="${SMOKE_PORT:-8080}"
log="${SMOKE_LOG:-php-server.log}"

# Through a router on purpose: the built-in server serves from the
# directory it was started in, while the module pages include
# main.inc.php through paths relative to their own directory. The
# router runs each requested page from the directory of that page,
# the way Apache serves.
router="$(cd "$(dirname "$0")" && pwd)/smoke-router.php"
php -S "127.0.0.1:${port}" -t "${htdocs}" "${router}" > "${log}" 2>&1 &
server=$!
trap 'kill "${server}" 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do
	if curl -fsS -o /dev/null "http://127.0.0.1:${port}/index.php"; then
		break
	fi
	sleep 1
done

# What the served pages will gate on: a fresh CLI process reads the
# same instance the way the pages do. A page that answers 200 without
# its marker while this prints the module on points at the page path,
# not at the activation, so keep the precheck output next to the
# failures. The first thirdparty socid feeds the hook check below.
preout=$(php "$(dirname "$0")/smoke-precheck.php" 2>&1 || true)
echo "${preout}"
socid=$(echo "${preout}" | sed -n 's/.*socid = \([0-9][0-9]*\).*/\1/p' | head -1)

# Core pages first, then the pages of the module; the module pages are
# read as user 1, who holds the module rights after
# .ci/scripts/activate-module.php granted them the way the Permissions
# tab of the user card does.
pages=(
	"/index.php"
	"/admin/modules.php"
	"/custom/pdfform/index.php"
	"/custom/pdfform/upload.php"
	"/custom/pdfform/mapping.php"
	"/custom/pdfform/generate.php"
	"/custom/pdfform/admin/setup.php"
	"/custom/pdfform/admin/setup.php?tab=documentation"
)
for page in ${MODULE_SMOKE_PAGES:-}; do
	pages+=("${page}")
done

tmp=$(mktemp -d)
failed=0
for page in "${pages[@]}"; do
	body="${tmp}/page-$(echo "${page}" | tr '/?=&' '____').html"
	code=$(curl -sS -o "${body}" -w '%{http_code}' "http://127.0.0.1:${port}${page}")
	# The built-in server writes the PHP errors to its own log, and
	# Dolibarr prints them in the page as well when it is not in
	# production mode: both are read.
	if [ "${code}" != "200" ]; then
		# A 404 or a 500 has no Location header: the empty grep would end
		# the step before the error line under pipefail, so it may find
		# nothing.
		location=$(curl -sS -o /dev/null -D - "http://127.0.0.1:${port}${page}" | { grep -i '^location:' || true; } | tr -d '\r')
		echo "ERROR: ${page} answered ${code} ${location}"
		failed=1
	elif grep -qiE '(Fatal error|Parse error|Uncaught [A-Za-z]*(Error|Exception))' "${body}"; then
		echo "ERROR: ${page} holds a PHP error"
		grep -iE -m3 '(Fatal error|Parse error|Uncaught )' "${body}" | cut -c1-300
		failed=1
	else
		# A page that answers 200 without its feature is the "200 with
		# the error inside" failure the CI must catch: each module page
		# carries the marker of its feature below.
		expect=''
		case "${page}" in
			*tab=documentation*) expect='pdfform-doc' ;;
			*/pdfform/index.php) expect='pdfform-templates' ;;
			*/pdfform/upload.php) expect='pdfform_upload' ;;
			*/pdfform/mapping.php) expect='pdfform_mapping' ;;
			*/pdfform/generate.php) expect='pdfform_generate' ;;
			*/pdfform/admin/setup.php) expect='PDFFORM_MAX_UPLOAD_SIZE' ;;
		esac
		if [ -n "${expect}" ] && ! grep -qF -- "${expect}" "${body}"; then
			# The page text says what the markers cannot: an empty shell
			# of main.inc.php, a forbidden zone or an unexpected answer all
			# look the same without it.
			text=$(perl -0777 -pe 's/<script\b[^>]*>.*?<\/script>//gs; s/<style\b[^>]*>.*?<\/style>//gs' "${body}" | sed 's/<[^>]*>/ /g' | tr -s ' \t\n\r' ' ' | cut -c1-340)
			echo "ERROR: ${page} answers 200 without its expected marker ('${expect}' missing): ${text}"
			failed=1
		else
			echo "  200  ${page}  ($(wc -c < "${body}") bytes)"
		fi
	fi
done

# Upload smoke: POST the committed reference PDF through the upload
# form. The GET loop above only proves the form renders; the POST proves
# the whole upload path (validation, storage, DB row, field listing).
repo="$(cd "$(dirname "$0")/../.." && pwd)"
upload="/custom/pdfform/upload.php"
cookiejar="${tmp}/cookies.txt"
curl -sS -c "${cookiejar}" -o "${tmp}/upload-form.html" "http://127.0.0.1:${port}${upload}"
token=$(sed -n 's/.*name="token" value="\([^"]*\)".*/\1/p' "${tmp}/upload-form.html" | head -1)
# -L: a successful upload redirects to the mapping page of the template
code=$(curl -sSL -b "${cookiejar}" -c "${cookiejar}" -o "${tmp}/upload-result.html" -w '%{http_code}' \
	-F "token=${token}" -F "action=add" -F "ref=SMOKE-(PROV)" -F "label=Smoke upload" \
	-F "pdftemplate=@${repo}/test/fixtures/pdfform_all_tags.pdf;type=application/pdf" \
	"http://127.0.0.1:${port}${upload}")
if [ "${code}" != "200" ] || ! grep -qF -- '__THIRDPARTY_NAME__' "${tmp}/upload-result.html"; then
	echo "ERROR: the upload POST answered ${code} without the field list of the reference template"
	failed=1
else
	echo "  ${code}  ${upload} (POST of the reference template: form fields listed)"
fi

# NFR-1 failing cases: a non-PDF and an oversized upload are both
# refused with an error message (and the form is shown again).
echo 'this is not a pdf' > "${tmp}/notpdf.txt"
code=$(curl -sS -b "${cookiejar}" -c "${cookiejar}" -o "${tmp}/upload-notpdf.html" -w '%{http_code}' \
	-F "token=${token}" -F "action=add" -F "ref=SMOKENOTP" -F "label=Not a pdf" \
	-F "pdftemplate=@${tmp}/notpdf.txt;type=application/pdf" \
	"http://127.0.0.1:${port}${upload}")
if [ "${code}" != "200" ] || ! grep -q 'not a PDF' "${tmp}/upload-notpdf.html"; then
	echo "ERROR: the non-PDF upload POST answered ${code} without an error message"
	failed=1
else
	echo "  ${code}  ${upload} (non-PDF refused with a message)"
fi
printf '%%PDF-' > "${tmp}/big.pdf"; head -c 6000000 /dev/zero >> "${tmp}/big.pdf"
code=$(curl -sS -b "${cookiejar}" -c "${cookiejar}" -o "${tmp}/upload-big.html" -w '%{http_code}' \
	-F "token=${token}" -F "action=add" -F "ref=SMOKEBIG" -F "label=Too big" \
	-F "pdftemplate=@${tmp}/big.pdf;type=application/pdf" \
	"http://127.0.0.1:${port}${upload}")
# (a file beyond PHP's own upload_max_filesize is refused by PHP itself
# with the generic upload error, still a refusal with a message)
if [ "${code}" != "200" ] || ! grep -qE 'maximum allowed size|while uploading' "${tmp}/upload-big.html"; then
	echo "ERROR: the oversized upload POST answered ${code} without an error message"
	failed=1
else
	echo "  ${code}  ${upload} (oversized upload refused with a message)"
fi

# Phase 4: the thirdparty card hook adds the generate button on the card
# of a demo thirdparty, and a page outside the hook context does not.
if [ -n "${socid}" ]; then
	card="/societe/card.php?socid=${socid}"
	code=$(curl -sS -o "${tmp}/card.html" -w '%{http_code}' "http://127.0.0.1:${port}${card}")
	if [ "${code}" != "200" ] || ! grep -qF -- 'pdfform/generate.php' "${tmp}/card.html"; then
		echo "ERROR: ${card} answered ${code} without the pdfform generate button (hook not active)"
		failed=1
	else
		echo "  ${code}  ${card}  (generate button present: hook active)"
	fi
	code=$(curl -sS -o "${tmp}/list.html" -w '%{http_code}' "http://127.0.0.1:${port}/societe/list.php")
	if grep -qF -- 'pdfform/generate.php' "${tmp}/list.html"; then
		echo "ERROR: /societe/list.php carries the pdfform generate button outside the hook context"
		failed=1
	else
		echo "  ${code}  /societe/list.php  (no generate button, as expected)"
	fi
fi

if grep -qiE '(PHP Fatal error|PHP Parse error)' "${log}"; then
	echo "ERROR: the server log holds a PHP error"
	grep -iE -m5 '(PHP Fatal error|PHP Parse error)' "${log}" | cut -c1-300
	failed=1
fi

rm -rf "${tmp}"
exit "${failed}"

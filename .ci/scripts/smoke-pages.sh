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
# failures. The precheck thirdparty socid feeds the hook and generate checks below.
preout=$(php "$(dirname "$0")/smoke-precheck.php" 2>&1 || true)
echo "${preout}"
socid=$(echo "${preout}" | sed -n 's/.*socid = \([0-9][0-9]*\).*/\1/p' | head -1)
entity=$(echo "${preout}" | sed -n 's/.*entity = \([0-9][0-9]*\).*/\1/p' | head -1)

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

# Upload smoke: POST an incremental PDF built from the committed reference
# fixture through the upload form. The GET loop above only proves the form
# renders; the POST proves the whole upload path (validation, storage, DB row,
# field listing).
repo="$(cd "$(dirname "$0")/../.." && pwd)"
upload="/custom/pdfform/upload.php"
cookiejar="${tmp}/cookies.txt"
curl -sS -c "${cookiejar}" -o "${tmp}/upload-form.html" "http://127.0.0.1:${port}${upload}"
token=$(sed -n 's/.*name="token" value="\([^"]*\)".*/\1/p' "${tmp}/upload-form.html" | head -1)

# All functional POSTs below use this authenticated session and token. The
# helper also isolates the server-log lines produced by each request, so a
# PHP error cannot hide behind a 200 response or a previous request.
post() {
	local body="$1"
	shift
	log_offset=$(wc -c < "${log}")
	code=$(curl -sSL -b "${cookiejar}" -c "${cookiejar}" \
		-o "${body}" -w '%{http_code}' -F "token=${token}" "$@")
}

check_response() {
	local label="$1"
	local body="$2"
	local response_code="$3"
	shift 3

	if [ "${response_code}" != "200" ]; then
		echo "ERROR: ${label} answered ${response_code}"
		failed=1
		return
	fi
	if grep -qiE '(Fatal error|Parse error|Uncaught [A-Za-z]*(Error|Exception)|FPDF-Merge Error)' "${body}"; then
		echo "ERROR: ${label} holds a PHP/FPDM error"
		failed=1
		return
	fi
	if grep -qiE '(PHP Fatal error|PHP Parse error|Uncaught [A-Za-z]*(Error|Exception))' <(tail -c "+$((log_offset + 1))" "${log}"); then
		echo "ERROR: ${label} produced a PHP error in the server log"
		failed=1
		return
	fi
	local marker
	for marker in "$@"; do
		if ! grep -qF -- "${marker}" "${body}"; then
			echo "ERROR: ${label} answers 200 without '${marker}'"
			failed=1
			return
		fi
	done
	echo "  ${response_code}  ${label}"
}

# Upload an incremental update, not only the original fixture: generate.php
# must pass this file through FPDM normalization before its merge.
incremental="${tmp}/pdfform-incremental.pdf"
# The PHP code is intentionally single-quoted so Bash does not expand $argv.
# shellcheck disable=SC2016
if ! php -r '
	require_once $argv[1] . "/class/pdfformfiller.class.php";
	$source = file_get_contents($argv[1] . "/test/fixtures/pdfform_all_tags.pdf");
	$filled = (new PdfFormFiller())->fill($source, array("__THIRDPARTY_NAME__" => "Smoke"));
	if (file_put_contents($argv[2], $filled) === false) {
		exit(1);
	}
' "${repo}" "${incremental}"; then
	echo "ERROR: could not build the incremental PDF for the upload POST"
	failed=1
fi
if [ ! -s "${incremental}" ] || ! tail -c 512 "${incremental}" | grep -qF '/Prev'; then
	echo "ERROR: the generated PDF has no /Prev in its last 512 bytes"
	failed=1
fi

# -L: a successful upload redirects to the mapping page of the template
code=$(curl -sSL -b "${cookiejar}" -c "${cookiejar}" -o "${tmp}/upload-result.html" -w '%{http_code}' \
	-F "token=${token}" -F "action=add" -F "ref=SMOKE-(PROV)" -F "label=Smoke upload" \
	-F "pdftemplate=@${incremental};type=application/pdf" \
	"http://127.0.0.1:${port}${upload}")
upload_ok=0
template=''
if [ "${code}" != "200" ] || ! grep -qF -- '__THIRDPARTY_NAME__' "${tmp}/upload-result.html"; then
	echo "ERROR: the upload POST answered ${code} without the field list of the uploaded template"
	failed=1
else
	# The redirect target is the mapping page; its hidden template input is
	# the id needed by every following functional POST.
	template=$(sed -n 's/.*name="template" value="\([0-9][0-9]*\)".*/\1/p' "${tmp}/upload-result.html" | head -1)
	if [ -z "${template}" ]; then
		echo "ERROR: the upload POST did not return a template id in the mapping page"
		failed=1
	else
		upload_ok=1
		echo "  ${code}  ${upload} (POST of the incremental template: form fields listed, template ${template})"
	fi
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

# Functional POST coverage: the GET loop above cannot execute any of these
# actions. Keep the generate request before the dual-engine AJAX switches so
# the comparison engine stays enabled while the incremental PDF is merged.
index="/custom/pdfform/index.php"
mapping="/custom/pdfform/mapping.php"
generate="/custom/pdfform/generate.php"
setup="/custom/pdfform/admin/setup.php"

# Read the document categories without reusing the authenticated session:
# this GET must not rotate the token used by the POSTs below. The first real
# category is used when one exists; zero is the explicit no-class choice.
category_body="${tmp}/index-categories.html"
category_code=$(curl -sS -o "${category_body}" -w '%{http_code}' \
	"http://127.0.0.1:${port}${index}")
if [ "${category_code}" != "200" ]; then
	echo "ERROR: ${index} could not list categories (HTTP ${category_code})"
	failed=1
fi
fk_categorie=$(sed -n '/<select name="fk_categorie">/,/<\/select>/p' "${category_body}" |
	grep -o 'value="[1-9][0-9]*"' | head -1 | cut -d '"' -f 2)
fk_categorie="${fk_categorie:-0}"

if [ "${upload_ok}" != "1" ]; then
	echo "ERROR: functional POSTs requiring a template were skipped because the upload failed"
	failed=1
else
	post "${tmp}/post-index-category.html" \
		-F "action=set_categorie" -F "rowid=${template}" -F "fk_categorie=${fk_categorie}" \
		"http://127.0.0.1:${port}${index}"
	check_response 'index.php action=set_categorie' "${tmp}/post-index-category.html" "${code}" \
		'Document class saved.'

	post "${tmp}/post-mapping-save.html" \
		-F "action=save" -F "template=${template}" \
		-F "fieldname[0]=__THIRDPARTY_NAME__" \
		-F "mapping_tag[0]=__THIRDPARTY_NAME__" \
		-F "free_value[0]=" \
		"http://127.0.0.1:${port}${mapping}"
	check_response 'mapping.php action=save' "${tmp}/post-mapping-save.html" "${code}" \
		'Mapping saved.'

	# The CI dump enables AI with a demo key. Remove the key first so the
	# proposal stops before any external AI request.
	post "${tmp}/post-ai-key-del.html" \
		-F "action=del" -F "name=AI_API_MISTRAL_KEY" -F "entity=${entity}" \
		"http://127.0.0.1:${port}/core/ajax/constantonoff.php"
	check_response 'core/ajax/constantonoff.php delete AI_API_MISTRAL_KEY' "${tmp}/post-ai-key-del.html" "${code}"

	post "${tmp}/post-mapping-ai.html" \
		-F "action=ai_propose" -F "template=${template}" \
		"http://127.0.0.1:${port}${mapping}"
	check_response 'mapping.php action=ai_propose' "${tmp}/post-mapping-ai.html" "${code}" \
		'API key is not defined for the AI enabled service'

	post "${tmp}/post-mapping-extract.html" \
		-F "action=extract" -F "template=${template}" \
		-F "filledpdf=@${repo}/test/fixtures/pdfform_all_tags.pdf;type=application/pdf" \
		"http://127.0.0.1:${port}${mapping}"
	check_response 'mapping.php action=extract' "${tmp}/post-mapping-extract.html" "${code}" \
		'Values extracted'

	if [ -z "${socid}" ]; then
		echo "ERROR: generate.php POSTs require the precheck thirdparty socid"
		failed=1
	else
		generate_url="http://127.0.0.1:${port}${generate}?socid=${socid}"
		log_offset=$(wc -c < "${log}")
		code=$(curl -sS -b "${cookiejar}" -c "${cookiejar}" \
			-o "${tmp}/get-generate.html" -w '%{http_code}' "${generate_url}")
		check_response 'generate.php GET' "${tmp}/get-generate.html" "${code}" \
			'pdfform_generate' "name=\"socid\" value=\"${socid}\""
		# The authenticated GET may renew the CSRF token. Read the token from
		# its form before using this session for the following POSTs.
		token=$(sed -n 's/.*name="token" value="\([^"]*\)".*/\1/p' "${tmp}/get-generate.html" | head -1)

		post "${tmp}/post-generate-select.html" \
			-F "action=select" -F "template=${template}" \
			"${generate_url}"
		check_response 'generate.php action=select' "${tmp}/post-generate-select.html" "${code}" \
			'pdfform_generate' '__THIRDPARTY_NAME__'

		post "${tmp}/post-generate.html" \
			-F "action=generate" -F "template=${template}" \
			"${generate_url}"
		check_response 'generate.php action=generate' "${tmp}/post-generate.html" "${code}" \
			'Document generated' 'document.php'
		if grep -qF 'FPDM output unreadable' "${tmp}/post-generate.html" || grep -qF 'field *' "${tmp}/post-generate.html"; then
			echo "ERROR: generate.php returned a dual-engine fallback"
			failed=1
		fi
	fi
fi

# Setup uses a redirect after a successful constant update. Follow it and
# verify the actual input value, then restore the CI default immediately.
post "${tmp}/post-setup-6.html" \
	-F "action=set_PDFFORM_MAX_UPLOAD_SIZE" -F "PDFFORM_MAX_UPLOAD_SIZE=6" \
	"http://127.0.0.1:${port}${setup}"
check_response 'admin/setup.php set_PDFFORM_MAX_UPLOAD_SIZE=6' "${tmp}/post-setup-6.html" "${code}" \
	'name="PDFFORM_MAX_UPLOAD_SIZE" value="6"'
post "${tmp}/post-setup-5.html" \
	-F "action=set_PDFFORM_MAX_UPLOAD_SIZE" -F "PDFFORM_MAX_UPLOAD_SIZE=5" \
	"http://127.0.0.1:${port}${setup}"
check_response 'admin/setup.php restore_PDFFORM_MAX_UPLOAD_SIZE=5' "${tmp}/post-setup-5.html" "${code}" \
	'name="PDFFORM_MAX_UPLOAD_SIZE" value="5"'

# constantonoff.php is an AJAX endpoint and answers no feature marker; its
# contract here is HTTP 200 plus the same PHP-error gate as the other POSTs.
# These calls deliberately come after generate.php action=generate.
if [ -z "${entity}" ]; then
	echo "ERROR: constantonoff.php POSTs require the precheck entity"
	failed=1
else
	post "${tmp}/post-constant-set.html" \
		-F "action=set" -F "name=PDFFORM_DUAL_ENGINE" -F "entity=${entity}" -F "value=1" \
		"http://127.0.0.1:${port}/core/ajax/constantonoff.php"
	check_response 'core/ajax/constantonoff.php action=set' "${tmp}/post-constant-set.html" "${code}"
	post "${tmp}/post-constant-del.html" \
		-F "action=del" -F "name=PDFFORM_DUAL_ENGINE" -F "entity=${entity}" \
		"http://127.0.0.1:${port}/core/ajax/constantonoff.php"
	check_response 'core/ajax/constantonoff.php action=del' "${tmp}/post-constant-del.html" "${code}"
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

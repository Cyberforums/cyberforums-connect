#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="cyberforums-connect"

VERSION="$(awk -F': ' '/^[[:space:]]*\*[[:space:]]*Version:/{gsub(/\r/, "", $2); print $2; exit}' "${ROOT_DIR}/cyberforums-connect.php")"
if [[ -z "${VERSION}" ]]; then
	echo "ERROR: Unable to detect plugin version from cyberforums-connect.php" >&2
	exit 1
fi

DIST_DIR="${ROOT_DIR}/dist"
OUT_ZIP="${DIST_DIR}/${SLUG}-v${VERSION}.zip"
OUT_SHA="${OUT_ZIP}.sha256"

STAGE_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/${SLUG}-build.XXXXXX")"
trap 'rm -rf "${STAGE_ROOT}"' EXIT

STAGE_DIR="${STAGE_ROOT}/${SLUG}"
mkdir -p "${STAGE_DIR}" "${DIST_DIR}"

# Whitelist copy only production files (excludes .git, tests, scripts, dist, etc.)
WHITELIST=(
	"cyberforums-connect.php"
	"includes"
	"lib"
	"assets"
	"README.md"
	"LICENSE"
)

for item in "${WHITELIST[@]}"; do
	src="${ROOT_DIR}/${item}"
	if [[ ! -e "${src}" ]]; then
		echo "ERROR: Missing required release entry: ${item}" >&2
		exit 1
	fi
	cp -R "${src}" "${STAGE_DIR}/"
done

# Strip any macOS metadata files from staging.
find "${STAGE_DIR}" -name '.DS_Store' -delete

rm -f "${OUT_ZIP}" "${OUT_SHA}"
(
	cd "${STAGE_ROOT}"
	zip -rq "${OUT_ZIP}" "${SLUG}"
)

if command -v shasum >/dev/null 2>&1; then
	(cd "${DIST_DIR}" && shasum -a 256 "$(basename "${OUT_ZIP}")" > "$(basename "${OUT_SHA}")")
elif command -v sha256sum >/dev/null 2>&1; then
	(cd "${DIST_DIR}" && sha256sum "$(basename "${OUT_ZIP}")" > "$(basename "${OUT_SHA}")")
else
	echo "ERROR: Neither shasum nor sha256sum is available" >&2
	exit 1
fi

echo "Built: ${OUT_ZIP}"
cat "${OUT_SHA}"

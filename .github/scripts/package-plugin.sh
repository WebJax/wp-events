#!/usr/bin/env bash
#
# Build a plugin zip whose root folder is wp-events/.
# WordPress installs that folder name, and GitHubUpdater prefers this asset
# over GitHub's generated zipball.
#
# Usage: package-plugin.sh [output.zip]
#
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
OUTPUT="${1:-${ROOT}/wp-events.zip}"
STAGE="$(mktemp -d)"
DEST="${STAGE}/wp-events"

mkdir -p "${DEST}"

# Keep vendor/: the plugin boots through vendor/autoload.php.
# Exclude nested .git copies that Composer may leave inside packages.
rsync -a \
	--exclude '.git' \
	--exclude '/.github' \
	--exclude '/.gitignore' \
	--exclude 'node_modules' \
	--exclude '.DS_Store' \
	--exclude '/designforslag.html' \
	--exclude '/phpcs.xml.dist' \
	"${ROOT}/" "${DEST}/"

(
	cd "${STAGE}"
	rm -f "${OUTPUT}"
	zip -qr "${OUTPUT}" wp-events
)

rm -rf "${STAGE}"
echo "${OUTPUT}"

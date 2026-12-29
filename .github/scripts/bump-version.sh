#!/usr/bin/env bash
#
# Bump WP Events plugin version by 0.0.1.
# Patch rolls over at 99 → minor + 1; minor rolls over at 99 → major + 1.
#
# Usage: bump-version.sh [path-to-plugin-bootstrap]
# Prints the new version to stdout.
#
set -euo pipefail

FILE="${1:-wp-events.php}"

if [[ ! -f "$FILE" ]]; then
	echo "File not found: $FILE" >&2
	exit 1
fi

current="$(
	grep -E '^ \* Version:' "$FILE" \
		| grep -oE '[0-9]+\.[0-9]+\.[0-9]+' \
		| head -n 1
)"

if [[ -z "$current" ]]; then
	echo "Could not find a Version header in $FILE" >&2
	exit 1
fi

IFS='.' read -r major minor patch <<< "$current"

# 10# avoids octal parsing of 08/09.
major=$((10#$major))
minor=$((10#$minor))
patch=$((10#$patch + 1))

if (( patch > 99 )); then
	patch=0
	minor=$((minor + 1))
fi

if (( minor > 99 )); then
	minor=0
	major=$((major + 1))
fi

new_version="${major}.${minor}.${patch}"

python3 - "$FILE" "$current" "$new_version" <<'PY'
import re
import sys

path, current, new = sys.argv[1], sys.argv[2], sys.argv[3]

with open(path, encoding="utf-8") as handle:
	content = handle.read()

replacements = [
	(
		rf"( \* Version:\s+){re.escape(current)}\b",
		rf"\g<1>{new}",
	),
	(
		rf"(define\(\s*'WPEVENTS_VERSION',\s*'){re.escape(current)}('\s*\))",
		rf"\g<1>{new}\g<2>",
	),
]

updated = content
for pattern, repl in replacements:
	updated, count = re.subn(pattern, repl, updated, count=1)
	if count != 1:
		sys.exit(f"Expected exactly 1 match for {pattern!r}, got {count}")

with open(path, "w", encoding="utf-8", newline="\n") as handle:
	handle.write(updated)
PY

echo "$new_version"

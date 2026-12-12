#!/usr/bin/env bash
# Build an installable boltchat-ai-<version>.zip.
#   bash bin/build-zip.sh [output-dir]
# Steps: bundle smalot/pdfparser under our own namespace (when vendor/ has it),
# minify widget assets (when npx terser/csso are reachable), copy files not in .distignore, zip.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/build}"
VERSION="$(sed -n "s/^ \* Version: *//p" "$ROOT/boltchat-ai.php" | head -1)"
STAGE="$(mktemp -d)/boltchat-ai"
mkdir -p "$STAGE" "$OUT"

echo "Building BoltChat AI $VERSION"

# 1. PDF parser (LGPL-3.0), prefixed so it cannot clash with another plugin's copy.
if [ -d "$ROOT/vendor/smalot/pdfparser/src/Smalot" ]; then
	rm -rf "$ROOT/vendor-prefixed"
	mkdir -p "$ROOT/vendor-prefixed"
	cp -R "$ROOT/vendor/smalot/pdfparser/src/Smalot" "$ROOT/vendor-prefixed/Smalot"
	cp "$ROOT/vendor/smalot/pdfparser/LICENSE.txt" "$ROOT/vendor-prefixed/Smalot/LICENSE.txt" 2>/dev/null || true
	find "$ROOT/vendor-prefixed" -name '*.php' -print0 | xargs -0 sed -i.bak \
		-e 's/namespace Smalot\\PdfParser/namespace StackBolt\\BoltChat\\Vendor\\Smalot\\PdfParser/' \
		-e 's/use Smalot\\PdfParser/use StackBolt\\BoltChat\\Vendor\\Smalot\\PdfParser/' \
		-e 's/\([^\\A-Za-z]\)\\Smalot\\PdfParser/\1\\StackBolt\\BoltChat\\Vendor\\Smalot\\PdfParser/g' \
		-e "s/'Smalot\\\\PdfParser/'StackBolt\\\\BoltChat\\\\Vendor\\\\Smalot\\\\PdfParser/g"
	find "$ROOT/vendor-prefixed" -name '*.bak' -delete
	echo "  PDF parser bundled (prefixed)"
else
	echo "  NOTE: vendor/smalot/pdfparser missing: run 'composer install' first, or the ZIP ships without PDF support"
fi

# 2. Minified widget assets (optional; the plugin falls back to assets/widget/).
rm -rf "$ROOT/assets/dist"
if command -v npx >/dev/null 2>&1 && npx --yes terser --version >/dev/null 2>&1; then
	mkdir -p "$ROOT/assets/dist"
	npx --yes terser "$ROOT/assets/widget/launcher.js" -c -m -o "$ROOT/assets/dist/launcher.min.js"
	npx --yes terser "$ROOT/assets/widget/chat.js" -c -m -o "$ROOT/assets/dist/chat.min.js"
	if npx --yes csso-cli --version >/dev/null 2>&1; then
		npx --yes csso-cli "$ROOT/assets/widget/chat.css" -o "$ROOT/assets/dist/chat.min.css"
	else
		cp "$ROOT/assets/widget/chat.css" "$ROOT/assets/dist/chat.min.css"
	fi
	echo "  widget assets minified: launcher $(gzip -9c "$ROOT/assets/dist/launcher.min.js" | wc -c) bytes gz, chat $(gzip -9c "$ROOT/assets/dist/chat.min.js" | wc -c) bytes gz"
else
	echo "  NOTE: terser not available, shipping unminified widget assets"
fi

# 3. Copy, honouring .distignore.
EXCLUDES=()
while IFS= read -r line; do
	line="${line%%#*}"; line="$(echo "$line" | xargs)"
	[ -z "$line" ] && continue
	EXCLUDES+=(--exclude "$line")
done < "$ROOT/.distignore"
rsync -a "${EXCLUDES[@]}" --exclude '.git' "$ROOT/" "$STAGE/"

# 4. Sanity checks on the staged copy.
find "$STAGE" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
if grep -rEq 'AIza[0-9A-Za-z_-]{35}' "$STAGE"; then echo "Refusing to build: something that looks like a Google API key is in the files" >&2; exit 1; fi

# 5. Zip.
ZIP="$OUT/boltchat-ai-$VERSION.zip"
rm -f "$ZIP"
( cd "$(dirname "$STAGE")" && zip -qr -X "$ZIP" boltchat-ai )
echo "Built $ZIP ($(du -h "$ZIP" | cut -f1))"

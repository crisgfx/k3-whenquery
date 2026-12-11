#!/usr/bin/env bash
set -euo pipefail

VERSION="${1:-}"
DRY_RUN=false
[[ "${2:-}" == "--dry-run" ]] && DRY_RUN=true

if [[ -z "$VERSION" ]]; then
	echo "Usage: pnpm release <version> [--dry-run]"
	exit 1
fi

if ! [[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$ ]]; then
	echo "Error: '$VERSION' is not a valid SemVer version (expected e.g. 1.0.4)."
	exit 1
fi

if [[ -n "$(git status --porcelain)" ]]; then
	echo "Error: Working tree is not clean. Commit or stash your changes first."
	exit 1
fi

if git rev-parse "$VERSION" >/dev/null 2>&1; then
	echo "Error: Tag '$VERSION' already exists."
	exit 1
fi

# 1. Update "version" in composer.json
node -e '
const fs = require("fs");
const pkg = JSON.parse(fs.readFileSync("composer.json", "utf8"));
pkg.version = process.argv[1];
fs.writeFileSync("composer.json", JSON.stringify(pkg, null, "\t") + "\n");
' "$VERSION"

# 2. Run tests & build fresh Panel bundle
pnpm test
pnpm build

if [[ "$DRY_RUN" == true ]]; then
	echo ""
	echo "✓ Dry run for $VERSION passed! Reverting working tree changes..."
	git checkout -- composer.json index.js index.css 2>/dev/null || git checkout -- composer.json index.js
	exit 0
fi

# 3. Stage, commit (triggers pre-commit formatter/linter), tag, and push
git add composer.json index.js index.css 2>/dev/null || git add composer.json index.js
git commit -m "chore: release $VERSION"
git tag -a "$VERSION" -m "Release $VERSION"
git push origin main
git push origin "$VERSION"

echo ""
echo "✓ Released $VERSION! Packagist will auto-update via webhook."

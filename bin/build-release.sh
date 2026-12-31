#!/usr/bin/env bash
# Build the distributable zip and publish it as a GitHub Release.
#
# The zip is what every installed site downloads through the bundled
# plugin-update-checker, so its top-level folder MUST be the plugin slug.
# `git archive` guarantees only committed files ship and honours the
# export-ignore rules in .gitattributes.
#
#   bin/build-release.sh          build build/<slug>-<version>.zip only
#   bin/build-release.sh --publish  also sign it, tag v<version> and create the Release
#   bin/build-release.sh --publish --urgent  the same, and all websites install it at once, not within 48 hours
#
# --publish needs the private key in GUARDNGIN_SIGNING_KEY (environment only, never a file).
# Without a good signature the sites refuse the update, so nothing is published then.
set -euo pipefail

cd "$(dirname "$0")/.."
MAIN=$(ls ./*.php | grep -v uninstall.php | head -1)
SLUG=$(sed -n 's/^ \* Text Domain:[[:space:]]*//p' "$MAIN" | head -1)
VERSION=$(sed -n 's/^ \* Version:[[:space:]]*//p' "$MAIN" | head -1)
CONST=$(sed -n "s/^define( '[A-Z]*_VERSION', '\([^']*\)' );/\1/p" "$MAIN" | head -1)
STABLE=$(sed -n 's/^Stable tag:[[:space:]]*//p' readme.txt | head -1)

[ -n "$VERSION" ] || { echo "no Version header in $MAIN" >&2; exit 1; }
[ "$VERSION" = "$CONST" ] || { echo "Version header $VERSION != constant $CONST" >&2; exit 1; }
[ "$VERSION" = "$STABLE" ] || { echo "Version header $VERSION != readme Stable tag $STABLE" >&2; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "working tree not clean - commit first" >&2; exit 1; }

# GuardNgin installs the newest Form Vault, and FIRST is the version that it was tested with. Only a warning: test again.
FIRST=$(sed -n "s/^[[:space:]]*const FIRST = '\([^']*\)';.*/\1/p" includes/class-guardngin-vault-install.php)
NEWEST=$(curl -fsS -m 10 https://api.github.com/repos/innovative-hub-malaysia/form-vault/releases/latest | sed -n 's/.*"tag_name": *"v\{0,1\}\([^"]*\)".*/\1/p' || true)
[ -n "$NEWEST" ] || echo "WARNING: GitHub did not say which Form Vault is the newest. GuardNgin was tested with $FIRST." >&2
[ -z "$NEWEST" ] || [ "$NEWEST" = "$FIRST" ] || echo "WARNING: Form Vault $NEWEST is out, GuardNgin was tested with $FIRST. Test the installation with it, then change FIRST in includes/class-guardngin-vault-install.php." >&2

mkdir -p build
ZIP="build/$SLUG-$VERSION.zip"
rm -f "$ZIP" "$ZIP.sig" "$ZIP.info"
git archive --format=zip --prefix="$SLUG/" -o "$ZIP" HEAD
echo "built $ZIP ($(du -h "$ZIP" | cut -f1))"
unzip -l "$ZIP" | awk 'NR>3 {print $4}' | grep -q "^$SLUG/lib/plugin-update-checker/plugin-update-checker.php$" \
  || { echo "update checker missing from zip" >&2; exit 1; }

if [ "${1:-}" = "--publish" ]; then
  URGENT=""
  [ "${2:-}" != "--urgent" ] || URGENT="--urgent"
  php bin/sign-release.php "$ZIP" $URGENT
  unset GUARDNGIN_SIGNING_KEY
  [ -s "$ZIP.sig" ] && [ -s "$ZIP.info" ] || { echo "no signature" >&2; exit 1; }
  TAG="v$VERSION"
  git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || git tag -a "$TAG" -m "$TAG"
  git push origin HEAD "$TAG"
  NOTES=$(awk -v v="= $VERSION =" '$0==v {f=1; next} /^= [0-9]/ {if(f) exit} f' readme.txt)
  gh release create "$TAG" "$ZIP" "$ZIP.sig" "$ZIP.info" --title "$TAG" --notes "${NOTES:-$TAG}"
  echo "published $TAG"
fi

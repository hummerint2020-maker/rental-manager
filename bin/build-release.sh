#!/usr/bin/env bash
# PLAN T11.7: builds the installable release ZIP from the committed tree (HEAD), never from local changes.
# Usage: bin/build-release.sh [output directory, default dist/release]
# Steps: composer install (Strauss prefixes the runtime libraries into vendor-prefixed/), composer install --no-dev,
# a clean frontend build that must match the committed build/, then bin/package.sh, which copies only the runtime
# files (no tests, no frontend sources, no development tools) and checks the result. See docs/OPERATIONS.md.
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
out="${1:-$root/dist/release}"
if [[ -e "$out" ]]; then
  echo 'Release output must be a new directory; refusing to overwrite it.' >&2
  exit 1
fi
for tool in git composer npm zip unzip; do
  command -v "$tool" >/dev/null || { echo "Missing tool: $tool" >&2; exit 1; }
done
if [[ -n "$(git -C "$root" status --porcelain --untracked-files=no)" ]]; then
  echo 'Note: local changes are not included; the release is built from the last commit.' >&2
fi
commit="$(git -C "$root" rev-parse HEAD)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
git -C "$root" archive --format=tar HEAD | tar -xf - -C "$work"
cd "$work"

composer install --no-interaction --prefer-dist --no-progress
composer install --no-interaction --prefer-dist --no-progress --no-dev --no-scripts

cp -R build "$work/.committed-build"
npm --prefix frontend ci --no-audit --no-fund
npm --prefix frontend run build
if ! diff -r "$work/.committed-build" build >/dev/null; then
  echo 'The committed build/ is not the build of frontend/src; run npm --prefix frontend run build and commit build/.' >&2
  exit 1
fi

RM_BUILD_COMMIT="$commit" bash bin/package.sh "$work/package"
listing="$(unzip -Z1 "$work/package/rental-manager.zip")"
# Only the plugin's own files are checked; bundled libraries keep their own metadata files.
own_dev='^rental-manager/((tests|frontend|tools|bin|node_modules)/|(composer\.(json|lock)|package(-lock)?\.json|phpunit[^/]*)$)'
if grep -Eq "$own_dev|^rental-manager/(src|build|assets)/.*\.tsx?$" <<<"$listing"; then
  echo 'The release ZIP contains development files.' >&2
  exit 1
fi
version="$(sed -n 's/^ \* Version:[[:space:]]*//p' rental-manager.php | head -n 1 | tr -d '[:space:]')"
[[ -n "$version" ]] || { echo 'The plugin header has no Version.' >&2; exit 1; }
mkdir -p "$out"
cp "$work/package/rental-manager.zip" "$out/rental-manager-$version.zip"
(cd "$out" && sha256sum "rental-manager-$version.zip" > "rental-manager-$version.zip.sha256")
echo "Built $out/rental-manager-$version.zip from $commit."

#!/usr/bin/env bash
# Shared by the downloadable package workflow and every CI release/activation cell.
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
out="${1:-$root/dist/package}"
if [[ -e "$out" ]]; then
  echo 'Package output must be a new directory; refusing to overwrite it.' >&2
  exit 1
fi
mkdir -p "$out"
out="$(cd "$out" && pwd)"
runtime="$out/rental-manager"
mkdir -p "$runtime/vendor/woocommerce"
cd "$root"
test -f vendor-prefixed/autoload.php
test -f build/manifest.json
cp rental-manager.php "$runtime/"
cp -R src languages assets build migrations templates "$runtime/"
# Exclude resources from the staged copy only. Composer's installed libraries stay intact.
tar -cf - \
  --exclude='*/ttfonts' --exclude='*/data/font' --exclude='*/data/collations' \
  --exclude='*/data/CJKdata.php' --exclude='*/data/linebrdict*.dat' \
  --exclude='*/data/lang2fonts.css' --exclude='*/tmp' --exclude='*/mpdf/qrcode/tests' \
  vendor-prefixed | tar -xf - -C "$runtime"
# Receipt QR codes are links of at most 213 bytes at level M (MpdfQrCodes), so mpdf/qrcode needs only its level M
# tables up to version 10 and the Reed-Solomon tables they use. bin/check-package.php checks the exact list.
qr_data="$runtime/vendor-prefixed/mpdf/qrcode/data"
qr_keep=" rsc10.dat rsc16.dat rsc18.dat rsc22.dat rsc24.dat rsc26.dat "
for version in 1 2 3 4 5 6 7 8 9 10; do
  qr_keep+="modele$version.dat qrv${version}_0.dat "
done
for file in "$qr_data"/*; do
  case "$qr_keep" in
    *" $(basename "$file") "*) ;;
    *) rm -f -- "$file" ;;
  esac
done
cp -R vendor/woocommerce/action-scheduler "$runtime/vendor/woocommerce/"
find "$runtime" -name '.gitkeep' -delete
printf 'Commit: %s\n' "${RM_BUILD_COMMIT:-$(git rev-parse HEAD)}" > "$runtime/BUILD.txt"
(cd "$out" && zip -q -r rental-manager.zip rental-manager)
php "$root/bin/check-package.php" "$out"

#!/usr/bin/env bash
# Builds an installable plugin zip (dist/shop-cv-builder.zip) that already contains
# the PDF/DOCX libraries, so it can be uploaded via Plugins -> Add New -> Upload Plugin.
# Needs: php, composer, zip, rsync.
set -euo pipefail
cd "$(dirname "$0")/.."

OUT=dist/shop-cv-builder
rm -rf dist
mkdir -p "$OUT"

rsync -a \
  --exclude '/vendor' --exclude '/dist' --exclude '/bin' --exclude '.git*' \
  --exclude 'composer.lock' --exclude '/node_modules' \
  ./ "$OUT/"

( cd "$OUT" && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader )

# Trim what is not needed at run time.
find "$OUT/vendor" -type d \( -name .git -o -name .github -o -name tests -o -name test -o -name docs -o -name samples -o -name examples \) -prune -exec rm -rf {} +
find "$OUT/vendor" -type f \( -name '*.md' -o -name 'phpunit*' -o -name '.gitignore' -o -name '.gitattributes' \) -delete
if [ -d "$OUT/vendor/mpdf/mpdf/ttfonts" ]; then
  # Keep only the DejaVu fonts (mPDF fallback); the CV fonts (Lato, PT Serif) ship in /fonts.
  find "$OUT/vendor/mpdf/mpdf/ttfonts" -type f ! -name 'DejaVu*' -delete
fi

( cd dist && zip -qr shop-cv-builder.zip shop-cv-builder )
echo "Built: $(pwd)/dist/shop-cv-builder.zip ($(du -h dist/shop-cv-builder.zip | cut -f1))"

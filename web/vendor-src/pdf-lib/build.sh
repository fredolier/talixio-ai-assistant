#!/bin/sh
# Copies pdf-lib (MIT, Andrew Dillon) into web/public/vendor/pdf-lib-<version>/. The PDF reader (web/public/pdfview.js)
# loads it only when a PDF is saved: it puts the pages in their new order and turn, adds the pages of another PDF, and
# draws the annotations into the pages when asked. The ES module build, self-contained (its dependencies are inside);
# its source map line is dropped (the map is not copied). After a version change, update PDFLIB in web/public/pdfview.js.
set -e
cd "$(dirname "$0")"
npm install --no-audit --no-fund
V=$(node -p "require('pdf-lib/package.json').version")
SRC=node_modules/pdf-lib
OUT=../../public/vendor/pdf-lib-$V
rm -rf "$OUT"; mkdir -p "$OUT"
sed '/^\/\/# sourceMappingURL=/d' $SRC/dist/pdf-lib.esm.min.js > "$OUT/pdf-lib.esm.min.js"
cp $SRC/LICENSE.md "$OUT/LICENSE.md"
echo "copied $OUT"

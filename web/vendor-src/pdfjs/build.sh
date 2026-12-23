#!/bin/sh
# Copies the PDF reader of the library (PDF.js, Apache-2.0, Mozilla) into web/public/vendor/pdfjs-<version>/.
# The app has no build step: the result is committed. Only what the reader loads is copied: the library and its worker,
# the standard fonts (PDFs that do not embed theirs), the character maps (Chinese, Japanese, Korean text), the image
# decoders (JPEG 2000 and JBIG2 scans, colour profiles: wasm/ and iccs/) and, from the viewer's style sheet, only its text layer's rules
# (text_layer.css: the transparent text laid over the page, for selecting and finding words).
# The legacy build: the same library, with what it needs added for browsers a few versions old (Safari on an iPad).
# After a version change, update PDFJS in web/app/290-viewer-pdf-office.js.
set -e
cd "$(dirname "$0")"
npm install --no-audit --no-fund
V=$(node -p "require('pdfjs-dist/package.json').version")
SRC=node_modules/pdfjs-dist
OUT=../../public/vendor/pdfjs-$V
rm -rf "$OUT"; mkdir -p "$OUT"
cp $SRC/legacy/build/pdf.min.mjs $SRC/legacy/build/pdf.worker.min.mjs $SRC/LICENSE "$OUT/"
cp -r $SRC/standard_fonts "$OUT/standard_fonts"
cp -r $SRC/cmaps "$OUT/cmaps"
cp -r $SRC/iccs "$OUT/iccs"
{ echo "/* PDF.js $V, Apache-2.0 (LICENSE): the first .textLayer block of web/pdf_viewer.css, copied by web/vendor-src/pdfjs/build.sh */"
  awk '/^\.textLayer \{/{on=1} on{print} on&&/^\}/{exit}' $SRC/web/pdf_viewer.css; } > "$OUT/text_layer.css"
mkdir -p "$OUT/wasm"
cp $SRC/wasm/jbig2.wasm $SRC/wasm/jbig2_nowasm_fallback.js $SRC/wasm/openjpeg.wasm $SRC/wasm/openjpeg_nowasm_fallback.js $SRC/wasm/qcms_bg.wasm $SRC/wasm/LICENSE_* "$OUT/wasm/"
echo "copied $OUT"

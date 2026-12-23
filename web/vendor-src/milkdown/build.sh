#!/bin/sh
# Rebuilds the third-party part of the Markdown editor (Milkdown and ProseMirror, MIT) into web/public/vendor/.
# The app has no build step: the result is committed. After a version change, update MILKDOWN in web/app/300-editor.js, the
# checksums in tests/more/ui_files.php, and remove the former files.
set -e
cd "$(dirname "$0")"
npm install --no-audit --no-fund --no-package-lock
V=$(node -p "JSON.parse(require('fs').readFileSync('node_modules/@milkdown/kit/package.json')).version")
OUT=../../public/vendor/milkdown-$V
npx esbuild entry.js --bundle --format=esm --minify --legal-comments=eof --metafile=node_modules/meta.json --outfile=$OUT.js
node licences.mjs node_modules/meta.json > $OUT.LICENSE.txt
echo "built $OUT.js"

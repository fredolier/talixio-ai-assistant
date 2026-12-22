// The licence of every package in the bundle, from esbuild's list of the files it took: node licences.mjs meta.json > LICENSE.txt
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname } from 'node:path';
const dirs = new Map();
for (const file of Object.keys(JSON.parse(readFileSync(process.argv[2], 'utf8')).inputs)) {
  const dir = file.match(/^(.*node_modules\/(?:@[^/]+\/)?[^/]+)\//)?.[1];
  if (dir && existsSync(`${dir}/package.json`)) { const p = JSON.parse(readFileSync(`${dir}/package.json`, 'utf8')); dirs.set(`${p.name} ${p.version}`, [dir, p]); }
}
const texts = new Map(); // one licence text, the packages under it
for (const [name, [dir, p]] of [...dirs].sort(([a], [b]) => (a < b ? -1 : 1))) {
  const f = readdirSync(dir).find(n => /^licen[cs]e/i.test(n));
  const text = f ? readFileSync(`${dir}/${f}`, 'utf8').trim() : `Licence: ${p.license} (named in the package, without a text)`;
  texts.set(text, [...(texts.get(text) || []), name]);
}
console.log([...texts].map(([text, names]) => names.join(', ') + '\n\n' + text).join('\n\n' + '-'.repeat(80) + '\n\n'));

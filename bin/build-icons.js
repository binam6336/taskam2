#!/usr/bin/env node
/* سازندهٔ بدون وابستگی آیکون‌ها برای محیط‌های فاقد Python؛ خروجی هم‌قرارداد build-icons.py است. */
const fs = require('node:fs'), path = require('node:path');
const root = path.resolve(__dirname, '..');
const source = JSON.parse(fs.readFileSync(path.join(root, 'bin/icons/source.json'), 'utf8'));
const skipped = new Set(['fa-solid','fa-regular','fa-brands','fa-spin','fa-fw','fa-lg','fa-xs','fa-sm','fa-2x','fa-spin-reverse','fa-pulse']);
const used = new Set();
function scan(directory) {
  for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
    const file = path.join(directory, entry.name);
    if (entry.isDirectory()) scan(file);
    else if (/\.(php|js)$/.test(entry.name)) for (const icon of fs.readFileSync(file, 'utf8').match(/fa-[a-z0-9]+(?:-[a-z0-9]+)*/g) || []) if (!skipped.has(icon)) used.add(icon);
  }
}
for (const directory of ['app','laravel/app','laravel/resources/views','config','public/assets/js']) scan(path.join(root, directory));
const missing = [...used].filter(name => !source[name.slice(3)]).sort();
if (missing.length) throw Error('بدون نگاشت در bin/icons/source.json: ' + missing.join(' '));
const quote = value => [...Buffer.from(value)].map(byte => /[A-Za-z0-9_~ /:=.,-]/.test(String.fromCharCode(byte)) ? String.fromCharCode(byte) : '%' + byte.toString(16).toUpperCase().padStart(2, '0')).join('');
const out = [
  '/* Karlix icons (v7.16) — ساخته‌شده با bin/build-icons.py از bin/icons/source.json؛ دستی ویرایش نکنید. Lucide: ISC. */',
  '.fa, .fa-solid, .fa-regular, .fa-brands { display: inline-block; width: 1em; height: 1em; flex: none; font-style: normal; line-height: 1; vertical-align: -.14em; }',
  '.fa::before, .fa-solid::before, .fa-regular::before, .fa-brands::before { content: ""; display: block; width: 100%; height: 100%; background: currentColor; -webkit-mask: var(--kx-ic) center / contain no-repeat; mask: var(--kx-ic) center / contain no-repeat; }',
  '.fa-spin { animation: kx-spin 1s linear infinite; } @keyframes kx-spin { to { transform: rotate(360deg); } }',
  '@media (prefers-reduced-motion: reduce) { .fa-spin { animation-duration: 3s; } }',
  '@media (forced-colors: active) { .fa::before, .fa-solid::before, .fa-regular::before, .fa-brands::before { background: CanvasText; } }',
];
for (const name of Object.keys(source).sort()) {
  const svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#000" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + source[name].svg + '</svg>';
  out.push(`.fa-${name} { --kx-ic: url("data:image/svg+xml,${quote(svg)}"); }`);
}
fs.writeFileSync(path.join(root, 'public/assets/css/kx-icons.css'), out.join('\n') + '\n');
console.log(`kx-icons.css: ${Object.keys(source).length} icons; used in code: ${used.size}`);

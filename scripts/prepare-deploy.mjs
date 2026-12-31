#!/usr/bin/env node
/**
 * Build the Hostinger deploy bundle.
 *
 * Live layout (Hostinger shared hosting, document root = public_html):
 *   - application folders (app/, config/, database/, bin/) sit in public_html
 *   - the contents of local public/ sit directly in public_html (merged root)
 *   - public/index.php is adapted to boot from the merged root
 *
 * The bundle is uploaded additively (no --delete), so live-only files such as
 * config/.env, storage/*, uploads/payments/* and server-managed product images
 * are never overwritten or removed.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const dist = path.join(root, 'deploy-dist');

const fail = (message) => {
  console.error(`prepare-deploy: ${message}`);
  process.exit(1);
};

const copy = (relSrc, relDest = relSrc) => {
  const src = path.join(root, relSrc);
  const dest = path.join(dist, relDest);
  if (!fs.existsSync(src)) fail(`missing source path: ${relSrc}`);
  fs.mkdirSync(path.dirname(dest), { recursive: true });
  fs.cpSync(src, dest, { recursive: true });
};

fs.rmSync(dist, { recursive: true, force: true });
fs.mkdirSync(dist, { recursive: true });

/* ---------------------------------------------------------- app files -- */
copy('app');
copy('bin');
copy('database');
copy('routes.php');
copy('config/config.php');
copy('config/.env.example');

/* ------------------------------------------- public/ -> document root -- */
const pub = path.join(root, 'public');
copy('public/.htaccess', '.htaccess');
copy('public/assets', 'assets');
copy('public/img', 'img');
copy('public/video', 'video');

// Never bundle runtime uploads (payment screenshots are private and live-only).
// public/uploads is intentionally skipped; the remote uploads/payments folder
// is created by the deploy step without touching existing files.

let front = fs.readFileSync(path.join(pub, 'index.php'), 'utf8');
const replacements = [
  ["require __DIR__ . '/../app/bootstrap.php';", "require __DIR__ . '/app/bootstrap.php';"],
  ["require __DIR__ . '/../routes.php';", "require __DIR__ . '/routes.php';"],
];
for (const [from, to] of replacements) {
  if (!front.includes(from)) fail(`public/index.php no longer contains expected line: ${from}`);
  front = front.replace(from, to);
}
if (front.includes('/../')) fail('public/index.php still contains ../ after adaptation');
fs.writeFileSync(path.join(dist, 'index.php'), front, 'utf8');

/* -------------------------------------------------------------- guards -- */
const forbidden = [
  'config/.env',
  'storage',
  'uploads',
  'deploy-dist',
  '.git',
  '.github',
  'node_modules',
];
for (const rel of forbidden) {
  if (fs.existsSync(path.join(dist, rel))) fail(`bundle must not contain ${rel}`);
}

const required = ['index.php', '.htaccess', 'assets/css/app.css', 'app/bootstrap.php', 'routes.php'];
for (const rel of required) {
  if (!fs.existsSync(path.join(dist, rel))) fail(`bundle missing required file: ${rel}`);
}

console.log(`Deploy bundle ready: ${dist}`);

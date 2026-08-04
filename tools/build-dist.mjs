#!/usr/bin/env node

import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const version = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8')).version;
const slug = 'mainwp-mcp-bridge';
const staging = fs.mkdtempSync(path.join(os.tmpdir(), 'mainwp-mcp-bridge-build-'));
const packageRoot = path.join(staging, slug);
const dist = path.join(root, 'dist');
const target = path.join(dist, `${slug}-${version}.zip`);
const include = [
  'mainwp-mcp-plugin.php',
  'includes',
  'generated',
  'assets',
  'vendor/yahnis-elsts/plugin-update-checker',
  'README.md',
  'readme.txt',
  'LICENSE.txt',
  'THIRD-PARTY-NOTICES.md',
];

const copy = relative => {
  const source = path.join(root, relative);
  if (!fs.existsSync(source)) throw new Error(`Required distribution file is missing: ${relative}`);
  fs.cpSync(source, path.join(packageRoot, relative), { recursive: true });
};

try {
  fs.mkdirSync(packageRoot, { recursive: true });
  for (const item of include) copy(item);
  fs.rmSync(
    path.join(packageRoot, 'vendor/yahnis-elsts/plugin-update-checker/composer.json'),
    { force: true },
  );
  fs.mkdirSync(dist, { recursive: true });
  if (fs.existsSync(target)) fs.rmSync(target);

  if (process.platform === 'win32') {
    // bsdtar writes portable forward-slash ZIP entry names. PowerShell's
    // Compress-Archive writes backslashes on Windows, which Linux unzip tools
    // can interpret as literal filename characters inside WordPress hosting.
    execFileSync('tar.exe', ['-a', '-c', '-f', target, slug], { cwd: staging, stdio: 'inherit' });
  } else {
    execFileSync('zip', ['-q', '-r', target, slug], { cwd: staging, stdio: 'inherit' });
  }

  const bytes = fs.readFileSync(target);
  console.log(JSON.stringify({ file: target, bytes: bytes.length, sha256: crypto.createHash('sha256').update(bytes).digest('hex').toUpperCase(), included: include }, null, 2));
} finally {
  fs.rmSync(staging, { recursive: true, force: true });
}

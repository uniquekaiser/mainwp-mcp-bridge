#!/usr/bin/env node

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const requested = (process.argv[2] ?? '').replace(/^v/, '');
if (!/^\d+\.\d+\.\d+$/.test(requested)) {
  throw new Error('Usage: node tools/release-notes.mjs <version> [changelog]');
}

const changelogFile = path.resolve(root, process.argv[3] ?? 'CHANGELOG.md');
const changelog = fs.readFileSync(changelogFile, 'utf8');
const heading = new RegExp(`^## \\[${requested.replace(/\./g, '\\.')}\\](?: - .+)?$`, 'm');
const match = heading.exec(changelog);
if (!match) throw new Error(`CHANGELOG.md has no ${requested} release.`);

const bodyStart = match.index + match[0].length;
const remainder = changelog.slice(bodyStart);
const nextHeading = remainder.search(/^## /m);
const versionBody = nextHeading === -1 ? remainder : remainder.slice(0, nextHeading);
const references = versionBody.search(/^\[\d+\.\d+\.\d+\]:/m);
const body = (references === -1 ? versionBody : versionBody.slice(0, references)).trim();
if (!body || !body.split('\n').some(line => /^- \[(?:NEW|IMPROVE|FIX|SECURITY|COMPAT|DEPRECATE|REMOVE|DEV|TRANSLATIONS)\]/.test(line))) {
  throw new Error(`CHANGELOG.md ${requested} release has no categorized notes.`);
}

process.stdout.write(`## ${requested}\n\n${body}\n`);

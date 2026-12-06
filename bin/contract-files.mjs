// Shared by sync-contract.mjs and check-contract.mjs: which files make up the pinned contract, and their hashes.
import { createHash } from 'node:crypto';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

// The parts of the capstan-contract repository that are copied into contract/.
export const PARTS = [
  'README.md',
  'CHANGELOG.md',
  'RULES.md',
  'package.json',
  'package-lock.json',
  'redocly.yaml',
  'tsconfig.json',
  'vitest.config.ts',
  'openapi',
  'registry',
  'schemas',
  'scripts',
  'tests',
];

// Files inside contract/ that the copy does not own.
const OWN = new Set(['VERSION', 'MANIFEST.sha256']);

/** Every file under a folder, as sorted paths relative to it. */
export function walk(dir, base = dir) {
  const out = [];
  for (const name of readdirSync(dir).sort()) {
    if (name === 'node_modules' || name === '.DS_Store') continue;
    const full = join(dir, name);
    if (statSync(full).isDirectory()) out.push(...walk(full, base));
    else out.push(relative(base, full).split('\\').join('/'));
  }
  return out;
}

/** The manifest of a contract folder: one "<sha256>  <path>" line for each file. */
export function manifest(contractDir) {
  return walk(contractDir)
    .filter((path) => !OWN.has(path))
    .map((path) => `${createHash('sha256').update(readFileSync(join(contractDir, path))).digest('hex')}  ${path}`)
    .join('\n') + '\n';
}

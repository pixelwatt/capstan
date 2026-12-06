#!/usr/bin/env node
// Copies the contract from a checkout of the capstan-contract repository into contract/.
//
//   node bin/sync-contract.mjs ../capstan-contract           pin whatever that checkout holds
//   node bin/sync-contract.mjs ../capstan-contract v0.1.0     fail unless the checkout is at that tag
//
// It writes contract/VERSION and contract/MANIFEST.sha256, then check-contract.mjs holds contract/ to the manifest.
// This is the only way contract/ changes. Run generate-records.mjs afterwards.
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { PARTS, manifest, walk } from './contract-files.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const target = join(root, 'contract');
const [sourceArg, wantedTag] = process.argv.slice(2);

if (!sourceArg) {
  console.error('Usage: node bin/sync-contract.mjs <path to a capstan-contract checkout> [tag]');
  process.exit(2);
}
const source = resolve(sourceArg);
if (!existsSync(join(source, 'RULES.md')) || !existsSync(join(source, 'openapi'))) {
  console.error(`${source} does not look like a capstan-contract checkout.`);
  process.exit(2);
}

/** Runs git in the source checkout. Returns null when git fails, as it does for a folder with no commits. */
const git = (...args) => {
  try {
    return execFileSync('git', ['-C', source, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
  } catch {
    return null;
  }
};

const tag = git('describe', '--tags', '--exact-match');
const clean = git('status', '--porcelain') === '';
if (wantedTag && (tag !== wantedTag || !clean)) {
  console.error(`The checkout is not a clean copy of ${wantedTag}. It is ${tag ? `at ${tag}` : 'not at a tag'}${clean ? '' : ' and has uncommitted changes'}.`);
  process.exit(1);
}

// A tagged, clean checkout pins that tag. Anything else is a draft, named after the version in package.json.
const version = tag && clean
  ? tag.replace(/^v/, '')
  : `${JSON.parse(readFileSync(join(source, 'package.json'), 'utf8')).version}-draft`;

/** Every file of one part, as paths relative to the folder that holds the part. */
const filesOf = (base, part) => {
  if (!existsSync(join(base, part))) return [];
  return statSync(join(base, part)).isDirectory() ? walk(join(base, part)).map((file) => `${part}/${file}`) : [part];
};

// Files are written one by one and only stale ones are removed, so a second run changes nothing it does not have to.
for (const part of PARTS) {
  const wanted = filesOf(source, part);
  if (!wanted.length) {
    console.error(`The checkout has no ${part}.`);
    process.exit(1);
  }
  for (const file of wanted) {
    mkdirSync(dirname(join(target, file)), { recursive: true });
    writeFileSync(join(target, file), readFileSync(join(source, file)));
  }
  for (const file of filesOf(target, part)) {
    if (!wanted.includes(file)) rmSync(join(target, file));
  }
}
writeFileSync(join(target, 'VERSION'), `${version}\n`);
writeFileSync(join(target, 'MANIFEST.sha256'), manifest(target));

console.log(`contract/ now holds ${version}. Run "npm run records" next, then "npm run check:contract".`);

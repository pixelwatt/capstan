#!/usr/bin/env node
// Checks the list of contract test files the WordPress site cannot pass yet. It needs no WordPress.
//
//   node bin/check-not-yet-served.mjs           Every path on the list is a contract test file, once.
//   node bin/check-not-yet-served.mjs <base>    And nothing was added to the list since <base>, a git
//                                               ref such as origin/main. The list only shrinks: a
//                                               path may be added only for a test file that is new
//                                               to the contract since <base>.
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { walk } from './contract-files.mjs';
import { LIST, grown, listProblems, parseList } from './not-yet-served.mjs';
import { root } from './wp-env.mjs';

const isTestFile = (path) => path.startsWith('tests/') && path.endsWith('.test.ts');

/** A git command's output, or null when git answers that the thing asked for does not exist. */
function git(args) {
  try {
    return execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
  } catch {
    return null;
  }
}

const problems = [];

if (!existsSync(join(root, LIST))) {
  console.error(`${LIST} is missing. An empty list is a file with no paths in it.`);
  process.exit(1);
}
const now = parseList(readFileSync(join(root, LIST), 'utf8'));
problems.push(...listProblems(now, walk(join(root, 'contract')).filter(isTestFile)));

const base = process.argv[2];
if (base) {
  if (git(['rev-parse', '--verify', '--quiet', `${base}^{commit}`]) === null) {
    console.error(`${base} is not a commit this checkout has. Fetch it first.`);
    process.exit(1);
  }
  const listBefore = git(['show', `${base}:${LIST}`]);
  const treeBefore = git(['ls-tree', '-r', '--name-only', base, '--', 'contract/tests']) ?? '';
  const filesBefore = treeBefore
    .split('\n')
    .filter((path) => path.startsWith('contract/'))
    .map((path) => path.slice('contract/'.length))
    .filter(isTestFile);

  for (const path of grown({ now, before: listBefore === null ? null : parseList(listBefore), filesBefore })) {
    problems.push(`${path} was added to the list since ${base}. The list only shrinks.`);
  }
}

if (problems.length > 0) {
  console.error(`${LIST}:`);
  for (const problem of problems) console.error(`  ${problem}`);
  process.exit(1);
}
console.log(`${LIST}: ${now.length} contract test file${now.length === 1 ? '' : 's'} not yet served${base ? `, and none added since ${base}` : ''}.`);

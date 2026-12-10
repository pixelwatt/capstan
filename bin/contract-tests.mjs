#!/usr/bin/env node
// Runs the contract tests against the local WordPress that wp-env started: `npm run contract:test`.
//
//   1. Resets the site to the known set of callers and records (bin/reset-site.mjs).
//   2. Starts a session for each caller, and checks that WordPress accepts it.
//   3. Runs the contract's own suite over HTTP, starting at the site's discovery address.
//   4. Holds the result to tests/contract/not-yet-served.txt (bin/not-yet-served.mjs).
//
// It ends with a status other than 0 when a test file that should pass does not, when a file on the
// list passes, or when a file that is not on the list ran no test.
import { spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, relative } from 'node:path';
import { walk } from './contract-files.mjs';
import { LIST, judge, parseList } from './not-yet-served.mjs';
import { resetSite } from './reset-site.mjs';
import { root, wp, wpJson } from './wp-env.mjs';

const contract = join(root, 'contract');

function stop(message) {
  console.error(message);
  process.exit(1);
}

const vitest = join(contract, 'node_modules', '.bin', 'vitest');
if (!existsSync(vitest)) stop("The contract's tools are not installed. Run: npm --prefix contract ci");
if (!existsSync(join(root, LIST))) stop(`${LIST} is missing. An empty list is a file with no paths in it.`);

const listed = parseList(readFileSync(join(root, LIST), 'utf8'));
const files = walk(contract).filter((path) => path.startsWith('tests/') && path.endsWith('.test.ts'));

let known;
let home;
let callers;
try {
  known = resetSite();
  home = wp(['option', 'get', 'home']).replace(/\/$/, '');
  callers = wpJson(['capstan-test', 'callers']);
} catch (error) {
  stop(error.message);
}
console.log(`The site is reset. Callers: ${known.callers.join(', ') || 'none'}. Known records: ${Object.keys(known.records).join(', ') || 'none'}.`);

/*
 * Each caller's session is tried once against WordPress itself, so that a harness that hands out
 * sessions WordPress does not accept fails here, by name, and not as a hundred refused requests.
 * The contract's test client cannot send a session yet, so the headers go no further for now.
 */
for (const name of known.callers) {
  const headers = callers[name];
  if (!headers) stop(`The callers command gave no session for ${name}.`);
  const reply = await fetch(`${home}/wp-json/wp/v2/users/me`, { headers });
  if (reply.status !== 200) stop(`WordPress did not accept the session of ${name}: it answered ${reply.status}.`);
}

// Rule 1 of the contract: every client starts at discovery. Each known record's id travels by its name.
const env = { ...process.env, CAPSTAN_DISCOVERY_URL: `${home}/wp-json/capstan/v1/discovery` };
for (const [name, id] of Object.entries(known.records)) env[`CAPSTAN_${name.toUpperCase()}`] = id;

const scratch = mkdtempSync(join(tmpdir(), 'capstan-contract-'));
const report = join(scratch, 'report.json');
const run = spawnSync(vitest, ['run', '--reporter=default', '--reporter=json', `--outputFile.json=${report}`], {
  cwd: contract,
  env,
  stdio: 'inherit',
});
if (run.error) stop(run.error.message);
if (!existsSync(report)) stop('The contract tests left no report, so nothing is known about the run.');

const results = new Map();
for (const file of JSON.parse(readFileSync(report, 'utf8')).testResults ?? []) {
  const tests = file.assertionResults ?? [];
  const passed = tests.filter((test) => test.status === 'passed').length;
  const failed = tests.filter((test) => test.status === 'failed').length;
  results.set(relative(contract, file.name).split('\\').join('/'), {
    passed,
    failed,
    // A file that could not be loaded is reported as failed, with no test in it.
    broken: file.status === 'failed' && failed === 0,
  });
}
rmSync(scratch, { recursive: true, force: true });

console.log('');
for (const path of files) {
  const result = results.get(path) ?? { passed: 0, failed: 0, broken: false };
  const state = result.broken ? 'could not run' : `${result.passed} passed, ${result.failed} failed`;
  console.log(`  ${listed.includes(path) ? 'not yet served' : 'served        '}  ${path}: ${state}`);
}

const problems = judge({ listed, files, results });
if (problems.length > 0) {
  console.error('\nThe contract tests do not hold:');
  for (const problem of problems) console.error(`  ${problem}`);
  process.exit(1);
}
console.log(`\nThe contract tests hold: ${files.length - listed.length} of ${files.length} files served, and ${listed.length} on ${LIST}.`);

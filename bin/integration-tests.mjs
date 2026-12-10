#!/usr/bin/env node
// Runs the integration suite inside the WordPress that wp-env started, and fails when no test ran.
//
//   node bin/integration-tests.mjs <the PHPUnit command, as it is run inside the container>
//
// package.json gives the command: `npm run test:integration:single` and `:multisite`.
//
// PHPUnit's own status is not enough. When something ends the request while WordPress loads, as
// WordPress does when it redirects to its installer, PHP stops with status 0 before PHPUnit has run
// a test, and the run looks green. So PHPUnit is asked for a report, and the run passes only when
// the report exists and says that at least one test ran.
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { root } from './wp-env.mjs';

/** Where wp-env mounts tests/ and vendor/, below WordPress's own folder. */
const MOUNT = 'wp-content/capstan-tests';

/**
 * What is wrong with a run of the suite.
 *
 * @param {object} run
 * @param {number|null} run.status The status PHPUnit ended with, as wp-env passed it on.
 * @param {string|null} run.report The JUnit report PHPUnit wrote, or null when it wrote none.
 * @returns {string[]} One message for each problem. An empty list means the run may pass.
 */
export function runProblems({ status, report }) {
  if (status !== 0) return [`The integration suite ended with status ${status}.`];
  if (report === null) {
    return ['The integration suite ended with status 0 and left no report, so no test ran. Something ended the request while WordPress loaded.'];
  }

  // The first <testsuite> is the whole run: PHPUnit totals the ones inside it there.
  const whole = report.match(/<testsuite\b[^>]*>/)?.[0] ?? '';
  const count = (name) => {
    const found = whole.match(new RegExp(`\\s${name}="(\\d+)"`));
    return found ? Number(found[1]) : null;
  };
  // PHPUnit writes a report with no suite in it when it found no test to run.
  if (whole === '') return ['No test ran: the report holds no test.'];
  const tests = count('tests');
  if (tests === null) return ["The integration suite's report could not be read, so it is not known that any test ran."];

  // A skipped test did not run. A run in which every test is skipped has shown nothing.
  const ran = tests - (count('skipped') ?? 0);
  if (ran < 1) return [`No test ran: the report counts ${tests} tests, and every one was skipped.`];
  return [];
}

/** Runs the command in the WordPress container, with a report, and returns what is wrong with the run. */
export function runSuite(command) {
  const kind = command.includes('WP_MULTISITE=1') ? 'multisite' : 'single';
  // tests/ is mounted in the container, so a report written below it there is this file here.
  const report = join('tests', '.reports', `integration-${kind}.xml`);
  mkdirSync(join(root, 'tests', '.reports'), { recursive: true });
  // A report left by an earlier run must not answer for this one.
  rmSync(join(root, report), { force: true });

  const run = spawnSync('npx', ['wp-env', 'run', 'cli', `--env-cwd=${MOUNT}`, ...command, '--log-junit', report], {
    cwd: root,
    stdio: 'inherit',
  });
  if (run.error) throw run.error;

  return runProblems({
    status: run.status,
    report: existsSync(join(root, report)) ? readFileSync(join(root, report), 'utf8') : null,
  });
}

// Only when this file is the script that was run, and not when a test imports it.
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const command = process.argv.slice(2);
  if (command.length === 0) {
    console.error('Give the PHPUnit command to run inside the container. See the test:integration scripts in package.json.');
    process.exit(1);
  }
  const problems = runSuite(command);
  for (const problem of problems) console.error(problem);
  process.exit(problems.length === 0 ? 0 : 1);
}

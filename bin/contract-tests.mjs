#!/usr/bin/env node
// Runs the contract tests against the local WordPress that wp-env started: `npm run contract:test`.
//
//   1. Resets the site to the known set of callers and records (bin/reset-site.mjs).
//   2. Starts a session for each caller, and checks that WordPress accepts it.
//   3. Runs the contract's own suite over HTTP, starting at the site's discovery address. The test
//      files that are not on the list run on their own, and Vitest has to end that run with
//      status 0. The files on the list run apart, where a failing test is what the list says.
//   4. Holds the result to tests/contract/not-yet-served.txt (bin/not-yet-served.mjs).
//
// It ends with status 1 when a test file that should pass does not, when Vitest reports anything
// wrong in those files that is not a failing test, such as an error outside a test, when a file on
// the list passes, or when a file that is not on the list ran no test.
//
//   node bin/contract-tests.mjs --list <file>    Holds the run to another list. For a test of this
//                                                script. CI and `npm run contract:test` give none.
import { spawnSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, relative, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { walk } from './contract-files.mjs';
import { LIST, judge, parseList } from './not-yet-served.mjs';
import { resetSite } from './reset-site.mjs';
import { root, wp, wpJson } from './wp-env.mjs';

const contract = join(root, 'contract');

/**
 * Runs the contract tests and says what is wrong with the run.
 *
 * Everything outside this function is handed to it, so that a test can stand in for the site and
 * for Vitest.
 *
 * @param {object} run
 * @param {string[]} run.listed The paths on the list, relative to contract/.
 * @param {string[]} run.files  Every contract test file, relative to contract/.
 * @param {object} run.site     The site under test:
 *        reset() puts it back to the known set and returns `{ callers: string[], records: {} }`;
 *        home() is its address; callers() gives each caller's request headers, by name;
 *        accepts(home, headers) is the status WordPress answers a request with those headers.
 * @param {(paths: string[], env: object) => {status: number|null, results: Map|null}} run.vitest
 *        Runs the named test files with these variables. `results` has, for each file that ran,
 *        `{ passed, failed, broken }`, and is null when the run left no report.
 * @param {(line: string) => void} [run.say] Where progress goes.
 * @returns {Promise<string[]>} One message for each problem. An empty list means the build may pass.
 */
export async function contractTests({ listed, files, site, vitest, say = console.log }) {
  const known = site.reset();
  const home = site.home();
  const callers = site.callers();
  say(`The site is reset. Callers: ${known.callers.join(', ') || 'none'}. Known records: ${Object.keys(known.records).join(', ') || 'none'}.`);

  /*
   * Each caller's session is tried once against WordPress itself, so that a harness that hands out
   * sessions WordPress does not accept fails here, by name, and not as a hundred refused requests.
   * The contract's test client cannot send a session yet, so the headers go no further for now.
   */
  for (const name of known.callers) {
    const headers = callers[name];
    if (!headers) return [`The callers command gave no session for ${name}.`];
    const status = await site.accepts(home, headers);
    if (status !== 200) return [`WordPress did not accept the session of ${name}: it answered ${status}.`];
  }

  // Rule 1 of the contract: every client starts at discovery. Each known record's id travels by its name.
  const env = { ...process.env, CAPSTAN_DISCOVERY_URL: `${home}/wp-json/capstan/v1/discovery` };
  for (const [name, id] of Object.entries(known.records)) env[`CAPSTAN_${name.toUpperCase()}`] = id;

  const problems = [];
  const results = new Map();
  const served = files.filter((path) => !listed.includes(path));
  const notYet = files.filter((path) => listed.includes(path));

  /*
   * The files that should pass run on their own, and Vitest's own status decides. Vitest fails a
   * run for more than a failing test: an error outside a test, such as a promise a test started and
   * did not wait for, fails it while every test in the report passed.
   */
  if (served.length > 0) {
    const run = vitest(served, env);
    if (run.results === null) {
      problems.push('The contract test files that are not on the list left no report, so nothing is known about them.');
    } else {
      for (const [path, result] of run.results) results.set(path, result);
    }
    if (run.status !== 0) {
      problems.push(`Vitest ended with status ${run.status} on the contract test files that are not on the list.`);
    }
  }

  // On the list a failing test is expected, so Vitest's status says nothing here. The report does.
  if (notYet.length > 0) {
    const run = vitest(notYet, env);
    if (run.results === null) {
      problems.push('The contract test files on the list left no report, so it is not known whether one of them passes.');
    } else {
      for (const [path, result] of run.results) results.set(path, result);
    }
  }

  say('');
  for (const path of files) {
    const result = results.get(path) ?? { passed: 0, failed: 0, broken: false };
    const state = result.broken ? 'could not run' : `${result.passed} passed, ${result.failed} failed`;
    say(`  ${listed.includes(path) ? 'not yet served' : 'served        '}  ${path}: ${state}`);
  }

  return [...problems, ...judge({ listed, files, results })];
}

/** The real site, through wp-env. */
const realSite = {
  reset: resetSite,
  home: () => wp(['option', 'get', 'home']).replace(/\/$/, ''),
  callers: () => wpJson(['capstan-test', 'callers']),
  accepts: async (home, headers) => (await fetch(`${home}/wp-json/wp/v2/users/me`, { headers })).status,
};

/** The real Vitest, from the contract's own tools. */
function realVitest(paths, env) {
  const scratch = mkdtempSync(join(tmpdir(), 'capstan-contract-'));
  const report = join(scratch, 'report.json');
  try {
    const run = spawnSync(
      join(contract, 'node_modules', '.bin', 'vitest'),
      ['run', ...paths, '--reporter=default', '--reporter=json', `--outputFile.json=${report}`],
      { cwd: contract, env, stdio: 'inherit' },
    );
    if (run.error) throw run.error;
    if (!existsSync(report)) return { status: run.status, results: null };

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
    return { status: run.status, results };
  } finally {
    rmSync(scratch, { recursive: true, force: true });
  }
}

/**
 * The whole script, but for the exit itself.
 *
 * @param {string[]} argv The arguments after the script's name.
 * @param {object} [parts] Stand-ins for the site and for Vitest, for a test.
 * @returns {Promise<number>} The status to end with: 0 when the contract tests hold, and 1 otherwise.
 */
export async function main(argv, { site = realSite, vitest = realVitest, say = console.log, complain = console.error } = {}) {
  let list = join(root, LIST);
  if (argv.length === 2 && argv[0] === '--list') {
    list = resolve(argv[1]);
  } else if (argv.length > 0) {
    complain('The only argument is --list <file>.');
    return 1;
  }

  if (vitest === realVitest && !existsSync(join(contract, 'node_modules', '.bin', 'vitest'))) {
    complain("The contract's tools are not installed. Run: npm --prefix contract ci");
    return 1;
  }
  if (!existsSync(list)) {
    complain(`${relative(root, list)} is missing. An empty list is a file with no paths in it.`);
    return 1;
  }

  const listed = parseList(readFileSync(list, 'utf8'));
  const files = walk(contract).filter((path) => path.startsWith('tests/') && path.endsWith('.test.ts'));

  let problems;
  try {
    problems = await contractTests({ listed, files, site, vitest, say });
  } catch (error) {
    complain(error.message);
    return 1;
  }

  if (problems.length > 0) {
    complain('\nThe contract tests do not hold:');
    for (const problem of problems) complain(`  ${problem}`);
    return 1;
  }
  say(`\nThe contract tests hold: ${files.length - listed.length} of ${files.length} files served, and ${listed.length} on ${relative(root, list)}.`);
  return 0;
}

// Only when this file is the script that was run, and not when a test imports it.
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  process.exit(await main(process.argv.slice(2)));
}

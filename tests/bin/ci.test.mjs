// What the PHP suites cannot see of the brief's first, second and fourth rules: that the scripts run
// the integration suite once on a single site and once as a network, and that CI runs it, the reset
// and the contract tests for every pair the matrix gives, and fails the build when any job fails.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { parse } from 'yaml';

const scripts = JSON.parse(readFileSync(new URL('../../package.json', import.meta.url), 'utf8')).scripts;
const workflow = parse(readFileSync(new URL('../../.github/workflows/ci.yml', import.meta.url), 'utf8'));
const runs = (job) => workflow.jobs[job].steps.map((step) => step.run ?? '').join('\n');

test('the multisite run asks for a network, and the single-site run does not', () => {
  assert.match(scripts['test:integration:multisite'], /\bWP_MULTISITE=1\b/);
  assert.doesNotMatch(scripts['test:integration:single'], /WP_MULTISITE=1/);
  for (const name of ['test:integration:single', 'test:integration:multisite']) {
    assert.match(scripts[name], /tests\/php\/Integration\/phpunit\.xml\.dist/, name);
  }
});

// wp-env cannot run two commands at once in one folder: each rewrites its cache file, and a command
// that reads it mid-write fails or leaves the site needing \`wp-env start\`. node --test runs test
// files side by side unless told otherwise, so a script that runs more than one test file that
// reaches the site must run them one at a time. Second review of #22, finding 1.
//
// Third review of #22, follow-up 1: node takes the last --test-concurrency it is given, so every one
// must be 1, and && runs one command after another, so only a lone & sends a command to the
// background.

/**
 * Why a script could run two site test files at once, or null when it cannot.
 *
 * @param {string} script The npm script.
 */
function runsTogether(script) {
  if (/(?<!&)&(?!&)/.test(script)) return 'A command runs in the background beside another.';
  for (const flag of script.matchAll(/--test-concurrency(?:[= ]+(\S*))?/g)) {
    if (flag[1] !== '1') return `${flag[0]}: node --test is held to one file at a time only by --test-concurrency=1.`;
  }
  for (const command of script.split(/&&|\|\||;|\|/)) {
    const files = command.match(/\S+\.test\.mjs/g) ?? [];
    if (/\bnode\b[^]*--test\b/.test(command) && files.length > 1 && !/--test-concurrency[= ]+1\b/.test(command)) {
      return `${command.trim()}: it runs ${files.length} test files and does not hold them to one at a time.`;
    }
  }
  return null;
}

test('a script whose site tests could run side by side is caught, and one that runs them in turn is not', () => {
  // The two cases of the third review, and the forms around them.
  const together = [
    'node --test --test-concurrency=1 --test-concurrency=4 a.test.mjs b.test.mjs',
    'node --test --test-concurrency=4 --test-concurrency=1 --test-concurrency=2 a.test.mjs b.test.mjs',
    'node --test --test-concurrency 2 a.test.mjs b.test.mjs',
    'node --test a.test.mjs b.test.mjs',
    'node --test --test-concurrency=1 a.test.mjs & node --test --test-concurrency=1 b.test.mjs',
    'node --test --test-concurrency=1 a.test.mjs b.test.mjs & wait',
    'node --test --test-concurrency=1 a.test.mjs && node --test b.test.mjs c.test.mjs',
  ];
  const inTurn = [
    'node --test --test-concurrency=1 a.test.mjs b.test.mjs',
    'node --test --test-concurrency 1 a.test.mjs b.test.mjs',
    'node --test --test-concurrency=1 a.test.mjs && node --test --test-concurrency=1 b.test.mjs',
    'node --test a.test.mjs && node --test b.test.mjs',
    'CAPSTAN_SITE_TEST=1 node --test --test-concurrency=1 a.test.mjs b.test.mjs',
  ];
  for (const script of together) assert.ok(runsTogether(script), `Caught: ${script}`);
  for (const script of inTurn) assert.equal(runsTogether(script), null, `Allowed: ${script}`);
});

test('the site tests run one file at a time, because wp-env cannot run two commands at once', () => {
  const script = scripts['test:site'];
  assert.ok(script, 'npm run test:site exists.');
  const files = script.match(/\S+\.test\.mjs/g) ?? [];
  assert.ok(files.length > 0, 'It names its test files.');
  for (const file of files) {
    assert.match(readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8'), /CAPSTAN_SITE_TEST/, `${file} runs only under test:site.`);
  }
  assert.equal(runsTogether(script), null);
});

// Follow-up 4 of the first review of #25: a site test file left off test:site is skipped everywhere,
// so its request to the running site is made nowhere, and test:bin stays green.
test('every test file that runs only under test:site is named in test:site', () => {
  const named = new Set(scripts['test:site'].match(/\S+\.test\.mjs/g) ?? []);
  const folder = new URL('./', import.meta.url);
  const siteFiles = readdirSync(folder)
    .filter((file) => file.endsWith('.test.mjs'))
    // The gate itself, which skips a test unless test:site set it, and not a mention of it.
    .filter((file) => /process\.env\.CAPSTAN_SITE_TEST\b/.test(readFileSync(new URL(file, folder), 'utf8')))
    .map((file) => `tests/bin/${file}`);
  assert.ok(siteFiles.length >= 3, `The reset, the runner and the refusal at least: ${siteFiles.join(', ')}`);
  for (const file of siteFiles) assert.ok(named.has(file), `${file} is in test:site.`);
});

test('no test in a site test file asks to run beside another', () => {
  for (const file of scripts['test:site'].match(/\S+\.test\.mjs/g) ?? []) {
    assert.doesNotMatch(readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8'), /concurrency\s*:/, file);
  }
});

test('npm run test:integration runs both', () => {
  assert.match(scripts['test:integration'], /test:integration:single/);
  assert.match(scripts['test:integration'], /test:integration:multisite/);
});

test('the WordPress job runs, for each pair of the matrix, the integration suite of its kind of site, the reset and the contract tests', () => {
  const job = workflow.jobs.wordpress;
  assert.equal(job.needs, 'matrix');
  assert.match(String(job.strategy.matrix), /needs\.matrix\.outputs\.matrix/);
  assert.equal(job.strategy['fail-fast'], false);
  const steps = runs('wordpress');
  assert.match(steps, /npm run "test:integration:\$SITE"/);
  assert.match(steps, /npm run test:site/);
  assert.match(steps, /npm run contract:test/);
  assert.ok(job.steps.every((step) => step['continue-on-error'] !== true), 'No step may fail quietly.');
});

test('the matrix job prints the matrix from bin/ci-matrix.mjs', () => {
  assert.match(runs('matrix'), /node bin\/ci-matrix\.mjs/);
});

test('the Contract job runs these tests', () => {
  assert.match(runs('contract'), /npm run test:bin/);
});

test('every job is in the needs of CI passed, which fails unless each succeeded', () => {
  const others = Object.keys(workflow.jobs).filter((name) => name !== 'passed');
  assert.deepEqual([...workflow.jobs.passed.needs].sort(), others.sort());
  assert.equal(workflow.jobs.passed.if, 'always()');
  assert.match(runs('passed'), /"\$result" != "success"/);
});

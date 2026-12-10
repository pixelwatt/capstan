// What the PHP suites cannot see of the brief's first, second and fourth rules: that the scripts run
// the integration suite once on a single site and once as a network, and that CI runs it, the reset
// and the contract tests for every pair the matrix gives, and fails the build when any job fails.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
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
test('the site tests run one file at a time, because wp-env cannot run two commands at once', () => {
  const script = scripts['test:site'];
  assert.ok(script, 'npm run test:site exists.');
  const files = script.match(/\S+\.test\.mjs/g) ?? [];
  assert.ok(files.length > 0, 'It names its test files.');
  for (const file of files) {
    assert.match(readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8'), /CAPSTAN_SITE_TEST/, `${file} runs only under test:site.`);
  }
  const concurrency = script.match(/--test-concurrency[= ](\d+)/);
  assert.ok(concurrency && Number(concurrency[1]) === 1, 'node --test is held to one file at a time.');
  assert.doesNotMatch(script, /&(?!&)/, 'No command runs in the background beside it.');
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

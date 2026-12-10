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
  assert.match(steps, /npm run test:reset/);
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

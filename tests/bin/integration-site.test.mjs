// Finding 4 of the review of #22, end to end: bin/integration-tests.mjs, run against the WordPress
// that wp-env runs for this folder, fails a run in which no test ran, and passes one that ran tests.
// The judgement itself is tested on plain values in integration-runner.test.mjs.
//
// It needs the running site, so it runs only when asked: npm run test:site. CI runs it in the
// WordPress job.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { runSuite } from '../../bin/integration-tests.mjs';

const skip = process.env.CAPSTAN_SITE_TEST === '1' ? false : 'It needs the running site. Run it with: npm run test:site';
const PHPUNIT = ['vendor/bin/phpunit', '-c', 'tests/php/Integration/phpunit.xml.dist'];

test('a run of real tests passes', { skip, timeout: 300_000 }, () => {
  assert.deepEqual(runSuite([...PHPUNIT, '--filter', 'HarnessRunsTest']), []);
});

test('a run in which PHPUnit found no test fails', { skip, timeout: 300_000 }, () => {
  assert.ok(runSuite([...PHPUNIT, '--filter', 'no_test_has_this_name']).length > 0);
});

test('a run whose process ended 0 before PHPUnit ran a test fails, even after a run that passed', { skip, timeout: 300_000 }, () => {
  // A run that passed leaves its report, which must not answer for the next run.
  assert.deepEqual(runSuite([...PHPUNIT, '--filter', 'HarnessRunsTest']), []);
  // What WordPress does when it redirects to its installer: the process ends, with status 0.
  assert.ok(runSuite(['sh', '-c', 'exit 0']).length > 0);
});

test('a multisite run in which every test was skipped fails', { skip, timeout: 300_000 }, () => {
  assert.ok(runSuite(['env', 'WP_MULTISITE=1', ...PHPUNIT, '--filter', 'test_the_single_site_run_has_no_second_site']).length > 0);
});

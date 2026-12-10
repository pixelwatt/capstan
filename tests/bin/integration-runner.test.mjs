// Finding 4 of the review of #22, and the brief's first rule: the suite runs once on a single site
// and once on multisite, so a run in which no test ran fails, whatever PHPUnit's status.
//
// The judgement runs on plain values here. The end-to-end cases, against the WordPress that wp-env
// runs, are in integration-site.test.mjs.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { runProblems } from '../../bin/integration-tests.mjs';

/** A JUnit report as PHPUnit 9 writes it, with the totals on the outer suite. */
function report({ tests, skipped = 0, failures = 0, errors = 0 }) {
  return `<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="integration" tests="${tests}" assertions="${tests * 2}" errors="${errors}" warnings="0" failures="${failures}" skipped="${skipped}" time="1.2">
    <testsuite name="Capstan\\Tests\\Integration\\HarnessRunsTest" file="/x/HarnessRunsTest.php" tests="${tests}" assertions="${tests * 2}" errors="${errors}" warnings="0" failures="${failures}" skipped="${skipped}" time="1.2"/>
  </testsuite>
</testsuites>
`;
}

test('a run that ended 0 and ran tests passes', () => {
  assert.deepEqual(runProblems({ status: 0, report: report({ tests: 109, skipped: 13 }) }), []);
});

test('a run that ended 0 and ran one test passes', () => {
  assert.deepEqual(runProblems({ status: 0, report: report({ tests: 1 }) }), []);
});

test('a run that ended 0 with no report fails: the request ended before PHPUnit ran', () => {
  assert.ok(runProblems({ status: 0, report: null }).length > 0);
});

test('a run that ended 0 and ran no test fails', () => {
  assert.ok(runProblems({ status: 0, report: report({ tests: 0 }) }).length > 0);
});

test('a run in which every test was skipped fails', () => {
  assert.ok(runProblems({ status: 0, report: report({ tests: 12, skipped: 12 }) }).length > 0);
});

test('a run that ended with any other status fails, whatever its report says', () => {
  assert.ok(runProblems({ status: 1, report: report({ tests: 109, failures: 1 }) }).length > 0);
  assert.ok(runProblems({ status: 2, report: report({ tests: 109 }) }).length > 0);
  assert.ok(runProblems({ status: null, report: report({ tests: 109 }) }).length > 0);
});

test('a report that cannot be read fails', () => {
  assert.ok(runProblems({ status: 0, report: '<html>Error establishing a database connection</html>' }).length > 0);
  assert.ok(runProblems({ status: 0, report: '' }).length > 0);
});

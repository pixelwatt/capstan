// The brief's fourth rule: the contract tests run in CI against the same WordPress, and a failure
// fails the build. Settled on issue #2: held to a list of test files not yet served, which only
// shrinks. The build fails when a file off the list fails, when a file on the list passes, and when
// a file off the list ran no test.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { judge, grown, listProblems, parseList, LIST } from '../../bin/not-yet-served.mjs';

const FILES = ['tests/rules/a.test.ts', 'tests/rules/b.test.ts', 'tests/rules/c.test.ts'];
const passed = (n = 2) => ({ passed: n, failed: 0, broken: false });
const failed = (n = 1) => ({ passed: 1, failed: n, broken: false });
// A file whose run broke after some of its tests passed, so that only the broken flag says so.
const broken = () => ({ passed: 1, failed: 0, broken: true });
const empty = () => ({ passed: 0, failed: 0, broken: false });

function run(listed, results) {
  return judge({ listed, files: FILES, results: new Map(Object.entries(results)) });
}

test('a run where every file off the list passes and every file on it fails is a pass', () => {
  assert.deepEqual(run(['tests/rules/c.test.ts'], { 'tests/rules/a.test.ts': passed(), 'tests/rules/b.test.ts': passed(), 'tests/rules/c.test.ts': failed() }), []);
});

test('a file off the list that fails fails the build', () => {
  const problems = run([], { 'tests/rules/a.test.ts': passed(), 'tests/rules/b.test.ts': failed(), 'tests/rules/c.test.ts': passed() });
  assert.equal(problems.length, 1);
  assert.match(problems[0], /b\.test\.ts/);
});

test('a file off the list that could not be run fails the build', () => {
  const problems = run([], { 'tests/rules/a.test.ts': passed(), 'tests/rules/b.test.ts': broken(), 'tests/rules/c.test.ts': passed() });
  assert.equal(problems.length, 1);
  assert.match(problems[0], /b\.test\.ts/);
});

test('a file on the list that passes fails the build, so it is taken off the list', () => {
  const problems = run(['tests/rules/c.test.ts'], { 'tests/rules/a.test.ts': passed(), 'tests/rules/b.test.ts': passed(), 'tests/rules/c.test.ts': passed() });
  assert.equal(problems.length, 1);
  assert.match(problems[0], /c\.test\.ts/);
});

test('a file off the list that ran no test fails the build: green with nothing run is not a pass', () => {
  const problems = run([], { 'tests/rules/a.test.ts': passed(), 'tests/rules/b.test.ts': empty(), 'tests/rules/c.test.ts': passed() });
  assert.equal(problems.length, 1);
  assert.match(problems[0], /b\.test\.ts/);
});

test('a file off the list that did not run at all fails the build', () => {
  const problems = run([], { 'tests/rules/a.test.ts': passed(), 'tests/rules/c.test.ts': passed() });
  assert.equal(problems.length, 1);
  assert.match(problems[0], /b\.test\.ts/);
});

test('a file on the list that fails, could not run, or ran no test is still not served, and passes', () => {
  assert.deepEqual(run(FILES, { 'tests/rules/a.test.ts': failed(), 'tests/rules/b.test.ts': broken(), 'tests/rules/c.test.ts': empty() }), []);
});

test('each problem is reported, not only the first', () => {
  const problems = run(['tests/rules/c.test.ts'], { 'tests/rules/a.test.ts': failed(), 'tests/rules/b.test.ts': empty(), 'tests/rules/c.test.ts': passed() });
  assert.equal(problems.length, 3);
});

test('the list only shrinks: a path added for a file the contract already had is refused', () => {
  const added = grown({ now: ['tests/rules/a.test.ts', 'tests/rules/b.test.ts'], before: ['tests/rules/a.test.ts'], filesBefore: FILES });
  assert.deepEqual(added, ['tests/rules/b.test.ts']);
});

test('a path for a test file new to the contract may be added, as a contract sync does', () => {
  assert.deepEqual(grown({ now: ['tests/rules/a.test.ts', 'tests/rules/new.test.ts'], before: ['tests/rules/a.test.ts'], filesBefore: FILES }), []);
});

test('taking a path off the list is allowed', () => {
  assert.deepEqual(grown({ now: [], before: ['tests/rules/a.test.ts'], filesBefore: FILES }), []);
});

test('a path on the list that is not a contract test file is a problem', () => {
  assert.equal(listProblems(['tests/rules/a.test.ts', 'tests/rules/gone.test.ts'], FILES).length, 1);
  assert.deepEqual(listProblems(['tests/rules/a.test.ts'], FILES), []);
});

test('the list is read one path to a line, with notes after a # and blank lines left out', () => {
  assert.deepEqual(parseList('# heading\n\ntests/rules/a.test.ts   # a note\n  tests/rules/b.test.ts\n'), ['tests/rules/a.test.ts', 'tests/rules/b.test.ts']);
});

test('the list in this repository names only contract test files', () => {
  const listed = parseList(readFileSync(new URL(`../../${LIST}`, import.meta.url), 'utf8'));
  assert.ok(listed.length > 0);
  for (const path of listed) {
    assert.match(path, /^tests\/.+\.test\.ts$/);
    assert.ok(readFileSync(new URL(`../../contract/${path}`, import.meta.url)), path);
  }
});

// Finding 5 of the review of #22, and the brief's fourth rule: the contract tests run against the
// WordPress CI starts, and a failure fails the build. That is the runner's exit status, so it is
// tested through main(), with stand-ins for the site and for Vitest, and once as a process.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { main } from '../../bin/contract-tests.mjs';
import { walk } from '../../bin/contract-files.mjs';

const root = fileURLToPath(new URL('../..', import.meta.url));
const FILES = walk(join(root, 'contract')).filter((path) => path.startsWith('tests/') && path.endsWith('.test.ts')).sort();
const [SERVED, ...UNSERVED] = FILES;

const scratch = mkdtempSync(join(tmpdir(), 'capstan-runner-'));
function list(paths) {
  const file = join(scratch, `list-${Math.random().toString(36).slice(2)}.txt`);
  writeFileSync(file, paths.map((path) => `${path}\n`).join(''));
  return file;
}
test.after(() => rmSync(scratch, { recursive: true, force: true }));

const pass = { passed: 2, failed: 0, broken: false };
const fail = { passed: 0, failed: 1, broken: false };
const none = { passed: 0, failed: 0, broken: false };

/** A site that resets, and accepts each caller's session. */
function site(overrides = {}) {
  return {
    reset: () => ({ callers: ['site_admin'], records: { sample_org: '0b0e8a3c-6f8e-4c1e-9d2b-3a7e2f1c4d5e' } }),
    home: () => 'http://site.test',
    callers: () => ({ site_admin: { Cookie: 'wordpress_logged_in_x=y', 'X-WP-Nonce': 'n' } }),
    accepts: () => 200,
    ...overrides,
  };
}

/**
 * A Vitest that answers each file as `answers` says, and ends each run with status 1 when a file in
 * it failed, as Vitest does. `status` overrides the status of a run that holds the served file.
 */
function vitest(answers, { status, calls = [] } = {}) {
  return (paths, env) => {
    calls.push({ paths: [...paths], env });
    const results = new Map(paths.filter((path) => answers[path] !== undefined).map((path) => [path, answers[path]]));
    let ended = [...results.values()].some((r) => r.failed > 0 || r.broken) ? 1 : 0;
    if (status !== undefined && paths.includes(SERVED)) ended = status;
    return { status: ended, results };
  };
}

const quiet = { say: () => {}, complain: () => {} };
const allServedFailing = () => Object.fromEntries(UNSERVED.map((path) => [path, fail]));

async function run(answers, { listed = UNSERVED, siteOverrides, status, calls } = {}) {
  return main(['--list', list(listed)], { site: site(siteOverrides), vitest: vitest(answers, { status, calls }), ...quiet });
}

test('there are contract test files to hold the runner to', () => {
  assert.ok(FILES.length >= 2);
});

test('the run holds, and ends 0, when the served file passes and the listed files fail', async () => {
  assert.equal(await run({ [SERVED]: pass, ...allServedFailing() }), 0);
});

test('a served file that fails ends the run 1', async () => {
  assert.equal(await run({ [SERVED]: fail, ...allServedFailing() }), 1);
});

test('Vitest failing the run of served files ends it 1, though every test in its report passed', async () => {
  assert.equal(await run({ [SERVED]: pass, ...allServedFailing() }, { status: 1 }), 1);
});

test('a listed file that passes ends the run 1', async () => {
  assert.equal(await run({ [SERVED]: pass, ...allServedFailing(), [UNSERVED[0]]: pass }), 1);
});

test('a served file that ran no test ends the run 1', async () => {
  assert.equal(await run({ [SERVED]: none, ...allServedFailing() }), 1);
});

test('a run that left no report ends 1', async () => {
  const noReport = () => ({ status: 0, results: null });
  assert.equal(await main(['--list', list(UNSERVED)], { site: site(), vitest: noReport, ...quiet }), 1);
});

test('a run of the listed files that left no report ends 1: a listed file that passes would hide there', async () => {
  const listedNoReport = (paths, env) => (paths.includes(SERVED) ? vitest({ [SERVED]: pass })(paths, env) : { status: 1, results: null });
  assert.equal(await main(['--list', list(UNSERVED)], { site: site(), vitest: listedNoReport, ...quiet }), 1);
});

test('a caller whose session WordPress refuses ends the run 1', async () => {
  assert.equal(await run({ [SERVED]: pass, ...allServedFailing() }, { siteOverrides: { accepts: () => 401 } }), 1);
});

test('a reset that fails ends the run 1', async () => {
  const siteOverrides = {
    reset: () => {
      throw new Error('wp-env reset ended with status 1');
    },
  };
  assert.equal(await run({ [SERVED]: pass, ...allServedFailing() }, { siteOverrides }), 1);
});

test('a missing list ends the run 1', async () => {
  assert.equal(await main(['--list', join(scratch, 'no-such-list.txt')], { site: site(), vitest: vitest({}), ...quiet }), 1);
});

test('the served files run apart from the listed ones, starting at the site\'s discovery address, with the known records', async () => {
  const calls = [];
  await run({ [SERVED]: pass, ...allServedFailing() }, { calls });
  const served = calls.find((call) => call.paths.includes(SERVED));
  assert.ok(served, 'The served file ran.');
  assert.ok(UNSERVED.every((path) => !served.paths.includes(path)), 'No listed file ran with it.');
  assert.equal(served.env.CAPSTAN_DISCOVERY_URL, 'http://site.test/wp-json/capstan/v1/discovery');
  assert.equal(served.env.CAPSTAN_SAMPLE_ORG, '0b0e8a3c-6f8e-4c1e-9d2b-3a7e2f1c4d5e');
});

test('run as a process, the script ends with the status main() gives', () => {
  const ran = spawnSync(process.execPath, [join(root, 'bin/contract-tests.mjs'), '--list', join(scratch, 'no-such-list.txt')], { encoding: 'utf8' });
  assert.equal(ran.status, 1);
  const wrong = spawnSync(process.execPath, [join(root, 'bin/contract-tests.mjs'), '--no-such-argument'], { encoding: 'utf8' });
  assert.equal(wrong.status, 1);
});

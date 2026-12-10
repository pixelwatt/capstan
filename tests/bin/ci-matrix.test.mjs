// The brief's second rule: CI runs the integration suite on every PHP version from 8.1 to the
// newest, and on WordPress 7.0 and the two newest releases. Settled on issue #2: every PHP version
// on the newest WordPress, and each older WordPress on PHP 8.1 and on the newest PHP that
// WordPress lists as compatible with it, each on a single site and on multisite.
//
// Issue #23, follow-up 5: versions are compared part by part as numbers, so WordPress 7.10 is newer
// than 7.9. Follow-up 6: the PHP versions are the columns of WordPress's compatibility table from
// 8.1 up, for the unit job too, so a new PHP release is tested with no edit here. Number 7, as Rob
// settled it on #23: when the compatibility page does not answer, or its table cannot be read, the
// copy in bin/php-compatibility.json stands in, the log says so, and CI opens an issue unless one is
// open. A copy that lacks a row the matrix needs still fails: it does not guess. The copy is
// refreshed by a command, in a pull request, and never by CI.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, writeFileSync, chmodSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from 'yaml';
import {
  matrix,
  plan,
  phpVersions,
  compatibility,
  releases,
  readCopy,
  writeCopy,
  compare,
  FLOOR,
  PHP_FLOOR,
  SITES,
  COPY,
  ISSUE,
  HANDBOOK,
  VERSION_CHECK,
} from '../../bin/ci-matrix.mjs';

const TESTED_PHP = ['8.1', '8.2', '8.3', '8.4'];
const SCRIPT = fileURLToPath(new URL('../../bin/ci-matrix.mjs', import.meta.url));
const workflow = parse(readFileSync(new URL('../../.github/workflows/ci.yml', import.meta.url), 'utf8'));

/** A handbook page with one compatibility table, in the shape WordPress.org serves it. */
function handbook(rows, php = TESTED_PHP) {
  const head = ['8.0', ...php].sort((a, b) => compare(b, a));
  const cell = (value) => (value === 'Y' ? '<td><strong>Y</strong></td>' : `<td>${value}</td>`);
  const body = Object.entries(rows)
    .map(([wp, yes]) => `<tr><td><a href="https://wordpress.org/news/">${wp}</a></td>${head.map((p) => cell(typeof yes === 'function' ? yes(p) : yes.includes(p) ? 'Y' : 'N')).join('')}<td>N</td></tr>`)
    .join('');
  return `<p>Intro</p><table><thead><tr><th>WP / PHP Version</th>${head.map((p) => `<th><a href="https://php.net">${p}</a></th>`).join('')}<th>5.6 and older</th></tr></thead><tbody>${body}</tbody></table>`;
}

/** WordPress.org's version check, in the order it lists offers: the newest twice, then each branch. */
function versionCheck(versions) {
  return { offers: [{ version: versions[0] }, ...versions.map((version) => ({ version }))] };
}

/** A compatibility table as compatibility() and readCopy() give it. */
function table(rows, php = TESTED_PHP) {
  return new Map(Object.entries(rows).map(([wp, yes]) => [wp, new Map(['8.0', ...php].map((p) => [p, yes.includes(p) ? 'Y' : 'N']))]));
}

/** The copy as writeCopy() writes it, for a table of the given rows. */
function copyOf(rows, php = TESTED_PHP, read = '2026-12-01') {
  return writeCopy(table(rows, php), read);
}

const ROWS = {
  '7.4': ['8.1', '8.2', '8.3', '8.4'],
  '7.3': ['8.1', '8.2', '8.3'],
  '7.2': ['8.1', '8.2', '8.3'],
  '7.1': ['8.1', '8.2'],
  '7.0': ['8.1', '8.2'],
  '6.9': ['8.1'],
};

const sources = {
  versionCheck: versionCheck(['7.5-beta1', '7.4.1', '7.3.2', '7.2.9', '7.1.5', '7.0.9', '6.9.12']),
  handbook: handbook(ROWS),
  php: TESTED_PHP,
};

const pairs = (result) => result.include.map((job) => `${job.core.split('#')[1]} ${job.php} ${job.site}`);
const both = (version, php) => SITES.map((site) => `${version} ${php} ${site}`);

// What the matrix was before issue #23: the rules of issue #2.

test('the newest WordPress runs on every PHP version, on a single site and on multisite', () => {
  const found = pairs(matrix(sources));
  for (const php of TESTED_PHP) {
    for (const pair of both('7.4.1', php)) assert.ok(found.includes(pair), pair);
  }
});

test('WordPress 7.0 and the second newest release run on PHP 8.1 and on the newest compatible PHP, and nothing else runs', () => {
  const expected = [
    ...TESTED_PHP.flatMap((php) => both('7.4.1', php)),
    ...both('7.3.2', '8.1'),
    ...both('7.3.2', '8.3'),
    ...both('7.0.9', '8.1'),
    ...both('7.0.9', '8.2'),
  ];
  assert.deepEqual([...pairs(matrix(sources))].sort(), expected.sort());
});

test('each pair runs once', () => {
  const found = pairs(matrix(sources));
  assert.equal(new Set(found).size, found.length);
});

test('a WordPress version is the newest release of its branch, and a beta is not a release', () => {
  const found = matrix(sources).include;
  assert.ok(found.every((job) => !job.core.includes('beta')));
  assert.deepEqual([...new Set(found.map((job) => job.wordpress))].sort(), ['7.0', '7.3', '7.4']);
});

test('where the floor is among the two newest, WordPress 7.0 still runs and nothing older does', () => {
  const result = matrix({
    versionCheck: versionCheck(['7.1.0', '7.0.9', '6.9.12']),
    handbook: handbook({ '7.1': ['8.1', '8.2'], '7.0': ['8.1', '8.2'], '6.9': ['8.1'] }),
    php: TESTED_PHP,
  });
  assert.deepEqual([...new Set(result.include.map((job) => job.wordpress))].sort(), ['7.0', '7.1']);
});

test('the newest WordPress runs on the newest PHP even before the handbook lists it', () => {
  // The brief: every PHP version from 8.1 to the newest. The newest WordPress is not cut down to its row.
  const result = matrix({ ...sources, handbook: handbook({ '7.4': ['8.1', '8.2', '8.3'], '7.3': ['8.1', '8.2', '8.3'], '7.0': ['8.1', '8.2'] }) });
  assert.ok(pairs(result).includes('7.4.1 8.4 single'));
});

test('a missing row for a tested branch fails, and does not guess', () => {
  assert.throws(() => matrix({ ...sources, handbook: handbook({ '7.4': ['8.1'], '7.3': ['8.1'] }) }));
});

test('a cell that is neither Y nor N fails, and does not guess', () => {
  assert.throws(() =>
    matrix({ ...sources, handbook: handbook({ '7.4': TESTED_PHP, '7.3': (p) => (p === '8.3' ? 'Beta' : 'Y'), '7.0': ['8.1'] }) }),
  );
});

test('a page with no compatibility table fails', () => {
  assert.throws(() => matrix({ ...sources, handbook: '<p>Moved.</p>' }));
});

test('a version check with no releases fails', () => {
  assert.throws(() => matrix({ ...sources, versionCheck: { offers: [] } }));
});

test('the floor is WordPress 7.0 and PHP 8.1, and both kinds of site run', () => {
  assert.equal(FLOOR, '7.0');
  assert.equal(PHP_FLOOR, '8.1');
  assert.deepEqual([...SITES].sort(), ['multisite', 'single']);
});

// Follow-up 5: versions compare as numbers, part by part.

test('versions compare part by part as numbers, so 7.10 is newer than 7.9', () => {
  assert.ok(compare('7.10', '7.9') > 0);
  assert.ok(compare('7.9', '7.10') < 0);
  assert.ok(compare('7.0.10', '7.0.9') > 0);
  assert.ok(compare('8.10', '8.2') > 0);
  assert.ok(compare('7.1', '7.1.1') < 0, 'A missing part counts as 0.');
  assert.equal(compare('7.1', '7.1.0'), 0);
  assert.equal(compare('7.2', '7.2'), 0);
});

test('the newest release of a branch is found as a number: 7.0.10 is newer than 7.0.9', () => {
  const found = releases(versionCheck(['7.1.2', '7.1.2', '7.0.9', '7.0.10', '6.9.12']));
  assert.deepEqual(
    found.filter((release) => release.branch === '7.0').map((release) => release.version),
    ['7.0.10'],
  );
});

test('WordPress 7.10 is the newest branch, above 7.9, and runs on every PHP version', () => {
  const result = matrix({
    versionCheck: versionCheck(['7.10.1', '7.9.3', '7.8.2', '7.0.9']),
    handbook: handbook({ '7.10': TESTED_PHP, '7.9': ['8.1', '8.2', '8.3'], '7.8': ['8.1'], '7.0': ['8.1', '8.2'] }),
    php: TESTED_PHP,
  });
  assert.deepEqual([...new Set(result.include.map((job) => job.wordpress))].sort(compare), ['7.0', '7.9', '7.10']);
  for (const php of TESTED_PHP) assert.ok(pairs(result).includes(`7.10.1 ${php} single`), `7.10.1 on ${php}`);
  assert.ok(!pairs(result).includes('7.9.3 8.4 single'), '7.9 is the older branch, cut down to its row.');
});

test('the WordPress floor is a number too: 7.10 is above the floor of 7.0, and 6.10 is below it', () => {
  const result = matrix({
    versionCheck: versionCheck(['7.10.1', '7.9.3', '7.0.9', '6.10.4']),
    handbook: handbook({ '7.10': TESTED_PHP, '7.9': TESTED_PHP, '7.0': ['8.1'], '6.10': ['8.1'] }),
    php: TESTED_PHP,
  });
  assert.deepEqual([...new Set(result.include.map((job) => job.wordpress))].sort(compare), ['7.0', '7.9', '7.10']);
});

// Follow-up 6: the PHP versions are the table's columns from 8.1 up.

test('the PHP versions are every column of the table from 8.1 up, oldest first', () => {
  const php = ['7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];
  assert.deepEqual(phpVersions(table({ '7.0': ['8.1'] }, php)), ['8.1', '8.2', '8.3', '8.4', '8.5', '8.6']);
});

test('a PHP column the table adds is tested, with no edit to the script', () => {
  const php = [...TESTED_PHP, '8.5', '8.6', '8.7'];
  assert.deepEqual(phpVersions(table({ '7.0': ['8.1'] }, php)), php);
  const result = matrix({ versionCheck: sources.versionCheck, handbook: handbook(ROWS, php) });
  assert.ok(pairs(result).includes('7.4.1 8.7 single'), 'The newest WordPress runs on the new PHP.');
  assert.ok(pairs(result).includes('7.4.1 8.7 multisite'));
});

test('PHP 8.10 sorts after 8.9, and is above the floor of 8.1', () => {
  const php = ['8.1', '8.2', '8.9', '8.10'];
  assert.deepEqual(phpVersions(table({ '7.0': ['8.1'] }, php)), php);
});

test('a column that only one row has is still tested, whichever row it is', () => {
  const rows = [
    ['7.4', new Map([['8.1', 'Y'], ['8.2', 'Y']])],
    ['7.1', new Map([['8.1', 'Y'], ['8.2', 'Y'], ['8.3', 'Y']])],
    ['7.0', new Map([['8.1', 'Y'], ['8.4', 'N']])],
  ];
  assert.deepEqual(phpVersions(new Map(rows)), ['8.1', '8.2', '8.3', '8.4']);
  assert.deepEqual(phpVersions(new Map([...rows].reverse())), ['8.1', '8.2', '8.3', '8.4']);
});

test('a table with no column from 8.1 up fails, and does not guess', () => {
  assert.throws(() => phpVersions(table({ '7.0': ['8.0'] }, ['7.4'])));
});

test('the matrix takes its PHP versions from the table when it is given none', () => {
  const php = ['8.1', '8.2', '8.3'];
  const result = matrix({ versionCheck: sources.versionCheck, handbook: handbook({ '7.4': php, '7.3': php, '7.0': php }, php) });
  assert.deepEqual([...new Set(result.include.map((job) => job.php))].sort(compare), php);
});

// Number 7: the copy, and when it stands in.

const VC = sources.versionCheck;
const COPY_ROWS = { '7.4': TESTED_PHP, '7.3': ['8.1', '8.2'], '7.0': ['8.1'] };

test('when the page answers with a table that serves, it is used, and the copy is not', () => {
  const result = plan({ versionCheck: VC, handbook: handbook(ROWS), copy: copyOf(COPY_ROWS) });
  assert.equal(result.fallback, null);
  assert.deepEqual(result.matrix, matrix({ versionCheck: VC, handbook: handbook(ROWS) }));
  assert.deepEqual(result.php, TESTED_PHP);
  assert.ok(pairs(result.matrix).includes('7.3.2 8.3 single'), 'The page\'s row for 7.3, not the copy\'s.');
});

test('when the page does not answer, the copy stands in, and the plan says why and when the copy was read', () => {
  const result = plan({ versionCheck: VC, handbook: new Error('The handbook page answered 503.'), copy: copyOf(COPY_ROWS, TESTED_PHP, '2026-11-30') });
  assert.ok(result.fallback, 'The plan says the copy stood in.');
  assert.match(result.fallback.reason, /503/, 'With the reason.');
  assert.equal(result.fallback.read, '2026-11-30');
  assert.deepEqual(result.matrix, matrix({ versionCheck: VC, table: table(COPY_ROWS) }));
  assert.ok(pairs(result.matrix).includes('7.3.2 8.2 single'), 'The copy\'s row for 7.3.');
  assert.deepEqual(result.php, TESTED_PHP);
});

test('the PHP versions come from the copy when it stands in', () => {
  const php = [...TESTED_PHP, '8.5'];
  const result = plan({ versionCheck: VC, handbook: new Error('No answer.'), copy: copyOf({ '7.4': php, '7.3': php, '7.0': php }, php) });
  assert.deepEqual(result.php, php);
});

for (const [what, page] of [
  ['the page has no table', '<p>Moved.</p>'],
  ['the page lacks a row the matrix needs', handbook({ '7.4': TESTED_PHP, '7.3': ['8.1'] })],
  ['a cell is neither Y nor N', handbook({ '7.4': TESTED_PHP, '7.3': (p) => (p === '8.3' ? 'Beta' : 'Y'), '7.0': ['8.1'] })],
  ['the page has no column from 8.1 up', handbook({ '7.4': ['8.0'], '7.3': ['8.0'], '7.0': ['8.0'] }, [])],
]) {
  test(`when ${what}, the copy stands in`, () => {
    const result = plan({ versionCheck: VC, handbook: page, copy: copyOf(COPY_ROWS) });
    assert.ok(result.fallback, 'The plan says the copy stood in.');
    assert.notEqual(result.fallback.reason.trim(), '');
    assert.deepEqual(result.matrix, matrix({ versionCheck: VC, table: table(COPY_ROWS) }));
  });
}

test('a copy that lacks a row the matrix needs fails, and the error gives both reasons', () => {
  assert.throws(
    () => plan({ versionCheck: VC, handbook: new Error('The handbook page answered 503.'), copy: copyOf({ '7.4': TESTED_PHP, '7.3': ['8.1'] }) }),
    (error) => {
      assert.match(error.message, /503/, 'The page\'s reason.');
      assert.match(error.message, /7\.0/, 'The copy\'s reason: it has no row for 7.0.');
      return true;
    },
  );
});

test('a copy with a cell that is neither Y nor N fails', () => {
  const bad = new Map([...table(COPY_ROWS)]);
  bad.set('7.3', new Map([['8.1', 'Y'], ['8.2', 'Y'], ['8.3', 'Beta'], ['8.4', 'N']]));
  assert.throws(() => plan({ versionCheck: VC, handbook: new Error('No answer.'), copy: writeCopy(bad, '2026-12-01') }));
});

test('a copy that cannot be read fails, and so does one that is not in the shape of a copy', () => {
  assert.throws(() => plan({ versionCheck: VC, handbook: new Error('No answer.'), copy: new Error('ENOENT') }), /ENOENT/);
  assert.throws(() => plan({ versionCheck: VC, handbook: new Error('No answer.'), copy: '{ not json' }));
  assert.throws(() => plan({ versionCheck: VC, handbook: new Error('No answer.'), copy: '{"read":"2026-12-01"}' }));
});

test('the version check has no copy: when it cannot be used the plan fails, even when the page serves', () => {
  for (const check of [{ offers: [] }, {}, null]) {
    assert.throws(() => plan({ versionCheck: check, handbook: handbook(ROWS), copy: copyOf(ROWS) }));
  }
});

test('the copy is the parsed table, with where it came from and the day it was read, and reads back as it was', () => {
  const original = compatibility(handbook(ROWS));
  const json = writeCopy(original, '2026-12-10');
  const stored = JSON.parse(json);
  assert.equal(stored.read, '2026-12-10');
  assert.equal(stored.source, HANDBOOK);
  assert.match(stored.about, /ci:refresh-compatibility/, 'It says how it is refreshed.');
  const back = readCopy(json);
  assert.equal(back.read, '2026-12-10');
  assert.deepEqual(back.table, original);
});

test('readCopy refuses what is not a copy', () => {
  for (const json of [
    'not json',
    '[]',
    '{"read":"2026-12-10"}',
    '{"table":{"7.0":{"8.1":"Y"}}}',
    '{"read":"2026-12-10","table":[]}',
    '{"read":"2026-12-10","table":{"7.0":["Y"]}}',
  ]) {
    assert.throws(() => readCopy(json), undefined, json);
  }
});

test('the copy in the repository is a copy, read on a day, and can stand in for the page today', () => {
  const json = readFileSync(COPY, 'utf8');
  const { read, table: copied } = readCopy(json);
  assert.match(read, /^\d{4}-\d{2}-\d{2}$/);
  assert.ok(copied.has(FLOOR), `It has a row for WordPress ${FLOOR}.`);
  assert.ok(phpVersions(copied).includes(PHP_FLOOR));
  assert.equal(writeCopy(copied, read), json, 'It is as writeCopy() writes it, so a refresh changes only what changed.');
});

// The workflow: the unit job and the matrix job.

const steps = (job) => workflow.jobs[job].steps;
const issueStep = () => steps('matrix').find((step) => typeof step.run === 'string' && /gh issue create/.test(step.run));

test('the unit job runs every PHP version the Versions to test job found, and keeps no list of its own', () => {
  const unit = workflow.jobs.unit;
  assert.ok([unit.needs].flat().includes('matrix'), 'It waits on the Versions to test job.');
  assert.equal(String(unit.strategy.matrix.php).replace(/\s+/g, ''), '${{fromJSON(needs.matrix.outputs.php)}}');
  assert.match(String(workflow.jobs.matrix.outputs.php), /steps\.matrix\.outputs\.php/);
  assert.match(String(workflow.jobs.matrix.outputs.matrix), /steps\.matrix\.outputs\.matrix/);
  assert.doesNotMatch(readFileSync(new URL('../../.github/workflows/ci.yml', import.meta.url), 'utf8'), /php:\s*\[\s*['"]?8\./, 'No hand-kept list of PHP versions.');
});

test('the Versions to test job may open an issue, and only when the copy stood in', () => {
  assert.equal(workflow.jobs.matrix.permissions.issues, 'write');
  const step = issueStep();
  assert.ok(step, 'A step opens the issue.');
  assert.match(step.if, /steps\.matrix\.outputs\.fallback\s*!=\s*''/);
  assert.notEqual(step['continue-on-error'], true, 'It never fails, by its own script, and not by being let off.');
  assert.ok(steps('matrix').indexOf(step) > steps('matrix').findIndex((s) => s.id === 'matrix'), 'It runs after the matrix step.');
});

test('the issue the workflow opens has the title the script names', () => {
  assert.ok(issueStep().run.includes(`title="${ISSUE}"`));
  assert.equal(ISSUE, "CI could not read WordPress's compatibility page");
});

test('CI never refreshes the copy', () => {
  for (const [name, job] of Object.entries(workflow.jobs)) {
    for (const step of job.steps ?? []) {
      // A command that runs it, at the start of a line or after ;, && or ||. The issue's body names it in backticks, as advice.
      assert.doesNotMatch(step.run ?? '', /(^|[;&|]\s*)(npm run ci:refresh-compatibility|node bin\/ci-matrix\.mjs\s[^\n]*--refresh)/m, `${name}: ${step.name ?? step.id ?? ''}`);
    }
  }
});

test('npm run ci:refresh-compatibility refreshes the copy', () => {
  const scripts = JSON.parse(readFileSync(new URL('../../package.json', import.meta.url), 'utf8')).scripts;
  assert.equal(scripts['ci:refresh-compatibility'], 'node bin/ci-matrix.mjs --refresh');
});

// The issue step, run as bash with a stand-in for gh that records what it was asked.

function runIssueStep({ list, create = 0 }) {
  const dir = mkdtempSync(join(tmpdir(), 'capstan-issue-step-'));
  const calls = join(dir, 'calls');
  const listed = join(dir, 'listed');
  const gh = join(dir, 'gh');
  writeFileSync(listed, list === 'fails' ? '' : list);
  // Each call's arguments, separated by NUL, so that a body of several lines stays one argument.
  writeFileSync(
    gh,
    `#!/usr/bin/env bash
printf '%s\\0' "$@" >> "${calls}"
printf '\\n\\0' >> "${calls}"
case "$1 $2" in
  "issue list") ${list === 'fails' ? 'echo "HTTP 403" >&2; exit 1' : `cat "${listed}"; exit 0`} ;;
  "issue create") exit ${create} ;;
esac
exit 99
`,
  );
  chmodSync(gh, 0o755);
  const result = spawnSync('bash', ['-e', '-c', issueStep().run], {
    encoding: 'utf8',
    env: { PATH: `${dir}:${process.env.PATH}`, GITHUB_REPOSITORY: 'pixelwatt/capstan', REASON: 'The handbook page answered 503.', RUN: 'https://github.com/run/1', GH_TOKEN: 'x' },
  });
  const made = existsSync(calls)
    ? readFileSync(calls, 'utf8')
        .split('\n\0')
        .filter(Boolean)
        .map((call) => call.split('\0').filter((arg, i, all) => i < all.length - 1 || arg !== '').join(' '))
    : [];
  return { status: result.status, calls: made, out: result.stdout + result.stderr };
}

test('the issue step opens an issue with the title, the reason and the run, when none is open', () => {
  const { status, calls } = runIssueStep({ list: '' });
  assert.equal(status, 0);
  const create = calls.find((call) => call.startsWith('issue create'));
  assert.ok(create, 'It opened one.');
  assert.ok(create.includes(`--title ${ISSUE}`));
  assert.match(create, /The handbook page answered 503\./);
  assert.match(create, /https:\/\/github\.com\/run\/1/);
});

test('the issue step opens none when one with the title is open', () => {
  const { status, calls } = runIssueStep({ list: `Something else\n${ISSUE}\n` });
  assert.ok(calls.some((call) => call.startsWith('issue list')), 'It asked for the open issues.');
  assert.equal(status, 0);
  assert.ok(!calls.some((call) => call.startsWith('issue create')));
});

test('an open issue whose title only contains the title does not count', () => {
  const { calls } = runIssueStep({ list: `Re: ${ISSUE} (closed?)\n` });
  assert.ok(calls.some((call) => call.startsWith('issue create')));
});

test('the issue step succeeds when its token cannot list issues, and opens none', () => {
  const { status, calls } = runIssueStep({ list: 'fails' });
  assert.ok(calls.some((call) => call.startsWith('issue list')), 'It asked for the open issues.');
  assert.equal(status, 0);
  assert.ok(!calls.some((call) => call.startsWith('issue create')));
});

test('the issue step succeeds when its token cannot open an issue, as on a pull request from a fork', () => {
  const { status, calls } = runIssueStep({ list: '', create: 1 });
  assert.equal(status, 0);
  assert.ok(calls.some((call) => call.startsWith('issue create')), 'It tried.');
});

// The script as CI runs it, with WordPress.org played by a stand-in for fetch.

const STAND_IN = fileURLToPath(new URL('./support/fetch-stand-in.mjs', import.meta.url));

// Releases of the copy's own branches, from the floor up, so that the copy in the repository can
// stand in for them whenever it was last refreshed.
const SCRIPT_VC = versionCheck(
  [...readCopy(readFileSync(COPY, 'utf8')).table.keys()]
    .filter((branch) => compare(branch, FLOOR) >= 0)
    .sort((a, b) => compare(b, a))
    .map((branch) => `${branch}.1`),
);
const SCRIPT_ROWS = Object.fromEntries(SCRIPT_VC.offers.slice(1).map(({ version }) => [version.replace(/\.1$/, ''), TESTED_PHP]));

function runScript(args, { page, env = {} }) {
  const dir = mkdtempSync(join(tmpdir(), 'capstan-ci-matrix-'));
  const output = join(dir, 'output');
  const log = join(dir, 'fetch.log');
  writeFileSync(output, '');
  const pageFile = join(dir, 'page.html');
  if (typeof page === 'string') writeFileSync(pageFile, page);
  const result = spawnSync(process.execPath, ['--import', STAND_IN, SCRIPT, ...args], {
    encoding: 'utf8',
    timeout: 60_000,
    env: {
      PATH: process.env.PATH,
      STAND_IN_LOG: log,
      STAND_IN_VERSION_CHECK_URL: VERSION_CHECK,
      STAND_IN_VERSION_CHECK: JSON.stringify(SCRIPT_VC),
      STAND_IN_HANDBOOK_URL: HANDBOOK,
      STAND_IN_HANDBOOK: typeof page === 'string' ? pageFile : '',
      GITHUB_OUTPUT: output,
      ...env,
    },
  });
  return {
    status: result.status,
    out: `${result.stdout}\n${result.stderr}`,
    stdout: result.stdout,
    outputs: readOutputs(readFileSync(output, 'utf8')),
    fetched: existsSync(log) ? readFileSync(log, 'utf8').trim().split('\n').filter(Boolean) : [],
  };
}

/** The outputs a step wrote to GITHUB_OUTPUT, in either of the two forms GitHub reads. */
function readOutputs(text) {
  const outputs = {};
  const lines = text.split('\n');
  for (let i = 0; i < lines.length; i++) {
    const heredoc = lines[i].match(/^([\w-]+)<<(.+)$/);
    if (heredoc) {
      const value = [];
      for (i++; i < lines.length && lines[i] !== heredoc[2]; i++) value.push(lines[i]);
      outputs[heredoc[1]] = value.join('\n');
    } else if (lines[i].includes('=')) {
      outputs[lines[i].slice(0, lines[i].indexOf('='))] = lines[i].slice(lines[i].indexOf('=') + 1);
    }
  }
  return outputs;
}

test('in CI, with the page serving, the script sets the matrix and the PHP versions, and no fallback', () => {
  const run = runScript([], { page: handbook(SCRIPT_ROWS), env: { GITHUB_ACTIONS: 'true' } });
  assert.equal(run.status, 0, run.out);
  assert.deepEqual(JSON.parse(run.outputs.matrix), matrix({ versionCheck: SCRIPT_VC, handbook: handbook(SCRIPT_ROWS) }));
  assert.deepEqual(JSON.parse(run.outputs.php), TESTED_PHP);
  assert.ok(!run.outputs.fallback, 'No fallback output, so the issue step does not run.');
  assert.doesNotMatch(run.stdout, /::warning/);
});

test('in CI, with the page down, the copy stands in, with a warning that gives the title, the reason and the day the copy was read', () => {
  const copy = readCopy(readFileSync(COPY, 'utf8'));
  const run = runScript([], { page: null, env: { GITHUB_ACTIONS: 'true' } });
  assert.equal(run.status, 0, run.out);
  const warning = run.stdout.split('\n').find((line) => line.startsWith('::warning'));
  assert.ok(warning, 'A warning annotation.');
  assert.ok(warning.includes(ISSUE), 'Titled as the issue is.');
  assert.ok(warning.includes(copy.read), 'With the day the copy was read.');
  assert.match(warning, /503/, 'With the reason.');
  assert.ok(run.outputs.fallback, 'The fallback output is set, so the issue step runs.');
  assert.match(run.outputs.fallback, /503/);
  assert.deepEqual(JSON.parse(run.outputs.matrix), matrix({ versionCheck: SCRIPT_VC, table: copy.table }));
  assert.deepEqual(JSON.parse(run.outputs.php), phpVersions(copy.table));
});

test('--refresh refuses to run in GitHub Actions, and reads nothing', () => {
  const before = readFileSync(COPY, 'utf8');
  const run = runScript(['--refresh'], { page: handbook(SCRIPT_ROWS), env: { GITHUB_ACTIONS: 'true' } });
  assert.notEqual(run.status, 0);
  assert.deepEqual(run.fetched, [], 'It asked WordPress.org for nothing.');
  assert.equal(readFileSync(COPY, 'utf8'), before);
});

// Finding 6 of the third review of #22: --test-concurrency, which test:site uses, came in Node 20.10.

test('every Node version package.json allows knows --test-concurrency', () => {
  const engines = JSON.parse(readFileSync(new URL('../../package.json', import.meta.url), 'utf8')).engines.node;
  const floor = engines.match(/^>=\s*(\d+(?:\.\d+)*)$/);
  assert.ok(floor, `engines.node is a floor: ${engines}`);
  assert.ok(compare(floor[1], '20.10') >= 0, `${engines} allows Node 20.0 to 20.9, which stop at --test-concurrency.`);
});

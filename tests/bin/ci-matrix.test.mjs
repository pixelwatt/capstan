// The brief's second rule: CI runs the integration suite on every PHP version from 8.1 to the
// newest, and on WordPress 7.0 and the two newest releases. Settled on issue #2: every PHP version
// on the newest WordPress, and each older WordPress on PHP 8.1 and on the newest PHP that
// WordPress lists as compatible with it, each on a single site and on multisite.
//
// Issue #23, follow-up 5: versions are compared part by part as numbers, so WordPress 7.10 is newer
// than 7.9. Follow-up 6, as Rob settled it after the first review of #25: a column is not a
// release, and a PHP version from 8.1 up is tested, by the unit job too, once WordPress says Y for it
// on some version. A PHP version that is not a column of the table holding a WordPress version's row
// counts as N for it, and a row with more or fewer cells than its table has columns cannot be read.
// Number 7, as Rob settled it on #23: when the compatibility page does not answer, or its table
// cannot be read, the copy in bin/php-compatibility.json stands in, the log says so, and CI opens an
// issue unless one is open. A copy that lacks a row the matrix needs still fails: it does not guess.
// The copy is refreshed by a command, in a pull request, and never by CI, and the command refuses to
// write a copy that today's matrix cannot be made from.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, writeFileSync, chmodSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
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

/** A handbook page with several compatibility tables, each with columns of its own, as the page has. */
function handbookTables(tables) {
  return tables.map(({ php, rows }) => handbook(rows, php)).join('<p>Between the tables.</p>');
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

// Follow-up 6, as Rob settled it after the first review of #25: a column is not a release. A PHP
// version from 8.1 up is tested once WordPress says Y for it on some version, and not before.

test('a PHP version is tested once some row says Y for it, and the newest WordPress runs on it', () => {
  const php = [...TESTED_PHP, '8.5'];
  const none = { '7.4': TESTED_PHP, '7.3': TESTED_PHP, '7.0': ['8.1'] };
  const one = { ...none, '7.0': ['8.1', '8.5'] };
  assert.ok(!phpVersions(table(none, php)).includes('8.5'), 'A column where every row says N is not tested.');
  assert.ok(!pairs(matrix({ versionCheck: sources.versionCheck, handbook: handbook(none, php) })).includes('7.4.1 8.5 single'));
  // The limit: one Y, in one row, and not the newest WordPress's.
  assert.ok(phpVersions(table(one, php)).includes('8.5'), 'One Y in an older row is enough.');
  assert.ok(pairs(matrix({ versionCheck: sources.versionCheck, handbook: handbook(one, php) })).includes('7.4.1 8.5 single'));
});

test('a Y in any one row counts, whichever row it is', () => {
  const php = [...TESTED_PHP, '8.5'];
  for (const row of ['7.4', '7.3', '7.0', '6.9']) {
    const rows = { '7.4': TESTED_PHP, '7.3': TESTED_PHP, '7.0': ['8.1'], '6.9': ['8.1'] };
    rows[row] = [...rows[row], '8.5'];
    assert.deepEqual(phpVersions(table(rows, php)), php, `Y for 8.5 only in the row for ${row}.`);
  }
});

test('the PHP versions tested are oldest first, from 8.1 up, and none below 8.1 however many rows say Y', () => {
  const php = ['7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];
  const everything = table({ '7.4': php, '7.0': php }, php);
  assert.deepEqual(phpVersions(everything), ['8.1', '8.2', '8.3', '8.4', '8.5', '8.6']);
});

test('PHP 8.10 is tested after 8.9, and above the floor of 8.1', () => {
  const php = ['8.1', '8.2', '8.9', '8.10'];
  assert.deepEqual(phpVersions(table({ '7.4': php, '7.0': ['8.1'] }, php)), php);
});

test('a table that says Y for no PHP version from 8.1 up fails, and does not guess', () => {
  assert.throws(() => phpVersions(table({ '7.4': ['8.0'], '7.0': ['8.0'] }, TESTED_PHP)), 'Columns from 8.1 up, all N.');
  assert.throws(() => phpVersions(table({ '7.0': ['8.0'] }, [])), 'No column from 8.1 up.');
});

test('the matrix takes its PHP versions from the table when it is given none', () => {
  const php = ['8.1', '8.2', '8.3'];
  const result = matrix({ versionCheck: sources.versionCheck, handbook: handbook({ '7.4': php, '7.3': php, '7.0': php }, php) });
  assert.deepEqual([...new Set(result.include.map((job) => job.php))].sort(compare), php);
});

// Finding 1 of the first review of #25, as Rob settled it: a PHP version that is not a column of the
// table that holds a WordPress version's row was never listed for that version, and counts as N. A
// row with more or fewer cells than its own table has columns is a table that cannot be read.

const NEW_PHP = [...TESTED_PHP, '8.5'];
// The review's case: the page starts a table for the newest WordPress with a column the older
// table lacks. 7.3 and 7.0 are in the older table, which stops at 8.4.
const TWO_TABLES = handbookTables([
  { php: NEW_PHP, rows: { '7.4': NEW_PHP } },
  { php: TESTED_PHP, rows: { '7.3': TESTED_PHP, '7.2': ['8.1', '8.2'], '7.1': ['8.1'], '7.0': ['8.1', '8.2'] } },
]);

test('a matrix is made from a page whose tables have different columns, and the newest PHP is tested', () => {
  const result = matrix({ versionCheck: sources.versionCheck, handbook: TWO_TABLES });
  assert.ok(pairs(result).includes('7.4.1 8.5 single'), 'The newest WordPress runs on the column only its table has.');
  assert.ok(pairs(result).includes('7.3.2 8.4 single'), 'The second newest runs on the newest PHP of its own table.');
  assert.ok(pairs(result).includes('7.0.9 8.2 multisite'));
  assert.ok(!pairs(result).some((pair) => /^7\.(3\.2|0\.9) 8\.5 /.test(pair)), 'A column its table lacks is N for an older WordPress.');
});

test('the page whose tables have different columns is used, and the copy does not stand in', () => {
  const result = plan({ versionCheck: VC, handbook: TWO_TABLES, copy: copyOf(COPY_ROWS) });
  assert.equal(result.fallback, null);
  assert.deepEqual(result.php, NEW_PHP);
});

test('a missing cell counts as N, and not as Y, when it would be the newest', () => {
  // 7.0's table stops at 8.2. 8.3 and 8.4 are columns only of the newer table, where 7.4 says Y.
  const page = handbookTables([
    { php: TESTED_PHP, rows: { '7.4': TESTED_PHP, '7.3': TESTED_PHP } },
    { php: ['8.1', '8.2'], rows: { '7.0': ['8.1', '8.2'] } },
  ]);
  const result = matrix({ versionCheck: sources.versionCheck, handbook: page });
  assert.deepEqual(pairs(result).filter((pair) => pair.startsWith('7.0.9 ')).sort(), [...both('7.0.9', '8.1'), ...both('7.0.9', '8.2')].sort());
});

test("today's copy makes a matrix with the floor at 6.6, where its tables have different columns", () => {
  // The review: the copy's rows from 5.6 to 6.6 stop at PHP 8.3, and those from 6.7 up go to 8.6.
  const { table: copied } = readCopy(readFileSync(COPY, 'utf8'));
  const newest = [...copied.keys()].sort((a, b) => compare(b, a));
  assert.ok(copied.has('6.6'), 'The copy has a row for 6.6.');
  assert.ok([...copied.get(newest[0]).keys()].length > [...copied.get('6.6').keys()].length, 'The rows differ in columns.');
  const result = matrix({ versionCheck: versionCheck([`${newest[0]}.1`, `${newest[1]}.1`, '6.6.2']), table: copied, floor: '6.6' });
  assert.ok(result.include.some((job) => job.wordpress === '6.6'));
});

test('a cell that is there and empty is not a missing cell: the table cannot be used', () => {
  const page = handbook({ '7.4': TESTED_PHP, '7.3': (p) => (p === '8.4' ? '' : 'Y'), '7.0': ['8.1'] });
  assert.throws(() => matrix({ versionCheck: sources.versionCheck, handbook: page }));
  assert.ok(plan({ versionCheck: VC, handbook: page, copy: copyOf(COPY_ROWS) }).fallback, 'The copy stands in.');
});

test('a row with one cell more or one cell fewer than its table has columns cannot be read, and the copy stands in', () => {
  const rows = { '7.4': TESTED_PHP, '7.3': TESTED_PHP, '7.0': ['8.1'] };
  assert.doesNotThrow(() => compatibility(handbook(rows)), 'As many cells as columns.');
  for (const [what, change] of [
    ['one fewer', (html) => html.replace('<td>N</td></tr>', '</tr>')],
    ['one more', (html) => html.replace('<td>N</td></tr>', '<td>N</td><td>N</td></tr>')],
  ]) {
    const page = change(handbook(rows));
    assert.throws(() => compatibility(page), undefined, what);
    const result = plan({ versionCheck: VC, handbook: page, copy: copyOf(COPY_ROWS) });
    assert.ok(result.fallback, `${what}: the copy stands in.`);
    assert.match(result.fallback.reason, /7\.4/, `${what}: the reason names the row.`);
  }
});

test('a row of an older table with the cells of the newer one cannot be read', () => {
  // A row that would be readable in the other table is still a row with too many cells for its own.
  const page = TWO_TABLES.replace(/(<tr><td><a [^>]*>7\.3<\/a><\/td>)/, '$1<td>N</td>');
  assert.throws(() => compatibility(page));
});

// The issue step, run as bash, with tests/bin/support/gh-stand-in.mjs as gh. The stand-in holds the
// repository's issues, open and closed, answers a list as gh does for the arguments it is given,
// and refuses arguments it does not model. Finding 2 of the first review of #25: "unless one is
// already open" rests on those arguments.

const GH_STAND_IN = fileURLToPath(new URL('./support/gh-stand-in.mjs', import.meta.url));
const REPOSITORY = 'pixelwatt/capstan';

/** A repository's issues, newest first, as the gh stand-in holds them. */
const open = (title, indexed = true) => ({ title, state: 'open', indexed });
const closed = (title) => ({ title, state: 'closed', indexed: true });

/**
 * Runs the issue step against a repository with the given issues. Each run is one run of CI.
 *
 * @returns {{status: number, out: string, calls: string[][], issues: object[]}}
 */
function runIssueStep({ issues = [], listStatus = '', createStatus = '0', runs = 1, run = issueStep().run }) {
  const dir = mkdtempSync(join(tmpdir(), 'capstan-issue-step-'));
  const state = join(dir, 'issues.json');
  const calls = join(dir, 'calls');
  writeFileSync(state, JSON.stringify(issues));
  writeFileSync(calls, '');
  writeFileSync(join(dir, 'gh'), `#!/usr/bin/env bash\nexec "${process.execPath}" "${GH_STAND_IN}" "$@"\n`);
  chmodSync(join(dir, 'gh'), 0o755);
  let result;
  for (let i = 0; i < runs; i++) {
    // As GitHub runs a step's script: bash -e, here without a profile.
    result = spawnSync('bash', ['--noprofile', '--norc', '-e', '-c', run], {
      encoding: 'utf8',
      env: {
        PATH: `${dir}:${process.env.PATH}`,
        GITHUB_REPOSITORY: REPOSITORY,
        REASON: 'The handbook page answered 503.',
        RUN: 'https://github.com/run/1',
        GH_TOKEN: 'x',
        STAND_IN_ISSUES: state,
        STAND_IN_CALLS: calls,
        STAND_IN_LIST_STATUS: listStatus,
        STAND_IN_CREATE_STATUS: createStatus,
      },
    });
  }
  return {
    status: result.status,
    out: result.stdout + result.stderr,
    calls: readFileSync(calls, 'utf8').trim().split('\n').filter(Boolean).map((line) => JSON.parse(line)),
    issues: JSON.parse(readFileSync(state, 'utf8')),
  };
}

const opened = (run) => run.calls.filter(([command, sub]) => command === 'issue' && sub === 'create');
const openWithTitle = (run) => run.issues.filter((issue) => issue.state === 'open' && issue.title === ISSUE);

test('the issue step opens an issue with the title, the reason and the run, when none is open', () => {
  const run = runIssueStep({ issues: [open('Something else')] });
  assert.equal(run.status, 0, run.out);
  assert.equal(opened(run).length, 1);
  const args = opened(run)[0];
  assert.equal(args[args.indexOf('--title') + 1], ISSUE);
  const body = args[args.indexOf('--body') + 1];
  assert.match(body, /The handbook page answered 503\./);
  assert.match(body, /https:\/\/github\.com\/run\/1/);
});

test('the issue step opens none when one with the title is open', () => {
  const run = runIssueStep({ issues: [open('Something else'), open(ISSUE)] });
  assert.equal(run.status, 0, run.out);
  assert.equal(opened(run).length, 0, run.out);
  assert.ok(run.calls.some(([command, sub]) => command === 'issue' && sub === 'list'), 'It asked for the issues.');
});

test('a closed issue with the title does not count: the next outage opens a new one', () => {
  const run = runIssueStep({ issues: [closed(ISSUE), closed(ISSUE)] });
  assert.equal(opened(run).length, 1, run.out);
  assert.equal(openWithTitle(run).length, 1);
});

test('an open issue with the title counts when closed ones with it are listed too', () => {
  const run = runIssueStep({ issues: [closed(ISSUE), open(ISSUE), closed(ISSUE)] });
  assert.equal(opened(run).length, 0, run.out);
});

test('an issue opened a moment ago counts, though the search index has not caught up', () => {
  const run = runIssueStep({ issues: [open(ISSUE, false)] });
  assert.equal(opened(run).length, 0, run.out);
});

test('two runs during one outage open one issue between them', () => {
  const run = runIssueStep({ issues: [open('Something else')], runs: 2 });
  assert.equal(run.status, 0, run.out);
  assert.equal(opened(run).length, 1, run.out);
  assert.equal(openWithTitle(run).length, 1);
});

test('the open issue with the title counts when it is older than the newest 30, or 100, open issues', () => {
  // gh lists 30 unless told otherwise, and the repository will have more open issues than that.
  for (const others of [30, 100, 500]) {
    const run = runIssueStep({ issues: [...Array.from({ length: others }, (_, i) => open(`Issue ${i}`)), open(ISSUE)] });
    assert.equal(opened(run).length, 0, `${others} newer open issues: ${run.out}`);
  }
});

test('an open issue whose title only contains the title does not count', () => {
  const run = runIssueStep({ issues: [open(`Re: ${ISSUE} (closed?)`), open(`${ISSUE}!`)] });
  assert.equal(opened(run).length, 1, run.out);
});

test('the issue step succeeds when its token cannot list issues, and opens none', () => {
  const run = runIssueStep({ issues: [], listStatus: '1' });
  assert.equal(run.status, 0, run.out);
  assert.equal(opened(run).length, 0);
  assert.ok(run.calls.some(([command, sub]) => command === 'issue' && sub === 'list'), 'It asked for the issues.');
});

test('the issue step succeeds when its token cannot open an issue, as on a pull request from a fork', () => {
  const run = runIssueStep({ issues: [], createStatus: '1' });
  assert.equal(run.status, 0, run.out);
  assert.equal(opened(run).length, 1, 'It tried.');
  assert.equal(openWithTitle(run).length, 0);
});

test('the gh stand-in answers as gh does, and refuses what it does not model', () => {
  // The stand-in is checked here, so that a test above cannot pass because the stand-in is wrong.
  const list = (args) =>
    runIssueStep({
      issues: [open('A'), closed('B'), open('C', false)],
      run: `gh issue list --repo "$GITHUB_REPOSITORY" ${args} --json title --jq '.[].title'`,
    });
  assert.equal(list('').out.trim(), 'A\nC', 'Open issues unless a state is given.');
  assert.equal(list('--state closed').out.trim(), 'B');
  assert.equal(list('--state all').out.trim(), 'A\nB\nC');
  assert.equal(list('--state open --search "C in:title"').out.trim(), '', 'A search does not find an issue the index has not caught up with.');
  assert.equal(list('--state open --search "A in:title"').out.trim(), 'A');
  assert.equal(list('--limit 1').out.trim(), 'A');
  assert.equal(list('--label bug').status, 98, 'An argument it does not model is refused.');
  assert.equal(runIssueStep({ run: "gh issue list --repo other/repo --json title --jq '.[].title'" }).status, 98, 'Another repository is refused.');
  const many = runIssueStep({ issues: Array.from({ length: 31 }, (_, i) => open(`Issue ${i}`)), run: "gh issue list --repo \"$GITHUB_REPOSITORY\" --json title --jq '.[].title'" });
  assert.equal(many.out.trim().split('\n').length, 30, 'gh lists 30 unless told otherwise.');
});

// The script as CI and a person run it, with WordPress.org and the clock played by
// tests/bin/support/fetch-stand-in.mjs. Finding 3 of the first review of #25: the refresh is run to its
// end, writing a copy at a path the test gives, and never the tracked one.

const STAND_IN = fileURLToPath(new URL('./support/fetch-stand-in.mjs', import.meta.url));
const ROOT = fileURLToPath(new URL('../../', import.meta.url));

// Releases of the copy's own branches, from the floor up, so that the copy in the repository can
// stand in for them whenever it was last refreshed.
const SCRIPT_VC = versionCheck(
  [...readCopy(readFileSync(COPY, 'utf8')).table.keys()]
    .filter((branch) => compare(branch, FLOOR) >= 0)
    .sort((a, b) => compare(b, a))
    .map((branch) => `${branch}.1`),
);
const SCRIPT_ROWS = Object.fromEntries(SCRIPT_VC.offers.slice(1).map(({ version }) => [version.replace(/\.1$/, ''), TESTED_PHP]));
const [SCRIPT_NEWEST, ...SCRIPT_OLDER] = Object.keys(SCRIPT_ROWS);
// The review's shape, for the script's branches: the newest WordPress in a table of its own, with a column the older table lacks.
const TWO_TABLES_FOR_SCRIPT = handbookTables([
  { php: NEW_PHP, rows: { [SCRIPT_NEWEST]: NEW_PHP } },
  { php: TESTED_PHP, rows: Object.fromEntries(SCRIPT_OLDER.map((wp) => [wp, TESTED_PHP])) },
]);
// The same, with a third table of branches below the floor, which no job tests and the copy still keeps.
const THREE_TABLES_FOR_SCRIPT = `${TWO_TABLES_FOR_SCRIPT}<p>Older.</p>${handbook({ '6.9': ['8.1'], '6.8': ['8.1'] }, ['8.1', '8.2'])}`;

/**
 * Runs the script, or with `npm` the npm script that a person runs, against the stand-in.
 *
 * @param {string[]} args   The arguments, after the script, or after `npm run <name> --`.
 * @param {object}   given
 * @param {string|null} given.page  The handbook page, or null for a page that answers 503.
 * @param {object|null} [given.check] The version check, or null for one that answers 503.
 * @param {string}   [given.npm]   An npm script to run in place of the script itself.
 * @param {string}   [given.copy]  What the copy at the path given with --copy holds before the run, or undefined for no file.
 */
function runScript(args, { page, check = SCRIPT_VC, npm, copy, env = {} }) {
  const dir = mkdtempSync(join(tmpdir(), 'capstan-ci-matrix-'));
  const output = join(dir, 'output');
  const log = join(dir, 'stand-in.log');
  const copyPath = join(dir, 'copy.json');
  writeFileSync(output, '');
  writeFileSync(log, '');
  if (copy !== undefined) writeFileSync(copyPath, copy);
  const pageFile = join(dir, 'page.html');
  if (typeof page === 'string') writeFileSync(pageFile, page);
  const withCopy = args.map((arg) => arg.replace('{copy}', copyPath));
  const [command, commandArgs] = npm
    ? ['npm', ['run', '--silent', npm, '--', ...withCopy]]
    : [process.execPath, ['--import', STAND_IN, SCRIPT, ...withCopy]];
  const result = spawnSync(command, commandArgs, {
    cwd: ROOT,
    encoding: 'utf8',
    timeout: 60_000,
    env: {
      PATH: process.env.PATH,
      HOME: process.env.HOME,
      ...(npm ? { NODE_OPTIONS: `--import=${pathToFileURL(STAND_IN).href}` } : {}),
      STAND_IN_LOG: log,
      STAND_IN_VERSION_CHECK_URL: VERSION_CHECK,
      STAND_IN_VERSION_CHECK: check === null ? '' : JSON.stringify(check),
      STAND_IN_HANDBOOK_URL: HANDBOOK,
      STAND_IN_HANDBOOK: typeof page === 'string' ? pageFile : '',
      GITHUB_OUTPUT: output,
      ...env,
    },
  });
  const lines = readFileSync(log, 'utf8').split('\n').filter(Boolean);
  return {
    status: result.status,
    out: `${result.stdout}\n${result.stderr}`,
    stdout: result.stdout,
    outputs: readOutputs(readFileSync(output, 'utf8')),
    fetched: lines.filter((line) => line.startsWith('fetch ')).map((line) => line.slice(6)),
    waits: lines.filter((line) => line.startsWith('wait ')).map((line) => Number(line.slice(5))).filter((ms) => ms >= 1000),
    copy: existsSync(copyPath) ? readFileSync(copyPath, 'utf8') : null,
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

const TRACKED = readFileSync(COPY, 'utf8');
const today = () => new Date().toISOString().slice(0, 10);
const OLD_COPY = copyOf(SCRIPT_ROWS, TESTED_PHP, '2020-01-01');

test('in CI, with the page serving, the script sets the matrix and the PHP versions, and no fallback', () => {
  const run = runScript([], { page: handbook(SCRIPT_ROWS), env: { GITHUB_ACTIONS: 'true' } });
  assert.equal(run.status, 0, run.out);
  assert.deepEqual(JSON.parse(run.outputs.matrix), matrix({ versionCheck: SCRIPT_VC, handbook: handbook(SCRIPT_ROWS) }));
  assert.deepEqual(JSON.parse(run.outputs.php), TESTED_PHP);
  assert.ok(!run.outputs.fallback, 'No fallback output, so the issue step does not run.');
  assert.doesNotMatch(run.stdout, /::warning/);
  assert.deepEqual(run.waits, [], 'A page that answers is not asked again.');
});

test('in CI, with the page down, the copy stands in, with a warning that gives the title, the reason and the day the copy was read', () => {
  const copy = readCopy(TRACKED);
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

test('in CI, a PHP column where every row says N is not tested, and is once one row says Y', () => {
  const none = handbook(SCRIPT_ROWS, NEW_PHP);
  const one = handbook({ ...SCRIPT_ROWS, [FLOOR]: NEW_PHP }, NEW_PHP);
  const without = runScript([], { page: none, env: { GITHUB_ACTIONS: 'true' } });
  const with8_5 = runScript([], { page: one, env: { GITHUB_ACTIONS: 'true' } });
  assert.equal(without.status, 0, without.out);
  assert.deepEqual(JSON.parse(without.outputs.php), TESTED_PHP, 'The unit job is not given 8.5.');
  assert.ok(!JSON.parse(without.outputs.matrix).include.some((job) => job.php === '8.5'), 'No WordPress job runs on 8.5.');
  assert.deepEqual(JSON.parse(with8_5.outputs.php), NEW_PHP);
  assert.ok(JSON.parse(with8_5.outputs.matrix).include.some((job) => job.php === '8.5' && job.wordpress === SCRIPT_NEWEST));
});

test('in CI, a page whose tables have different columns is used, and its newest column is tested', () => {
  const run = runScript([], { page: TWO_TABLES_FOR_SCRIPT, env: { GITHUB_ACTIONS: 'true' } });
  assert.equal(run.status, 0, run.out);
  assert.ok(!run.outputs.fallback, 'The copy did not stand in.');
  assert.deepEqual(JSON.parse(run.outputs.php), NEW_PHP);
  assert.deepEqual(JSON.parse(run.outputs.matrix), matrix({ versionCheck: SCRIPT_VC, handbook: TWO_TABLES_FOR_SCRIPT }));
});

test('in CI, a row with a cell too many sends the job to the copy', () => {
  const page = handbook(SCRIPT_ROWS).replace('<td>N</td></tr>', '<td>N</td><td>N</td></tr>');
  const run = runScript([], { page, env: { GITHUB_ACTIONS: 'true' } });
  assert.equal(run.status, 0, run.out);
  assert.ok(run.outputs.fallback, 'The copy stood in.');
  assert.match(run.outputs.fallback, new RegExp(SCRIPT_NEWEST.replace('.', '\\.')));
});

test('a page that does not answer is asked three times, after waits of 15 and 30 seconds', () => {
  // Follow-up 5 of the first review of #25: WordPress.org answers 429 to requests close together.
  const run = runScript([], { page: null });
  assert.equal(run.fetched.filter((url) => url === HANDBOOK).length, 3);
  assert.deepEqual(run.waits, [15_000, 30_000]);
});

test('with --copy, the script reads the copy there, and not the tracked one', () => {
  const elsewhere = copyOf({ ...SCRIPT_ROWS, [FLOOR]: ['8.1', '8.2'] }, TESTED_PHP, '2026-11-11');
  const run = runScript(['--copy={copy}'], { page: null, copy: elsewhere, env: { GITHUB_ACTIONS: 'true' } });
  assert.equal(run.status, 0, run.out);
  assert.match(run.stdout, /2026-11-11/, 'The warning gives the day that copy was read.');
  assert.deepEqual(JSON.parse(run.outputs.matrix), matrix({ versionCheck: SCRIPT_VC, table: readCopy(elsewhere).table }));
});

test('with --copy at a file that is not there, and the page down, the job fails', () => {
  const run = runScript(['--copy={copy}'], { page: null });
  assert.notEqual(run.status, 0, run.out);
  assert.match(run.out, /copy/i);
});

test('--copy= with no path is refused', () => {
  const run = runScript(['--copy='], { page: handbook(SCRIPT_ROWS) });
  assert.notEqual(run.status, 0);
});

test('npm run ci:refresh-compatibility writes the page\'s whole table to the copy, with the day it was read', () => {
  // Every table and every row, those below the floor too: the copy is the page's table, not the matrix.
  const page = THREE_TABLES_FOR_SCRIPT;
  const before = today();
  const run = runScript(['--copy={copy}'], { npm: 'ci:refresh-compatibility', page, copy: OLD_COPY });
  assert.equal(run.status, 0, run.out);
  assert.ok(run.copy, 'A copy was written.');
  const written = readCopy(run.copy);
  assert.ok([before, today()].includes(written.read), `Read today, not ${written.read}.`);
  assert.deepEqual(written.table, compatibility(page), 'The whole table the page holds.');
  assert.ok(written.table.has('6.8'), 'With the rows below the floor.');
  assert.equal(run.copy, writeCopy(compatibility(page), written.read), 'In the form writeCopy() writes.');
  assert.ok(run.fetched.includes(HANDBOOK));
  assert.equal(readFileSync(COPY, 'utf8'), TRACKED, 'The tracked copy is untouched.');
});

test('a refresh writes a copy where none was before', () => {
  const run = runScript(['--refresh', '--copy={copy}'], { page: handbook(SCRIPT_ROWS) });
  assert.equal(run.status, 0, run.out);
  assert.deepEqual(readCopy(run.copy).table, compatibility(handbook(SCRIPT_ROWS)));
});

// Rob, on #23: the refresh refuses to write a copy that today's matrix cannot be made from.
const lacking = (branch) => Object.fromEntries(Object.entries(SCRIPT_ROWS).filter(([wp]) => wp !== branch));
for (const [what, given] of [
  ['the page lacks the row for the floor, and has every other', { page: handbook(lacking(FLOOR)) }],
  ['the page lacks the row for the second newest WordPress', { page: handbook(lacking(SCRIPT_VC.offers[2].version.replace(/\.1$/, ''))) }],
  ['a row has one cell fewer than its table has columns', { page: handbook(SCRIPT_ROWS).replace('<td>N</td></tr>', '</tr>') }],
  ['a cell is neither Y nor N', { page: handbook({ ...SCRIPT_ROWS, [FLOOR]: (p) => (p === '8.2' ? 'Beta' : 'Y') }) }],
  ['no row says Y for a PHP version from 8.1 up', { page: handbook(Object.fromEntries(Object.keys(SCRIPT_ROWS).map((wp) => [wp, ['8.0']]))) }],
  ['the page has no table', { page: '<p>Moved.</p>' }],
  ['the page does not answer', { page: null }],
  ['the version check does not answer', { page: handbook(SCRIPT_ROWS), check: null }],
  ['the version check offers no release', { page: handbook(SCRIPT_ROWS), check: { offers: [] } }],
]) {
  test(`npm run ci:refresh-compatibility refuses, and leaves the copy as it was, when ${what}`, () => {
    const run = runScript(['--copy={copy}'], { npm: 'ci:refresh-compatibility', copy: OLD_COPY, ...given });
    assert.notEqual(run.status, 0, run.out);
    assert.equal(run.copy, OLD_COPY, 'The copy is as it was.');
    assert.doesNotMatch(run.out, /^Wrote /m, 'It does not say it wrote.');
    assert.equal(readFileSync(COPY, 'utf8'), TRACKED, 'The tracked copy is untouched.');
  });
}

test('the refusal says why, naming what the matrix lacks', () => {
  const run = runScript(['--refresh', '--copy={copy}'], { page: handbook(lacking(FLOOR)), copy: OLD_COPY });
  assert.match(run.out, new RegExp(`not written[^\\n]*${FLOOR.replace('.', '\\.')}`));
});

test('--refresh refuses to run in GitHub Actions, reads nothing, and writes nothing', () => {
  const run = runScript(['--refresh', '--copy={copy}'], { page: handbook(SCRIPT_ROWS), copy: OLD_COPY, env: { GITHUB_ACTIONS: 'true' } });
  assert.notEqual(run.status, 0);
  assert.deepEqual(run.fetched, [], 'It asked WordPress.org for nothing.');
  assert.equal(run.copy, OLD_COPY);
  assert.equal(readFileSync(COPY, 'utf8'), TRACKED);
});

test('the fetch stand-in serves only what it is given, and does not wait', () => {
  // Checked here, so that a test above cannot pass because the stand-in is wrong.
  const probe = (code, env = {}) =>
    spawnSync(process.execPath, ['--import', STAND_IN, '--input-type=module', '-e', code], {
      encoding: 'utf8',
      env: { PATH: process.env.PATH, STAND_IN_LOG: join(mkdtempSync(join(tmpdir(), 'capstan-probe-')), 'log'), STAND_IN_HANDBOOK_URL: HANDBOOK, STAND_IN_VERSION_CHECK_URL: VERSION_CHECK, ...env },
    });
  assert.equal(probe(`const r = await fetch(${JSON.stringify(HANDBOOK)}); process.stdout.write(String(r.status));`).stdout, '503');
  assert.notEqual(probe("await fetch('https://example.org/')").status, 0, 'Any other address is refused.');
  const started = Date.now();
  assert.equal(probe('await new Promise((resolve) => setTimeout(resolve, 60_000));').status, 0);
  assert.ok(Date.now() - started < 10_000, 'A wait of a minute takes no time.');
});

// Finding 6 of the third review of #22: --test-concurrency, which test:site uses, came in Node 20.10.

test('every Node version package.json allows knows --test-concurrency', () => {
  const engines = JSON.parse(readFileSync(new URL('../../package.json', import.meta.url), 'utf8')).engines.node;
  const floor = engines.match(/^>=\s*(\d+(?:\.\d+)*)$/);
  assert.ok(floor, `engines.node is a floor: ${engines}`);
  assert.ok(compare(floor[1], '20.10') >= 0, `${engines} allows Node 20.0 to 20.9, which stop at --test-concurrency.`);
});

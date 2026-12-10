// The brief's second rule: CI runs the integration suite on every PHP version from 8.1 to the
// newest, and on WordPress 7.0 and the two newest releases. Settled on issue #2: every PHP version
// on the newest WordPress, and each older WordPress on PHP 8.1 and on the newest PHP that
// WordPress lists as compatible with it, each on a single site and on multisite. The releases and
// the compatibility table are read when CI runs, and a page that cannot be read fails the job.
//
// Run with: npm run test:bin

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { matrix, PHP, FLOOR, SITES, compare } from '../../bin/ci-matrix.mjs';

const TESTED_PHP = ['8.1', '8.2', '8.3', '8.4'];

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

const sources = {
  versionCheck: versionCheck(['7.5-beta1', '7.4.1', '7.3.2', '7.2.9', '7.1.5', '7.0.9', '6.9.12']),
  handbook: handbook({
    '7.4': ['8.1', '8.2', '8.3', '8.4'],
    '7.3': ['8.1', '8.2', '8.3'],
    '7.2': ['8.1', '8.2', '8.3'],
    '7.1': ['8.1', '8.2'],
    '7.0': ['8.1', '8.2'],
    '6.9': ['8.1'],
  }),
  php: TESTED_PHP,
};

const pairs = (result) => result.include.map((job) => `${job.core.split('#')[1]} ${job.php} ${job.site}`);
const both = (version, php) => SITES.map((site) => `${version} ${php} ${site}`);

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
  const result = matrix({ ...sources, handbook: handbook({ ...rows(), '7.4': ['8.1', '8.2', '8.3'] }) });
  assert.ok(pairs(result).includes('7.4.1 8.4 single'));
  function rows() {
    return { '7.3': ['8.1', '8.2', '8.3'], '7.2': ['8.1'], '7.1': ['8.1'], '7.0': ['8.1', '8.2'] };
  }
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

test('the PHP versions tested are 8.1 to 8.6, the floor is 7.0, and both kinds of site run', () => {
  assert.deepEqual(PHP, ['8.1', '8.2', '8.3', '8.4', '8.5', '8.6']);
  assert.equal(FLOOR, '7.0');
  assert.deepEqual([...SITES].sort(), ['multisite', 'single']);
});

test('the PHP list here is the one the unit job runs', async () => {
  const { readFile } = await import('node:fs/promises');
  const workflow = await readFile(new URL('../../.github/workflows/ci.yml', import.meta.url), 'utf8');
  const unit = workflow.match(/php: \[([^\]]+)\]/);
  assert.ok(unit, 'The unit job lists its PHP versions.');
  assert.deepEqual(unit[1].split(',').map((v) => v.trim().replace(/'/g, '')), PHP);
});

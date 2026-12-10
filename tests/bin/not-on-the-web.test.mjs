// Follow-up 3 of the review of #22 (issue #23): the WordPress that wp-env starts mounts tests/ and
// vendor/ below its web root, so that the integration suite can run inside it, and nothing in them is
// for a browser. tests/wp-env/htaccess refuses every request for them (docs/README.md, "The
// integration suite"). Without it the local site would serve both folders, and wp-env listens on
// every interface.
//
// The first two tests read the files that set this up, and run in npm run test:bin. The last asks
// the running site, so it runs only in npm run test:site, which CI runs in the WordPress job.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { posix } from 'node:path';
import { wp } from '../../bin/wp-env.mjs';

const skip = process.env.CAPSTAN_SITE_TEST === '1' ? false : 'It needs the running site. Run it with: npm run test:site';
const config = JSON.parse(readFileSync(new URL('../../.wp-env.json', import.meta.url), 'utf8'));
const HTACCESS = './tests/wp-env/htaccess';

test('the refusal says to refuse every request', () => {
  const rules = readFileSync(new URL(`../../${HTACCESS}`, import.meta.url), 'utf8')
    .split('\n')
    .map((line) => line.trim())
    .filter((line) => line !== '' && !line.startsWith('#'));
  assert.deepEqual(rules, ['Require all denied']);
});

test('every folder of the repository mounted below the web root sits in a folder the refusal covers', () => {
  const mappings = Object.entries(config.mappings ?? {});
  const refused = mappings.filter(([, from]) => from === HTACCESS).map(([to]) => posix.dirname(to));
  assert.ok(refused.length > 0, 'The refusal is mounted as an .htaccess.');
  for (const [to] of mappings.filter(([, from]) => from === HTACCESS)) assert.equal(posix.basename(to), '.htaccess');

  const mounted = mappings.filter(([, from]) => from !== HTACCESS);
  assert.ok(mounted.some(([, from]) => from === './tests'), 'tests/ is mounted.');
  assert.ok(mounted.some(([, from]) => from === './vendor'), 'vendor/ is mounted.');
  for (const [to, from] of mounted) {
    assert.ok(
      refused.some((folder) => to.startsWith(`${folder}/`)),
      `${from}, mounted at ${to}, is below a folder whose .htaccess refuses it.`,
    );
  }
});

test('the site refuses every request for tests/ and vendor/', { skip, timeout: 120_000 }, async () => {
  const site = wp(['option', 'get', 'siteurl']).replace(/\/$/, '');
  const below = 'wp-content/capstan-tests';
  const paths = [
    'tests/php/Integration/bootstrap.php',
    'tests/php/Integration/phpunit.xml.dist',
    'tests/contract/not-yet-served.txt',
    'tests/',
    'vendor/autoload.php',
    'vendor/composer/installed.json',
    'vendor/',
    '.htaccess',
  ];
  // Each is there, so a refusal is not a file that was missing.
  for (const path of paths.filter((path) => !path.endsWith('/'))) {
    wp(['eval', `exit( file_exists( WP_CONTENT_DIR . '/capstan-tests/${path}' ) ? 0 : 1 );`]);
  }
  for (const path of paths) {
    const response = await fetch(`${site}/${below}/${path}`, { redirect: 'manual' });
    assert.equal(response.status, 403, `${below}/${path} answered ${response.status}.`);
  }
});

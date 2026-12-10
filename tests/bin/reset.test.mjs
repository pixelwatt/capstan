// The brief's third rule: the reset puts the site back to a known set of records before a run.
// Settled on issue #2: `npm run env:reset` empties the site's database from outside WordPress with
// `wp-env reset`, Capstan upgrades from nothing, and the test addon's seed adds the known callers
// and records.
//
// It resets the WordPress that wp-env runs for this folder, three times, so it runs only when asked:
//   npm run test:site
// CI runs it in the WordPress job.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { resetSite } from '../../bin/reset-site.mjs';
import { wp, wpJson } from '../../bin/wp-env.mjs';

const asked = process.env.CAPSTAN_SITE_TEST === '1';
const skip = asked ? false : 'It resets the local site. Run it with: npm run test:site';

const logins = () => wpJson(['user', 'list', '--field=user_login', '--format=json']).sort();
const capstanOptions = () => wpJson(['option', 'list', '--search=capstan*', '--field=option_name', '--format=json']).sort();

test('the reset puts the site back to the same known set, and removes what a run left behind', { skip, timeout: 600_000 }, () => {
  const first = resetSite();
  assert.ok(first.callers.includes('site_admin'), 'The site admin is among the callers.');
  const knownLogins = logins();
  const knownOptions = capstanOptions();

  // What a run might leave behind: a user, an option of Capstan's, and a stored schema version.
  wp(['user', 'create', 'leftbehind', 'leftbehind@example.org', '--role=editor']);
  wp(['option', 'update', 'capstan_left_behind', 'yes']);
  assert.ok(logins().includes('leftbehind'));

  const second = resetSite();

  assert.deepEqual(second, first, 'The seed made the same callers and the same records.');
  assert.deepEqual(logins(), knownLogins, 'Only the known users are on the site.');
  assert.deepEqual(capstanOptions(), knownOptions, "Only the known options of Capstan's are on the site.");
});

test('the seed refuses on a site that was not reset', { skip, timeout: 600_000 }, () => {
  resetSite();
  assert.throws(() => wpJson(['capstan-test', 'seed']));
});

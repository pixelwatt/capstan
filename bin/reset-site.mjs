#!/usr/bin/env node
// Puts the local WordPress back to the known set of callers and records.
//
// No plugin, the core included, holds code that empties Capstan's records for a test. So the reset is done from outside WordPress, in two steps:
//
//   1. `wp-env reset` empties the site's database, installs WordPress again and activates the four
//      plugins. Capstan then upgrades from nothing, the first time WordPress loads.
//   2. The test addon's command adds the known callers and records, through Capstan's services.
//      It refuses on a site that holds records it did not make, so step 1 has to come first.
//
// Run it with `npm run env:reset`. It prints what the seed made, as JSON.
import { pathToFileURL } from 'node:url';
import { wp, wpEnv, wpJson } from './wp-env.mjs';

/**
 * Empties the database and installs WordPress again, with the four plugins active.
 *
 * On a network, wp-env installs WordPress while wp-config.php already says the site is a network.
 * WordPress then looks for the network's tables before the installer has made them, and logs one
 * database error of its own. CI fails when anything is in the debug log, so the log is switched off
 * for the install. wp-env writes its settings back to wp-config.php after it installs WordPress and
 * before it activates the plugins, so the log is on again by the time Capstan first loads. That
 * order is wp-env's own, so it is checked: the reset fails if the setting is not as it was.
 */
function emptySite() {
  const network = JSON.parse(wpEnv(['status', '--json'], { capture: true })).config?.multisite === true;
  if (!network) {
    wpEnv(['reset', 'development']);
    return;
  }

  const logging = wp(['config', 'get', 'WP_DEBUG_LOG']);
  wp(['config', 'set', 'WP_DEBUG_LOG', 'false', '--raw']);
  wpEnv(['reset', 'development']);
  if (wp(['config', 'get', 'WP_DEBUG_LOG']) !== logging) {
    throw new Error(
      'wp-env did not put WP_DEBUG_LOG back while it reset the site, so what Capstan logged as it loaded is lost. `npm run env:start` writes the setting again.',
    );
  }
}

/** Resets the site and returns what the seed made: `{ callers: string[], records: { [name]: id } }`. */
export function resetSite() {
  emptySite();
  const known = wpJson(['capstan-test', 'seed']);
  if (!Array.isArray(known.callers) || typeof known.records !== 'object' || known.records === null) {
    throw new Error('The seed did not say what it made.');
  }
  return known;
}

// Only when this file is the script that was run, and not when contract-tests.mjs imports it.
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    console.log(JSON.stringify(resetSite()));
  } catch (error) {
    console.error(error.message);
    process.exit(1);
  }
}

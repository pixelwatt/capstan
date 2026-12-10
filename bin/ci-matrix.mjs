#!/usr/bin/env node
// Works out which pairs of PHP and WordPress the integration suite runs on in CI.
//
// The core spec, under "Licence, distribution and requirements": tests run on every PHP version from
// 8.1 to the newest release, and on WordPress 7.0 and the two newest releases. Settled on issue #2:
// not every pair. Every PHP version runs on the newest WordPress. Each older WordPress runs on
// PHP 8.1 and on the newest PHP that WordPress lists as compatible with it. Each pair runs on a
// single site and on multisite.
//
// The WordPress releases and WordPress's own compatibility table are read from WordPress.org when
// CI runs, so the matrix follows a release without an edit here. When a page cannot be read as
// expected this fails, and never guesses.
//
//   node bin/ci-matrix.mjs    Prints the matrix. In GitHub Actions it also sets the output "matrix".
import { appendFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

/** Every released PHP version from the floor up. Add the next one here when it is released. */
export const PHP = ['8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];

/** The oldest WordPress the plugins support. */
export const FLOOR = '7.0';

export const SITES = ['single', 'multisite'];

export const VERSION_CHECK = 'https://api.wordpress.org/core/version-check/1.7/';
export const HANDBOOK = 'https://make.wordpress.org/core/handbook/references/php-compatibility-and-wordpress-versions/';

/** Compares two versions such as 7.2 and 7.10, or 7.0.9 and 7.0.10, part by part as numbers. */
export function compare(a, b) {
  const left = a.split('.').map(Number);
  const right = b.split('.').map(Number);
  for (let i = 0; i < Math.max(left.length, right.length); i++) {
    const difference = (left[i] ?? 0) - (right[i] ?? 0);
    if (difference !== 0) return difference;
  }
  return 0;
}

/**
 * The newest release of each WordPress branch on offer, newest branch first.
 *
 * @param {{offers: {version: string}[]}} versionCheck The answer of WordPress.org's version check.
 * @returns {{branch: string, version: string}[]} Such as { branch: '7.1', version: '7.1.5' }.
 */
export function releases(versionCheck) {
  if (!Array.isArray(versionCheck?.offers)) throw new Error("WordPress.org's version check did not list its offers.");
  const newest = new Map();
  for (const { version } of versionCheck.offers) {
    // A release is two or three numbers. A beta, a release candidate and a nightly build are not releases.
    if (typeof version !== 'string' || !/^\d+\.\d+(\.\d+)?$/.test(version)) continue;
    const branch = version.split('.').slice(0, 2).join('.');
    if (!newest.has(branch) || compare(version, newest.get(branch)) > 0) newest.set(branch, version);
  }
  return [...newest]
    .map(([branch, version]) => ({ branch, version }))
    .sort((a, b) => compare(b.branch, a.branch));
}

const text = (cell) => cell.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim();
const cells = (row, tag) => [...row.matchAll(new RegExp(`<${tag}\\b[^>]*>(.*?)</${tag}>`, 'gs'))].map((match) => text(match[1]));

/**
 * WordPress's own table of which PHP versions each WordPress branch is compatible with.
 *
 * @param {string} html The handbook page "PHP Compatibility and WordPress Versions".
 * @returns {Map<string, Map<string, string>>} For each WordPress branch, what its row says under each PHP version.
 */
export function compatibility(html) {
  const table = new Map();
  for (const [, body] of html.matchAll(/<table\b[^>]*>(.*?)<\/table>/gs)) {
    const rows = [...body.matchAll(/<tr\b[^>]*>(.*?)<\/tr>/gs)].map((match) => match[1]);
    const heads = rows.length > 0 ? cells(rows[0], 'th') : [];
    // The compatibility tables are the ones whose first heading names both WordPress and PHP.
    if (heads.length < 2 || !/WP/.test(heads[0]) || !/PHP/.test(heads[0])) continue;

    for (const row of rows.slice(1)) {
      const [branch, ...marks] = cells(row, 'td');
      if (branch === undefined || !/^\d+\.\d+$/.test(branch) || table.has(branch)) continue;
      const line = new Map();
      marks.forEach((mark, index) => {
        const php = heads[index + 1];
        // A heading such as "5.6 and older" is not one PHP version, and none of those is tested.
        if (php !== undefined && /^\d+\.\d+$/.test(php)) line.set(php, mark);
      });
      table.set(branch, line);
    }
  }
  if (table.size === 0) throw new Error("WordPress's PHP compatibility table could not be found on the handbook page.");
  return table;
}

/**
 * The newest PHP version, of the ones tested, that WordPress lists as compatible with a branch.
 *
 * @throws When the table has no row for the branch, a cell that is neither Y nor N, or no compatible version.
 */
export function newestCompatible(table, branch, php = PHP) {
  const line = table.get(branch);
  if (!line) throw new Error(`WordPress's PHP compatibility table has no row for WordPress ${branch}.`);
  let newest = null;
  for (const version of php) {
    const mark = line.get(version);
    if (mark !== 'Y' && mark !== 'N') {
      throw new Error(`WordPress's PHP compatibility table does not say Y or N for WordPress ${branch} on PHP ${version}.`);
    }
    if (mark === 'Y' && (newest === null || compare(version, newest) > 0)) newest = version;
  }
  if (newest === null) throw new Error(`WordPress lists no tested PHP version as compatible with WordPress ${branch}.`);
  return newest;
}

/**
 * The matrix for the WordPress job.
 *
 * @param {object} sources
 * @param {object} sources.versionCheck The answer of WordPress.org's version check.
 * @param {string} sources.handbook     The handbook page with the compatibility table.
 * @returns {{include: {name: string, wordpress: string, core: string, php: string, site: string}[]}}
 */
export function matrix({ versionCheck, handbook, php = PHP, floor = FLOOR, sites = SITES }) {
  const offered = releases(versionCheck);
  if (offered.length === 0) throw new Error("WordPress.org's version check offered no release.");
  if (compare(offered[0].branch, floor) < 0) throw new Error(`The newest WordPress on offer, ${offered[0].version}, is older than ${floor}.`);

  // The floor and the two newest branches. On the day the floor is one of the two newest, that is two branches or one.
  const wanted = [offered[0]];
  if (offered[1] && compare(offered[1].branch, floor) >= 0) wanted.push(offered[1]);
  if (!wanted.some((release) => release.branch === floor)) {
    // A branch that WordPress.org no longer offers is taken from its branch in WordPress's repository.
    wanted.push(offered.find((release) => release.branch === floor) ?? { branch: floor, version: null });
  }

  const table = wanted.length > 1 ? compatibility(handbook) : null;
  const include = [];
  wanted.forEach((release, index) => {
    const versions = index === 0 ? php : [...new Set([php[0], newestCompatible(table, release.branch, php)])];
    for (const version of versions) {
      for (const site of sites) {
        include.push({
          name: `${release.branch} on PHP ${version}, ${site === 'single' ? 'single site' : site}`,
          wordpress: release.branch,
          core: `WordPress/WordPress#${release.version ?? `${release.branch}-branch`}`,
          php: version,
          site,
        });
      }
    }
  });
  return { include };
}

/** Fetches a page from WordPress.org, and tries again when it does not answer. */
async function read(url, attempts = 3) {
  let last;
  for (let attempt = 1; attempt <= attempts; attempt++) {
    try {
      const reply = await fetch(url, { signal: AbortSignal.timeout(20_000) });
      if (!reply.ok) throw new Error(`${url} answered ${reply.status}`);
      return await reply.text();
    } catch (error) {
      last = error;
    }
  }
  throw new Error(`Could not read ${url}: ${last.message}`);
}

// Only when this file is the script that was run, and not when a test imports it.
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    const [versionCheck, handbook] = await Promise.all([read(VERSION_CHECK), read(HANDBOOK)]);
    const result = matrix({ versionCheck: JSON.parse(versionCheck), handbook });
    for (const pair of result.include) console.log(`WordPress ${pair.name} (${pair.core})`);
    if (process.env.GITHUB_OUTPUT) appendFileSync(process.env.GITHUB_OUTPUT, `matrix=${JSON.stringify(result)}\n`);
  } catch (error) {
    console.error(error.message);
    process.exit(1);
  }
}

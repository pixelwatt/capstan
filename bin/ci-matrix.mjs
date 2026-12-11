#!/usr/bin/env node
// Works out which pairs of PHP and WordPress the integration suite runs on in CI, and which PHP
// versions the unit tests run on.
//
// The core spec, under "Licence, distribution and requirements": tests run on every PHP version from
// 8.1 to the newest release, and on WordPress 7.0 and the two newest releases. Settled on issue #2:
// not every pair. Every PHP version runs on the newest WordPress. Each older WordPress runs on
// PHP 8.1 and on the newest PHP that WordPress lists as compatible with it. Each pair runs on a
// single site and on multisite.
//
// The WordPress releases and WordPress's own compatibility table are read from WordPress.org when
// CI runs, so the matrix follows a release of WordPress or of PHP without an edit here. The PHP
// versions are those from 8.1 up that the table lists as compatible with some WordPress (issue #23,
// follow-up 6, as settled after the first review of #25). A PHP version that is not a column of the
// table holding a branch's row counts as N for that branch.
//
// When the compatibility page does not answer, or its table cannot be read or used, the matrix is
// worked out from the copy of the table kept in bin/php-compatibility.json, and the script says so.
// CI then opens an issue, unless one is open already. A copy that lacks what the matrix needs still
// fails: nothing is guessed. The copy is refreshed by a person, in a pull request, and never by CI
// (issue #23, number 7). When the version check cannot be read, this fails: there is no copy of it.
//
//   node bin/ci-matrix.mjs            Prints the matrix. In GitHub Actions it also sets the outputs
//                                     "matrix", "php" and, when the copy was used, "fallback".
//   node bin/ci-matrix.mjs --refresh  Reads the compatibility page and writes the copy again, unless
//                                     today's matrix cannot be made from it.
//                                     npm run ci:refresh-compatibility runs it.
//   --copy=<path>                     Reads or writes the copy at another path, for a test.
import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';

/** The oldest PHP the plugins support. No older PHP version is tested. */
export const PHP_FLOOR = '8.1';

/** The oldest WordPress the plugins support. */
export const FLOOR = '7.0';

export const SITES = ['single', 'multisite'];

export const VERSION_CHECK = 'https://api.wordpress.org/core/version-check/1.7/';
export const HANDBOOK = 'https://make.wordpress.org/core/handbook/references/php-compatibility-and-wordpress-versions/';

/** The copy of the compatibility table that stands in when the handbook page cannot be used. */
export const COPY = fileURLToPath(new URL('./php-compatibility.json', import.meta.url));

/** The title of the issue CI opens when it used the copy. The workflow names it too. */
export const ISSUE = "CI could not read WordPress's compatibility page";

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
      // Settled on #23: a row with more or fewer cells than its table has columns cannot be read.
      if (marks.length !== heads.length - 1) {
        throw new Error(`The row for WordPress ${branch} in WordPress's PHP compatibility table has ${marks.length} cells under ${heads.length - 1} PHP columns, so the table cannot be read.`);
      }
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
 * The PHP versions to test, oldest first: each from the floor up that WordPress says Y for on some
 * version. Settled on #23: a column is not a release, and a PHP version is tested once WordPress
 * lists it as compatible with some WordPress.
 *
 * @param {Map<string, Map<string, string>>} table What compatibility() or readCopy() gives.
 * @throws When no row says Y for a PHP version from the floor up.
 */
export function phpVersions(table, floor = PHP_FLOOR) {
  const found = new Set();
  for (const line of table.values()) {
    for (const [version, mark] of line) {
      if (mark === 'Y' && compare(version, floor) >= 0) found.add(version);
    }
  }
  if (found.size === 0) throw new Error(`WordPress's PHP compatibility table lists no PHP version from ${floor} up as compatible with any WordPress.`);
  return [...found].sort(compare);
}

/**
 * The newest PHP version, of the ones tested, that WordPress lists as compatible with a branch.
 *
 * Settled on #23: a PHP version that is not a column of the table holding the branch's row was never
 * listed for that branch, and counts as N.
 *
 * @throws When the table has no row for the branch, a cell that is neither Y nor N, or no compatible version.
 */
export function newestCompatible(table, branch, php = phpVersions(table)) {
  const line = table.get(branch);
  if (!line) throw new Error(`WordPress's PHP compatibility table has no row for WordPress ${branch}.`);
  let newest = null;
  for (const version of php) {
    const mark = line.has(version) ? line.get(version) : 'N';
    if (mark !== 'Y' && mark !== 'N') {
      throw new Error(`WordPress's PHP compatibility table does not say Y or N for WordPress ${branch} on PHP ${version}.`);
    }
    if (mark === 'Y' && (newest === null || compare(version, newest) > 0)) newest = version;
  }
  if (newest === null) throw new Error(`WordPress lists no tested PHP version as compatible with WordPress ${branch}.`);
  return newest;
}

/**
 * The WordPress releases to test: the floor and the two newest branches, newest first.
 *
 * @param {{offers: {version: string}[]}} versionCheck The answer of WordPress.org's version check.
 * @returns {{branch: string, version: string|null}[]} A version of null is a branch WordPress.org no longer offers.
 */
export function branches(versionCheck, floor = FLOOR) {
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
  return wanted;
}

/**
 * The jobs for the WordPress job, from the releases to test and a compatibility table.
 *
 * @returns {{include: {name: string, wordpress: string, core: string, php: string, site: string}[]}}
 */
function jobs(wanted, table, php, sites) {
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

/**
 * The matrix for the WordPress job.
 *
 * @param {object} sources
 * @param {object}   sources.versionCheck The answer of WordPress.org's version check.
 * @param {string}   [sources.handbook]   The handbook page with the compatibility table.
 * @param {Map}      [sources.table]      The compatibility table itself, in place of the page.
 * @param {string[]} [sources.php]        The PHP versions to test. By default, phpVersions() of the table.
 * @returns {{include: {name: string, wordpress: string, core: string, php: string, site: string}[]}}
 */
export function matrix({ versionCheck, handbook, table, php, floor = FLOOR, sites = SITES }) {
  const wanted = branches(versionCheck, floor);
  const found = table ?? compatibility(handbook);
  return jobs(wanted, found, php ?? phpVersions(found), sites);
}

/**
 * The copy of the compatibility table, as the JSON kept in bin/php-compatibility.json.
 *
 * @param {Map<string, Map<string, string>>} table What compatibility() gives.
 * @param {string} read The day the page was read, such as 2026-12-10.
 */
export function writeCopy(table, read) {
  const rows = Object.fromEntries([...table].map(([branch, line]) => [branch, Object.fromEntries(line)]));
  const copy = {
    about: 'A copy of the table on the handbook page below, for when CI cannot read the page. Refresh it with npm run ci:refresh-compatibility, in a pull request. Never edit it by hand.',
    source: HANDBOOK,
    read,
    table: rows,
  };
  return `${JSON.stringify(copy, null, '\t')}\n`;
}

/**
 * The copy of the compatibility table, read back.
 *
 * @param {string} json What writeCopy() wrote.
 * @returns {{read: string, table: Map<string, Map<string, string>>}}
 * @throws When the copy is not in the shape writeCopy() writes.
 */
export function readCopy(json) {
  let copy;
  try {
    copy = JSON.parse(json);
  } catch {
    throw new Error('The copy of the compatibility table is not JSON.');
  }
  const rows = copy?.table;
  if (typeof copy?.read !== 'string' || typeof rows !== 'object' || rows === null || Array.isArray(rows)) {
    throw new Error('The copy of the compatibility table does not say when it was read, or holds no table.');
  }
  const table = new Map();
  for (const [branch, line] of Object.entries(rows)) {
    if (!/^\d+\.\d+$/.test(branch) || typeof line !== 'object' || line === null || Array.isArray(line)) {
      throw new Error(`The copy of the compatibility table has a row it cannot read: ${branch}.`);
    }
    table.set(branch, new Map(Object.entries(line).filter(([php, mark]) => /^\d+\.\d+$/.test(php) && typeof mark === 'string')));
  }
  if (table.size === 0) throw new Error('The copy of the compatibility table has no rows.');
  return { read: copy.read, table };
}

/**
 * What CI runs: the matrix, the PHP versions, and whether the copy stood in for the handbook page.
 *
 * Anything that stops the page's table from being used, from no answer to a cell that is neither
 * Y nor N, sends it to the copy. The copy is then held to the same rules, so a copy that lacks a
 * row the matrix needs fails as the page would.
 *
 * @param {object} sources
 * @param {object}       sources.versionCheck The answer of WordPress.org's version check. There is no copy of it.
 * @param {string|Error} sources.handbook     The handbook page, or why it could not be read.
 * @param {string|Error} sources.copy         The copy in bin/php-compatibility.json, or why it could not be read.
 * @returns {{matrix: {include: object[]}, php: string[], fallback: null|{reason: string, read: string}}}
 * @throws When the version check cannot be used, or when the page cannot be used and the copy cannot stand in.
 */
export function plan({ versionCheck, handbook, copy, floor = FLOOR, sites = SITES }) {
  // Outside the fallback: the copy cannot stand in for the version check.
  const wanted = branches(versionCheck, floor);

  try {
    if (handbook instanceof Error) throw handbook;
    const table = compatibility(handbook);
    const php = phpVersions(table);
    return { matrix: jobs(wanted, table, php, sites), php, fallback: null };
  } catch (error) {
    // Ended as a sentence, because more is said after it.
    const reason = /[.!?]$/.test(error.message) ? error.message : `${error.message}.`;
    let kept;
    try {
      if (copy instanceof Error) throw copy;
      kept = readCopy(copy);
    } catch (copyError) {
      throw new Error(`${reason} The copy of the table in the repository cannot stand in for it: ${copyError.message}`);
    }
    try {
      const php = phpVersions(kept.table);
      return { matrix: jobs(wanted, kept.table, php, sites), php, fallback: { reason, read: kept.read } };
    } catch (copyError) {
      throw new Error(`${reason} The copy of the table in the repository, read on ${kept.read}, cannot stand in for it: ${copyError.message}`);
    }
  }
}

/** The seconds to wait before each try after the first. WordPress.org answers 429 to requests close together. */
const WAITS = [15, 30];

/** Fetches a page from WordPress.org, and tries again, after a wait, when it does not answer. */
async function read(url, waits = WAITS) {
  let last;
  for (let attempt = 0; attempt <= waits.length; attempt++) {
    if (attempt > 0) await new Promise((resolve) => setTimeout(resolve, waits[attempt - 1] * 1000));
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

/**
 * Reads the handbook page and writes the copy again. A person runs it, and commits the copy in a pull request.
 *
 * Settled on #23: it refuses to write a copy that today's matrix cannot be made from, so that a
 * refresh never leaves the copy unable to stand in.
 *
 * @param {string} path Where to write the copy.
 */
async function refresh(path) {
  if (process.env.GITHUB_ACTIONS) throw new Error('The copy of the compatibility table is refreshed in a pull request, and never by CI.');
  const [versionCheck, handbook] = await Promise.all([read(VERSION_CHECK), read(HANDBOOK)]);
  const wanted = branches(JSON.parse(versionCheck));
  const table = compatibility(handbook);
  let php;
  try {
    php = phpVersions(table);
    jobs(wanted, table, php, SITES);
  } catch (error) {
    throw new Error(`The copy was not written, because today's matrix cannot be made from the page's table: ${error.message}`);
  }
  writeFileSync(path, writeCopy(table, new Date().toISOString().slice(0, 10)));
  console.log(`Wrote ${table.size} WordPress branches, with PHP ${php.join(', ')} tested, to ${path}.`);
}

/**
 * Works out the matrix, prints it, and in GitHub Actions sets the job's outputs.
 *
 * @param {string} path Where the copy is.
 */
async function run(path) {
  const [versionCheck, handbook] = await Promise.all([read(VERSION_CHECK), read(HANDBOOK).catch((error) => error)]);
  let copy;
  try {
    copy = readFileSync(path, 'utf8');
  } catch (error) {
    copy = new Error(`${path} could not be read: ${error.message}`);
  }

  const result = plan({ versionCheck: JSON.parse(versionCheck), handbook, copy });
  if (result.fallback) {
    const said = `${result.fallback.reason} The matrix was worked out from the copy of the table in the repository, read on ${result.fallback.read}.`;
    // In GitHub Actions a warning shows on the run's summary as well as in the log.
    console.log(process.env.GITHUB_ACTIONS ? `::warning title=${ISSUE}::${said.replace(/\s+/g, ' ')}` : `${ISSUE}. ${said}`);
  }
  console.log(`PHP ${result.php.join(', ')}`);
  for (const pair of result.matrix.include) console.log(`WordPress ${pair.name} (${pair.core})`);

  if (process.env.GITHUB_OUTPUT) {
    // One line each: a line break in a reason would end the output early.
    const fallback = result.fallback ? `${result.fallback.reason} The copy was read on ${result.fallback.read}.`.replace(/\s+/g, ' ') : '';
    appendFileSync(process.env.GITHUB_OUTPUT, `matrix=${JSON.stringify(result.matrix)}\nphp=${JSON.stringify(result.php)}\nfallback=${fallback}\n`);
  }
}

// Only when this file is the script that was run, and not when a test imports it.
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    // --copy=<path> puts the copy somewhere else, so that a test can run the command without touching the tracked file.
    const given = process.argv.find((arg) => arg.startsWith('--copy='));
    const path = given ? given.slice('--copy='.length) : COPY;
    if (path === '') throw new Error('--copy= needs a path.');
    await (process.argv.includes('--refresh') ? refresh(path) : run(path));
  } catch (error) {
    console.error(error.message);
    process.exit(1);
  }
}

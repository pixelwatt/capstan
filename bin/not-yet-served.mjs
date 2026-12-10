// Shared by contract-tests.mjs and check-not-yet-served.mjs: the list of contract test files the
// WordPress site cannot pass yet, and the rules that keep it honest. Nothing here reads a file or
// runs a command, so each rule can be tested with plain values.

/** Where the list is, relative to the repository's root. */
export const LIST = 'tests/contract/not-yet-served.txt';

/** The paths on the list. A line is one path relative to contract/, and text after a # is a note. */
export function parseList(text) {
  return text
    .split('\n')
    .map((line) => line.replace(/#.*$/, '').trim())
    .filter((line) => line !== '');
}

/**
 * What is wrong with the list itself, before any test runs.
 *
 * @param {string[]} listed The paths on the list.
 * @param {string[]} files  Every contract test file, relative to contract/.
 * @returns {string[]} One message for each problem.
 */
export function listProblems(listed, files) {
  const problems = [];
  const seen = new Set();
  for (const path of listed) {
    if (seen.has(path)) problems.push(`${path} is on the list twice.`);
    seen.add(path);
    if (!files.includes(path)) problems.push(`${path} is on the list and is not a contract test file.`);
  }
  return problems;
}

/**
 * Holds a run of the contract tests to the list.
 *
 * @param {object} run
 * @param {string[]} run.listed  The paths on the list.
 * @param {string[]} run.files   Every contract test file, relative to contract/.
 * @param {Map<string, {passed: number, failed: number, broken: boolean}>} run.results
 *        For each file that ran: how many tests passed and failed, and whether the file itself
 *        could not be run. A skipped test is in neither count.
 * @returns {string[]} One message for each problem. An empty list means the build may pass.
 */
export function judge({ listed, files, results }) {
  const problems = listProblems(listed, files);
  const onList = new Set(listed);

  for (const path of files) {
    const result = results.get(path) ?? { passed: 0, failed: 0, broken: false };
    const failed = result.broken || result.failed > 0;

    if (onList.has(path)) {
      // A listed file that fails, or runs nothing, is what the list says it is.
      if (!failed && result.passed > 0) {
        problems.push(`${path} passes. Take it off ${LIST} in this pull request.`);
      }
      continue;
    }
    if (failed) {
      problems.push(`${path} failed.`);
    } else if (result.passed === 0) {
      // Green with nothing run is not a pass: a test that skips itself for want of a record would hide here.
      problems.push(`${path} ran no test.`);
    }
  }

  return problems;
}

/**
 * The paths that were added to the list, where the list may only shrink.
 *
 * A path may be added only when its file is new to the contract, which a contract sync does.
 *
 * @param {object} change
 * @param {string[]} change.now         The paths on the list now.
 * @param {string[]|null} change.before The paths on the list at the base, or null when the base has no list.
 * @param {string[]} change.filesBefore Every contract test file at the base, relative to contract/.
 * @returns {string[]} The paths that should not have been added.
 */
export function grown({ now, before, filesBefore }) {
  // The pull request that introduces the list has nothing to shrink from.
  if (before === null) return [];
  return now.filter((path) => !before.includes(path) && filesBefore.includes(path));
}

// Shared by reset-site.mjs and contract-tests.mjs: runs wp-env, the local WordPress, from the repository's root.
import { spawnSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

/**
 * Runs one wp-env command and stops the script when it fails.
 *
 * With `capture`, what the command wrote to standard output is returned and not shown. wp-env writes
 * its own progress lines elsewhere, so that is the command's output alone. Use it for anything that
 * must stay out of a log, such as a caller's session.
 */
export function wpEnv(args, { capture = false } = {}) {
  const result = spawnSync('npx', ['wp-env', ...args], {
    cwd: root,
    encoding: 'utf8',
    stdio: capture ? ['ignore', 'pipe', 'inherit'] : 'inherit',
  });
  if (result.error) throw result.error;
  if (result.status !== 0) throw new Error(`wp-env ${args.join(' ')} ended with status ${result.status}`);
  return capture ? result.stdout : '';
}

/** Runs a WP-CLI command inside the site and returns what it printed. */
export function wp(args) {
  return wpEnv(['run', 'cli', 'wp', ...args], { capture: true }).trim();
}

/** Reads the one JSON document a test addon command prints. */
export function wpJson(args) {
  const out = wp(args);
  try {
    return JSON.parse(out);
  } catch {
    throw new Error(`wp ${args.join(' ')} did not print JSON`);
  }
}

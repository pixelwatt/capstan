// Plays WordPress.org, and the clock, for a test that runs bin/ci-matrix.mjs as a command:
// node --import this file, or NODE_OPTIONS=--import=<this file> for npm run.
//
// Every request is written to STAND_IN_LOG as "fetch <url>", and every wait the script asks for as
// "wait <ms>". A wait is not waited: the timer fires at once, so a test of three tries takes no time.
// The version check answers with STAND_IN_VERSION_CHECK, or 503 when that is empty. The handbook
// page answers with the file STAND_IN_HANDBOOK, or 503 when that is empty. Any other address is
// refused, so a test never reaches the network.
import { appendFileSync, readFileSync } from 'node:fs';

const env = process.env;
const log = (line) => appendFileSync(env.STAND_IN_LOG, `${line}\n`);
const unavailable = () => new Response('Service Unavailable', { status: 503 });

globalThis.fetch = async (input) => {
  const url = String(input instanceof Request ? input.url : input);
  log(`fetch ${url}`);
  if (url === env.STAND_IN_VERSION_CHECK_URL) {
    if (!env.STAND_IN_VERSION_CHECK) return unavailable();
    return new Response(env.STAND_IN_VERSION_CHECK, { status: 200, headers: { 'content-type': 'application/json' } });
  }
  if (url === env.STAND_IN_HANDBOOK_URL) {
    if (!env.STAND_IN_HANDBOOK) return unavailable();
    return new Response(readFileSync(env.STAND_IN_HANDBOOK, 'utf8'), { status: 200, headers: { 'content-type': 'text/html' } });
  }
  throw new TypeError(`The test's stand-in for fetch does not serve ${url}`);
};

const realSetTimeout = globalThis.setTimeout;
globalThis.setTimeout = (callback, ms = 0, ...args) => {
  log(`wait ${ms}`);
  return realSetTimeout(callback, 0, ...args);
};

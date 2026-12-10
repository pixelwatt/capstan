// Plays WordPress.org for a test that runs bin/ci-matrix.mjs as a script: node --import this file.
// Every request is written to STAND_IN_LOG. The version check answers with STAND_IN_VERSION_CHECK.
// The handbook page answers with the file STAND_IN_HANDBOOK, or 503 when that is empty. Anything
// else is refused, so a test never reaches the network.
import { appendFileSync, readFileSync } from 'node:fs';

const env = process.env;

globalThis.fetch = async (input) => {
  const url = String(input instanceof Request ? input.url : input);
  appendFileSync(env.STAND_IN_LOG, `${url}\n`);
  if (url === env.STAND_IN_VERSION_CHECK_URL) {
    return new Response(env.STAND_IN_VERSION_CHECK, { status: 200, headers: { 'content-type': 'application/json' } });
  }
  if (url === env.STAND_IN_HANDBOOK_URL) {
    if (!env.STAND_IN_HANDBOOK) return new Response('Service Unavailable', { status: 503 });
    return new Response(readFileSync(env.STAND_IN_HANDBOOK, 'utf8'), { status: 200, headers: { 'content-type': 'text/html' } });
  }
  throw new TypeError(`The test's stand-in for fetch does not serve ${url}`);
};

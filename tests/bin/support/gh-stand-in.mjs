#!/usr/bin/env node
// Plays the GitHub CLI for a test of the workflow's issue step. The repository's issues are the JSON
// file STAND_IN_ISSUES: [{ "title", "state": "open"|"closed", "indexed": bool }], newest first, as
// gh lists them. Each call is appended to STAND_IN_CALLS as a JSON array of its arguments.
//
// It models what gh does with the arguments the step may give, and refuses any other, with status
// 98, so that a change to how the step calls gh shows in a test and is not answered as if it were
// the old call:
//   issue list --repo R [--state open|closed|all] [--limit N] [--search "Q in:title"] --json title --jq '.[].title'
//     The state is open unless given, and the limit is 30 unless given, as in gh. A search answers
//     from GitHub's search index, which lags behind a new issue: an issue with "indexed": false is
//     not found by a search, and is found by a list.
//   issue create --repo R --title T --body B
//     Adds an open issue, not yet indexed, and ends with STAND_IN_CREATE_STATUS (0 unless given).
// When STAND_IN_LIST_STATUS is set, issue list ends with it and lists nothing, as a token that cannot
// read issues does.
import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';

const [command, sub, ...rest] = process.argv.slice(2);
appendFileSync(process.env.STAND_IN_CALLS, `${JSON.stringify([command, sub, ...rest])}\n`);

function refuse(why) {
  console.error(`gh stand-in: ${why}`);
  process.exit(98);
}

function options(args, known) {
  const given = {};
  for (let i = 0; i < args.length; i += 2) {
    if (!known.includes(args[i])) refuse(`it does not model ${args[i]} for gh ${command} ${sub}`);
    if (args[i + 1] === undefined) refuse(`${args[i]} has no value`);
    if (args[i] in given) refuse(`${args[i]} is given twice`);
    given[args[i]] = args[i + 1];
  }
  if (given['--repo'] !== process.env.GITHUB_REPOSITORY) refuse(`--repo is ${given['--repo']}, not this repository`);
  return given;
}

const issues = JSON.parse(readFileSync(process.env.STAND_IN_ISSUES, 'utf8'));

if (command === 'issue' && sub === 'list') {
  const given = options(rest, ['--repo', '--state', '--limit', '--search', '--json', '--jq']);
  if (given['--json'] !== 'title' || given['--jq'] !== '.[].title') refuse('it models only --json title --jq .[].title');
  if (process.env.STAND_IN_LIST_STATUS) {
    console.error('HTTP 403: Resource not accessible by integration');
    process.exit(Number(process.env.STAND_IN_LIST_STATUS));
  }
  const state = given['--state'] ?? 'open';
  if (!['open', 'closed', 'all'].includes(state)) refuse(`--state ${state}`);
  const limit = given['--limit'] === undefined ? 30 : Number(given['--limit']);
  if (!Number.isInteger(limit) || limit < 1) refuse(`--limit ${given['--limit']}`);
  let found = issues.filter((issue) => state === 'all' || issue.state === state);
  if (given['--search'] !== undefined) {
    const search = given['--search'].match(/^(.*) in:title$/);
    if (!search) refuse(`it models only a search of the form "<words> in:title", not ${given['--search']}`);
    found = found.filter((issue) => issue.indexed && issue.title.toLowerCase().includes(search[1].toLowerCase()));
  }
  for (const issue of found.slice(0, limit)) console.log(issue.title);
  process.exit(0);
}

if (command === 'issue' && sub === 'create') {
  const given = options(rest, ['--repo', '--title', '--body']);
  if (!given['--title'] || given['--body'] === undefined) refuse('an issue needs a title and a body');
  const status = Number(process.env.STAND_IN_CREATE_STATUS ?? 0);
  if (status === 0) {
    issues.unshift({ title: given['--title'], state: 'open', indexed: false });
    writeFileSync(process.env.STAND_IN_ISSUES, JSON.stringify(issues));
  } else {
    console.error('HTTP 403: Resource not accessible by integration');
  }
  process.exit(status);
}

refuse(`it does not model gh ${command} ${sub}`);

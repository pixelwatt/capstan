#!/usr/bin/env node
// Holds the PHP to the pinned contract. It fails when:
//
//   1. a file under contract/ differs from contract/MANIFEST.sha256, so the pin was edited by hand;
//   2. a route of the contract has no service method, or has more than one;
//   3. a service method names a route the contract does not have, or names none;
//   4. a method's "Capability:" differs from the route's x-capability, or names a capability the registry lacks;
//   5. a service interface cannot be reached from its plugin's entry point.
//
// Record classes are held to the schemas by "node bin/generate-records.mjs --check".
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from 'yaml';
import { manifest } from './contract-files.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const contract = join(root, 'contract');
const problems = [];
const fail = (message) => problems.push(message);

// Where each namespace's interfaces live, and the interface that hands them out.
const PLUGINS = [
  { spec: 'capstan-v1.yaml', services: 'plugins/capstan/src/Contracts/Services', entry: 'plugins/capstan/src/Contracts/Capstan.php' },
  { spec: 'helm-v1.yaml', services: 'plugins/helm/src/Contracts/Services', entry: 'plugins/helm/src/Contracts/Helm.php' },
  { spec: 'capstan-events-v1.yaml', services: 'plugins/capstan-events/src/Contracts/Services', entry: 'plugins/capstan-events/src/Contracts/CapstanEvents.php' },
];
const VERBS = ['get', 'post', 'put', 'patch', 'delete'];

// 1. The pin is what sync-contract.mjs wrote.
const manifestFile = join(contract, 'MANIFEST.sha256');
if (!existsSync(manifestFile)) {
  fail('contract/MANIFEST.sha256 is missing. Run "node bin/sync-contract.mjs <checkout>".');
} else {
  const pinned = new Map(readFileSync(manifestFile, 'utf8').trim().split('\n').map((line) => [line.slice(66), line.slice(0, 64)]));
  const actual = new Map(manifest(contract).trim().split('\n').map((line) => [line.slice(66), line.slice(0, 64)]));
  for (const [path, hash] of actual) {
    if (!pinned.has(path)) fail(`contract/${path} is not in the manifest. Files under contract/ change only through sync-contract.mjs.`);
    else if (pinned.get(path) !== hash) fail(`contract/${path} differs from the manifest. Files under contract/ change only through sync-contract.mjs.`);
  }
  for (const path of pinned.keys()) {
    if (!actual.has(path)) fail(`contract/${path} is in the manifest but missing.`);
  }
}

const capabilities = new Set(JSON.parse(readFileSync(join(contract, 'registry/capabilities.json'), 'utf8')).capabilities.map((c) => c.name));
let routeCount = 0;
let methodCount = 0;

for (const plugin of PLUGINS) {
  // The routes of this namespace, as "capstan/v1 GET /orgs/{id}".
  const spec = parse(readFileSync(join(contract, 'openapi', plugin.spec), 'utf8'));
  const namespace = spec.servers[0].url.replace('{base}/', '');
  const routes = new Map();
  for (const [path, item] of Object.entries(spec.paths)) {
    for (const verb of VERBS) {
      if (item[verb]) routes.set(`${namespace} ${verb.toUpperCase()} ${path}`, item[verb]);
    }
  }
  routeCount += routes.size;

  // The methods of this namespace's interfaces, each with the docblock above it.
  const claimed = new Map();
  const interfaces = readdirSync(join(root, plugin.services)).filter((name) => name.endsWith('.php')).sort();
  for (const file of interfaces) {
    const where = `${plugin.services}/${file}`;
    const source = readFileSync(join(root, where), 'utf8');
    for (const match of source.matchAll(/\/\*\*((?:(?!\*\/)[\s\S])*)\*\/\s*public function (\w+)\(/g)) {
      const [, doc, method] = match;
      methodCount += 1;
      const lines = [...doc.matchAll(/^\s*\* Route: (.+?)\s*$/gm)].map((m) => m[1]);
      if (lines.length !== 1) {
        fail(`${where}: ${method}() must have exactly one "Route:" line. It has ${lines.length}.`);
        continue;
      }
      const route = lines[0];
      const operation = routes.get(route);
      if (!operation) {
        fail(`${where}: ${method}() names "${route}", which the contract does not have.`);
        continue;
      }
      if (claimed.has(route)) fail(`"${route}" is claimed by both ${claimed.get(route)} and ${where}: ${method}().`);
      claimed.set(route, `${where}: ${method}()`);

      const named = doc.match(/Capability: ([a-z_.]+?)\.?\s*$/m)?.[1] ?? null;
      const needed = operation['x-capability'] ?? null;
      if (named !== needed) fail(`${where}: ${method}() says capability ${named ?? 'none'}, but "${route}" needs ${needed ?? 'none'}.`);
      if (named && !capabilities.has(named)) fail(`${where}: ${method}() names ${named}, which is not in registry/capabilities.json.`);
    }
  }
  for (const route of routes.keys()) {
    if (!claimed.has(route)) fail(`"${route}" has no service method.`);
  }

  // Every interface is handed out by the plugin's entry point.
  const entry = readFileSync(join(root, plugin.entry), 'utf8');
  for (const file of interfaces) {
    const name = file.replace(/\.php$/, '');
    if (!new RegExp(`\\): Services\\\\${name};`).test(entry)) fail(`${plugin.entry} has no method that returns Services\\${name}.`);
  }
}

if (problems.length) {
  console.error(problems.map((problem) => `  - ${problem}`).join('\n'));
  console.error(`\n${problems.length} problem${problems.length === 1 ? '' : 's'}. The contract is the authority: change the PHP, not contract/.`);
  process.exit(1);
}
const version = existsSync(join(contract, 'VERSION')) ? readFileSync(join(contract, 'VERSION'), 'utf8').trim() : 'unknown';
console.log(`Contract ${version}: ${routeCount} routes, ${methodCount} service methods, one each. contract/ matches its manifest.`);

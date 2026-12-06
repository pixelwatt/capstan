// Checks that the contract's files agree with each other. Run with: npm run check
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative, resolve, dirname } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import Ajv2020 from 'ajv/dist/2020.js';
import addFormats from 'ajv-formats';
import YAML from 'yaml';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const problems = [];
const fail = (msg) => problems.push(msg);

const walk = (dir) =>
  readdirSync(dir).flatMap((name) => {
    const full = join(dir, name);
    return statSync(full).isDirectory() ? walk(full) : [full];
  });
const readJson = (file) => JSON.parse(readFileSync(file, 'utf8'));

// 1. Every schema is valid JSON Schema 2020-12, and every $ref in it resolves.
const ajv = new Ajv2020({ strict: true, allErrors: true });
addFormats(ajv);
ajv.addKeyword('x-audience');
const schemaFiles = walk(join(root, 'schemas')).filter((f) => f.endsWith('.json'));
for (const file of schemaFiles) {
  ajv.addSchema({ ...readJson(file), $id: pathToFileURL(file).href });
}
for (const file of schemaFiles) {
  try {
    ajv.getSchema(pathToFileURL(file).href);
  } catch (err) {
    fail(`${relative(root, file)}: ${err.message}`);
  }
}

// 2. The OpenAPI files: unique operation ids, a "who" on every route, and schema files that exist.
const NAMESPACES = { 'capstan-v1': 'capstan/v1', 'helm-v1': 'helm/v1', 'capstan-events-v1': 'capstan-events/v1' };
const AUDIENCES = ['public', 'signed_in', 'signed_link', 'member', 'author', 'capability', 'slot', 'admin'];
const routes = new Map(); // "capstan/v1 GET /orgs/{id}" -> operation
const schemaSet = new Set(schemaFiles.map((f) => relative(root, f)));
const refsIn = (node, found = []) => {
  if (Array.isArray(node)) node.forEach((n) => refsIn(n, found));
  else if (node && typeof node === 'object') {
    for (const [key, value] of Object.entries(node)) {
      if (key === '$ref' && typeof value === 'string') found.push(value);
      else refsIn(value, found);
    }
  }
  return found;
};
for (const [fileName, namespace] of Object.entries(NAMESPACES)) {
  const file = join(root, 'openapi', `${fileName}.yaml`);
  const doc = YAML.parse(readFileSync(file, 'utf8'));
  const ids = new Set();
  for (const [path, methods] of Object.entries(doc.paths)) {
    for (const [method, operation] of Object.entries(methods)) {
      const label = `${namespace} ${method.toUpperCase()} ${path}`;
      routes.set(label, operation);
      if (ids.has(operation.operationId)) fail(`${label}: operationId ${operation.operationId} is used twice`);
      ids.add(operation.operationId);
      if (!operation['x-who']) fail(`${label}: no x-who`);
      if (!AUDIENCES.includes(operation['x-audience'])) fail(`${label}: unknown x-audience ${operation['x-audience']}`);
      if (operation['x-audience'] === 'capability' && !operation['x-capability']) fail(`${label}: no x-capability`);
      const isPublic = ['public', 'signed_link'].includes(operation['x-audience']);
      if (isPublic !== Array.isArray(operation.security)) fail(`${label}: security does not match its audience`);
    }
  }
  for (const ref of refsIn(doc)) {
    if (!ref.startsWith('../schemas/')) continue;
    const target = relative(root, resolve(dirname(file), ref.split('#')[0]));
    if (!schemaSet.has(target)) fail(`${fileName}.yaml: ${ref} does not exist`);
  }
}

// 3. The registry agrees with the routes, the schemas and itself.
const { capabilities } = readJson(join(root, 'registry/capabilities.json'));
const { roles } = readJson(join(root, 'registry/roles.json'));
const { request_types: requestTypes } = readJson(join(root, 'registry/request-types.json'));
const { events } = readJson(join(root, 'registry/events.json'));
const capNames = new Set(capabilities.map((c) => c.name));
const roleKeys = new Set(roles.map((r) => r.key));
const typeKeys = new Set(requestTypes.map((t) => t.key));

for (const cap of capabilities) {
  if (!/^[a-z]+\.[a-z_]+\.[a-z_]+$/.test(cap.name)) fail(`capability ${cap.name}: not plugin.record.action`);
  for (const route of cap.routes) {
    if (routes.get(route)?.['x-capability'] !== cap.name) fail(`capability ${cap.name}: ${route} does not name it`);
  }
  for (const role of cap.roles) if (!roleKeys.has(role)) fail(`capability ${cap.name}: unknown role ${role}`);
  for (const type of cap.request_types) if (!typeKeys.has(type)) fail(`capability ${cap.name}: unknown request type ${type}`);
}
for (const [label, operation] of routes) {
  const cap = operation['x-capability'];
  if (!cap) continue;
  if (!capNames.has(cap)) fail(`${label}: unknown capability ${cap}`);
  else if (!capabilities.find((c) => c.name === cap).routes.includes(label)) fail(`${label}: missing from ${cap} in the registry`);
}
for (const role of roles) {
  for (const cap of role.capabilities) if (!capNames.has(cap)) fail(`role ${role.key}: unknown capability ${cap}`);
}
for (const type of requestTypes) {
  if (!schemaSet.has(type.payload)) fail(`request type ${type.key}: ${type.payload} does not exist`);
  if (type.raised_by && !routes.has(type.raised_by)) fail(`request type ${type.key}: ${type.raised_by} is not a route`);
  if (type.requires.includes('.') && !capNames.has(type.requires)) fail(`request type ${type.key}: unknown capability ${type.requires}`);
}
const eventNames = new Set();
for (const event of events) {
  if (eventNames.has(event.name)) fail(`event ${event.name}: listed twice`);
  eventNames.add(event.name);
  const core = /^[a-z]+\.[a-z_]+$/.test(event.name);
  const addon = /^(helm|events)\.[a-z]+\.[a-z_]+$/.test(event.name);
  if (event.plugin === 'capstan' ? !core : !addon) fail(`event ${event.name}: name does not fit its plugin`);
}

// 4. Rule 12: a field that holds HTML ends in _html, and nothing else does.
for (const file of schemaFiles) {
  const visit = (schema) => {
    for (const [name, prop] of Object.entries(schema?.properties ?? {})) {
      const isHtml = prop.contentMediaType === 'text/html';
      if (isHtml !== name.endsWith('_html')) fail(`${relative(root, file)}: ${name} breaks the _html naming rule`);
    }
    Object.values(schema?.$defs ?? {}).forEach(visit);
  };
  visit(readJson(file));
}

if (problems.length) {
  console.error(problems.map((p) => `✗ ${p}`).join('\n'));
  console.error(`\n${problems.length} problem(s).`);
  process.exit(1);
}
console.log(
  `✓ ${schemaFiles.length} schemas, ${routes.size} routes, ${capabilities.length} capabilities, ` +
    `${roles.length} roles, ${requestTypes.length} request types and ${events.length} events agree.`,
);

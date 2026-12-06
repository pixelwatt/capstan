import { readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { Ajv2020 } from 'ajv/dist/2020.js';
import type { ErrorObject } from 'ajv';
import addFormatsModule from 'ajv-formats';

const addFormats = addFormatsModule as unknown as (ajv: Ajv2020) => void;

const schemasDir = resolve(dirname(fileURLToPath(import.meta.url)), '../../schemas');

interface SchemaNode {
  properties?: Record<string, SchemaNode & { 'x-audience'?: string }>;
  allOf?: { $ref?: string }[];
  [key: string]: unknown;
}

const walk = (dir: string): string[] =>
  readdirSync(dir).flatMap((name) => {
    const full = join(dir, name);
    return statSync(full).isDirectory() ? walk(full) : [full];
  });

const ajv = new Ajv2020({ strict: true, allErrors: true });
addFormats(ajv);
ajv.addKeyword('x-audience');
for (const file of walk(schemasDir).filter((f) => f.endsWith('.json'))) {
  const schema = JSON.parse(readFileSync(file, 'utf8')) as Record<string, unknown>;
  ajv.addSchema({ ...schema, $id: pathToFileURL(file).href });
}

const load = (name: string): SchemaNode => JSON.parse(readFileSync(join(schemasDir, `${name}.json`), 'utf8')) as SchemaNode;

/** The problems `data` has against a schema, named like `capstan/organization`. Empty when it fits. */
export function problems(name: string, data: unknown): string[] {
  const validate = ajv.getSchema(pathToFileURL(join(schemasDir, `${name}.json`)).href);
  if (!validate) throw new Error(`No schema named ${name}`);
  if (validate(data)) return [];
  return (validate.errors ?? []).map((e: ErrorObject) => `${e.instancePath || '(record)'} ${e.message ?? ''}`.trim());
}

/** The fields of a record that an anonymous caller must never be sent (rule 14). */
export function privateFields(name: string): string[] {
  const schema = load(name);
  const own = Object.entries(schema.properties ?? {});
  const inherited = (schema.allOf ?? [])
    .filter((part) => part.$ref?.endsWith('common/record.json'))
    .flatMap(() => Object.entries(load('common/record').properties ?? {}));
  return [...own, ...inherited]
    .filter(([, prop]) => !['public', 'public_when_shown', undefined].includes(prop['x-audience']))
    .map(([field]) => field);
}

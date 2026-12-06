#!/usr/bin/env node
// Writes one PHP record class for each schema in contract/schemas.
//
//   node bin/generate-records.mjs          write the classes
//   node bin/generate-records.mjs --check  fail if the classes on disk differ
//
// The classes are generated, so never edit them by hand. Change the contract, then run this.
import { existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { basename, dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const schemasDir = join(root, 'contract/schemas');
const check = process.argv.includes('--check');

const CORE = { dir: 'plugins/capstan/src/Contracts/Records', ns: 'Capstan\\Contracts\\Records', pkg: 'Capstan' };
const TARGETS = {
  common: CORE,
  capstan: CORE,
  helm: { dir: 'plugins/helm/src/Contracts/Records', ns: 'Helm\\Contracts\\Records', pkg: 'Helm' },
  events: { dir: 'plugins/capstan-events/src/Contracts/Records', ns: 'Capstan\\Events\\Contracts\\Records', pkg: 'Capstan\\Events' },
};
// record.json is folded into every record, and errors are PHP exceptions.
const SKIP = new Set(['common/record', 'common/error']);

const studly = (name) => name.split(/[-_.]/).map((part) => part[0].toUpperCase() + part.slice(1)).join('');
const load = (key) => JSON.parse(readFileSync(join(schemasDir, `${key}.json`), 'utf8'));
const tidy = (text) => String(text).replace(/\s+/g, ' ').replace(/\*\//g, '* /').trim();

/** Works out the PHP type of one property. `here` is the schema's key, such as capstan/organization. */
function typeOf(schema, here, defs) {
  const target = TARGETS[here.split('/')[0]];
  const plain = (php, doc = php) => ({ php, doc, nullable: false, hydrate: (e) => e, dehydrate: (e) => e, plain: true });

  if (schema.$ref?.startsWith('#/$defs/')) {
    return plain('array', shapeOf(defs[schema.$ref.slice(8)], here, defs));
  }
  if (schema.$ref) {
    const key = relative(schemasDir, resolve(schemasDir, dirname(here), schema.$ref)).replace(/\.json$/, '');
    const other = TARGETS[key.split('/')[0]];
    const name = (other.ns === target.ns ? '' : `\\${other.ns}\\`) + studly(basename(key));
    return {
      php: name, doc: name, nullable: false, plain: false,
      hydrate: (e) => `${name}::from_array( ${e} )`,
      dehydrate: (e) => `${e}->to_array()`,
    };
  }
  if (schema.anyOf) {
    const rest = schema.anyOf.filter((s) => s.type !== 'null');
    const nullable = rest.length !== schema.anyOf.length;
    const types = rest.map((s) => typeOf(s, here, defs));
    if (types.length === 1) return { ...types[0], nullable };
    // An upload field: the record when read, the id when written.
    const [record] = types.filter((t) => !t.plain);
    return {
      php: types.map((t) => t.php).join('|'), doc: types.map((t) => t.doc).join('|'), nullable, plain: false,
      hydrate: (e) => `( is_array( ${e} ) ? ${record.hydrate(e)} : ${e} )`,
      dehydrate: (e) => `( ${e} instanceof ${record.php} ? ${record.dehydrate(e)} : ${e} )`,
    };
  }
  if (schema.enum && !schema.type) {
    const values = schema.enum.filter((v) => v !== null);
    return { ...plain('int', values.join('|')), nullable: values.length !== schema.enum.length };
  }
  const types = [].concat(schema.type ?? []);
  const nullable = types.includes('null');
  const type = types.find((t) => t !== 'null');
  if (type === 'array') {
    const item = typeOf(schema.items ?? {}, here, defs);
    const itemDoc = item.nullable ? `${item.doc}|null` : item.doc;
    const listDoc = /^[\\\w]+$/.test(itemDoc) ? `${itemDoc}[]` : `list<${itemDoc}>`;
    if (item.plain) return { ...plain('array', listDoc), nullable };
    return {
      php: 'array', doc: listDoc, nullable, plain: false,
      hydrate: (e) => `array_map( static fn ( array $item ): ${item.php} => ${item.hydrate('$item')}, ${e} )`,
      dehydrate: (e) => `array_map( static fn ( ${item.php} $item ): array => ${item.dehydrate('$item')}, ${e} )`,
    };
  }
  if (type === 'object') {
    const doc = schema.additionalProperties?.type === 'boolean' ? 'array<string, bool>' : 'array<string, mixed>';
    return { ...plain('array', doc), nullable };
  }
  if (type === 'string') {
    const values = (schema.enum ?? []).filter((v) => v !== null);
    return { ...plain('string', values.length ? values.map((v) => `'${v}'`).join('|') : 'string'), nullable };
  }
  if (type === 'integer') return { ...plain('int'), nullable };
  if (type === 'number') return { ...plain('float'), nullable };
  if (type === 'boolean') return { ...plain('bool'), nullable };
  return { ...plain('mixed'), nullable: false };
}

/** A PHPStan array shape for one of a schema's $defs. */
function shapeOf(def, here, defs) {
  const required = new Set(def.required ?? []);
  const parts = Object.entries(def.properties ?? {}).map(([name, prop]) => {
    const t = typeOf(prop, here, defs);
    return `${name}${required.has(name) ? '' : '?'}: ${t.doc}${t.nullable ? '|null' : ''}`;
  });
  return `array{${parts.join(', ')}}`;
}

function render(key) {
  const schema = load(key);
  const target = TARGETS[key.split('/')[0]];
  const className = studly(basename(key));
  const defs = schema.$defs ?? {};
  const fields = [];
  const add = (name, prop, isRequired) => {
    const t = typeOf(prop, key, defs);
    const required = isRequired && !t.nullable && t.php !== 'mixed';
    fields.push({ name, t, required, always: isRequired, description: tidy(prop.description ?? `The ${name.replace(/_/g, ' ')}.`) });
  };
  if ((schema.allOf ?? []).some((part) => part.$ref?.endsWith('common/record.json'))) {
    const base = load('common/record');
    for (const [name, prop] of Object.entries(base.properties)) add(name, prop, base.required.includes(name));
  }
  for (const [name, prop] of Object.entries(schema.properties ?? {})) add(name, prop, (schema.required ?? []).includes(name));
  // Required parameters first: PHP wants optional ones last.
  const ordered = [...fields.filter((f) => f.required), ...fields.filter((f) => !f.required)];

  const phpType = (f) => {
    if (f.required || f.t.php === 'mixed') return f.t.php;
    return f.t.php.includes('|') ? `${f.t.php}|null` : `?${f.t.php}`;
  };
  const docType = (f) => (f.required || f.t.php === 'mixed' ? f.t.doc : `${f.t.doc}|null`);
  const period = (text) => (/[.!?]$/.test(text) ? text : `${text}.`);

  const typeWidth = Math.max(...ordered.map((f) => docType(f).length));
  const nameWidth = Math.max(...ordered.map((f) => f.name.length));
  const params = ordered.map(
    (f) => `\t * @param ${docType(f).padEnd(typeWidth)} $${f.name.padEnd(nameWidth)} ${period(f.description)}`,
  );
  const promoted = ordered.map((f) => `\t\tpublic readonly ${phpType(f)} $${f.name}${f.required ? '' : ' = null'},`);
  const hydrate = ordered.map((f) => {
    const source = `$data['${f.name}']`;
    if (f.required) return `\t\t\t${f.name}: ${f.t.hydrate(source)},`;
    if (f.t.plain) return `\t\t\t${f.name}: ${source} ?? null,`;
    return `\t\t\t${f.name}: isset( ${source} ) ? ${f.t.hydrate(source)} : null,`;
  });
  const out = (f) => {
    const value = `$this->${f.name}`;
    if (f.t.plain) return value;
    return f.required ? f.t.dehydrate(value) : `( null === ${value} ? null : ${f.t.dehydrate(value)} )`;
  };
  const literal = (list) => {
    const width = Math.max(...list.map((f) => f.name.length + 2));
    return list.map((f) => `\t\t\t${`'${f.name}'`.padEnd(width)} => ${out(f)},`).join('\n');
  };
  const always = fields.filter((f) => f.always);
  const optional = fields.filter((f) => !f.always);
  const body = [];
  if (optional.length) {
    body.push(`\t\t$data     = array(\n${literal(always)}\n\t\t);`);
    body.push(`\t\t$optional = array(\n${literal(optional)}\n\t\t);`);
    body.push('\t\tforeach ( $optional as $key => $value ) {\n\t\t\tif ( null !== $value ) {\n\t\t\t\t$data[ $key ] = $value;\n\t\t\t}\n\t\t}');
    body.push('\t\treturn $data;');
  } else {
    body.push(`\t\treturn array(\n${literal(always)}\n\t\t);`);
  }

  return `<?php
/**
 * Generated by bin/generate-records.mjs from contract/schemas/${key}.json. Do not edit.
 *
 * @package ${target.pkg}
 */

declare( strict_types=1 );

namespace ${target.ns};

/**
 * ${period(tidy(schema.title))}
 *
 * ${period(tidy(schema.description))}
 */
final class ${className} {

	/**
	 * Constructor.
	 *
${params.join('\n')}
	 */
	public function __construct(
${promoted.join('\n')}
	) {
	}

	/**
	 * Builds the record from decoded JSON.
	 *
	 * @param array<string, mixed> $data Decoded JSON.
	 */
	public static function from_array( array $data ): self {
		return new self(
${hydrate.join('\n')}
		);
	}

	/**
	 * Returns the record as an array, ready to encode as JSON.
	 *
	 * A field that is null and optional is left out, which is how a private field is withheld.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
${body.join('\n')}
	}
}
`;
}

const stale = [];
let count = 0;
for (const group of readdirSync(schemasDir)) {
  const target = TARGETS[group];
  if (!target) continue; // requests/ holds payloads, which stay arrays.
  for (const file of readdirSync(join(schemasDir, group)).filter((f) => f.endsWith('.json'))) {
    const key = `${group}/${basename(file, '.json')}`;
    if (SKIP.has(key)) continue;
    const path = join(root, target.dir, `${studly(basename(file, '.json'))}.php`);
    const php = render(key);
    count += 1;
    if (check) {
      if (!existsSync(path) || readFileSync(path, 'utf8') !== php) stale.push(relative(root, path));
      continue;
    }
    mkdirSync(dirname(path), { recursive: true });
    writeFileSync(path, php);
  }
}

if (stale.length) {
  console.error(`✗ ${stale.length} record class(es) differ from the contract. Run: node bin/generate-records.mjs`);
  for (const path of stale) console.error(`  ${path}`);
  process.exit(1);
}
console.log(`✓ ${count} record classes ${check ? 'match the contract' : 'written'}.`);

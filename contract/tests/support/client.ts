import { discoveryUrl } from './env.js';

export interface Discovery {
  mode: 'local' | 'remote';
  base_url: string;
  contract_version: string;
  auth: Record<string, string>;
  addons: { name: string; namespace: string; version: string; api_version: string }[];
}

export interface Reply<T> {
  status: number;
  headers: Headers;
  body: T;
}

export interface CallOptions {
  method?: string;
  /** Sent as JSON. */
  json?: unknown;
  /** A bearer token, for a signed-in caller. Leave out to call as nobody. */
  token?: string;
  headers?: Record<string, string>;
  query?: Record<string, string | number | boolean | undefined>;
}

let discovery: Promise<Discovery> | undefined;

/** Rule 1: every client starts at discovery and builds addresses from the base it returns. */
export function discover(): Promise<Discovery> {
  if (!discoveryUrl) throw new Error('CAPSTAN_DISCOVERY_URL is not set');
  discovery ??= fetch(discoveryUrl).then(async (res) => {
    if (!res.ok) throw new Error(`Discovery answered ${res.status}`);
    return (await res.json()) as Discovery;
  });
  return discovery;
}

/** Calls one route. `namespace` is capstan/v1, helm/v1 or capstan-events/v1. */
export async function call<T = unknown>(namespace: string, path: string, options: CallOptions = {}): Promise<Reply<T>> {
  const { base_url: base } = await discover();
  const url = new URL(`${base.replace(/\/$/, '')}/${namespace}${path}`);
  for (const [key, value] of Object.entries(options.query ?? {})) {
    if (value !== undefined) url.searchParams.set(key, String(value));
  }
  const headers: Record<string, string> = { accept: 'application/json', ...options.headers };
  if (options.token) headers.authorization = `Bearer ${options.token}`;
  if (options.json !== undefined) headers['content-type'] = 'application/json';
  const res = await fetch(url, {
    method: options.method ?? 'GET',
    headers,
    body: options.json === undefined ? undefined : JSON.stringify(options.json),
  });
  const text = await res.text();
  return { status: res.status, headers: res.headers, body: (text ? JSON.parse(text) : undefined) as T };
}

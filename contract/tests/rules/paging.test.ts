import { describe, expect, it } from 'vitest';
import { call } from '../support/client.js';
import { discoveryUrl } from '../support/env.js';
import { problems } from '../support/schemas.js';

interface Page {
  items: unknown[];
  next_cursor: string | null;
}

describe.skipIf(!discoveryUrl)('Rule 10: paging', () => {
  it('returns items and next_cursor from a public list', async () => {
    const reply = await call<Page>('capstan/v1', '/documents');
    expect(reply.status).toBe(200);
    expect(Array.isArray(reply.body.items)).toBe(true);
    expect(reply.body).toHaveProperty('next_cursor');
    for (const item of reply.body.items) expect(problems('capstan/document', item)).toEqual([]);
  });

  it('never returns more than the limit asked for', async () => {
    const reply = await call<Page>('capstan/v1', '/documents', { query: { limit: 1 } });
    expect(reply.body.items.length).toBeLessThanOrEqual(1);
  });

  it('never returns more than 100, whatever limit is asked for', async () => {
    // The rule sets the ceiling. Whether a server refuses a higher limit or lowers it is left open.
    const reply = await call<Page>('capstan/v1', '/documents', { query: { limit: 101 } });
    if (reply.status === 200) expect(reply.body.items.length).toBeLessThanOrEqual(100);
    else expect(problems('common/error', reply.body)).toEqual([]);
  });
});

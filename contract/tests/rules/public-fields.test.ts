import { describe, expect, it } from 'vitest';
import { call } from '../support/client.js';
import { discoveryUrl, sampleOrg } from '../support/env.js';
import { privateFields, problems } from '../support/schemas.js';

interface Page {
  items: Record<string, unknown>[];
}

describe.skipIf(!discoveryUrl || !sampleOrg)('Rule 14: an anonymous caller gets public fields only', () => {
  it('returns the org in its shape, with no private field', async () => {
    const reply = await call<Record<string, unknown>>('capstan/v1', `/orgs/${sampleOrg}`);
    expect(reply.status).toBe(200);
    expect(problems('capstan/organization', reply.body)).toEqual([]);
    for (const field of privateFields('capstan/organization')) expect(reply.body).not.toHaveProperty(field);
  });

  it("returns the org's locations in their shape", async () => {
    const reply = await call<Page>('capstan/v1', `/orgs/${sampleOrg}/locations`);
    expect(reply.status).toBe(200);
    for (const location of reply.body.items) expect(problems('capstan/location', location)).toEqual([]);
  });
});

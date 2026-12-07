import { describe, expect, it } from 'vitest';
import { call } from '../support/client.js';
import { discoveryUrl, hiddenOrg } from '../support/env.js';
import { problems } from '../support/schemas.js';

describe.skipIf(!discoveryUrl || !hiddenOrg)('Rule 4: an org that is not active is hidden', () => {
  it('answers 404 in the error shape to nobody signed in', async () => {
    const reply = await call('capstan/v1', `/orgs/${hiddenOrg}`);
    expect(reply.status).toBe(404);
    expect(problems('common/error', reply.body)).toEqual([]);
  });

  it('hides its locations in the same way', async () => {
    const reply = await call('capstan/v1', `/orgs/${hiddenOrg}/locations`);
    expect(reply.status).toBe(404);
    expect(problems('common/error', reply.body)).toEqual([]);
  });
});

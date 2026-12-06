import { describe, expect, it } from 'vitest';
import { call } from '../support/client.js';
import { discoveryUrl } from '../support/env.js';
import { problems } from '../support/schemas.js';

const NOBODY_HAS_THIS_ID = '00000000-0000-4000-8000-000000000000';

describe.skipIf(!discoveryUrl)('Rule 11: errors have one shape', () => {
  it('answers 404 in the error shape for an org that does not exist', async () => {
    const reply = await call('capstan/v1', `/orgs/${NOBODY_HAS_THIS_ID}`);
    expect(reply.status).toBe(404);
    expect(problems('common/error', reply.body)).toEqual([]);
    expect((reply.body as { status: number }).status).toBe(404);
  });

  it('answers 401 in the error shape when sign-in is needed (rule 4)', async () => {
    const reply = await call('capstan/v1', '/me');
    expect(reply.status).toBe(401);
    expect(problems('common/error', reply.body)).toEqual([]);
  });
});

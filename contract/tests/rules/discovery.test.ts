import { describe, expect, it } from 'vitest';
import { discover } from '../support/client.js';
import { discoveryUrl } from '../support/env.js';
import { problems } from '../support/schemas.js';

describe.skipIf(!discoveryUrl)('Rule 1: discovery', () => {
  it('answers in the discovery shape', async () => {
    expect(problems('capstan/discovery', await discover())).toEqual([]);
  });

  it('lists Capstan itself among the addons, with its namespace', async () => {
    const { addons } = await discover();
    expect(addons.map((addon) => addon.namespace)).toContain('capstan/v1');
  });
});

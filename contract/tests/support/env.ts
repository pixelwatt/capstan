/**
 * Where the server under test lives. The suite is skipped when CAPSTAN_DISCOVERY_URL is not set.
 *
 * CAPSTAN_DISCOVERY_URL  The full address of GET /discovery, for example
 *                        https://example.test/wp-json/capstan/v1/discovery
 * CAPSTAN_SAMPLE_ORG     The id of an active org that anyone may read. Optional.
 * CAPSTAN_HIDDEN_ORG     The id of a suspended, archived or deleted org. Optional.
 */
export const discoveryUrl: string | undefined = process.env.CAPSTAN_DISCOVERY_URL || undefined;
export const sampleOrg: string | undefined = process.env.CAPSTAN_SAMPLE_ORG || undefined;
export const hiddenOrg: string | undefined = process.env.CAPSTAN_HIDDEN_ORG || undefined;

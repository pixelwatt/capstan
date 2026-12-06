import { defineConfig } from 'vitest/config';

export default defineConfig({
  test: {
    include: ['tests/**/*.test.ts'],
    testTimeout: 20_000,
    // The suite talks to one server, so files run one at a time.
    fileParallelism: false,
  },
});

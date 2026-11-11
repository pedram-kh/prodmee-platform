import { defineConfig } from 'orval'

// Generates the API client from the committed OpenAPI spec (P0-02, D4; generator ruling P1 = A).
// Run with `npm run api:generate`; never edit src/api/generated/ by hand.
export default defineConfig({
  prodmee: {
    input: {
      target: '../api/openapi/openapi.json',
    },
    output: {
      target: 'src/api/generated/prodmee.ts',
      client: 'fetch',
      mode: 'single',
      baseUrl: '/api/v1',
    },
  },
})

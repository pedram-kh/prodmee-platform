# src/api

The only place that talks to the API (STANDARDS §5.3; ESLint blocks `fetch` elsewhere).

From P0-02 this folder holds the client generated from the OpenAPI spec (`npm run api:generate`); do
not edit generated files by hand. Until then `health.ts` is hand-written (tech debt TD-001).

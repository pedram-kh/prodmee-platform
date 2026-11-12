-- Runs once, when the Postgres volume is first created.
-- The dev database (prodmee) is created by POSTGRES_DB; this adds the test database,
-- so running the test suite never touches local development data (P0-01 plan, T6).
CREATE DATABASE prodmee_test OWNER prodmee;
-- The image smoke test's own database (P1-01, S7), so it never shares prodmee_test with Pest.
-- On a volume created before P1-01, run once:
--   docker compose exec postgres createdb -U prodmee prodmee_smoke
CREATE DATABASE prodmee_smoke OWNER prodmee;

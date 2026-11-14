// The end-to-end environment (P1-03, D10; inventory I5). Non-secret local values only, identical
// to docker-compose.yml and phpunit.xml. The API, the worker and the seed commands do NOT read
// api/.env: PRODMEE_ENVIRONMENT_FILE points Laravel at the Pest suite's empty environment file,
// so every value below is the whole environment, locally exactly as in CI (the first e2e runs
// silently borrowed storage settings from api/.env; found by the CI baseline run). Ports and Redis
// databases are the suite's own, so a dev stack on 8010/5180 is never touched (P11 = A).
import { fileURLToPath } from 'node:url'

export const API_PORT = 8019
export const WEB_PORT = 5189
export const WORKER_PORT = 8029
export const MAILPIT = process.env.PRODMEE_E2E_MAILPIT ?? 'http://127.0.0.1:8030'
export const WEB_URL = `http://127.0.0.1:${WEB_PORT}`
// The S3 stand-in's origin: the browser posts uploads there and loads images from it (P1-04).
export const STORAGE_ORIGIN = 'http://127.0.0.1:9020'
export const API_DIR = fileURLToPath(new URL('../../api', import.meta.url))

export const apiEnv: Record<string, string> = {
  PRODMEE_ENVIRONMENT_FILE: 'tests/environment.empty',
  APP_NAME: 'Prodmee',
  APP_ENV: 'local',
  APP_DEBUG: 'false',
  // A fixed, non-secret key for this throwaway environment (like phpunit.xml's).
  APP_KEY: 'base64:Q0x8m3Xo2rVq0Ywz0Wm9r1sXGvJbVb2o8m0g3qY7kZQ=',
  APP_URL: `http://127.0.0.1:${API_PORT}`,
  WEB_URL,
  APP_LOCALE: 'en',
  LOG_CHANNEL: 'stderr',
  LOG_LEVEL: 'warning',
  DB_CONNECTION: 'pgsql',
  DB_URL: '',
  DB_HOST: '127.0.0.1',
  DB_PORT: '5440',
  DB_DATABASE: 'prodmee_e2e',
  DB_USERNAME: 'prodmee',
  DB_PASSWORD: 'prodmee-local',
  REDIS_CLIENT: 'phpredis',
  REDIS_URL: '',
  REDIS_HOST: '127.0.0.1',
  REDIS_PORT: '6390',
  REDIS_PASSWORD: '',
  REDIS_DB: '11',
  REDIS_CACHE_DB: '12',
  CACHE_STORE: 'redis',
  QUEUE_CONNECTION: 'redis',
  SESSION_DRIVER: 'array',
  MAIL_MAILER: 'smtp',
  MAIL_SCHEME: '',
  MAIL_HOST: '127.0.0.1',
  MAIL_PORT: '1030',
  MAIL_USERNAME: '',
  MAIL_PASSWORD: '',
  MAIL_FROM_ADDRESS: 'no-reply@prodmee.test',
  MAIL_FROM_NAME: 'Prodmee',
  CORS_ALLOWED_ORIGINS: WEB_URL,
  FILESYSTEM_DISK: 's3',
  // The S3 stand-in (SeaweedFS), as in docker-compose.yml and phpunit.xml.
  AWS_ACCESS_KEY_ID: 'prodmee',
  AWS_SECRET_ACCESS_KEY: 'prodmee-local',
  AWS_DEFAULT_REGION: 'us-east-1',
  AWS_BUCKET: 'prodmee-test',
  AWS_ENDPOINT: STORAGE_ORIGIN,
  AWS_USE_PATH_STYLE_ENDPOINT: 'true',
  // Sícala (P1-06, D13): the scripted model from this file; no call ever reaches Anthropic. The key
  // is a placeholder so Sícala counts as configured; the scripted model never uses it.
  SICALA_FAKE_SCRIPT: fileURLToPath(new URL('./sicala-script.json', import.meta.url)),
  ANTHROPIC_API_KEY: 'sk-ant-e2e-placeholder-not-a-key',
}

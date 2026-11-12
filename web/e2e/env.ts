// The end-to-end environment (P1-03, D10; inventory I5). Non-secret local values only, identical
// to docker-compose.yml and phpunit.xml; nothing reads api/.env values on purpose (variables set
// here win over any .env file). Ports and Redis databases are the suite's own, so a dev stack on
// 8010/5180 and its rate-limit counters are never touched (P11 = A).
import { fileURLToPath } from 'node:url'

export const API_PORT = 8019
export const WEB_PORT = 5189
export const WORKER_PORT = 8029
export const MAILPIT = process.env.PRODMEE_E2E_MAILPIT ?? 'http://127.0.0.1:8030'
export const WEB_URL = `http://127.0.0.1:${WEB_PORT}`
export const API_DIR = fileURLToPath(new URL('../../api', import.meta.url))

export const apiEnv: Record<string, string> = {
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
  FILESYSTEM_DISK: 'local',
}

// Hand-written client for GET /api/v1/health.
// Replaced by the generated OpenAPI client in P0-02 (tech debt TD-001).

export type CheckStatus = 'ok' | 'failing'

export interface HealthReport {
  status: CheckStatus
  checks: {
    database: CheckStatus
    redis: CheckStatus
    storage: CheckStatus
  }
}

const isStatus = (value: unknown): value is CheckStatus => value === 'ok' || value === 'failing'

function isHealthReport(value: unknown): value is HealthReport {
  if (typeof value !== 'object' || value === null) return false
  const report = value as Record<string, unknown>
  const checks = report.checks as Record<string, unknown> | undefined
  return (
    isStatus(report.status) &&
    typeof checks === 'object' &&
    checks !== null &&
    isStatus(checks.database) &&
    isStatus(checks.redis) &&
    isStatus(checks.storage)
  )
}

/**
 * Fetches the health report. A 503 still carries a report (some check is failing);
 * anything else, or a malformed body, is treated as "API unreachable" and throws.
 */
export async function fetchHealth(signal?: AbortSignal): Promise<HealthReport> {
  const response = await fetch('/api/v1/health', {
    headers: { Accept: 'application/json' },
    signal,
  })

  if (response.status !== 200 && response.status !== 503) {
    throw new Error(`Unexpected health status ${response.status}`)
  }

  const body: unknown = await response.json()
  const data = typeof body === 'object' && body !== null ? (body as { data?: unknown }).data : null

  if (!isHealthReport(data)) {
    throw new Error('Unexpected health response')
  }

  return data
}

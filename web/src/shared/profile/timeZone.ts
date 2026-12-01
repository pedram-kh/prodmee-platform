/**
 * CH-010 P3 = A: the person's time zone (IANA). The browser's, for filling it the first time it is
 * empty; the list for the profile's select (the browser's own list when it has one).
 */
export function browserTimeZone(): string | null {
  try {
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone
    return typeof zone === 'string' && zone !== '' ? zone : null
  } catch {
    return null
  }
}

export function timeZones(): string[] {
  const intl = Intl as unknown as { supportedValuesOf?: (key: string) => string[] }
  try {
    const list = intl.supportedValuesOf?.('timeZone')
    if (list && list.length) return list.includes('UTC') ? list : ['UTC', ...list]
  } catch {
    // Fall through to the short list.
  }
  return ['UTC', 'Europe/Madrid', 'America/Mexico_City', 'America/New_York', 'America/Bogota']
}

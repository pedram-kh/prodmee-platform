import { describe, expect, it } from 'vitest'

import {
  addDays,
  addMonths,
  daysBetween,
  instant,
  local,
  monthGrid,
  newEventStart,
  startOfWeek,
  weekday,
} from './dates'

/* CH-010 P3, T5e: calendar days and wall times in a time zone, across the 2027 DST changes. */

describe('calendar days', () => {
  it('adds days and months across month and year ends, weeks start on Monday', () => {
    expect(addDays('2027-02-27', 2)).toBe('2027-03-01')
    expect(addDays('2027-12-31', 1)).toBe('2028-01-01')
    expect(addMonths('2027-01-31', 1)).toBe('2027-02-01')
    expect(weekday('2027-03-15')).toBe(0)
    expect(startOfWeek('2027-03-14')).toBe('2027-03-08')
    expect(daysBetween('2027-03-01', '2027-04-01')).toBe(31)
    const grid = monthGrid('2027-03-10')
    expect(grid).toHaveLength(42)
    expect(grid[0]).toBe('2027-03-01')
    expect(grid[41]).toBe('2027-04-11')
  })
})

describe('wall time in a zone (P3)', () => {
  it('reads an instant as the day and minutes in Madrid, Mexico City and Miami', () => {
    expect(local('2027-03-11T05:30:00Z', 'Europe/Madrid')).toEqual({
      day: '2027-03-11',
      minutes: 390,
    })
    expect(local('2027-03-11T05:30:00Z', 'America/Mexico_City')).toEqual({
      day: '2027-03-10',
      minutes: 1410,
    })
    expect(local('2027-03-15T03:30:00Z', 'America/New_York')).toEqual({
      day: '2027-03-14',
      minutes: 1410,
    })
  })

  it('turns a wall time into the instant, on both sides of each DST change', () => {
    // Madrid: 28 March 2027, 02:00 → 03:00 (UTC+1 → UTC+2).
    expect(instant('2027-03-27', 600, 'Europe/Madrid')).toBe('2027-03-27T09:00:00Z')
    expect(instant('2027-03-29', 600, 'Europe/Madrid')).toBe('2027-03-29T08:00:00Z')
    expect(instant('2027-03-28', 0, 'Europe/Madrid')).toBe('2027-03-27T23:00:00Z')
    expect(instant('2027-03-28', 1440, 'Europe/Madrid')).toBe('2027-03-28T22:00:00Z')
    // Miami: 14 March 2027, 02:00 → 03:00 (UTC−5 → UTC−4).
    expect(instant('2027-03-13', 600, 'America/New_York')).toBe('2027-03-13T15:00:00Z')
    expect(instant('2027-03-15', 600, 'America/New_York')).toBe('2027-03-15T14:00:00Z')
    // Mexico City keeps UTC−6 all year.
    expect(instant('2027-07-01', 600, 'America/Mexico_City')).toBe('2027-07-01T16:00:00Z')
    // Autumn: Madrid 31 October 2027, 03:00 → 02:00; 10:00 is after it (UTC+1).
    expect(instant('2027-10-31', 600, 'Europe/Madrid')).toBe('2027-10-31T09:00:00Z')
  })

  it("round-trips every hour of Madrid's short day", () => {
    for (let h = 0; h < 24; h++) {
      if (h === 2) continue // 02:00 does not exist that day
      const at = instant('2027-03-28', h * 60, 'Europe/Madrid')
      expect(local(at, 'Europe/Madrid')).toEqual({ day: '2027-03-28', minutes: h * 60 })
    }
  })
})

describe('a new event from the month (CH-011 X4)', () => {
  it("today: the next full hour in the person's zone (at the latest 23:00); another day: 10:00", () => {
    // 2027-03-10 09:20 UTC is 10:20 in Madrid.
    const now = Date.parse('2027-03-10T09:20:00Z')
    expect(newEventStart('2027-03-10', 'Europe/Madrid', now)).toBe(11 * 60)
    expect(newEventStart('2027-03-11', 'Europe/Madrid', now)).toBe(10 * 60)
    // In Mexico City it is still the 10th at 03:20: next hour 04:00.
    expect(newEventStart('2027-03-10', 'America/Mexico_City', now)).toBe(4 * 60)
    // 23:40 in Madrid: 23:00, so the event stays today.
    expect(newEventStart('2027-03-10', 'Europe/Madrid', Date.parse('2027-03-10T22:40:00Z'))).toBe(
      23 * 60,
    )
  })
})

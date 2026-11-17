// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the calendar month of a study month
//  Location: tests/js/utils/studyCalendar.test.js
//
//  Study month i is the start month + i, like the results engine.
// ════════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest'
import {
  studyMonthAt, studyYearMonthLabels,
  studyMonthCount, studyTotalMonths, studyEndYear, studyEndLabel, studyCalendarYears, studyMonthIndex, studyMonthsOfYear, operationStartIndex,
} from '../../../resources/js/Utils/studyCalendar.js'

describe('study months on the calendar', () => {
  it('starts a January study in January', () => {
    expect(studyMonthAt('2026-01-01', 0)).toEqual({ name: 'Jan', year: 2026 })
    expect(studyMonthAt('2026-01-01', 13)).toEqual({ name: 'Feb', year: 2027 })
  })

  it('starts a July study in July and reaches January the next year at month 6', () => {
    expect(studyMonthAt('2026-07-01', 0)).toEqual({ name: 'Jul', year: 2026 })
    expect(studyMonthAt('2026-07', 6)).toEqual({ name: 'Jan', year: 2027 })
  })

  it('labels the twelve months of each study year', () => {
    expect(studyYearMonthLabels('2026-07-01', 1)).toEqual(["Jul'2027", "Aug'2027", "Sep'2027", "Oct'2027", "Nov'2027", "Dec'2027",
      "Jan'2028", "Feb'2028", "Mar'2028", "Apr'2028", "May'2028", "Jun'2028"])
  })
})

// round 3 (the user's decision: as Vero, App\Support\StudyPeriod): a study ends in December of its last year

describe('the months of a study', () => {
  // the same table as tests/Unit/Support/StudyPeriodTest.php: start, years, months, last calendar year
  const cases = [
    ['2026-01-01', 1, 12, 2026], ['2026-01-01', 3, 36, 2028], ['2026-01-01', 5, 60, 2030],
    ['2026-07-01', 1, 18, 2027], ['2026-07-01', 3, 42, 2029], ['2026-07-01', 5, 66, 2031],
    ['2026-03-01', 1, 22, 2027], ['2026-03-01', 3, 46, 2029], ['2026-03-01', 5, 70, 2031],
    ['2026-12-01', 1, 13, 2027],
  ]
  it.each(cases)('%s for %i years has %i months and ends in December %i', (start, years, months, endYear) => {
    expect(studyMonthCount(start, years)).toBe(months)
    expect(studyTotalMonths({ study_start_date: start, duration_years: years })).toBe(months)
    expect(studyEndYear({ study_start_date: start, duration_years: years })).toBe(endYear)
    expect(studyEndLabel(start, years)).toBe(`December ${endYear}`)
  })

  it('takes the month count the server sends', () => {
    expect(studyTotalMonths({ study_start_date: '2026-07-01', duration_years: 1, total_months: 18 })).toBe(18)
    expect(studyTotalMonths({ start_date: '2026-07', duration_years: 1 })).toBe(18)
  })

  it('shows a July study in calendar years: July to December, then January to December', () => {
    const study = { study_start_date: '2026-07-01', duration_years: 1 }
    expect(studyCalendarYears(study)).toEqual([2026, 2027])
    expect(studyMonthsOfYear(study, 2026).map(m => [m.mn, m.mni, m.index])).toEqual(
      [['Jul', 6, 0], ['Aug', 7, 1], ['Sep', 8, 2], ['Oct', 9, 3], ['Nov', 10, 4], ['Dec', 11, 5]])
    expect(studyMonthsOfYear(study, 2027)).toHaveLength(12)
    expect(studyMonthsOfYear(study, 2027)[0]).toEqual({ mn: 'Jan', mni: 0, index: 6 })
    expect(studyMonthIndex(study, 2027, 11)).toBe(17)
  })

  it('shows a January study as before: twelve months a year, month i of year y at y × 12 + i', () => {
    const study = { study_start_date: '2026-01-01', duration_years: 3 }
    expect(studyCalendarYears(study)).toEqual([2026, 2027, 2028])
    expect(studyMonthsOfYear(study, 2027).map(m => m.index)).toEqual(Array.from({ length: 12 }, (_, i) => 12 + i))
  })

  it('accepts an operation start in the months a study now runs on to', () => {
    // July 2026 for 1 year runs to December 2027: an operation start in September 2027 is month 14 (it was refused)
    expect(operationStartIndex({ study_start_date: '2026-07-01', duration_years: 1, operation_start_date: '2027-09-01' })).toBe(14)
  })
})

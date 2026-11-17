// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the calendar month of a study month
//  Location: resources/js/Utils/studyCalendar.js
//
//  Rule: study month i is the start month + i (the results engine counts
//  months the same way). A study that starts in July 2026 has Jul'2026 as
//  month 0 and Jan'2027 as month 6 — the pages used to label month 6 as
//  Jul'2026's column of "2026 → Jan … Dec", so a value typed under
//  "Jan 2027" landed on July 2027.
// ══════════════════════════════════════════════════════════════════

export const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

/** {name, year} of study month `index` for a study starting on `startDate` ('YYYY-MM-DD' or 'YYYY-MM'). */
export function studyMonthAt(startDate, index) {
  const [y, m] = String(startDate ?? '').split('-').map(Number)
  const startYear = Number.isFinite(y) ? y : new Date().getFullYear()
  const startMonth = Number.isFinite(m) && m >= 1 ? m - 1 : 0
  const absolute = startYear * 12 + startMonth + index
  return { name: MONTH_NAMES[absolute % 12], year: Math.floor(absolute / 12) }
}

/** Labels of the twelve months of study year `yearIndex`, e.g. ["Jul'2026", …, "Jun'2027"]. */
export function studyYearMonthLabels(startDate, yearIndex) {
  return Array.from({ length: 12 }, (_, mi) => {
    const { name, year } = studyMonthAt(startDate, yearIndex * 12 + mi)
    return `${name}'${year}`
  })
}

/**
 * The study month the business starts operating (0 = the study start; round 2, as Vero): nothing is lent and nobody is
 * hired before it, so the pages lock those months and the server refuses or ignores an amount in them. Read from
 * study.operation_start_index (the page controllers send it), or worked out from study.operation_start_date and the
 * study start (the microfinance pages receive the study row). Example: a study from Jan 2026 operating from Sep 2026 → 8.
 */
export function operationStartIndex(study) {
  if (Number.isInteger(study?.operation_start_index)) return study.operation_start_index
  const op = String(study?.operation_start_date ?? '').slice(0, 7)
  const start = String(study?.study_start_date ?? study?.start_date ?? '').slice(0, 7)
  if (!/^\d{4}-\d{2}$/.test(op) || !/^\d{4}-\d{2}$/.test(start)) return 0
  const [oy, om] = op.split('-').map(Number)
  const [sy, sm] = start.split('-').map(Number)
  const months = (oy - sy) * 12 + (om - sm)
  const total = study?.duration_years ? studyTotalMonths(study) : 0
  return months > 0 && (!total || months < total) ? months : 0
}

/** The tooltip of a locked month, e.g. "The operation starts in Sep'2026". */
export function beforeOperationTitle(study) {
  const index = operationStartIndex(study)
  const { name, year } = studyMonthAt(study?.study_start_date ?? study?.start_date, index)
  return `The operation starts in ${name}'${year}`
}

// ── The months of a study (round 3, the user's decision: as Vero; the server's App\Support\StudyPeriod) ──────────────
// A study ends in December of the year in which start + years × 12 − 1 months falls: 12 × years months from January,
// 12 × years + 13 − start month otherwise (July 2026 for 1 year = 18 months, to December 2027). It used to be 12 × years
// months from any start, counted on every page. The pages show the months in calendar years, as Vero: only the first
// year can be short and the last one always ends in December.

function startYearMonth(study) {
  const [y, m] = String(study?.study_start_date ?? study?.start_date ?? '').split('-').map(Number)
  return [Number.isFinite(y) ? y : new Date().getFullYear(), Number.isFinite(m) && m >= 1 ? m : 1]
}

/** Months of a study starting on `start` ('YYYY-MM-DD' or 'YYYY-MM') for `years` years; 0 when there is no year. */
export function studyMonthCount(start, years) {
  const y = Number(years) || 0
  if (y <= 0) return 0
  const m = Number(String(start ?? '').split('-')[1])
  const month = Number.isFinite(m) && m >= 1 ? m : 1
  return month === 1 ? 12 * y : 12 * y + 13 - month
}

/** Months of the study: study.total_months when the server sends it, else from its start and duration. */
export function studyTotalMonths(study) {
  if (Number.isInteger(study?.total_months)) return study.total_months
  return studyMonthCount(study?.study_start_date ?? study?.start_date, study?.duration_years ?? 1)
}

/** The study's last calendar year. */
export function studyEndYear(study) {
  const [y, m] = startYearMonth(study)
  return y + Math.floor((m - 1 + Math.max(studyTotalMonths(study), 1) - 1) / 12)
}

/** The end shown on the study form, e.g. "December 2027" for July 2026 and 1 year. */
export function studyEndLabel(start, years) {
  return `December ${studyEndYear({ study_start_date: start, duration_years: years })}`
}

/** The calendar years the study spans, e.g. [2026, 2027] for July 2026 and 1 year. */
export function studyCalendarYears(study) {
  const [y] = startYearMonth(study)
  return Array.from({ length: studyEndYear(study) - y + 1 }, (_, i) => y + i)
}

/** The study month (0 = the start) of calendar month `calMonth0` (0 = January) of `year`. */
export function studyMonthIndex(study, year, calMonth0) {
  const [y, m] = startYearMonth(study)
  return (year - y) * 12 + calMonth0 - (m - 1)
}

/** The months of calendar year `year` inside the study: [{ mn: 'Jul', mni: 6, index: 0 }, …]. */
export function studyMonthsOfYear(study, year) {
  const total = studyTotalMonths(study)
  return MONTH_NAMES.map((mn, mni) => ({ mn, mni, index: studyMonthIndex(study, year, mni) }))
    .filter(({ index }) => index >= 0 && index < total)
}

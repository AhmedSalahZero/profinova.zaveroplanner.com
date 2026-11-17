// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the months before the operation start are locked (round 2)
//  Location: tests/js/financial-studies/OperationStartLock.test.js
//
//  The user's decision: as Vero, whose pages show the operation months only. A study of 2026-2028 operating from
//  September 2026 (study month 8): the disbursement cells of January–August are locked and sent as 0 (the server
//  refuses an amount there: App\Support\OperationStart), and on the manpower page those months keep the first month's
//  headcount, all of it employed at the start.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton, fakeServer } from '../helpers/pages.js'
import { operationStartIndex } from '@/Utils/studyCalendar.js'
import Leasing from '@/Pages/FinancialStudies/Sales/LeasingProjection.vue'
import Manpower from '@/Pages/FinancialStudies/ManpowerProjection.vue'

const SEPTEMBER = 8
const study = { id: 1, name: 'Study', company_id: 1, duration_years: 3, study_start_date: '2026-01-01', start_date: '2026-01', operation_start_index: SEPTEMBER }

describe('the operation start month', () => {
  it('is read from the page props or worked out from the dates', () => {
    expect(operationStartIndex(study)).toBe(8)
    expect(operationStartIndex({ study_start_date: '2026-01-01', operation_start_date: '2026-09-01', duration_years: 3 })).toBe(8)
    expect(operationStartIndex({ study_start_date: '2026-01-01', operation_start_date: null, duration_years: 3 })).toBe(0)
    expect(operationStartIndex({ study_start_date: '2026-01-01', operation_start_date: '2030-01-01', duration_years: 3 })).toBe(0)
  })
})

describe('Leasing page', () => {
  beforeEach(() => resetInertia())

  const savedRow = { investing_category: 'Real Estate', loan_nature: 'fixed_at_end', loan_type: 'normal', installment_interval: 'monthly',
    tenor_months: 24, grace_months: 0, spread_rate: 2,
    // all 36 months (a shorter list is read as the old one-total-per-year format: restoreMonthlyAmounts)
    portfolio_by_year: Array.from({ length: 36 }, (_, i) => ({ 2: 1000000, 8: 2000000 })[i] ?? 0) }

  it('locks the disbursements of January to August and opens September', () => {
    const w = mountPage(Leasing, { study, savedRows: [savedRow] })
    const cells = w.findAll('input.amt-input')
    expect(cells.slice(0, SEPTEMBER).every((c) => c.attributes('disabled') !== undefined)).toBe(true)
    expect(cells[SEPTEMBER].attributes('disabled')).toBeUndefined()
    expect(cells[2].attributes('title')).toBe("The operation starts in Sep'2026")
  })

  it('sends 0 for an amount saved before the operation start', async () => {
    const w = mountPage(Leasing, { study, savedRows: [savedRow] })

    await findButton(w, /^\s*Save\s*$/).trigger('click')

    const sent = inertia.router.post.mock.calls[0][1].rows[0].portfolio_by_year
    expect(sent[2]).toBe(0)                 // March's 1,000,000
    expect(sent[SEPTEMBER]).toBe(2000000)
  })
})

describe('Manpower page', () => {
  const departmentData = [{ id: 1, name: 'Operations', titles: [{ title_id: 10, title_name: 'Manager', dept_id: 1 }] }]
  // saved when the study operated from January: 5 managers, 7 from March
  const savedRows = [{ manpower_title_id: 10, net_salary: 10000, salary_taxes_pct: 10, social_insurance_pct: 20, annual_increase_pct: 0,
    y1_count: [5, 5, 7, 7, 7, 7, 7, 7, 7, 7, 7, 7], y2_count: Array(12).fill(7), annual_count: [7], existing_count: null }]

  it('keeps the first month before the operation start, locked, all employed at the start', () => {
    const w = mountPage(Manpower, { study, departmentData, savedRows })

    expect(w.find('[data-test="y1-3"]').element.value).toBe('5')
    expect(w.find('[data-test="y1-3"]').attributes('disabled')).toBeDefined()
    expect(w.find('[data-test="y1-0"]').attributes('disabled')).toBeUndefined()
    expect(w.find(`[data-test="y1-${SEPTEMBER}"]`).element.value).toBe('7')
    expect(w.find(`[data-test="y1-${SEPTEMBER}"]`).attributes('disabled')).toBeUndefined()
    expect(w.find('[data-test="existing-count"]').element.value).toBe('5')
    expect(w.find('[data-test="existing-count"]').attributes('disabled')).toBeDefined()
  })

  it('saves the first month in the locked months', async () => {
    const server = fakeServer()
    const w = mountPage(Manpower, { study, departmentData, savedRows })

    await findButton(w, /^\s*Save\s*$/).trigger('click')
    await flushPromises()

    const row = JSON.parse(server.mock.calls[0][1].body).rows[0]
    expect(row.y1_count).toEqual([5, 5, 5, 5, 5, 5, 5, 5, 7, 7, 7, 7])
    expect(row.existing_count).toBe(5)
  })
})

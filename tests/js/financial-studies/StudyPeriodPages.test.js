// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the pages of a study that does not start in January (round 3, the user's decision)
//  Location: tests/js/financial-studies/StudyPeriodPages.test.js
//
//  As Vero, a study ends in December of its last year: July 2026 for 1 year runs to December 2027, 18 months. The
//  pages show them in calendar years (Jul–Dec 2026, then Jan–Dec 2027) and send all 18; they had 12 (to June 2027).
//  A January study is as before (tests of every other page).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton, fakeServer } from '../helpers/pages.js'
import Leasing from '@/Pages/FinancialStudies/Sales/LeasingProjection.vue'
import Manpower from '@/Pages/FinancialStudies/ManpowerProjection.vue'
import ReverseFactoring from '@/Pages/FinancialStudies/Sales/ReverseFactoringProjection.vue'
import MicrofinanceFunding from '@/Pages/FinancialStudies/Sales/MicrofinanceFunding.vue'

const july = { id: 1, name: 'Study', company_id: 1, duration_years: 1, study_start_date: '2026-07-01', start_date: '2026-07', total_months: 18 }

describe('Leasing page of a July study', () => {
  beforeEach(() => resetInertia())

  it('shows 18 months in two calendar years and sends 18 amounts', async () => {
    const amounts = Array(18).fill(0)
    amounts[6] = 1000000          // January 2027
    amounts[17] = 2000000         // December 2027
    const w = mountPage(Leasing, { study: july, savedRows: [{ investing_category: 'Real Estate', loan_nature: 'fixed_at_end', loan_type: 'normal',
      installment_interval: 'monthly', tenor_months: 24, grace_months: 0, spread_rate: 2, portfolio_by_year: amounts }] })

    expect(w.vm.studyYears).toEqual([2026, 2027])
    expect(w.findAll('input.amt-input')).toHaveLength(18)   // it had 12
    expect(w.vm.flatIdx(2027, 0)).toBe(6)
    expect(w.vm.yearTotal(0, 2026)).toBe(0)
    expect(w.vm.yearTotal(0, 2027)).toBe(3000000)

    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const sent = inertia.router.post.mock.calls[0][1].rows[0].portfolio_by_year
    expect(sent).toHaveLength(18)
    expect(sent[17]).toBe(2000000)
  })
})

describe('Manpower page of a study that does not start in January', () => {
  const departmentData = [{ id: 1, name: 'Operations', titles: [{ title_id: 10, title_name: 'Manager', dept_id: 1 }] }]

  it('shows the 6 months of year 2 of a July study of 1 year (it showed year 1 only)', () => {
    const w = mountPage(Manpower, { study: july, departmentData, savedRows: [] })

    expect(w.vm.allMonthLabels.y1).toHaveLength(12)
    expect(w.vm.allMonthLabels.y2).toHaveLength(6)
    expect(w.vm.allMonthLabels.annual).toEqual([])
  })

  it('gives a March study of 3 years (46 months) two yearly headcounts after year 2, the last one 10 months', async () => {
    const study = { id: 1, name: 'Study', company_id: 1, duration_years: 3, study_start_date: '2026-03-01', start_date: '2026-03' }
    const server = fakeServer()
    // saved before, with one yearly headcount: the new one keeps it (a headcount stays until it changes)
    const savedRows = [{ manpower_title_id: 10, net_salary: 10000, salary_taxes_pct: 10, social_insurance_pct: 20, annual_increase_pct: 0,
      y1_count: Array(12).fill(5), y2_count: Array(12).fill(6), annual_count: [7], existing_count: null }]
    const w = mountPage(Manpower, { study, departmentData, savedRows })

    expect(w.vm.allMonthLabels.annual).toHaveLength(2)
    expect(w.vm.rowGrandTotal(w.vm.rows[0])).toBe(5 * 12 + 6 * 12 + 7 * 12 + 7 * 10)   // person-months

    await findButton(w, /^\s*Save\s*$/).trigger('click')
    await flushPromises()
    expect(JSON.parse(server.mock.calls[0][1].body).rows[0].annual_count).toEqual([7, 7])
  })
})

// round 3 review: the grids a non-January study made longer

describe('Reverse Factoring funding table', () => {
  // the header puts a year-total column after each calendar year; the Equity % row now does the same, so a value typed
  // under "Jan 2027" is January 2027 (the row put every total cell at the end: from the second year each cell sat
  // under the next month's header)
  it('puts the year-total cell after each calendar year', () => {
    const study = { id: 1, name: 'Study', company_id: 1, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01' }
    const w = mountPage(ReverseFactoring, { study, savedRows: [] })
    const row = w.findAll('tr').find((r) => r.text().startsWith('Equity (%)'))
    const cells = row.findAll('td')
    expect(cells).toHaveLength(1 + 12 + 1 + 12 + 1)
    expect(cells[13].find('input').exists()).toBe(false)      // the 2026 total
    expect(cells[14].find('input').exists()).toBe(true)       // January 2027
  })
})

describe('Microfinance funding page', () => {
  // saved shares are fitted to the study's months: a saved 0 % stays 0 % and a month the study gained takes the last
  // saved share (a gained month took 20 % and a saved 0 % became 20 %)
  it('restores a saved 0 % and carries the last share into the months the study gained', () => {
    const w = mountPage(MicrofinanceFunding, { study: july, totalMonths: 18, savedFunding: { mtl_equity_pct: [...Array(11).fill(30), 0], oda_equity_pct: Array(12).fill(25) } })
    expect(w.vm.fundingMtl.equity_pct).toHaveLength(18)
    expect(w.vm.fundingMtl.equity_pct[11]).toBe(0)
    expect(w.vm.fundingMtl.equity_pct[17]).toBe(0)
    expect(w.vm.fundingOda.equity_pct[17]).toBe(25)
  })
})

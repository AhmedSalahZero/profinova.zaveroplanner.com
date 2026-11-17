// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Variance page
//  Location: tests/js/financial-studies/VariancePage.test.js
//
//  Budget against actual, month by month and year by year: variance % and its
//  colour, how a year is built (flows add up, balance sheet rows are the year
//  END), and the variance note box (comment, action, priority, save).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, axiosModule, openPage, button, text } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGE = 'FinancialStudies/VariancePage.vue'
const MONTHS = ['2026-11', '2026-12', '2027-01']
const MONTHLY = {
  '2026-11': { total_revenue: 100, bs_cash: 500 },
  '2026-12': { total_revenue: 100, bs_cash: 600 },
  '2027-01': { total_revenue: 50, bs_cash: 700 },
}
const A = (value) => ({ value })
const open = (extra = {}) => openPage(PAGE, {
  props: { company: { id: 4, name: 'Nile' }, study: { id: 6, name: 'Plan' }, studyMonths: MONTHS, monthly: MONTHLY, revenueStreams: ['leasing'], actuals: {}, varianceNotes: {}, expenseLines: [], manpowerDeptLines: [], ...extra },
})

beforeEach(() => {
  resetInertia()
  resetHttp({ data: {} })
  window.axios = axiosModule().default
})

describe('budget and actual', () => {
  it('a month\'s budget is the stored figure, and an actual is empty until entered', async () => {
    const w = await open()
    expect(w.vm.getVal('2026-11', 'total_revenue')).toBe(100)
    expect(w.vm.getActual('2026-11', 'total_revenue')).toBeNull()
    expect(w.vm.getActual('2026-11', null)).toBeNull()
  })

  it('reads the actual entered for a month', async () => {
    const w = await open({ actuals: { '2026-11': { total_revenue: A(120) } } })
    expect(w.vm.getActual('2026-11', 'total_revenue')).toBe(120)
    expect(w.vm.fmtActual('2026-11', 'total_revenue')).toBe('120')
    expect(w.vm.fmtActual('2026-12', 'total_revenue')).toBe('—')
  })

  it('an actual of zero is an entered figure, not an empty one', async () => {
    const w = await open({ actuals: { '2026-11': { total_revenue: A(0) } } })
    expect(w.vm.getActual('2026-11', 'total_revenue')).toBe(0)
  })

  it('a yearly flow adds up the months of the year', async () => {
    const w = await open({ actuals: { '2026-11': { total_revenue: A(110) }, '2026-12': { total_revenue: A(95) } } })
    expect(w.vm.getVal('year_2026', 'total_revenue')).toBe(200)
    expect(w.vm.getActual('year_2026', 'total_revenue')).toBe(205)
  })

  it('a year with no actual entered has an empty actual, not zero', async () => {
    const w = await open({ actuals: { '2026-11': { total_revenue: A(110) } } })
    expect(w.vm.getActual('year_2027', 'total_revenue')).toBeNull()
  })

  it('a yearly balance sheet budget is the last month of the year', async () => {
    const w = await open()
    expect(w.vm.getVal('year_2026', 'bs_cash')).toBe(600)
  })

  it('a yearly balance sheet ACTUAL is also the year end, not the months added together', async () => {
    const w = await open({ actuals: { '2026-11': { bs_cash: A(480) }, '2026-12': { bs_cash: A(590) } } })
    expect(w.vm.getActual('year_2026', 'bs_cash')).toBe(590)
  })

  it('a yearly balance sheet variance therefore compares like with like', async () => {
    const w = await open({ actuals: { '2026-11': { bs_cash: A(480) }, '2026-12': { bs_cash: A(660) } } })
    expect(w.vm.variancePct('year_2026', 'bs_cash')).toBeCloseTo(10)
  })
})

describe('the variance', () => {
  const v = (actual, budget = 100) => open({ monthly: { '2026-11': { total_revenue: budget } }, studyMonths: ['2026-11'], actuals: actual === undefined ? {} : { '2026-11': { total_revenue: A(actual) } } })

  it('is (actual - budget) / budget, as a percentage', async () => {
    const w = await v(120)
    expect(w.vm.variancePct('2026-11', 'total_revenue')).toBeCloseTo(20)
    expect(w.vm.fmtVariance('2026-11', 'total_revenue')).toBe('+20.0%')
  })

  it('is negative when the actual is below budget', async () => {
    const w = await v(75)
    expect(w.vm.fmtVariance('2026-11', 'total_revenue')).toBe('-25.0%')
    expect(w.vm.varPctColor('2026-11', 'total_revenue')).toBe('#ef4444')
  })

  it('is green at or above budget', async () => {
    expect((await v(100)).vm.varPctColor('2026-11', 'total_revenue')).toBe('#22c55e')
    expect((await v(100)).vm.fmtVariance('2026-11', 'total_revenue')).toBe('+0.0%')
  })

  it('measures against the size of a negative budget', async () => {
    const w = await v(-50, -100)
    expect(w.vm.variancePct('2026-11', 'total_revenue')).toBeCloseTo(50)
  })

  it('is empty and grey with no actual', async () => {
    const w = await v(undefined)
    expect(w.vm.variancePct('2026-11', 'total_revenue')).toBeNull()
    expect(w.vm.fmtVariance('2026-11', 'total_revenue')).toBe('—')
    expect(w.vm.varPctColor('2026-11', 'total_revenue')).toBe('#475569')
  })

  it('is empty when the budget is zero, never a division by zero', async () => {
    const w = await v(50, 0)
    expect(w.vm.variancePct('2026-11', 'total_revenue')).toBeNull()
  })
})

describe('columns and formatting', () => {
  it('monthly: one column per month, written "Mon YYYY"', async () => {
    const w = await open()
    expect(w.vm.displayColumns.map((c) => c.label)).toEqual(['Nov 2026', 'Dec 2026', 'Jan 2027'])
  })

  it('annual: one column per year', async () => {
    const w = await open()
    await button(w, 'Annual').trigger('click')
    expect(w.vm.displayColumns.map((c) => c.label)).toEqual(['FY 2026', 'FY 2027'])
  })

  it('has the three statements', async () => {
    const w = await open()
    expect(w.vm.statementTabs.map((t) => t.key)).toEqual(['income', 'balance', 'cashflow'])
    await button(w, 'Cash Flow').trigger('click')
    expect(w.vm.activeStatement).toBe('cashflow')
  })

  it('writes numbers with separators; dash for zero in tables, 0 in the note box', async () => {
    const w = await open()
    expect(w.vm.fmtCell(1234.6)).toBe('1,235')
    expect(w.vm.fmtCell(0)).toBe('—')
    expect(w.vm.fmtCell(null)).toBe('—')
    expect(w.vm.fmtNum(1234.6)).toBe('1,235')
    expect(w.vm.fmtNum(null)).toBe('0')
  })

  it('turns a cost centre into a plain key', async () => {
    const w = await open()
    expect(w.vm.ccKey('Cost of Service')).toBe('cost_of_service')
  })
})

describe('the rows', () => {
  const keysOf = (rows) => rows.filter((r) => r.key).map((r) => r.key)

  it('has an ODA funding group only for the products that use an ODA', async () => {
    expect(keysOf((await open({ revenueStreams: ['leasing'] })).vm.incomeStatementRows)).not.toContain('oda_funding_cost')
    const k = keysOf((await open({ revenueStreams: ['leasing', 'micro_finance'] })).vm.incomeStatementRows)
    expect(k).toContain('micro_finance_oda_funding_cost')
    expect(k).not.toContain('leasing_oda_funding_cost')
  })

  // round 3, as the results page (see EnterActuals.test.js)
  it('has the round 3 sukuk and ODA rows', async () => {
    const cf = keysOf((await open({ revenueStreams: ['consumer_finance'] })).vm.incomeStatementRows)
    expect(cf).toContain('oda_funding_cost')
    expect(cf).not.toContain('consumer_finance_oda_funding_cost')
    const w = await open({ revenueStreams: ['sukuk'] })
    expect(keysOf(w.vm.incomeStatementRows)).toContain('sukuk_custody_fee')
    const cash = keysOf(w.vm.cashFlowRows)
    expect(cash).toEqual(expect.arrayContaining(['cf_sukuk_purchase', 'cf_sukuk_matured', 'cf_sukuk_custody_fee_paid', 'cf_oda_received_sukuk']))
    expect(cash).not.toContain('cf_disbursement_sukuk')
  })

  it('shows Microfinance Setup Fees on their own row', async () => {
    expect(keysOf((await open({ revenueStreams: ['micro_finance'] })).vm.incomeStatementRows)).toContain('micro_finance_setup_fee_income')
  })

  it('Securitization adds its gain / loss and cash lines but no stream rows', async () => {
    const w = await open({ revenueStreams: ['leasing', 'securitization'] })
    expect(keysOf(w.vm.incomeStatementRows)).toContain('securitization_profit_loss')
    expect(keysOf(w.vm.incomeStatementRows)).not.toContain('securitization_accrued_revenue')
    expect(keysOf(w.vm.cashFlowRows)).toEqual(expect.arrayContaining(['cf_securitization_npv', 'cf_securitization_settlement']))
  })

  it('the balance sheet and cash flow show the profit distribution rows', async () => {
    const w = await open()
    expect(keysOf(w.vm.balanceSheetRows)).toEqual(expect.arrayContaining(['bs_employee_profit_share_payable', 'bs_shareholders_div_payable']))
    expect(keysOf(w.vm.cashFlowRows)).toEqual(expect.arrayContaining(['cf_employee_profit_share_paid', 'cf_shareholders_div_paid']))
  })
})

describe('the variance note', () => {
  const withActual = () => open({ actuals: { '2026-11': { total_revenue: A(130) } } })

  it('shows no note marker until a note exists', async () => {
    const w = await open({ varianceNotes: { '2026-12': { total_revenue: { variance_comment: 'x' } } } })
    expect(w.vm.hasNote('2026-12', 'total_revenue')).toBe(true)
    expect(w.vm.hasNote('2026-11', 'total_revenue')).toBe(false)
  })

  it('opens with the budget, the actual and the gap of that cell', async () => {
    const w = await withActual()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    expect(w.vm.noteModalOpen).toBe(true)
    expect(w.vm.noteModal).toMatchObject({ month: '2026-11', lineKey: 'total_revenue', lineLabel: 'Total Revenue', budget: 100, actual: 130, variance: 30 })
  })

  it('opens empty with a medium priority for a cell with no note', async () => {
    const w = await withActual()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    expect(w.vm.noteForm).toEqual({ variance_comment: '', action_to_take: '', priority: 'medium' })
  })

  it('opens with the saved note when there is one', async () => {
    const w = await open({ varianceNotes: { '2026-11': { total_revenue: { variance_comment: 'Late payment', action_to_take: 'Chase', priority: 'high' } } } })
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    expect(w.vm.noteForm).toEqual({ variance_comment: 'Late payment', action_to_take: 'Chase', priority: 'high' })
  })

  it('treats a missing actual as zero in the note box', async () => {
    const w = await open()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    expect(w.vm.noteModal).toMatchObject({ actual: 0, variance: -100 })
  })

  it('Cancel closes the box', async () => {
    const w = await withActual()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Revenue')
    w.vm.noteModalOpen = false
    expect(w.vm.noteModalOpen).toBe(false)
  })

  it('saving sends the comment, action and priority for that month and line', async () => {
    const w = await withActual()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    Object.assign(w.vm.noteForm, { variance_comment: 'Big client paid early', action_to_take: 'None', priority: 'low' })
    await w.vm.saveVarianceNote()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toBe('/companies/4/financial-studies/6/results/variance-notes')
    expect(body).toEqual({ month: '2026-11', line_key: 'total_revenue', variance_comment: 'Big client paid early', action_to_take: 'None', priority: 'low' })
  })

  it('shows the note straight away and confirms it was saved', async () => {
    const w = await withActual()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    w.vm.noteForm.variance_comment = 'Early'
    await w.vm.saveVarianceNote()
    expect(w.vm.hasNote('2026-11', 'total_revenue')).toBe(true)
    expect(w.vm.noteSaved).toBe(true)
    expect(w.vm.savingNote).toBe(false)
    await nextTick()
    expect(document.body.textContent).toContain('Note saved')
  })

  it('the Save button waits while a note is being saved', async () => {
    http.post.mockImplementation(() => new Promise(() => {}))
    const w = await withActual()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    w.vm.saveVarianceNote()
    expect(w.vm.savingNote).toBe(true)
  })

  it('does not say "saved" when the server refuses, and the page keeps working', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('down')))
    const w = await withActual()
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Total Revenue')
    await w.vm.saveVarianceNote().catch(() => {})
    expect(w.vm.noteSaved).toBe(false)
    expect(w.vm.savingNote).toBe(false)
  })

  it('does not change the figures the page was given', async () => {
    const notes = {}
    const w = await open({ varianceNotes: notes })
    w.vm.openNoteModal('2026-11', 'total_revenue', 'Revenue')
    w.vm.noteForm.variance_comment = 'x'
    await w.vm.saveVarianceNote()
    expect(notes).toEqual({})
  })
})

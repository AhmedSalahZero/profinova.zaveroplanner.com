// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Enter Actuals page
//  Location: tests/js/financial-studies/EnterActuals.test.js
//
//  The three states of a cell (budget only / typed but not saved / saved),
//  the pending counters, what is sent on Save and what happens after it, and
//  which rows each statement shows for the products of the study.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi, afterEach } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, serverRefuses, axiosModule, openPage, button, text } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGE = 'FinancialStudies/EnterActuals.vue'
const MONTHS = ['2026-01', '2026-02']
const MONTHLY = { '2026-01': { total_revenue: 1234567.6, net_profit: 5, bs_cash: null }, '2026-02': { total_revenue: 0 } }
const open = (extra = {}) => openPage(PAGE, {
  props: { company: { id: 4, name: 'Nile' }, study: { id: 6, name: 'Plan' }, studyMonths: MONTHS, monthly: MONTHLY, revenueStreams: ['leasing'], actuals: {}, expenseLines: [], manpowerDeptLines: [], ...extra },
})
const keysOf = (rows) => rows.filter((r) => r.key).map((r) => r.key)

beforeEach(() => {
  resetInertia()
  resetHttp({ data: {} })
  window.axios = axiosModule().default
})
afterEach(() => vi.useRealTimers())

describe('a cell\'s three states', () => {
  it('shows nothing in the box when no actual was entered', async () => {
    const w = await open()
    expect(w.vm.getCellValue('2026-01', 'total_revenue')).toBe('')
    expect(w.vm.hasSaved('2026-01', 'total_revenue')).toBe(false)
    expect(w.vm.isDirty('2026-01', 'total_revenue')).toBe(false)
  })

  it('shows the saved actual that came from the server, whether sent as a value or an object', async () => {
    const w = await open({ actuals: { '2026-01': { total_revenue: { value: '900', notes: 'x' }, net_profit: 7 } } })
    expect(w.vm.getCellValue('2026-01', 'total_revenue')).toBe(900)
    expect(w.vm.getCellValue('2026-01', 'net_profit')).toBe(7)
    expect(w.vm.hasSaved('2026-01', 'net_profit')).toBe(true)
  })

  it('a typed number is kept as unsaved and wins over the saved one', async () => {
    const w = await open({ actuals: { '2026-01': { total_revenue: 900 } } })
    w.vm.onCellChange('2026-01', 'total_revenue', '950')
    expect(w.vm.isDirty('2026-01', 'total_revenue')).toBe(true)
    expect(w.vm.getCellValue('2026-01', 'total_revenue')).toBe(950)
  })

  it('typing the saved value again is not a change', async () => {
    const w = await open({ actuals: { '2026-01': { total_revenue: 900 } } })
    w.vm.onCellChange('2026-01', 'total_revenue', '950')
    w.vm.onCellChange('2026-01', 'total_revenue', '900')
    expect(w.vm.isDirty('2026-01', 'total_revenue')).toBe(false)
  })

  it('emptying a box drops the unsaved change', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'net_profit', '10')
    w.vm.onCellChange('2026-01', 'net_profit', '')
    expect(w.vm.isDirty('2026-01', 'net_profit')).toBe(false)
  })

  it('ignores text that is not a number', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'net_profit', 'abc')
    expect(w.vm.isDirty('2026-01', 'net_profit')).toBe(false)
  })

  it('accepts a negative number and zero', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'net_profit', '-250')
    w.vm.onCellChange('2026-02', 'net_profit', '0')
    expect(w.vm.getCellValue('2026-01', 'net_profit')).toBe(-250)
    expect(w.vm.getCellValue('2026-02', 'net_profit')).toBe(0)
  })

  it('shows the budget figure rounded with separators, or 0 when there is none', async () => {
    const w = await open()
    expect(w.vm.getBudget('2026-01', 'total_revenue')).toBe('1,234,568')
    expect(w.vm.getBudget('2026-01', 'bs_cash')).toBe('0')
    expect(w.vm.getBudget('2030-01', 'total_revenue')).toBe('0')
  })

  it('colours the box amber when unsaved, purple when saved, and plain otherwise', async () => {
    const w = await open({ actuals: { '2026-01': { total_revenue: 900 } } })
    w.vm.onCellChange('2026-01', 'net_profit', '1')
    expect(w.vm.inputClass('2026-01', 'net_profit', false)).toContain('is-dirty')
    expect(w.vm.inputClass('2026-01', 'total_revenue', false)).toContain('is-saved')
    expect(w.vm.inputClass('2026-02', 'total_revenue', false)).toContain('is-plain')
  })
})

describe('the pending counters', () => {
  it('count every unsaved cell', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'net_profit', '1')
    w.vm.onCellChange('2026-02', 'net_profit', '2')
    expect(w.vm.pendingCount).toBe(2)
  })

  it('count per statement on its tab', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'total_revenue', '1')
    w.vm.onCellChange('2026-01', 'bs_cash', '2')
    expect(w.vm.tabPendingCount('income')).toBe(1)
    expect(w.vm.tabPendingCount('balance')).toBe(1)
    expect(w.vm.tabPendingCount('cashflow')).toBe(0)
  })

  it('the Save button is not usable with nothing pending', async () => {
    const w = await open()
    expect(w.vm.pendingCount).toBe(0)
    await w.vm.saveAll()
    expect(window.axios.post).not.toHaveBeenCalled()
  })
})

describe('Save', () => {
  it('sends every unsaved actual with its month and line, to the actuals address', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'total_revenue', '1500')
    w.vm.onCellChange('2026-02', 'net_profit', '-20')
    await w.vm.saveAll()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toBe('/companies/4/financial-studies/6/results/actuals')
    expect(body.actuals).toEqual([
      { month: '2026-01', key: 'total_revenue', value: 1500, notes: null },
      { month: '2026-02', key: 'net_profit', value: -20, notes: null },
    ])
  })

  it('turns the unsaved cells into saved ones and says how many', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'total_revenue', '1500')
    await w.vm.saveAll()
    expect(w.vm.pendingCount).toBe(0)
    expect(w.vm.hasSaved('2026-01', 'total_revenue')).toBe(true)
    expect(w.vm.getCellValue('2026-01', 'total_revenue')).toBe(1500)
    expect(w.vm.savedMsg).toBe('1 value saved')
  })

  it('says "values" for more than one', async () => {
    const w = await open()
    w.vm.onCellChange('2026-01', 'a', '1')
    w.vm.onCellChange('2026-01', 'b', '2')
    await w.vm.saveAll()
    expect(w.vm.savedMsg).toBe('2 values saved')
  })

  it('removes the message after a few seconds', async () => {
    const w = await open()
    vi.useFakeTimers()
    w.vm.onCellChange('2026-01', 'a', '1')
    await w.vm.saveAll()
    expect(w.vm.savedMsg).not.toBe('')
    vi.advanceTimersByTime(3600)
    expect(w.vm.savedMsg).toBe('')
  })

  it('keeps the unsaved cells and shows the server message when saving fails', async () => {
    http.post.mockImplementation(() => serverRefuses({ message: 'Month is locked.' }, 500))
    const w = await open()
    w.vm.onCellChange('2026-01', 'a', '1')
    await w.vm.saveAll()
    expect(w.vm.errorMsg).toBe('Month is locked.')
    expect(w.vm.pendingCount).toBe(1)
    expect(w.vm.savedMsg).toBe('')
    expect(w.vm.saving).toBe(false)
  })

  it('shows a plain message when the server cannot be reached', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('network')))
    const w = await open()
    w.vm.onCellChange('2026-01', 'a', '1')
    await w.vm.saveAll()
    expect(w.vm.errorMsg).toBe('Save failed — please try again.')
  })

  it('does not send a second save while the first is running', async () => {
    http.post.mockImplementation(() => new Promise(() => {}))
    const w = await open()
    w.vm.onCellChange('2026-01', 'a', '1')
    w.vm.saveAll()
    await w.vm.saveAll()
    expect(http.post).toHaveBeenCalledTimes(1)
    expect(w.vm.saving).toBe(true)
  })
})

describe('the statements', () => {
  it('open on the Income Statement and offer three tabs', async () => {
    const w = await open()
    expect(w.vm.activeTab).toBe('income')
    expect(w.vm.tabs.map((t) => t.key)).toEqual(['income', 'balance', 'cashflow'])
  })

  it('switching tab shows the rows of that statement', async () => {
    const w = await open()
    const income = keysOf(w.vm.activeRows)
    await button(w, 'Balance Sheet').trigger('click')
    expect(keysOf(w.vm.activeRows)).not.toEqual(income)
    expect(keysOf(w.vm.activeRows)).toContain('bs_cash')
  })

  it('writes a month as "Mon YYYY"', async () => {
    const w = await open()
    expect(w.vm.formatMonth('2026-03')).toBe('Mar 2026')
    expect(w.vm.formatMonth('')).toBe('')
    expect(text(w)).toContain('Jan 2026')
  })

  it('turns a cost centre name into a plain key', async () => {
    const w = await open()
    expect(w.vm.ccKey('Cost of Service')).toBe('cost_of_service')
    expect(w.vm.ccKey('  Head Office / IT ')).toBe('head_office_it')
    expect(w.vm.ccKey(null)).toBe('')
  })
})

describe('the income statement rows', () => {
  it('has one detail row for each stream, and leaves Securitization out of the stream lists', async () => {
    const w = await open({ revenueStreams: ['leasing', 'sukuk', 'securitization'] })
    const k = keysOf(w.vm.allRows.income)
    expect(k).toEqual(expect.arrayContaining(['leasing_accrued_revenue', 'sukuk_accrued_revenue', 'leasing_ecl_provision', 'accrued_revenue', 'ecl_provision']))
    expect(k).not.toContain('securitization_accrued_revenue')
  })

  it('shows ODA funding cost only for the products that use an ODA', async () => {
    expect(keysOf((await open({ revenueStreams: ['leasing'] })).vm.allRows.income)).not.toContain('oda_funding_cost')
    const w = await open({ revenueStreams: ['leasing', 'direct_factoring', 'micro_finance'] })
    const k = keysOf(w.vm.allRows.income)
    expect(k).toContain('oda_funding_cost')
    expect(k).toContain('direct_factoring_oda_funding_cost')
    expect(k).not.toContain('leasing_oda_funding_cost')
  })

  // round 3, as the results page: the ODA group whenever a stream draws on the ODA, a line for direct factoring and
  // microfinance only; a sukuk bought has its custody fee, its distributions received, and its purchase and maturity
  // as investing cash flows (not an operating disbursement)
  it('has the round 3 sukuk and ODA rows', async () => {
    const cf = keysOf((await open({ revenueStreams: ['consumer_finance'] })).vm.allRows.income)
    expect(cf).toContain('oda_funding_cost')
    expect(cf).not.toContain('consumer_finance_oda_funding_cost')
    const w = await open({ revenueStreams: ['sukuk'] })
    expect(keysOf(w.vm.allRows.income)).toEqual(expect.arrayContaining(['sukuk_custody_fee', 'oda_funding_cost']))
    const cash = keysOf(w.vm.allRows.cashflow)
    expect(cash).toEqual(expect.arrayContaining(['cf_sukuk_purchase', 'cf_sukuk_matured', 'cf_sukuk_custody_fee_paid', 'cf_oda_received_sukuk', 'cf_collection_sukuk']))
    expect(cash).not.toContain('cf_disbursement_sukuk')
  })

  it('shows the Microfinance Setup Fees on their own row, only for a Microfinance study', async () => {
    expect(keysOf((await open({ revenueStreams: ['micro_finance'] })).vm.allRows.income)).toContain('micro_finance_setup_fee_income')
    expect(keysOf((await open({ revenueStreams: ['leasing'] })).vm.allRows.income)).not.toContain('micro_finance_setup_fee_income')
  })

  it('adds a row for every expense line the study has', async () => {
    const w = await open({ expenseLines: [{ key: 'expense_7', label: 'Rent', category: 'Premises' }] })
    expect(JSON.stringify(w.vm.allRows.income)).toContain('Rent')
  })

  it('splits manpower lines into cost-of-service and operating by cost centre', async () => {
    const lines = [{ key: 'manpower_dept_1', dept_name: 'Collections', cost_center: 'Cost of Service' }, { key: 'manpower_dept_2', dept_name: 'Finance', cost_center: 'Head Office' }]
    const w = await open({ manpowerDeptLines: lines })
    const rows = w.vm.allRows.income
    const idx = (label) => rows.findIndex((r) => (r.label ?? '').includes(label))
    expect(idx('Collections')).toBeGreaterThan(-1)
    expect(idx('Finance')).toBeGreaterThan(-1)
    expect(idx('Collections')).toBeLessThan(idx('Finance'))
  })
})

describe('the balance sheet and cash flow rows', () => {
  it('balance sheet: has one row per stream portfolio and the four profit distribution payables', async () => {
    const w = await open({ revenueStreams: ['leasing', 'sukuk'] })
    const k = keysOf(w.vm.allRows.balance)
    expect(k).toEqual(expect.arrayContaining(['bs_portfolio_leasing', 'bs_portfolio_sukuk', 'bs_employee_profit_share_payable', 'bs_shareholders_first_div_payable', 'bs_board_profit_share_payable', 'bs_shareholders_div_payable']))
  })

  it('cash flow: has the four profit distribution payments', async () => {
    const w = await open()
    expect(keysOf(w.vm.allRows.cashflow)).toEqual(expect.arrayContaining(['cf_employee_profit_share_paid', 'cf_shareholders_first_div_paid', 'cf_board_profit_share_paid', 'cf_shareholders_div_paid']))
  })

  it('cash flow: names Direct Factoring collections as face value and its disbursement as net of discount fee', async () => {
    const w = await open({ revenueStreams: ['direct_factoring', 'leasing'] })
    const labels = w.vm.allRows.cashflow.map((r) => r.label ?? '')
    expect(labels).toContain('  Direct Factoring Collection (Face Value)')
    expect(labels).toContain('  Direct Factoring Disbursement (Net of Discount Fee)')
    expect(labels).toContain('  Leasing Collection (Principal + Interest)')
  })

  it('cash flow: Securitization adds its four sale lines', async () => {
    const without = keysOf((await open()).vm.allRows.cashflow)
    const withSec = keysOf((await open({ revenueStreams: ['leasing', 'securitization'] })).vm.allRows.cashflow)
    for (const k of ['cf_securitization_npv', 'cf_securitization_mtl_principal', 'cf_securitization_settlement', 'cf_securitization_expense']) {
      expect(withSec).toContain(k)
      expect(without).not.toContain(k)
    }
  })
})

describe('the stream toggles', () => {
  it('open and close one group', async () => {
    const w = await open()
    w.vm.toggleStream('sg_interest')
    expect(w.vm.expandedStreams.sg_interest).toBe(true)
    w.vm.toggleStream('sg_interest')
    expect(w.vm.expandedStreams.sg_interest).toBe(false)
  })

  it('Expand All opens the five groups and Collapse All closes them', async () => {
    const w = await open()
    w.vm.expandAll = true
    w.vm.syncExpand()
    expect(['sg_interest', 'sg_admin_fee', 'sg_bank_cost', 'sg_oda_cost', 'sg_ecl'].every((k) => w.vm.expandedStreams[k])).toBe(true)
    w.vm.expandAll = false
    w.vm.syncExpand()
    expect(Object.values(w.vm.expandedStreams).some(Boolean)).toBe(false)
  })
})

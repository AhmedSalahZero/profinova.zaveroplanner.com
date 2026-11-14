// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Breakeven page (Expense analysis)
//  Location: tests/js/analysis/Breakeven.test.js
//
//  The status (healthy / caution / at risk) from the breakeven percentage,
//  the fixed / variable shares, the Fixed / Variable filter, the per-category
//  summary, what is sent on Calculate, the "N/A" wording, and failures.
//  (The breakeven maths itself is on the server: tested in the PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, text, button, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const ITEMS = [
  { category: 'Salaries', item: 'Basic', total: 500, nature: 'fixed', correlation: 0.1 },
  { category: 'Salaries', item: 'Overtime', total: 100, nature: 'variable', correlation: 0.9 },
  { category: 'Marketing', item: 'Ads', total: 250, nature: 'variable', correlation: 0.8 },
  { category: 'Rent', item: 'Office', total: 150, nature: 'fixed', correlation: 0 },
]
const RESULT = { items: ITEMS, fixed_total: 650, variable_total: 350, total_expense: 1000, total_revenue: 2000, cm_ratio: 82.5, breakeven_revenue: 787.88, breakeven_pct: 39.4, safety_margin: 1212.12, safety_margin_pct: 60.6 }
const open = (extra = {}) => openPage('ExpenseAnalysis/Breakeven.vue', { props: { company: { id: 4, name: 'Nile' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31', hasRevenues: true, ...extra } })
const withResult = async (r = RESULT, extra = {}) => { const w = await open(extra); w.vm.result = r; await nextTick(); return w }

beforeEach(() => { resetInertia(); resetHttp({ data: RESULT }); vi.spyOn(console, 'error').mockImplementation(() => {}) })

describe('the dates', () => {
  it('start on the default period', async () => {
    const w = await open()
    expect([w.vm.dateFrom, w.vm.dateTo]).toEqual(['2026-01-01', '2026-03-31'])
  })

  it('fall back to the whole period of the data, then to empty', async () => {
    const w = await open({ defaultFrom: undefined, defaultTo: undefined })
    expect([w.vm.dateFrom, w.vm.dateTo]).toEqual(['2025-01-01', '2026-12-31'])
    const none = await open({ defaultFrom: undefined, defaultTo: undefined, minDate: undefined, maxDate: undefined })
    expect([none.vm.dateFrom, none.vm.dateTo]).toEqual(['', ''])
  })
})

describe('the status', () => {
  it.each([[0, 'healthy'], [39.4, 'healthy'], [80, 'healthy'], [80.1, 'caution'], [100, 'caution'], [100.1, 'at_risk'], [250, 'at_risk']])(
    'a breakeven of %s%% of revenue is %s', async (pct, status) => {
      const w = await withResult({ ...RESULT, breakeven_pct: pct })
      expect(w.vm.breakEvenStatus).toBe(status)
    })

  it('there is no status before a calculation', async () => {
    const w = await open()
    expect(w.vm.breakEvenStatus).toBe('healthy')
    expect(w.vm.result).toBeNull()
  })

  it('is NOT healthy when the business can never break even (variable costs eat all the revenue)', async () => {
    const w = await withResult({ ...RESULT, total_revenue: 300, variable_total: 350, cm_ratio: -16.67, breakeven_revenue: null, breakeven_pct: null, safety_margin: null, safety_margin_pct: null })
    expect(w.vm.breakEvenStatus).toBe('at_risk')
    expect(text(w)).not.toContain('Healthy')
  })

  it('is NOT healthy when there is no revenue but there are expenses', async () => {
    const w = await withResult({ ...RESULT, total_revenue: 0, cm_ratio: null, breakeven_revenue: null, breakeven_pct: null, safety_margin: null, safety_margin_pct: null })
    expect(w.vm.breakEvenStatus).toBe('at_risk')
  })

  it('shows its wording on the page', async () => {
    expect(text(await withResult({ ...RESULT, breakeven_pct: 50 }))).toContain('Healthy')
    expect(text(await withResult({ ...RESULT, breakeven_pct: 90 }))).toContain('Caution')
  })
})

describe('the shares', () => {
  it('fixed and variable are a share of the expenses, rounded', async () => {
    const w = await withResult()
    expect([w.vm.fixedPct, w.vm.variablePct]).toEqual([65, 35])
  })

  it('and a share of the revenue', async () => {
    const w = await withResult()
    expect([w.vm.fixedPctOfRev, w.vm.variablePctOfRev]).toEqual([33, 18])
  })

  it('are zero, not an error, when there are no expenses or no revenue', async () => {
    const w = await withResult({ ...RESULT, total_expense: 0, total_revenue: 0 })
    expect([w.vm.fixedPct, w.vm.variablePct, w.vm.fixedPctOfRev, w.vm.variablePctOfRev]).toEqual([0, 0, 0, 0])
  })

  it('are zero before a calculation', async () => {
    const w = await open()
    expect([w.vm.fixedPct, w.vm.fixedPctOfRev, w.vm.fixedCount, w.vm.variableCount]).toEqual([0, 0, 0, 0])
  })

  it('count the fixed and the variable items', async () => {
    const w = await withResult()
    expect([w.vm.fixedCount, w.vm.variableCount]).toEqual([2, 2])
  })
})

describe('the Fixed / Variable filter', () => {
  it('starts on All', async () => {
    const w = await withResult()
    expect(w.vm.filterNature).toBe('all')
    expect(w.vm.filteredItems).toHaveLength(4)
  })

  it('Fixed keeps only the fixed items, Variable only the variable ones', async () => {
    const w = await withResult()
    await button(w, 'Fixed').trigger('click')
    expect(w.vm.filteredItems.map((i) => i.item)).toEqual(['Basic', 'Office'])
    await button(w, 'Variable').trigger('click')
    expect(w.vm.filteredItems.map((i) => i.item)).toEqual(['Overtime', 'Ads'])
    await button(w, 'All').trigger('click')
    expect(w.vm.filteredItems).toHaveLength(4)
  })

  it('shows nothing before a calculation', async () => {
    expect((await open()).vm.filteredItems).toEqual([])
  })
})

describe('the category summary', () => {
  it('adds each category\'s fixed and variable cost, biggest category first', async () => {
    const w = await withResult()
    expect(w.vm.categorySummary).toEqual([
      { category: 'Salaries', fixed: 500, variable: 100, total: 600 },
      { category: 'Marketing', fixed: 0, variable: 250, total: 250 },
      { category: 'Rent', fixed: 150, variable: 0, total: 150 },
    ])
  })

  it('is empty before a calculation', async () => {
    expect((await open()).vm.categorySummary).toEqual([])
  })
})

describe('Calculate', () => {
  it('sends the dates to the breakeven address of this company', async () => {
    const w = await open()
    await w.vm.calculate()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toBe('/companies/4/expenses/breakeven/calculate')
    expect(body).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
  })

  it('shows the answer and goes back to the All filter', async () => {
    const w = await open()
    w.vm.filterNature = 'fixed'
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(w.vm.result.total_revenue).toBe(2000)
    expect(w.vm.filterNature).toBe('all')
    expect(w.vm.loading).toBe(false)
    expect(text(w)).toContain('788')
  })

  it('is busy while waiting, with the old answer cleared', async () => {
    const w = await withResult()
    http.post.mockImplementation(() => new Promise(() => {}))
    w.vm.calculate()
    expect(w.vm.loading).toBe(true)
    expect(w.vm.result).toBeNull()
    await nextTick()
    expect(button(w, 'Calculat').attributes('disabled')).toBeDefined()
  })

  it('stays usable when the server refuses', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('x')))
    const w = await open()
    await w.vm.calculate()
    expect(w.vm.result).toBeNull()
    expect(w.vm.loading).toBe(false)
  })

  it('follows the dates the user types', async () => {
    const w = await open()
    w.vm.dateFrom = '2025-06-01'
    w.vm.dateTo = '2025-12-31'
    await w.vm.calculate()
    expect(http.post.mock.calls[0][1]).toEqual({ date_from: '2025-06-01', date_to: '2025-12-31' })
  })
})

describe('what is shown', () => {
  it('warns when the company has no revenue data to compare with', async () => {
    const w = await open({ hasRevenues: false })
    expect(text(w).toLowerCase()).toContain('revenue')
    expect(w.problems).toEqual([])
  })

  it('writes the key figures with separators', async () => {
    const w = await withResult()
    for (const t of ['2,000', '650', '350']) expect(text(w)).toContain(t)
  })

  it('writes N/A when there is no contribution margin or breakeven', async () => {
    const w = await withResult({ ...RESULT, cm_ratio: null, breakeven_revenue: null, breakeven_pct: null, safety_margin: null, safety_margin_pct: null })
    expect(text(w)).toContain('N/A')
    expect(w.problems).toEqual([])
  })

  it('writes figures with separators and a dash for nothing', async () => {
    const w = await open()
    expect(w.vm.fmt(1234567.8)).toBe('1,234,568')
    expect(w.vm.fmt(null)).toBe('—')
    expect(w.vm.fmt(undefined)).toBe('—')
    expect(w.vm.fmt(0)).toBe('0')
  })
})

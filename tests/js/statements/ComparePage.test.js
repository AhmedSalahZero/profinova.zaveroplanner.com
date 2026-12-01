// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Compare Statements page
//  Location: tests/js/statements/ComparePage.test.js
//
//  Monthly / Year-vs-Year / Custom modes, the year pickers and what a change
//  asks the server for, expand / collapse of sections, common-size %, the
//  year-on-year and year-to-date changes, cost-aware colours, the summary
//  cards, and the 17 NBFS ratios with their wording and colours.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text, button } from '../helpers/behaviour.js'

beforeEach(() => resetInertia())

const ROWS = [
  { key: 'sales_revenue', label: 'Sales Revenue', statement_type: 'income', is_computed: false, line_item_labels: ['Interest income', 'Fees'] },
  { key: 'cogs', label: 'COGS', statement_type: 'income', is_computed: false, line_item_labels: ['Funding cost'] },
  { key: 'gross_profit', label: 'Gross Profit', statement_type: 'income', is_computed: true, line_item_labels: [] },
  { key: 'total_assets', label: 'Total Assets', statement_type: 'balance_sheet', is_computed: true, line_item_labels: [] },
  { key: 'cash_banks', label: 'Cash & Banks', statement_type: 'balance_sheet', is_computed: false, line_item_labels: ['Main account'] },
  { key: 'operating', label: 'Operating', statement_type: 'cashflow', is_computed: false, line_item_labels: [] },
]
const col = (label, totals, line_items = {}, extra = {}) => ({ id: label, label, totals, line_items, ...extra })
const COLUMNS = [
  col('Jan 2026', { sales_revenue: 1000, cogs: 400, gross_profit: 600, total_assets: 5000, cash_banks: 500 }, { sales_revenue: { 'Interest income': 800, Fees: 200 } }),
  col('Feb 2026', { sales_revenue: 0, cogs: 0, gross_profit: 0, total_assets: 0 }),
]
const open = (extra = {}) => openPage('FinancialStatements/Compare.vue', { props: { company: { id: 4, name: 'Nile' }, mode: 'monthly', rows: ROWS, columns: COLUMNS, columnsA: [], columnsB: [], yearA: 2026, yearB: 2025, availableYears: [2024, 2025, 2026], ...extra } })

describe('the starting position', () => {
  it('starts on the mode and years the server sent, on the income statement', async () => {
    const w = await open()
    expect([w.vm.currentMode, w.vm.selectedYearA, w.vm.selectedYearB, w.vm.activeTab]).toEqual(['monthly', 2026, 2025, 'income'])
    expect([w.vm.showCommonSize, w.vm.showPctChange]).toEqual([false, true])
  })

  it('picks the two latest years when the server sent none', async () => {
    const w = await open({ yearA: undefined, yearB: undefined })
    expect([w.vm.selectedYearA, w.vm.selectedYearB]).toEqual([2026, 2025])
  })

  it('with a single year available uses it for both', async () => {
    const w = await open({ yearA: undefined, yearB: undefined, availableYears: [2026] })
    expect([w.vm.selectedYearA, w.vm.selectedYearB]).toEqual([2026, 2026])
  })

  it('offers three modes and four statements', async () => {
    const w = await open()
    expect(w.vm.modes.map((m) => m.key)).toEqual(['monthly', 'yoy', 'custom'])
    expect(w.vm.statementTabs.map((t) => t.key)).toEqual(['income', 'balance_sheet', 'cashflow', 'ratios'])
  })

  it('the custom mode shows the columns the server sent, from A or from columns', async () => {
    expect((await open({ columnsA: [col('X', {})] })).vm.customColumns.map((c) => c.label)).toEqual(['X'])
    expect((await open({ columnsA: [] })).vm.customColumns.map((c) => c.label)).toEqual(['Jan 2026', 'Feb 2026'])
  })
})

describe('the statements and their sections', () => {
  it('shows only the rows of the chosen statement', async () => {
    const w = await open()
    expect(w.vm.filteredRows.map((r) => r.key)).toEqual(['sales_revenue', 'cogs', 'gross_profit'])
    w.vm.setTab('balance_sheet')
    expect(w.vm.filteredRows.map((r) => r.key)).toEqual(['total_assets', 'cash_banks'])
    w.vm.setTab('ratios')
    expect(w.vm.filteredRows).toEqual([])
  })

  it('starts with every section collapsed', async () => {
    expect((await open()).vm.expandedSections.size).toBe(0)
  })

  it('a section opens and closes', async () => {
    const w = await open()
    w.vm.toggleSection('sales_revenue')
    expect(w.vm.expandedSections.has('sales_revenue')).toBe(true)
    w.vm.toggleSection('sales_revenue')
    expect(w.vm.expandedSections.has('sales_revenue')).toBe(false)
  })

  it('Expand all opens only the sections that have line items and are not computed, and Collapse all closes them', async () => {
    const w = await open()
    expect(w.vm.allExpanded).toBe(false)
    w.vm.toggleAllSections()
    expect([...w.vm.expandedSections]).toEqual(['sales_revenue', 'cogs'])
    expect(w.vm.allExpanded).toBe(true)
    w.vm.toggleAllSections()
    expect(w.vm.expandedSections.size).toBe(0)
  })

  it('"all expanded" is false when nothing can be expanded', async () => {
    const w = await open()
    w.vm.setTab('cashflow')
    expect(w.vm.allExpanded).toBe(false)
  })

  it('changing statement closes the open sections', async () => {
    const w = await open()
    w.vm.toggleSection('cogs')
    await button(w, 'Balance Sheet').trigger('click')
    expect(w.vm.activeTab).toBe('balance_sheet')
    expect(w.vm.expandedSections.size).toBe(0)
  })
})

describe('changing the mode or the years', () => {
  it('Custom stays on the page', async () => {
    const w = await open()
    w.vm.switchMode('custom')
    expect(w.vm.currentMode).toBe('custom')
    expect(inertia.router.visit).not.toHaveBeenCalled()
  })

  it('Monthly asks the server for monthly columns of year A', async () => {
    const w = await open({ mode: 'yoy' })
    w.vm.switchMode('monthly')
    const [url, options] = inertia.router.visit.mock.calls[0]
    expect(url).toBe('/companies/4/financial-statements/compare?mode=monthly&year_a=2026')
    expect(options).toEqual({ preserveState: false, preserveScroll: true })
  })

  it('Year vs Year asks for both years', async () => {
    const w = await open()
    w.vm.switchMode('yoy')
    expect(inertia.router.visit.mock.calls[0][0]).toBe('/companies/4/financial-statements/compare?mode=yoy&year_a=2026&year_b=2025')
  })

  it('changing a year reloads with the new year', async () => {
    const w = await open({ mode: 'yoy' })
    w.vm.selectedYearB = 2024
    w.vm.reloadData()
    expect(inertia.router.visit.mock.calls[0][0]).toContain('year_b=2024')
  })

  it('switching mode closes the open sections', async () => {
    const w = await open()
    w.vm.toggleSection('cogs')
    w.vm.switchMode('custom')
    expect(w.vm.expandedSections.size).toBe(0)
  })

  it('leaves year B out of a monthly request', async () => {
    const w = await open()
    w.vm.reloadData()
    expect(inertia.router.visit.mock.calls[0][0]).not.toContain('year_b')
  })
})

describe('reading values and common-size', () => {
  it('reads a total and a line item, zero when missing', async () => {
    const w = await open()
    expect(w.vm.getVal(COLUMNS[0], 'cogs')).toBe(400)
    expect(w.vm.getVal(COLUMNS[0], 'nothing')).toBe(0)
    expect(w.vm.getVal(undefined, 'cogs')).toBe(0)
    expect(w.vm.getLineItemVal(COLUMNS[0], 'sales_revenue', 'Fees')).toBe(200)
    expect(w.vm.getLineItemVal(COLUMNS[0], 'sales_revenue', 'Nothing')).toBe(0)
  })

  it('the income statement is shown as a share of sales revenue, the balance sheet of total assets', async () => {
    const w = await open()
    expect(w.vm.commonSizePct(COLUMNS[0], ROWS[1])).toBe('40.0')
    expect(w.vm.commonSizePct(COLUMNS[0], ROWS[4])).toBe('10.0')
  })

  it('there is no share without a base, and none for the cash flow', async () => {
    const w = await open()
    expect(w.vm.commonSizePct(COLUMNS[1], ROWS[1])).toBe('—')
    expect(w.vm.commonSizePct(COLUMNS[0], ROWS[5])).toBe('—')
  })

  it('the base of each statement', async () => {
    const w = await open()
    expect(w.vm.getCommonBase(COLUMNS[0], 'income')).toBe(1000)
    expect(w.vm.getCommonBase(COLUMNS[0], 'balance_sheet')).toBe(5000)
    expect(w.vm.getCommonBase(COLUMNS[0], 'cashflow')).toBe(0)
  })
})

describe('year against year', () => {
  const A = [col('Jan 2026', { sales_revenue: 1200, net_profit: 300 }, { sales_revenue: { Fees: 50 } }, { col_type: 'month', month_num: 1 }), col('Mar 2026', { sales_revenue: 1500 }, {}, { col_type: 'month', month_num: 3 }), col('YTD 2026', { sales_revenue: 2700, gross_profit: 1000, ebitda: 800, net_profit: 600 }, { sales_revenue: { Fees: 70 } }, { col_type: 'ytd' })]
  const B = [col('Jan 2025', { sales_revenue: 1000, net_profit: 200 }, {}, { col_type: 'month', month_num: 1 }), col('Feb 2025', { sales_revenue: 900 }, {}, { col_type: 'month', month_num: 2 }), col('YTD 2025', { sales_revenue: 2000, gross_profit: 1000, ebitda: 500, net_profit: 0 }, { sales_revenue: { Fees: 40 } }, { col_type: 'ytd' })]
  const yoy = () => open({ mode: 'yoy', columnsA: A, columnsB: B })

  it('lists every month either year has, in order', async () => {
    const w = await yoy()
    expect(w.vm.yoyMonths).toEqual([1, 2, 3])
  })

  it('finds a month of each year, zero when a year lacks it', async () => {
    const w = await yoy()
    expect(w.vm.yoyGetVal(1, 'A', 'sales_revenue')).toBe(1200)
    expect(w.vm.yoyGetVal(1, 'B', 'sales_revenue')).toBe(1000)
    expect(w.vm.yoyGetVal(2, 'A', 'sales_revenue')).toBe(0)
    expect(w.vm.yoyGetLineItemVal(1, 'A', 'sales_revenue', 'Fees')).toBe(50)
    expect(w.vm.yoyGetLineItemVal(9, 'A', 'sales_revenue', 'Fees')).toBe(0)
  })

  it('the change is measured from year B (the earlier) to year A', async () => {
    const w = await yoy()
    expect(w.vm.yoyPct(1, { key: 'sales_revenue' })).toBe(20)
  })

  it('a month the earlier year did not have shows no change', async () => {
    const w = await yoy()
    expect(w.vm.yoyPct(3, { key: 'sales_revenue' })).toBe(0)
  })

  it('the year-to-date column of each year', async () => {
    const w = await yoy()
    expect(w.vm.ytdVal('A', 'sales_revenue')).toBe(2700)
    expect(w.vm.ytdVal('B', 'sales_revenue')).toBe(2000)
    expect(w.vm.ytdLineItemVal('A', 'sales_revenue', 'Fees')).toBe(70)
    expect(w.vm.ytdPct({ key: 'sales_revenue' })).toBe(35)
  })

  it('compares a statement only with one of the same months: a quarter is not the January of the other year', async () => {
    const quarter = col('Jan 2025', { sales_revenue: 3000 }, {}, { col_type: 'month', month_num: 1, month_to: 3 })
    const month = (n, revenue) => col('M', { sales_revenue: revenue }, {}, { col_type: 'month', month_num: n, month_to: n })
    const w = await open({ mode: 'yoy', columnsA: [month(1, 1000), month(10, 5)], columnsB: [quarter, month(2, 7)] })
    expect(w.vm.yoyMonths).toEqual([1, '1-3', 2, 10])
    expect([w.vm.yoyGetVal(1, 'A', 'sales_revenue'), w.vm.yoyGetVal(1, 'B', 'sales_revenue'), w.vm.yoyGetVal('1-3', 'B', 'sales_revenue')]).toEqual([1000, 0, 3000])
    expect([w.vm.monthName('1-3'), w.vm.monthName(2)]).toEqual(['Jan–Mar', 'Feb'])
    expect(text(w)).toContain('Jan–Mar')
    expect(text(w)).not.toContain('-66.7%')
  })

  it('shows the year to date of the months both years have, and says so', async () => {
    const part = (revenue) => ({ totals: { sales_revenue: revenue }, line_items: { sales_revenue: { Fees: revenue / 10 } } })
    const head = (w) => w.find('thead th.cmp-ytd').text()
    const w = await open({ mode: 'yoy', columnsA: A, columnsB: B, yoyYtd: { a: part(2100), b: part(2000), months: 'some' } })
    expect(head(w)).toBe('YTD (same months)')
    expect([w.vm.ytdVal('A', 'sales_revenue'), w.vm.ytdVal('B', 'sales_revenue'), w.vm.ytdPct({ key: 'sales_revenue' })]).toEqual([2100, 2000, 5])
    expect(w.vm.yoySummaryKpis[0]).toMatchObject({ valueA: '2,100', valueB: '2,000', pct: '5.0' })
    w.vm.switchMode('custom')
    expect(w.vm.customColumns.find((c) => c.col_type === 'ytd').totals.sales_revenue).toBe(2700)
    expect(head(await open({ mode: 'yoy', columnsA: A, columnsB: B, yoyYtd: { a: part(1), b: part(1), months: 'all' } }))).toBe('Full YTD')
    expect(head(await yoy())).toBe('Full YTD')
  })

  it('says that two years with no month in common have no year to date', async () => {
    const w = await open({ mode: 'yoy', columnsA: A, columnsB: B, yoyYtd: { a: null, b: null, months: 'none' } })
    expect(w.find('thead th.cmp-ytd').text()).toBe('YTD')
    expect(w.vm.yoySummaryKpis).toEqual([])
    expect(text(w)).toContain('have no month in common')
    expect(text(await yoy())).not.toContain('have no month in common')
  })

  it('without year-to-date columns everything is zero', async () => {
    const w = await open({ mode: 'yoy', columnsA: [], columnsB: [] })
    expect(w.vm.ytdVal('A', 'sales_revenue')).toBe(0)
    expect(w.vm.yoyMonths).toEqual([])
  })

  it('shows four summary cards for the year to date, with the change and its direction', async () => {
    const w = await yoy()
    const cards = w.vm.yoySummaryKpis
    expect(cards.map((c) => c.label)).toEqual(['Revenue YTD', 'Gross Profit YTD', 'EBITDA YTD', 'Net Profit YTD'])
    expect(cards[0]).toMatchObject({ valueA: '2,700', valueB: '2,000', pct: '35.0', positive: true })
    expect(cards[1]).toMatchObject({ pct: '0.0', positive: true })
    expect(cards[2]).toMatchObject({ pct: '60.0' })
  })

  it('a card for a year with no earlier figure shows a dash and no change', async () => {
    const w = await yoy()
    expect(w.vm.yoySummaryKpis[3]).toMatchObject({ valueA: '600', valueB: '—', pct: '0.0' })
  })

  it('leaves out a card the current year has no figure for', async () => {
    const w = await open({ mode: 'yoy', columnsA: [col('YTD', { sales_revenue: 10 }, {}, { col_type: 'ytd' })], columnsB: [] })
    expect(w.vm.yoySummaryKpis.map((c) => c.label)).toEqual(['Revenue YTD'])
  })

  it('a fall is negative', async () => {
    const w = await open({ mode: 'yoy', columnsA: [col('YTD', { sales_revenue: 500 }, {}, { col_type: 'ytd' })], columnsB: [col('YTD', { sales_revenue: 1000 }, {}, { col_type: 'ytd' })] })
    expect(w.vm.yoySummaryKpis[0]).toMatchObject({ pct: '50.0', positive: false })
  })
})

describe('the change and its colour', () => {
  it('the change is measured against the size of the earlier figure, so a loss that shrinks is an improvement', async () => {
    const w = await open()
    expect(w.vm.pctChange(100, 150)).toBe(50)
    expect(w.vm.pctChange(100, 50)).toBe(-50)
    expect(w.vm.pctChange(-100, -50)).toBe(50)
    expect(w.vm.pctChange(0, 50)).toBe(0)
  })

  it('more profit is green and less is red', async () => {
    const w = await open()
    // the colours are ZAVERO classes now: green is pos, red is neg
    expect(w.vm.changePctColor('net_profit', 10)).toBe('pos')
    expect(w.vm.changePctColor('net_profit', -10)).toBe('neg')
    expect(w.vm.changePctColor('net_profit', 0)).toBe('pos')
  })

  it.each(['cogs', 'marketing_expenses', 'ga_expenses', 'depreciation', 'taxes', 'funding_loans', 'lease_rent_liabilities', 'lt_bank_loans', 'other_lt_liabilities', 'other_creditors', 'total_liabilities'])(
    'a rise in %s (a cost or a liability) is red and a fall is green', async (key) => {
      const w = await open()
      expect(w.vm.changePctColor(key, 10)).toBe('neg')
      expect(w.vm.changePctColor(key, -10)).toBe('pos')
    })
})

describe('the ratios', () => {
  const T = { sales_revenue: 1000, gross_profit: 600, ebitda: 450, ebit: 400, net_profit: 200, total_assets: 5000, total_equity: 1000, total_liabilities: 4000, portfolio_performing: 3000, portfolio_non_performing: 500, finance_income_expense: -150, ecl_reserve: 70, funding_loans: 2800, cash_banks: 600, other_creditors: 300, marketing_expenses: 100, ga_expenses: 150, depreciation: 50 }
  const ratio = (w, key) => w.vm.ratioGroups.flatMap((g) => g.ratios).find((r) => r.key === key)
  const calc = async (key, totals = T) => { const w = await open(); return w.vm.calcRatio(ratio(w, key).fn, { totals }) }

  it('has five groups and twenty ratios', async () => {
    const w = await open()
    expect(w.vm.ratioGroups.map((g) => g.key)).toEqual(['profitability', 'portfolio', 'efficiency', 'liquidity', 'leverage'])
    expect(w.vm.ratioGroups.flatMap((g) => g.ratios)).toHaveLength(20)
  })

  it.each([
    ['gross_margin_pct', 60], ['ebitda_margin_pct', 45], ['net_margin_pct', 20], ['roa', 4], ['roe', 20],
    ['portfolio_yield', 1000 / 3500 * 100], ['nim', 600 / 3500 * 100], ['funding_cost_ratio', 15], ['ecl_coverage', 70 / 3500 * 100], ['portfolio_to_equity', 3.5], ['funding_ratio', 2800 / 3500 * 100],
    ['cost_income_ratio', 30], ['opex_ratio', 25], ['dep_revenue_ratio', 5],
    ['cash_to_st_liab', 2], ['liquid_assets_ratio', 12],
    ['debt_to_equity', 4], ['equity_ratio', 20], ['interest_coverage', 400 / 150], ['capital_adequacy', 1000 / 3500 * 100],
  ])('%s works out to %s', async (key, expected) => {
    expect(await calc(key)).toBeCloseTo(expected, 6)
  })

  it('a ratio with nothing to divide by is empty, never a division error', async () => {
    const w = await open()
    expect(w.vm.safeDiv(5, 0)).toBeNull()
    expect(w.vm.safeDiv(5, undefined)).toBeNull()
    expect(w.vm.safeDiv(10, 4)).toBe(2.5)
    for (const g of w.vm.ratioGroups) for (const r of g.ratios) expect(Number.isNaN(w.vm.calcRatio(r.fn, { totals: {} }) ?? 0)).toBe(false)
  })

  it('a column with no totals has no ratio', async () => {
    const w = await open()
    expect(w.vm.calcRatio(ratio(w, 'roe').fn, {})).toBeNull()
    expect(w.vm.calcRatio(ratio(w, 'roe').fn, null)).toBeNull()
  })

  it('writes a ratio as a percentage, a multiple, days, a number, or a dash', async () => {
    const w = await open()
    expect(w.vm.formatRatioVal(12.345, 'pct')).toBe('12.3%')
    expect(w.vm.formatRatioVal(2.345, 'x')).toBe('2.35x')
    expect(w.vm.formatRatioVal(44.6, 'days')).toBe('45d')
    expect(w.vm.formatRatioVal(1234.5, 'num')).toBe('1,235')
    expect(w.vm.formatRatioVal(1.234, 'other')).toBe('1.23')
    for (const bad of [null, undefined, NaN, Infinity]) expect(w.vm.formatRatioVal(bad, 'pct')).toBe('—')
  })

  // the same thresholds; the colours are ZAVERO classes now: strong (pos), moderate (t-amber), weak (neg)
  const E = 'pos', Y = 't-amber', R = 'neg'
  it.each([
    [15, true, 'pct', E], [14.9, true, 'pct', Y], [6, true, 'pct', Y], [5.9, true, 'pct', R],
    [40, false, 'pct', E], [40.1, false, 'pct', Y], [60, false, 'pct', Y], [60.1, false, 'pct', R],
    [1.5, true, 'x', E], [1.49, true, 'x', Y], [0.8, true, 'x', Y], [0.79, true, 'x', R],
    [4, false, 'x', E], [4.1, false, 'x', Y], [7, false, 'x', Y], [7.1, false, 'x', R],
    [50, true, 'num', ''], [5, true, 'days', ''], [null, true, 'pct', 'mute'], [NaN, false, 'x', 'mute'],
  ])('%s (higher better: %s, %s) is coloured %s', async (value, higher, fmt, colour) => {
    expect((await open()).vm.ratioColor(value, higher, fmt)).toBe(colour)
  })

  it('every group has a colour style, and an unknown one has none', async () => {
    const w = await open()
    for (const c of ['blue', 'emerald', 'orange', 'purple', 'red']) for (const t of ['header', 'badge', 'label']) expect(w.vm.groupColorClass(c, t)).toBeTruthy()
    expect(w.vm.groupColorClass('pink', 'header')).toBe('')
  })

  it('the ratio tab uses the custom columns in custom mode and column A otherwise', async () => {
    const custom = await open({ mode: 'custom', columnsA: [col('A1', {})], columns: [col('C1', {})] })
    expect(custom.vm.ratioColumns.map((c) => c.label)).toEqual(['A1'])
    const monthly = await open({ columnsA: [col('M1', {})] })
    expect(monthly.vm.ratioColumns.map((c) => c.label)).toEqual(['M1'])
    expect((await open({ columnsA: undefined })).vm.ratioColumns).toEqual([])
  })

  it('shows the ratios on the page', async () => {
    const w = await open({ columns: [col('Jan 2026', T)], columnsA: [col('Jan 2026', T)] })
    await button(w, 'Ratio Analysis').trigger('click')
    expect(text(w)).toContain('Profitability')
    expect(text(w)).toContain('60.0%')
  })
})

describe('small helpers', () => {
  it('names a month by its number', async () => {
    const w = await open()
    expect([w.vm.monthName(1), w.vm.monthName(12)]).toEqual(['Jan', 'Dec'])
  })

  it('writes figures with separators and a dash for zero or nothing', async () => {
    const w = await open()
    expect([w.vm.formatNum(1234567.8), w.vm.formatNum(0), w.vm.formatNum(null), w.vm.formatNum('2500')]).toEqual(['1,234,568', '—', '—', '2,500'])
  })
})

it('the legends keep <i> for their colour marks: it is an 18px box, text inside it spills out of the page', async () => {
  const w = await open()
  w.vm.setTab('ratios')
  await nextTick()
  expect(w.find('.cmp-leg-note').text()).toContain('Ratios requiring Balance Sheet data')
  expect(w.findAll('.chart-leg i').filter((i) => i.text()).map((i) => i.text())).toEqual([])
})

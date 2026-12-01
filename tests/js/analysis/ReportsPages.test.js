// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Reports pages
//  (Revenues, Sales, Expenses)
//  Location: tests/js/analysis/ReportsPages.test.js
//
//  Which choices appear for each report type, what is sent when a report is
//  run, how the answer is shown (share %, change %, expand / collapse), the
//  chart drawn for each type, the Excel download, and failures. Sales also has
//  the "ranking" report and the customer-nature / ranking popups.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, text, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const drawing = new Proxy(function () {}, { get: (_, k) => (k === 'canvas' ? document.createElement('canvas') : drawing), apply: () => drawing, set: () => true })
HTMLCanvasElement.prototype.getContext = () => drawing

const DIMENSIONS = { revenue_stream: 'Revenue Stream', product_category: 'Product Category', customer_name: 'Customer', branch: 'Branch', age_range: 'Age' }
const REPORT_TYPES = [
  { key: 'single_dimension', label: 'Single Dimension' }, { key: 'trend', label: 'Trend' }, { key: 'matrix', label: 'Matrix' },
  { key: 'period_comparison', label: 'Period Comparison' }, { key: 'two_factors_trend', label: 'Two Factors Trend' }, { key: 'ranking', label: 'Ranking' },
]
const ROWS = [{ label: 'Leasing', value: '600' }, { label: 'Sukuk', value: '300' }, { label: 'Other', value: '100' }]

beforeEach(() => {
  resetInertia(); resetHttp({ data: {} })
  window.Chart = vi.fn(function (ctx, config) { this.config = config; this.destroy = vi.fn() })
  URL.createObjectURL = vi.fn(() => 'blob:x'); URL.revokeObjectURL = vi.fn()
  vi.spyOn(console, 'error').mockImplementation(() => {})
})
afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks() })

const PAGES = [
  { name: 'Revenues', file: 'Revenues/Reports.vue', run: 'company.revenues.run-report', exportRoute: 'company.revenues.export-report', metrics: { interest_revenues_amount: 'Interest', admin_fees_revenues_amount: 'Admin Fees' }, firstMetric: 'interest_revenues_amount', fileName: (n, l, a, b) => `${n}_Revenues_${l}_${a}_${b}.xlsx` },
  { name: 'Sales', file: 'Sales/Reports.vue', run: 'company.sales.store-report', exportRoute: 'company.sales.export-report', metrics: { loan_amount: 'Loan Amount', loan_count: 'Count' }, firstMetric: 'loan_amount', fileName: (n, l, a, b) => `${n}_${l}_${a}_${b}.xlsx` },
]

describe.each(PAGES)('the $name Reports page', (cfg) => {
  const open = (extra = {}) => openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, hasData: true, fields: {}, dimensionFields: DIMENSIONS, metricFields: cfg.metrics, reportTypes: REPORT_TYPES, ...extra } })
  const choose = async (w, type) => { w.vm.params.report_type = type; await nextTick() }

  describe('the starting choices', () => {
    it('start with no report type chosen, a monthly period, and no dates', async () => {
      const w = await open()
      expect(w.vm.params).toMatchObject({ report_type: '', period: 'monthly', date_from: '', date_to: '', compare_from: '', compare_to: '' })
    })

    it('use the first metric and the first two dimensions the server offers', async () => {
      const w = await open()
      expect(w.vm.params.metric).toBe(cfg.firstMetric)
      expect(w.vm.params.dimension1).toBe('revenue_stream')
      expect(w.vm.params.dimension2).toBe('product_category')
    })

    it('fall back to standard choices when the server offers none', async () => {
      const w = await open({ dimensionFields: {}, metricFields: {} })
      expect(w.vm.params.metric).toBe(cfg.name === 'Revenues' ? 'interest_revenues_amount' : 'loan_amount')
      expect(w.vm.params.dimension2).toBe('product_category')
    })
  })

  describe('which choices appear for each report type', () => {
    it.each([
      ['single_dimension', { period: false, d1: true, d2: false }],
      ['trend', { period: true, d1: false, d2: false }],
      ['matrix', { period: false, d1: true, d2: true }],
      ['period_comparison', { period: false, d1: true, d2: false }],
      ['two_factors_trend', { period: true, d1: true, d2: true }],
    ])('%s', async (type, expected) => {
      const w = await open()
      await choose(w, type)
      expect([w.vm.showPeriodSelector, w.vm.showDimension1, w.vm.showDimension2]).toEqual([expected.period, expected.d1, expected.d2])
    })

    it('nothing extra appears before a report type is chosen', async () => {
      const w = await open()
      expect([w.vm.showPeriodSelector, w.vm.showDimension1, w.vm.showDimension2]).toEqual([false, false, false])
    })

    it('the dimension boxes are named for the report', async () => {
      const w = await open()
      await choose(w, 'matrix')
      expect([w.vm.dimension1Label, w.vm.dimension2Label]).toEqual(['Dimension 1 (Rows)', 'Dimension 2 (Columns)'])
      await choose(w, 'two_factors_trend')
      expect([w.vm.dimension1Label, w.vm.dimension2Label]).toEqual(['Factor 1 (Parent Rows)', 'Factor 2 (Sub Rows)'])
      await choose(w, 'single_dimension')
      expect([w.vm.dimension1Label, w.vm.dimension2Label]).toEqual(['Dimension', 'Dimension 2'])
    })

    it('the result is titled with the name of the report, or a general title', async () => {
      const w = await open()
      expect(w.vm.resultTitle).toBe('Report Results')
      await choose(w, 'trend')
      expect(w.vm.resultTitle).toBe('Trend')
    })
  })

  describe('running a report', () => {
    it('sends every choice to the report address of this company', async () => {
      http.post.mockImplementation(() => Promise.resolve({ data: { type: 'single_dimension', rows: ROWS } }))
      const w = await open()
      await choose(w, 'single_dimension')
      w.vm.params.date_from = '2026-01-01'
      w.vm.params.date_to = '2026-03-31'
      await w.vm.runReport()
      const [url, body] = http.post.mock.calls[0]
      expect(url).toContain(cfg.run)
      expect(body).toMatchObject({ report_type: 'single_dimension', date_from: '2026-01-01', date_to: '2026-03-31', metric: cfg.firstMetric, dimension1: 'revenue_stream' })
    })

    it('shows the result and stops the busy state', async () => {
      http.post.mockImplementation(() => Promise.resolve({ data: { type: 'single_dimension', rows: ROWS } }))
      const w = await open()
      await choose(w, 'single_dimension')
      await w.vm.runReport()
      expect(w.vm.result.rows).toHaveLength(3)
      expect(w.vm.running).toBe(false)
    })

    it('is busy while waiting, and the old result is cleared at once', async () => {
      const w = await open()
      w.vm.result = { type: 'single_dimension', rows: ROWS }
      http.post.mockImplementation(() => new Promise(() => {}))
      w.vm.runReport()
      expect(w.vm.running).toBe(true)
      expect(w.vm.result).toBeNull()
    })

    it('forgets which rows were expanded', async () => {
      const w = await open()
      w.vm.toggleExpand('Leasing')
      http.post.mockImplementation(() => Promise.resolve({ data: { type: 'matrix', rows: [] } }))
      await w.vm.runReport()
      expect(w.vm.expanded.size).toBe(0)
    })

    it('stays usable when the server refuses', async () => {
      http.post.mockImplementation(() => Promise.reject(new Error('422')))
      const w = await open()
      await w.vm.runReport()
      expect(w.vm.result).toBeNull()
      expect(w.vm.running).toBe(false)
    })
  })

  describe('reading the answer', () => {
    it('a share is the row over the total of all rows', async () => {
      const w = await open()
      expect(w.vm.getShare('600', ROWS)).toBe(60)
      expect(w.vm.getShare(100, ROWS)).toBe(10)
    })

    it('a share is zero, not an error, when the total is zero', async () => {
      const w = await open()
      expect(w.vm.getShare(5, [{ value: '0' }])).toBe(0)
      expect(w.vm.getShare(5, [])).toBe(0)
    })

    it('the change from one period to the next is a percentage, two decimals', async () => {
      const w = await open()
      const rows = [{ value: '200' }, { value: '250' }, { value: '125' }]
      expect(w.vm.getTrendChange(rows, 1)).toBe(25)
      expect(w.vm.getTrendChange(rows, 2)).toBe(-50)
    })

    it('there is no change for the first period or after a zero period', async () => {
      const w = await open()
      expect(w.vm.getTrendChange([{ value: '200' }], 0)).toBeNull()
      expect(w.vm.getTrendChange([{ value: '0' }, { value: '50' }], 1)).toBeNull()
    })

    it('writes figures with separators and no decimals, reading text numbers', async () => {
      const w = await open()
      expect(w.vm.fmt(1234567.8)).toBe('1,234,568')
      expect(w.vm.fmt('abc')).toBe('0')
      expect(w.vm.fmt('42')).toBe('42')
    })

    it('a parent row opens and closes', async () => {
      const w = await open()
      w.vm.toggleExpand('Leasing')
      expect(w.vm.expanded.has('Leasing')).toBe(true)
      w.vm.toggleExpand('Leasing')
      expect(w.vm.expanded.has('Leasing')).toBe(false)
    })
  })

  describe('the chart', () => {
    const show = async (w, result) => { w.vm.result = result; await tick(); await tick(); await new Promise((r) => setTimeout(r, 30)) }
    const config = () => window.Chart.mock.instances.at(-1).config

    if (cfg.name === 'Revenues') it('draws a chart for the five chart reports and not for others', async () => {
      const w = await open()
      for (const t of ['single_dimension', 'trend', 'matrix', 'period_comparison', 'two_factors_trend']) { w.vm.result = { type: t }; expect(w.vm.showChart).toBe(true) }
      w.vm.result = { type: 'ranking' }
      expect(w.vm.showChart).toBe(false)
      w.vm.result = null
      expect(!!w.vm.showChart).toBe(false)
    })

    it('single dimension: horizontal bars of at most 20 rows, one colour per row', async () => {
      const w = await open()
      await show(w, { type: 'single_dimension', rows: Array.from({ length: 25 }, (_, i) => ({ label: `R${i}`, value: String(i + 1) })) })
      expect(config().type).toBe('bar')
      expect(config().options.indexAxis).toBe('y')
      const { x, y } = config().options.scales
      expect(y.ticks.callback, 'the names run down the side: a number format there would show 0, 1, 2').toBeUndefined()
      expect(y.ticks.autoSkip, 'every name shows, not every second one').toBe(false)
      expect(w.find('.rp-tall canvas').exists(), 'room for 20 names').toBe(true)
      expect(x.ticks.callback(1234567.8)).toBe('1,234,568')
      expect(config().data.labels).toHaveLength(20)
      expect(config().data.datasets[0].data[0]).toBe(1)
    })

    it('trend: a line of the periods, named after the metric', async () => {
      const w = await open()
      await show(w, { type: 'trend', metric: cfg.firstMetric, rows: [{ period: '2026-01', value: '10' }, { period: '2026-02', value: '20' }] })
      expect(config().type).toBe('line')
      expect(config().data.labels).toEqual(['2026-01', '2026-02'])
      expect(config().data.datasets[0].label).toBe(cfg.metrics[cfg.firstMetric])
    })

    it('matrix: stacked bars, one series per column', async () => {
      const w = await open()
      await show(w, { type: 'matrix', columns: ['A', 'B'], rows: [{ label: 'Leasing', A: 5, B: 6 }] })
      expect(config().data.datasets.map((d) => d.label)).toEqual(['A', 'B'])
      expect(config().options.scales.x.stacked).toBe(true)
    })

    it('period comparison: two bars per row, labelled with the two periods', async () => {
      const w = await open()
      await show(w, { type: 'period_comparison', period1: { from: '2025-01-01', to: '2025-03-31' }, period2: { from: '2026-01-01', to: '2026-03-31' }, rows: [{ label: 'Leasing', period1: '10', period2: '15' }] })
      expect(config().data.datasets).toHaveLength(2)
      expect(config().data.datasets[0].label).toContain('2025-01-01')
      expect(config().data.datasets[1].data).toEqual([15])
    })

    it('two factors trend: one line per parent row, over the periods', async () => {
      const w = await open()
      await show(w, { type: 'two_factors_trend', periods: ['2026-01', '2026-02'], rows: [{ label: 'Leasing', cells: { '2026-01': { value: 5 } } }] })
      expect(config().type).toBe('line')
      expect(config().data.datasets[0].data).toEqual([5, 0])
    })

    it('removes the chart when the result is cleared', async () => {
      const w = await open()
      await show(w, { type: 'single_dimension', rows: ROWS })
      const chart = window.Chart.mock.instances.at(-1)
      w.vm.result = null
      await tick()
      expect(chart.destroy).toHaveBeenCalled()
    })
  })

  describe('Export to Excel', () => {
    it('sends the filled-in choices in the address, and leaves out the empty ones', async () => {
      http.get.mockImplementation(() => Promise.resolve({ data: new Blob(['x']) }))
      const w = await open()
      await choose(w, 'trend')
      w.vm.params.date_from = '2026-01-01'
      await w.vm.exportToExcel()
      const [url, options] = http.get.mock.calls[0]
      expect(url).toContain(cfg.exportRoute)
      expect(url).toContain('report_type=trend')
      expect(url).toContain('date_from=2026-01-01')
      expect(url).not.toContain('date_to=')
      expect(url).not.toContain('compare_from')
      expect(options).toEqual({ responseType: 'blob' })
    })

    it('saves a file named after the company, the report and the dates', async () => {
      http.get.mockImplementation(() => Promise.resolve({ data: new Blob(['x']) }))
      const names = []
      vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function () { names.push(this.download) })
      const w = await open()
      await choose(w, 'trend')
      Object.assign(w.vm.params, { date_from: '2026-01-01', date_to: '2026-03-31' })
      await w.vm.exportToExcel()
      expect(names).toEqual([cfg.fileName('Nile', 'Trend', '2026-01-01', '2026-03-31')])
      expect(URL.revokeObjectURL).toHaveBeenCalled()
      expect(w.vm.exporting).toBe(false)
    })

    it('stops being busy when the download fails', async () => {
      http.get.mockImplementation(() => Promise.reject(new Error('500')))
      const w = await open()
      await w.vm.exportToExcel()
      expect(w.vm.exporting).toBe(false)
    })
  })
})

describe('the Sales Reports extras', () => {
  const open = (extra = {}) => openPage('Sales/Reports.vue', { props: { company: { id: 4, name: 'Nile' }, hasData: true, fields: {}, dimensionFields: DIMENSIONS, metricFields: { loan_amount: 'Loan Amount' }, reportTypes: REPORT_TYPES, ...extra } })

  it('the ranking report offers only product-type fields to rank by', async () => {
    const w = await open()
    expect(Object.keys(w.vm.rankByFields)).toEqual(['revenue_stream', 'product_category', 'customer_name'])
    expect(w.vm.defaultRankDim).toBe('revenue_stream')
  })

  it('has its own label and shows the first dimension box', async () => {
    const w = await open()
    w.vm.params.report_type = 'ranking'
    await nextTick()
    expect(w.vm.showDimension1).toBe(true)
    expect(w.vm.dimension1Label).toBe('Rank By (Product/Category/Item)')
  })

  it('choosing Ranking switches the dimension to a rankable one, and choosing something else puts it back', async () => {
    const w = await open({ dimensionFields: { branch: 'Branch', product_category: 'Product Category' } })
    expect(w.vm.params.dimension1).toBe('branch')
    w.vm.params.report_type = 'ranking'
    await nextTick()
    expect(w.vm.params.dimension1).toBe('product_category')
    w.vm.params.report_type = 'single_dimension'
    await nextTick()
    expect(w.vm.params.dimension1).toBe('branch')
  })

  it('names and colours each customer nature, with a plain fallback', async () => {
    const w = await open()
    expect(w.vm.natureLabel('stop_reactivated')).toBe('Stop Reactivated')
    expect(w.vm.natureLabel('active')).toBe('Active (3+ yrs)')
    expect(w.vm.natureLabel('mystery')).toBe('mystery')
    expect(w.vm.natureText('dead')).toBe('tone-red')
    expect(w.vm.natureText('mystery')).toBe('')
    expect(w.vm.natureBg('new')).toContain('blue')
  })

  it('opens the customer-nature popup and the ranking popup', async () => {
    const w = await open()
    w.vm.openNaturePopup({ label: 'new', customers: [] })
    expect(w.vm.naturePopup).toEqual({ label: 'new', customers: [] })
    w.vm.openRankPopup('Cairo', 1, { count: 7, products: [{ label: 'Leasing' }], total: 900 })
    expect(w.vm.rankPopup).toEqual({ branch: 'Cairo', rank: 1, count: 7, products: [{ label: 'Leasing' }], total: 900 })
  })
})

describe('the Expense Reports page', () => {
  const ANSWER = { result: { type: 'category_breakdown', rows: [{ category: 'Salaries', total: 500 }] }, total_expense: 800, total_revenue: 2000 }
  const open = (extra = {}) => openPage('ExpenseAnalysis/Reports.vue', { props: { company: { id: 4, name: 'Nile' }, minDate: '2025-01-01', maxDate: '2026-12-31', categories: ['Salaries', 'Rent'], ...extra } })

  it('starts on the category breakdown for the whole period of the data', async () => {
    const w = await open()
    expect(w.vm.form).toMatchObject({ report_type: 'category_breakdown', date_from: '2025-01-01', date_to: '2026-12-31', category: '', compare_by: 'category', period: 'monthly' })
  })

  it('offers six reports', async () => {
    const w = await open()
    expect(w.vm.reportTypes.map((r) => r.value)).toEqual(['category_breakdown', 'subcategory_breakdown', 'item_breakdown', 'trend', 'period_comparison', 'min_avg_max'])
    expect(w.vm.currentReportLabel).toBe('Category Breakdown')
  })

  it('offers the category filter only for item, trend and min / avg / max', async () => {
    const w = await open()
    for (const [type, shown] of [['category_breakdown', false], ['subcategory_breakdown', false], ['item_breakdown', true], ['trend', true], ['period_comparison', false], ['min_avg_max', true]]) {
      w.vm.form.report_type = type
      expect(w.vm.showCategoryFilter, type).toBe(shown)
    }
  })

  it('names what a comparison is made by', async () => {
    const w = await open()
    w.vm.form.compare_by = 'sub_category'
    expect(w.vm.compareByLabel).toBe('Sub Category')
    w.vm.form.compare_by = 'item'
    expect(w.vm.compareByLabel).toBe('Expense Item')
    w.vm.form.compare_by = 'x'
    expect(w.vm.compareByLabel).toBe('Label')
  })

  it('running posts the choices and shows the result with the totals', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: ANSWER }))
    const w = await open()
    await w.vm.runReport()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toBe('/companies/4/expenses/reports/run')
    expect(body.report_type).toBe('category_breakdown')
    expect(w.vm.result.rows).toHaveLength(1)
    expect([w.vm.totalExpense, w.vm.totalRevenue]).toEqual([800, 2000])
    expect(w.vm.loading).toBe(false)
  })

  it('clears the old result and the expanded rows when it runs again', async () => {
    const w = await open()
    w.vm.result = { rows: [] }
    w.vm.toggleCat('Salaries'); w.vm.toggleOutlier(2)
    http.post.mockImplementation(() => new Promise(() => {}))
    w.vm.runReport()
    expect(w.vm.result).toBeNull()
    expect(w.vm.expandedCats.size).toBe(0)
    expect(w.vm.expandedOutliers.size).toBe(0)
    expect(w.vm.loading).toBe(true)
  })

  it('stays usable when the server refuses', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('x')))
    const w = await open()
    await w.vm.runReport()
    expect(w.vm.result).toBeNull()
    expect(w.vm.loading).toBe(false)
  })

  it('categories and outliers open and close', async () => {
    const w = await open()
    w.vm.toggleCat('Salaries'); expect(w.vm.expandedCats.has('Salaries')).toBe(true)
    w.vm.toggleCat('Salaries'); expect(w.vm.expandedCats.has('Salaries')).toBe(false)
    w.vm.toggleOutlier(1); expect(w.vm.expandedOutliers.has(1)).toBe(true)
  })

  it('period comparison: the total change is the percentage from period 1 to period 2', async () => {
    const w = await open()
    w.vm.result = { rows: [{ period1: 100, period2: 150 }, { period1: 100, period2: 130 }] }
    expect(w.vm.periodTotalChange).toBe(40)
    w.vm.result = { rows: [{ period1: 0, period2: 50 }] }
    expect(w.vm.periodTotalChange).toBe(0)
    w.vm.result = null
    expect(w.vm.periodTotalChange).toBe(0)
  })

  it('trend: the growth of a month over the one before, one decimal, zero without a base', async () => {
    const w = await open()
    const cat = { months: { '2026-01': 100, '2026-02': 125, '2026-03': 0, '2026-04': 40 } }
    const months = ['2026-01', '2026-02', '2026-03', '2026-04']
    expect(w.vm.getCatGR(cat, months, 0)).toBe(0)
    expect(w.vm.getCatGR(cat, months, 1)).toBe(25)
    expect(w.vm.getCatGR(cat, months, 2)).toBe(-100)
    expect(w.vm.getCatGR(cat, months, 3)).toBe(0)
    expect(w.vm.getItemGR(cat, months, 1)).toBe(25)
  })

  it('writes months, periods and figures', async () => {
    const w = await open()
    expect(w.vm.formatMonth('2026-03')).toBe('Mar 2026')
    expect(w.vm.formatMonth('')).toBe('')
    expect(w.vm.formatPeriod('2026-03')).toBe('Mar 2026')
    expect(w.vm.formatPeriod('2026-Q1')).toBe('2026-Q1')
    expect(w.vm.formatPeriod(null)).toBe('')
    expect(w.vm.fmt(1234567)).toBe('1,234,567')
    expect(w.vm.fmt(null)).toBe('—')
  })

  it('Export sends the browser to the export address with every choice', async () => {
    vi.stubGlobal('location', { href: '' })
    const w = await open()
    w.vm.form.report_type = 'trend'
    await w.vm.exportReport()
    expect(window.location.href.startsWith('/companies/4/expenses/export-report?')).toBe(true)
    expect(window.location.href).toContain('report_type=trend')
    expect(window.location.href).toContain('date_from=2025-01-01')
    vi.unstubAllGlobals()
  })

  it('draws a chart only for the period comparison', async () => {
    const w = await open()
    w.vm.form.report_type = 'category_breakdown'
    w.vm.result = { rows: [] }
    await tick(); await new Promise((r) => setTimeout(r, 30))
    expect(window.Chart).not.toHaveBeenCalled()
    w.vm.form.report_type = 'period_comparison'
    w.vm.result = { type: 'period_comparison', period1: { from: 'a', to: 'b' }, period2: { from: 'c', to: 'd' }, rows: [{ label: 'Salaries', period1: 10, period2: 20 }] }
    await tick(); await tick(); await new Promise((r) => setTimeout(r, 30))
    expect(window.Chart).toHaveBeenCalled()
    expect(window.Chart.mock.instances[0].config.data.datasets).toHaveLength(2)
  })
})

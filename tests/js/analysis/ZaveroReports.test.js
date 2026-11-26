// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the report pages in the ZAVERO design
//  Location: tests/js/analysis/ZaveroReports.test.js
//
//  The Revenues, Sales and Expense report pages move to the ZAVERO shell: a report builder in a card, the
//  report types as pressed buttons, the results in ZAVERO tables, the pop-ups in ZvModal, no inline colours,
//  and charts drawn in the colours of the ZAVERO tokens (zvChartColors.js) that follow a theme switch.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { resetInertia } from '../helpers/inertia.js'
import { resetHttp, openPage, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const drawing = new Proxy(function () {}, { get: (_, k) => (k === 'canvas' ? document.createElement('canvas') : drawing), apply: () => drawing, set: () => true })
HTMLCanvasElement.prototype.getContext = () => drawing

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const HEX = /#[0-9a-fA-F]{3,6}\b/
const charts = () => window.Chart.mock.instances
const config = () => charts().at(-1).config
const settle = async () => { await tick(); await tick(); await new Promise((r) => setTimeout(r, 30)) }

beforeEach(() => {
  resetInertia(); resetHttp({ data: {} }); document.body.innerHTML = ''
  window.Chart = vi.fn(function (ctx, cfg) { this.config = cfg; this.destroy = vi.fn() })
  vi.spyOn(console, 'error').mockImplementation(() => {})
})
afterEach(() => { vi.restoreAllMocks(); document.documentElement.removeAttribute('data-theme') })

// ── the Revenues and Sales report builders ─────────────────────────────────────
const DIMENSIONS = { revenue_stream: 'Revenue Stream', product_category: 'Product Category', branch: 'Branch' }
const REPORT_TYPES = [
  { key: 'single_dimension', label: 'Single Dimension', description: 'One factor' }, { key: 'trend', label: 'Trend' }, { key: 'matrix', label: 'Matrix' },
  { key: 'period_comparison', label: 'Period Comparison' }, { key: 'two_factors_trend', label: 'Two Factors Trend' },
]
const RESULTS = {
  single_dimension: { type: 'single_dimension', dimension: 'branch', metric: 'm', rows: [{ label: 'Cairo', value: '600', transactions: 3 }, { label: 'Giza', value: '300', transactions: 2 }, { label: 'Alex', value: '100', transactions: 1 }] },
  trend: { type: 'trend', metric: 'm', rows: [{ period: '2026-01', value: '100' }, { period: '2026-02', value: '150' }, { period: '2026-03', value: '120' }] },
  matrix: { type: 'matrix', dim1: 'branch', columns: ['A', 'B'], rows: [{ label: 'Cairo', A: 5, B: 0 }] },
  period_comparison: { type: 'period_comparison', period1: { from: '2025-01-01', to: '2025-03-31' }, period2: { from: '2026-01-01', to: '2026-03-31' }, rows: [{ label: 'Cairo', period1: '10', period2: '15', change: 50 }, { label: 'Giza', period1: '10', period2: '8', change: -20 }, { label: 'Alex', period1: '0', period2: '4', change: null }] },
  two_factors_trend: { type: 'two_factors_trend', dim1: 'branch', dim2: 'product_category', periods: ['2026-01', '2026-02'], rows: [
    { label: 'Cairo', total: 30, cells: { '2026-01': { value: 10 }, '2026-02': { value: 20, gr: 100 } }, children: [{ label: 'Cars', total: 30, cells: { '2026-01': { value: 10 }, '2026-02': { value: 20, gr: 100 } } }] },
  ] },
}
const BUILDERS = [
  { name: 'Revenues', file: 'Revenues/Reports.vue', metrics: { m: 'Interest' }, upload: '/companies/4/revenues/upload' },
  { name: 'Sales', file: 'Sales/Reports.vue', metrics: { m: 'Loan Amount' }, upload: '/companies/4/sales/upload' },
]

describe.each(BUILDERS)('the $name report builder in the ZAVERO design', (cfg) => {
  const open = (extra = {}) => openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, hasData: true, fields: { branch: 'Branch' }, dimensionFields: DIMENSIONS, metricFields: cfg.metrics, reportTypes: REPORT_TYPES, ...extra } })
  const show = async (w, type) => { w.vm.params.report_type = type; await nextTick(); w.vm.result = RESULTS[type]; await settle() }

  it('asks for data in a ZAVERO empty card when there is none', async () => {
    const w = await open({ hasData: false })
    expect(w.find('.empty').text()).toContain('Upload your')
    expect(w.find('.empty a.btn').attributes('href')).toBe(cfg.upload)
    expect(w.find('.rp-type').exists()).toBe(false)
  })

  it('uses only zv fields and paints nothing with an inline colour, for every report and its result', async () => {
    const w = await open()
    for (const type of Object.keys(RESULTS)) {
      await show(w, type)
      expect(notZvIn(w.element), type).toEqual([])
      expect(painted(w.element), type).toEqual([])
    }
  })

  it('chooses the report type with buttons that say which one is chosen', async () => {
    const w = await open()
    const type = (label) => w.findAll('.rp-type').find((b) => b.text().includes(label))
    expect(type('Trend').attributes('aria-pressed')).toBe('false')
    await type('Trend').trigger('click')
    expect(w.vm.params.report_type).toBe('trend')
    expect(type('Trend').attributes('aria-pressed')).toBe('true')
    expect(type('Trend').classes()).toContain('on')
    expect(type('Matrix').classes()).not.toContain('on')
  })

  it('shows a single dimension in a numbered ZAVERO table with a total row', async () => {
    const w = await open()
    await show(w, 'single_dimension')
    expect(w.find('.tw table.sn').exists()).toBe(true)
    expect(w.findAll('.tw tbody tr')).toHaveLength(3)
    expect(clean(w.find('.tw tfoot tr.tot').text())).toContain('1,000')
  })

  it('marks the change from the period before as up or down', async () => {
    const w = await open()
    await show(w, 'trend')
    const change = (row) => w.findAll('.tw tbody tr')[row].findAll('td').at(-1)
    expect(change(1).classes()).toContain('pos')
    expect(change(2).classes()).toContain('neg')
    expect(change(0).classes()).not.toContain('pos')
  })

  it('marks a period comparison up or down, and N/A without a change', async () => {
    const w = await open()
    await show(w, 'period_comparison')
    const change = (row) => w.findAll('.tw tbody tr')[row].findAll('td').at(-1)
    expect([change(0).classes('pos'), change(1).classes('neg')]).toEqual([true, true])
    expect(change(2).text()).toBe('N/A')
  })

  it('opens a parent row of a two factors trend with its own button', async () => {
    const w = await open()
    await show(w, 'two_factors_trend')
    const toggle = () => w.find('.tw tbody tr.sub button')
    expect(toggle().attributes('aria-expanded')).toBe('false')
    expect(w.findAll('.tw tbody tr')).toHaveLength(1)
    await toggle().trigger('click')
    expect(toggle().attributes('aria-expanded')).toBe('true')
    expect(w.findAll('.tw tbody tr').map((tr) => tr.findAll('td')[0].text())).toEqual(['▾ Cairo', 'Cars'].map((t) => expect.stringContaining(t.replace('▾ ', ''))))
  })

  it('draws its charts in the colours of the ZAVERO tokens', async () => {
    const w = await open()
    await show(w, 'single_dimension')
    expect(config().data.datasets[0].borderColor).toEqual(['var(--c1)', 'var(--c2)', 'var(--c3)'])
    expect(config().options.scales.x.ticks.color).toBe('var(--mute)')
    expect(config().options.scales.y.grid.color).toBe('var(--line)')
    for (const type of ['trend', 'matrix', 'period_comparison', 'two_factors_trend']) {
      await show(w, type)
      expect(JSON.stringify(config()), type).not.toMatch(HEX)
      if (type === 'period_comparison') expect(config().data.datasets.map((d) => d.borderColor)).toEqual(['var(--k1)', 'var(--k3)'])
    }
    expect(config().data.datasets[0].pointBorderColor).toBe('var(--card)')
  })

  it('draws the chart again when the theme changes, and stops listening when the page closes', async () => {
    const w = await open()
    await show(w, 'trend')
    const first = charts().length
    const old = charts().at(-1)
    document.documentElement.setAttribute('data-theme', 'dark')
    await settle()
    expect(charts().length).toBe(first + 1)
    expect(old.destroy).toHaveBeenCalled()
    const last = charts().at(-1)
    w.unmount()
    document.documentElement.setAttribute('data-theme', 'light')
    await settle()
    expect(charts().length).toBe(first + 1)
    expect(last.destroy).not.toHaveBeenCalled()
  })

  it('locks Run until a type and both dates are chosen, and says it runs', async () => {
    const w = await open()
    const run = () => w.findAll('button').find((b) => /^Run/.test(clean(b.text())))
    expect(run().attributes('disabled')).toBeDefined()
    Object.assign(w.vm.params, { report_type: 'trend', date_from: '2026-01-01', date_to: '2026-03-31' })
    await nextTick()
    expect(run().attributes('disabled')).toBeUndefined()
    w.vm.running = true
    await nextTick()
    expect(clean(run().text())).toBe('Running...')
  })
})

// ── the Sales extras: customer nature and the branch ranking ───────────────────
describe('the Sales report extras in the ZAVERO design', () => {
  const NATURE = { type: 'customer_nature', categories: {
    new: { label: 'new', count: 4, total_sales: 900, customers: [{ name: 'Ali', sales: 900, percentage: 100 }] },
    dead: { label: 'dead', count: 1, total_sales: 50, customers: [] },
  } }
  const RANKING = { type: 'ranking', num_ranks: 2, rows: [{ branch: 'Cairo', ranks: { 1: { count: 7, products: [{ product: 'Cars', value: 900 }], total: 900 } } }] }
  const open = () => openPage('Sales/Reports.vue', { props: { company: { id: 4, name: 'Nile' }, hasData: true, fields: {}, dimensionFields: DIMENSIONS, metricFields: { m: 'Loan Amount' }, reportTypes: REPORT_TYPES } })
  const show = async (w, type, result) => { w.vm.params.report_type = type; await nextTick(); w.vm.result = result; await settle() }

  it('shows each customer nature as a card in its tone that opens its customers in the ZAVERO dialog', async () => {
    const w = await open()
    await show(w, 'customer_nature', NATURE)
    const card = (label) => w.findAll('button.nat-card').find((c) => c.text().includes(label))
    expect(card('New Customers').classes()).toContain('tone-blue')
    expect(card('Dead').classes()).toContain('tone-red')
    expect(painted(w.element)).toEqual([])
    await card('New Customers').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('New Customers')
    expect(clean(dialog().textContent)).toContain('Ali')
    expect(painted(dialog())).toEqual([])
  })

  it('draws the customer natures in their tones', async () => {
    const w = await open()
    await show(w, 'customer_nature', NATURE)
    expect(config().type).toBe('doughnut')
    expect(config().data.datasets[0].borderColor).toEqual(['var(--k1)', 'var(--red)'])
    expect(config().options.plugins.legend.labels.color).toBe('var(--mute)')
  })

  it('opens the products of a branch rank in the ZAVERO dialog', async () => {
    const w = await open()
    await show(w, 'ranking', RANKING)
    const rank = w.findAll('.tw tbody button').find((b) => b.text() === '7')
    await rank.trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Cairo')
    expect(clean(dialog().textContent)).toContain('Rank 1 — 7 product(s)')
    expect(clean(dialog().querySelector('tfoot').textContent)).toContain('900')
    expect(painted(dialog())).toEqual([])
  })
})

// ── the Expense reports ────────────────────────────────────────────────────────
describe('the Expense reports in the ZAVERO design', () => {
  const open = () => openPage('ExpenseAnalysis/Reports.vue', { props: { company: { id: 4, name: 'Nile' }, minDate: '2025-01-01', maxDate: '2026-12-31', categories: ['Salaries', 'Rent'] } })
  const show = async (w, type, result) => { w.vm.form.report_type = type; await nextTick(); w.vm.result = result; await settle() }
  const CATS = [{ category: 'Salaries', total: 500, pct_of_expense: 62.5, pct_of_revenue: 25 }, { category: 'Rent', total: 300, pct_of_expense: 37.5, pct_of_revenue: 15 }]
  const COMPARE = { type: 'period_comparison', period1: { from: '2025-01-01', to: '2025-06-30' }, period2: { from: '2026-01-01', to: '2026-06-30' }, rows: [{ label: 'Salaries', period1: 100, period2: 150, change: 50 }, { label: 'Rent', period1: 100, period2: 80, change: -20 }] }
  const TREND = { months: ['2026-01', '2026-02'], rows: [{ category: 'Salaries', total: 300, months: { '2026-01': 100, '2026-02': 200 }, items: [{ item: 'Wages', total: 300, months: { '2026-01': 100, '2026-02': 200 } }] }] }
  const MAM = [{ category: 'Salaries', item: 'Wages', min: 10, avg: 20, max: 90, outlier_count: 1, outlier_months: [{ month: '2026-03', value: 90 }] }]

  it('asks for a report in a ZAVERO empty card before one runs', async () => {
    const w = await open()
    expect(w.find('.empty').text()).toContain('Select a report type and click Run Report')
  })

  it('uses only zv fields and paints nothing with an inline colour, for every report', async () => {
    const w = await open()
    for (const [type, result] of [['category_breakdown', CATS], ['subcategory_breakdown', CATS], ['item_breakdown', CATS], ['trend', TREND], ['period_comparison', COMPARE], ['min_avg_max', MAM]]) {
      await show(w, type, result)
      expect(notZvIn(w.element), type).toEqual([])
      expect(painted(w.element), type).toEqual([])
    }
  })

  it('chooses the report type with buttons that say which one is chosen', async () => {
    const w = await open()
    const type = (label) => w.findAll('.rp-type').find((b) => b.text() === label)
    expect(type('Category Breakdown').attributes('aria-pressed')).toBe('true')
    await type('Trend Analysis').trigger('click')
    expect(w.vm.form.report_type).toBe('trend')
    expect(type('Trend Analysis').classes()).toContain('on')
  })

  it('shows the category breakdown in a ZAVERO table with a bar per category', async () => {
    const w = await open()
    await show(w, 'category_breakdown', CATS)
    expect(w.findAll('.tw tbody tr')).toHaveLength(2)
    expect(w.findAll('.ex-bar i').map((b) => b.attributes('style'))).toEqual(['width: 62.5%;', 'width: 37.5%;'])
  })

  it('marks a rise in an expense red and a fall green, and draws the comparison in the ZAVERO tones', async () => {
    const w = await open()
    await show(w, 'period_comparison', COMPARE)
    const change = (row) => w.findAll('.tw tbody tr')[row].findAll('td').at(-1)
    expect([change(0).classes('neg'), change(1).classes('pos')]).toEqual([true, true])
    // the total rose from 200 to 230: +15%, red for an expense
    expect(w.find('.tw tfoot tr.tot td:last-child').classes()).toContain('neg')
    expect(config().data.datasets.map((d) => d.borderColor)).toEqual(['var(--k1)', 'var(--k3)'])
    expect(JSON.stringify(config())).not.toMatch(HEX)
  })

  it('draws the comparison again when the theme changes, and stops listening when the page closes', async () => {
    const w = await open()
    await show(w, 'period_comparison', COMPARE)
    const first = charts().length
    document.documentElement.setAttribute('data-theme', 'dark')
    await settle()
    expect(charts().length).toBe(first + 1)
    const last = charts().at(-1)
    w.unmount()
    document.documentElement.setAttribute('data-theme', 'light')
    await settle()
    expect(last.destroy).not.toHaveBeenCalled()
  })

  it('opens a category of the trend with its own button', async () => {
    const w = await open()
    await show(w, 'trend', TREND)
    const toggle = () => w.find('.tw tbody tr.sub button')
    expect(toggle().attributes('aria-expanded')).toBe('false')
    await toggle().trigger('click')
    expect(toggle().attributes('aria-expanded')).toBe('true')
    expect(w.findAll('.tw tbody tr')).toHaveLength(2)
  })

  it('shows the outliers as ZAVERO badges that open the months', async () => {
    const w = await open()
    await show(w, 'min_avg_max', MAM)
    const badge = w.find('.tw tbody .badge.b-amber')
    expect(badge.text()).toBe('1 outlier')
    await w.find('.tw tbody tr').trigger('click')
    await flushPromises()
    expect(clean(w.findAll('.tw tbody tr')[1].text())).toContain('Mar 2026: 90')
  })
})

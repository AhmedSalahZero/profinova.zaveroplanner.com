// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the analysis dashboards in the ZAVERO design
//  Location: tests/js/analysis/ZaveroDashboards.test.js
//
//  The dashboards move to the ZAVERO shell: KPI tiles, the breakdowns in cards with a Chart / Table toggle,
//  the insights as ZAVERO notes, the takeaway in ZvModal, no inline colours, and charts drawn in the colours
//  of the ZAVERO tokens (zvChartColors.js) that are drawn again when the theme changes.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const drawing = new Proxy(function () {}, { get: (_, k) => (k === 'canvas' ? document.createElement('canvas') : drawing), apply: () => drawing, set: () => true })
HTMLCanvasElement.prototype.getContext = () => drawing

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const HEX = /#[0-9a-fA-F]{3,6}\b/
const charts = () => window.Chart.mock.instances
const settle = async () => { await tick(); await tick(); await new Promise((r) => setTimeout(r, 200)) }

const NOTE = { id: 9, note: '<p>Collections improved</p>', author: 'Mona Ali', updated_at: '2026-04-02T10:00:00Z' }
const KPIS = { total_interest: 1200000, total_revenues: 2000000, total_admin_fees: 500000, total_corridor: 100000, total_other: 200000, current_month_label: 'Mar 2026', current_month: 700000, current_month_gr: 4, last_3_label: 'Jan-Mar', last_3_months: 1900000, last_3_months_gr: -2, ytd_label: 'YTD 2026', ytd: 1900000, avg_monthly: 633333, active_customers: 42, active_streams: 3, best_month_label: 'Mar 2026', best_month_value: 700000, worst_month_label: 'Jan 2026' }
const INSIGHTS = [
  { type: 'positive', icon: '📈', title: 'Strong quarter', body: 'Interest grew.' },
  { type: 'warning', icon: '⚠️', title: 'Slow month', body: 'February dipped.' },
  { type: 'danger', icon: '🚨', title: 'Fees fell', body: 'Admin fees halved.' },
  { type: 'info', icon: '💡', title: 'Tip', body: 'Compare the streams.' },
]
const ACHIEVER = { field: 'customer_name', label: 'Customer', top_label: 'Acme Ltd', top_value: 5000, total_items: 12 }
const BREAKDOWN = { field: 'revenue_stream', label: 'Revenue Stream', rows: [{ label: 'Leasing', value: 600, pct: 60, accum: 60 }, { label: 'Sukuk', value: 400, pct: 40, accum: 100 }] }
const TREND = [{ period: '2026-01', interest: 100, admin_fees: 10, corridor: 5, other: 1 }, { period: '2026-02', interest: 120, admin_fees: 12, corridor: 6, other: 2 }]
const TAKEAWAY = { selected_value: 'Acme Ltd', stats: [{ label: 'Total', value: '5,000' }], ranking: [{ label: 'Acme Ltd', value: 5000, pct: 62.5 }, { label: 'Beta', value: 3000, pct: 37.5 }] }

const DASHBOARDS = [
  {
    name: 'Revenues', file: 'Revenues/Dashboard.vue',
    props: { defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} },
    answer: { kpis: KPIS, breakdowns: [BREAKDOWN], top_achievers: [ACHIEVER], insights: INSIGHTS, monthly_trend: TREND },
    isNotes: (u) => u.includes('get-notes'), takeaway: (u) => u.includes('takeaway'),
    // the four revenue types in the trend, in their tones
    trendColours: ['var(--k1)', 'var(--k4)', 'var(--k5)', 'var(--k6)'],
    tiles: 10,
  },
]

beforeEach(() => {
  resetInertia(); resetHttp({ data: {} }); document.body.innerHTML = ''
  window.Chart = vi.fn(function (ctx, cfg) { this.config = cfg; this.destroy = vi.fn() })
  vi.spyOn(window, 'confirm').mockReturnValue(true)
  vi.spyOn(console, 'error').mockImplementation(() => {})
})
afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks(); document.documentElement.removeAttribute('data-theme') })

describe.each(DASHBOARDS)('the $name dashboard in the ZAVERO design', (cfg) => {
  const open = async () => {
    http.get.mockImplementation((url) => {
      if (cfg.isNotes(url)) return Promise.resolve({ data: { notes: [NOTE] } })
      if (cfg.takeaway(url)) return Promise.resolve({ data: TAKEAWAY })
      return Promise.resolve({ data: cfg.answer })
    })
    const w = await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } })
    await settle()
    return w
  }
  const toggle = (w, label) => w.findAll('.seg button').find((b) => b.text() === label)

  it('uses only zv fields and paints nothing with an inline colour, in the charts, the tables, the takeaway and the notes', async () => {
    const w = await open()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    await toggle(w, 'Table').trigger('click')
    expect(painted(w.element)).toEqual([])
    w.vm.startEdit(NOTE)
    await nextTick()
    expect(painted(w.element)).toEqual([])
    await w.vm.openTakeaway(ACHIEVER)
    await flushPromises()
    expect(painted(dialog())).toEqual([])
  })

  it('shows the figures in ZAVERO tiles, the growth as a green or red badge', async () => {
    const w = await open()
    expect(w.findAll('.tiles .tile')).toHaveLength(cfg.tiles)
    const tile = (label) => w.findAll('.tile').find((t) => t.text().includes(label))
    expect(tile('Last Month in Range').find('.badge').classes()).toContain('b-green')
    expect(clean(tile('Last Month in Range').find('.badge').text())).toBe('▲ 4% vs prior month')
    expect(tile('Last 3 Months').find('.badge').classes()).toContain('b-red')
  })

  it('switches a breakdown between its chart and a ZAVERO table with a segmented toggle', async () => {
    const w = await open()
    expect(toggle(w, 'Chart').classes()).not.toContain('btn-line')
    expect(toggle(w, 'Chart').attributes('aria-pressed')).toBe('true')
    expect(w.find('canvas#breakdown-chart-0').exists()).toBe(true)
    await toggle(w, 'Table').trigger('click')
    expect(toggle(w, 'Table').attributes('aria-pressed')).toBe('true')
    expect(toggle(w, 'Chart').classes()).toContain('btn-line')
    expect(w.findAll('.tw tbody tr')).toHaveLength(2)
    expect(clean(w.find('.tw tfoot tr.tot').text())).toContain('1,000')
  })

  it('shows each insight as a ZAVERO note in its tone', async () => {
    const w = await open()
    const note = (title) => w.findAll('.db-insights .note').find((n) => n.text().includes(title))
    expect(note('Strong quarter').classes()).toContain('ok')
    expect(note('Fees fell').classes()).toContain('bad')
    expect(note('Slow month').classes()).toEqual(expect.not.arrayContaining(['ok', 'bad', 'info']))
    expect(note('Tip').classes()).toContain('info')
  })

  it('opens the takeaway in the ZAVERO dialog and marks the chosen item', async () => {
    const w = await open()
    await w.findAll('button').find((b) => clean(b.text()) === 'Takeaways').trigger('click')
    await flushPromises()
    expect(dialog().getAttribute('aria-label')).toBe('Top Customer')
    const rows = () => [...dialog().querySelectorAll('button.db-rank')]
    expect(rows().map((r) => r.classList.contains('on'))).toEqual([true, false])
    rows()[1].click()
    await flushPromises()
    expect(w.vm.takeawaySelected).toBe('Beta')
    expect(rows().map((r) => r.classList.contains('on'))).toEqual([false, true])
  })

  it('lets the user edit and delete a note with ZAVERO buttons', async () => {
    const w = await open()
    const item = () => w.find('.db-note')
    expect(item().text()).toContain('Mona Ali')
    expect(item().findAll('button').map((b) => [b.text(), b.classes('dng')])).toEqual([['Edit', false], ['Delete', true]])
    await item().findAll('button')[0].trigger('click')
    expect(w.vm.editingNoteId).toBe(9)
    expect(item().find('.editor-area').exists()).toBe(true)
  })

  it('draws its charts in the colours of the ZAVERO tokens', async () => {
    const w = await open()
    const trend = charts().find((c) => c.config.type === 'bar')
    const donut = charts().find((c) => c.config.type === 'doughnut')
    expect(trend.config.data.datasets.map((d) => d.backgroundColor)).toEqual(cfg.trendColours)
    expect(trend.config.options.scales.x.ticks.color).toBe('var(--mute)')
    expect(trend.config.options.scales.y.grid.color).toBe('var(--line)')
    expect(donut.config.data.datasets[0].borderColor).toEqual(['var(--c1)', 'var(--c2)'])
    expect(donut.config.data.datasets[0].backgroundColor).toEqual(['var(--c1)', 'var(--c2)'])
    for (const chart of charts()) expect(JSON.stringify(chart.config)).not.toMatch(HEX)
    w.unmount()
  })

  it('draws every chart again when the theme changes, and stops listening when the page closes', async () => {
    const w = await open()
    const drawn = charts().length
    const old = [...charts()]
    document.documentElement.setAttribute('data-theme', 'dark')
    await settle()
    expect(charts().length).toBe(drawn * 2)
    expect(old.every((c) => c.destroy.mock.calls.length > 0)).toBe(true)
    const last = charts().slice(drawn)
    w.unmount()
    document.documentElement.setAttribute('data-theme', 'light')
    await settle()
    expect(charts().length).toBe(drawn * 2)
    expect(last.some((c) => c.destroy.mock.calls.length > 0)).toBe(false)
  })
})

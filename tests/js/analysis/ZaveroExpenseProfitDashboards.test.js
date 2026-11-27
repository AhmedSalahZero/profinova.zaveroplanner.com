// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Expense and Profitability dashboards in the ZAVERO design
//  Location: tests/js/analysis/ZaveroExpenseProfitDashboards.test.js
//
//  Both dashboards move to the ZAVERO shell: tiles for the figures, ZAVERO tables and notes, the note
//  editor with the same commands and highlight colours, no inline colours, and charts drawn in the
//  colours of the ZAVERO tokens (zvChartColors.js) that are drawn again when the theme changes.
//  The data below has the shape the controllers really send (ExpenseAnalysisController::dashboardData,
//  ProfitabilityController::data).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const drawing = new Proxy(function () {}, { get: (_, k) => (k === 'canvas' ? document.createElement('canvas') : drawing), apply: () => drawing, set: () => true })
HTMLCanvasElement.prototype.getContext = () => drawing

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const parts = (el) => [...el.children].map((c) => clean(c.textContent))
const HEX = /#[0-9a-fA-F]{3,6}\b/
const charts = () => window.Chart.mock.instances
const settle = async () => { await tick(); await tick(); await new Promise((r) => setTimeout(r, 200)) }
const exec = vi.fn()

const NOTE = { id: 9, note: '<p>Costs are under control</p>', author: 'Mona Ali', updated_at: '2026-04-02T10:00:00Z' }
const INSIGHTS = [
  { type: 'positive', icon: '📈', title: 'Costs fell', body: 'Rent is lower.' },
  { type: 'warning', icon: '⚠️', title: 'Salaries rose', body: 'Up 6%.' },
  { type: 'danger', icon: '🚨', title: 'Over budget', body: 'Marketing doubled.' },
  { type: 'info', icon: '💡', title: 'Tip', body: 'Compare the categories.' },
]

beforeEach(() => {
  resetInertia(); resetHttp({ data: {} }); document.body.innerHTML = ''
  window.Chart = vi.fn(function (ctx, cfg) { this.config = cfg; this.destroy = vi.fn() })
  vi.spyOn(window, 'confirm').mockReturnValue(true)
  vi.spyOn(console, 'error').mockImplementation(() => {})
  exec.mockReset()
  Object.defineProperty(document, 'execCommand', { value: exec, configurable: true, writable: true })
})
afterEach(() => {
  vi.useRealTimers(); vi.restoreAllMocks(); document.documentElement.removeAttribute('data-theme')
  delete document.execCommand
})

// ════════════════════════════════════════════════════════════════════
//  Expense dashboard
// ════════════════════════════════════════════════════════════════════
const EXP = {
  kpis: { total_expense: 800000, total_revenue: 2000000, expense_to_rev: 40, avg_monthly: 266667, category_count: 2, item_count: 3 },
  category_breakdown: [{ category: 'Salaries', total: 500000, pct: 62.5 }, { category: 'Rent', total: 300000, pct: 37.5 }],
  monthly_trend: [{ period: '2026-01', value: 250000, growth_rate: null, revenue_pct: 40 }, { period: '2026-02', value: 275000, growth_rate: 10, revenue_pct: 41 }],
  top_items: [{ category: 'Salaries', item: 'Basic', total: 300000, pct: 37.5 }, { category: 'Rent', item: 'Head office', total: 4000, pct: 0.5 }],
  stats_per_category: [{ category: 'Salaries', min: 1000, avg: 2500, max: 7000, total: 500000 }, { category: 'Rent', min: 300, avg: 300, max: 300, total: 300000 }],
}
const openExpense = async (answer = EXP) => {
  http.get.mockImplementation((url) => {
    if (url.endsWith('/notes')) return Promise.resolve({ data: { notes: [NOTE] } })
    if (url.endsWith('/insights')) return Promise.resolve({ data: { insights: INSIGHTS } })
    return Promise.resolve({ data: answer })
  })
  const w = await openPage('ExpenseAnalysis/Dashboard.vue', { props: { company: { id: 4, name: 'Nile' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31' } })
  await settle()
  return w
}

describe('the Expense dashboard in the ZAVERO design', () => {
  const seg = (w, label) => w.findAll('.seg button').find((b) => b.text() === label)

  it('uses only zv fields and paints nothing with an inline colour, in the charts, the table and the notes', async () => {
    const w = await openExpense()
    expect(w.findAll('.tiles .tile')).toHaveLength(6)
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    await seg(w, 'Table').trigger('click')
    expect(painted(w.element)).toEqual([])
    w.vm.startEdit(NOTE)
    await nextTick()
    expect(painted(w.element)).toEqual([])
  })

  it('keeps the links of the page head, and marks this page as the current one', async () => {
    const w = await openExpense()
    expect(w.findAll('.pagehead .actions a').map((a) => [clean(a.text()), a.attributes('href')])).toEqual([
      ['↑ Upload', '/companies/4/expenses'],
      ['Full Reports', '/companies/4/expenses/reports'],
      ['📊 Breakeven', '/companies/4/expenses/breakeven'],
      ['Profitability', '/companies/4/profitability'],
      ['Sales Dashboard', '/companies/4/sales'],
      ['Financial Statements', '/portfolio-companies/4/financial-statements'],
    ])
    expect(w.find('.pagehead .actions [aria-current="page"]').text()).toBe('Dashboard')
    const dates = w.findAll('.pagehead input[type=date]')
    expect(dates.map((d) => [d.attributes('aria-label'), d.attributes('min'), d.attributes('max')])).toEqual([['From', '2025-01-01', '2026-12-31'], ['To', '2025-01-01', '2026-12-31']])
  })

  it('shows the six figures in tiles', async () => {
    const w = await openExpense()
    expect(w.findAll('.tile').map((t) => parts(t.element))).toEqual([
      ['Total Expenses', '800,000'], ['Total Revenue', '2,000,000'], ['Expense / Revenue', '40%'],
      ['Avg Monthly', '266,667'], ['Categories', '2'], ['Expense Items', '3'],
    ])
  })

  it('colours the expense / revenue tile green up to 60%, amber up to 80%, red above', async () => {
    const w = await openExpense()
    const tone = async (ratio) => {
      w.vm.kpis = { ...EXP.kpis, expense_to_rev: ratio }
      await nextTick()
      return w.findAll('.tile').find((t) => t.text().includes('Expense / Revenue')).classes().filter((c) => ['ok', 'warn', 'bad'].includes(c))
    }
    expect(await tone(60)).toEqual(['ok'])
    expect(await tone(61)).toEqual(['warn'])
    expect(await tone(80)).toEqual(['warn'])
    expect(await tone(80.1)).toEqual(['bad'])
  })

  it('switches the category breakdown between the donut and a ZAVERO table, each category in its slice colour', async () => {
    const w = await openExpense()
    expect(seg(w, 'Chart').attributes('aria-pressed')).toBe('true')
    expect(w.find('canvas#breakdown-donut-chart').exists()).toBe(true)
    await seg(w, 'Table').trigger('click')
    expect(seg(w, 'Table').attributes('aria-pressed')).toBe('true')
    expect(seg(w, 'Chart').classes()).toContain('btn-line')
    const rows = w.findAll('.db-cats tbody tr')
    expect(rows.map((r) => [r.find('.db-dot').classes().filter((c) => /^sc\d$/.test(c)), ...parts(r.element)])).toEqual([
      [['sc1'], 'Salaries', '500,000', '62.5%'], [['sc2'], 'Rent', '300,000', '37.5%'],
    ])
    expect(parts(w.find('.db-cats tfoot tr.tot').element)).toEqual(['Total', '800,000', '100%'])
  })

  it('draws the donut again when the chart comes back', async () => {
    const w = await openExpense()
    await seg(w, 'Table').trigger('click')
    const before = charts().length
    await seg(w, 'Chart').trigger('click')
    await settle()
    expect(charts().length).toBe(before + 1)
    expect(charts().at(-1).config.type).toBe('doughnut')
  })

  it('lists the top items with a bar as long as their share, never shorter than 1%', async () => {
    const w = await openExpense()
    const items = w.findAll('.db-items > li')
    expect(items.map((i) => parts(i.find('.db-item-name').element))).toEqual([['Salaries', 'Basic'], ['Rent', 'Head office']])
    expect(items.map((i) => i.find('.db-bar > span').attributes('style'))).toEqual(['width: 37.5%;', 'width: 1%;'])
    expect(items.map((i) => parts(i.find('.db-item-fig').element))).toEqual([['300,000', '37.5%'], ['4,000', '0.5%']])
  })

  it('shows min / avg / max per category, the min in green and the max in red, the average marked on its range', async () => {
    const w = await openExpense()
    const rows = w.findAll('.db-stats tbody tr')
    expect(rows.map((r) => parts(r.element).slice(0, 5))).toEqual([
      ['Salaries', '500,000', '1,000', '2,500', '7,000'], ['Rent', '300,000', '300', '300', '300'],
    ])
    expect(rows[0].findAll('td').slice(2, 5).map((td) => td.classes())).toEqual([['num', 'pos'], ['num'], ['num', 'neg']])
    expect(rows.map((r) => r.find('.db-range-avg').attributes('style'))).toEqual(['left: 25%;', 'left: 50%;'])
  })

  it('shows each insight as a ZAVERO note in its tone', async () => {
    const w = await openExpense()
    const note = (title) => w.findAll('.db-insights .note').find((n) => n.text().includes(title))
    expect(note('Costs fell').classes()).toContain('ok')
    expect(note('Over budget').classes()).toContain('bad')
    expect(note('Salaries rose').classes()).toEqual(expect.not.arrayContaining(['ok', 'bad', 'info']))
    expect(note('Tip').classes()).toContain('info')
  })

  it('edits a note in the one editor under the notes, with ZAVERO buttons', async () => {
    const w = await openExpense()
    expect(w.find('.db-note').findAll('button').map((b) => [b.text(), b.classes('dng')])).toEqual([['Edit', false], ['Delete', true]])
    expect(w.find('.db-ed-head').text()).toContain('+ New Note')
    await w.find('.db-note').findAll('button')[0].trigger('click')
    await nextTick()
    expect(w.find('#exp-rich-editor').element.innerHTML).toBe('<p>Costs are under control</p>')
    expect(w.find('#exp-rich-editor').classes()).toContain('editor-area')
    expect(w.find('.db-ed-head').text()).toContain('Editing Note')
    expect(w.findAll('button').some((b) => b.text() === 'Update Note')).toBe(true)
    await w.find('.db-ed-head button').trigger('click')
    expect(w.vm.editingNoteId).toBeNull()
  })

  it('the toolbar sends the same commands as before, and highlights in the same four colours', async () => {
    const w = await openExpense()
    const tools = w.findAll('.ed-bar button')
    expect(tools.every((b) => b.attributes('type') === 'button' && b.attributes('aria-label'))).toBe(true)
    for (const b of tools) await b.trigger('click')
    expect(exec.mock.calls).toEqual([
      ['bold', false, null], ['italic', false, null], ['underline', false, null],
      ['formatBlock', false, 'h1'], ['formatBlock', false, 'h2'],
      ['insertUnorderedList', false, null], ['insertOrderedList', false, null],
      ['hiliteColor', false, '#fef08a'], ['hiliteColor', false, '#bbf7d0'], ['hiliteColor', false, '#fecaca'], ['hiliteColor', false, '#bfdbfe'],
      ['hiliteColor', false, 'transparent'],
      ['undo', false, null], ['redo', false, null],
    ])
  })

  it('draws its charts in the colours of the ZAVERO tokens', async () => {
    await openExpense()
    const trend = charts().find((c) => c.config.data.datasets.every((d) => d.type === 'line')).config
    const donut = charts().find((c) => c.config.type === 'doughnut').config
    expect(trend.data.datasets.map((d) => [d.borderColor, d.pointBorderColor])).toEqual([['var(--k1)', 'var(--card)'], ['var(--k3)', 'var(--card)']])
    expect(trend.data.datasets[1]).toMatchObject({ yAxisID: 'y2', borderDash: [5, 3] })
    expect(trend.options.scales.x.ticks.color).toBe('var(--mute)')
    expect(trend.options.scales.y.grid.color).toBe('var(--line)')
    expect(trend.options.scales.y2.ticks.color).toBe('var(--k3)')
    expect(trend.options.plugins.legend.labels.color).toBe('var(--mute)')
    expect(donut.data.datasets[0].borderColor).toEqual(['var(--c1)', 'var(--c2)'])
    expect(donut.data.datasets[0].backgroundColor[1]).toBe('var(--c2)')
    expect(donut.options.plugins.legend.labels.color).toBe('var(--ink)')
    for (const chart of charts()) expect(JSON.stringify(chart.config)).not.toMatch(HEX)
  })

  it('draws both charts again when the theme changes, and stops listening when the page closes', async () => {
    const w = await openExpense()
    const old = [...charts()]
    expect(old).toHaveLength(2)
    document.documentElement.setAttribute('data-theme', 'dark')
    await settle()
    expect(charts()).toHaveLength(4)
    expect(old.every((c) => c.destroy.mock.calls.length > 0)).toBe(true)
    expect(charts().slice(2).map((c) => c.config.data.labels)).toEqual([['2026-01', '2026-02'], ['Salaries', 'Rent']])
    const last = charts().slice(2)
    w.unmount()
    document.documentElement.setAttribute('data-theme', 'light')
    await settle()
    expect(charts()).toHaveLength(4)
    expect(last.some((c) => c.destroy.mock.calls.length > 0)).toBe(false)
  })
})

// ════════════════════════════════════════════════════════════════════
//  Profitability dashboard
// ════════════════════════════════════════════════════════════════════
const K = (amount, margin) => ({ amount, margin })
const point = (value, margin, gr) => ({ value, margin, gr })
const PROFIT = {
  kpis: { revenue: K(2000000, 100), gross_profit: K(1200000, 60), ebitda: K(300000, 15), ebit: K(100000, 5), ebt: K(-80000, -4), net_profit: K(-90000, -4.5), unmapped: 0 },
  waterfall: [
    { label: 'Revenue', value: 2000000, margin: 100, type: 'revenue' },
    { label: 'COGS', value: 800000, margin: 40, type: 'deduct' },
    { label: 'Gross Profit', value: 1200000, margin: 60, type: 'subtotal' },
    { label: 'OpEx', value: 900000, margin: 45, type: 'deduct' },
    { label: 'EBITDA', value: 300000, margin: 15, type: 'subtotal' },
    { label: 'EBT', value: -80000, margin: -4, type: 'subtotal' },
    { label: 'Net Profit', value: 150000, margin: 7.5, type: 'net' },
  ],
  trend: {
    periods: ['2026-01', '2026-02'],
    metrics: {
      gross_profit: { '2026-01': point(500000, 58, null), '2026-02': point(700000, 61, 40) },
      ebitda: { '2026-01': point(150000, 17, null), '2026-02': point(150000, 13, -2.5) },
      ebit: { '2026-01': point(50000, 6, null), '2026-02': point(50000, 4, 0) },
      ebt: { '2026-01': point(-40000, -5, null), '2026-02': point(-40000, -3, 0) },
      net_profit: { '2026-01': point(-45000, -5, null), '2026-02': point(-45000, -4, 0) },
    },
  },
  manual_list: [{ period_label: '2026-01', da_amount: 5000, interest_amount: 2000, tax_amount: 1000 }, { period_label: '2026-02', da_amount: null, interest_amount: null, tax_amount: null }],
}
const openProfit = async ({ hasMappings = true, answer = PROFIT, load = true } = {}) => {
  http.get.mockImplementation((url) => {
    if (url.endsWith('/notes')) return Promise.resolve({ data: { notes: [NOTE] } })
    if (url.endsWith('/insights')) return Promise.resolve({ data: { insights: INSIGHTS } })
    return typeof answer === 'function' ? answer() : Promise.resolve({ data: answer })
  })
  const w = await openPage('Profitability/Dashboard.vue', { props: { company: { id: 4, name: 'Nile' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31', hasMappings } })
  if (load) { await w.vm.loadData(); await settle() }
  return w
}

describe('the Profitability dashboard in the ZAVERO design', () => {
  const seg = (w, label) => w.findAll('.seg button').find((b) => b.text() === label)
  const rowOf = (w, label) => w.findAll('.pl-fall tbody tr').find((r) => r.find('td').text().includes(label))

  it('opens on a ZAVERO empty state with zv fields, and Apply loads the period', async () => {
    const w = await openProfit({ load: false })
    expect(w.find('.empty').text()).toContain('Select your date range and click Apply')
    expect(notZvIn(w.element)).toEqual([])
    expect(w.find('.pagehead select.sel').findAll('option').map((o) => o.text())).toEqual(['Monthly', 'Quarterly', 'Semi-Annual', 'Annual'])
    await w.findAll('button').find((b) => b.text() === 'Apply').trigger('click')
    await settle()
    expect(w.vm.data).not.toBeNull()
    expect(w.find('.empty').exists()).toBe(false)
  })

  it('uses only zv fields and paints nothing with an inline colour once the data is in', async () => {
    const w = await openProfit()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    await seg(w, 'Margin %').trigger('click')
    expect(painted(w.element)).toEqual([])
  })

  it('warns in a ZAVERO note when the P&L mapping is not set up, with a link to it', async () => {
    const w = await openProfit({ hasMappings: false, load: false })
    const warn = w.find('.note.db-nomap')
    expect(warn.text()).toContain('P&L mapping not set up yet.')
    expect(warn.find('a').attributes('href')).toBe('/companies/4/profitability/mapping')
    expect((await openProfit({ load: false })).find('.db-nomap').exists()).toBe(false)
  })

  it('shows the six profit figures in tiles, a negative amount in red and the margin as a badge in its tone', async () => {
    const w = await openProfit()
    const tiles = w.findAll('.tiles .tile')
    expect(tiles.map((t) => t.find('span').text())).toEqual(['Revenue', 'Gross Profit', 'EBITDA', 'EBIT', 'EBT', 'Net Profit'])
    expect(tiles.map((t) => t.find('b').classes())).toEqual([[], [], [], [], ['neg'], ['neg']])
    // ≥ 20 green, ≥ 10 amber, ≥ 0 the plain (blue) badge, below 0 red
    expect(tiles.map((t) => t.find('.badge').classes().filter((c) => c.startsWith('b-')))).toEqual([['b-green'], ['b-green'], ['b-amber'], [], ['b-red'], ['b-red']])
    expect(tiles[2].find('.badge').text()).toBe('15% margin')
  })

  it('puts a margin of exactly 20% in green, 10% in amber and 0% in the plain badge', async () => {
    const kpis = { revenue: K(1, 20), gross_profit: K(1, 19.9), ebitda: K(1, 10), ebit: K(1, 9.9), ebt: K(0, 0), net_profit: K(-1, -0.1), unmapped: 0 }
    const w = await openProfit({ answer: { ...PROFIT, kpis } })
    expect(w.findAll('.tile .badge').map((b) => b.classes().filter((c) => c.startsWith('b-')))).toEqual([['b-green'], ['b-amber'], ['b-amber'], [], [], ['b-red']])
  })

  it('says in a ZAVERO note how much is not mapped', async () => {
    const w = await openProfit({ answer: { ...PROFIT, kpis: { ...PROFIT.kpis, unmapped: 125000 } } })
    const note = w.find('.note.info.db-unmapped')
    expect(clean(note.text())).toContain('125,000 in expenses has no P&L mapping and is excluded from all metrics.')
    expect(note.find('a').attributes('href')).toBe('/companies/4/profitability/mapping')
  })

  it('lays out the waterfall with ZAVERO sub-total and total rows, and the figures in their tones', async () => {
    const w = await openProfit()
    expect(['Gross Profit', 'EBITDA', 'EBT'].map((l) => rowOf(w, l).classes())).toEqual([['sub'], ['sub'], ['sub']])
    expect(rowOf(w, 'Net Profit').classes()).toEqual(['tot'])
    expect(rowOf(w, 'COGS').classes()).toEqual(['pl-deduct'])
    expect(rowOf(w, 'Revenue').classes()).toEqual([])
    const cells = (l) => rowOf(w, l).findAll('td').slice(1, 3).map((td) => [clean(td.text()), td.classes().filter((c) => c !== 'num')])
    expect(cells('Revenue')).toEqual([['2,000,000', []], ['100%', ['pl-rev']]])
    expect(cells('COGS')).toEqual([['800,000', ['mute']], ['', ['mute']]])
    expect(cells('Gross Profit')).toEqual([['1,200,000', []], ['60%', ['pos']]])
    expect(cells('EBITDA')).toEqual([['300,000', []], ['15%', ['t-amber']]])
    expect(cells('EBT')).toEqual([['(80,000)', ['neg']], ['-4%', ['neg']]])
    expect(cells('Net Profit')).toEqual([['150,000', ['pos']], ['7.5%', []]])
  })

  it('draws a bar for each line except the deductions, as long as its margin and in its tone', async () => {
    const w = await openProfit()
    const bar = (l) => { const b = rowOf(w, l).find('.pl-bar > span'); return b.exists() ? [b.classes(), b.attributes('style')] : null }
    expect(bar('COGS')).toBeNull()
    expect(bar('Revenue')).toEqual([['tone-blue'], 'width: 100%;'])
    expect(bar('Gross Profit')).toEqual([['tone-green'], 'width: 60%;'])
    expect(bar('EBITDA')).toEqual([['tone-amber'], 'width: 15%;'])
    expect(bar('EBT')).toEqual([['tone-red'], 'width: 0%;'])
    expect(bar('Net Profit')).toEqual([['tone-green'], 'width: 7.5%;'])
  })

  it('switches the trend between amounts and margins, and its table shows each metric in its tone with its growth', async () => {
    const w = await openProfit()
    expect(seg(w, 'Amount').attributes('aria-pressed')).toBe('true')
    const rows = () => w.findAll('.pl-trend tbody tr')
    expect(rows().map((r) => r.find('.pl-dot').classes().filter((c) => c.startsWith('tone-')))).toEqual([['tone-blue'], ['tone-violet'], ['tone-green'], ['tone-amber'], ['tone-cyan']])
    const second = (i) => rows()[i].findAll('td')[2]
    expect(parts(second(0).element)).toEqual(['700,000', '[GR +40%]'])
    expect(second(0).find('.pl-gr').classes()).toContain('pos')
    expect(second(1).find('.pl-gr').classes()).toContain('neg')
    expect(parts(rows()[0].findAll('td')[1].element)).toEqual(['500,000', '—'])
    await seg(w, 'Margin %').trigger('click')
    expect(seg(w, 'Margin %').attributes('aria-pressed')).toBe('true')
    expect(parts(second(0).element)).toEqual(['61%', '[GR +40%]'])
  })

  it('keeps the manual D&A / interest / tax boxes as ZAVERO number fields bound to each period', async () => {
    const w = await openProfit()
    const rows = w.findAll('.pl-manual tbody tr')
    expect(rows.map((r) => r.findAll('input.inp[type=number]').map((i) => i.element.value))).toEqual([['5000', '2000', '1000'], ['', '', '']])
    await rows[1].findAll('input')[0].setValue('750')
    expect(w.vm.manualInputs[1].da_amount).toBe(750)
    const save = rows[0].find('button')
    expect(save.text()).toBe('Save')
    await save.trigger('click')
    await tick()
    expect(http.post.mock.calls[0][0]).toBe('/companies/4/profitability/manual-input')
    expect(save.text()).toBe('✓ Saved')
    expect(save.classes()).toEqual(expect.arrayContaining(['btn-line', 'pl-saved']))
    expect(w.findAll('button').some((b) => b.text() === 'Save All & Recalculate')).toBe(true)
  })

  it('shows a refusal in a ZAVERO note, and Try Again asks again', async () => {
    const w = await openProfit({ answer: () => Promise.reject({ response: { data: { message: 'Date range is too long.' } } }) })
    const box = w.find('.note.bad')
    expect(box.text()).toContain('Could not load data')
    expect(box.text()).toContain('Date range is too long.')
    const before = http.get.mock.calls.filter(([u]) => u.endsWith('/data')).length
    await box.find('button').trigger('click')
    expect(http.get.mock.calls.filter(([u]) => u.endsWith('/data')).length).toBe(before + 1)
  })

  it('edits a note in the one editor with ZAVERO buttons, and highlights in the same three colours', async () => {
    const w = await openProfit()
    expect(w.find('.db-note').findAll('button').map((b) => [b.text(), b.classes('dng')])).toEqual([['Edit', false], ['Delete', true]])
    await w.find('.db-note').findAll('button')[0].trigger('click')
    await nextTick()
    expect(w.vm.profEditorEl.innerHTML).toBe('<p>Costs are under control</p>')
    expect(w.vm.profEditorEl.classList.contains('editor-area')).toBe(true)
    expect(w.find('.db-ed-head').text()).toContain('Editing Note')
    exec.mockReset()
    for (const b of w.findAll('.ed-bar button')) await b.trigger('click')
    expect(exec.mock.calls).toEqual([
      ['bold', false, null], ['italic', false, null], ['underline', false, null],
      ['formatBlock', false, 'h1'], ['formatBlock', false, 'h2'],
      ['insertUnorderedList', false, null], ['insertOrderedList', false, null],
      ['hiliteColor', false, '#fef08a'], ['hiliteColor', false, '#bbf7d0'], ['hiliteColor', false, '#fecaca'],
      ['hiliteColor', false, 'transparent'],
      ['undo', false, null], ['redo', false, null],
    ])
  })

  it('shows each insight as a ZAVERO note in its tone', async () => {
    const w = await openProfit()
    const note = (title) => w.findAll('.db-insights .note').find((n) => n.text().includes(title))
    expect(note('Costs fell').classes()).toContain('ok')
    expect(note('Over budget').classes()).toContain('bad')
    expect(note('Tip').classes()).toContain('info')
  })

  it('draws the five profit lines in the colours of the ZAVERO tokens', async () => {
    await openProfit()
    const cfg = charts().at(-1).config
    expect(cfg.data.datasets.map((d) => d.borderColor)).toEqual(['var(--k1)', 'var(--k4)', 'var(--k3)', 'var(--k2)', 'var(--k6)'])
    expect(cfg.data.datasets.map((d) => d.pointBorderColor)).toEqual(Array(5).fill('var(--card)'))
    expect(cfg.options.scales.x.ticks.color).toBe('var(--mute)')
    expect(cfg.options.scales.y.grid.color).toBe('var(--line)')
    expect(cfg.options.plugins.legend.labels.color).toBe('var(--mute)')
    expect(JSON.stringify(cfg)).not.toMatch(HEX)
  })

  it('draws the trend again when the theme changes, and stops listening when the page closes', async () => {
    const w = await openProfit()
    const old = charts().at(-1)
    const drawn = charts().length
    document.documentElement.setAttribute('data-theme', 'dark')
    await settle()
    expect(charts().length).toBe(drawn + 1)
    expect(old.destroy).toHaveBeenCalled()
    const last = charts().at(-1)
    // after the page closes its canvas is gone, so no drawing shows a leak: check the theme watch itself stops
    const disconnect = vi.spyOn(MutationObserver.prototype, 'disconnect')
    w.unmount()
    expect(disconnect).toHaveBeenCalledTimes(1)
    document.documentElement.setAttribute('data-theme', 'light')
    await settle()
    expect(charts().length).toBe(drawn + 1)
    expect(last.destroy).not.toHaveBeenCalled()
  })

  it('does not draw on a theme change before any data is in', async () => {
    await openProfit({ load: false })
    document.documentElement.setAttribute('data-theme', 'dark')
    await settle()
    expect(charts()).toHaveLength(0)
  })
})

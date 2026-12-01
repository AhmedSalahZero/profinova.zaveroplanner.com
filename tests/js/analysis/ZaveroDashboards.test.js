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
import { http, resetHttp, openPage, text, tick } from '../helpers/behaviour.js'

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
const SALES_TREND = [{ period: '2026-01', value: 100 }, { period: '2026-02', value: 120 }]
const SALES_KPIS = { ...KPIS, avg_loan_size: 25000, total_loans: 1200, total_customers: 90 }
const nature = (label, count, total, customers = []) => ({ label, count, total_sales: total, customers })
const NATURE = {
  categories: {
    new: nature('new', 3, 3000, [{ name: 'Acme', sales: 2000, percentage: 66.7 }, { name: 'Beta', sales: 1000, percentage: 33.3 }]),
    repeating: nature('repeating', 5, 9000), active: nature('active', 2, 4000), stop: nature('stop', 6, 1500),
    dead: nature('dead', 1, 200), stop_reactivated: nature('stop_reactivated', 4, 800), odd: nature('odd', 0, 0),
  },
}

const DASHBOARDS = [
  {
    name: 'Revenues', file: 'Revenues/Dashboard.vue',
    props: { defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} },
    answer: { kpis: KPIS, breakdowns: [BREAKDOWN], top_achievers: [ACHIEVER], insights: INSIGHTS, monthly_trend: TREND },
    isNotes: (u) => u.includes('get-notes'), takeaway: (u) => u.includes('takeaway'),
    // the four revenue types in the trend, stacked bars in their tones
    trend: (all) => all.find((c) => c.config.type === 'bar'), trendKey: 'backgroundColor',
    trendColours: ['var(--k1)', 'var(--k4)', 'var(--k5)', 'var(--k6)'],
    tiles: 10, editsInPlace: true, gradientSlice: false,
  },
  {
    name: 'Sales', file: 'Sales/Dashboard.vue',
    props: { defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} },
    answer: { kpis: SALES_KPIS, breakdowns: [BREAKDOWN], top_achievers: [ACHIEVER], customer_nature: NATURE, insights: INSIGHTS, monthly_trend: SALES_TREND },
    isNotes: (u) => u.includes('get-notes'), takeaway: (u) => u.includes('takeaway'),
    // the disbursements and their monthly growth, two lines
    trend: (all) => all.find((c) => c.config.data.datasets.every((d) => d.type === 'line')), trendKey: 'borderColor',
    trendColours: ['var(--k1)', 'var(--k3)'],
    // one editor under the notes; the biggest slice of a donut is a gradient (checked in the details below)
    tiles: 6, editsInPlace: false, gradientSlice: true,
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
    if (cfg.editsInPlace) expect(item().find('.editor-area').exists()).toBe(true)
    else expect(item().find('.editor-area').exists()).toBe(false)
  })

  it('draws its charts in the colours of the ZAVERO tokens', async () => {
    const w = await open()
    const trend = cfg.trend(charts())
    const donut = charts().find((c) => c.config.type === 'doughnut')
    expect(trend.config.data.datasets.map((d) => d[cfg.trendKey])).toEqual(cfg.trendColours)
    expect(trend.config.options.scales.x.ticks.color).toBe('var(--mute)')
    expect(trend.config.options.scales.y.grid.color).toBe('var(--line)')
    expect(donut.config.data.datasets[0].borderColor).toEqual(['var(--c1)', 'var(--c2)'])
    const plain = cfg.gradientSlice ? 1 : 0
    expect(donut.config.data.datasets[0].backgroundColor.slice(plain)).toEqual(['var(--c1)', 'var(--c2)'].slice(plain))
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

describe('the Sales dashboard details in the ZAVERO design', () => {
  const cfg = DASHBOARDS.find((d) => d.name === 'Sales')
  // the styles and colours a note keeps inside its own HTML: they must not change, so a saved note looks the same
  const HEAD = 'border:1px solid #4b5563;padding:8px 12px;background:#1e3a5f;color:#93c5fd;font-weight:400'
  const CELL = 'border:1px solid #374151;padding:8px 12px;background:#1f2937;color:#d1d5db'
  const exec = vi.fn()
  beforeEach(() => {
    exec.mockReset()
    Object.defineProperty(document, 'execCommand', { value: exec, configurable: true, writable: true })
    Object.defineProperty(document, 'queryCommandState', { value: () => false, configurable: true, writable: true })
    Object.defineProperty(document, 'queryCommandValue', { value: () => '', configurable: true, writable: true })
  })
  afterEach(() => { delete document.execCommand; delete document.queryCommandState; delete document.queryCommandValue; delete window.XLSX })

  const open = async (notes = [NOTE]) => {
    http.get.mockImplementation((url) => {
      if (cfg.isNotes(url)) return Promise.resolve({ data: { notes } })
      if (cfg.takeaway(url)) return Promise.resolve({ data: TAKEAWAY })
      return Promise.resolve({ data: cfg.answer })
    })
    const w = await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } })
    await settle()
    return w
  }
  const tool = (w, title) => w.find(`.ed-bar button[title="${title}"]`)
  // the text of each child of an element (the template puts no spaces between them)
  const parts = (el) => [...el.children].map((c) => clean(c.textContent))
  const lastTakeaway = () => http.get.mock.calls.filter(([u]) => cfg.takeaway(u)).at(-1)

  it('keeps the links to the other analysis pages in the page head', async () => {
    const w = await open()
    expect(w.findAll('.pagehead .actions a').map((a) => [clean(a.text()), a.attributes('href')])).toEqual([
      ['Full Reports', '/companies/4/sales/reports'],
      ['Profitability', '/companies/4/profitability'],
      ['Expense', '/companies/4/expenses'],
      ['Upload Data', '/companies/4/sales/upload'],
      ['Financial Statements', '/companies/4/financial-statements'],
    ])
    expect(w.findAll('.pagehead input[type=date]').map((i) => i.attributes('aria-label'))).toEqual(['From', 'To'])
  })

  it('shows the six portfolio figures with their sub-lines', async () => {
    const w = await open()
    const tile = (label) => parts(w.findAll('.tile').find((t) => t.text().includes(label)).element)
    expect(tile('Avg Loan Size')).toEqual(['Avg Loan Size', '25,000', 'Loan Amount ÷ Loan Count · 1,200 total loans'])
    expect(tile('Active Customers')).toEqual(['Active Customers', '42', 'Unique customers in period · 90 total ever'])
    expect(tile('Best Month')).toEqual(['Best Month', 'Mar 2026', '700,000 · Worst: Jan 2026'])
    expect(tile('Year to Date')[2]).toContain('633,333 / mo avg')
  })

  it('shows each borrower nature as a card in its tone, and an unknown one without a tone', async () => {
    const w = await open()
    const cards = w.findAll('button.nat-card')
    expect(cards.map((c) => c.classes().filter((k) => k.startsWith('tone-')))).toEqual([
      ['tone-blue'], ['tone-green'], ['tone-cyan'], ['tone-amber'], ['tone-red'], ['tone-violet'], [],
    ])
    expect(parts(cards[2].element)).toEqual(['Active (3+ yrs)', '2', '4,000', 'Click for details'])
    expect(clean(cards[5].find('.nat-label').text())).toBe('Reactivated')
  })

  it('opens the borrowers of a nature in the ZAVERO dialog', async () => {
    const w = await open()
    await w.findAll('button.nat-card')[0].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('New')
    expect(clean(dialog().querySelector('.zv-modal-head').textContent)).toContain('3 borrower(s) — Total: 3,000')
    expect([...dialog().querySelectorAll('.tw tbody tr')].map(parts)).toEqual([['1', 'Acme', '2,000', '66.7%'], ['2', 'Beta', '1,000', '33.3%']])
  })

  it('shows the retention, the churn in red, the reactivated in violet and the new in blue', async () => {
    const w = await open()
    const items = w.findAll('.db-ret > div')
    // (5 repeating + 2 active) of 21 borrowers
    expect(items.map((i) => parts(i.element))).toEqual([['Retention Rate', '33.3%'], ['Churn (Dead)', '1'], ['Reactivated', '4'], ['New This Year', '3']])
    expect(items.map((i) => i.find('b').classes())).toEqual([[], ['tone-red'], ['tone-violet'], ['tone-blue']])
  })

  it('marks the top item with a star, drills into an item and goes back to the full ranking', async () => {
    const w = await open()
    await w.vm.openTakeaway(ACHIEVER)
    await flushPromises()
    const subtitle = () => clean(dialog().querySelector('.zv-modal-head p').textContent)
    expect(subtitle()).toBe('Acme Ltd — 5,000')
    expect(dialog().querySelectorAll('button.db-rank')[0].querySelector('.db-star')).not.toBeNull()
    dialog().querySelectorAll('button.db-rank')[1].click()
    await flushPromises()
    expect(dialog().getAttribute('aria-label')).toBe('Beta')
    expect(subtitle()).toBe('Customer drill-down analysis')
    expect(dialog().querySelector('.db-star')).toBeNull()
    const back = [...dialog().querySelectorAll('button')].find((b) => clean(b.textContent) === '← All Customers')
    back.click()
    await flushPromises()
    expect(w.vm.takeawaySelected).toBeNull()
    expect(lastTakeaway()[1].params).toMatchObject({ field: 'customer_name', selected_value: null })
  })

  it('writes and edits a note in the one editor under the notes', async () => {
    const w = await open()
    const save = () => w.findAll('button').find((b) => ['Save Note', 'Update Note'].includes(clean(b.text())))
    expect(w.find('.db-ed-head').text()).toContain('+ New Note')
    expect(save().text()).toBe('Save Note')
    await w.find('.db-note').findAll('button')[0].trigger('click')
    await nextTick()
    expect(w.find('#rich-editor').element.innerHTML).toBe('<p>Collections improved</p>')
    expect(w.find('.db-ed-head').text()).toContain('Editing Note')
    expect(save().text()).toBe('Update Note')
    await w.find('.db-ed-head button').trigger('click')
    expect(w.vm.editingNoteId).toBeNull()
    expect(w.find('#rich-editor').element.innerHTML).toBe('')
  })

  it('says so when the period has no notes', async () => {
    const w = await open([])
    expect(w.find('.db-note').exists()).toBe(false)
    expect(text(w)).toContain('No notes saved for this date range yet. Write one below.')
  })

  it('the toolbar sends the same editor commands, and highlights in the same colours as before', async () => {
    const w = await open()
    expect(w.findAll('.ed-bar button').every((b) => b.attributes('type') === 'button')).toBe(true)
    await tool(w, 'Bold').trigger('click')
    await tool(w, 'Heading 2').trigger('click')
    await tool(w, 'Numbered List').trigger('click')
    for (const name of ['Yellow', 'Green', 'Red', 'Blue']) await tool(w, `Highlight ${name}`).trigger('click')
    await tool(w, 'Remove Highlight').trigger('click')
    expect(exec.mock.calls).toEqual([
      ['bold'], ['formatBlock', false, 'h2'], ['insertOrderedList'],
      ['hiliteColor', false, '#fef08a'], ['hiliteColor', false, '#bbf7d0'], ['hiliteColor', false, '#fecaca'], ['hiliteColor', false, '#bfdbfe'],
      ['hiliteColor', false, 'transparent'],
    ])
  })

  it('a table put in a note has the same inline styles as before', async () => {
    const w = await open()
    await tool(w, 'Insert Table').trigger('click')
    const head = `<th style="${HEAD};text-align:left">&nbsp;</th>`
    const cell = `<td style="${CELL}">&nbsp;</td>`
    const html = '<table style="border-collapse:collapse;width:100%;margin:8px 0"><tbody>' +
      `<tr>${head.repeat(3)}</tr><tr>${cell.repeat(3)}</tr><tr>${cell.repeat(3)}</tr></tbody></table><p><br></p>`
    expect(exec).toHaveBeenCalledWith('insertHTML', false, html)

    const editor = w.find('#rich-editor').element
    editor.innerHTML = '<table><tbody><tr><th>a</th></tr><tr><td>b</td></tr></tbody></table>'
    window.getSelection().collapse(editor.querySelector('td'), 0)
    await tool(w, 'Add Row After').trigger('click')
    await tool(w, 'Add Column Before').trigger('click')
    const styleOf = (css) => { const el = document.createElement('td'); el.style.cssText = css; return el.style.cssText }
    const rows = editor.querySelectorAll('tr')
    // the new row (one cell, then the new column put before it), and the new column in the head and the old row
    expect(rows).toHaveLength(3)
    expect([...rows[2].cells].map((c) => c.style.cssText)).toEqual([styleOf(CELL), styleOf(CELL)])
    expect(rows[0].cells[0].style.cssText).toBe(styleOf(HEAD))
    expect(rows[1].cells[0].style.cssText).toBe(styleOf(CELL))
  })

  it('exports a breakdown to Excel under the same file name', async () => {
    window.XLSX = { utils: { aoa_to_sheet: vi.fn(() => ({})), book_new: vi.fn(() => ({})), book_append_sheet: vi.fn() }, writeFile: vi.fn() }
    const w = await open()
    await w.findAll('button').find((b) => clean(b.text()) === 'Export').trigger('click')
    await flushPromises()
    expect(window.XLSX.utils.aoa_to_sheet.mock.calls[0][0]).toEqual([
      ['Revenue Stream', 'Loan Amount', '% Share', 'Accumulated %'], ['Leasing', 600, '60%', '60%'], ['Sukuk', 400, '40%', '100%'], ['Total', 1000, '100%', '100%'],
    ])
    expect(window.XLSX.writeFile.mock.calls[0][1]).toBe('Nile_Revenue_Stream_2026-01-01_2026-03-31.xlsx')
  })

  it('draws the growth as a dashed line on its own axis, in the colours of the tokens', async () => {
    await open()
    const trend = cfg.trend(charts()).config
    expect(trend.data.datasets.map((d) => [d.label, d.yAxisID, d.borderDash ?? null, d.pointBorderColor])).toEqual([
      ['Loan Disbursements', 'y', null, 'var(--card)'], ['MoM Growth %', 'y2', [5, 3], 'var(--card)'],
    ])
    expect(trend.options.scales.y2.ticks.color).toBe('var(--k3)')
    expect(trend.options.plugins.legend.labels.color).toBe('var(--mute)')
  })

  it('draws the biggest slice as a gradient from a lighter to a darker shade of the first series colour', async () => {
    const real = window.getComputedStyle.bind(window)
    vi.spyOn(window, 'getComputedStyle').mockImplementation((el, ...rest) =>
      (el.tagName === 'I' && el.hidden ? { color: el.style.color === 'var(--c1)' ? 'rgb(100, 100, 100)' : 'rgb(1, 2, 3)' } : real(el, ...rest)))
    const gradients = []
    const before = HTMLCanvasElement.prototype.getContext
    HTMLCanvasElement.prototype.getContext = () => new Proxy(drawing, {
      get: (_, k) => (k === 'createLinearGradient'
        ? () => { const g = { stops: [], addColorStop(at, colour) { this.stops.push([at, colour]) } }; gradients.push(g); return g }
        : drawing),
    })
    try {
      await open()
      expect(gradients.map((g) => g.stops)).toEqual([[[0, 'rgb(189, 189, 189)'], [0.45, 'rgb(100, 100, 100)'], [1, 'rgb(36, 36, 36)']]])
      const donut = charts().find((c) => c.config.type === 'doughnut')
      expect(donut.config.data.datasets[0].backgroundColor[1]).toBe('rgba(1, 2, 3, 0.85)')
    } finally {
      HTMLCanvasElement.prototype.getContext = before
    }
  })
})

describe.each(DASHBOARDS)('the $name dashboard with nothing to compare with', (cfg) => {
  it('shows a dash instead of a green 0%', async () => {
    http.get.mockImplementation((url) => {
      if (cfg.isNotes(url)) return Promise.resolve({ data: { notes: [] } })
      return Promise.resolve({ data: { ...cfg.answer, kpis: { ...cfg.answer.kpis, current_month_gr: null, last_3_months_gr: null } } })
    })
    const w = await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } })
    await settle()
    const badges = w.findAll('.db-gr').filter((b) => /vs prior/.test(b.text()))
    expect(badges.map((b) => clean(b.text()))).toEqual(['— vs prior month', '— vs prior 3M'])
    badges.forEach((b) => expect(b.classes().filter((c) => /^b-(green|red)$/.test(c))).toEqual([]))
  })

  it('a real zero change is still 0%', async () => {
    http.get.mockImplementation((url) => {
      if (cfg.isNotes(url)) return Promise.resolve({ data: { notes: [] } })
      return Promise.resolve({ data: { ...cfg.answer, kpis: { ...cfg.answer.kpis, current_month_gr: 0, last_3_months_gr: -5 } } })
    })
    const w = await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } })
    await settle()
    expect(w.findAll('.db-gr').map((b) => clean(b.text())).filter((t) => /vs prior/.test(t))).toEqual(['▲ 0% vs prior month', '▼ 5% vs prior 3M'])
  })
})

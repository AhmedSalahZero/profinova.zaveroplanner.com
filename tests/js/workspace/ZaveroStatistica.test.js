// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Statistica pages in the ZAVERO design
//  Location: tests/js/workspace/ZaveroStatistica.test.js
//
//  The Statistica pages move to ZAVERO: a ZAVERO page head, sub-tabs, cards, labelled ZAVERO fields,
//  ZAVERO dialogs and tables, with no inline theme colour. A series keeps the colour it was saved with
//  (data the user chose): the pages hand it to the CSS as --series, never as an inline colour, and the
//  swatches of the series form are the saved colours exactly as before. The props have the shape
//  StatisticaController sends.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia } from '../helpers/inertia.js'
import { openPage } from '../helpers/behaviour.js'
import { SERIES_PALETTE, DEFAULT_SERIES_COLOUR } from '@/Utils/seriesColours.js'

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border|fill|stroke/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
// a field is labelled by a label[for], a label around it, or an aria-label
const unlabelled = (root) => [...root.querySelectorAll('input, select, textarea')].filter((f) => !f.getAttribute('aria-label') && !f.closest('label') && !(f.id && root.querySelector(`label[for="${f.id}"]`))).map((f) => f.outerHTML.slice(0, 80))
const colourAttrs = (root) => [...root.querySelectorAll('[fill], [stroke], [stop-color]')].map((el) => ['fill', 'stroke', 'stop-color'].map((a) => el.getAttribute(a)).filter((v) => v && /^#|rgb/.test(v))).flat()
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const dialog = () => document.body.querySelector('[role="dialog"]')

const COMPANY = { id: 5, name: 'Acme' }
beforeEach(() => {
  Object.values(inertia.router).forEach((f) => f.mockReset?.())
  inertia.page.props.auth = { user: { id: 1, role: 'company_admin', is_super_admin: false, company_id: 5 } }
  inertia.page.props.flash = {}
  document.body.innerHTML = ''
})
const as = (role) => ({ page: { auth: { user: { id: 1, role, is_super_admin: false, company_id: 5 } } } })

// ───────────────────────── the series list ───────────────────────────────
const SERIES = (id, o = {}) => ({
  id, name: `Series ${id}`, category: 'fx_rates', unit: 'EGP', frequency: 'daily', color: '#10b981', description: null, source: 'CBE',
  is_active: true, sort_order: id, entry_count: 12, latest_value: 50.25, latest_date: '2026-03-01', change: 1.2, change_pct: 2.4,
  sparkline: [{ date: '2026-02-28', value: 49 }, { date: '2026-03-01', value: 50.25 }], ...o,
})
const LIST = [SERIES(1), SERIES(2, { category: 'oil_energy', color: '#f59e0b', change_pct: -1.5 }), SERIES(3, { category: 'oil_energy', change_pct: 0, latest_value: null, latest_date: null, sparkline: [] })]
const openIndex = (series = LIST, extra = {}) => openPage('Statistica/Index.vue', { props: { company: COMPANY, series }, ...extra })

describe('the Statistica list in the ZAVERO design', () => {
  it('uses only labelled zv fields and paints no theme colour inline, with the form and the delete question open', async () => {
    const w = await openIndex()
    expect(painted(w.element)).toEqual([])
    expect(colourAttrs(w.element)).toEqual([])
    w.vm.openCreate()
    await nextTick()
    expect(notZvIn(dialog())).toEqual([])
    expect(unlabelled(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.vm.modal.show = false
    w.vm.confirmDelete(LIST[0])
    await nextTick()
    expect(painted(dialog())).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head: the way back, the two tools and New Series, or View Only for a viewer', async () => {
    const w = await openIndex()
    expect(w.find('.pagehead a.sx-back').attributes('href')).toBe('/companies')
    expect(clean(w.find('.pagehead h2').text())).toBe('📊 Statistica')
    expect(w.find('.pagehead .lead').text()).toBe('Acme · Macro market data tracker')
    expect(w.findAll('.pagehead .actions > *').map((a) => [clean(a.text()), a.classes('btn-line')])).toEqual([['Compare Series', true], ['Multivariate Forecast', true], ['+ New Series', false]])
    const viewer = await openIndex(LIST, as('viewer'))
    expect(viewer.findAll('.pagehead .actions > *').map((a) => clean(a.text()))).toEqual(['Compare Series', 'Multivariate Forecast', 'View Only'])
    expect(viewer.find('.sx-tools').exists()).toBe(false)
  })

  it('filters by category with ZAVERO sub-tabs that say which one is on and how many each holds', async () => {
    const w = await openIndex()
    const tabs = () => w.findAll('.subtabs button').map((b) => [clean(b.text()), b.classes('on'), b.attributes('aria-pressed')])
    expect(tabs().slice(0, 3)).toEqual([['📊 All 3', true, 'true'], ['💱 FX Rates 1', false, 'false'], ['🛢️ Oil & Energy 2', false, 'false']])
    await w.findAll('.subtabs button')[2].trigger('click')
    expect(w.vm.activeCategory).toBe('oil_energy')
    expect(w.findAll('.sx-card h3').map((h) => h.text())).toEqual(['Series 2', 'Series 3'])
    expect(tabs()[2].slice(1)).toEqual([true, 'true'])
  })

  it('shows each series in a card in the colour it was saved with, handed to the CSS as --series', async () => {
    const w = await openIndex()
    const cards = w.findAll('.sx-card')
    expect(cards.map((c) => c.attributes('style'))).toEqual(['--series: #10b981;', '--series: #f59e0b;', '--series: #10b981;'])
    expect(cards.map((c) => clean(c.find('.sx-cat').text()))).toEqual(['FX Rates', 'Oil & Energy', 'Oil & Energy'])
    expect(cards.map((c) => c.find('.sx-value-row .badge').classes().filter((k) => ['b-green', 'b-red', 'sx-flat'].includes(k)))).toEqual([['b-green'], ['b-red'], ['sx-flat']])
    expect(cards.map((c) => clean(c.find('.sx-value-row .badge').text()))).toEqual(['▲ 2.4%', '▼ 1.5%', '– 0%'])
    expect(cards[0].findAll('.sx-value-row p').map((x) => clean(x.text()))).toEqual(['50.25 EGP', '01 Mar 2026 · 12 entries'])
    expect(cards[2].find('.sx-value-row em').text()).toBe('No data yet')
    // the sparkline draws in the series colour through CSS classes
    expect(cards[0].find('.sx-spark-line').attributes('d')).toMatch(/^M/)
    expect(cards[0].findAll('stop').map((s) => s.classes())).toEqual([['sx-stop'], ['sx-stop']])
    expect(cards[2].find('.sx-spark-none').exists()).toBe(true)
    expect(cards[0].find('a.sx-open').attributes('href')).toBe('/companies/5/statistica/1')
  })

  it('edits and deletes a series with labelled buttons', async () => {
    const w = await openIndex()
    const tools = w.findAll('.sx-card')[1].findAll('.sx-tools button')
    expect(tools.map((b) => [b.attributes('aria-label'), b.classes('dng')])).toEqual([['Edit Series 2', false], ['Delete Series 2', true]])
    await tools[0].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Edit Series')
    expect([...dialog().querySelectorAll('.zv-modal-foot button, footer button')].map((b) => b.textContent.trim())).toContain('Save Changes')
  })

  it('says so in a ZAVERO empty state, with the create button only for an editor', async () => {
    const w = await openIndex([])
    expect(clean(w.find('.empty strong').text())).toBe('No data series yet')
    expect(w.find('.empty button').text()).toBe('+ Create First Series')
    const viewer = await openIndex([], as('viewer'))
    expect(viewer.find('.empty button').exists()).toBe(false)
  })

  it('shows a saved message as a ZAVERO note', async () => {
    const w = await openIndex(LIST, { page: { flash: { success: 'Series created.' } } })
    expect(w.find('.note.ok').text()).toBe('Series created.')
  })

  it('creates a series in the ZAVERO dialog: the category and the colour are buttons that say which one is chosen', async () => {
    const w = await openIndex()
    await w.find('.pagehead .actions button').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('New Data Series')
    const cats = () => [...dialog().querySelectorAll('.sx-cats button')].map((b) => [clean(b.textContent), b.getAttribute('aria-pressed'), b.classList.contains('btn-line')])
    expect(cats()[0]).toEqual(['💱 FX Rates', 'true', false])
    expect(cats()[1]).toEqual(['🛢️ Oil & Energy', 'false', true])
    dialog().querySelectorAll('.sx-cats button')[1].click()
    await nextTick()
    expect(w.vm.form.category).toBe('oil_energy')
    expect([...dialog().querySelectorAll('.sx-presets button')].map((b) => b.textContent.trim())).toEqual(['Brent Crude Oil', 'WTI Crude Oil', 'Natural Gas', 'Gasoline Egypt'])
    // the swatches are the saved series colours, as they were
    const swatches = () => [...dialog().querySelectorAll('.sx-sw')]
    expect(swatches().map((b) => b.getAttribute('style'))).toEqual(SERIES_PALETTE.map((c) => `--sw: ${c};`))
    expect(swatches().map((b) => b.getAttribute('aria-pressed'))).toEqual(SERIES_PALETTE.map((c) => String(c === DEFAULT_SERIES_COLOUR)))
    swatches()[3].click()
    await nextTick()
    expect(w.vm.form.color).toBe('#ef4444')
    expect(swatches()[3].classList.contains('on')).toBe(true)
    const create = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Create Series')
    expect(create.disabled).toBe(true)
    w.vm.form.name = 'Brent'
    await nextTick()
    create.click()
    expect(inertia.router.post.mock.calls[0][1]).toMatchObject({ name: 'Brent', category: 'oil_energy', color: '#ef4444' })
  })

  it('keeps the colours a series can be saved with exactly as before', () => {
    expect(SERIES_PALETTE).toEqual(['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#f97316', '#ec4899', '#84cc16', '#14b8a6'])
    expect(DEFAULT_SERIES_COLOUR).toBe('#3b82f6')
  })

  it('asks in the ZAVERO dialog before deleting a series', async () => {
    const w = await openIndex()
    await w.findAll('.sx-card')[2].findAll('.sx-tools button')[1].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Series')
    expect([...dialog().querySelectorAll('.zv-modal-body p')].map((x) => clean(x.textContent))).toEqual(['This will permanently delete Series 3 and all its historical entries.', 'This action cannot be undone.'])
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete Series')
    expect(del.classList.contains('btn-red')).toBe(true)
    del.click()
    expect(inertia.router.delete.mock.calls[0][0]).toBe('/companies/5/statistica/3')
  })
})

// ───────────────────────── one series ────────────────────────────────────
const ENTRY = (id, date, value, notes = null) => ({ id, entry_date: date, value, notes })
const ENTRIES = [ENTRY(1, '2026-01-01', 10), ENTRY(2, '2026-01-02', 12, 'holiday'), ENTRY(3, '2026-01-03', 11), ENTRY(4, '2026-01-04', 15)]
const FORECAST = [{ date: '2026-01-05', value: 16, upper: 20, lower: 12 }, { date: '2026-01-06', value: 17, upper: 24, lower: 10 }]
const GROWTH = { pop: [{ date: '2026-01-02', change: 2, pct: 20 }, { date: '2026-01-03', change: -1, pct: -8.33 }, { date: '2026-01-04', change: 4, pct: 36.36 }], yoy: [{ date: '2026-01-04', pct: -3.5 }] }
const ONE = { id: 9, name: 'USD / EGP', category: 'fx_rates', unit: 'EGP', frequency: 'daily', color: '#10b981', description: null, source: 'CBE', is_active: true }
const openShow = (props = {}, extra = {}) => openPage('Statistica/Show.vue', {
  props: { company: COMPANY, series: ONE, entries: ENTRIES, forecast: FORECAST, growth: GROWTH, filters: { start_date: '', end_date: '', mode: 'all' }, ...props }, ...extra })
const svgColours = (root) => [...root.querySelectorAll('svg *')].map((el) => ['fill', 'stroke', 'stop-color'].map((a) => el.getAttribute(a)).filter((v) => v && !/^url\(|^none$/.test(v))).flat()

describe('the Statistica series page in the ZAVERO design', () => {
  it('uses only labelled zv fields and paints no theme colour inline, in every dialog and with the tooltip on', async () => {
    const w = await openShow()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element).filter((st) => st !== '--series: #10b981;')).toEqual([])
    expect(svgColours(w.element)).toEqual([])
    for (const open of [() => w.vm.openEntryModal(null), () => w.vm.confirmDeleteEntry(ENTRIES[0]), () => { w.vm.importModal.show = true }, () => { w.vm.selectedIds.add(1); w.vm.confirmBulkDelete() }]) {
      open()
      await nextTick()
      const d = [...document.body.querySelectorAll('[role="dialog"]')].pop()
      expect(notZvIn(d)).toEqual([])
      expect(unlabelled(d)).toEqual([])
      expect(painted(d)).toEqual([])
      w.vm.entryModal.show = false; w.vm.deleteEntryModal.show = false; w.vm.importModal.show = false; w.vm.bulkDeleteModal.show = false
      await nextTick()
    }
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head in the series colour, with the import, template and add buttons, or View Only', async () => {
    const w = await openShow()
    expect(w.find('.sx-page').attributes('style')).toBe('--series: #10b981;')
    expect(w.find('.pagehead a.sx-back').attributes('href')).toBe('/companies/5/statistica')
    expect([w.find('.pagehead h2').text(), clean(w.find('.pagehead .sx-cat').text()), clean(w.find('.pagehead .lead').text())]).toEqual(['USD / EGP', 'fx rates', 'daily · Unit: EGP · Source: CBE'])
    expect(w.findAll('.pagehead .actions > *').map((a) => [clean(a.text()), a.classes('btn-line')])).toEqual([['Import CSV / Excel', true], ['Template', true], ['+ Add Entry', false]])
    const viewer = await openShow({}, as('viewer'))
    expect(viewer.findAll('.pagehead .actions > *').map((a) => clean(a.text()))).toEqual(['View Only'])
    expect(viewer.find('.sx-check').exists()).toBe(false)
  })

  it('shows the figures in tiles: a change green or red, nothing to compare in mute', async () => {
    const w = await openShow()
    const tiles = () => w.findAll('.sx-tiles .tile')
    expect(tiles().map((t) => [...t.element.children].map((c) => clean(c.textContent)))).toEqual([
      ['Latest Value', '15.00', 'EGP · 04 Jan 2026'], ['Period Change', '+4.0000', '+36.36%'], ['Data Points', '4', '01 Jan 2026 → 04 Jan 2026'], ['YoY Change', '-3.5%', 'vs same period last year'],
    ])
    expect(tiles().map((t) => t.classes().filter((c) => c !== 'tile'))).toEqual([[], ['ok'], [], ['bad']])
    const one = await openShow({ entries: [ENTRY(1, '2026-01-01', 5)], growth: { pop: [], yoy: [] } })
    expect(one.findAll('.sx-tiles .tile').map((t) => t.classes().filter((c) => c !== 'tile'))).toEqual([[], ['sx-none'], [], ['sx-none']])
    expect(one.findAll('.sx-tiles .tile b').map((b) => b.text())).toEqual(['5.00', '—', '1', '—'])
  })

  // the unit is saved as '' when the user leaves it out: the old page then showed the date alone
  it('shows the date alone under the latest value of a series that has no unit', async () => {
    const latest = async (unit) => clean((await openShow({ series: { ...ONE, unit } })).findAll('.sx-tiles .tile')[0].element.children[2].textContent)
    expect([await latest(''), await latest(null), await latest('EGP')]).toEqual(['04 Jan 2026', '04 Jan 2026', 'EGP · 04 Jan 2026'])
  })

  it('chooses the date range with a ZAVERO segmented control and labelled date boxes, and the forecast with a switch', async () => {
    const w = await openShow()
    const ranges = () => w.findAll('.sx-controls .seg button').map((b) => [b.text(), b.attributes('aria-pressed'), b.classes('btn-line')])
    expect(ranges()).toEqual([['1M', 'false', true], ['3M', 'false', true], ['6M', 'false', true], ['1Y', 'false', true], ['All', 'true', false]])
    expect(unlabelled(w.find('.sx-controls').element)).toEqual([])
    await w.findAll('.sx-controls .seg button')[1].trigger('click')
    expect(inertia.router.get).toHaveBeenCalled()
    const toggle = w.find('#sx-forecast')
    expect([toggle.attributes('role'), toggle.element.checked]).toEqual(['switch', true])
    expect(w.find('.sx-fc-line').exists()).toBe(true)
    await toggle.setValue(false)
    expect(w.vm.showForecast).toBe(false)
    expect(w.find('.sx-fc-line').exists()).toBe(false)
    expect(w.find('.sx-legend').exists()).toBe(false)
  })

  it('draws the chart with classes: the history in the series colour, the forecast in violet, the growth bars green or red', async () => {
    const w = await openShow()
    expect(w.findAll('.sx-chart-svg stop').map((s) => s.classes())).toEqual([['sx-stop'], ['sx-stop'], ['sx-fc-stop'], ['sx-fc-stop']])
    expect(['.sx-line', '.sx-fc-line'].map((c) => w.find(c).attributes('d').startsWith('M'))).toEqual([true, true])
    expect(w.findAll('.sx-fc-limit')).toHaveLength(2)
    expect(w.find('.sx-chart-svg').attributes('aria-label')).toBe('USD / EGP history and forecast')
    expect(w.findAll('.sx-growth rect').map((r) => r.classes())).toEqual([['sx-up'], ['sx-down'], ['sx-up']])
    expect(w.findAll('.sx-legend > span').map((s) => [s.classes()[0], clean(s.text())])).toEqual([
      ['sx-leg-hist', 'Historical'], ['sx-leg-fc', 'Forecast (Holt-Winters)'], ['sx-leg-band', '95% Confidence Band'], ['sx-leg-note', 'Projecting 2 days ahead'],
    ])
    const flat = await openShow({ entries: [ENTRY(1, '2026-01-01', 5)], forecast: [], growth: { pop: [], yoy: [] } })
    expect(flat.find('.sx-chart-empty').text()).toBe('Not enough data to display chart. Add at least 2 entries.')
    expect(flat.find('.sx-growth').exists()).toBe(false)
  })

  it('marks the tooltip point and box as forecast when it is one', async () => {
    const w = await openShow()
    Object.assign(w.vm.tooltip, { visible: true, x: 100, y: 50, date: '2026-01-05', value: 16, isForecast: true, upper: 20, lower: 12 })
    await nextTick()
    expect(w.findAll('.sx-chart-svg circle').map((c) => c.classes())).toEqual([['sx-hover-dot', 'sx-is-fc'], ['sx-hover-halo', 'sx-is-fc']])
    const tip = document.body.querySelector('.sx-tip')
    expect([tip.classList.contains('sx-is-fc'), tip.getAttribute('style')]).toEqual([true, expect.stringContaining('--series: #10b981;')])
    expect([...tip.querySelectorAll('p')].map((p) => clean(p.textContent))).toEqual(['05 Jan 2026', '16.00 EGP', '✨ Forecast', 'Range: 12.00 – 20.00'])
    w.vm.tooltip.isForecast = false
    await nextTick()
    expect(w.find('.sx-hover-dot').classes()).toEqual(['sx-hover-dot'])
  })

  it('lists the entries newest first in a ZAVERO table: each change green or red, labelled row tools and boxes', async () => {
    const w = await openShow()
    const rows = w.findAll('.sx-entries tbody tr')
    expect(rows.map((r) => [clean(r.findAll('td')[1].text()), clean(r.findAll('td')[2].text()), clean(r.findAll('td')[3].text()), r.findAll('td')[3].find('span').classes().filter((c) => ['pos', 'neg', 'mute'].includes(c))])).toEqual([
      ['04 Jan 2026', '15.00 EGP', '+4.0000', ['pos']], ['03 Jan 2026', '11.00 EGP', '-1.0000', ['neg']], ['02 Jan 2026', '12.00 EGP', '+2.0000', ['pos']], ['01 Jan 2026', '10.00 EGP', '—', ['mute']],
    ])
    expect(rows[2].find('.sx-notes').text()).toBe('holiday')
    expect(rows[0].findAll('.sx-ic').map((b) => [b.attributes('aria-label'), b.classes('dng')])).toEqual([['Edit 04 Jan 2026', false], ['Delete 04 Jan 2026', true]])
    expect(w.find('thead input[type=checkbox]').attributes('aria-label')).toBe('Select all entries')
    await rows[1].find('input[type=checkbox]').setValue(true)
    expect(w.findAll('.sx-entries tbody tr')[1].classes()).toContain('sx-row-on')
    expect(w.findAll('.sx-entries .sx-head button').map((b) => [b.text(), b.classes('dng')])).toEqual([['Delete Selected', true], ['Clear', false]])
    expect(w.find('.sx-selected').text()).toBe('1 selected')
  })

  it('lists the forecast in a ZAVERO table in violet, or says when there is too little data', async () => {
    const w = await openShow()
    const rows = w.findAll('.sx-data > section:last-child tbody tr')
    expect(rows.map((r) => r.findAll('td').map((td) => clean(td.text())))).toEqual([['05 Jan 2026', '16.00', '12.00–20.00'], ['06 Jan 2026', '17.00', '10.00–24.00']])
    expect(rows[0].findAll('td')[1].classes()).toContain('sx-fc-text')
    const none = await openShow({ forecast: [] })
    expect(none.find('.sx-data > section:last-child p.tc').text()).toBe('Add at least 4 data points to generate a forecast.')
  })

  it('adds, deletes and imports in ZAVERO dialogs', async () => {
    const w = await openShow()
    await w.findAll('.pagehead .actions button')[1].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Add Entry')
    const add = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Add Entry')
    expect(add.disabled).toBe(true)
    w.vm.entryModal.show = false
    await w.findAll('.sx-entries tbody tr')[0].findAll('.sx-ic')[1].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Entry')
    expect(dialog().querySelector('p').textContent.trim()).toBe('Remove the entry for 04 Jan 2026?')
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete')
    expect(del.classList.contains('btn-red')).toBe(true)
    w.vm.deleteEntryModal.show = false
    await w.findAll('.pagehead .actions button')[0].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Import CSV / Excel')
    expect(dialog().querySelector('.note.info strong').textContent).toBe('File format (CSV or Excel):')
    w.vm.importError = 'The file is empty.'
    await nextTick()
    expect(dialog().querySelector('.note.bad').textContent.trim()).toBe('The file is empty.')
    expect([...dialog().querySelectorAll('a.btn')].map((a) => a.getAttribute('href'))).toEqual(['/companies/5/statistica/template'])
  })

  it('asks before deleting the chosen entries, in a ZAVERO dialog that counts them', async () => {
    const w = await openShow()
    w.vm.selectedIds.add(1); w.vm.selectedIds.add(2)
    await nextTick()
    await w.findAll('.sx-entries .sx-head button')[0].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete 2 Entries')
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete 2 Entries')
    expect(del.classList.contains('btn-red')).toBe(true)
  })
})

// ───────────────────────── compare ───────────────────────────────────────
const ALL = [
  { id: 1, name: 'USD / EGP', unit: 'EGP', color: '#3b82f6' },
  { id: 2, name: 'Brent', unit: 'USD/bbl', color: '#f59e0b' },
  { id: 3, name: 'EUR / EGP', unit: 'EGP', color: '#10b981' },
]
const DATA = [
  { id: 1, entries: { '2026-01-01': 10, '2026-01-02': 12, '2026-01-03': 15 } },
  { id: 2, entries: { '2026-01-01': 100, '2026-01-03': 80 } },
  { id: 3, entries: { '2026-01-02': 20 } },
]
const openCompare = (selected = [1, 2], allSeries = ALL, seriesData = DATA) => openPage('Statistica/Compare.vue', { props: { company: COMPANY, allSeries, seriesData, selected } })
const seriesStyles = (root) => painted(root).filter((st) => !/^--series: #[0-9a-f]{6};$/.test(st))

describe('the Statistica compare page in the ZAVERO design', () => {
  it('paints no theme colour inline: each series gives only its saved colour as --series, also in the tooltip', async () => {
    const w = await openCompare()
    expect(seriesStyles(w.element)).toEqual([])
    expect(colourAttrs(w.element)).toEqual([])
    Object.assign(w.vm.compareTooltip, { visible: true, x: 100, date: '2026-01-02', points: [{ id: 1, name: 'USD / EGP', unit: 'EGP', color: '#3b82f6', value: 12, y: 50 }, { id: 2, name: 'Brent', unit: 'USD/bbl', color: '#f59e0b', value: 90, y: null }] })
    await nextTick()
    const tip = document.body.querySelector('.sx-tip')
    expect([...tip.querySelectorAll('.sx-tip-row')].map((r) => [r.getAttribute('style'), ...[...r.children].map((c) => clean(c.textContent))])).toEqual([['--series: #3b82f6;', 'USD / EGP', '12.00 EGP'], ['--series: #f59e0b;', 'Brent', '90.00 USD/bbl']])
    expect(w.findAll('.sx-chart-svg circle').map((c) => c.classes())).toEqual([['sx-hover-dot'], ['sx-hover-halo']])
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head with the way back', async () => {
    const w = await openCompare()
    expect(w.find('.pagehead a.sx-back').attributes('href')).toBe('/companies/5/statistica')
    expect(clean(w.find('.pagehead h2').text())).toBe('📊 Compare Series')
  })

  it('picks the series with buttons that say which ones are chosen, a chosen one in its own colour', async () => {
    const w = await openCompare()
    const picks = () => w.findAll('.sx-pick').map((b) => [clean(b.text()), b.attributes('aria-pressed'), b.classes('on'), b.attributes('style'), b.find('.sx-dot').exists()])
    expect(picks()).toEqual([
      ['USD / EGP EGP', 'true', true, '--series: #3b82f6;', true], ['Brent USD/bbl', 'true', true, '--series: #f59e0b;', true], ['EUR / EGP EGP', 'false', false, '--series: #10b981;', false],
    ])
    expect(w.find('.sx-hint.note.warn').text()).toContain('Series have different units')
    const same = await openCompare([1, 3])
    expect(same.find('.note.warn').exists()).toBe(false)
    const none = await openCompare([])
    expect(none.find('.sx-hint em').text()).toBe('Select 2 or more series to compare them on the chart.')
    expect(none.find('.sx-chart').exists()).toBe(false)
  })

  it('chooses the range with a ZAVERO segmented control and draws each series in its own colour through classes', async () => {
    const w = await openCompare()
    expect(w.findAll('.sx-head .seg button').map((b) => [b.attributes('aria-pressed'), b.classes('btn-line')]).filter(([p]) => p === 'true')).toHaveLength(1)
    expect(w.findAll('g.sx-series').map((g) => [g.attributes('style'), g.findAll('stop').map((s) => s.classes()).flat(), g.find('.sx-line').exists()])).toEqual([
      ['--series: #3b82f6;', ['sx-stop', 'sx-stop'], true], ['--series: #f59e0b;', ['sx-stop', 'sx-stop'], true],
    ])
    expect(w.findAll('.sx-legend .sx-leg').map((l) => [l.attributes('style'), clean(l.text())])).toEqual([['--series: #3b82f6;', 'USD / EGP (EGP)'], ['--series: #f59e0b;', 'Brent (USD/bbl)']])
  })

  it('sums up the chosen series in a ZAVERO table: the total change green or red, none in mute', async () => {
    // EUR / EGP starts at 0, so it has no total change
    const w = await openCompare([1, 2, 3], ALL, [DATA[0], DATA[1], { id: 3, entries: { '2026-01-02': 0, '2026-01-03': 5 } }])
    const rows = w.findAll('.sx-stats tbody tr')
    expect(rows.map((r) => [r.attributes('style'), clean(r.findAll('td')[5].text()), r.findAll('td')[5].classes().filter((c) => ['pos', 'neg', 'mute'].includes(c))])).toEqual([
      ['--series: #3b82f6;', '+50.00%', ['pos']], ['--series: #f59e0b;', '-20.00%', ['neg']], ['--series: #10b981;', '—', ['mute']],
    ])
    expect(rows[0].find('a').attributes('href')).toBe('/companies/5/statistica/1')
  })

  it('says so in a ZAVERO empty state when there is no series at all', async () => {
    const w = await openCompare([], [])
    expect(clean(w.find('.empty').text())).toBe('No series available. Create some series first.')
    expect(w.find('.empty a').attributes('href')).toBe('/companies/5/statistica')
  })
})

// ───────────────────────── multivariate forecast ─────────────────────────
const MV_SERIES = [
  { id: 1, name: 'USD / EGP', unit: 'EGP', color: '#3b82f6' },
  { id: 2, name: 'Brent', unit: 'USD/bbl', color: '#f59e0b' },
  { id: 3, name: 'Gold', unit: 'USD/oz', color: '#10b981' },
]
const MV_RESULT = (o = {}) => ({
  target: {
    id: 1, name: 'USD / EGP', unit: 'EGP', color: '#3b82f6', frequency: 'monthly',
    historical: [{ date: '2026-01-01', value: 10 }, { date: '2026-02-01', value: 12 }, { date: '2026-03-01', value: 11 }],
    forecast: [{ date: '2026-04-01', baseline: 12, value: 13, upper: 15, lower: 11 }, { date: '2026-05-01', baseline: 12.5, value: 12, upper: 14, lower: 10 }],
  },
  predictors: [
    { id: 2, name: 'Brent', unit: 'USD/bbl', color: '#f59e0b', forecast: [{ date: '2026-04-01', value: 80, upper: 85, lower: 75 }] },
    { id: 3, name: 'Gold', unit: 'USD/oz', color: '#10b981', forecast: [] },
  ],
  r_squared: 0.82, overlap_count: 24,
  coefficients: [{ series_id: 2, series_name: 'Brent', coefficient: 0.125 }, { series_id: 3, series_name: 'Gold', coefficient: -0.004 }, { series_id: 99, series_name: 'Old series', coefficient: 0.5 }],
  ...o,
})
const openMv = (props = {}) => openPage('Statistica/MultivariateForcast.vue', { props: { company: COMPANY, allSeries: MV_SERIES, ...props } })

describe('the Statistica multivariate forecast in the ZAVERO design', () => {
  it('uses labelled fields and paints no theme colour inline, empty and with a result', async () => {
    const empty = await openMv()
    expect(unlabelled(empty.element)).toEqual([])
    expect(seriesStyles(empty.element)).toEqual([])
    const w = await openMv({ targetId: 1, predictorIds: [2, 3], result: MV_RESULT() })
    expect(unlabelled(w.element)).toEqual([])
    expect(seriesStyles(w.element)).toEqual([])
    expect(colourAttrs(w.element)).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('explains itself in a ZAVERO note under a page head with the way back', async () => {
    const w = await openMv()
    expect(w.find('.pagehead a.sx-back').text()).toBe('← Statistica')
    expect(w.find('.note.info strong').text()).toBe('How it works:')
  })

  it('chooses the target and the predictors in labelled groups, each chosen one marked', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2] })
    const groups = w.findAll('.sx-choices')
    expect(groups.map((g) => [g.attributes('role'), g.attributes('aria-labelledby')])).toEqual([['radiogroup', 'sx-target-label'], ['group', 'sx-predictors-label']])
    const name = (c) => c.find('.sx-choice-name').text()
    expect(groups[0].findAll('.sx-choice').map((c) => [name(c), c.classes('on'), c.attributes('style')])).toEqual([
      ['USD / EGP', true, '--series: #3b82f6;'], ['Brent', false, '--series: #f59e0b;'], ['Gold', false, '--series: #10b981;'],
    ])
    // the target is not offered as a predictor
    expect(groups[1].findAll('.sx-choice').map((c) => [name(c), c.classes('on')])).toEqual([['Brent', true], ['Gold', false]])
    // with no other series there is nothing to offer as a predictor
    const none = await openMv({ allSeries: [MV_SERIES[0]], targetId: 1 })
    expect(none.findAll('.sx-choices')[1].find('p').text()).toBe('Select a target series first')
  })

  it('runs only with a target and a predictor, and says what is missing', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [] })
    expect(w.find('.sx-run button').attributes('disabled')).toBeDefined()
    expect(w.find('.sx-run span.mute').text()).toBe('Select at least one predictor series')
    const ready = await openMv({ targetId: 1, predictorIds: [2] })
    expect(ready.find('.sx-run button').attributes('disabled')).toBeUndefined()
    expect(ready.find('.sx-run span.mute').exists()).toBe(false)
  })

  it('shows a refusal of the server in a ZAVERO note', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2], error: 'Target series needs at least 4 data points to run a forecast.' })
    expect(w.find('.note.bad').text()).toBe('Target series needs at least 4 data points to run a forecast.')
  })

  it('shows the fit in tiles: R² green, amber or red by its quality', async () => {
    const tones = async (r) => (await openMv({ targetId: 1, predictorIds: [2], result: MV_RESULT({ r_squared: r }) })).findAll('.sx-tiles .tile')[1].find('b').classes().filter((c) => ['pos', 't-amber', 'neg'].includes(c))
    expect([await tones(0.82), await tones(0.6), await tones(0.3)]).toEqual([['pos'], ['t-amber'], ['neg']])
    const w = await openMv({ targetId: 1, predictorIds: [2], result: MV_RESULT() })
    expect(w.findAll('.sx-tiles .tile').map((t) => [...t.element.children].map((c) => clean(c.textContent)))).toEqual([
      ['Target Series', 'USD / EGP'], ['R² (Fit Quality)', '82.0%', 'Strong fit'], ['Overlap Points', '24', 'shared historical dates'], ['Predictors Used', '2', 'series'],
    ])
  })

  it('lists the coefficients, each in its predictor colour and green or red by its sign', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2, 3], result: MV_RESULT() })
    expect(w.findAll('.sx-coef').map((c) => [c.attributes('style') ?? null, clean(c.find('b').text()), c.find('b').classes().filter((k) => ['pos', 'neg'].includes(k))])).toEqual([
      ['--series: #f59e0b;', '+0.125000', ['pos']], ['--series: #10b981;', '-0.004000', ['neg']], [null, '+0.500000', ['pos']],
    ])
  })

  it('draws the chart with classes, and lists the forecast with its change from the baseline green or red', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2], result: MV_RESULT() })
    expect(['.mv-band', '.mv-hist', '.mv-base', '.mv-fc', '.mv-div'].map((c) => w.find(c).exists())).toEqual([true, true, true, true, true])
    expect(w.find('.sx-chart-svg').attributes('aria-label')).toBe('USD / EGP history and adjusted forecast')
    const rows = w.findAll('.mv-table tbody tr')
    expect(rows.map((r) => [clean(r.findAll('td')[5].text()), r.findAll('td')[5].classes().filter((c) => ['pos', 'neg'].includes(c))])).toEqual([['+1.0000', ['pos']], ['-0.5000', ['neg']]])
    expect(rows[0].findAll('td')[2].classes()).toContain('sx-blue')
  })

  it('shows each predictor forecast in a card in its own colour', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2, 3], result: MV_RESULT() })
    const cards = w.findAll('.sx-preds > .card')
    expect(cards.map((c) => [c.attributes('style'), c.find('strong').text()])).toEqual([['--series: #f59e0b;', 'Brent'], ['--series: #10b981;', 'Gold']])
    expect(cards[0].find('tbody td.sx-series-text').text()).toBe('80.0000')
    expect(cards[1].find('tbody td').text()).toBe('Not enough data to forecast this predictor')
  })
})

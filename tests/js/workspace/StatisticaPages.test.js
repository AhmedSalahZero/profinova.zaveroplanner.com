// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: Statistica series list and series page
//  Location: tests/js/workspace/StatisticaPages.test.js
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { inertia } from '../helpers/inertia.js'
import { openPage, text, tick } from '../helpers/behaviour.js'

const COMPANY = { id: 5, name: 'Acme' }
const S = (id, o = {}) => ({ id, name: `Series ${id}`, category: 'fx_rates', unit: 'EGP', frequency: 'daily', color: '#3b82f6', description: null, source: null, latest_value: 50, entries_count: 10, sparkline: [], ...o })
const as = (role, superAdmin = false) => ({ page: { auth: { user: { id: 1, role, is_super_admin: superAdmin, company_id: 5 } } } })
beforeEach(() => {
  Object.values(inertia.router).forEach((f) => f.mockReset?.())
  inertia.page.props.auth = { user: { id: 1, role: 'company_admin', is_super_admin: true, company_id: 5 } }
})

// ───────────────────────── Series list ───────────────────────────────────
const openIndex = (series = [S(1), S(2, { category: 'oil_energy' }), S(3, { category: 'oil_energy' })], extra = {}) =>
  openPage('Statistica/Index.vue', { props: { company: COMPANY, series }, ...extra })

describe('Statistica list', () => {
  it('opens without errors', async () => { const w = await openIndex(); expect(w.problems).toEqual([]) })
  it('shows everything under All and filters by category', async () => {
    const w = await openIndex()
    expect(w.vm.filteredSeries).toHaveLength(3)
    w.vm.activeCategory = 'oil_energy'; expect(w.vm.filteredSeries.map((s) => s.id)).toEqual([2, 3])
  })
  it('counts per category', async () => {
    const w = await openIndex()
    expect(w.vm.countByCategory('all')).toBe(3); expect(w.vm.countByCategory('oil_energy')).toBe(2); expect(w.vm.countByCategory('custom')).toBe(0)
  })
  it('a preset fills the name, unit, frequency and source', async () => {
    const w = await openIndex(); w.vm.openCreate()
    w.vm.applyPreset(w.vm.presets.oil_energy[0])
    expect(w.vm.form).toMatchObject({ name: 'Brent Crude Oil', unit: 'USD/bbl', frequency: 'daily', source: 'ICE' })
  })
  it('create posts to the company address and closes on success', async () => {
    const w = await openIndex(); w.vm.openCreate(); w.vm.form.name = 'Gold'
    w.vm.saveForm()
    const [url, data, opts] = inertia.router.post.mock.calls[0]
    expect(url).toBe('/companies/5/statistica'); expect(data.name).toBe('Gold')
    opts.onSuccess(); expect(w.vm.modal.show).toBe(false)
  })
  it('edit loads the series and puts to its address', async () => {
    const w = await openIndex(); w.vm.openEdit(S(2, { description: 'x' }))
    expect(w.vm.form.name).toBe('Series 2'); expect(w.vm.modal.editing).toBe(2)
    w.vm.saveForm(); expect(inertia.router.put.mock.calls[0][0]).toBe('/companies/5/statistica/2')
  })
  it('a new series starts blank after an edit', async () => {
    const w = await openIndex(); w.vm.openEdit(S(2)); w.vm.openCreate()
    expect(w.vm.form.name).toBe(''); expect(w.vm.modal.editing).toBeNull()
  })
  it('delete asks, then deletes the right series', async () => {
    const w = await openIndex(); w.vm.confirmDelete(S(3)); expect(w.vm.deleteModal.show).toBe(true)
    w.vm.executeDelete(); expect(inertia.router.delete.mock.calls[0][0]).toBe('/companies/5/statistica/3')
  })
  it('sparkline needs two points and stays inside its box', async () => {
    const w = await openIndex()
    expect(w.vm.buildSparkline([{ value: 1 }], 100, 20)).toBe('')
    const path = w.vm.buildSparkline([{ value: 1 }, { value: 3 }, { value: 2 }], 100, 20)
    const ys = [...path.matchAll(/,([\d.]+)/g)].map((m) => +m[1])
    expect(Math.min(...ys)).toBeGreaterThanOrEqual(4); expect(Math.max(...ys)).toBeLessThanOrEqual(16)
    expect(w.vm.buildSparklineFill([{ value: 1 }, { value: 3 }], 100, 20)).toMatch(/Z$/)
  })
  it('a flat series does not divide by zero', async () => {
    const w = await openIndex(); expect(w.vm.buildSparkline([{ value: 5 }, { value: 5 }], 100, 20)).not.toContain('NaN')
  })
  it('formats values and dates', async () => {
    const w = await openIndex()
    expect(w.vm.formatValue(null)).toBe('—'); expect(w.vm.formatValue(1234.567)).toBe('1,234.57'); expect(w.vm.formatValue(1.5)).toBe('1.50')
    expect(w.vm.formatDate('2026-03-01')).toBe('01 Mar 2026')
  })
  it('only admins and managers can edit', async () => {
    expect((await openIndex(undefined, as('viewer'))).vm.canEdit).toBeFalsy()
    expect((await openIndex(undefined, as('manager'))).vm.canEdit).toBe(true)
    expect((await openIndex(undefined, as('viewer', true))).vm.canEdit).toBe(true)
  })
})

// ───────────────────────── One series ────────────────────────────────────
const E = (id, date, value) => ({ id, entry_date: date, value, notes: null })
const ENTRIES = [E(1, '2026-01-01', 10), E(2, '2026-01-02', 12), E(3, '2026-01-03', 11), E(4, '2026-01-04', 15)]
const FORECAST = [{ date: '2026-01-05', value: 16, upper: 20, lower: 12 }, { date: '2026-01-06', value: 17, upper: 24, lower: 10 }]
const SERIES = { id: 9, category: 'fx_rates', name: 'USD / EGP', unit: 'EGP', color: '#10b981', frequency: 'daily' }
const openShow = (props = {}, extra = {}) => openPage('Statistica/Show.vue', {
  props: { company: COMPANY, series: SERIES, entries: ENTRIES, forecast: FORECAST, growth: { pop: [], yoy: [] }, filters: { mode: 'all' }, ...props }, ...extra })

describe('Statistica series page', () => {
  it('opens without errors', async () => { const w = await openShow(); expect(w.problems).toEqual([]) })
  it('shows the change since the previous entry', async () => {
    const w = await openShow()
    expect(w.vm.popChange).toBe(4); expect(w.vm.popChangePct).toBeCloseTo(36.36, 2)
    expect(w.vm.latestEntry.value).toBe(15)
  })
  it('has no change with one entry or a zero previous value', async () => {
    expect((await openShow({ entries: [E(1, '2026-01-01', 5)] })).vm.popChange).toBeNull()
    expect((await openShow({ entries: [E(1, '2026-01-01', 0), E(2, '2026-01-02', 5)] })).vm.popChangePct).toBeNull()
  })
  it('lists newest first and works out each row\'s change', async () => {
    const w = await openShow()
    expect(w.vm.reversedEntries.map((e) => e.id)).toEqual([4, 3, 2, 1])
    expect(w.vm.entryChange(0)).toBe(4); expect(w.vm.entryChange(3)).toBeNull()
  })

  describe('the chart', () => {
    it('history and forecast share one scale, so the forecast starts where history ends', async () => {
      const w = await openShow()
      const last = w.vm.chartData.points.at(-1)
      const start = w.vm.forecastLinePath.match(/^M([\d.]+),([\d.]+)/)
      expect(+start[1]).toBeCloseTo(last.x, 6); expect(+start[2]).toBeCloseTo(last.y, 6)
    })
    it('the history line is squeezed to leave room for the forecast', async () => {
      const w = await openShow()
      const withF = w.vm.chartData.points.at(-1).x
      w.vm.showForecast = false; await tick()
      expect(w.vm.chartData.points.at(-1).x).toBeGreaterThan(withF)
      expect(w.vm.forecastLinePath).toBe('')
    })
    it('the vertical range includes the upper and lower limits', async () => {
      const w = await openShow()
      expect(w.vm.scale.maxVal).toBe(24); expect(w.vm.scale.minVal).toBe(10)
      const ys = w.vm.chartData.points.map((p) => p.y)
      expect(Math.min(...ys)).toBeGreaterThan(10); expect(Math.max(...ys)).toBeLessThanOrEqual(190)
    })
    it('the forecast band sits above the line and below it', async () => {
      const w = await openShow()
      const yOf = (path, i) => +path.split(/ L|M/).filter(Boolean)[i].split(',')[1]
      expect(yOf(w.vm.forecastUpperPath, 0)).toBeLessThan(yOf(w.vm.forecastLowerPath, 0))
      expect(w.vm.forecastBandPath).toMatch(/Z$/)
    })
    it('the tooltip finds the nearest point, including forecast points', async () => {
      const w = await openShow()
      const rect = { left: 0, width: 800, top: 0, height: 200 }
      w.vm.chartSvgRef = { getBoundingClientRect: () => rect }
      const sc = w.vm.scale
      w.vm.onChartMouseMove({ clientX: sc.toX(1) })
      expect(w.vm.tooltip).toMatchObject({ visible: true, value: 12, isForecast: false, upper: null })
      w.vm.onChartMouseMove({ clientX: sc.toX(5) })
      expect(w.vm.tooltip).toMatchObject({ value: 17, isForecast: true, upper: 24, lower: 10 })
      w.vm.onChartMouseLeave(); expect(w.vm.tooltip.visible).toBe(false)
    })
    it('the tooltip dot sits exactly on the drawn point', async () => {
      const w = await openShow()
      w.vm.chartSvgRef = { getBoundingClientRect: () => ({ left: 0, width: 800, top: 0, height: 200 }) }
      const p = w.vm.chartData.points[2]
      w.vm.onChartMouseMove({ clientX: p.x })
      expect(w.vm.tooltip.x).toBeCloseTo(p.x, 6); expect(w.vm.tooltip.y).toBeCloseTo(p.y, 6)
    })
    it('one entry draws nothing instead of crashing', async () => {
      const w = await openShow({ entries: [E(1, '2026-01-01', 5)] })
      expect(w.vm.chartData.points).toEqual([]); expect(w.vm.forecastLinePath).toBe('')
      expect(w.problems).toEqual([])
    })
    it('a flat history does not give NaN', async () => {
      const w = await openShow({ entries: [E(1, '2026-01-01', 5), E(2, '2026-01-02', 5)], forecast: [] })
      expect(w.vm.chartData.linePath).not.toContain('NaN')
    })
    it('growth bars go up for gains and down for falls', async () => {
      const w = await openShow({ growth: { pop: [{ date: '2026-01-02', pct: 10 }, { date: '2026-01-03', pct: -5 }], yoy: [{ pct: 7.5 }] } })
      expect(w.vm.growthBars.map((b) => b.positive)).toEqual([true, false])
      expect(w.vm.growthBars[0].h).toBeGreaterThan(w.vm.growthBars[1].h)
      expect(w.vm.lastYoy).toBe(7.5)
    })
  })

  describe('date ranges', () => {
    it('All goes to the plain address with no dates', async () => {
      const w = await openShow(); w.vm.applyQuickRange('all')
      expect(inertia.router.get.mock.calls[0][0]).toBe('/companies/5/statistica/9')
      expect(inertia.router.get.mock.calls[0][1]).toEqual({ start_date: '', end_date: '' })
    })
    it('3M asks for the last 90 days ending today', async () => {
      const w = await openShow(); w.vm.applyQuickRange('3m')
      const { start_date, end_date } = inertia.router.get.mock.calls[0][1]
      expect(Math.round((Date.parse(end_date) - Date.parse(start_date)) / 86400000)).toBe(90)
      const n = new Date(); expect(end_date).toBe(`${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, '0')}-${String(n.getDate()).padStart(2, '0')}`)
    })
    it('custom range needs both dates', async () => {
      const w = await openShow(); w.vm.customStart = '2026-01-01'; w.vm.applyCustomRange()
      expect(inertia.router.get).not.toHaveBeenCalled()
      w.vm.customEnd = '2026-02-01'; w.vm.applyCustomRange(); expect(inertia.router.get).toHaveBeenCalled()
    })
    it.each([[30, '1m'], [90, '3m'], [180, '6m'], [365, '1y']])('a %i-day filter highlights %s', async (days, key) => {
      const s = new Date('2026-01-01T00:00:00Z'), e = new Date(s.getTime() + days * 86400000)
      const w = await openShow({ filters: { mode: 'range', start_date: s.toISOString().slice(0, 10), end_date: e.toISOString().slice(0, 10) } })
      expect(w.vm.activeQuickRange).toBe(key)
    })
    it('no filter highlights All', async () => { expect((await openShow()).vm.activeQuickRange).toBe('all') })
  })

  describe('entries', () => {
    it('a new entry starts today (local) with nothing typed', async () => {
      const w = await openShow(); w.vm.openEntryModal(null); const n = new Date()
      expect(w.vm.entryForm.entry_date).toBe(`${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, '0')}-${String(n.getDate()).padStart(2, '0')}`)
      expect(w.vm.entryForm.value).toBe('')
    })
    it('post for new, put for edit, closing on success', async () => {
      const w = await openShow(); w.vm.openEntryModal(null); w.vm.entryForm.value = 5; w.vm.saveEntry()
      expect(inertia.router.post.mock.calls[0][0]).toBe('/companies/5/statistica/9/entries')
      inertia.router.post.mock.calls[0][2].onSuccess(); expect(w.vm.entryModal.show).toBe(false)
      w.vm.openEntryModal(ENTRIES[1]); w.vm.saveEntry()
      expect(inertia.router.put.mock.calls[0][0]).toBe('/companies/5/statistica/9/entries/2')
    })
    it('delete one entry', async () => {
      const w = await openShow(); w.vm.confirmDeleteEntry(ENTRIES[0]); w.vm.executeDeleteEntry()
      expect(inertia.router.delete.mock.calls[0][0]).toBe('/companies/5/statistica/9/entries/1')
    })
  })

  describe('selecting and bulk delete', () => {
    it('select all, some, none', async () => {
      const w = await openShow()
      w.vm.toggleSelect(1); expect(w.vm.someSelected).toBe(true); expect(w.vm.allSelected).toBe(false)
      w.vm.toggleSelectAll(); expect(w.vm.allSelected).toBe(true)
      w.vm.toggleSelectAll(); expect(w.vm.selectedIds.size).toBe(0)
    })
    it('nothing selected means no confirmation window', async () => {
      const w = await openShow(); w.vm.confirmBulkDelete(); expect(w.vm.bulkDeleteModal.show).toBe(false)
    })
    it('sends the selected ids and clears the selection on success', async () => {
      const w = await openShow(); w.vm.toggleSelect(2); w.vm.toggleSelect(4); w.vm.confirmBulkDelete(); w.vm.executeBulkDelete()
      const [url, data, opts] = inertia.router.post.mock.calls[0]
      expect(url).toBe('/companies/5/statistica/9/bulk-delete'); expect(data.ids.sort()).toEqual([2, 4])
      opts.onSuccess(); expect(w.vm.selectedIds.size).toBe(0); expect(w.vm.bulkDeleteModal.show).toBe(false)
    })
  })

  describe('import', () => {
    it('does nothing without a file', async () => { const w = await openShow(); w.vm.submitImport(); expect(inertia.router.post).not.toHaveBeenCalled() })
    it('sends the file as a form and shows the server\'s reason on failure', async () => {
      const w = await openShow(); w.vm.importForm.file = new File(['x'], 'a.xlsx'); w.vm.submitImport()
      const [url, data, opts] = inertia.router.post.mock.calls[0]
      expect(url).toBe('/companies/5/statistica/9/import'); expect(data).toBeInstanceOf(FormData); expect(opts.forceFormData).toBe(true)
      opts.onError({ file: 'Wrong columns' }); expect(w.vm.importError).toBe('Wrong columns'); expect(w.vm.importLoading).toBe(false)
      w.vm.submitImport(); inertia.router.post.mock.calls[1][2].onError({}); expect(w.vm.importError).toContain('Import failed')
    })
    it('success closes the window and forgets the file', async () => {
      const w = await openShow(); w.vm.importForm.file = new File(['x'], 'a.xlsx'); w.vm.importModal.show = true; w.vm.submitImport()
      inertia.router.post.mock.calls[0][2].onSuccess(); expect(w.vm.importModal.show).toBe(false); expect(w.vm.importForm.file).toBeNull()
    })
  })

  it('formats numbers and dates', async () => {
    const w = await openShow()
    expect(w.vm.formatValue(undefined)).toBe('—'); expect(w.vm.formatValue(1234.5)).toBe('1,234.5'); expect(w.vm.formatValue(2)).toBe('2.00')
    expect(w.vm.formatDate('2026-03-01')).toBe('01 Mar 2026'); expect(w.vm.formatDateShort('2026-03-01')).toBe('01 Mar')
  })
  it('only admins and managers can edit', async () => {
    expect((await openShow({}, as('analyst'))).vm.canEdit).toBeFalsy(); expect((await openShow({}, as('company_admin'))).vm.canEdit).toBe(true)
  })
})

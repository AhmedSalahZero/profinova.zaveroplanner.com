// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: Statistica Compare and Multivariate forecast
//  Location: tests/js/workspace/StatisticaCompareForecast.test.js
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { inertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'

const COMPANY = { id: 5, name: 'Acme' }
beforeEach(() => { Object.values(inertia.router).forEach((f) => f.mockReset?.()) })

// ───────────────────────── Compare ───────────────────────────────────────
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
const openCompare = (selected = [1, 2]) => openPage('Statistica/Compare.vue', { props: { company: COMPANY, allSeries: ALL, seriesData: DATA, selected } })

describe('Statistica Compare', () => {
  it('opens without errors', async () => { const w = await openCompare(); expect(w.problems).toEqual([]) })
  it('only draws the selected series', async () => {
    const w = await openCompare(); expect(w.vm.activeSeriesData.map((s) => s.id)).toEqual([1, 2])
  })
  it('ticking a series adds it and reloads with the list', async () => {
    const w = await openCompare([1]); w.vm.toggleSeries(2)
    expect(w.vm.selectedSeriesIds).toEqual([1, 2])
    const [url, data, opts] = inertia.router.get.mock.calls[0]
    expect(url).toBe('/companies/5/statistica/compare'); expect(data).toEqual({ series: '1,2' }); expect(opts.replace).toBe(true)
  })
  it('unticking removes it', async () => {
    const w = await openCompare([1, 2]); w.vm.toggleSeries(1)
    expect(w.vm.selectedSeriesIds).toEqual([2]); expect(inertia.router.get.mock.calls[0][1]).toEqual({ series: '2' })
  })
  it('warns about different units only when they differ', async () => {
    expect((await openCompare([1, 2])).vm.hasDualAxis).toBe(true)
    expect((await openCompare([1, 3])).vm.hasDualAxis).toBe(false)
  })
  it('works out latest, min, max, average and total change per series', async () => {
    const w = await openCompare([1]); const st = w.vm.seriesStats[0]
    expect(st).toMatchObject({ latest: 15, min: 10, max: 15, count: 3, totalChangePct: 50 })
    expect(st.avg).toBeCloseTo(12.3333, 3)
  })
  it('no total change when the first value is zero; empty series is safe', async () => {
    const w = await openPage('Statistica/Compare.vue', { props: { company: COMPANY, allSeries: ALL, seriesData: [{ id: 1, entries: { a: 0, b: 5 } }, { id: 2, entries: {} }], selected: [1, 2] } })
    expect(w.vm.seriesStats[0].totalChangePct).toBeNull()
    expect(w.vm.seriesStats[1]).toMatchObject({ latest: null, count: 0 })
  })
  it('draws one line per series over a common time axis', async () => {
    const w = await openCompare(); const lines = w.vm.chartSeriesData
    expect(lines).toHaveLength(2); expect(lines.every((l) => l.linePath.startsWith('M'))).toBe(true)
    expect(lines[0].linePath).not.toContain('NaN')
  })
  it('a series with a single point draws no line but does not crash', async () => {
    const w = await openCompare([1, 3]); expect(w.vm.chartSeriesData.find((l) => l.id === 3).linePath).toBe('')
  })
  it('needs at least two dates to draw', async () => {
    const w = await openPage('Statistica/Compare.vue', { props: { company: COMPANY, allSeries: ALL, seriesData: [{ id: 1, entries: { '2026-01-01': 1 } }], selected: [1] } })
    expect(w.vm.chartSeriesData).toEqual([])
  })
  it('range filter keeps only recent entries', async () => {
    const w = await openCompare(); const d = (n) => new Date(Date.now() - n * 86400000).toISOString().slice(0, 10)
    w.vm.selectedRange = '1m'
    expect(Object.keys(w.vm.filterByRange({ [d(5)]: 1, [d(100)]: 2 }))).toEqual([d(5)])
    w.vm.selectedRange = 'all'; expect(Object.keys(w.vm.filterByRange({ [d(100)]: 2 }))).toHaveLength(1)
  })
  it('five evenly spaced y ticks from the lowest to the highest value', async () => {
    const w = await openCompare([1]); const t = w.vm.primaryYTicks
    expect(t).toHaveLength(5); expect(t[0].value).toBe(10); expect(t[4].value).toBe(15)
  })
  it('the tooltip lists each series that has a value on the hovered date', async () => {
    const w = await openCompare()
    w.vm.compareSvgRef = { getBoundingClientRect: () => ({ left: 0, width: 800, top: 0, height: 240 }) }
    w.vm.onCompareMouseMove({ clientX: 65 })
    expect(w.vm.compareTooltip.date).toBe('2026-01-01'); expect(w.vm.compareTooltip.points.map((p) => p.value)).toEqual([10, 100])
    w.vm.onCompareMouseMove({ clientX: 400 })
    expect(w.vm.compareTooltip.date).toBe('2026-01-02'); expect(w.vm.compareTooltip.points.map((p) => p.id)).toEqual([1])
    w.vm.onCompareMouseLeave(); expect(w.vm.compareTooltip.visible).toBe(false)
  })
  it('formats values', async () => {
    const w = await openCompare(); expect(w.vm.formatValue(null)).toBe('—'); expect(w.vm.formatValue(12345)).toBe('12,345')
  })
})

// ───────────────────────── Multivariate forecast ─────────────────────────
const SER = [{ id: 1, name: 'USD / EGP' }, { id: 2, name: 'Brent' }, { id: 3, name: 'Gold' }]
const RESULT = (o = {}) => ({
  r_squared: 0.8, predictors: [{ id: 2, color: '#f59e0b' }],
  target: {
    historical: [{ date: '2026-01-01', value: 10 }, { date: '2026-02-01', value: 12 }, { date: '2026-03-01', value: 11 }],
    forecast: [{ date: '2026-04-01', value: 13, baseline: 12, upper: 15, lower: 11 }, { date: '2026-05-01', value: 14, baseline: 12, upper: 17, lower: 11 }],
  }, ...o,
})
const openMv = (props = {}) => openPage('Statistica/MultivariateForcast.vue', { props: { company: COMPANY, allSeries: SER, ...props } })

describe('Statistica Multivariate forecast', () => {
  it('opens empty and with a result without errors', async () => {
    expect((await openMv()).problems).toEqual([]); expect((await openMv({ targetId: 1, predictorIds: [2], result: RESULT() })).problems).toEqual([])
  })
  it('cannot run until a target and a predictor are chosen', async () => {
    const w = await openMv(); expect(w.vm.canRun).toBe(false)
    w.vm.selectedTarget = 1; expect(w.vm.canRun).toBe(false)
    w.vm.selectedPredictors = [2]; expect(w.vm.canRun).toBe(true)
  })
  it('the target cannot also be a predictor', async () => {
    const w = await openMv({ targetId: 1 }); expect(w.vm.predictorCandidates.map((s) => s.id)).toEqual([2, 3])
  })
  it('does not navigate when it cannot run', async () => {
    const w = await openMv(); w.vm.runForecast(); expect(inertia.router.get).not.toHaveBeenCalled()
  })
  it('runs through the named route with target and predictors', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2, 3] }); w.vm.runForecast()
    const [url, data] = inertia.router.get.mock.calls[0]
    expect(url).toContain('statistica'); expect(data).toEqual({ target: 1, predictors: '2,3' })
  })
  it.each([[0.8, 'Strong fit', 'pos'], [0.6, 'Moderate fit', 't-amber'], [0.3, 'Weak fit', 'neg'], [0.1, 'Poor fit', 'neg']])('R2 %s is called "%s"', async (r, label, colour) => {
    const w = await openMv({ targetId: 1, predictorIds: [2], result: RESULT({ r_squared: r }) })
    expect(w.vm.rSquaredLabel).toBe(label); expect(w.vm.rSquaredColor).toBe(colour)
  })
  it('predictor colour falls back to the violet token when the predictor is not known', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2], result: RESULT() })
    // null leaves --series unset, so the dot takes var(--k4), the violet the page used to hard-code
    expect(w.vm.predictorColor(2)).toBe('#f59e0b'); expect(w.vm.predictorColor(99)).toBeNull()
  })
  it('the forecast line starts where the history ends and the divider is there too', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2], result: RESULT() })
    const startX = +w.vm.forecastPoints.split(' ')[0].split(',')[0]
    expect(startX).toBeCloseTo(w.vm.dividerX, 6)
    expect(w.vm.baselinePoints.split(' ')[0]).toBe(w.vm.forecastPoints.split(' ')[0])
  })
  it('the vertical range covers history, forecast, baseline and both limits', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2], result: RESULT() })
    expect(w.vm.minVal).toBe(10); expect(w.vm.maxVal).toBe(17)
  })
  it('the confidence band is closed and has no NaN', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2], result: RESULT() })
    expect(w.vm.confidenceBandPath).toMatch(/Z$/); expect(w.vm.confidenceBandPath).not.toContain('NaN')
    expect((await openMv({ targetId: 1, predictorIds: [2], result: RESULT({ target: { historical: RESULT().target.historical, forecast: [] } }) })).vm.confidenceBandPath).toBe('')
  })
  it('without a result nothing is drawn', async () => {
    const w = await openMv(); expect(w.vm.historicalPoints).toBe(''); expect(w.vm.forecastPoints).toBe(''); expect(w.vm.dividerX).toBeNull(); expect(w.vm.xLabels).toEqual([])
  })
  it('x labels are year-month; y ticks are within range', async () => {
    const w = await openMv({ targetId: 1, predictorIds: [2], result: RESULT() })
    expect(w.vm.xLabels[0].text).toBe('2026-01')
    expect(w.vm.yTicks.every((t) => t >= 10 && t <= 17.1)).toBe(true); expect(w.vm.yTicks.length).toBeLessThanOrEqual(7)
  })
  it('formats ticks and numbers', async () => {
    const w = await openMv()
    expect(w.vm.formatTick(2500)).toBe('2.5k'); expect(w.vm.formatTick(0.5)).toBe('0.500'); expect(w.vm.formatTick(12)).toBe('12.00')
    expect(w.vm.fmt(null)).toBe('—'); expect(w.vm.fmt(1.5)).toBe('1.5000')
  })
  it('shows a server error', async () => {
    const w = await openMv({ error: 'Not enough overlapping data' }); expect(document.body.textContent).toContain('Not enough overlapping data')
  })
})

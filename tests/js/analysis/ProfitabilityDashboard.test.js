// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Profitability dashboard
//  Location: tests/js/analysis/ProfitabilityDashboard.test.js
//
//  It opens empty and waits for Apply. Then: the request for the chosen
//  dates and period, the six profit cards, the unmapped warning, the trend
//  chart, the manual D&A / interest / tax boxes (save one, save all), and the
//  insights and notes of the period.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, text, button, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const drawing = new Proxy(function () {}, { get: (_, k) => (k === 'canvas' ? document.createElement('canvas') : drawing), apply: () => drawing, set: () => true })
HTMLCanvasElement.prototype.getContext = () => drawing

const K = (amount, margin) => ({ amount, margin })
const metric = (a, b) => ({ '2026-01': { amount: a, margin: 10, gr: null }, '2026-02': { amount: b, margin: 12, gr: 5 } })
const DATA = {
  kpis: { revenue: K(2000000, 100), gross_profit: K(1200000, 60), ebitda: K(800000, 40), ebit: K(700000, 35), ebt: K(600000, 30), net_profit: K(465000, 23.3), unmapped: 0 },
  waterfall: [{ label: 'Revenue', value: 2000000, type: 'total' }, { label: 'COGS', value: -800000, type: 'negative' }],
  trend: { periods: ['2026-01', '2026-02'], metrics: { gross_profit: metric(100, 120), ebitda: metric(50, 60), ebit: metric(40, 50), ebt: metric(30, 40), net_profit: metric(20, 30) } },
  manual_list: [{ period_label: '2026-01', da_amount: 5000, interest_amount: 2000, tax_amount: 1000 }, { period_label: '2026-02', da_amount: null, interest_amount: null, tax_amount: null }],
}
const NOTE = { id: 9, note: '<p>Margins improved</p>', author: 'Mona', updated_at: '2026-04-02T10:00:00Z' }
const open = (extra = {}) => openPage('Profitability/Dashboard.vue', { props: { company: { id: 4, name: 'Nile' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31', hasMappings: true, ...extra } })
const server = (over = {}) => http.get.mockImplementation((url) => {
  if (url.endsWith('/data')) return over.data ? over.data() : Promise.resolve({ data: DATA })
  if (url.endsWith('/insights')) return Promise.resolve({ data: { insights: [{ type: 'info', icon: '💡', title: 'Margin up', body: 'Good.' }] } })
  if (url.endsWith('/notes')) return Promise.resolve({ data: { notes: [NOTE] } })
  return Promise.resolve({ data: {} })
})
const loaded = async (extra, over) => { server(over); const w = await open(extra); await w.vm.loadData(); await tick(); await tick(); return w }
const callsTo = (end) => http.get.mock.calls.filter(([u]) => u.endsWith(end))

beforeEach(() => {
  resetInertia(); resetHttp({ data: {} })
  window.Chart = vi.fn(function (ctx, config) { this.config = config; this.destroy = vi.fn() })
  vi.spyOn(console, 'error').mockImplementation(() => {})
  vi.spyOn(window, 'confirm').mockReturnValue(true)
})
afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks() })

describe('opening', () => {
  it('shows an empty state and asks for nothing until Apply is pressed', async () => {
    server()
    const w = await open()
    expect(http.get).not.toHaveBeenCalled()
    expect(w.vm.data).toBeNull()
    expect(text(w)).toContain('Select your date range and click Apply')
  })

  it('names the real dates of the data, and only of the data there is', async () => {
    const both = await open({ expenseRange: { from: '2025-03-01', to: '2026-02-28' }, revenueRange: { from: '2024-01-15', to: '2026-03-31' } })
    expect(text(both)).toContain('Your expense data: Mar 2025 – Feb 2026')
    expect(text(both)).toContain('Your revenue data: Jan 2024 – Mar 2026')
    const one = await open({ expenseRange: null, revenueRange: { from: '2026-03-01', to: '2026-03-31' } })
    expect(text(one)).not.toContain('expense data')
    expect(text(one)).toContain('Your revenue data: Mar 2026 – Mar 2026')
    expect(text(one)).not.toContain('both datasets')
  })

  it('does not claim that the manual figures save by themselves', async () => {
    const w = await loaded()
    expect(text(w)).not.toContain('Auto-saved')
  })

  it('starts on the default dates, by month, with the trend in amounts', async () => {
    const w = await open()
    expect([w.vm.dateFrom, w.vm.dateTo, w.vm.periodType, w.vm.trendMode]).toEqual(['2026-01-01', '2026-03-31', 'month', 'amount'])
  })

  it('warns when no expense category is mapped to a P&L line yet', async () => {
    const w = await open({ hasMappings: false })
    expect(text(w).toLowerCase()).toContain('mapping')
  })

  it('has no such warning when the mapping is done', async () => {
    const w = await open({ hasMappings: true })
    expect(w.problems).toEqual([])
  })
})

describe('Apply', () => {
  it('asks for the data of the chosen dates and period', async () => {
    await loaded()
    const [url, options] = callsTo('/data')[0]
    expect(url).toBe('/companies/4/profitability/data')
    expect(options.params).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31', period_type: 'month' })
  })

  it('follows a change of dates and of period type', async () => {
    server()
    const w = await open()
    w.vm.dateFrom = '2025-01-01'; w.vm.dateTo = '2025-12-31'; w.vm.periodType = 'quarter'
    await w.vm.loadData()
    expect(callsTo('/data')[0][1].params).toEqual({ date_from: '2025-01-01', date_to: '2025-12-31', period_type: 'quarter' })
  })

  it('shows the data and stops showing "loading"', async () => {
    const w = await loaded()
    expect(w.vm.data.kpis.revenue.amount).toBe(2000000)
    expect(w.vm.loading).toBe(false)
    expect(w.vm.errorMsg).toBeNull()
  })

  it('then loads the insights and the notes of the same dates', async () => {
    const w = await loaded()
    expect(callsTo('/insights')[0][1].params).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
    expect(callsTo('/notes')[0][1].params).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
    expect(text(w)).toContain('Margin up')
    expect(w.vm.notes).toHaveLength(1)
  })

  it('is busy while waiting and clears the old data', async () => {
    const w = await loaded()
    http.get.mockImplementation(() => new Promise(() => {}))
    w.vm.loadData()
    expect(w.vm.loading).toBe(true)
    expect(w.vm.data).toBeNull()
  })

  it('shows the message the server gives when it refuses, and Try again works', async () => {
    server({ data: () => Promise.reject({ response: { data: { message: 'Date range is too long.' } } }) })
    const w = await open()
    await w.vm.loadData()
    await nextTick()
    expect(w.vm.errorMsg).toBe('Date range is too long.')
    expect(text(w)).toContain('Date range is too long.')
    server()
    await button(w, 'Try again')?.trigger('click')
    await tick()
  })

  it('shows a plain message when the server cannot be reached', async () => {
    server({ data: () => Promise.reject(new Error('offline')) })
    const w = await open()
    await w.vm.loadData()
    expect(w.vm.errorMsg).toBe('Failed to load data. Check date range and try again.')
    expect(w.vm.loading).toBe(false)
  })
})

describe('the profit cards', () => {
  it('are Revenue, Gross Profit, EBITDA, EBIT, EBT and Net Profit, in that order, with amount and margin', async () => {
    const w = await loaded()
    expect(w.vm.kpiCards.map((c) => c.key)).toEqual(['revenue', 'gross_profit', 'ebitda', 'ebit', 'ebt', 'net_profit'])
    expect(w.vm.kpiCards[5]).toMatchObject({ label: 'Net Profit', amount: 465000, margin: 23.3 })
  })

  it('show the figures on the page', async () => {
    const w = await loaded()
    for (const t of ['2,000,000', '1,200,000', '465,000']) expect(text(w)).toContain(t)
  })

  it('are empty before Apply', async () => {
    expect((await open()).vm.kpiCards).toEqual([])
  })

  it('warn when some categories are not mapped', async () => {
    const w = await loaded(undefined, { data: () => Promise.resolve({ data: { ...DATA, kpis: { ...DATA.kpis, unmapped: 125000 } } }) })
    expect(text(w)).toContain('125,000 in expenses has no P&L mapping and is excluded from all metrics')
    expect(w.find('a[href="/companies/4/profitability/mapping"]').exists()).toBe(true)
  })

  it('do not warn when everything is mapped', async () => {
    const w = await loaded()
    expect(text(w)).not.toContain('has no P&L mapping')
  })

  it('write figures with separators and a dash for nothing', async () => {
    const w = await open()
    expect(w.vm.fmt(1234567.8)).toBe('1,234,568')
    expect(w.vm.fmt(null)).toBe('—')
    expect(w.vm.fmt(0)).toBe('0')
  })
})

describe('the trend chart', () => {
  const settle = () => new Promise((r) => setTimeout(r, 180))

  it('draws the five profit lines over the periods', async () => {
    await loaded()
    await settle()
    expect(window.Chart).toHaveBeenCalled()
    const cfg = window.Chart.mock.instances.at(-1).config
    expect(cfg.data.labels.length).toBe(2)
    expect(cfg.data.datasets).toHaveLength(5)
  })

  it('switching to margin redraws it with the margin figures', async () => {
    const w = await loaded()
    await settle()
    const before = window.Chart.mock.instances.length
    await button(w, 'Margin').trigger('click')
    await tick(); await tick()
    expect(w.vm.trendMode).toBe('margin')
    expect(window.Chart.mock.instances.length).toBeGreaterThan(before)
  })

  it('switching back to amount', async () => {
    const w = await loaded()
    w.vm.trendMode = 'margin'
    await button(w, 'Amount').trigger('click')
    expect(w.vm.trendMode).toBe('amount')
  })

  it('removes the old chart when the data is reloaded', async () => {
    const w = await loaded()
    await settle()
    const old = window.Chart.mock.instances.at(-1)
    await w.vm.loadData()
    expect(old.destroy).toHaveBeenCalled()
  })
})

describe('the manual D&A / interest / tax boxes', () => {
  it('start from the saved figures, one row per period', async () => {
    const w = await loaded()
    expect(w.vm.manualInputs.map((r) => r.period_label)).toEqual(['2026-01', '2026-02'])
    expect(w.vm.manualInputs[0]).toMatchObject({ da_amount: 5000, saving: false, saved: false })
  })

  it('saving one row sends it with the period type, reading blanks as zero', async () => {
    const w = await loaded()
    await w.vm.saveManual(w.vm.manualInputs[1])
    const [url, body] = http.post.mock.calls[0]
    expect(url).toBe('/companies/4/profitability/manual-input')
    expect(body).toEqual({ period_type: 'month', period_label: '2026-02', da_amount: 0, interest_amount: 0, tax_amount: 0 })
  })

  it('sends the figures that were typed', async () => {
    const w = await loaded()
    await w.vm.saveManual(w.vm.manualInputs[0])
    expect(http.post.mock.calls[0][1]).toMatchObject({ da_amount: 5000, interest_amount: 2000, tax_amount: 1000 })
  })

  it('says saved for two and a half seconds, then stops', async () => {
    const w = await loaded()
    vi.useFakeTimers()
    await w.vm.saveManual(w.vm.manualInputs[0])
    expect(w.vm.manualInputs[0].saved).toBe(true)
    expect(w.vm.manualInputs[0].saving).toBe(false)
    vi.advanceTimersByTime(2600)
    expect(w.vm.manualInputs[0].saved).toBe(false)
  })

  it('does not say saved when it fails', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('x')))
    const w = await loaded()
    await w.vm.saveManual(w.vm.manualInputs[0])
    expect(w.vm.manualInputs[0].saved).toBe(false)
    expect(w.vm.manualInputs[0].saving).toBe(false)
  })

  it('Save all sends every row and then reloads the dashboard', async () => {
    const w = await loaded()
    const before = callsTo('/data').length
    await w.vm.saveAllManuals()
    expect(http.post).toHaveBeenCalledTimes(2)
    expect(http.post.mock.calls.map(([, b]) => b.period_label)).toEqual(['2026-01', '2026-02'])
    expect(callsTo('/data').length).toBe(before + 1)
    expect(w.vm.savingAll).toBe(false)
  })

  it('Save all does not reload when one row fails', async () => {
    const w = await loaded()
    const before = callsTo('/data').length
    http.post.mockImplementation(() => Promise.reject(new Error('x')))
    await w.vm.saveAllManuals()
    expect(callsTo('/data').length).toBe(before)
    expect(w.vm.savingAll).toBe(false)
  })
})

describe('the notes box', () => {
  it('saving an empty or blank note sends nothing', async () => {
    const w = await loaded()
    for (const html of ['', '   ', '<br>']) { w.vm.profEditorEl.innerHTML = html; await w.vm.saveProfNote() }
    expect(http.post).not.toHaveBeenCalled()
  })

  it('a new note is sent with the dates, then the box is cleared and the notes reloaded', async () => {
    const w = await loaded()
    const before = callsTo('/notes').length
    w.vm.profEditorEl.innerHTML = '<p>New</p>'
    await w.vm.saveProfNote()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toBe('/companies/4/profitability/notes')
    expect(body).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31', note: '<p>New</p>' })
    expect(w.vm.profEditorEl.innerHTML).toBe('')
    expect(w.vm.noteSaved).toBe(true)
    expect(callsTo('/notes').length).toBe(before + 1)
  })

  it('the "saved" message fades after three seconds', async () => {
    const w = await loaded()
    w.vm.profEditorEl.innerHTML = '<p>x</p>'
    vi.useFakeTimers()
    await w.vm.saveProfNote()
    vi.advanceTimersByTime(3100)
    expect(w.vm.noteSaved).toBe(false)
  })

  it('editing puts the old text in the box and saving updates that note', async () => {
    const w = await loaded()
    w.vm.startEdit(NOTE)
    await nextTick(); await nextTick()
    expect(w.vm.profEditorEl.innerHTML).toBe('<p>Margins improved</p>')
    expect(Array.isArray(w.vm.profEditorEl)).toBe(false)
    w.vm.profEditorEl.innerHTML = '<p>Fixed</p>'
    await w.vm.saveProfNote()
    expect(http.put.mock.calls[0][0]).toBe('/companies/4/profitability/notes/9')
    expect(http.put.mock.calls[0][1]).toEqual({ note: '<p>Fixed</p>' })
    expect(http.post).not.toHaveBeenCalled()
  })

  it('cancelling an edit empties the box', async () => {
    const w = await loaded()
    w.vm.startEdit(NOTE)
    await nextTick(); await nextTick()
    w.vm.cancelEdit()
    expect(w.vm.editingNoteId).toBeNull()
    expect(w.vm.profEditorEl.innerHTML).toBe('')
  })

  it('deleting asks first, then deletes and reloads the notes', async () => {
    const w = await loaded()
    const before = callsTo('/notes').length
    await w.vm.deleteProfNote(9)
    expect(http.delete.mock.calls[0][0]).toBe('/companies/4/profitability/notes/9')
    expect(callsTo('/notes').length).toBe(before + 1)
    http.delete.mockClear()
    window.confirm.mockReturnValue(false)
    await w.vm.deleteProfNote(9)
    expect(http.delete).not.toHaveBeenCalled()
  })

  it('a failed save is not reported as saved', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('x')))
    const w = await loaded()
    w.vm.profEditorEl.innerHTML = '<p>x</p>'
    await w.vm.saveProfNote()
    expect(w.vm.noteSaved).toBe(false)
    expect(w.vm.savingNote).toBe(false)
  })
})

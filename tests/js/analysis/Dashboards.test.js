// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Sales, Revenues and Expense dashboards
//  Location: tests/js/analysis/Dashboards.test.js
//
//  Same checks on each dashboard: it asks for the figures of the default
//  period, shows them, reloads when the dates change (figures AND insights AND
//  notes), survives a failure, draws its charts, and the notes box (create,
//  edit, delete, messages). Sales and Revenues also have the "takeaway" popup.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, text, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const drawing = new Proxy(function () {}, { get: (_, k) => (k === 'canvas' ? document.createElement('canvas') : drawing), apply: () => drawing, set: () => true })
HTMLCanvasElement.prototype.getContext = () => drawing

const NOTE = { id: 9, note: '<p>Collections improved</p>', author: 'Mona Ali', updated_at: '2026-04-02T10:00:00Z' }
const KPIS = { total_interest: 1234567, total_revenues: 2000000, total_admin_fees: 500000, total_corridor: 100000, total_other: 165433, current_month_label: 'Mar 2026', current_month: 700000, current_month_gr: 4, last_3_label: 'Jan-Mar', last_3_months: 1900000, last_3_months_gr: -2, ytd_label: 'YTD 2026', ytd: 1900000, avg_monthly: 633333, active_customers: 42, active_streams: 3, best_month_label: 'Mar 2026', best_month_value: 700000, worst_month_label: 'Jan 2026', total_loans: 10, total_customers: 4, avg_loan_size: 1000, total_expense: 800000, total_revenue: 2000000, expense_to_rev: 40, category_count: 5, item_count: 20 }
const INSIGHT = { type: 'info', icon: '💡', title: 'Strong quarter', body: 'Interest grew.' }
const ACHIEVER = { field: 'customer_name', label: 'Customer', top_label: 'Acme Ltd', top_value: 5000, total_items: 12 }
const BREAKDOWN = { field: 'revenue_stream', label: 'Revenue Stream', rows: [{ label: 'Leasing', value: 600, pct: 60, accum: 60 }, { label: 'Sukuk', value: 400, pct: 40, accum: 100 }] }
const TREND = [{ period: '2026-01', interest: 100, admin_fees: 10, corridor: 5, other: 1, total: 116 }, { period: '2026-02', interest: 120, admin_fees: 12, corridor: 6, other: 2, total: 140 }]
const TAKEAWAY = { selected_value: 'Acme Ltd', stats: [{ label: 'Total', value: '5,000' }], ranking: [{ label: 'Acme Ltd', value: 5000 }, { label: 'Beta', value: 3000 }] }

const PAGES = [
  {
    name: 'Revenues', file: 'Revenues/Dashboard.vue', load: 'loadDashboard', hasTakeaway: true, reloadsAllOnApply: false,
    props: { defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} },
    isData: (u) => u.includes('company.revenues.dashboard-data'), isNotes: (u) => u.includes('company.revenues.get-notes'),
    answer: { kpis: KPIS, breakdowns: [BREAKDOWN], top_achievers: [ACHIEVER], insights: [INSIGHT], monthly_trend: TREND },
    store: (u) => u.includes('company.revenues.store-note'), update: (u) => u.includes('company.revenues.update-note') && u.includes('9'), destroy: (u) => u.includes('company.revenues.destroy-note') && u.includes('9'),
    takeawayRoute: 'company.revenues.takeaway',
  },
  {
    name: 'Sales', file: 'Sales/Dashboard.vue', load: 'loadDashboard', hasTakeaway: true, reloadsAllOnApply: false,
    props: { defaultDateFrom: '2026-01-01', defaultDateTo: '2026-03-31', dimensionFields: {} },
    isData: (u) => u.includes('company.sales.data'), isNotes: (u) => u.includes('company.sales.get-notes'),
    answer: { kpis: KPIS, breakdowns: [BREAKDOWN], top_achievers: [ACHIEVER], customer_nature: null, insights: [INSIGHT], monthly_trend: TREND },
    store: (u) => u.includes('company.sales.store-note'), update: (u) => u.includes('company.sales.update-note') && u.includes('9'), destroy: (u) => u.includes('company.sales.destroy-note') && u.includes('9'),
    takeawayRoute: 'company.sales.takeaway',
  },
  {
    name: 'Expenses', file: 'ExpenseAnalysis/Dashboard.vue', load: 'loadData', hasTakeaway: false, reloadsAllOnApply: true,
    props: { defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31' },
    isData: (u) => u === '/companies/4/expenses/dashboard-data', isNotes: (u) => u === '/companies/4/expenses/notes', isInsights: (u) => u === '/companies/4/expenses/insights',
    answer: { kpis: KPIS, category_breakdown: [{ category: 'Salaries', total: 500, pct: 62.5 }], monthly_trend: [{ period: '2026-01', total: 100 }], top_items: [{ category: 'Salaries', item: 'Basic', total: 300, pct: 37.5 }], stats_per_category: [], insights: [INSIGHT] },
    store: (u) => u === '/companies/4/expenses/notes', update: (u) => u === '/companies/4/expenses/notes/9', destroy: (u) => u === '/companies/4/expenses/notes/9',
  },
]

const setServer = (cfg, over = {}) => {
  http.get.mockImplementation((url) => {
    if (cfg.isNotes(url)) return Promise.resolve({ data: { notes: over.notes ?? [NOTE] } })
    if (cfg.isInsights?.(url)) return Promise.resolve({ data: { insights: [INSIGHT] } })
    if (cfg.takeawayRoute && url.includes(cfg.takeawayRoute)) return Promise.resolve({ data: TAKEAWAY })
    return Promise.resolve({ data: over.answer ?? cfg.answer })
  })
}
const callsTo = (fn) => http.get.mock.calls.filter(([u]) => fn(u))

beforeEach(() => { resetInertia(); resetHttp({ data: {} }); window.Chart = vi.fn(function () { this.destroy = vi.fn() }); vi.spyOn(window, 'confirm').mockReturnValue(true); vi.spyOn(console, 'error').mockImplementation(() => {}) })
afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks() })

describe.each(PAGES)('the $name dashboard', (cfg) => {
  const open = async (over = {}) => { setServer(cfg, over); const w = await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } }); await tick(); await tick(); return w }

  it('asks for the figures of the default period, with the dates as parameters', async () => {
    await open()
    const [, options] = callsTo(cfg.isData)[0]
    expect(options.params).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31' })
  })

  it('shows the figures once they arrive and stops showing "loading"', async () => {
    const w = await open()
    expect(w.vm.loading).toBe(false)
    expect(w.vm.kpis).toMatchObject({ ytd: 1900000 })
  })

  it('starts the date boxes on the default period', async () => {
    const w = await open()
    expect(w.vm.dateFrom).toBe('2026-01-01')
    expect(w.vm.dateTo).toBe('2026-03-31')
  })

  it('asks again with the new dates when the period is changed', async () => {
    const w = await open()
    w.vm.dateFrom = '2025-07-01'
    w.vm.dateTo = '2025-12-31'
    await w.vm[cfg.load]()
    const calls = callsTo(cfg.isData)
    expect(calls.at(-1)[1].params).toEqual({ date_from: '2025-07-01', date_to: '2025-12-31' })
    expect(calls.length).toBeGreaterThanOrEqual(2)
  })

  it('stays usable when the server cannot be reached', async () => {
    http.get.mockImplementation(() => Promise.reject(new Error('offline')))
    const w = await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } })
    await tick(); await tick()
    expect(w.vm.loading).toBe(false)
    expect(w.problems).toEqual([])
  })

  it('shows the insights', async () => {
    const w = await open()
    await tick()
    expect(text(w)).toContain('Strong quarter')
    expect(text(w)).toContain('Interest grew.')
  })

  it('draws its charts once the figures are in', async () => {
    await open()
    await new Promise((r) => setTimeout(r, 180))
    expect(window.Chart).toHaveBeenCalled()
  })

  it('lists the saved notes of the period', async () => {
    const w = await open()
    expect(text(w)).toContain('Mona Ali')
    expect(w.vm.notes).toHaveLength(1)
  })

  it('shows no notes when the server has none', async () => {
    const w = await open({ notes: [] })
    expect(w.vm.notes).toEqual([])
  })

  describe('the notes box', () => {
    it('saving an empty note sends nothing', async () => {
      const w = await open()
      w.vm.editorEl.innerHTML = ''
      await w.vm.saveNote()
      expect(http.post).not.toHaveBeenCalled()
    })

    it('a note of only spaces counts as empty', async () => {
      const w = await open()
      w.vm.editorEl.innerHTML = '   \n  '
      await w.vm.saveNote()
      expect(http.post).not.toHaveBeenCalled()
    })

    it('a note that is only a line break counts as empty', async () => {
      const w = await open()
      w.vm.editorEl.innerHTML = '<br>'
      await w.vm.saveNote()
      expect(http.post).not.toHaveBeenCalled()
    })

    it('a new note is sent with its text and the dates, then the box is cleared and the notes reloaded', async () => {
      const w = await open()
      const before = callsTo(cfg.isNotes).length
      w.vm.editorEl.innerHTML = '<p>New insight</p>'
      await w.vm.saveNote()
      const [url, body] = http.post.mock.calls[0]
      expect(cfg.store(url)).toBe(true)
      expect(body).toEqual({ date_from: '2026-01-01', date_to: '2026-03-31', note: '<p>New insight</p>' })
      expect(w.vm.editorEl.innerHTML).toBe('')
      expect(w.vm.noteSaved).toBe(true)
      expect(w.vm.savingNote).toBe(false)
      expect(callsTo(cfg.isNotes).length).toBe(before + 1)
    })

    it('the "saved" message fades after three seconds', async () => {
      const w = await open()
      w.vm.editorEl.innerHTML = '<p>x</p>'
      vi.useFakeTimers()
      await w.vm.saveNote()
      expect(w.vm.noteSaved).toBe(true)
      vi.advanceTimersByTime(3100)
      expect(w.vm.noteSaved).toBe(false)
    })

    it('editing puts the old text in the box, and saving updates that note', async () => {
      const w = await open()
      w.vm.startEdit(NOTE)
      await nextTick(); await nextTick()
      expect(w.vm.editingNoteId).toBe(9)
      expect(w.vm.editorEl.innerHTML).toBe('<p>Collections improved</p>')
      w.vm.editorEl.innerHTML = '<p>Corrected</p>'
      await w.vm.saveNote()
      const [url, body] = http.put.mock.calls[0]
      expect(cfg.update(url)).toBe(true)
      expect(body).toEqual({ note: '<p>Corrected</p>' })
      expect(http.post).not.toHaveBeenCalled()
      expect(w.vm.editingNoteId).toBeNull()
    })

    it('the edit box is one real box (not a list), so the old text can be put in it and focused', async () => {
      const w = await open()
      w.vm.startEdit(NOTE)
      await nextTick(); await nextTick()
      expect(Array.isArray(w.vm.editorEl)).toBe(false)
      expect(typeof w.vm.editorEl.focus).toBe('function')
    })

    it('cancelling an edit empties the box', async () => {
      const w = await open()
      w.vm.startEdit(NOTE)
      await nextTick(); await nextTick()
      w.vm.cancelEdit()
      expect(w.vm.editingNoteId).toBeNull()
      expect(w.vm.editorEl.innerHTML).toBe('')
    })

    it('deleting asks first, then deletes that note and reloads the list', async () => {
      const w = await open()
      const before = callsTo(cfg.isNotes).length
      await w.vm.deleteNote(9)
      expect(window.confirm).toHaveBeenCalled()
      expect(cfg.destroy(http.delete.mock.calls[0][0])).toBe(true)
      expect(callsTo(cfg.isNotes).length).toBe(before + 1)
    })

    it('deleting does nothing when the user says no', async () => {
      window.confirm.mockReturnValue(false)
      const w = await open()
      await w.vm.deleteNote(9)
      expect(http.delete).not.toHaveBeenCalled()
    })

    it('a failed save does not crash and is not reported as saved', async () => {
      http.post.mockImplementation(() => Promise.reject(new Error('x')))
      const w = await open()
      w.vm.editorEl.innerHTML = '<p>x</p>'
      await w.vm.saveNote()
      expect(w.vm.noteSaved).toBe(false)
      expect(w.vm.savingNote).toBe(false)
    })
  })

  if (cfg.reloadsAllOnApply) {
    it('Apply reloads the figures, the insights AND the notes for the new dates', async () => {
      const w = await open()
      const insightsBefore = callsTo(cfg.isInsights).length
      const notesBefore = callsTo(cfg.isNotes).length
      w.vm.dateFrom = '2025-01-01'
      w.vm.dateTo = '2025-06-30'
      await w.findAll('button').find((b) => b.text().trim() === 'Apply').trigger('click')
      await tick(); await tick(); await tick()
      expect(callsTo(cfg.isInsights).length).toBe(insightsBefore + 1)
      expect(callsTo(cfg.isNotes).length).toBe(notesBefore + 1)
      expect(callsTo(cfg.isInsights).at(-1)[1].params).toEqual({ date_from: '2025-01-01', date_to: '2025-06-30' })
      expect(callsTo(cfg.isNotes).at(-1)[1].params).toEqual({ date_from: '2025-01-01', date_to: '2025-06-30' })
    })
  }

  if (cfg.hasTakeaway) {
    describe('the takeaway popup', () => {
      it('shows the top performers and opens a popup for one', async () => {
        const w = await open()
        expect(text(w)).toContain('Acme Ltd')
        await w.vm.openTakeaway(ACHIEVER)
        await tick()
        expect(w.vm.takeawayPopup).toEqual(ACHIEVER)
        expect(w.vm.takeawayLoading).toBe(false)
        expect(w.vm.takeawayData.ranking).toHaveLength(2)
      })

      it('asks for the ranking of that field, for the period shown', async () => {
        const w = await open()
        await w.vm.openTakeaway(ACHIEVER)
        const [url, options] = http.get.mock.calls.find(([u]) => u.includes(cfg.takeawayRoute))
        expect(options.params).toEqual({ field: 'customer_name', selected_value: null, date_from: '2026-01-01', date_to: '2026-03-31' })
      })

      it('drilling into an item asks again for that item', async () => {
        const w = await open()
        await w.vm.openTakeaway(ACHIEVER)
        await w.vm.drillDown('Beta')
        expect(w.vm.takeawaySelected).toBe('Beta')
        const last = http.get.mock.calls.filter(([u]) => u.includes(cfg.takeawayRoute)).at(-1)
        expect(last[1].params).toMatchObject({ field: 'customer_name', selected_value: 'Beta' })
      })

      it('opening a new popup forgets the previous choice', async () => {
        const w = await open()
        await w.vm.openTakeaway(ACHIEVER)
        await w.vm.drillDown('Beta')
        await w.vm.openTakeaway(ACHIEVER)
        expect(w.vm.takeawaySelected).toBeNull()
      })

      it('a failed request stops the spinner', async () => {
        const w = await open()
        http.get.mockImplementation(() => Promise.reject(new Error('x')))
        await w.vm.openTakeaway(ACHIEVER)
        expect(w.vm.takeawayLoading).toBe(false)
      })
    })

    it('shortens large numbers to K, M and B', async () => {
      const w = await open()
      expect(w.vm.compactNum(999)).toBe('999')
      expect(w.vm.compactNum(1500)).toBe('2K')
      expect(w.vm.compactNum(2_500_000)).toBe('2.5M')
      expect(w.vm.compactNum(3_100_000_000)).toBe('3.1B')
    })

    it('turns a colour into a see-through rgba colour', async () => {
      const w = await open()
      // a ported dashboard reads its colours from the ZAVERO tokens, which the browser gives as rgb()
      if (['Revenues', 'Sales'].includes(cfg.name)) expect(w.vm.alpha('rgb(59, 130, 246)', 0.5)).toBe('rgba(59, 130, 246, 0.5)')
      else expect(w.vm.alpha('#3b82f6', 0.5)).toBe('rgba(59,130,246,0.5)')
    })

    it('writes figures with separators and no decimals', async () => {
      const w = await open()
      expect(w.vm.fmt(1234567.8)).toBe('1,234,568')
      expect(w.vm.fmt('abc')).toBe('0')
    })
  }
})

describe('the Expense dashboard details', () => {
  const cfg = PAGES[2]
  const open = async () => { setServer(cfg); const w = await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } }); await tick(); await tick(); return w }

  it('loads the figures, then the insights, then the notes, when it opens', async () => {
    const order = []
    http.get.mockImplementation((url) => { order.push(url.split('/').pop()); return Promise.resolve({ data: url.endsWith('notes') ? { notes: [] } : url.endsWith('insights') ? { insights: [] } : cfg.answer }) })
    await openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, ...cfg.props } })
    await tick(); await tick(); await tick()
    expect(order.slice(0, 3)).toEqual(['dashboard-data', 'insights', 'notes'])
  })

  it('shows the category breakdown and the top items from the server', async () => {
    const w = await open()
    expect(w.vm.categoryBreakdown).toHaveLength(1)
    expect(w.vm.topItems[0].item).toBe('Basic')
  })

  it('the min / average / max bar puts the average between the two ends', async () => {
    const w = await open()
    expect(w.vm.avgPct({ min: 0, avg: 25, max: 100 })).toBe(25)
    expect(w.vm.avgPct({ min: 10, avg: 10, max: 10 })).toBe(50)
    expect(w.vm.minPct({})).toBe(0)
    expect(w.vm.rangePct({})).toBe(100)
  })

  it('writes figures with separators, and a dash for nothing', async () => {
    const w = await open()
    expect(w.vm.fmt(1234567)).toBe('1,234,567')
    expect(w.vm.fmt(0)).toBe('0')
    expect(w.vm.fmt(null)).toBe('—')
  })

  it('shortens large numbers', async () => {
    const w = await open()
    expect(w.vm.compactNum(2_500_000)).toBe('2.5M')
  })
})

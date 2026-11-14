// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the mapping pages
//  Location: tests/js/analysis/MappingPages.test.js
//
//  Sales and Revenues "field mapping" (which data columns are switched on) and
//  the Profitability mapping (which P&L line each expense category belongs to):
//  working on a copy, counters, select all / none, what is sent on Save, and
//  honest handling of a refused save.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, text } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const F = (key, active = true, extra = {}) => ({ key, label: key, is_active: active, ...extra })
beforeEach(() => { resetInertia(); resetHttp({ data: {} }) })
afterEach(() => vi.useRealTimers())

describe('Sales field mapping', () => {
  const fields = [F('loan_disbursement_date'), F('loan_amount'), F('branch'), F('collateral_type', false), F('sector', false)]
  const open = (f = fields) => openPage('Sales/FieldMapping.vue', { props: { company: { id: 4, name: 'Nile' }, fields: f } })

  it('counts the fields switched on', async () => {
    expect((await open()).vm.activeCount).toBe(3)
  })

  it('knows the five key fields', async () => {
    const w = await open()
    expect(['loan_disbursement_date', 'loan_amount', 'customer_name', 'branch', 'delay_type'].every(w.vm.isKeyField)).toBe(true)
    expect(w.vm.isKeyField('sector')).toBe(false)
  })

  it('switching one field changes only that field, and the count follows', async () => {
    const w = await open()
    w.vm.toggleField('sector')
    expect(w.vm.localFields.find((f) => f.key === 'sector').is_active).toBe(true)
    expect(w.vm.activeCount).toBe(4)
    w.vm.toggleField('sector')
    expect(w.vm.activeCount).toBe(3)
  })

  it('an unknown field does nothing', async () => {
    const w = await open()
    expect(() => w.vm.toggleField('nope')).not.toThrow()
    expect(w.vm.activeCount).toBe(3)
  })

  it('Select all and Deselect all', async () => {
    const w = await open()
    w.vm.selectAll()
    expect(w.vm.activeCount).toBe(5)
    w.vm.deselectAll()
    expect(w.vm.activeCount).toBe(0)
  })

  it('works on a copy: the saved list is untouched until Save', async () => {
    const original = fields.map((f) => ({ ...f }))
    const w = await open(original)
    w.vm.selectAll()
    expect(original.filter((f) => f.is_active)).toHaveLength(3)
  })

  it('Save sends each field\'s key and on / off to the Sales save address, then stops being busy', async () => {
    const w = await open()
    w.vm.toggleField('sector')
    w.vm.saveMapping()
    const form = inertia.forms.at(-1)
    expect(form._transform()).toEqual({ fields: [
      { key: 'loan_disbursement_date', active: true }, { key: 'loan_amount', active: true }, { key: 'branch', active: true },
      { key: 'collateral_type', active: false }, { key: 'sector', active: true },
    ] })
    const [url, options] = form.post.mock.calls[0]
    expect(url).toContain('company.sales.save-field-mappings')
    expect(w.vm.saving).toBe(true)
    options.onFinish()
    expect(w.vm.saving).toBe(false)
  })
})

describe('Revenues field mapping', () => {
  const fields = [F('date'), F('revenue_stream'), F('interest_revenues_amount'), F('other_revenues_amount', false), F('notes', false)]
  const open = (f = fields) => openPage('Revenues/FieldMapping.vue', { props: { company: { id: 4, name: 'Nile' }, fields: f } })
  const answer = (ok = true, status = 200) => { globalThis.fetch = vi.fn(() => Promise.resolve({ ok, status, json: () => Promise.resolve({}) })) }
  beforeEach(() => { answer(); vi.spyOn(window, 'alert').mockImplementation(() => {}) })

  it('counts, toggles and selects like the Sales page', async () => {
    const w = await open()
    expect(w.vm.activeCount).toBe(3)
    w.vm.toggleField('notes')
    expect(w.vm.activeCount).toBe(4)
    w.vm.deselectAll()
    expect(w.vm.activeCount).toBe(0)
    w.vm.selectAll()
    expect(w.vm.activeCount).toBe(5)
  })

  it('knows the four money columns and the four key columns', async () => {
    const w = await open()
    expect(['interest_revenues_amount', 'admin_fees_revenues_amount', 'corridor_change_amount', 'other_revenues_amount'].every(w.vm.isMetricField)).toBe(true)
    expect(['date', 'revenue_stream', 'product_category', 'customer_name'].every(w.vm.isKeyField)).toBe(true)
    expect(w.vm.isMetricField('date')).toBe(false)
    expect(w.vm.isKeyField('notes')).toBe(false)
  })

  it('Save posts every field\'s key and on / off to the revenues address, with the security token', async () => {
    document.cookie = 'XSRF-TOKEN=tok%3D'
    const w = await open()
    await w.vm.saveMapping()
    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe('/companies/4/revenues/field-mappings')
    expect(options.method).toBe('POST')
    expect(options.headers['X-XSRF-TOKEN']).toBe('tok=')
    expect(JSON.parse(options.body).fields).toHaveLength(5)
    expect(JSON.parse(options.body).fields[3]).toEqual({ key: 'other_revenues_amount', active: false })
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
  })

  it('after a successful save the page refreshes and stops being busy', async () => {
    const w = await open()
    await w.vm.saveMapping()
    expect(inertia.router.reload).toHaveBeenCalled()
    expect(w.vm.saving).toBe(false)
  })

  it('when the server refuses the save it says so and does not pretend it worked', async () => {
    answer(false, 422)
    const w = await open()
    await w.vm.saveMapping()
    expect(window.alert).toHaveBeenCalled()
    expect(inertia.router.reload).not.toHaveBeenCalled()
    expect(w.vm.saving).toBe(false)
  })

  it('stops being busy even when the server cannot be reached', async () => {
    globalThis.fetch = vi.fn(() => Promise.reject(new Error('offline')))
    const w = await open()
    await w.vm.saveMapping().catch(() => {})
    expect(w.vm.saving).toBe(false)
    expect(inertia.router.reload).not.toHaveBeenCalled()
  })
})

describe('Profitability mapping', () => {
  const CATS = ['Salaries', 'Rent', 'Interest paid', 'Depreciation']
  const open = (mappings = { Salaries: 'opex', Rent: 'opex' }) => openPage('Profitability/Mapping.vue', { props: { company: { id: 4, name: 'Nile' }, categories: CATS, mappings, plLines: { cogs: 'COGS', opex: 'OpEx' } } })

  it('counts the categories that are not yet mapped', async () => {
    const w = await open()
    expect(w.vm.unmappedCount).toBe(2)
  })

  it('a fully mapped company has none unmapped', async () => {
    const w = await open(Object.fromEntries(CATS.map((c) => [c, 'opex'])))
    expect(w.vm.unmappedCount).toBe(0)
  })

  it('choosing a line for a category lowers the count', async () => {
    const w = await open()
    w.vm.localMappings['Interest paid'] = 'interest'
    expect(w.vm.unmappedCount).toBe(1)
  })

  it('"assign all" puts every category on one line', async () => {
    const w = await open()
    w.vm.assignAll('cogs')
    expect(CATS.every((c) => w.vm.localMappings[c] === 'cogs')).toBe(true)
    expect(w.vm.unmappedCount).toBe(0)
  })

  it('works on a copy of the saved mappings', async () => {
    const saved = { Salaries: 'opex' }
    const w = await open(saved)
    w.vm.assignAll('tax')
    expect(saved).toEqual({ Salaries: 'opex' })
  })

  it('names and colours each P&L line, with a grey fallback', async () => {
    const w = await open()
    expect(w.vm.lineShort('da')).toBe('D&A')
    expect(w.vm.lineShort('cogs')).toBe('COGS')
    expect(w.vm.lineShort('mystery')).toBe('mystery')
    expect(w.vm.lineColor('cogs')).toBe('#ef4444')
    expect(w.vm.lineColor('mystery')).toBe('#6b7280')
  })

  it('Save posts every mapping to the profitability mapping address and says saved for three seconds', async () => {
    const w = await open()
    vi.useFakeTimers()
    await w.vm.saveAll()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toBe('/companies/4/profitability/mapping')
    expect(body).toEqual({ mappings: { Salaries: 'opex', Rent: 'opex' } })
    expect(w.vm.saved).toBe(true)
    vi.advanceTimersByTime(3100)
    expect(w.vm.saved).toBe(false)
    expect(w.vm.saving).toBe(false)
  })

  it('does not say saved when the save fails', async () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {})
    http.post.mockImplementation(() => Promise.reject(new Error('x')))
    const w = await open()
    await w.vm.saveAll()
    expect(w.vm.saved).toBe(false)
    expect(w.vm.saving).toBe(false)
    spy.mockRestore()
  })
})

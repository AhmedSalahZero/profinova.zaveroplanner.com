// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: KPI Entry and KPI Library
//  Location: tests/js/analysis/KpiEntryLibrary.test.js
//
//  Entry: the period picker, the table of KPIs split into financial and
//  non-financial, what is typed and sent, values in the company currency.
//  Library: switching a KPI on / off, adding, editing and deleting a custom KPI.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text, button } from '../helpers/behaviour.js'

beforeEach(() => resetInertia())
const lastForm = () => inertia.forms.at(-1)

// ════════ Entry ═══════════════════════════════════════════════════
const ROWS = [
  { kpi_definition_id: 1, name: 'Return on Equity', category: 'financial', unit: 'percentage', target: 12, actual: 14.25, notes: 'good', source: 'auto_fs', auto_synced: true },
  { kpi_definition_id: 2, name: 'Revenue', category: 'financial', unit: 'currency', target: null, actual: null, notes: null, source: 'manual' },
  { kpi_definition_id: 3, name: 'Staff Training Days', category: 'non_financial', unit: 'number', target: 5, actual: 3, notes: '', source: 'manual' },
]
const entry = (extra = {}) => openPage('Kpi/Entry.vue', { props: { company: { id: 4, name: 'Nile', currency: 'EGP' }, rows: ROWS, periodType: 'monthly', periodLabel: '2026-03', ...extra } })

describe('the KPI Entry page', () => {
  it('starts on the period the server sent', async () => {
    await entry()
    expect(lastForm()).toMatchObject({ period_type: 'monthly', period_label: '2026-03' })
  })

  it('has one entry per KPI, with empty text for a missing target, actual or note', async () => {
    await entry()
    expect(lastForm().entries).toEqual([
      { kpi_definition_id: 1, target: 12, actual: 14.25, notes: 'good' },
      { kpi_definition_id: 2, target: '', actual: '', notes: '' },
      { kpi_definition_id: 3, target: 5, actual: 3, notes: '' },
    ])
  })

  it('splits the KPIs into financial and non-financial, each remembering its place in the form', async () => {
    const w = await entry()
    expect(w.vm.financialRows.map((r) => [r.name, r._idx])).toEqual([['Return on Equity', 0], ['Revenue', 1]])
    expect(w.vm.nonFinancialRows.map((r) => [r.name, r._idx])).toEqual([['Staff Training Days', 2]])
  })

  it('shows every KPI on the page', async () => {
    const w = await entry()
    for (const n of ['Return on Equity', 'Revenue', 'Staff Training Days']) expect(text(w)).toContain(n)
  })

  it('uses the currency of the company, and says so when it is not USD', async () => {
    const w = await entry()
    expect(w.vm.companyCurrency).toBe('EGP')
    expect(text(w)).toContain('EGP')
    expect((await entry({ company: { id: 4, currency: ' usd ' } })).vm.companyCurrency).toBe('USD')
    expect((await entry({ company: { id: 4 } })).vm.companyCurrency).toBe('USD')
  })

  it('offers quarters from three years ago to two years ahead', async () => {
    const w = await entry()
    const y = new Date().getFullYear()
    expect(w.vm.quarterOptions).toHaveLength(24)
    expect(w.vm.quarterOptions[0]).toBe(`${y - 3}-Q1`)
    expect(w.vm.quarterOptions.at(-1)).toBe(`${y + 2}-Q4`)
  })

  it('changing the period asks the server for that period, keeping the page state', async () => {
    const w = await entry()
    lastForm().period_type = 'quarterly'
    lastForm().period_label = '2026-Q1'
    w.vm.onPeriodChange()
    const [url, params, options] = inertia.router.get.mock.calls[0]
    expect(url).toContain('company.kpis.entry')
    expect(params).toEqual({ period_type: 'quarterly', period_label: '2026-Q1' })
    expect(options).toEqual({ preserveState: true, preserveScroll: true })
  })

  it('Save sends the form to the save address of this company', async () => {
    const w = await entry()
    w.vm.submit()
    expect(lastForm().post).toHaveBeenCalledTimes(1)
    expect(lastForm().post.mock.calls[0][0]).toContain('company.kpis.save-entry')
  })

  it('shows the success message the server flashes', async () => {
    inertia.page.props.flash = { success: 'KPIs saved.' }
    const w = await entry()
    expect(text(w)).toContain('KPIs saved.')
    delete inertia.page.props.flash
  })

  describe('writing a value', () => {
    it.each([
      [14.256, 'percentage', '14.3%'], [1.256, 'ratio', '1.26x'], [1234567, 'number', '1,234,567'], [null, 'number', '—'], [undefined, 'currency', '—'], ['', 'percentage', '—'], [0, 'percentage', '0.0%'],
    ])('%s as %s is %s', async (value, unit, written) => {
      expect((await entry()).vm.formatValue(value, unit)).toBe(written)
    })

    it('writes a currency in the currency of the company, without decimals', async () => {
      const egp = await entry()
      expect(egp.vm.formatValue(1500000, 'currency').replace(/\u00a0/g, ' ')).toBe('EGP 1,500,000')
      const usd = await entry({ company: { id: 4, currency: 'USD' } })
      expect(usd.vm.formatValue(1500000, 'currency')).toBe('$1,500,000')
    })

    it('copes with a currency code the browser does not know', async () => {
      const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
      const w = await entry({ company: { id: 4, currency: 'ABCDE' } })
      expect(w.vm.formatValue(2500, 'currency')).toBe('2,500 ABCDE')
      warn.mockRestore()
    })
  })
})

// ════════ Library ═════════════════════════════════════════════════
const DEFS = [
  { id: 1, name: 'ROE', category: 'financial', unit: 'percentage', higher_is_better: true, description: 'Return on equity', is_active: true, source: 'auto_fs', organization_id: null },
  { id: 2, name: 'Custom revenue', category: 'financial', unit: 'currency', higher_is_better: true, description: null, is_active: false, source: 'manual', organization_id: 4 },
  { id: 3, name: 'Complaints', category: 'non_financial', unit: 'number', higher_is_better: false, description: '', is_active: true, source: 'manual', organization_id: 4 },
]
const library = (extra = {}) => openPage('Kpi/Library.vue', { props: { company: { id: 4, name: 'Nile' }, definitions: DEFS, ...extra } })

describe('the KPI Library page', () => {
  it('splits the KPIs into financial and non-financial', async () => {
    const w = await library()
    expect(w.vm.financialDefs.map((d) => d.id)).toEqual([1, 2])
    expect(w.vm.nonFinancialDefs.map((d) => d.id)).toEqual([3])
  })

  it('opens with no KPIs without a problem', async () => {
    const w = await library({ definitions: undefined })
    expect(w.vm.financialDefs).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('shows each KPI with its unit, source, direction and whether it is custom or standard', async () => {
    const w = await library()
    for (const t of ['ROE', 'Custom revenue', 'Complaints', 'Percentage', 'Higher Better', 'Lower Better', 'Custom', 'Standard']) expect(text(w)).toContain(t)
  })

  it('names the source and the unit', async () => {
    const w = await library()
    expect(w.vm.sourceLabel('auto_fs')).toContain('Auto')
    expect(w.vm.sourceLabel('manual')).toContain('Manual')
    // ZAVERO classes: a synced figure in the cyan tone, a typed one plain
    expect(w.vm.sourceBadge('auto_fs')).toContain('tone-cyan')
    expect(w.vm.sourceBadge('manual')).toContain('kpi-plain')
    expect(w.vm.formatUnit('currency')).toBe('Currency')
    expect(w.vm.formatUnit('')).toBe('')
    expect(w.vm.formatUnit(null)).toBe('')
  })

  it('only a custom KPI can be edited or deleted', async () => {
    const w = await library()
    const rows = w.findAll('tbody tr')
    expect(rows.length).toBe(3)
    expect(rows[0].findAll('button')).toHaveLength(0)
    expect(rows[1].findAll('button')).toHaveLength(2)
  })

  describe('switching a KPI on or off', () => {
    it('sends a patch for that KPI and keeps the scroll position', async () => {
      const w = await library()
      w.vm.toggleActive(DEFS[0])
      const [url, body, options] = inertia.router.patch.mock.calls[0]
      expect(url).toContain('company.kpis.toggle-active')
      expect(url).toContain('1')
      expect(body).toEqual({})
      expect(options.preserveScroll).toBe(true)
      expect(w.vm.toggling).toBe(1)
    })

    it('ignores a second click while the first is being saved, then allows it again', async () => {
      const w = await library()
      w.vm.toggleActive(DEFS[0])
      w.vm.toggleActive(DEFS[0])
      expect(inertia.router.patch).toHaveBeenCalledTimes(1)
      inertia.router.patch.mock.calls[0][2].onSuccess()
      expect(w.vm.toggling).toBeNull()
      w.vm.toggleActive(DEFS[0])
      expect(inertia.router.patch).toHaveBeenCalledTimes(2)
    })

    it('lets another KPI be switched while the first is saving, and frees it after an error', async () => {
      const w = await library()
      w.vm.toggleActive(DEFS[0])
      w.vm.toggleActive(DEFS[1])
      expect(inertia.router.patch).toHaveBeenCalledTimes(2)
      inertia.router.patch.mock.calls.at(-1)[2].onError()
      expect(w.vm.toggling).toBeNull()
    })

    it('shows a switched-off KPI faded', async () => {
      const w = await library()
      expect(w.findAll('tbody tr')[1].classes()).toContain('kpi-off')
      expect(w.findAll('tbody tr')[0].classes()).not.toContain('kpi-off')
    })
  })

  describe('adding a custom KPI', () => {
    it('opens an empty box: a financial currency KPI where higher is better', async () => {
      const w = await library()
      await button(w, 'Add').trigger('click')
      expect(w.vm.showModal).toBe(true)
      expect(w.vm.isEditMode).toBe(false)
      expect(lastForm()).toMatchObject({ name: '', category: 'financial', unit: 'currency', higher_is_better: true, description: '' })
      expect(lastForm().reset).toHaveBeenCalled()
    })

    it('Save sends it to the custom KPI address, and closes when it works', async () => {
      const w = await library()
      w.vm.openAddModal()
      w.vm.submitKpi()
      const [url, options] = lastForm().post.mock.calls[0]
      expect(url).toContain('company.kpis.store-custom')
      options.onSuccess()
      expect(w.vm.showModal).toBe(false)
    })

    it('Cancel closes the box and forgets what was typed', async () => {
      const w = await library()
      w.vm.openAddModal()
      w.vm.closeModal()
      expect(w.vm.showModal).toBe(false)
      expect(w.vm.selectedDef).toBeNull()
      expect(lastForm().reset.mock.calls.length).toBeGreaterThanOrEqual(2)
    })
  })

  describe('editing a custom KPI', () => {
    it('opens with its details', async () => {
      const w = await library()
      w.vm.openEditModal(DEFS[1])
      expect(w.vm.isEditMode).toBe(true)
      expect(w.vm.selectedDef.id).toBe(2)
      expect(lastForm()).toMatchObject({ name: 'Custom revenue', category: 'financial', unit: 'currency', higher_is_better: true, description: '' })
    })

    it('Save sends a patch to that KPI, and closes when it works', async () => {
      const w = await library()
      w.vm.openEditModal(DEFS[2])
      w.vm.submitKpi()
      const [url, options] = lastForm().patch.mock.calls[0]
      expect(url).toContain('company.kpis.update-custom')
      expect(url).toContain('3')
      expect(lastForm().post).not.toHaveBeenCalled()
      options.onSuccess()
      expect(w.vm.showModal).toBe(false)
    })

    it('keeps "lower is better" for a KPI like Complaints', async () => {
      const w = await library()
      w.vm.openEditModal(DEFS[2])
      expect(lastForm().higher_is_better).toBe(false)
    })
  })

  describe('deleting a custom KPI', () => {
    it('asks first and sends nothing yet', async () => {
      const w = await library()
      w.vm.confirmDelete(DEFS[1])
      expect(w.vm.showDeleteConfirm).toBe(true)
      expect(w.vm.selectedDef.id).toBe(2)
      expect(inertia.router.delete).not.toHaveBeenCalled()
    })

    it('confirming deletes that KPI and closes the question', async () => {
      const w = await library()
      w.vm.confirmDelete(DEFS[1])
      w.vm.deleteKpi()
      const [url, options] = inertia.router.delete.mock.calls[0]
      expect(url).toContain('company.kpis.delete-custom')
      expect(url).toContain('2')
      expect(w.vm.deleting).toBe(true)
      options.onSuccess()
      expect(w.vm.showDeleteConfirm).toBe(false)
      expect(w.vm.deleting).toBe(false)
      expect(w.vm.selectedDef).toBeNull()
    })

    it('stays open and can be tried again when it is refused', async () => {
      const w = await library()
      w.vm.confirmDelete(DEFS[1])
      w.vm.deleteKpi()
      inertia.router.delete.mock.calls[0][1].onError()
      expect(w.vm.deleting).toBe(false)
      expect(w.vm.showDeleteConfirm).toBe(true)
    })
  })

  it('shows the success message the server flashes', async () => {
    inertia.page.props.flash = { success: 'KPI added.' }
    const w = await library()
    expect(text(w)).toContain('KPI added.')
    delete inertia.page.props.flash
  })
})

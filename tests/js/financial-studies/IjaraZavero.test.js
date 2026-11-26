// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Ijara Mortgage page in the ZAVERO design
//  Location: tests/js/financial-studies/IjaraZavero.test.js
//
//  The Ijara page moves to the ZAVERO shell the same way the Leasing page did:
//  the study bar, white .inp/.sel fields (no yellow input.in), a confirm box
//  before a row is removed, messages in the layout toast, zv badges, and
//  class names (not inline colors) on the loan report schedule rows.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton, STREAM_ORDER } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import Ijara from '@/Pages/FinancialStudies/Sales/IjaraProjection.vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

const savedRow = (propertyType) => ({ property_type: propertyType, loan_nature: 'fixed_at_end', loan_type: 'normal',
  installment_interval: 'monthly', tenor_months: 120, grace_months: 0, spread_rate: 2, portfolio_by_year: [1000000] })

// realLayout: the page is opened inside the real ZaveroLayout (it renders the one toast of the app)
function mountIjara(props = {}, { realLayout = false } = {}) {
  resetInertia()
  const stubs = realLayout
    ? { StudyBar: true }
    : { ZaveroLayout: Shell, AuthenticatedLayout: Shell, StudyBar: true, StudyNav: true }
  return mount(Ijara, {
    props: baseProps(props),
    global: { stubs, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
}

const dialog = () => document.body.querySelector('[role="dialog"]')
const dialogButton = (text) => [...(dialog()?.querySelectorAll('button') ?? [])].find((b) => b.textContent.trim() === text)
const propertyTypes = (w) => w.findAll('input[placeholder="e.g. Residential"]').map((i) => i.element.value)
const toast = () => document.body.querySelector('.toast')

describe('Ijara Mortgage page in the ZAVERO design', () => {
  beforeEach(() => {
    resetInertia()
    useZvToast().clearToast()
  })

  it('sits in the study bar as the Ijara Mortgage page', () => {
    const w = mountIjara()
    const bar = w.findComponent({ name: 'StudyBar' })
    expect(bar.exists()).toBe(true)
    expect(bar.props('currentPage')).toBe('ijara_mortgage')
    expect(bar.props('studyName')).toBe('Test Study')
  })

  it('uses only white zv controls for every field that can be typed in', () => {
    const w = mountIjara({ savedRows: [savedRow('Residential')] })
    expect(w.findAll('input.in')).toHaveLength(0)
    expect(w.findAll('.cell-input, .cell-select')).toHaveLength(0)

    const fields = w.findAll('input, select, textarea')
    expect(fields.length).toBeGreaterThan(0)
    const notZv = fields.filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classes().includes(c)))
    expect(notZv.map((f) => f.html().slice(0, 80))).toEqual([])
  })

  it('asks before removing a row and removes only after Remove', async () => {
    const w = mountIjara({ savedRows: [savedRow('A'), savedRow('B')] })
    expect(propertyTypes(w)).toEqual(['A', 'B'])

    await w.findAll('button.xbtn')[0].trigger('click')
    expect(dialog()).not.toBeNull()
    expect(propertyTypes(w)).toEqual(['A', 'B'])

    dialogButton('Cancel').click()
    await nextTick()
    expect(dialog()).toBeNull()
    expect(propertyTypes(w)).toEqual(['A', 'B'])

    await w.findAll('button.xbtn')[0].trigger('click')
    dialogButton('Remove').click()
    await nextTick()
    expect(dialog()).toBeNull()
    expect(propertyTypes(w)).toEqual(['B'])
  })

  it('removes only one row when Remove is pressed twice before the box closes', async () => {
    const w = mountIjara({ savedRows: [savedRow('A'), savedRow('B')] })
    await w.findAll('button.xbtn')[0].trigger('click')
    const remove = dialogButton('Remove')
    remove.click()
    remove.click()
    await nextTick()
    expect(propertyTypes(w)).toEqual(['B'])
  })

  it('keeps Save locked while Save & Next is still saving, so one click cannot send a second save', async () => {
    const w = mountIjara({ savedRows: [savedRow('A')], revenueStreams: STREAM_ORDER })
    const save = () => findButton(w, /^\s*Save\s*$/)
    expect(save().attributes('disabled')).toBeUndefined()

    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    expect(inertia.router.post).toHaveBeenCalledTimes(1)
    expect(save().attributes('disabled')).toBeDefined()

    inertia.router.post.mock.calls[0][2].onError({})
    await nextTick()
    expect(save().attributes('disabled')).toBeUndefined()
  })

  it('shows the save and calculate results in the toast of the real layout', async () => {
    const w = mountIjara({ savedRows: [savedRow('A')] }, { realLayout: true })
    expect(toast()).not.toBeNull()

    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const saveOptions = inertia.router.post.mock.calls[0][2]
    saveOptions.onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Ijara rows saved successfully.')
    expect(toast().classList.contains('bad')).toBe(false)

    saveOptions.onError({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Save failed. Please try again.')
    expect(toast().classList.contains('bad')).toBe(true)

    await findButton(w, /Calculate/).trigger('click')
    const calcOptions = inertia.router.post.mock.calls[1][2]
    calcOptions.onError({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Calculation failed. Save rows first, then try again.')
  })

  it('clears the toast when the page is left, so the next page does not show it', async () => {
    const w = mountIjara({ savedRows: [savedRow('A')] }, { realLayout: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    inertia.router.post.mock.calls[0][2].onError({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Save failed. Please try again.')

    w.unmount()
    mountIjara({}, { realLayout: true })
    await nextTick()
    expect(toast().textContent.trim()).toBe('')
  })

  it('still shows the Calculate result when Inertia remounts the page before onSuccess (preserveState: false)', async () => {
    const w = mountIjara({ savedRows: [savedRow('A')] }, { realLayout: true })
    await findButton(w, /Calculate/).trigger('click')
    const { onSuccess } = inertia.router.post.mock.calls[0][2]

    // Inertia 2 swaps the page component (old one unmounted, new one mounted) and only then calls onSuccess
    w.unmount()
    mountIjara({ savedRows: [savedRow('A')] }, { realLayout: true })
    onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Ijara Mortgage projection calculated successfully.')
  })

  it.each([
    [{ is_calculated: true, needs_recalculation: false }, '● Calculated', ['badge', 'b-green']],
    [{ is_calculated: true, needs_recalculation: true }, '● Stale – Recalculate', ['badge', 'b-amber']],
    [{ is_saved: true }, '● Saved', ['badge']],
    [null, 'Not Started', ['badge']],
  ])('shows status %o as a zv badge', (status, label, classes) => {
    const w = mountIjara({ sectionStatuses: status ? { ijara_mortgage: status } : {} })
    const badge = w.findAll('span').find((s) => s.text() === label)
    expect(badge.classes().sort()).toEqual([...classes].sort())
  })

  it('marks the loan report schedule rows with classes, not inline colors', async () => {
    // The shape LoanEngine really sends: row_type 'disbursement' / 'payment', and is_grace / is_adjusted flags.
    const client = [
      { period: 0, row_type: 'disbursement' },
      { period: 1, row_type: 'payment', is_grace: true },
      { period: 2, row_type: 'payment', is_adjusted: true },
      { period: 3, row_type: 'payment' },
      { period: 4, row_type: 'payment', is_grace: true },   // only the client side is in its grace period
      { period: 5, row_type: 'payment' },
      { period: 6, row_type: 'payment' },
    ]
    const bank = [
      { period: 0, row_type: 'disbursement' },
      { period: 1, row_type: 'payment', is_grace: true },
      { period: 2, row_type: 'payment' },
      { period: 3, row_type: 'payment', is_grace: true },   // only the bank side is in its grace period
      { period: 4, row_type: 'payment' },
      { period: 5, row_type: 'payment' },
    ]                                                        // no bank row for period 6
    const loan = { property_type: 'Residential', disb_month_label: 'Jan 2026', tenor_months: 12, grace_months: 0,
      client_principal: 1000, client_rate_pct: 10, client_cbe_pct: 8, client_spread_pct: 2, client_summary: {},
      bank_principal: 800, bank_rate_pct: 9, bank_margin_pct: 1, bank_loans_pct: 80, bank_summary: {},
      client_schedule: client, bank_schedule: bank }
    globalThis.fetch = vi.fn(() => Promise.resolve({ ok: true, headers: { get: () => 'application/json' },
      json: () => Promise.resolve({ loans: [loan] }) }))

    const w = mountIjara({ savedRows: [savedRow('A')], savedResults: [{ new_disbursements: 1000 }] })
    await findButton(w, /Loan Report/).trigger('click')
    await flushPromises()

    const summary = [...document.body.querySelectorAll('[role="dialog"] tbody tr')].find((tr) => tr.textContent.includes('Jan 2026'))
    summary.click()
    await nextTick()

    const rows = [...document.body.querySelectorAll('[role="dialog"] .schedule-table tbody tr')]
    expect(rows.map((tr) => tr.className)).toEqual([
      'loan-sched-row is-disbursement',
      'loan-sched-row is-grace',
      'loan-sched-row is-adjusted',
      'loan-sched-row is-grace',
      'loan-sched-row is-grace',
      'loan-sched-row alternate',
      'loan-sched-row',
    ])
    expect(rows.every((tr) => !tr.getAttribute('style'))).toBe(true)

    // each schedule row: 7 client cells, 1 gap cell, then 7 bank cells (or one filler); the first cell of each side is the period
    const periodCells = (tr) => { const tds = tr.querySelectorAll('td'); return [tds[0], tds[8]] }
    const classesOf = (td) => td.className.split(/\s+/).filter(Boolean)
    const [clientCell, bankCell] = periodCells(rows[0])
    expect(classesOf(clientCell)).toEqual(expect.arrayContaining(['loan-sched-cell', 'client', 'is-disbursement']))
    expect(classesOf(bankCell)).toEqual(expect.arrayContaining(['loan-sched-cell', 'bank', 'is-disbursement']))
    expect(clientCell.getAttribute('style')).toBeNull()

    const [graceClient, graceBank] = periodCells(rows[1])
    expect(classesOf(graceClient)).toEqual(expect.arrayContaining(['loan-sched-cell', 'client', 'is-grace']))
    expect(classesOf(graceBank)).toEqual(expect.arrayContaining(['loan-sched-cell', 'bank', 'is-grace']))

    const [normalClient, bankOnlyGrace] = periodCells(rows[3])
    expect(classesOf(normalClient)).not.toContain('is-grace')
    expect(classesOf(bankOnlyGrace)).toEqual(expect.arrayContaining(['loan-sched-cell', 'bank', 'is-grace']))

    const [clientOnlyGrace, normalBank] = periodCells(rows[4])
    expect(classesOf(clientOnlyGrace)).toEqual(expect.arrayContaining(['loan-sched-cell', 'client', 'is-grace']))
    expect(classesOf(normalBank)).not.toContain('is-grace')

    const [, filler] = periodCells(rows[6])
    expect(filler.getAttribute('colspan')).toBe('7')
    expect(classesOf(filler)).toEqual(['loan-sched-cell', 'bank', 'loan-sched-empty'])
  })
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the opening balance and results steps in the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroOpeningResults.test.js
//
//  The opening balance sheet moves to the ZAVERO shell the way the other study steps did: white .inp/.sel fields,
//  ZAVERO cards, badges, notes and buttons, the schedules in ZvModal, the save message in the layout toast, and no
//  inline colours.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton, fakeServer, BASE } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import OpeningBalance from '@/Pages/FinancialStudies/OpeningBalanceStep.vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

function open(Page, props = {}) {
  resetInertia()
  return mount(Page, {
    props: baseProps(props),
    global: { stubs: { ZaveroLayout: Shell, StudyBar: true }, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
}

const study = { id: 9, name: 'Test Study', company_id: 7, duration_years: 1, study_start_date: '2026-01-01', start_date: '2026-01' }
// the inline colours of an element and everything in it
const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const dialogButton = (text) => [...dialog().querySelectorAll('button')].find((b) => b.textContent.replace(/\s+/g, ' ').trim() === text)
const toolbar = (w) => w.findAll('.toolbar button')
const toast = useZvToast()
const answer = (json, ok = true) => ({ ok, status: ok ? 200 : 422, json: () => Promise.resolve(json) })
function slowServer() {
  const pending = []
  globalThis.fetch = vi.fn(() => new Promise((resolve) => pending.push(resolve)))
  return (json, ok = true) => pending.shift()(answer(json, ok))
}
async function typeIn(input, value) {
  input.value = String(value)
  input.dispatchEvent(new Event('input'))
  await flushPromises()
}

// ── Opening Balance ───────────────────────────────────────────────────────────
// balanced: assets 100,000 (FA net 60,000 + debtor 15,000 + cash 25,000) = liabilities 40,000 + equity 60,000
const obSaved = (extra = {}) => ({
  as_of_date: '2025-12-31', notes: 'Audited', cash_bank: 25000,
  fixed_assets: [{ label: 'Servers', custom_label: '', gross_amount: 80000, accum_dep: 20000, monthly_dep: 1000, dep_months_remaining: 60 }],
  lt_investments: [{ label: 'Equity in XYZ', amount: 0, settlement_schedule: [], dividends_schedule: [] }],
  other_lt_assets: [], rou_assets: [],
  portfolio: { performing: { amount: 0, ecl_amount: 0, ecl_rate: 0, principal_schedule: [], interest_schedule: [] },
    non_performing: { amount: 0, ecl_amount: 0, ecl_rate: 0, principal_schedule: [], interest_schedule: [] } },
  other_debtors: [{ label: 'Staff Loans', amount: 15000, settlement_schedule: [] }, { label: 'Prepayments', amount: 0, settlement_schedule: [] }],
  liabilities: { oda_amount: 40000, portfolio_loans_amount: 0, portfolio_loans_principal_schedule: [], portfolio_loans_interest_schedule: [] },
  lease_rent_liabilities: [], other_creditors: [], lt_bank_loans: [], other_lt_liabilities: [],
  equity: { paid_up_capital: 60000, legal_reserve: 0, fra_reserve: 0, general_reserve: 0, retained_earnings: 0, retained_earnings_dividend_schedule: [] },
  ...extra,
})
const obProps = (extra = {}) => ({ study, savedData: obSaved(), studyMonths: ['2026-01', '2026-02', '2026-03'],
  fixedAssetOptions: ['Servers', 'Furniture'], ...extra })

describe('Opening Balance page in the ZAVERO design', () => {
  let realLocation
  beforeEach(() => { resetInertia(); toast.clearToast(); realLocation = window.location })
  afterEach(() => { Object.defineProperty(window, 'location', { value: realLocation, writable: true, configurable: true }) })

  it('sits in the study bar as the opening balance page', () => {
    const w = open(OpeningBalance, obProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('opening_balance')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in the page and the schedule dialog', async () => {
    const w = open(OpeningBalance, obProps())
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.element.querySelector('section-block')).toBeNull()
    await findButton(w, /Dividends Schedule/).trigger('click')
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.unmount()
  })

  it('shows whether the sheet balances in a ZAVERO badge and note', async () => {
    const w = open(OpeningBalance, obProps())
    expect(w.find('.pagehead .badge.b-green').text()).toBe('✓ Balanced')
    expect(w.find('.note.ok').text()).toContain('Balance sheet is balanced')
    await w.find('[data-test="cash-bank"]').setValue(26000)
    expect(w.find('.pagehead .badge.b-amber').text()).toBe('⚠ Not Balanced')
    expect(w.find('.note.bad').text()).toContain('Difference: 1,000')
  })

  it('enters a settlement schedule in the ZAVERO dialog: the scheduled total, clear and save', async () => {
    const w = open(OpeningBalance, obProps())
    // the first plain "Settlement" button is the first other debtor's (the investment's says "Settlement Schedule")
    const settle = () => w.findAll('button').filter((b) => /Settlement(?! Schedule)/.test(b.text()))[0]
    expect(settle().classes()).not.toContain('is-set')
    await settle().trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Staff Loans — Settlement Schedule')
    const months = () => [...dialog().querySelectorAll('input[data-test="schedule-month"]')]
    expect(months()).toHaveLength(3)
    await typeIn(months()[0], 10000)
    expect(dialog().querySelector('.badge.b-amber').textContent.trim()).toBe('Scheduled: 10,000')
    await typeIn(months()[1], 5000)
    expect(dialog().querySelector('.badge.b-green').textContent.trim()).toBe('Scheduled: 15,000')
    dialogButton('Clear All').click()
    await flushPromises()
    expect(months().map((i) => i.value)).toEqual(['0', '0', '0'])
    await typeIn(months()[2], 15000)
    dialogButton('Save Schedule').click()
    await flushPromises()
    expect(w.vm.otherDebtors[0].settlement_schedule).toEqual([{ month: '2026-03', amount: 15000 }])
    expect(settle().classes()).toContain('is-set')
    expect(settle().text()).toContain('(15,000)')
    w.unmount()
  })

  it('removes a row with its ✕ button', async () => {
    const w = open(OpeningBalance, obProps())
    await w.findAll('button.xbtn[aria-label="Remove debtor"]')[1].trigger('click')
    expect(w.vm.otherDebtors.map((r) => r.label)).toEqual(['Staff Loans'])
  })

  it('shows a save in the ZAVERO toast, a refused save in a note, and drops an answer that comes after the user left', async () => {
    const reply = slowServer()
    const w = open(OpeningBalance, obProps())
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Opening balance saved successfully.', type: 'success' })
    toast.clearToast()
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    reply({ success: false, message: 'Balance sheet does not balance' }, false)
    await flushPromises()
    expect(w.find('[data-test="save-error"]').classes()).toEqual(expect.arrayContaining(['note', 'bad']))
    expect(toast.message.value).toBe('')
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    w.unmount()
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toBe('')
  })

  it('locks Save and Save & Next while one of them runs, and keeps them locked while the next page loads', async () => {
    const loc = { href: 'http://localhost/start', origin: 'http://localhost', pathname: '/start', search: '' }
    Object.defineProperty(window, 'location', { value: loc, writable: true, configurable: true })
    const reply = slowServer()
    const w = open(OpeningBalance, obProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual(['', ''])
    reply({ success: true, redirect: `${BASE}/results` })
    await flushPromises()
    expect(loc.href).toBe(`${BASE}/results`)
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual(['', ''])
  })

  it('opens the buttons again when the server refuses Save & Next', async () => {
    fakeServer({ success: false, message: 'Refused' }, { ok: false })
    const w = open(OpeningBalance, obProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    await flushPromises()
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual([undefined, undefined])
    expect(w.find('[data-test="save-error"]').text()).toContain('Refused')
  })
})

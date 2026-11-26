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
import FinancialResults from '@/Pages/FinancialStudies/FinancialResults.vue'
import { inertia } from '../helpers/inertia.js'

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

// ── Financial Results ─────────────────────────────────────────────────────────
const FR_MONTHS = ['2026-11', '2026-12', '2027-01', '2027-02']
const FR_MONTHLY = {
  '2026-11': { total_revenue: 100, net_profit: -10, ebitda: 20, gross_profit: 60, ecl_provision: 5, new_disbursements: 400, bs_total_assets: 1000, bs_total_liabilities: 800, bs_portfolio: 700, bs_cash: 50, bs_check: 0, leasing_revenue: 100 },
  '2026-12': { total_revenue: 120, net_profit: 20, ebitda: 30, gross_profit: 70, ecl_provision: 6, new_disbursements: 500, bs_total_assets: 1200, bs_total_liabilities: 900, bs_portfolio: 900, bs_cash: 60, bs_check: 0, leasing_revenue: 120 },
  '2027-01': { total_revenue: 200, net_profit: 40, ebitda: 60, gross_profit: 120, ecl_provision: 8, new_disbursements: 600, bs_total_assets: 1500, bs_total_liabilities: 1000, bs_portfolio: 1100, bs_cash: 70, bs_check: 0, leasing_revenue: 200 },
  '2027-02': { total_revenue: 220, net_profit: 50, ebitda: 70, gross_profit: 130, ecl_provision: 9, new_disbursements: 700, bs_total_assets: 1800, bs_total_liabilities: 1100, bs_portfolio: 1300, bs_cash: 80, bs_check: 7, leasing_revenue: 220 },
}
const frProps = (extra = {}) => ({ company: { id: 7, name: 'Test Co' }, study: { ...study, duration_years: 3, study_currency: 'EGP' },
  studyMonths: FR_MONTHS, monthly: FR_MONTHLY, revenueStreams: ['leasing'], ...extra })
const tabs = (w) => w.findAll('.subtabs button')

describe('Financial Results page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast() })

  it('sits in the study bar as the results page', () => {
    const w = open(FinancialResults, frProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('results')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in every statement, monthly and yearly', async () => {
    const w = open(FinancialResults, frProps())
    expect(tabs(w)).toHaveLength(5)   // the loop below must really visit the five statements
    for (const g of ['Monthly', 'Annual']) {
      await findButton(w, new RegExp(`^${g}$`)).trigger('click')
      for (const tab of tabs(w)) {
        await tab.trigger('click')
        expect(notZvIn(w.element)).toEqual([])
        expect(painted(w.element)).toEqual([])
      }
    }
  })

  it('switches the statements with ZAVERO sub-tabs', async () => {
    const w = open(FinancialResults, frProps())
    expect(tabs(w).map((b) => b.text())).toEqual(['📊 Income Statement', '🏦 Balance Sheet', '💸 Cash Flow', '🏦 ODAs Statement', '📐 Ratio Analysis'])
    expect(tabs(w)[0].classes()).toContain('on')
    await tabs(w)[1].trigger('click')
    expect(w.vm.activeStatement).toBe('balance')
    expect(tabs(w)[1].classes()).toContain('on')
    expect(tabs(w)[0].classes()).not.toContain('on')
  })

  it('switches monthly and yearly columns with a ZAVERO segmented toggle', async () => {
    const w = open(FinancialResults, frProps())
    const seg = () => w.findAll('.seg button').map((b) => [b.text(), b.classes().includes('btn-line')])
    expect(seg()).toEqual([['Monthly', false], ['Annual', true]])
    expect(w.find('table.fr-table.fr-wide').exists()).toBe(true)
    await findButton(w, /^Annual$/).trigger('click')
    expect(seg()).toEqual([['Monthly', true], ['Annual', false]])
    expect(w.find('table.fr-table.fr-wide').exists()).toBe(false)
  })

  it('colours the figures with ZAVERO tone classes: a loss red, a profit green, a balanced check green', async () => {
    const w = open(FinancialResults, frProps())
    const rowCells = (label) => w.findAll('tr').find((tr) => tr.find('td').exists() && tr.find('td').text() === label).findAll('td').slice(1)
    // the income statement's total row (the executive summary has a "Net Profit" row of its own)
    expect(rowCells('NET PROFIT').map((td) => td.classes().find((c) => c.startsWith('c-')))).toEqual(['c-neg', 'c-pos', 'c-pos', 'c-pos'])
    await tabs(w)[1].trigger('click')
    expect(w.vm.bsCellColor('2027-02', 'bs_check', false)).toBe('c-neg')
  })

  it('opens a revenue group to show its streams', async () => {
    const w = open(FinancialResults, frProps())
    const group = w.find('tr.fr-group')
    const detail = () => w.find('tr.fr-detail')
    expect(detail().isVisible()).toBe(false)
    await group.trigger('click')
    expect(detail().isVisible()).toBe(true)
  })

  it('shows the ratio cards with ZAVERO badges and coloured bars', async () => {
    const w = open(FinancialResults, frProps())
    await tabs(w)[4].trigger('click')
    const cards = w.findAll('.fr-ratio-card')
    expect(cards.length).toBeGreaterThan(0)
    for (const card of cards) {
      expect(card.find('.badge').classes().some((c) => ['b-green', 'b-amber', 'b-na'].includes(c))).toBe(true)
    }
    expect(w.findAll('.fr-spark-bar').every((b) => b.classes().some((c) => c.startsWith('spark-')))).toBe(true)
  })

  it('shows whether the equity injections were saved in the colour of the answer', async () => {
    const w = open(FinancialResults, frProps())
    await tabs(w)[2].trigger('click')
    await findButton(w, /Save Equity Injections/).trigger('click')
    inertia.router.post.mock.calls.at(-1)[2].onSuccess()
    await flushPromises()
    expect(w.find('[data-test="equity-msg"]').classes()).toContain('c-pos')
    await findButton(w, /Save Equity Injections/).trigger('click')
    inertia.router.post.mock.calls.at(-1)[2].onError({ x: 'bad' })
    await flushPromises()
    expect(w.find('[data-test="equity-msg"]').classes()).toContain('c-neg')
  })
})

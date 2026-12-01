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
import EnterActuals from '@/Pages/FinancialStudies/EnterActuals.vue'
import VariancePage from '@/Pages/FinancialStudies/VariancePage.vue'
import StudyReport from '@/Pages/FinancialStudies/StudyReport.vue'
import Valuation from '@/Pages/FinancialStudies/Valuation.vue'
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

  it.each([
    ['Back shows the page again from the browser cache', () => window.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: true }))],
    ['the load was stopped and nothing came', () => vi.advanceTimersByTime(10000)],
  ])('opens the buttons again when %s', async (_, act) => {
    const loc = { href: 'http://localhost/start', origin: 'http://localhost', pathname: '/start', search: '' }
    Object.defineProperty(window, 'location', { value: loc, writable: true, configurable: true })
    fakeServer({ success: true, redirect: `${BASE}/results` })
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    try {
      const w = open(OpeningBalance, obProps())
      await findButton(w, /Save\s*&\s*Next/).trigger('click')
      for (let i = 0; i < 20; i++) await Promise.resolve()
      window.dispatchEvent(new Event('pageshow'))
      expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual(['', ''])
      act()
      await w.vm.$nextTick()
      expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual([undefined, undefined])
    } finally {
      vi.useRealTimers()
    }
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

// ── Enter Actuals ─────────────────────────────────────────────────────────────
const ACT_MONTHS = ['2026-01', '2026-02']
const ACT_MONTHLY = { '2026-01': { total_revenue: 1200, net_profit: 5, bs_cash: 100 }, '2026-02': { total_revenue: 1300, net_profit: 6, bs_cash: 120 } }
const actProps = (extra = {}) => ({ company: { id: 7, name: 'Test Co' }, study: { ...study, study_currency: 'EGP' }, studyMonths: ACT_MONTHS,
  monthly: ACT_MONTHLY, revenueStreams: ['leasing'], actuals: { '2026-01': { total_revenue: 900 } }, expenseLines: [], manpowerDeptLines: [], ...extra })
// the input of a line in a month (the first one on the row whose first cell has that label)
function actInput(w, label, month = 0) {
  const tr = w.findAll('tr').find((r) => r.find('td').exists() && r.find('td').text().replace(/^·\s*/, '') === label)
  return tr.findAll('input')[month]
}

describe('Enter Actuals page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast(); window.axios = { post: vi.fn(() => Promise.resolve({ data: {} })) } })

  it('sits in the study bar under the results', () => {
    const w = open(EnterActuals, actProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('results')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in every statement', async () => {
    const w = open(EnterActuals, actProps())
    expect(w.findAll('.subtabs button')).toHaveLength(3)
    for (const tab of w.findAll('.subtabs button')) {
      await tab.trigger('click')
      expect(notZvIn(w.element)).toEqual([])
      expect(painted(w.element)).toEqual([])
    }
  })

  it('marks a box saved, changed or plain with a class, and counts the changes on the tab', async () => {
    const w = open(EnterActuals, actProps())
    expect(actInput(w, 'Total Revenue').classes()).toContain('is-saved')
    expect(actInput(w, 'Total Revenue', 1).classes()).toContain('is-plain')
    await actInput(w, 'Total Revenue', 1).setValue('1400')
    await actInput(w, 'Total Revenue', 1).trigger('change')
    expect(actInput(w, 'Total Revenue', 1).classes()).toContain('is-dirty')
    expect(w.findAll('.subtabs button')[0].find('.badge').text()).toBe('1')
  })

  it('saves from the bar at the bottom and shows the answer in a ZAVERO note', async () => {
    const w = open(EnterActuals, actProps())
    const save = () => w.find('.act-bar button')
    expect(save().attributes('disabled')).toBeDefined()
    await actInput(w, 'Total Revenue', 1).setValue('1400')
    await actInput(w, 'Total Revenue', 1).trigger('change')
    expect(save().attributes('disabled')).toBeUndefined()
    await save().trigger('click')
    await flushPromises()
    expect(window.axios.post).toHaveBeenCalledTimes(1)
    expect(w.find('.note.ok').text()).toContain('1 value saved')
    window.axios.post = vi.fn(() => Promise.reject({ response: { data: { message: 'Month is locked' } } }))
    await actInput(w, 'Total Revenue', 1).setValue('1500')
    await actInput(w, 'Total Revenue', 1).trigger('change')
    await save().trigger('click')
    await flushPromises()
    expect(w.find('.note.bad').text()).toContain('Month is locked')
  })

  it('opens a stream group to show its streams', async () => {
    const w = open(EnterActuals, actProps())
    const detail = () => w.find('tr.act-stream')
    expect(detail().isVisible()).toBe(false)
    await w.find('tr.act-toggle').trigger('click')
    expect(detail().isVisible()).toBe(true)
  })
})

// ── Variance ──────────────────────────────────────────────────────────────────
const VAR_MONTHS = ['2026-11', '2026-12']
const VAR_MONTHLY = { '2026-11': { total_revenue: 100, bs_cash: 500 }, '2026-12': { total_revenue: 100, bs_cash: 600 } }
const varProps = (extra = {}) => ({ company: { id: 7, name: 'Test Co' }, study: { ...study, study_currency: 'EGP' }, studyMonths: VAR_MONTHS,
  monthly: VAR_MONTHLY, revenueStreams: ['leasing'], expenseLines: [], manpowerDeptLines: [],
  actuals: { '2026-11': { total_revenue: { value: 75 } }, '2026-12': { total_revenue: { value: 120 } } },
  varianceNotes: { '2026-12': { total_revenue: { variance_comment: 'Early payment', action_to_take: 'None', priority: 'low' } } }, ...extra })

describe('Variance page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast(); window.axios = { post: vi.fn(() => Promise.resolve({ data: {} })) } })

  it('sits in the study bar under the results', () => {
    const w = open(VariancePage, varProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('results')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in every statement and the note box', async () => {
    const w = open(VariancePage, varProps())
    expect(w.findAll('.subtabs button')).toHaveLength(3)
    for (const tab of w.findAll('.subtabs button')) {
      await tab.trigger('click')
      expect(notZvIn(w.element)).toEqual([])
      expect(painted(w.element)).toEqual([])
    }
    await w.findAll('.subtabs button')[0].trigger('click')
    await w.find('button.note-btn').trigger('click')
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.unmount()
  })

  it('switches the statements with ZAVERO sub-tabs and the columns with a segmented toggle', async () => {
    const w = open(VariancePage, varProps())
    const t = () => w.findAll('.subtabs button')
    expect(t()[0].classes()).toContain('on')
    await t()[2].trigger('click')
    expect(t()[2].classes()).toContain('on')
    expect(w.vm.activeStatement).toBe('cashflow')
    expect(w.findAll('.seg button').map((b) => b.classes().includes('btn-line'))).toEqual([false, true])
    await findButton(w, /^Annual$/).trigger('click')
    expect(w.findAll('.seg button').map((b) => b.classes().includes('btn-line'))).toEqual([true, false])
  })

  it('colours the variance with a tone class and marks a cell that has a note', async () => {
    const w = open(VariancePage, varProps())
    const revenue = w.findAll('tr').find((tr) => tr.find('td').exists() && tr.find('td').text() === 'Total Revenue')
    const pcts = revenue.findAll('.var-pct')
    expect(pcts.map((p) => [p.text(), p.classes().find((c) => c.startsWith('c-'))])).toEqual([['-25.0%', 'c-neg'], ['+20.0%', 'c-pos']])
    const notes = revenue.findAll('button.note-btn')
    expect(notes.map((b) => [b.classes().includes('is-set'), b.attributes('aria-label')])).toEqual([[false, 'Add variance note'], [true, 'Edit variance note']])
  })

  it('edits a note in the ZAVERO dialog: the comment, the action and the priority as a segmented toggle', async () => {
    const w = open(VariancePage, varProps())
    const revenue = w.findAll('tr').find((tr) => tr.find('td').exists() && tr.find('td').text() === 'Total Revenue')
    await revenue.findAll('button.note-btn')[1].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Variance Note')
    const prio = () => [...dialog().querySelectorAll('.seg button')].map((b) => [b.textContent.trim(), b.classList.contains('btn-line')])
    expect(prio()).toEqual([['Low', false], ['Medium', true], ['High', true]])
    dialogButton('High').click()
    await flushPromises()
    expect(w.vm.noteForm.priority).toBe('high')
    expect(prio()).toEqual([['Low', true], ['Medium', true], ['High', false]])
    expect([...dialog().querySelectorAll('textarea')].every((t) => t.classList.contains('pin'))).toBe(true)
    dialogButton('Cancel').click()
    await flushPromises()
    expect(dialog()).toBeNull()
    w.unmount()
  })
})

// ── Study Report ──────────────────────────────────────────────────────────────
const RP_STUDY = { id: 9, name: 'Plan 2026', business_type: 'Manufacturing', business_sector: 'Food', duration_years: 3, study_currency: 'EGP', study_start_date: '2026-01-15', study_end_date: '2028-12-31' }
const rpProps = (extra = {}) => ({ study: RP_STUDY, writeups: { manpower: { text: 'Hiring plan', lang: 'en' } }, products: [], projections: {},
  manpowerData: [{ dept: 'direct_labor', net_salary: 1000, salary_taxes_pct: 10, social_insurance_pct: 20, y1_count: Array(12).fill(2) }],
  expensesData: [], fixedAssetsData: [], openingBalance: null, ...extra })

describe('Study Report page in the ZAVERO design', () => {
  beforeEach(() => resetInertia())

  it('paints nothing with an inline colour', () => {
    const w = open(StudyReport, rpProps())
    expect(painted(w.element)).toEqual([])
  })

  it('shows each step on the cover as done or pending with classes', () => {
    const w = open(StudyReport, rpProps())
    const steps = w.findAll('.rp-step')
    expect(steps).toHaveLength(7)
    expect(steps.filter((st) => st.classes().includes('is-done')).map((st) => [st.find('.rp-step-label').text(), st.find('.rp-step-state').text()]))
      .toEqual([['Study Setup', '◎ Data only'], ['Manpower Plan', '✓ Written']])
  })

  it('puts each section in a ZAVERO card with the tone of its step, and its total in a total row with a tone class', () => {
    const w = open(StudyReport, rpProps())
    const cards = w.findAll('section.card.rp-sec')
    expect(cards.map((c) => c.attributes('id'))).toEqual(['section-setup', 'section-manpower'])
    expect(cards[1].classes()).toContain('rp-tone-k4')
    const total = cards[1].find('tfoot tr.tot')
    expect(total.findAll('td').map((td) => td.text())).toEqual(['TOTAL', '1', '2,857', '34,286'])
    expect(total.findAll('td')[2].classes()).toContain('c-pos')
  })

  it('jumps to a section and prints from ZAVERO buttons', async () => {
    const w = open(StudyReport, rpProps())
    const target = document.getElementById('section-manpower')
    target.scrollIntoView = vi.fn()
    await w.findAll('.rp-jump .btn').find((b) => b.text().includes('Manpower Plan')).trigger('click')
    expect(target.scrollIntoView).toHaveBeenCalled()
    const print = vi.spyOn(window, 'print').mockImplementation(() => {})
    await findButton(w, /Download PDF/).trigger('click')
    expect(print).toHaveBeenCalled()
    print.mockRestore()
    w.unmount()
  })
})

// ── Valuation ─────────────────────────────────────────────────────────────────
const vaProps = (extra = {}) => ({
  study: { id: 9, name: 'Plan', duration_years: 3, study_currency: 'EGP' },
  assumptions: { cost_of_equity_pct: 18, perpetual_growth_rate_pct: 4, rev_multiplier: 2.5, rev_weight: 20, ebitda_multiplier: 8, ebitda_weight: 20, pbv_multiplier: 1.5, pbv_weight: 20, dcf_weight: 40 },
  years: [2026, 2027],
  yearBuckets: { 2026: { total_revenue: 100, ebitda: 30, net_profit: 20, last_equity: 150, last_portfolio: 500 }, 2027: { total_revenue: 150, ebitda: 45, ebitda_after_ecl: 45, net_profit: -5, last_equity: 170, last_portfolio: 700 } },
  dcfData: { total_dcf: 1000, terminal_value: 1500, terminal_pv: 600, pre_terminal_pv: 400, rows: [{ year: 2026, fcf: 10, df: 0.8475, pv: 8 }, { year: 2027, fcf: -2, df: 0.7182, pv: -1 }] },
  methods: [
    { key: 'dcf', label: 'DCF', color: '#3b82f6', value: 1000, weight: 40 },
    { key: 'rev', label: 'Revenue', color: '#22c55e', value: 500, weight: 20 },
    { key: 'ebitda', label: 'EBITDA', color: '#f59e0b', value: 480, weight: 20 },
    { key: 'pbv', label: 'P/BV', color: '#a78bfa', value: 315, weight: 20 },
  ],
  blendedValue: 659,
  sensitivity: { growth_labels: ['3%', '4%', '5%'], base_row: 1, base_col: 1, rows: [{ rate: 16, cols: [1300, 1150, 1000] }, { rate: 18, cols: [1100, 1000, 900] }] },
  ...extra,
})

describe('Valuation page in the ZAVERO design', () => {
  beforeEach(() => resetInertia())

  it('paints nothing with an inline colour, even the colours the server sends with each method', () => {
    const w = open(Valuation, vaProps())
    expect(painted(w.element)).toEqual([])
  })

  it('colours each method by its key with a class, and sizes its weight bar', () => {
    const w = open(Valuation, vaProps())
    const cards = w.findAll('.va-method')
    expect(cards.map((c) => c.classes().find((k) => k.startsWith('mv-')))).toEqual(['mv-dcf', 'mv-rev', 'mv-ebitda', 'mv-pbv'])
    expect(cards[0].find('.va-bar-fill').attributes('style')).toBe('width: 40%;')
  })

  it('marks the base case of the sensitivity grid and colours each value by its band', () => {
    const w = open(Valuation, vaProps())
    const cells = w.findAll('.va-sens td.num')
    const base = cells.filter((td) => td.classes().includes('is-base'))
    expect(base.map((td) => td.text())).toEqual(['1,000'])
    expect(cells.map((td) => td.classes().find((k) => k.startsWith('sens-')))).toEqual(['sens-hi', 'sens-hi', 'sens-mid', 'sens-up', 'sens-mid', 'sens-down'])
  })

  it('colours a cash flow and a P&L figure with tone classes', () => {
    const w = open(Valuation, vaProps())
    const fy = (y) => w.findAll('tr').find((r) => r.find('td').exists() && r.find('td').text() === `FY ${y}`)
    expect(fy(2026).findAll('td')[1].classes()).toContain('c-pos')
    expect(fy(2027).findAll('td')[1].classes()).toContain('c-neg')
  })
})

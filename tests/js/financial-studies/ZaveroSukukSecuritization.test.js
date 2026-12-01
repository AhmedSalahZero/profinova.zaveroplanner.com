// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Securitization and Sukuk pages in the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroSukukSecuritization.test.js
//
//  Both pages move to the ZAVERO shell the way the other Sales pages did: white
//  .inp/.sel/.pin fields, zv badges, the layout toast, a confirm box before a row
//  is removed and no inline colours (the Sukuk result lines and schedule row types
//  had their colours, and a light-grey fallback, written in the script).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import Securitization from '@/Pages/FinancialStudies/Sales/SecuritizationProjection.vue'
import Sukuk from '@/Pages/FinancialStudies/Sales/SukukProjection.vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

function open(Page, props = {}, { realLayout = false } = {}) {
  resetInertia()
  const stubs = realLayout ? { StudyBar: true } : { ZaveroLayout: Shell, StudyBar: true }
  return mount(Page, {
    props: baseProps(props),
    global: { stubs, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
}

const study = { id: 9, name: 'Test Study', company_id: 7, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01' }
const dialog = () => document.body.querySelector('[role="dialog"]')
const dialogButton = (text) => [...(dialog()?.querySelectorAll('button') ?? [])].find((b) => b.textContent.trim() === text)
const toast = () => document.body.querySelector('.toast')
const painted = (root) => [...root.querySelectorAll('[style]')].map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZv = (w) => w.findAll('input, select, textarea').filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classes().includes(c))).map((f) => f.html().slice(0, 80))

// ── Securitization ────────────────────────────────────────────────────────────
const config = (id, stream, month) => ({ id, revenue_stream: stream, disbursement_date: month, securitization_date: '2026-06-01',
  annual_discount_rate: 10, collection_revenue_rate: 1, mtl_early_settlement_rate: 1, securitization_expense: 5000 })
const result = (id, profit) => ({ revenue_stream: 'leasing', disbursement_date: '2026-02', disbursement_amount: 1000000, schedule_amounts: 1200000,
  securitization_date: '2026-06-01', net_present_value: 950000, profit_or_loss: profit, collection_revenue_total: 3000,
  collection_revenue_monthly: { '2026-06': 1000, '2026-07': 2000 }, settlement_expense: 400, securitization_expense: 5000 })
const secProps = (extra = {}) => ({ study, eligibleStreams: ['leasing', 'direct_factoring'],
  configs: [config(1, 'leasing', '2026-02'), config(2, 'direct_factoring', '2026-03')],
  results: { 1: result(1, 25000), 2: { ...result(2, -4000), revenue_stream: 'direct_factoring' } }, ...extra })
const secStreams = (w) => w.findAll('select[data-test="sec-stream"]').map((s) => s.element.value)

describe('Securitization page in the ZAVERO design', () => {
  beforeEach(() => {
    resetInertia()
    useZvToast().clearToast()
  })

  it('sits in the study bar as the Securitization page', () => {
    const w = open(Securitization, secProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('securitization')
  })

  it('uses only white zv controls and paints nothing with an inline colour', async () => {
    const w = open(Securitization, secProps())
    await w.find('button.coll-toggle').trigger('click')   // the monthly collection breakdown too
    expect(w.findAll('.cell-input, .cell-select')).toHaveLength(0)
    expect(notZv(w)).toEqual([])
    expect(painted(w.element)).toEqual([])
  })

  it('asks before removing an entry and removes only after Remove', async () => {
    const w = open(Securitization, secProps())
    expect(secStreams(w)).toEqual(['leasing', 'direct_factoring'])
    await w.findAll('button.xbtn')[0].trigger('click')
    dialogButton('Cancel').click()
    await nextTick()
    expect(secStreams(w)).toEqual(['leasing', 'direct_factoring'])

    await w.findAll('button.xbtn')[0].trigger('click')
    const remove = dialogButton('Remove')
    remove.click()
    remove.click()
    await nextTick()
    expect(secStreams(w)).toEqual(['direct_factoring'])
  })

  it.each([
    [{ is_calculated: true, needs_recalculation: false }, 'Calculated', ['badge', 'b-green']],
    [{ is_calculated: true, needs_recalculation: true }, 'Needs Recalculation', ['badge', 'b-amber']],
    [{ is_saved: true }, 'Saved', ['badge']],
    [null, 'Not Started', ['b-na', 'badge']],
  ])('shows status %o as a zv badge', (status, label, classes) => {
    const w = open(Securitization, secProps({ sectionStatuses: status ? { securitization: status } : {} }))
    expect(w.findAll('span').find((s) => s.text() === label).classes().sort()).toEqual([...classes].sort())
  })

  it('shows the save and calculate results in the toast of the real layout', async () => {
    const w = open(Securitization, secProps(), { realLayout: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const save = inertia.router.post.mock.calls[0][2]
    save.onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Securitization configuration saved.')
    save.onError({ rows: 'A securitization date is needed.' })
    save.onFinish()
    await nextTick()
    expect(toast().textContent.trim()).toBe('A securitization date is needed.')
    expect(toast().classList.contains('bad')).toBe(true)

    await findButton(w, /Calculate/).trigger('click')
    inertia.router.post.mock.calls[1][2].onError({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Calculation failed.')
  })

  it('flags two entries of the same stream and month, and locks Save, Calculate and Save & Next', async () => {
    const w = open(Securitization, secProps({ configs: [config(1, 'leasing', '2026-02'), config(2, 'leasing', '2026-02')] }))
    expect(w.find('.dup-note').exists()).toBe(true)
    expect(w.findAll('tr.dup-row')).toHaveLength(2)
    for (const re of [/^\s*Save\s*$/, /Calculate/, /Save\s*&\s*Next/]) expect(findButton(w, re).attributes('disabled')).toBeDefined()

    await w.findAll('select[data-test="sec-stream"]')[1].setValue('direct_factoring')
    expect(w.find('.dup-note').exists()).toBe(false)
    expect(findButton(w, /^\s*Save\s*$/).attributes('disabled')).toBeUndefined()
  })

  it('writes a profit with + in the positive colour and a loss in the negative colour', () => {
    const w = open(Securitization, secProps())
    const cells = w.findAll('td.pl-cell')
    expect(cells.map((c) => c.text())).toEqual(['+25,000', '-4,000', '+21,000'])
    expect(cells.map((c) => c.classes().includes('pos') ? 'pos' : c.classes().includes('neg') ? 'neg' : '')).toEqual(['pos', 'neg', 'pos'])
  })

  it('marks each stream badge with its own stream colour class', () => {
    const w = open(Securitization, secProps())
    const badges = w.findAll('.stream-badge')
    expect(badges.map((b) => b.classes().find((c) => c.startsWith('s-')))).toEqual(['s-leasing', 's-direct_factoring'])
  })
})

// ── Sukuk ─────────────────────────────────────────────────────────────────────
const tranche = (name) => ({ issuer_name: name, sukuk_structure: 'ijara', distribution_rate: 12, tenor_months: 24, distribution_frequency: 'semi_annual',
  purchase_price_pct: 100, issuer_rating: 'sovereign', currency: 'EGP', monthly_amounts: [0, 1000000] })
const issue = (name, id = undefined) => ({ id, tranche_name: name, sukuk_structure: 'ijara', rate_type: 'fixed', distribution_rate: 12, margin_over_cbe: 2,
  repayment_type: 'bullet', tenor_months: 12, distribution_frequency: 'quarterly', issue_price_pct: 100, issuance_cost: 0,
  investor_rating: 'investment_grade', currency: 'EGP', funding_use: 'lending_portfolio', monthly_amounts: [0, 500000] })
const sukukProps = (extra = {}) => ({ study,
  savedRows: [tranche('T1'), tranche('T2')], savedIssuanceRows: [issue('Series A', 5), issue('Series B', 6)],
  savedResults: [{ month: '2026-01-01', new_investments: 1000000, ecl_provision: 300, net_investment_income: 9000, active_tranches: 2 }],
  savedIssuanceResults: [{ month: '2026-01-01', new_issuances: 500000, distribution_cost: 2000, net_financing_cost: 2500, active_tranches: 1 }],
  ...extra })
const tab = (w, label) => w.findAll('.subtabs button').find((b) => b.text().includes(label))
const issuerNames = (w) => w.findAll('input[placeholder="e.g. Government Sukuk T1"]').map((i) => i.element.value)
const issueNames = (w) => w.findAll('input[placeholder="e.g. Series A 2026"]').map((i) => i.element.value)

describe('Sukuk page in the ZAVERO design', () => {
  beforeEach(() => {
    resetInertia()
    useZvToast().clearToast()
  })

  it('sits in the study bar as the Sukuk page', () => {
    const w = open(Sukuk, sukukProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('sukuk')
  })

  it('switches between the purchase and the issuance tabs', async () => {
    const w = open(Sukuk, sukukProps())
    expect(tab(w, 'Purchased').classes()).toContain('on')
    expect(tab(w, 'Purchased').attributes('aria-selected')).toBe('true')
    expect(issuerNames(w)).toEqual(['T1', 'T2'])

    await tab(w, 'Issued').trigger('click')
    expect(tab(w, 'Issued').classes()).toContain('on')
    expect(tab(w, 'Purchased').attributes('aria-selected')).toBe('false')
    expect(issueNames(w)).toEqual(['Series A', 'Series B'])
  })

  it('uses only white zv controls and paints nothing with an inline colour on both tabs', async () => {
    const w = open(Sukuk, sukukProps())
    expect(w.findAll('.cell-input, .cell-select, .cell-input-purple, .cell-select-purple')).toHaveLength(0)
    expect(notZv(w)).toEqual([])
    expect(painted(w.element)).toEqual([])
    await tab(w, 'Issued').trigger('click')
    expect(notZv(w)).toEqual([])
    expect(painted(w.element)).toEqual([])
  })

  it.each([
    ['a purchased tranche', null, issuerNames, ['T1', 'T2'], ['T2']],
    ['an issued tranche', 'Issued', issueNames, ['Series A', 'Series B'], ['Series B']],
  ])('asks before removing %s and removes only after Remove', async (_what, tabLabel, names, before, after) => {
    const w = open(Sukuk, sukukProps())
    if (tabLabel) await tab(w, tabLabel).trigger('click')
    await w.findAll('button.xbtn')[0].trigger('click')
    dialogButton('Cancel').click()
    await nextTick()
    expect(names(w)).toEqual(before)

    await w.findAll('button.xbtn')[0].trigger('click')
    const remove = dialogButton('Remove')
    remove.click()
    remove.click()
    await nextTick()
    expect(names(w)).toEqual(after)
  })

  it('shows the purchase and issuance status as zv badges', () => {
    const w = open(Sukuk, sukukProps({ sectionStatuses: { sukuk: { is_calculated: true }, sukuk_issuance: { is_saved: true, needs_recalculation: true } } }))
    const badge = (label) => w.findAll('span').find((s) => s.text() === label)
    expect(badge('Purchase: ● Calculated').classes().sort()).toEqual(['b-green', 'badge'])
    expect(badge('Issuance: ● Stale').classes().sort()).toEqual(['b-amber', 'badge'])
  })

  it('shows the save and calculate results of each tab in the toast of the real layout', async () => {
    const w = open(Sukuk, sukukProps(), { realLayout: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const save = inertia.router.post.mock.calls[0][2]
    save.onSuccess({})
    save.onFinish()
    await nextTick()
    expect(toast().textContent.trim()).toBe('Sukuk purchase rows saved.')

    await tab(w, 'Issued').trigger('click')
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    expect(inertia.router.post.mock.calls[1][0]).toContain('/sales/sukuk/save-issuance')
    const issueSave = inertia.router.post.mock.calls[1][2]
    issueSave.onError({ rows: 'A tenor of at least 1 month is needed.' })
    issueSave.onFinish()
    await nextTick()
    expect(toast().textContent.trim()).toBe('A tenor of at least 1 month is needed.')
    expect(toast().classList.contains('bad')).toBe(true)
  })

  it('warns in the toast when the funding shares of a month do not add up to 100 %', async () => {
    const w = open(Sukuk, sukukProps(), { realLayout: true })
    const equity = w.find('[data-test="sukuk-equity-pct"] input')
    await equity.setValue(50)
    await equity.trigger('change')
    expect(toast().textContent.trim()).toBe('Funding total at month 1 = 120.0% — should equal 100%.')
  })

  it('colours the result lines with classes: a cost red on a red row, the net income green', () => {
    const w = open(Sukuk, sukukProps())
    const row = (label) => w.findAll('tr').find((tr) => tr.find('td').exists() && tr.find('td').text().startsWith(label))
    expect(row('ECL Provision').classes()).toContain('cost-row')
    expect(row('ECL Provision').find('td').classes()).toContain('neg')
    expect(row('Net Investment Income').classes()).toContain('total-row')
    expect(row('Net Investment Income').find('td').classes()).toContain('pos')
  })

  it('shows the issuance schedule in the ZAVERO drawer with row types as classes', async () => {
    const rows = [
      { date: '2026-01-01', row_type: 'issuance', opening_balance: 0, proceeds: 500000, closing_balance: 500000 },
      { date: '2026-04-01', row_type: 'payment', opening_balance: 500000, distribution_cost: 15000, closing_balance: 500000 },
      { date: '2027-01-01', row_type: 'maturity', opening_balance: 500000, principal_repaid: 500000, closing_balance: 0 },
      { date: '2026-02-01', row_type: 'accrual', opening_balance: 500000, closing_balance: 500000 },
    ]
    globalThis.fetch = vi.fn(() => Promise.resolve({ json: () => Promise.resolve({ rows }) }))
    const w = open(Sukuk, sukukProps())
    await tab(w, 'Issued').trigger('click')
    await findButton(w, /Schedule/).trigger('click')
    await flushPromises()
    expect(String(globalThis.fetch.mock.calls[0][0])).toContain('/sales/sukuk/issuance-report?tranche_id=5')
    const drawer = dialog()
    expect(drawer.textContent).toContain('Series A')
    const types = [...drawer.querySelectorAll('tbody tr')].map((tr) => tr.className)
    expect(types).toEqual(['type-issuance', 'type-payment', 'type-maturity', 'type-accrual'])
    expect(painted(drawer)).toEqual([])
  })

  // the schedule is a plain fetch: its late answer must not show on the page the user went to
  it.each([
    ['on the page that asked for it', false, 'Failed to load schedule report.'],
    ['not on the next page when the page was left first', true, ''],
  ])('shows a schedule error %s', async (_when, leave, message) => {
    let fail
    globalThis.fetch = vi.fn((url) => String(url).includes('issuance-report')
      ? new Promise((_, reject) => { fail = () => reject(new Error('offline')) })
      : Promise.resolve({ json: () => Promise.resolve({ count: 0 }) }))
    const w = open(Sukuk, sukukProps(), { realLayout: true })
    await tab(w, 'Issued').trigger('click')
    await findButton(w, /Schedule/).trigger('click')
    if (leave) {
      w.unmount()
      open(Sukuk, sukukProps(), { realLayout: true })
    }
    fail()
    await flushPromises()
    await nextTick()
    expect(toast().textContent.trim()).toBe(message)
  })
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Microfinance pages ported to the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroMicrofinancePages.test.js
//
//  Branch Status, New Branches and Portfolio Funding move to the ZAVERO shell the
//  way the Microfinance page did: white .inp/.sel/.pin fields, zv badges, the
//  layout toast, a confirm box before a row is removed, the ZAVERO drawer for the
//  Loan Report and classes (not inline colours) on its schedule rows.
//  A product select shows the start of a long Arabic product name.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import fs from 'node:fs'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import BranchStatus from '@/Pages/FinancialStudies/Sales/MicrofinanceBranchStatus.vue'
import Funding from '@/Pages/FinancialStudies/Sales/MicrofinanceFunding.vue'
import NewBranches from '@/Pages/FinancialStudies/Sales/MicrofinanceNewBranches.vue'
import Microfinance from '@/Pages/FinancialStudies/Sales/MicrofinanceProjection.vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

// realLayout: the page is opened inside the real ZaveroLayout (it renders the one toast of the app)
function open(Page, props = {}, { realLayout = false } = {}) {
  resetInertia()
  const stubs = realLayout ? { StudyBar: true } : { ZaveroLayout: Shell, StudyBar: true }
  return mount(Page, {
    props: baseProps(props),
    global: { stubs, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
}

const ARABIC = 'تمويل الأنشطة المدارة من المنزل'
const months = (v) => Array(24).fill(v)
const product = (name) => ({ product_name: name, tenor_months: 12, funded_by: 'by_odas', avg_loan_amount: 25000,
  product_mix_monthly: months(50), flat_rate_monthly: months(30), setup_fee_rate_monthly: months(1), setup_fee_duration_monthly: months(12) })
const batch = (count) => ({ count, start_date: '2026-01', operation_date: '2026-02', rou_amount: 10000, rou_duration_months: 24,
  rou_annual_increase_pct: 5, rou_discount_rate_pct: 10 })
const expense = (id, name) => ({ expense_category_id: 1, expense_item_id: id, expense_name: name, monthly_amount: 5000, vat_rate: 14, withhold_rate: 0 })
const categories = [{ id: 1, name: 'Premises', items: [{ id: 11, name: 'Rent' }, { id: 12, name: 'Utilities' }] }]
const products = [{ id: 1, name: 'A' }, { id: 2, name: 'B' }, { id: 3, name: ARABIC }]
const newBranchProps = (config = {}) => ({
  mfProducts: products, branchExpenseCategories: categories,
  savedNewBranchConfig: { branch_openings: [batch(2), batch(1)], product_mix_config: [product('A'), product('B')],
    branch_expenses: [expense(11, 'Rent'), expense(12, 'Utilities')], ...config },
  savedResults: [{ new_disbursements: 1000000, ecl_provision: 2000, bank_funding_cost: 3000, active_contracts: 4 }],
})
const fundingProps = { savedResults: [{ new_disbursements: 1000000, ecl_provision: 2000, bank_funding_cost: 3000 }],
  gaCbeRates: months(22), gaOdaRate: months(2.75), gaMarginMf: months(3), totalMonths: 36 }
const statusProps = { branches: [{ id: 1, name: 'Cairo' }, { id: 2, name: 'Giza' }], branchStatuses: { 1: { is_saved: true } } }

const dialog = () => document.body.querySelector('[role="dialog"]')
const dialogButton = (text) => [...(dialog()?.querySelectorAll('button') ?? [])].find((b) => b.textContent.trim() === text)
const toast = () => document.body.querySelector('.toast')
const painted = (root) => [...root.querySelectorAll('[style]')].map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))

describe.each([
  ['Branch Status', BranchStatus, statusProps],
  ['Portfolio Funding', Funding, fundingProps],
  ['New Branches', NewBranches, newBranchProps()],
])('Microfinance %s page in the ZAVERO design', (_name, Page, props) => {
  beforeEach(() => resetInertia())

  it('sits in the study bar as the Microfinance page', () => {
    const w = open(Page, props)
    const bar = w.findComponent({ name: 'StudyBar' })
    expect(bar.props('currentPage')).toBe('micro_finance')
    expect(bar.props('studyName')).toBe('Test Study')
  })

  it('uses only white zv controls for every field that can be typed in', () => {
    const w = open(Page, props)
    expect(w.findAll('.cell-input, .cell-select')).toHaveLength(0)
    const fields = w.findAll('input, select, textarea')
    expect(fields.length).toBeGreaterThan(0)
    const notZv = fields.filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classes().includes(c)))
    expect(notZv.map((f) => f.html().slice(0, 80))).toEqual([])
  })

  it('paints nothing with an inline colour', () => {
    const w = open(Page, props)
    expect(painted(w.element)).toEqual([])
  })
})

describe('Microfinance Branch Status page', () => {
  beforeEach(() => resetInertia())

  it('shows each branch planning status as a zv badge', () => {
    const branchStatuses = { 1: { is_calculated: true, needs_recalculation: false }, 2: { is_calculated: true, needs_recalculation: true },
      3: { is_saved: true } }
    const branches = [1, 2, 3, 4].map((id) => ({ id, name: `B${id}` }))
    const w = open(BranchStatus, { branches, branchStatuses })
    const badge = (label) => w.findAll('span').find((s) => s.text() === label)
    expect(badge('✓ Calculated').classes().sort()).toEqual(['b-green', 'badge'])
    expect(badge('⚠ Stale').classes().sort()).toEqual(['b-amber', 'badge'])
    expect(badge('● Saved').classes()).toEqual(['badge'])
    expect(badge('Not Yet').classes().sort()).toEqual(['b-red', 'badge'])
  })

  it('links each branch to its planning page', () => {
    const w = open(BranchStatus, statusProps)
    const link = w.findAll('a').find((a) => a.text() === 'Start Planning')
    expect(link.attributes('href')).toBe('/companies/7/financial-studies/9/sales/microfinance/branches/1')
  })
})

describe('Microfinance Portfolio Funding page', () => {
  beforeEach(() => {
    resetInertia()
    useZvToast().clearToast()
  })

  it.each([
    [{ is_calculated: true, needs_recalculation: false }, '● Calculated', ['badge', 'b-green']],
    [{ is_calculated: true, needs_recalculation: true }, '● Stale – Recalculate', ['badge', 'b-amber']],
    [{ is_saved: true }, '● Saved', ['badge']],
    [null, 'Not Started', ['b-na', 'badge']],
  ])('shows status %o as a zv badge', (status, label, classes) => {
    const w = open(Funding, { ...fundingProps, sectionStatuses: status ? { micro_finance: status } : {} })
    expect(w.findAll('span').find((s) => s.text() === label).classes().sort()).toEqual([...classes].sort())
  })

  it('shows the save and calculate results in the toast of the real layout', async () => {
    const w = open(Funding, fundingProps, { realLayout: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const save = inertia.router.post.mock.calls[0][2]
    save.onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Funding structure saved.')
    save.onError({})
    save.onFinish()   // as Inertia: the visit ends after its answer
    await nextTick()
    expect(toast().textContent.trim()).toBe('Save failed.')
    expect(toast().classList.contains('bad')).toBe(true)

    await findButton(w, /Calculate/).trigger('click')
    inertia.router.post.mock.calls[1][2].onError({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Calculation failed.')
  })

  it('still shows the Calculate result when Inertia remounts the page before onSuccess (preserveState: false)', async () => {
    const w = open(Funding, fundingProps, { realLayout: true })
    await findButton(w, /Calculate/).trigger('click')
    const { onSuccess } = inertia.router.post.mock.calls[0][2]
    w.unmount()
    open(Funding, fundingProps, { realLayout: true })
    onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Calculation complete.')
  })

  it('saves the ODA share as 100 − the equity share typed', async () => {
    const w = open(Funding, fundingProps)
    await w.findAll('[data-test="oda-equity-pct"] input')[0].setValue(35)
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const sent = inertia.router.post.mock.calls[0][1].funding
    expect(sent.oda_equity_pct[0]).toBe(35)
    expect(sent.oda_oda_pct[0]).toBe(65)
    expect(sent.oda_rate[0]).toBeCloseTo(24.75)
  })

  it('shows the cost lines of the results in the negative colour', () => {
    const w = open(Funding, fundingProps)
    const label = (text) => w.findAll('td').find((td) => td.text() === text)
    expect(label('Bank Funding Cost').classes()).toContain('neg')
    expect(label('ECL Provision').classes()).toContain('ink-amber')
  })
})

describe('Microfinance New Branches page', () => {
  beforeEach(() => {
    resetInertia()
    useZvToast().clearToast()
  })

  const productNames = (w) => w.findAll('select.product-select').map((s) => s.element.value)
  const batchCounts = (w) => w.findAll('[data-test="batch-count"]').map((i) => i.element.value)
  const expenseAmounts = (w) => w.findAll('[data-test="expense-amount"]').map((i) => i.element.value)

  it.each([
    ['a product row', (w) => w.findAll('button[aria-label="Remove product"]')[0], productNames, ['A', 'B'], ['B']],
    ['a branch opening', (w) => w.findAll('button[aria-label="Remove branch opening"]')[0], batchCounts, ['2', '1'], ['1']],
    ['an expense', (w) => w.findAll('button[aria-label="Remove expense"]')[0], expenseAmounts, ['5000', '5000'], ['5000']],
  ])('asks before removing %s and removes only after Remove', async (_what, xbtn, values, before, after) => {
    const w = open(NewBranches, newBranchProps())
    expect(values(w)).toEqual(before)

    await xbtn(w).trigger('click')
    expect(dialog()).not.toBeNull()
    dialogButton('Cancel').click()
    await nextTick()
    expect(values(w)).toEqual(before)

    await xbtn(w).trigger('click')
    const remove = dialogButton('Remove')
    remove.click()
    remove.click()   // pressed twice before the box closes: one row only
    await nextTick()
    expect(dialog()).toBeNull()
    expect(values(w)).toEqual(after)
  })

  it('shows the save and calculate results in the toast of the real layout', async () => {
    const w = open(NewBranches, newBranchProps(), { realLayout: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const save = inertia.router.post.mock.calls[0][2]
    save.onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('New branches data saved.')
    save.onError({})
    save.onFinish()   // as Inertia: the visit ends after its answer
    await nextTick()
    expect(toast().textContent.trim()).toBe('Save failed — please try again.')

    await findButton(w, /Calculate/).trigger('click')
    inertia.router.post.mock.calls[1][2].onError({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Calculation failed — please try again.')
  })

  it('still shows the Calculate result when Inertia remounts the page before onSuccess (preserveState: false)', async () => {
    const w = open(NewBranches, newBranchProps(), { realLayout: true })
    await findButton(w, /Calculate/).trigger('click')
    const { onSuccess } = inertia.router.post.mock.calls[0][2]
    w.unmount()
    open(NewBranches, newBranchProps(), { realLayout: true })
    onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('New branches calculation complete.')
  })

  // Save and Calculate are Inertia visits: a new visit cancels the one in flight
  it('locks Calculate while Save runs, and Save while Calculate runs', async () => {
    const w = open(NewBranches, newBranchProps())
    const locked = (re) => findButton(w, re).attributes('disabled') !== undefined
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    expect(locked(/Calculat/)).toBe(true)
    inertia.router.post.mock.calls[0][2].onFinish()
    await nextTick()
    expect(locked(/Calculat/)).toBe(false)

    await findButton(w, /Calculat/).trigger('click')
    expect(locked(/^\s*(Save|Saving…)\s*$/)).toBe(true)
    inertia.router.post.mock.calls[1][2].onFinish()
    await nextTick()
    expect(locked(/^\s*Save\s*$/)).toBe(false)
  })

  it('edits the payment policy of an expense in the ZAVERO dialog', async () => {
    const w = open(NewBranches, newBranchProps())
    await findButton(w, /^\s*Cash\s*$/).trigger('click')
    expect(dialog().textContent).toContain('Payment Policy')
    ;[...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Custom').click()
    await nextTick()
    const apply = dialogButton('Apply Policy')
    const pcts = [...dialog().querySelectorAll('input')].filter((_, i) => i % 2 === 0)
    pcts[0].value = '60'; pcts[0].dispatchEvent(new Event('input'))
    await nextTick()
    expect(apply.disabled).toBe(true)      // 60 % + 0 + 0 is not 100 %
    pcts[1].value = '40'; pcts[1].dispatchEvent(new Event('input'))
    await nextTick()
    expect(apply.disabled).toBe(false)
    apply.click()
    await nextTick()
    expect(dialog()).toBeNull()
    expect(findButton(w, /^\s*Custom\s*$/)).toBeDefined()
  })
})

// A long Arabic product name starts on the right: in a left-to-right select its start was cut off
// (Microfinance: "تمويل الأنشطة المدارة من المنزل" showed without "تمويل")
describe.each([
  ['Microfinance', Microfinance, (name) => ({ mfProducts: products, savedRows: [{ ...product(name), product_mix_monthly: [100], flat_rate_monthly: [30] }] })],
  ['New Branches', NewBranches, (name) => newBranchProps({ product_mix_config: [product(name)] })],
])('%s product select', (_name, Page, props) => {
  beforeEach(() => resetInertia())

  it('runs right to left for an Arabic product, so the start of its name shows, and gives the full name on hover', () => {
    const w = open(Page, props(ARABIC))
    const select = w.find('select.product-select')
    expect(select.attributes('dir')).toBe('rtl')
    expect(select.attributes('title')).toBe(ARABIC)
  })

  it('stays left to right for an English product', () => {
    const w = open(Page, props('A'))
    expect(w.find('select.product-select').attributes('dir')).toBe('ltr')
  })
})

// The select arrow is a background image at a physical side: a select given its own direction keeps it at its end
// (checked in Chrome on the built CSS: the arrow covered the start of the name on both pages)
describe('the arrow of a select written in its own direction', () => {
  const css = (file) => fs.readFileSync(`resources/css/zavero/${file}`, 'utf8')

  it('moves to the left for an Arabic name on an English page', () => {
    expect(css('controls.css')).toMatch(/select\.sel\[dir="rtl"\]\{background-position:left 8px center\}/)
  })

  it('stays on the right for an English name on an Arabic page', () => {
    expect(css('rtl.css')).toMatch(/&\[dir="rtl"\] select\.sel\[dir="ltr"\]:not\(\.twsel\)\{background-position:right 8px center\}/)
  })
})

// LoanEngine sends row_type 'disbursement' / 'grace' / 'payment', and is_adjusted / is_early_bundle flags
describe.each([
  ['Portfolio Funding', Funding, fundingProps, 'microfinance/funding/report', null],
  ['New Branches', NewBranches, newBranchProps(), 'microfinance/new-branches/report', 'is-early'],
])('Microfinance %s Loan Report in the ZAVERO design', (_name, Page, props, address, early) => {
  beforeEach(() => resetInertia())

  const client = [
    { period: 0, row_type: 'disbursement', closing_balance: 900 },
    { period: 1, row_type: 'grace', closing_balance: 900 },
    { period: 2, row_type: 'payment', is_adjusted: true, closing_balance: 600 },
    { period: 3, row_type: 'payment', closing_balance: 300 },
    { period: 4, row_type: 'payment', is_early_bundle: !!early, period_label: 'E1', closing_balance: 0 },
  ]
  const funding = client.slice(0, 4).map((r) => ({ ...r, is_early_bundle: false }))
  const loan = { product_name: 'A', disb_month_label: 'Jan 2026', tenor_months: 4, grace_months: 1, num_loans: 10, early_count: early ? 1 : 0,
    client_principal: 900, flat_rate_pct: 30, client_rate_pct: 50, client_summary: {}, funded_by: 'by_odas', debt_pct: 80,
    funding_principal: 720, funding_rate_pct: 25, funding_summary: {}, client_schedule: client, funding_schedule: funding }

  async function openReport() {
    globalThis.fetch = vi.fn((url) => {
      expect(String(url)).toContain(address)
      return Promise.resolve({ ok: true, headers: { get: () => 'application/json' }, json: () => Promise.resolve({ loans: [loan] }) })
    })
    const w = open(Page, props)
    await findButton(w, /Loan Report/).trigger('click')
    await flushPromises()
    const drawer = dialog()
    ;[...drawer.querySelectorAll('tbody tr')].find((tr) => tr.textContent.includes('Jan 2026')).click()
    await nextTick()
    return drawer
  }

  it('marks the schedule rows and cells with classes in a frame that scrolls', async () => {
    const drawer = await openReport()
    expect(drawer.querySelector('.report-table-wrap').classList.contains('tw')).toBe(true)
    expect(drawer.querySelector('.report-table-wrap').classList.contains('nomax')).toBe(false)
    const rows = [...drawer.querySelectorAll('.schedule-table tbody tr')]
    expect(rows.map((tr) => tr.className)).toEqual([
      'loan-sched-row is-disbursement',
      'loan-sched-row is-grace',
      early ? 'loan-sched-row' : 'loan-sched-row is-adjusted',   // New Branches never marked an adjusted period
      'loan-sched-row alternate',
      early ? 'loan-sched-row is-early' : 'loan-sched-row',
    ])
    // each row: the client cells, the gap, then the funding cells (or one filler); the first cell of each side is the period
    const cells = (tr) => [...tr.querySelectorAll('td')]
    const gap = (tr) => cells(tr).findIndex((td) => td.classList.contains('schedule-gap'))
    expect(cells(rows[0])[0].classList.contains('is-disbursement')).toBe(true)
    expect(cells(rows[0])[gap(rows[0]) + 1].classList.contains('is-disbursement')).toBe(true)
    expect(cells(rows[1])[0].classList.contains('is-grace')).toBe(true)
    expect(cells(rows[4])[gap(rows[4]) - 1].classList.contains('paid')).toBe(true)
    const filler = cells(rows[4])[gap(rows[4]) + 1]
    expect(filler.classList.contains('loan-sched-empty')).toBe(true)
    expect(painted(drawer)).toEqual([])
    const clashing = [...drawer.querySelectorAll('*')].filter((el) => ['schedule-row', 'schedule-cell', 'empty'].some((c) => el.classList.contains(c)))
    expect(clashing).toEqual([])
  })
})

describe('the decreasing-rate bubble of Microfinance', () => {
  const hover = async () => {
    const w = open(Microfinance, { totalMonths: 36, mfProducts: [], savedRows: [{ product_name: 'A', tenor_months: 12, flat_rate_monthly: Array(36).fill(31), product_mix_monthly: Array(36).fill(1), avg_amount_monthly: Array(36).fill(1) }] })
    return w.findAll('button').find((b) => b.text() === 'ℹ')
  }
  it.each([[true, 0], [false, 1]])('pointer left before the answer: %s, bubbles: %i', async (left, bubbles) => {
    let answer
    globalThis.fetch = vi.fn((url) => (String(url).includes('flat-to-decreasing') ? new Promise((r) => { answer = r }) : new Promise(() => {})))
    const info = await hover()
    await info.trigger('mouseenter')
    if (left) await info.trigger('mouseleave')
    answer({ json: () => Promise.resolve({ decreasing_annual_pct: 49.9 }) })
    await flushPromises()
    expect([...document.body.querySelectorAll('.rate-tip')].filter((e) => e.textContent.includes('49.90'))).toHaveLength(bubbles)
  })
})

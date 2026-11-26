// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Loan Report drawer in the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroLoanReport.test.js
//
//  The Leasing and Ijara pages show the same Loan Report drawer. Its schedule
//  rows and cells must not reuse a class name that a global ZAVERO rule styles
//  (.schedule-row is a grid, .schedule-cell is a card cell, .empty is a dashed
//  empty-state card), or the schedule table breaks apart. The report table
//  scrolls inside its own frame so its header stays in view, and the legend
//  draws grace and disbursement as dots, apart from the client and bank squares.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, vi, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import Ijara from '@/Pages/FinancialStudies/Sales/IjaraProjection.vue'
import Leasing from '@/Pages/FinancialStudies/Sales/LeasingProjection.vue'
import Microfinance from '@/Pages/FinancialStudies/Sales/MicrofinanceProjection.vue'
import ConsumerFinance from '@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'
import ReverseFactoring from '@/Pages/FinancialStudies/Sales/ReverseFactoringProjection.vue'
import MicrofinanceFunding from '@/Pages/FinancialStudies/Sales/MicrofinanceFunding.vue'
import MicrofinanceNewBranches from '@/Pages/FinancialStudies/Sales/MicrofinanceNewBranches.vue'

const Shell = defineComponent({
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

const row = { property_type: 'Residential', investing_category: 'Real Estate', loan_nature: 'fixed_at_end', loan_type: 'normal',
  installment_interval: 'monthly', tenor_months: 12, grace_months: 0, spread_rate: 2, portfolio_by_year: [1000000] }

const schedule = (n) => Array.from({ length: n }, (_, i) => ({ period: i, row_type: i === 0 ? 'disbursement' : 'payment' }))
const loan = (month, clientRows, bankRows) => ({ property_type: 'Residential', investing_category: 'Real Estate', disb_month_label: month,
  tenor_months: 3, grace_months: 0, client_principal: 1000, client_rate_pct: 10, client_cbe_pct: 8, client_spread_pct: 2,
  client_summary: {}, bank_principal: 800, bank_rate_pct: 9, bank_margin_pct: 1, bank_loans_pct: 80, bank_summary: {},
  client_schedule: schedule(clientRows), bank_schedule: schedule(bankRows) })
// January: the bank side has one row less (one bank filler); February: the client side has one row less (one client filler)
const LOANS = [loan('Jan 2026', 4, 3), loan('Feb 2026', 3, 4)]

async function openReport(Page, loans = LOANS, months = ['Jan 2026', 'Feb 2026']) {
  resetInertia()
  globalThis.fetch = vi.fn(() => Promise.resolve({ ok: true, headers: { get: () => 'application/json' },
    json: () => Promise.resolve({ loans }) }))
  const w = mount(Page, {
    props: baseProps({ savedRows: [row], savedResults: [{ new_disbursements: 1000 }] }),
    global: { stubs: { ZaveroLayout: Shell, StudyBar: true }, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
  await findButton(w, /Loan Report/).trigger('click')
  await flushPromises()
  const drawer = document.body.querySelector('[role="dialog"]')
  for (const month of months) {
    ;[...drawer.querySelectorAll('tbody tr')].find((tr) => tr.textContent.includes(month)).click()
    await nextTick()
  }
  return drawer
}

describe.each([['Ijara', Ijara], ['Leasing', Leasing]])('%s Loan Report in the ZAVERO design', (_name, Page) => {
  it('uses no schedule class name that a global ZAVERO rule also styles', async () => {
    const drawer = await openReport(Page)
    const GLOBAL_NAMES = ['schedule-row', 'schedule-cell', 'empty']
    const clashing = [...drawer.querySelectorAll('*')].filter((el) => GLOBAL_NAMES.some((c) => el.classList.contains(c)))
    expect(clashing.map((el) => `${el.tagName} ${el.className}`)).toEqual([])

    expect(drawer.querySelectorAll('.schedule-table tbody tr.loan-sched-row')).toHaveLength(8)
    expect(drawer.querySelectorAll('td.loan-sched-cell.bank.loan-sched-empty')).toHaveLength(1)
    expect(drawer.querySelectorAll('td.loan-sched-cell.client.loan-sched-empty')).toHaveLength(1)
  })

  it('marks the schedule rows the way LoanEngine really sends them (row_type, is_grace, is_adjusted)', async () => {
    const client = [
      { period: 0, row_type: 'disbursement' },
      { period: 1, row_type: 'payment', is_grace: true },
      { period: 2, row_type: 'payment', is_adjusted: true },
      { period: 3, row_type: 'payment' },
      { period: 4, row_type: 'accrual', is_grace: true },   // only the client side is in its grace period
    ]
    const bank = [
      { period: 0, row_type: 'disbursement' },
      { period: 1, row_type: 'payment', is_grace: true },
      { period: 2, row_type: 'payment' },
      { period: 3, row_type: 'payment', is_grace: true },   // only the bank side is in its grace period
      { period: 4, row_type: 'payment' },
    ]
    const drawer = await openReport(Page, [{ ...loan('Mar 2026', 0, 0), client_schedule: client, bank_schedule: bank }], ['Mar 2026'])

    const rows = [...drawer.querySelectorAll('.schedule-table tbody tr')]
    expect(rows.map((tr) => tr.className)).toEqual([
      'loan-sched-row is-disbursement',
      'loan-sched-row is-grace',
      'loan-sched-row is-adjusted',
      'loan-sched-row is-grace',
      'loan-sched-row is-grace',
    ])
    // the first cell of each side is the period: client cell 0, bank cell 8 (after 7 client cells and the gap)
    const state = (tr, side) => {
      const td = tr.querySelectorAll('td')[side === 'client' ? 0 : 8]
      return ['is-disbursement', 'is-grace'].filter((c) => td.classList.contains(c))
    }
    expect(rows.map((tr) => [state(tr, 'client'), state(tr, 'bank')])).toEqual([
      [['is-disbursement'], ['is-disbursement']],
      [['is-grace'], ['is-grace']],
      [[], []],
      [[], ['is-grace']],
      [['is-grace'], []],
    ])
  })

  it('lets the report table scroll inside its own frame, so its sticky header stays in view', async () => {
    const drawer = await openReport(Page)
    const frame = drawer.querySelector('.report-table-wrap')
    expect(frame.classList.contains('tw')).toBe(true)
    expect(frame.classList.contains('nomax')).toBe(false)
  })

  it('draws grace and disbursement as dots, apart from the client and bank squares', async () => {
    const drawer = await openReport(Page)
    const swatch = (label) => [...drawer.querySelectorAll('.report-legend span')].find((s) => s.textContent.includes(label)).querySelector('.sw')
    expect(swatch('Grace period').className).toBe('sw report-dot report-grace')
    expect(swatch('Disbursement').className).toBe('sw report-dot report-disb')
    expect(swatch('Bank Loan').className).toBe('sw report-bank')
    expect(swatch('Client Loan').className).toBe('sw report-client')
  })
})

describe('Microfinance Loan Report legend and frame', () => {
  async function openMicroReport() {
    resetInertia()
    globalThis.fetch = vi.fn(() => Promise.resolve({ ok: true, headers: { get: () => 'application/json' },
      json: () => Promise.resolve({ loans: LOANS }) }))
    mount(Microfinance, {
      props: baseProps({ savedResults: [{ new_disbursements: 1000 }] }),
      global: { stubs: { ZaveroLayout: Shell, StudyBar: true }, config: { warnHandler: () => {} } },
      attachTo: document.body,
    })
    const w = document.body
    const button = [...w.querySelectorAll('button')].find((b) => /Loan Report/.test(b.textContent))
    button.click()
    await flushPromises()
    return document.body.querySelector('[role="dialog"]')
  }

  it('draws grace and disbursement rows as dots, apart from the ODA / bank square', async () => {
    const drawer = await openMicroReport()
    const swatch = (label) => [...drawer.querySelectorAll('.report-legend span')].find((s) => s.textContent.includes(label)).querySelector('.sw')
    expect(swatch('Grace period').className).toBe('sw report-dot report-grace')
    expect(swatch('Disbursement row').className).toBe('sw report-dot report-disb')
    expect(swatch('ODA / Bank MTL').className).toBe('sw k3')
  })

  it('lets the report table scroll inside its own frame, so its sticky header stays in view', async () => {
    const drawer = await openMicroReport()
    const frame = drawer.querySelector('.tw.report-table')
    expect(frame).not.toBeNull()
    expect(frame.classList.contains('nomax')).toBe(false)
  })
})

// The Loan Report is a plain fetch (not an Inertia visit), so leaving the page does not cancel it.
// Its late answer must not show a message on the page the user went to.
describe.each([
  ['Ijara', Ijara, { savedRows: [row], savedResults: [{ new_disbursements: 1000 }] }],
  ['Leasing', Leasing, { savedRows: [row], savedResults: [{ new_disbursements: 1000 }] }],
  ['Microfinance', Microfinance, { savedResults: [{ new_disbursements: 1000 }] }],
  ['Consumer Finance', ConsumerFinance, { savedRows: [{ product_id: 1, product_name: 'A', tenor_months: 24, funded_by: 'by_bank',
    flat_rate_monthly: [30], portfolio_by_year: [1000000] }], savedResults: [{ date: '2026-01-01', new_disbursements: 1000 }] }],
  ['Reverse Factoring', ReverseFactoring, { savedRows: [{ client_name: 'A', tenor_months: 12, spread_rate: 2,
    payment_structure: 'm_interest_m_installment', portfolio_by_year: [1000000] }], savedResults: [{ new_disbursements: 1000 }] }],
  ['Microfinance Portfolio Funding', MicrofinanceFunding, { savedResults: [{ new_disbursements: 1000 }] }],
  ['Microfinance New Branches', MicrofinanceNewBranches, {}],   // a product row is always there, and so is the button
])('%s Loan Report answer that comes after the page was left', (_name, Page, props) => {
  afterEach(() => useZvToast().clearToast())
  const toast = () => document.body.querySelector('.toast').textContent.trim()

  async function askThenAnswer({ leave, failing = false }) {
    resetInertia()
    let answer
    globalThis.fetch = vi.fn((url) => String(url).includes('/report')
      ? new Promise((resolve) => { answer = () => resolve(failing
          ? { ok: false, status: 500, text: () => Promise.resolve('boom') }
          : { ok: true, headers: { get: () => 'application/json' }, json: () => Promise.resolve({ loans: [] }) }) })
      : Promise.resolve({ json: () => Promise.resolve({ count: 0 }) }))
    const open = () => mount(Page, { props: baseProps(props), global: { stubs: { StudyBar: true } }, attachTo: document.body })
    const w = open()
    ;[...document.body.querySelectorAll('button')].find((b) => /Loan Report/.test(b.textContent)).click()
    if (leave) {
      w.unmount()
      open()
    }
    answer()
    await flushPromises()
    await nextTick()
  }

  it('shows the no-loans message on the page that asked for the report', async () => {
    await askThenAnswer({ leave: false })
    expect(toast()).toMatch(/^No disbursement/)
  })

  it('shows nothing on the next page when the page was left first', async () => {
    await askThenAnswer({ leave: true })
    expect(toast()).toBe('')
  })

  it('shows the server error on the page that asked for the report', async () => {
    await askThenAnswer({ leave: false, failing: true })
    expect(toast()).toMatch(/^Loan Report error: Server error 500/)   // Microfinance leaves out the server text
  })

  it('shows no server error on the next page when the page was left first', async () => {
    await askThenAnswer({ leave: true, failing: true })
    expect(toast()).toBe('')
  })
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Sales pages ported to the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroSalesPages.test.js
//
//  Each Sales page moves to the ZAVERO shell the way Leasing and Ijara did:
//  the study bar, white .inp/.sel/.pin fields, a confirm box before a row is
//  removed, messages in the layout toast, zv badges and no inline colours.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import PortfolioMortgage from '@/Pages/FinancialStudies/Sales/PortfolioMortgageProjection.vue'
import ConsumerFinance from '@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

const PAGES = [
  {
    name: 'Portfolio Mortgage',
    Page: PortfolioMortgage,
    currentPage: 'portfolio_mortgage',
    row: (name) => ({ portfolio_name: name, total_face_value: 1200000, tenor_months: 12, spread_rate: 2, purchase_month: 0 }),
    names: (w) => w.findAll('input[placeholder="e.g. Residential Portfolio A"]').map((i) => i.element.value),
    results: [{ month: '2026-01-01', new_face_value: 1200000, bank_interest_expense: 5000, deferred_revenue: 300, active_contracts: 12 }],
    saved: 'Portfolio Mortgage rows saved successfully.',
    calculated: 'Portfolio Mortgage projection calculated successfully.',
  },
  {
    name: 'Consumer Finance',
    Page: ConsumerFinance,
    currentPage: 'consumer_finance',
    extra: { cfProducts: [{ id: 1, name: 'A' }, { id: 2, name: 'B' }, { id: 3, name: 'C' }] },
    row: (name) => ({ product_id: { A: 1, B: 2 }[name] ?? 3, product_name: name, tenor_months: 24, funded_by: 'by_bank',
      flat_rate_monthly: [30], portfolio_by_year: [1000000] }),
    names: (w) => w.findAll('[data-test="cf-product-name"]').map((n) => n.text()),
    results: [{ date: '2026-01-01', new_disbursements: 1000000, bank_funding_cost: 2000, active_contracts: 3 }],
    saved: 'Consumer Finance data saved successfully.',
    calculated: 'Consumer Finance projection calculated successfully.',
  },
]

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

const dialog = () => document.body.querySelector('[role="dialog"]')
const dialogButton = (text) => [...(dialog()?.querySelectorAll('button') ?? [])].find((b) => b.textContent.trim() === text)
const toast = () => document.body.querySelector('.toast')

describe.each(PAGES.map((p) => [p.name, p]))('%s page in the ZAVERO design', (_name, page) => {
  beforeEach(() => {
    resetInertia()
    useZvToast().clearToast()
  })

  it('sits in the study bar as its own page', () => {
    const w = open(page.Page, { ...page.extra })
    const bar = w.findComponent({ name: 'StudyBar' })
    expect(bar.exists()).toBe(true)
    expect(bar.props('currentPage')).toBe(page.currentPage)
    expect(bar.props('studyName')).toBe('Test Study')
  })

  it('uses only white zv controls for every field that can be typed in', () => {
    const w = open(page.Page, { ...page.extra, savedRows: [page.row('A')] })
    expect(w.findAll('input.in')).toHaveLength(0)
    expect(w.findAll('.cell-input, .cell-select')).toHaveLength(0)

    const fields = w.findAll('input, select, textarea')
    expect(fields.length).toBeGreaterThan(0)
    const notZv = fields.filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classes().includes(c)))
    expect(notZv.map((f) => f.html().slice(0, 80))).toEqual([])
  })

  it('paints nothing with an inline colour', async () => {
    const w = open(page.Page, { ...page.extra, savedRows: [page.row('A')], savedResults: page.results })
    await nextTick()
    const painted = w.findAll('[style]').map((el) => el.attributes('style')).filter((s) => /color|background|border/.test(s))
    expect(painted).toEqual([])
  })

  it('asks before removing a row and removes only after Remove', async () => {
    const w = open(page.Page, { ...page.extra, savedRows: [page.row('A'), page.row('B')] })
    expect(page.names(w)).toEqual(['A', 'B'])

    await w.findAll('button.xbtn')[0].trigger('click')
    expect(dialog()).not.toBeNull()
    expect(page.names(w)).toEqual(['A', 'B'])

    dialogButton('Cancel').click()
    await nextTick()
    expect(dialog()).toBeNull()
    expect(page.names(w)).toEqual(['A', 'B'])

    await w.findAll('button.xbtn')[0].trigger('click')
    dialogButton('Remove').click()
    await nextTick()
    expect(dialog()).toBeNull()
    expect(page.names(w)).toEqual(['B'])
  })

  it('removes only one row when Remove is pressed twice before the box closes', async () => {
    const w = open(page.Page, { ...page.extra, savedRows: [page.row('A'), page.row('B')] })
    await w.findAll('button.xbtn')[0].trigger('click')
    const remove = dialogButton('Remove')
    remove.click()
    remove.click()
    await nextTick()
    expect(page.names(w)).toEqual(['B'])
  })

  it('shows the save and calculate results in the toast of the real layout', async () => {
    const w = open(page.Page, { ...page.extra, savedRows: [page.row('A')] }, { realLayout: true })
    expect(toast()).not.toBeNull()

    await findButton(w, /^\s*Save\s*$/).trigger('click')
    const saveOptions = inertia.router.post.mock.calls[0][2]
    saveOptions.onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe(page.saved)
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
    const w = open(page.Page, { ...page.extra, savedRows: [page.row('A')] }, { realLayout: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    inertia.router.post.mock.calls[0][2].onError({})
    await nextTick()
    expect(toast().textContent.trim()).toBe('Save failed. Please try again.')

    w.unmount()
    open(page.Page, { ...page.extra }, { realLayout: true })
    await nextTick()
    expect(toast().textContent.trim()).toBe('')
  })

  it('still shows the Calculate result when Inertia remounts the page before onSuccess (preserveState: false)', async () => {
    const w = open(page.Page, { ...page.extra, savedRows: [page.row('A')] }, { realLayout: true })
    await findButton(w, /Calculate/).trigger('click')
    const { onSuccess } = inertia.router.post.mock.calls[0][2]

    // Inertia 2 swaps the page component (old one unmounted, new one mounted) and only then calls onSuccess
    w.unmount()
    open(page.Page, { ...page.extra, savedRows: [page.row('A')] }, { realLayout: true })
    onSuccess({})
    await nextTick()
    expect(toast().textContent.trim()).toBe(page.calculated)
  })

  it.each([
    [{ is_calculated: true, needs_recalculation: false }, '● Calculated', ['badge', 'b-green']],
    [{ is_calculated: true, needs_recalculation: true }, '● Stale – Recalculate', ['badge', 'b-amber']],
    [{ is_saved: true }, '● Saved', ['badge']],
    [null, 'Not Started', ['badge']],
  ])('shows status %o as a zv badge', (status, label, classes) => {
    const w = open(page.Page, { ...page.extra, sectionStatuses: status ? { [page.currentPage]: status } : {} })
    const badge = w.findAll('span').find((s) => s.text() === label)
    expect(badge.classes().sort()).toEqual([...classes].sort())
  })
})

describe('Portfolio Mortgage results', () => {
  beforeEach(() => resetInertia())

  // the bank interest is a cost: a month with interest shows in the negative colour, a month without it does not
  it('marks a month with bank interest in the negative colour and a month without it plainly', () => {
    const results = [
      { month: '2026-01-01', bank_interest_expense: 5000 },
      { month: '2026-02-01', bank_interest_expense: 0 },
    ]
    const w = open(PortfolioMortgage, { savedRows: [PAGES[0].row('A')], savedResults: results })
    const row = w.findAll('tr').find((tr) => tr.find('td').exists() && tr.find('td').text().includes('Bank Interest Expense'))
    const [jan, feb] = row.findAll('td').slice(1, 3)
    expect(jan.text()).toBe('5,000')
    expect(jan.find('.neg').exists()).toBe(true)
    expect(feb.find('.neg').exists()).toBe(false)
  })
})

describe('Consumer Finance flat rate', () => {
  beforeEach(() => resetInertia())
  const cf = PAGES[1]

  // 30 % flat over 24 months is 49.92 % a year on a decreasing balance
  it('shows the decreasing rate of a flat rate while its ℹ is hovered', async () => {
    const w = open(ConsumerFinance, { ...cf.extra, savedRows: [cf.row('A')] })
    const info = w.find('button.rate-info')
    await info.trigger('mouseenter')
    expect(document.body.querySelector('.tip').textContent.trim()).toBe('≈ 49.92% p.a. decreasing')

    await info.trigger('mouseleave')
    expect(document.body.querySelector('.tip')).toBeNull()
  })
})

describe('Consumer Finance Loan Report in the ZAVERO design', () => {
  const cf = PAGES[1]
  // the shape the server sends: one schedule per side, the first row the disbursement
  const side = (closing) => [
    { period: 0, date: '2026-01', row_type: 'disbursement', closing_balance: 1000 },
    { period: 1, date: '2026-02', row_type: 'payment', closing_balance: 500 },
    { period: 2, date: '2026-03', row_type: 'payment', closing_balance: closing },
  ]
  const loan = { product_name: 'A', disb_month_label: 'Jan 2026', tenor_months: 2, flat_rate_pct: 30, dec_rate_pct: 49.92,
    client_principal: 1000, client_summary: {}, bank_pct: 80, bank_principal: 800, bank_summary: {}, oda_pct: 0,
    oda_principal: 0, oda_summary: {}, client_schedule: side(0), bank_schedule: side(0), oda_schedule: side(300) }

  async function openReport() {
    globalThis.fetch = vi.fn(() => Promise.resolve({ ok: true, headers: { get: () => 'application/json' },
      json: () => Promise.resolve({ loans: [loan] }) }))
    const w = open(ConsumerFinance, { ...cf.extra, savedRows: [cf.row('A')], savedResults: cf.results })
    await findButton(w, /Loan Report/).trigger('click')
    await flushPromises()
    const drawer = document.body.querySelector('[role="dialog"]')
    ;[...drawer.querySelectorAll('tbody tr')].find((tr) => tr.textContent.includes('Jan 2026')).click()
    await nextTick()
    return drawer
  }

  it('opens in the ZAVERO drawer with a frame that scrolls and no class a global ZAVERO rule styles', async () => {
    const drawer = await openReport()
    const frame = drawer.querySelector('.report-table-wrap')
    expect(frame.classList.contains('tw')).toBe(true)
    expect(frame.classList.contains('nomax')).toBe(false)
    const clashing = [...drawer.querySelectorAll('*')].filter((el) => ['schedule-row', 'schedule-cell', 'empty'].some((c) => el.classList.contains(c)))
    expect(clashing).toEqual([])
  })

  it('marks the schedule rows and the balances with classes, not inline colours', async () => {
    const drawer = await openReport()
    const rows = [...drawer.querySelectorAll('.schedule-table tbody tr')]
    expect(rows.map((tr) => tr.className)).toEqual(['loan-sched-row is-disbursement', 'loan-sched-row alternate', 'loan-sched-row'])
    expect([...drawer.querySelectorAll('[style]')].map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))).toEqual([])

    // the last row: the client loan is paid off (green), the ODA still owes 300 (amber)
    const last = rows[2].querySelectorAll('td')
    expect(last[7].classList.contains('paid')).toBe(true)
    expect(last[13].classList.contains('owed')).toBe(true)
    expect(rows[1].querySelectorAll('td')[7].classList.contains('owed')).toBe(true)
  })
})

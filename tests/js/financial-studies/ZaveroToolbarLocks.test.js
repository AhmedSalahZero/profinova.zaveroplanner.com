// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: one toolbar action at a time
//  Location: tests/js/financial-studies/ZaveroToolbarLocks.test.js
//
//  On the Sales pages ported to ZAVERO, Save, Calculate and Save & Next are Inertia
//  visits. A second visit cancels the one still in flight, so while one of them
//  runs the other buttons stay locked; after Save & Next they stay locked until
//  the next page has loaded.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect } from 'vitest'
import { nextTick } from 'vue'
import { inertia } from '../helpers/inertia.js'
import { mountPage, findButton, STREAM_ORDER } from '../helpers/pages.js'
import Ijara from '@/Pages/FinancialStudies/Sales/IjaraProjection.vue'
import Leasing from '@/Pages/FinancialStudies/Sales/LeasingProjection.vue'
import PortfolioMortgage from '@/Pages/FinancialStudies/Sales/PortfolioMortgageProjection.vue'
import ConsumerFinance from '@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'
import DirectFactoring from '@/Pages/FinancialStudies/Sales/DirectFactoringProjection.vue'
import ReverseFactoring from '@/Pages/FinancialStudies/Sales/ReverseFactoringProjection.vue'
import MicrofinanceFunding from '@/Pages/FinancialStudies/Sales/MicrofinanceFunding.vue'
import Securitization from '@/Pages/FinancialStudies/Sales/SecuritizationProjection.vue'
import Sukuk from '@/Pages/FinancialStudies/Sales/SukukProjection.vue'

const row = { property_type: 'Residential', investing_category: 'Real Estate', loan_nature: 'fixed_at_end', loan_type: 'normal',
  installment_interval: 'monthly', tenor_months: 12, grace_months: 0, spread_rate: 2, portfolio_by_year: [1000000] }
const portfolio = { portfolio_name: 'A', total_face_value: 1200000, tenor_months: 12, spread_rate: 2, purchase_month: 0 }
const invoice = { investing_category: 'A', funding_mode: 'bridge', invoice_tenor_days: 90, spread_rate: 2, face_value_monthly: [1000000] }
const tranche = { client_name: 'A', tenor_months: 12, spread_rate: 2, payment_structure: 'm_interest_m_installment', portfolio_by_year: [1000000] }
const product = { product_id: 1, product_name: 'A', tenor_months: 24, funded_by: 'by_bank', flat_rate_monthly: [30], portfolio_by_year: [1000000] }

// Securitization keeps its rows in `configs`, the other pages in `savedRows`
const secConfig = { id: 1, revenue_stream: 'leasing', disbursement_date: '2026-02', securitization_date: '2026-06-01', annual_discount_rate: 10,
  collection_revenue_rate: 1, mtl_early_settlement_rate: 1, securitization_expense: 0 }
const secStudy = { id: 9, name: 'Test Study', company_id: 7, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01' }

function open(Page, saved) {
  const rows = saved?.configs ? saved : { savedRows: [saved] }
  const w = mountPage(Page, { ...rows, revenueStreams: STREAM_ORDER })
  const locked = () => ({
    save: findButton(w, /^\s*(Save|Saving…)\s*$/).attributes('disabled') !== undefined,   // the label is 'Saving…' while it runs
    calculate: findButton(w, /Calculat/).attributes('disabled') !== undefined,
    saveAndNext: findButton(w, /Save\s*&\s*Next/).attributes('disabled') !== undefined,
  })
  return { w, locked }
}
const NONE = { save: false, calculate: false, saveAndNext: false }
const ALL = { save: true, calculate: true, saveAndNext: true }

describe.each([
  ['Ijara', Ijara, row],
  ['Leasing', Leasing, row],
  ['Portfolio Mortgage', PortfolioMortgage, portfolio],
  ['Consumer Finance', ConsumerFinance, product],
  ['Direct Factoring', DirectFactoring, invoice],
  ['Reverse Factoring', ReverseFactoring, tranche],
  ['Microfinance Portfolio Funding', MicrofinanceFunding, {}],   // no rows: the funding shares only
  ['Securitization', Securitization, { configs: [secConfig], eligibleStreams: ['leasing'], study: secStudy }],
  ['Sukuk', Sukuk, row],
])('%s toolbar', (_name, Page, saved) => {
  it('keeps every action locked after Save & Next until the next page has loaded', async () => {
    const { w, locked } = open(Page, saved)
    expect(locked()).toEqual(NONE)

    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    expect(locked()).toEqual(ALL)

    // As in Inertia: router.visit cancels the POST still in flight and fires its onFinish right there, inside the visit call.
    const post = inertia.router.post.mock.calls[0][2]
    inertia.router.visit.mockImplementation(() => post.onFinish())
    post.onSuccess({})
    await nextTick()
    expect(inertia.router.visit).toHaveBeenCalledTimes(1)
    expect(locked()).toEqual(ALL)

    inertia.router.visit.mock.calls[0][1].onFinish()
    await nextTick()
    expect(locked()).toEqual(NONE)
  })

  it('unlocks after Save & Next when the server refuses the save', async () => {
    const { w, locked } = open(Page, saved)
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    const post = inertia.router.post.mock.calls[0][2]
    post.onError({})
    post.onFinish()
    await nextTick()
    expect(inertia.router.visit).not.toHaveBeenCalled()
    expect(locked()).toEqual(NONE)
  })

  it('locks Calculate and Save & Next while Save runs', async () => {
    const { w, locked } = open(Page, saved)
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    expect(locked()).toEqual({ save: true, calculate: true, saveAndNext: true })

    inertia.router.post.mock.calls[0][2].onFinish()
    await nextTick()
    expect(locked()).toEqual(NONE)
  })

  it('locks Save and Save & Next while Calculate runs', async () => {
    const { w, locked } = open(Page, saved)
    await findButton(w, /Calculat/).trigger('click')
    expect(locked()).toEqual({ save: true, calculate: true, saveAndNext: true })

    inertia.router.post.mock.calls[0][2].onFinish()
    await nextTick()
    expect(locked()).toEqual(NONE)
  })
})

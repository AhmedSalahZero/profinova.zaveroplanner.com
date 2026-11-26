// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the consumer finance funding tables (round 3, review of consumer finance)
//  Location: tests/js/financial-studies/ConsumerFinanceFunding.test.js
//
//  As Vero, a product funded by the ODA (By ODAs) and one funded by the bank (By MTLs) each have their own equity
//  share. The page had one share for both tables: typing 10 % equity in the ODA table also made the bank lend 90 %.
//  A row saved before (one share) shows the same share in both tables. GA's ODA margin is shown as GA saved it (0 is
//  0), and 2.75 % when nothing is saved, as the statements charge it (it showed 5 %).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton } from '../helpers/pages.js'
import Page from '@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'

const MONTHS = 24
const study = { id: 7, name: 'Plan', company_id: 1, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01' }
const filled = (v) => Array(MONTHS).fill(v)
const row = (extra = {}) => ({
  product_name: 'Personal Loan', tenor_months: 24, funded_by: 'by_bank',
  flat_rate_monthly: filled(24), portfolio_by_year: filled(0), admin_fee_monthly: filled(1), ecl_rate_monthly: filled(1),
  funding_loans_rate: filled(3), funding_oda_rate: filled(24.75), ...extra,
})
const mount = (savedRows, extra = {}) => mountPage(Page, {
  study, savedRows, totalMonths: MONTHS, gaCbeRates: filled(22), gaMarginConsumer: filled(3), gaOdaRate: filled(2.75), ...extra,
})

async function saved(w) {
  await findButton(w, /^\s*Save\s*$/).trigger('click')
  await flushPromises()
  return inertia.router.post.mock.calls.at(-1)[1].rows[0]
}

describe('consumer finance funding', () => {
  beforeEach(() => resetInertia())

  it('shows each table its own equity share, from the debt share saved for it', () => {
    const w = mount([row({ funding_equity_pct: filled(30), funding_loans_pct: filled(70), funding_oda_pct: filled(90) })])

    expect(w.find('[data-test="mtl-equity-pct"] input').element.value).toBe('30')
    expect(w.find('[data-test="oda-equity-pct"] input').element.value).toBe('10')
  })

  it('gives both tables the one share of a row saved before', () => {
    const w = mount([row({ funding_equity_pct: filled(25) })])

    expect(w.find('[data-test="mtl-equity-pct"] input').element.value).toBe('25')
    expect(w.find('[data-test="oda-equity-pct"] input').element.value).toBe('25')
  })

  it('saves the ODA share from the ODA table and the bank share from the bank table', async () => {
    const w = mount([row({ funding_equity_pct: filled(20), funding_loans_pct: filled(80), funding_oda_pct: filled(80) })])

    await w.findAll('[data-test="oda-equity-pct"] input')[0].setValue(10)
    const sent = await saved(w)

    expect(sent.funding_oda_pct[0]).toBe(90)      // 100 − 10
    expect(sent.funding_loans_pct[0]).toBe(80)    // the bank table did not move (it was 90)
    expect(sent.funding_oda_pct[1]).toBe(80)
  })

  it('shows the GA ODA margin as saved, 0 included', async () => {
    const w = mount([], { gaOdaRate: filled(0) })
    await flushPromises()

    // the ODA lending rate is the corridor + the margin: 22 % + 0 (it showed 22 % + 5 %)
    expect(w.text()).toContain('22.00%')
    expect(w.text()).not.toContain('27.00%')
  })
})

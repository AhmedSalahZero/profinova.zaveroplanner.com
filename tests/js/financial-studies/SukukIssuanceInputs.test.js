// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Sukuk page, "Issued" tab inputs (round 3, review of the Sukuk page)
//  Location: tests/js/financial-studies/SukukIssuanceInputs.test.js
//
//  • A saved issue is kept when the study is made longer: its months are restored as saved and the new months are 0
//    (the tab set every month to 0 when the saved list was shorter than the study, as the purchase tab no longer does).
//  • As every other input since round 2, nothing is issued before the operation start: those months are locked and sent
//    as 0 (the server refuses an amount there: App\Support\OperationStart).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { mountPage } from '../helpers/pages.js'
import Page from '@/Pages/FinancialStudies/Sales/SukukProjection.vue'

const issue = (amounts) => ({
  tranche_name: 'Issue', sukuk_structure: 'ijara', rate_type: 'fixed', distribution_rate: 12, margin_over_cbe: 2,
  repayment_type: 'bullet', tenor_months: 12, distribution_frequency: 'quarterly', issue_price_pct: 100, issuance_cost: 0,
  investor_rating: 'investment_grade', currency: 'EGP', funding_use: 'lending_portfolio', monthly_amounts: amounts,
})

async function openIssuance(study, savedIssuanceRows) {
  const w = mountPage(Page, { study, savedIssuanceRows })
  w.vm.activeTab = 'issuance'
  await flushPromises()
  return w
}

describe('Sukuk issued tab', () => {
  beforeEach(() => resetInertia())

  it('keeps the saved issue when the study was made longer', async () => {
    // saved when the study had 12 months: 1,000,000 in March; the study now has 24
    const study = { id: 3, name: 'Plan', company_id: 1, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01' }
    const w = await openIssuance(study, [issue([0, 0, 1000000, 0, 0, 0, 0, 0, 0, 0, 0, 0])])

    const amounts = w.vm.issuanceRows[0].monthly_amounts
    expect(amounts).toHaveLength(24)
    expect(amounts[2]).toBe(1000000)      // it was 0
    expect(amounts[14]).toBe(0)
  })

  it('locks the months before the operation start and sends them as 0', async () => {
    const study = { id: 3, name: 'Plan', company_id: 1, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01', operation_start_index: 3 }
    const amounts = Array(24).fill(0)
    amounts[1] = 500000     // stored before the operation start was moved to April
    amounts[5] = 1000000
    const w = await openIssuance(study, [issue(amounts)])

    const cells = w.findAll('input.amt-input-purple')
    expect(cells.slice(0, 3).every((c) => c.attributes('disabled') !== undefined)).toBe(true)
    expect(cells[3].attributes('disabled')).toBeUndefined()

    w.vm.saveIssuanceRows()
    await flushPromises()
    const sent = inertia.router.post.mock.calls.at(-1)[1].rows[0].monthly_amounts
    expect(sent[1]).toBe(0)
    expect(sent[5]).toBe(1000000)
  })
})

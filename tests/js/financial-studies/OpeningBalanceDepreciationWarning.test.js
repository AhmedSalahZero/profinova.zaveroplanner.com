// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: no depreciation warning on the opening fixed assets (round 2)
//  Location: tests/js/financial-studies/OpeningBalanceDepreciationWarning.test.js
//
//  Phase 4 added a warning under an opening fixed asset when the monthly depreciation × the months does not use up the
//  net value (Vero study 141's licence: 325,998 net, 57,055 × 5 = 285,275, so 40,723 stays on the balance sheet). The
//  user decided to remove it from both systems (round 2: Vero first, then FinVero). The calculation does not change:
//  what the months do not depreciate stays on the balance sheet (DepreciationTest).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect } from 'vitest'
import { mountPage } from '../helpers/pages.js'
import OpeningBalance from '@/Pages/FinancialStudies/OpeningBalanceStep.vue'

function pageWith(asset) {
  return mountPage(OpeningBalance, {
    revenueStreams: ['leasing'], products: ['leasing'],
    savedData: { fixed_assets: [{ label: 'Licence', custom_label: '', ...asset }] },
  })
}

describe('the opening fixed assets', () => {
  it('show no depreciation warning, whether the months use up the net value or not', () => {
    for (const asset of [
      { gross_amount: 1192932, accum_dep: 866934, monthly_dep: 57055, dep_months_remaining: 5 },   // 40,723 left
      { gross_amount: 120000, accum_dep: 0, monthly_dep: 3000, dep_months_remaining: 50 },         // 30,000 too much
      { gross_amount: 120000, accum_dep: 0, monthly_dep: 2000, dep_months_remaining: 60 },         // exact
    ]) {
      const w = pageWith(asset)
      expect(w.find('[data-test="dep-warning"]').exists()).toBe(false)
      expect(w.text()).not.toContain('stays on the balance sheet')
    }
  })

  it('still show the net value of the asset', () => {
    expect(pageWith({ gross_amount: 1192932, accum_dep: 866934, monthly_dep: 57055, dep_months_remaining: 5 }).text()).toContain('325,998')
  })
})

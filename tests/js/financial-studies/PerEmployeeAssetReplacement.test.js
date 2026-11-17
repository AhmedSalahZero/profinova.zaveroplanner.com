// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the per-employee assets carry a replacement cost (phase 6)
//  Location: tests/js/financial-studies/PerEmployeeAssetReplacement.test.js
//
//  As Vero (and the general assets page), a per-employee asset has a replacement % bought again every interval; the
//  engine (DepreciationAggregator) reads replacement_cost_pct and replacement_interval. The page had no such fields.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton, fakeServer } from '../helpers/pages.js'
import Page from '@/Pages/FinancialStudies/FixedAssetsPerEmployee.vue'

const saved = { asset_name: 'Laptop', unit_amount: 12000, unit_amount_increase_pct: 0, depreciation_duration: 3, admin_dep_pct: 0, cos_dep_pct: 100,
  product_allocation: [], alloc_mode: 'revenue', applied_departments: [], applied_titles: [] }

describe('per-employee assets page', () => {
  beforeEach(() => resetInertia())

  it('shows the replacement cost and interval of a saved asset, 0 % every 5 years when it had none', () => {
    const w = mountPage(Page, { savedAssets: [saved] })

    expect(w.find('[data-test="replacement-cost"]').element.value).toBe('0')
    expect(w.find('[data-test="replacement-interval"]').element.value).toBe('5y')
  })

  it('saves the replacement cost and interval with the asset', async () => {
    const server = fakeServer({ success: true })
    const w = mountPage(Page, { savedAssets: [saved] })

    await w.find('[data-test="replacement-cost"]').setValue(5)
    await w.find('[data-test="replacement-interval"]').setValue('1y')
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    await flushPromises()

    const body = JSON.parse(server.mock.calls.at(-1)[1].body)
    expect(body.assets_data[0].replacement_cost_pct).toBe(5)
    expect(body.assets_data[0].replacement_interval).toBe('1y')
  })
})

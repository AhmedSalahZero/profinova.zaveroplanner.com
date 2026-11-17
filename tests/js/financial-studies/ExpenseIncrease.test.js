// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: an expense's increase (round 2, the user's decision: Vero's model)
//  Location: tests/js/financial-studies/ExpenseIncrease.test.js
//
//  As Vero, an expense rises every 3, 6 or 12 months from its own start, by a rate per study year from the second
//  (Vero study 132: 45 % in 2027, 25 % in 2028). The page had one "Annual Increase %"; a row saved with it keeps that
//  rate for every year. The engine (ExpensesAggregator::increaseFactors) reads increase_interval and increase_rates.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton, fakeServer } from '../helpers/pages.js'
import Page from '@/Pages/FinancialStudies/ExpensesProjection.vue'

const fixed = (extra = {}) => ({ tab_type: 'fixed_recurring', amount: 16348865, frequency: 'monthly', start_date: '2026-01', ...extra })
const study = { id: 7, name: 'Plan', duration_years: 3, study_currency: 'EGP', start_date: '2026-01' }

async function saved(w, server) {
  await findButton(w, /^\s*Save\s*$/).trigger('click')
  await flushPromises()
  return JSON.parse(server.mock.calls.at(-1)[1].body).expenses_data[0]
}

describe('expense increase', () => {
  beforeEach(() => resetInertia())

  it('shows a rate for each year from the second, the saved single rate in each', async () => {
    const w = mountPage(Page, { study, expensesData: [fixed({ annual_increase_pct: 10 })] })
    w.vm.activeTab = 'fixed_recurring'
    await flushPromises()

    expect(w.find('[data-test="increase-rate-2026"]').exists()).toBe(false)
    expect(w.find('[data-test="increase-rate-2027"]').element.value).toBe('10')
    expect(w.find('[data-test="increase-rate-2028"]').element.value).toBe('10')
    expect(w.find('[data-test="increase-interval"]').element.value).toBe('annual')
  })

  it('saves the interval and a rate per year', async () => {
    const server = fakeServer({ success: true })
    const w = mountPage(Page, { study, expensesData: [fixed({ annual_increase_pct: 45 })] })
    w.vm.activeTab = 'fixed_recurring'
    await flushPromises()

    await w.find('[data-test="increase-rate-2028"]').setValue(25)
    await w.find('[data-test="increase-interval"]').setValue('quarterly')
    const row = await saved(w, server)

    expect(row.increase_rates).toEqual([45, 25])
    expect(row.increase_interval).toBe('quarterly')
    expect(row.annual_increase_pct).toBe(45)
  })
})

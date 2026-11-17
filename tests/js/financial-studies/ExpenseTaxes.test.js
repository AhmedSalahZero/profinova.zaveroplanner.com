// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: an expense's VAT, withholding and payment policy (round 2, 3.3)
//  Location: tests/js/financial-studies/ExpenseTaxes.test.js
//
//  As Vero, an expense has a VAT % (deductible or not) and a withholding %; the engine (ExpensesAggregator) reads
//  vat_rate, is_deductible and withhold_tax_rate, but the page had no fields for them. A "% of" expense had no
//  payment policy button either, though Vero lets it be paid quarterly, yearly or on custom terms.
//  Example: rent 1,000 a month, VAT 14 % deductible, withholding 1 % → expense 1,000, supplier paid 1,130.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton, fakeServer } from '../helpers/pages.js'
import Page from '@/Pages/FinancialStudies/ExpensesProjection.vue'

const percentage = { tab_type: 'percentage', rate: 2, pct_basis: 'pct_revenue', start_date: '2026-01', end_date: '2026-12',
  applied_streams: [], payment_policy: { preset: 'cash', tranches: [{ pct: 100, days: 0 }, { pct: 0, days: 0 }, { pct: 0, days: 0 }] } }

const inModal = (selector) => document.body.querySelector(selector)
const modalButton = (text) => [...document.body.querySelectorAll('button')].find(b => b.textContent.trim() === text)

async function setInput(selector, value) {
  const el = inModal(selector)
  el.value = String(value)
  el.dispatchEvent(new Event('input'))
  await flushPromises()
}

async function save(w) {
  await findButton(w, /^\s*Save\s*$/).trigger('click')
  await flushPromises()
}

describe('expense taxes and payment policy', () => {
  beforeEach(() => resetInertia())

  it('gives a % expense a payment policy button, cash with no tax for a row saved before', () => {
    const w = mountPage(Page, { expensesData: [percentage] })

    expect(w.find('[data-test="policy-button"]').text()).toBe('Cash')
  })

  it('saves the VAT, whether it is deductible and the withholding with the expense', async () => {
    const server = fakeServer({ success: true })
    const w = mountPage(Page, { expensesData: [percentage] })

    await w.find('[data-test="policy-button"]').trigger('click')
    await setInput('[data-test="vat-rate"]', 14)
    inModal('[data-test="vat-deductible"]').click()
    await setInput('[data-test="withhold-rate"]', 1)
    modalButton('Quarterly').click()
    await flushPromises()
    modalButton('Apply Policy').click()
    await flushPromises()

    expect(w.find('[data-test="policy-button"]').text()).toBe('Quarterly · VAT 14% deductible · WHT 1%')
    await save(w)
    const row = JSON.parse(server.mock.calls.at(-1)[1].body).expenses_data[0]
    expect([row.vat_rate, row.is_deductible, row.withhold_tax_rate, row.payment_policy.preset]).toEqual([14, true, 1, 'quarterly'])
  })

  it('saves a row with no tax as 0 % VAT, not deductible and 0 % withholding', async () => {
    const server = fakeServer({ success: true })
    const w = mountPage(Page, { expensesData: [percentage] })

    await save(w)
    const row = JSON.parse(server.mock.calls.at(-1)[1].body).expenses_data[0]
    expect([row.vat_rate, row.is_deductible, row.withhold_tax_rate]).toEqual([0, false, 0])
  })

  it('keeps a VAT of 0 % from being deductible, and refuses a rate over 100 %', async () => {
    const w = mountPage(Page, { expensesData: [percentage] })
    await w.find('[data-test="policy-button"]').trigger('click')

    expect(inModal('[data-test="vat-deductible"]').disabled).toBe(true)
    await setInput('[data-test="vat-rate"]', 120)
    expect(modalButton('Apply Policy').disabled).toBe(true)
    await setInput('[data-test="vat-rate"]', 14)
    expect(modalButton('Apply Policy').disabled).toBe(false)
  })
})

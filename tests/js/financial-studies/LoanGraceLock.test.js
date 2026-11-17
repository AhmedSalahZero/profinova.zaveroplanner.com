// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: only the Grace loan types have a grace period (phase 4)
//  Location: tests/js/financial-studies/LoanGraceLock.test.js
//
//  A normal or step loan cannot have a grace period: on the Leasing and Ijara pages the grace field is locked for them,
//  set back to 0 when the type changes to one of them, and a grace saved on such a row before is sent as 0 (the server
//  refuses a normal loan with a grace: LoanEngine::takesGrace).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton } from '../helpers/pages.js'
import Leasing from '@/Pages/FinancialStudies/Sales/LeasingProjection.vue'
import Ijara from '@/Pages/FinancialStudies/Sales/IjaraProjection.vue'

const savedRow = (loanType, grace) => ({ investing_category: 'Real Estate', loan_nature: 'fixed_at_end', loan_type: loanType,
  installment_interval: 'monthly', tenor_months: 24, grace_months: grace, spread_rate: 2, portfolio_by_year: [1000000] })

function graceInput(w) {
  return w.findAll('input[type="number"]').find((i) => i.attributes('max') === '60')
}

function loanTypeSelect(w) {
  return w.findAll('select').find((s) => s.find('option[value="grace_cap"]').exists())
}

describe.each([['Leasing', Leasing], ['Ijara', Ijara]])('%s page', (_name, Page) => {
  beforeEach(() => resetInertia())

  it('locks the grace of a normal loan and opens it for a grace loan', async () => {
    const w = mountPage(Page, { savedRows: [savedRow('normal', 0)] })
    expect(graceInput(w).attributes('disabled')).toBeDefined()

    await loanTypeSelect(w).setValue('grace_cap')
    expect(graceInput(w).attributes('disabled')).toBeUndefined()
  })

  // round 2 (the user's decision): Vero's "grace + step without capitalization" types, offered on both pages
  it('offers the grace + step types without capitalization, with a grace', async () => {
    const w = mountPage(Page, { savedRows: [savedRow('normal', 0)] })

    for (const type of ['step_up_grace_no_cap', 'step_down_grace_no_cap']) {
      expect(loanTypeSelect(w).find(`option[value="${type}"]`).exists()).toBe(true)
      await loanTypeSelect(w).setValue(type)
      expect(graceInput(w).attributes('disabled')).toBeUndefined()
    }
  })

  it('sets the grace back to 0 when the type changes to one without a grace', async () => {
    const w = mountPage(Page, { savedRows: [savedRow('grace_cap', 6)] })
    expect(graceInput(w).element.value).toBe('6')

    await loanTypeSelect(w).setValue('step_up')
    await nextTick()
    expect(graceInput(w).element.value).toBe('0')
  })

  it('sends 0 for a grace saved before on a normal row', async () => {
    const w = mountPage(Page, { savedRows: [savedRow('normal', 3)] })

    await findButton(w, /^\s*Save\s*$/).trigger('click')

    expect(inertia.router.post).toHaveBeenCalled()
    expect(inertia.router.post.mock.calls[0][1].rows[0].grace_months).toBe(0)
  })
})

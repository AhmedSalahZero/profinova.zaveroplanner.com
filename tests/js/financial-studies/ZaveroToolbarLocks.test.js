// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: one toolbar action at a time
//  Location: tests/js/financial-studies/ZaveroToolbarLocks.test.js
//
//  On the Leasing and Ijara pages, Save, Calculate and Save & Next are Inertia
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

const row = { property_type: 'Residential', investing_category: 'Real Estate', loan_nature: 'fixed_at_end', loan_type: 'normal',
  installment_interval: 'monthly', tenor_months: 12, grace_months: 0, spread_rate: 2, portfolio_by_year: [1000000] }

function open(Page) {
  const w = mountPage(Page, { savedRows: [row], revenueStreams: STREAM_ORDER })
  const locked = () => ({
    save: findButton(w, /^\s*(Save|Saving…)\s*$/).attributes('disabled') !== undefined,   // the label is 'Saving…' while it runs
    calculate: findButton(w, /Calculat/).attributes('disabled') !== undefined,
    saveAndNext: findButton(w, /Save\s*&\s*Next/).attributes('disabled') !== undefined,
  })
  return { w, locked }
}
const NONE = { save: false, calculate: false, saveAndNext: false }
const ALL = { save: true, calculate: true, saveAndNext: true }

describe.each([['Ijara', Ijara], ['Leasing', Leasing]])('%s toolbar', (_name, Page) => {
  it('keeps every action locked after Save & Next until the next page has loaded', async () => {
    const { w, locked } = open(Page)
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
    const { w, locked } = open(Page)
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    const post = inertia.router.post.mock.calls[0][2]
    post.onError({})
    post.onFinish()
    await nextTick()
    expect(inertia.router.visit).not.toHaveBeenCalled()
    expect(locked()).toEqual(NONE)
  })

  it('locks Calculate and Save & Next while Save runs', async () => {
    const { w, locked } = open(Page)
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    expect(locked()).toEqual({ save: true, calculate: true, saveAndNext: true })

    inertia.router.post.mock.calls[0][2].onFinish()
    await nextTick()
    expect(locked()).toEqual(NONE)
  })

  it('locks Save and Save & Next while Calculate runs', async () => {
    const { w, locked } = open(Page)
    await findButton(w, /Calculat/).trigger('click')
    expect(locked()).toEqual({ save: true, calculate: true, saveAndNext: true })

    inertia.router.post.mock.calls[0][2].onFinish()
    await nextTick()
    expect(locked()).toEqual(NONE)
  })
})

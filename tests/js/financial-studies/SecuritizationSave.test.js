// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Securitization page's Save when the server refuses it
//  Location: tests/js/financial-studies/SecuritizationSave.test.js
//
//  The server refuses a row with no disbursement or securitization month ("Row 2: choose the disbursement month.").
//  Save sent preserveState: false, so Inertia rebuilt the page from the saved rows and the rows typed were lost (checked
//  in Chrome on the page before the ZAVERO design). Save keeps the page as typed when the server refuses it, and still
//  reloads it from the server when the save goes through.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { mountPage, findButton } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import Securitization from '@/Pages/FinancialStudies/Sales/SecuritizationProjection.vue'

const study = { id: 9, name: 'Study', company_id: 7, duration_years: 2, study_start_date: '2026-01-01', operation_start_index: 0 }
const config = (o = {}) => ({ id: 1, revenue_stream: 'leasing', disbursement_date: '2026-01', securitization_date: '2026-04-01',
  annual_discount_rate: 10, collection_revenue_rate: 1, mtl_early_settlement_rate: 2, securitization_expense: 0, row_order: 0, ...o })

describe('Securitization page Save', () => {
  beforeEach(() => {
    resetInertia()
    useZvToast().clearToast()
  })

  it('keeps the page as typed only when the server refuses the save', async () => {
    const w = mountPage(Securitization, { study, revenueStreams: ['leasing', 'securitization'], eligibleStreams: ['leasing'],
      configs: [config(), config({ id: 2, disbursement_date: '', row_order: 1 })] })

    await findButton(w, /^\s*Save\s*$/).trigger('click')

    expect(inertia.router.post).toHaveBeenCalledTimes(1)
    const [url, , options] = inertia.router.post.mock.calls[0]
    expect(url).toBe('/companies/7/financial-studies/9/sales/securitization')
    expect(options.preserveState).toBe('errors')
  })

  // The message reaches the layout toast. This does not prove the fix: the fake router never rebuilds the page, so it passes
  // with preserveState: false too. The test above and the check in Chrome prove it.
  it('shows the refusal of the server', async () => {
    const w = mountPage(Securitization, { study, revenueStreams: ['leasing', 'securitization'], eligibleStreams: ['leasing'],
      configs: [config(), config({ id: 2, disbursement_date: '', row_order: 1 })] })
    await findButton(w, /^\s*Save\s*$/).trigger('click')

    inertia.router.post.mock.calls[0][2].onError({ 'rows.1.disbursement_date': 'Row 2: choose the disbursement month.' })
    await flushPromises()

    expect(useZvToast().message.value).toEqual({ message: 'Row 2: choose the disbursement month.', type: 'error' })
  })

  // Loans are sold once they are lent (2026-12-02): the sale months before the row's disbursement month cannot be picked;
  // the disbursement month itself can.
  it('does not offer a sale month before the disbursement month', () => {
    const w = mountPage(Securitization, { study, revenueStreams: ['leasing', 'securitization'], eligibleStreams: ['leasing'],
      configs: [config({ disbursement_date: '2026-03', securitization_date: '2026-05-01' })] })

    const options = w.findAll('option').filter(o => /^\d{4}-\d{2}-01$/.test(o.attributes('value') ?? ''))
    const disabled = (value) => options.find(o => o.attributes('value') === value).attributes('disabled') !== undefined
    expect(disabled('2026-02-01')).toBe(true)
    expect(disabled('2026-03-01')).toBe(false)
    expect(disabled('2026-04-01')).toBe(false)
  })
})


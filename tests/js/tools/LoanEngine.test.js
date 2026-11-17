// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Loan Calculator (Loan Engine) screen
//  Location: tests/js/tools/LoanEngine.test.js
//
//  The schedule type buttons, the number of periods, the grace and step
//  previews, the rules about what is sent (variable always pays at the end,
//  grace and steps are zero when the type does not use them), corridor
//  changes (always with a corridor rate AND a margin), the answer, errors
//  and the Excel download.  (The schedule maths is in the PHP LoanEngine tests.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { http, resetHttp, serverRefuses, openPage, button, text, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGE = 'LoanEngine/Index.vue'
const ANSWER = {
  success: true,
  data: {
    params: { schedule_type: 'normal', installment_interval: 'monthly', months_per_period: 1, total_periods: 36, payment_timing: 'end', day_count_basis: 'Actual/360', grace_periods: 0, pmt_base: 37000, is_stepped: false, is_variable: false, is_expanded: false },
    schedule: [
      { row_type: 'disbursement', period: 0, date: '2026-01-01', closing_balance: 1000000 },
      { row_type: 'payment', period: 1, date: '2026-02-01', opening_balance: 1000000, interest: 17222, installment: 37000, principal: 19778, closing_balance: 980222 },
    ],
    summary: { original_principal: 1000000, total_installments: 1332000, total_interest: 332000, total_principal_paid: 1000000 },
  },
}
const open = () => openPage(PAGE)
const sent = () => http.post.mock.calls[0][1]

beforeEach(() => resetHttp({ data: ANSWER }))

describe('the schedule type', () => {
  it('starts as an annuity: 1,000,000 at 20% for 36 months, paid monthly at the end', async () => {
    const w = await open()
    expect(w.vm.form).toMatchObject({ principal: 1000000, annual_rate: 20, term_months: 36, schedule_type: 'normal', payment_timing: 'end', installment_interval: 'monthly' })
  })

  it('offers the five quick types', async () => {
    const w = await open()
    expect(w.vm.modes.map((m) => m.label)).toEqual(['Annuity', 'Variable', 'Step-Up', 'Step-Down', 'Grace'])
  })

  it('pressing a type selects it', async () => {
    const w = await open()
    await button(w, 'Variable').trigger('click')
    expect(w.vm.form.schedule_type).toBe('variable')
  })

  it('pressing a type removes the old answer', async () => {
    const w = await open()
    await button(w, 'Calculate Schedule').trigger('click')
    await tick()
    expect(w.vm.result).not.toBeNull()
    await button(w, 'Step-Up').trigger('click')
    expect(w.vm.result).toBeNull()
  })

  // round 3 (the user's decision): ten types — Vero's "grace + step without capitalization" were added (it said eight)
  it('describes all ten types before anything is calculated', async () => {
    const w = await open()
    for (const label of ['Annuity', 'Variable', 'Step-Up', 'Step-Down', 'Grace (No Cap)', 'Grace (Capitalised)', 'Step-Up + Grace', 'Step-Down + Grace',
      'Step-Up + Grace (No Cap)', 'Step-Down + Grace (No Cap)']) {
      expect(text(w)).toContain(label)
    }
  })
})

describe('periods and previews', () => {
  it.each([['monthly', 36, 36], ['quarterly', 36, 12], ['semi_annual', 36, 6], ['quarterly', 10, 4], ['semi_annual', 7, 2]])(
    'a %s loan of %s months has %s payment periods', async (interval, months, periods) => {
      const w = await open()
      w.vm.form.installment_interval = interval
      w.vm.form.term_months = months
      await nextTick()
      expect(w.vm.derivedPeriods).toBe(periods)
    })

  it('grace months become whole payment periods', async () => {
    const w = await open()
    w.vm.form.installment_interval = 'quarterly'
    w.vm.form.grace_months = 7
    expect(w.vm.gracePeriods).toBe(2)
  })

  // round 3: six grace types and six step types (with "grace + step without capitalization"; it said four and four)
  it('only the grace types have a grace period, only the step types have steps', async () => {
    const w = await open()
    const check = async (type) => { w.vm.form.schedule_type = type; await nextTick(); return [w.vm.hasGrace, w.vm.hasSteps] }
    expect(await check('normal')).toEqual([false, false])
    expect(await check('variable')).toEqual([false, false])
    expect(await check('step_up')).toEqual([false, true])
    expect(await check('step_down')).toEqual([false, true])
    expect(await check('grace_no_cap')).toEqual([true, false])
    expect(await check('grace_cap')).toEqual([true, false])
    expect(await check('step_up_grace')).toEqual([true, true])
    expect(await check('step_down_grace')).toEqual([true, true])
    expect(await check('step_up_grace_no_cap')).toEqual([true, true])
    expect(await check('step_down_grace_no_cap')).toEqual([true, true])
  })

  it('a step-up loan of 36 months with a 5% yearly step has three groups growing 5% each', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'step_up'
    await nextTick()
    const g = w.vm.stepGroupPreview
    expect(g.map((x) => [x.from, x.to])).toEqual([[1, 12], [13, 24], [25, 36]])
    expect(g.map((x) => +x.multiplier.toFixed(4))).toEqual([1, 1.05, 1.1025])
  })

  it('a step-down loan shrinks the installment instead', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'step_down'
    await nextTick()
    expect(w.vm.stepGroupPreview.map((x) => +x.multiplier.toFixed(4))).toEqual([1, 0.95, 0.9025])
  })

  it('steps every six months make six groups on a 36 month loan', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'step_up'
    w.vm.form.step_interval = 'semi_annual'
    await nextTick()
    expect(w.vm.stepGroupPreview).toHaveLength(6)
  })

  it('with a grace period the steps start after the grace', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'step_up_grace'
    w.vm.form.grace_months = 6
    await nextTick()
    expect(w.vm.stepGroupPreview[0]).toMatchObject({ from: 7, to: 18 })
  })

  it('has no step preview for a schedule without steps', async () => {
    const w = await open()
    expect(w.vm.stepGroupPreview).toEqual([])
  })
})

describe('corridor changes', () => {
  it('adding a change creates a row with a date, a corridor rate and a margin', async () => {
    const w = await open()
    await button(w, 'Add').trigger('click')
    expect(w.vm.form.corridor_changes).toEqual([{ date: '', corridor_rate: 0, margin: 0 }])
  })

  it('a change can be removed again, leaving the others', async () => {
    const w = await open()
    w.vm.addCorridorChange()
    w.vm.addCorridorChange()
    w.vm.form.corridor_changes[1].date = '2026-07-01'
    w.vm.removeCorridorChange(0)
    expect(w.vm.form.corridor_changes).toHaveLength(1)
    expect(w.vm.form.corridor_changes[0].date).toBe('2026-07-01')
  })

  it('every change is sent with both the corridor rate and the margin', async () => {
    const w = await open()
    w.vm.addCorridorChange()
    Object.assign(w.vm.form.corridor_changes[0], { date: '2026-07-01', corridor_rate: 24, margin: 3 })
    await w.vm.calculate()
    expect(sent().corridor_changes).toEqual([{ date: '2026-07-01', corridor_rate: 24, margin: 3 }])
  })
})

describe('what is sent', () => {
  it('sends the loan exactly as typed for a plain annuity', async () => {
    const w = await open()
    await button(w, 'Calculate Schedule').trigger('click')
    await tick()
    expect(http.post.mock.calls[0][0]).toBe('/loan-engine/calculate')
    expect(sent()).toMatchObject({ principal: 1000000, annual_rate: 20, term_months: 36, schedule_type: 'normal', payment_timing: 'end', installment_interval: 'monthly', grace_months: 0, step_pct: 0, step_interval: 'annual' })
  })

  it('a variable loan is always paid at the end, even if the beginning was chosen', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'variable'
    w.vm.form.payment_timing = 'begin'
    await w.vm.calculate()
    expect(sent().payment_timing).toBe('end')
  })

  it('an annuity keeps the timing the user chose', async () => {
    const w = await open()
    w.vm.form.payment_timing = 'begin'
    await w.vm.calculate()
    expect(sent().payment_timing).toBe('begin')
  })

  it('grace months are dropped when the type has no grace', async () => {
    const w = await open()
    w.vm.form.grace_months = 6
    await w.vm.calculate()
    expect(sent().grace_months).toBe(0)
  })

  it('grace months are kept for a grace type', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'grace_cap'
    w.vm.form.grace_months = 6
    await w.vm.calculate()
    expect(sent().grace_months).toBe(6)
  })

  it('step values are dropped when the type has no steps', async () => {
    const w = await open()
    w.vm.form.step_pct = 8
    w.vm.form.step_interval = 'semi_annual'
    await w.vm.calculate()
    expect(sent().step_pct).toBe(0)
    expect(sent().step_interval).toBe('annual')
  })

  it('step values are kept for a step type', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'step_down'
    w.vm.form.step_pct = 8
    w.vm.form.step_interval = 'semi_annual'
    await w.vm.calculate()
    expect(sent().step_pct).toBe(8)
    expect(sent().step_interval).toBe('semi_annual')
  })

  it('what is typed on the screen is not changed by these rules', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'variable'
    w.vm.form.payment_timing = 'begin'
    await w.vm.calculate()
    expect(w.vm.form.payment_timing).toBe('begin')
  })
})

describe('the answer', () => {
  it('shows the totals of the schedule', async () => {
    const w = await open()
    await button(w, 'Calculate Schedule').trigger('click')
    await tick()
    expect(text(w)).toContain('1,000,000.00')
    expect(text(w)).toContain('332,000.00')
    expect(text(w)).toContain('1,332,000.00')
  })

  it('shows the schedule rows', async () => {
    const w = await open()
    await w.vm.calculate()
    await tick()
    expect(text(w)).toContain('980,222.00')
    expect(text(w)).toContain('17,222.00')
  })

  it('shows the button as busy while working', async () => {
    http.post.mockImplementation(() => new Promise(() => {}))
    const w = await open()
    w.vm.calculate()
    await nextTick()
    expect(text(w)).toContain('Calculating…')
    expect(w.vm.loading).toBe(true)
  })

  it('shows the error the server reports when success is false', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { success: false, error: 'Term too long' } }))
    const w = await open()
    await w.vm.calculate()
    expect(w.vm.error).toBe('Term too long')
    expect(w.vm.result).toBeNull()
  })

  it('joins the field errors the server lists', async () => {
    http.post.mockImplementation(() => serverRefuses({ errors: { principal: ['Principal is required.'], annual_rate: ['Rate must be a number.'] } }))
    const w = await open()
    await w.vm.calculate()
    expect(w.vm.error).toBe('Principal is required. | Rate must be a number.')
  })

  it('falls back to the error text of the failed request', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('Network Error')))
    const w = await open()
    await w.vm.calculate()
    expect(w.vm.error).toBe('Network Error')
  })

  it('a new calculation clears the old error', async () => {
    const w = await open()
    w.vm.error = 'old'
    await w.vm.calculate()
    expect(w.vm.error).toBeNull()
  })
})

describe('the row styles', () => {
  it('colours each kind of row', async () => {
    const w = await open()
    expect(w.vm.rowClass({ row_type: 'disbursement' })).toBe('disbursement-row')
    expect(w.vm.rowClass({ row_type: 'accrual' })).toBe('accrual-row')
    expect(w.vm.rowClass({ row_type: 'payment', is_grace: true })).toBe('grace-row')
    expect(w.vm.rowClass({ row_type: 'payment', is_last: true })).toBe('last-row')
    expect(w.vm.rowClass({ row_type: 'payment' })).toBe('normal-row')
  })

  it('writes figures with two decimals and a dash for nothing', async () => {
    const w = await open()
    expect(w.vm.fmt(1234.5)).toBe('1,234.50')
    expect(w.vm.fmt(null)).toBe('—')
    expect(w.vm.fmtNum(1234.56)).toBe('1,235')
  })
})

describe('Export to Excel', () => {
  beforeEach(() => {
    URL.createObjectURL = vi.fn(() => 'blob:x')
    URL.revokeObjectURL = vi.fn()
  })

  it('sends the same loan to the export address and names the file from the server', async () => {
    http.post.mockImplementation((url) => Promise.resolve(url.includes('export')
      ? { data: new Blob(['x']), headers: { 'content-disposition': 'attachment; filename="Loan_2026.xlsx"' } }
      : { data: ANSWER }))
    const w = await open()
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
    await w.vm.exportExcel()
    expect(http.post.mock.calls[0][0]).toBe('/loan-engine/export')
    expect(http.post.mock.calls[0][2]).toEqual({ responseType: 'blob' })
    expect(click).toHaveBeenCalled()
    expect(URL.revokeObjectURL).toHaveBeenCalled()
    click.mockRestore()
  })

  it('uses a standard file name when the server gives none', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: new Blob(['x']), headers: {} }))
    const names = []
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function () { names.push(this.download) })
    const w = await open()
    await w.vm.exportExcel()
    expect(names).toEqual(['LoanSchedule.xlsx'])
    click.mockRestore()
  })

  it('shows a message when the download fails', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('boom')))
    const w = await open()
    await w.vm.exportExcel()
    expect(w.vm.error).toBe('Export failed: boom')
    expect(w.vm.exporting).toBe(false)
  })
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Discount Calculator screen
//  Location: tests/js/tools/DiscountCalculator.test.js
//
//  The live preview (net disbursement = face value / (1 + rate x days / 360)),
//  the funding mode buttons, what is sent to the server on Calculate, how the
//  answer is shown, how errors are shown, and Reset.
//  (The same maths on the server is tested in the PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { http, resetHttp, serverRefuses, openPage, button, text, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGE = 'Tools/DiscountCalculator.vue'

const ANSWER = {
  invoice: {
    face_value: 1000000, tenor_days: 90, term_months: 3, cbe_rate_pct: 27.25, spread_rate_pct: 3, client_rate_pct: 30.25,
    net_disbursement: 929714, discount_fee: 70286, effective_annual: 31.5, monthly_amort: 23428.67,
    disbursement_date: '2026-01-15', maturity_date: '2026-04-15',
  },
  deferred_schedule: [
    { month: 1, date: '2026-01-31', amortisation: 23428.67, deferred_balance: 46857.33 },
    { month: 2, date: '2026-02-28', amortisation: 23428.67, deferred_balance: 23428.66 },
    { month: 3, date: '2026-03-31', amortisation: 23428.66, deferred_balance: 0 },
  ],
  funding: { mode: 'bridge', bank_principal: 743771, bank_rate_pct: 29.25, total_bank_interest: 12000, net_income: 58286, bridge_schedule: [], overdraft_schedule: [] },
}

beforeEach(() => resetHttp({ data: ANSWER, status: 200 }))

describe('the live preview', () => {
  it('shows nothing until a face value is typed', async () => {
    const w = await openPage(PAGE)
    expect(text(w)).not.toContain('Live Preview')
  })

  it('shows the client rate as CBE plus spread straight away', async () => {
    const w = await openPage(PAGE)
    expect(text(w)).toContain('30.2500%')
  })

  it('updates the client rate when the spread changes', async () => {
    const w = await openPage(PAGE)
    const inputs = w.findAll('input[step="0.25"]')
    await inputs[1].setValue(5)                    // spread
    expect(text(w)).toContain('32.2500%')
  })

  it('works out the net disbursement: face value / (1 + rate x days / 360)', async () => {
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(1000000)
    const expected = Math.round(1000000 / (1 + 0.3025 * 90 / 360))     // 929,714
    expect(text(w)).toContain('Live Preview')
    expect(text(w)).toContain(expected.toLocaleString('en-US'))
  })

  it('a longer tenor gives a smaller net disbursement', async () => {
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(1000000)
    const days = w.findAll('input[type="number"]')[1]
    await days.setValue(180)
    expect(text(w)).toContain(Math.round(1000000 / (1 + 0.3025 * 180 / 360)).toLocaleString('en-US'))
    expect(text(w)).toContain('6 month(s)')
  })
})

describe('the funding mode', () => {
  it('starts on Bridge and shows the bank fields', async () => {
    const w = await openPage(PAGE)
    expect(text(w)).toContain('Variable amortising bank loan')
    expect(text(w)).toContain('Bank Funding %')
    expect(text(w)).toContain('Bank Margin')
  })

  it('Overdraft explains itself and keeps the bank fields', async () => {
    const w = await openPage(PAGE)
    await button(w, 'Overdraft').trigger('click')
    expect(text(w)).toContain('Revolving credit')
    expect(text(w)).toContain('Bank Funding %')
  })

  it('Self hides the bank fields', async () => {
    const w = await openPage(PAGE)
    await button(w, 'Self').trigger('click')
    expect(text(w)).toContain('100% equity financed')
    expect(text(w)).not.toContain('Bank Funding %')
    expect(text(w)).not.toContain('Bank Margin')
  })
})

describe('Calculate', () => {
  it('cannot be pressed without a face value', async () => {
    const w = await openPage(PAGE)
    expect(button(w, 'Calculate').attributes('disabled')).toBeDefined()
  })

  it('sends everything typed to the calculator address', async () => {
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(1000000)
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(http.post).toHaveBeenCalledTimes(1)
    const [url, body] = http.post.mock.calls[0]
    expect(url).toContain('discount-calculator.calculate')
    expect(body).toMatchObject({ tenor_days: 90, cbe_rate: 27.25, spread_rate: 3, funding_mode: 'bridge', loans_pct: 80, bank_margin: 2 })
    expect(Number(body.face_value)).toBe(1000000)
  })

  it('shows the answer from the server', async () => {
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(1000000)
    await button(w, 'Calculate').trigger('click')
    await tick()
    const t = text(w)
    expect(t).toContain('929,714')
    expect(t).toContain('70,286')
    expect(t).not.toContain('Live Preview')
    expect(button(w, 'Export XLSX')).toBeTruthy()
  })

  it('shows the deferred revenue schedule counting down to zero', async () => {
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(1000000)
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(text(w)).toContain('Deferred Revenue Schedule')
    expect(text(w)).toContain('46,857')
  })

  it('shows the server message when the inputs are refused', async () => {
    http.post.mockImplementation(() => serverRefuses({ errors: { face_value: ['The face value must be positive.'] } }))
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(5)
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(text(w)).toContain('The face value must be positive.')
    expect(button(w, 'Export XLSX')).toBeUndefined()
  })

  it('shows a plain message when the server cannot be reached', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('network')))
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(5)
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(text(w)).toContain('Calculation failed. Please check your inputs.')
  })
})

describe('Reset', () => {
  it('clears the answer, the error and the face value', async () => {
    const w = await openPage(PAGE)
    await w.find('input[type="number"]').setValue(1000000)
    await button(w, 'Calculate').trigger('click')
    await tick()
    await button(w, 'Reset').trigger('click')
    expect(text(w)).not.toContain('Deferred Revenue Schedule')
    expect(w.find('input[type="number"]').element.value).toBe('')
    expect(button(w, 'Calculate').attributes('disabled')).toBeDefined()
  })

  it('puts the funding mode and rates back to the standard', async () => {
    const w = await openPage(PAGE)
    await button(w, 'Self').trigger('click')
    await button(w, 'Reset').trigger('click')
    expect(text(w)).toContain('Variable amortising bank loan')
    expect(text(w)).toContain('30.2500%')
  })
})

describe('the bank schedule tab', () => {
  const withBank = (mode, schedule) => ({ ...ANSWER, funding: { ...ANSWER.funding, mode, bridge_schedule: mode === 'bridge' ? schedule : [], overdraft_schedule: mode === 'overdraft' ? schedule : [] } })
  const BRIDGE = [{ row_type: 'payment', period: 1, date: '2026-02-15', days: 31, opening_balance: 743771, interest: 5000, installment: 250000, principal: 245000, closing_balance: 498771 }]

  const calculate = async (w) => {
    await w.find('input[type="number"]').setValue(1000000)
    await button(w, 'Calculate').trigger('click')
    await tick()
  }

  it('opens on the bank schedule when funding is a bridge loan with a schedule', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: withBank('bridge', BRIDGE) }))
    const w = await openPage(PAGE)
    await calculate(w)
    expect(text(w)).toContain('Bridge Schedule')
    expect(text(w)).toContain('498,771')
  })

  it('names the tab Overdraft Schedule for an overdraft', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: withBank('overdraft', [{ period: 1, month: '2026-02', balance: 743771, days: 28, interest: 4000 }]) }))
    const w = await openPage(PAGE)
    await button(w, 'Overdraft').trigger('click')
    await calculate(w)
    expect(text(w)).toContain('Overdraft Schedule')
    expect(text(w)).toContain('743,771')
  })

  it('stays on the deferred revenue tab when there is no bank funding', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: withBank('self', []) }))
    const w = await openPage(PAGE)
    await button(w, 'Self').trigger('click')
    await calculate(w)
    expect(text(w)).toContain('Deferred Revenue Schedule')
    expect(text(w)).not.toContain('Bridge Schedule')
    expect(text(w)).not.toContain('Overdraft Schedule')
    expect(text(w)).toContain('46,857')
  })

  it('the user can move between the two tabs', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: withBank('bridge', BRIDGE) }))
    const w = await openPage(PAGE)
    await calculate(w)
    await button(w, 'Deferred Revenue Schedule').trigger('click')
    expect(text(w)).toContain('46,857')
    await button(w, 'Bridge Schedule').trigger('click')
    expect(text(w)).toContain('498,771')
  })
})

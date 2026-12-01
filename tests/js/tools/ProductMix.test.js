// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Best Product Mix screen
//  Location: tests/js/tools/ProductMix.test.js
//
//  The live score preview follows the rule
//     Score = (Yield - ECL - Funding Cost x Funding Ratio) x Liquidity Multiplier
//  with the six liquidity bands (1.00 / 0.90 / 0.80 / 0.70 / 0.60 / 0.50),
//  the floor / ceiling summary, what is sent on Calculate, errors and Reset.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { http, resetHttp, serverRefuses, openPage, button, text, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGE = 'Tools/ProductMix.vue'
const open = () => openPage(PAGE, { props: { products: {} } })
const row = (w, key) => w.vm.productRows.find((p) => p.key === key)
const score = (w, key) => w.vm.liveScores.find((s) => s && s.key === key)

beforeEach(() => resetHttp({ data: { warnings: [], allocation: [] } }))

describe('the starting position', () => {
  it('offers the seven products, all switched on', async () => {
    const w = await open()
    expect(w.vm.productRows.map((p) => p.key)).toEqual(['leasing', 'direct_factoring', 'reverse_factoring', 'ijara', 'portfolio_mortgage', 'microfinance', 'consumer_finance'])
    expect(w.vm.enabledCount).toBe(7)
  })

  it('starts with a 500 million target, the score strategy and a 15% discount rate', async () => {
    const w = await open()
    expect(w.vm.target).toBe(500000000)
    expect(w.vm.strategy).toBe('score')
    expect(w.vm.discountRate).toBe(15)
  })

  it('has the six liquidity bands with their multipliers', async () => {
    const w = await open()
    expect(w.vm.liquidityBands.map((b) => b.multiplier)).toEqual([1, 0.9, 0.8, 0.7, 0.6, 0.5])
    expect(w.vm.liquidityBands.map((b) => b.max_tenor)).toEqual([6, 18, 36, 60, 84, 9999])
  })
})

describe('the live score', () => {
  it('leasing: (22 - 2 - 15 x 70%) x 0.70 for its 60 month tenor', async () => {
    const w = await open()
    expect(score(w, 'leasing').netSpread).toBe('9.50')
    expect(score(w, 'leasing').multiplier).toBe(0.7)
    expect(score(w, 'leasing').score).toBe('6.65')
  })

  it('direct factoring: a 3 month product keeps the full multiplier of 1.00', async () => {
    const w = await open()
    expect(score(w, 'direct_factoring').multiplier).toBe(1)
    expect(score(w, 'direct_factoring').score).toBe('9.70')
  })

  it('microfinance: 18 months is band 2, multiplier 0.90', async () => {
    const w = await open()
    expect(score(w, 'microfinance').netSpread).toBe('16.50')
    expect(score(w, 'microfinance').multiplier).toBe(0.9)
    expect(score(w, 'microfinance').score).toBe('14.85')
  })

  it('portfolio mortgage: 120 months is the last band, multiplier 0.50', async () => {
    const w = await open()
    expect(score(w, 'portfolio_mortgage').multiplier).toBe(0.5)
  })

  it.each([
    [6, 1.0], [7, 0.9], [18, 0.9], [19, 0.8], [36, 0.8], [37, 0.7], [60, 0.7], [61, 0.6], [84, 0.6], [85, 0.5], [500, 0.5],
  ])('a %s month tenor gets the multiplier %s', async (months, multiplier) => {
    const w = await open()
    row(w, 'leasing').avg_tenor_months = months
    await nextTick()
    expect(score(w, 'leasing').multiplier).toBe(multiplier)
  })

  it('a higher funding cost lowers the score', async () => {
    const w = await open()
    const before = parseFloat(score(w, 'leasing').score)
    row(w, 'leasing').funding_cost_pct = 20
    await nextTick()
    expect(parseFloat(score(w, 'leasing').score)).toBeLessThan(before)
  })

  it('changing a band multiplier changes the scores in that band', async () => {
    const w = await open()
    w.vm.liquidityBands[3].multiplier = 0.5          // the 36-60 month band
    await nextTick()
    expect(score(w, 'leasing').multiplier).toBe(0.5)
    expect(score(w, 'leasing').score).toBe('4.75')
  })

  it('a switched off product has no score', async () => {
    const w = await open()
    row(w, 'leasing').enabled = false
    await nextTick()
    expect(w.vm.liveScores[0]).toBeNull()
    expect(w.vm.enabledCount).toBe(6)
  })

  it('says that the engine products are only previewed until Calculate', async () => {
    const w = await open()
    expect(score(w, 'leasing').note).toContain('preview')
    expect(score(w, 'direct_factoring').note).toBe('')
  })
})

describe('the floors and ceilings summary', () => {
  it('adds the minimums and maximums of the products switched on', async () => {
    const w = await open()
    const s = w.vm.liveConstraintSummary
    expect(s.totalMin).toBe(5)
    expect(s.totalMax).toBe(310)
    expect(s.freeToScore).toBe(95)
    expect(s.minAmt).toBe(25000000)
    expect(s.freeAmt).toBe(475000000)
    expect(s.canAbsorb).toBe(true)
    expect(s.hasFloors).toBe(true)
    expect(s.impossible).toBe(false)
  })

  it('warns when the floors leave little to allocate by score', async () => {
    const w = await open()
    row(w, 'leasing').min_pct = 40
    row(w, 'ijara').min_pct = 30
    await nextTick()
    expect(w.vm.liveConstraintSummary.totalMin).toBe(75)
    expect(w.vm.liveConstraintSummary.tightFloors).toBe(true)
  })

  it('flags floors that add up to more than 100%', async () => {
    const w = await open()
    row(w, 'leasing').min_pct = 60
    row(w, 'ijara').min_pct = 50
    await nextTick()
    expect(w.vm.liveConstraintSummary.impossible).toBe(true)
    expect(w.vm.liveConstraintSummary.freeToScore).toBe(0)
  })

  it('flags ceilings that cannot take the whole target', async () => {
    const w = await open()
    w.vm.productRows.forEach((p) => { p.max_pct = 10 })
    await nextTick()
    expect(w.vm.liveConstraintSummary.totalMax).toBe(70)
    expect(w.vm.liveConstraintSummary.canAbsorb).toBe(false)
    expect(w.vm.liveConstraintSummary.ceilingTight).toBe(true)
  })

  it('ignores the products that are switched off', async () => {
    const w = await open()
    row(w, 'microfinance').enabled = false
    await nextTick()
    expect(w.vm.liveConstraintSummary.totalMin).toBe(0)
    expect(w.vm.liveConstraintSummary.hasFloors).toBe(false)
  })

  it('adds up what is already carried on the books', async () => {
    const w = await open()
    row(w, 'leasing').carry_on = '1000'
    row(w, 'ijara').carry_on = 2500
    await nextTick()
    expect(w.vm.totalCarryOn).toBe(3500)
  })
})

describe('Calculate', () => {
  it('sends the target, strategy, discount rate, bands and every product', async () => {
    const w = await open()
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(http.post).toHaveBeenCalledTimes(1)
    const [url, body] = http.post.mock.calls[0]
    expect(url).toContain('product-mix.calculate')
    expect(body).toMatchObject({ target: 500000000, strategy: 'score', discount_rate: 15 })
    expect(body.liquidity_bands).toHaveLength(6)
    expect(body.products).toHaveLength(7)
    expect(body.products.find((p) => p.key === 'leasing')).toMatchObject({ enabled: true, yield_pct: 22, ecl_pct: 2, funding_cost_pct: 15, funding_ratio_pct: 70, avg_tenor_months: 60, min_pct: 0, max_pct: 40 })
  })

  it('sends a switched off product as not enabled', async () => {
    const w = await open()
    row(w, 'leasing').enabled = false
    await nextTick()
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(http.post.mock.calls[0][1].products.find((p) => p.key === 'leasing').enabled).toBe(false)
  })

  it('uses the tenor as the remaining months when none is typed for carried-on business', async () => {
    const w = await open()
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(http.post.mock.calls[0][1].products.find((p) => p.key === 'ijara').carry_on_remaining_months).toBe(36)
  })

  it('shows why the server refused: minimums above 100%', async () => {
    http.post.mockImplementation(() => serverRefuses({ error: 'Minimum floors sum to 115% — this exceeds 100% and cannot be satisfied.', warnings: [] }))
    const w = await open()
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(text(w)).toContain('Minimum floors sum to 115%')
    expect(text(w)).not.toContain('Calculation failed')
  })

  it('a refused Excel download says why', async () => {
    const alert = vi.spyOn(window, 'alert').mockImplementation(() => {})
    http.post.mockImplementation(() => serverRefuses({ text: () => Promise.resolve(JSON.stringify({ message: 'Minimum floors sum to 115%' })) }))
    const w = await open()
    await w.vm.exportXlsx()
    expect(alert).toHaveBeenCalledWith('Minimum floors sum to 115%')
    http.post.mockImplementation(() => Promise.reject(new Error('offline')))
    await w.vm.exportXlsx()
    expect(alert).toHaveBeenLastCalledWith('Export failed. Please calculate first.')
    expect(w.vm.exporting).toBe(false)
  })

  it('shows the warnings the server returns', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { warnings: ['Floors are tight.'] } }))
    const w = await open()
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(w.vm.warnings).toEqual(['Floors are tight.'])
  })

  it('shows the server message when the inputs are refused', async () => {
    http.post.mockImplementation(() => serverRefuses({ message: 'Minimums exceed 100%.' }))
    const w = await open()
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(text(w)).toContain('Minimums exceed 100%.')
  })

  it('shows a plain message when the server cannot be reached', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('down')))
    const w = await open()
    await button(w, 'Calculate').trigger('click')
    await tick()
    expect(text(w)).toContain('Calculation failed. Please check inputs.')
  })
})

describe('Reset', () => {
  it('puts every change back to the standard', async () => {
    const w = await open()
    w.vm.target = 1
    w.vm.strategy = 'weighted'
    row(w, 'leasing').yield_pct = 99
    row(w, 'leasing').enabled = false
    w.vm.liquidityBands[0].multiplier = 0.1
    await nextTick()
    await button(w, 'Reset').trigger('click')
    expect(w.vm.target).toBe(500000000)
    expect(w.vm.strategy).toBe('score')
    expect(row(w, 'leasing').yield_pct).toBe(22)
    expect(row(w, 'leasing').enabled).toBe(true)
    expect(w.vm.liquidityBands[0].multiplier).toBe(1)
    expect(w.vm.result).toBeNull()
  })
})

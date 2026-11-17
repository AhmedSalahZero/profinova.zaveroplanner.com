// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Valuation page
//  Location: tests/js/financial-studies/Valuation.test.js
//
//  How the valuation numbers are WRITTEN and COLOURED on the page: K / M / B
//  shortening, the assumption pills, the DCF / Revenue / EBITDA / P-BV
//  breakdown, the P&L context rows, the blended value and the sensitivity
//  heat-map colours. (The valuation maths is on the server: PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect } from 'vitest'
import { openPage, text } from '../helpers/behaviour.js'

const PROPS = {
  company: { id: 3, name: 'Nile Leasing' },
  study: { id: 8, name: 'Plan 2026-2028', duration_years: 3, study_currency: 'EGP' },
  assumptions: { cost_of_equity_pct: 18, perpetual_growth_rate_pct: 4, rev_multiplier: 2.5, rev_weight: 20, ebitda_multiplier: 8, ebitda_weight: 20, pbv_multiplier: 1.5, pbv_weight: 20, dcf_weight: 40 },
  years: [2026, 2027, 2028],
  yearBuckets: {
    2026: { total_revenue: 100_000_000, ebitda: 30_000_000, net_profit: 20_000_000, last_equity: 150_000_000, last_portfolio: 500_000_000 },
    2027: { total_revenue: 150_000_000, ebitda: 45_000_000, net_profit: -5_000_000, last_equity: 170_000_000, last_portfolio: 700_000_000 },
    // ebitda_after_ecl: the base of the EBITDA multiple (no ECL in this study, so the same as the EBITDA)
    2028: { total_revenue: 200_000_000, ebitda: 60_000_000, ebitda_after_ecl: 60_000_000, net_profit: 40_000_000, last_equity: 210_000_000, last_portfolio: 900_000_000 },
  },
  dcfData: { total_dcf: 1_000_000_000, terminal_value: 1_500_000_000, terminal_pv: 600_000_000, pre_terminal_pv: 400_000_000, rows: [{ year: 2026, fcf: 10_000_000, df: 0.8475, pv: 8_475_000 }, { year: 2027, fcf: -2_000_000, df: 0.7182, pv: -1_436_400 }] },
  methods: [
    { key: 'dcf', label: 'DCF', color: '#3b82f6', value: 1_000_000_000, weight: 40 },
    { key: 'rev', label: 'Revenue', color: '#22c55e', value: 500_000_000, weight: 20 },
    { key: 'ebitda', label: 'EBITDA', color: '#f59e0b', value: 480_000_000, weight: 20 },
    { key: 'pbv', label: 'P/BV', color: '#a78bfa', value: 315_000_000, weight: 20 },
  ],
  blendedValue: 659_000_000,
  sensitivity: { growth_labels: ['3%', '4%', '5%'], base_row: 1, base_col: 1, rows: [{ rate: 16, cols: [1_300_000_000, 1_150_000_000, 1_000_000_000] }, { rate: 18, cols: [1_100_000_000, 1_000_000_000, 900_000_000] }] },
}
const open = (extra = {}) => openPage('FinancialStudies/Valuation.vue', { props: { ...PROPS, ...extra } })

describe('the headline', () => {
  it('names the company, the study, its length and currency', async () => {
    const w = await open()
    expect(text(w)).toContain('Nile Leasing · Plan 2026-2028 · 3-Year Study · EGP')
  })

  it('shows the blended value shortened to millions', async () => {
    const w = await open()
    expect(text(w)).toContain('659.0 M')
  })

  it('links back to the results of the study', async () => {
    const w = await open()
    expect(w.find('a[href="/companies/3/financial-studies/8/results"]').exists()).toBe(true)
  })
})

describe('writing the numbers', () => {
  it.each([
    [0, '—'], [null, '—'], [undefined, '—'], [500, '500'], [1_000, '1 K'], [999_499, '999 K'], [1_000_000, '1.0 M'], [659_000_000, '659.0 M'],
    [1_000_000_000, '1.00 B'], [2_345_000_000, '2.35 B'], [-2_500_000, '-2.5 M'],
  ])('a value of %s is written "%s"', async (value, written) => {
    const w = await open()
    expect(w.vm.fmtVal(value)).toBe(written)
  })

  it.each([[null, '—'], [undefined, '—'], [0, '—'], [0.4, '—'], [1234567, '1,234,567'], [-1500, '-1,500']])(
    'a table cell of %s is written "%s"', async (value, written) => {
      const w = await open()
      expect(w.vm.fmtCell(value)).toBe(written)
    })
})

describe('the assumption pills', () => {
  it('show the six assumptions the valuation used', async () => {
    const w = await open()
    expect(w.vm.assumptionPills).toEqual([
      { label: 'Cost of Equity', value: '18.0%' },
      { label: 'Perpetual Growth', value: '4.0%' },
      { label: 'Revenue Multiple', value: '2.5x  (20%)' },
      { label: 'EBITDA Multiple', value: '8x  (20%)' },
      { label: 'P/BV Multiple', value: '1.5x  (20%)' },
      { label: 'DCF Weight', value: '40.0%  (auto)' },
    ])
  })

  it('are printed on the page', async () => {
    const w = await open()
    for (const t of ['Cost of Equity', '18.0%', 'Perpetual Growth', 'DCF Weight', '40.0%  (auto)']) expect(text(w)).toContain(t.replace('  ', ' '))
  })
})

describe('the method breakdown', () => {
  it('has the four methods in order', async () => {
    const w = await open()
    expect(w.vm.methodBreakdownRows.map((r) => r.key)).toEqual(['dcf', 'rev', 'ebitda', 'pbv'])
  })

  it('applies each multiple to the LAST year of the study', async () => {
    const w = await open()
    const rows = Object.fromEntries(w.vm.methodBreakdownRows.map((r) => [r.key, r]))
    expect(rows.dcf.base).toBe(1_000_000_000)
    expect(rows.rev.base).toBe(200_000_000)
    expect(rows.ebitda.base).toBe(60_000_000)
    expect(rows.pbv.base).toBe(210_000_000)
    expect(rows.rev.multiple).toBe('2.5x')
    expect(rows.ebitda.multiple).toBe('8x')
    expect(rows.pbv.multiple).toBe('1.5x')
    expect(rows.dcf.multiple).toBe('—')
  })

  it('applies the EBITDA multiple to the EBITDA after the ECL, not to the EBITDA of the income statement', async () => {
    // the income statement shows the ECL below EBITDA (60,000,000); the valuation stays on the EBITDA after the ECL:
    // 60,000,000 − an ECL of 3,000,000 = 57,000,000
    const yearBuckets = { ...PROPS.yearBuckets, 2028: { ...PROPS.yearBuckets[2028], ebitda_after_ecl: 57_000_000 } }
    const w = await open({ yearBuckets })
    const row = w.vm.methodBreakdownRows.find((r) => r.key === 'ebitda')
    expect(row.base).toBe(57_000_000)
    expect(row.label).toBe('EBITDA after ECL')
  })

  it('carries each method\'s value and weight from the server', async () => {
    const w = await open()
    expect(w.vm.methodBreakdownRows.map((r) => [r.value, r.weight])).toEqual([[1_000_000_000, 40], [500_000_000, 20], [480_000_000, 20], [315_000_000, 20]])
  })

  it('shows zero for a method the server did not send', async () => {
    const w = await open({ methods: [PROPS.methods[0]] })
    expect(w.vm.methodBreakdownRows.find((r) => r.key === 'rev')).toMatchObject({ value: 0, weight: 0 })
  })
})

describe('the P&L context table', () => {
  it('has one column per study year with the year\'s figure', async () => {
    const w = await open()
    expect(text(w)).toContain('2026')
    expect(text(w)).toContain('2028')
    expect(text(w)).toContain('200,000,000')
  })

  it('shows profit in green and a loss in red', async () => {
    const w = await open()
    const net = w.vm.plContextRows.find((r) => r.key === 'net_profit')
    expect(w.vm.plContextColor(net, 2026)).toBe('#22c55e')
    expect(w.vm.plContextColor(net, 2027)).toBe('#ef4444')
  })

  it('shows revenue in blue and the other lines in grey', async () => {
    const w = await open()
    expect(w.vm.plContextColor(w.vm.plContextRows.find((r) => r.key === 'total_revenue'), 2026)).toBe('#60a5fa')
    expect(w.vm.plContextColor(w.vm.plContextRows.find((r) => r.key === 'last_equity'), 2026)).toBe('#94a3b8')
  })

  it('treats a year with no figures as zero (green for a sign-coloured row)', async () => {
    const w = await open()
    expect(w.vm.plContextColor(w.vm.plContextRows.find((r) => r.key === 'ebitda'), 2099)).toBe('#22c55e')
  })
})

describe('the DCF block', () => {
  it('shows the terminal value, its present value and the DCF total', async () => {
    const w = await open()
    for (const t of ['1,500,000,000', '600,000,000', '1,000,000,000', '400,000,000']) expect(text(w)).toContain(t)
  })

  it('says what share of the DCF comes from the terminal value', async () => {
    const w = await open()
    expect(text(w)).toContain('60%')
  })

  it('shows 0% instead of dividing by zero when the DCF is zero', async () => {
    const w = await open({ dcfData: { ...PROPS.dcfData, total_dcf: 0 } })
    expect(text(w)).toContain('0%')
    expect(w.problems).toEqual([])
  })
})

describe('the yearly cash flow rows', () => {
  it('show each year with its free cash flow, discount factor and present value', async () => {
    const w = await open()
    expect(text(w)).toContain('FY 2026')
    expect(text(w)).toContain('0.8475')
    expect(text(w)).toContain('8,475,000')
    expect(text(w)).toContain('FY 2027')
  })

  it('show a negative cash flow in red and a positive one in green', async () => {
    const w = await open()
    const rows = w.findAll('tr').filter((r) => r.text().includes('FY 2026') || r.text().includes('FY 2027'))
    expect(rows[0].html()).toContain('rgb(34, 197, 94)')
    expect(rows[1].html()).toContain('rgb(239, 68, 68)')
  })

  it('show each method card with its weight to one decimal', async () => {
    const w = await open()
    expect(text(w)).toContain('40.0%')
    expect(text(w)).toContain('480.0 M')
  })
})

describe('the sensitivity heat-map', () => {
  it.each([
    [1_150_000_000, '#22c55e'], [1_200_000_000, '#22c55e'], [1_050_000_000, '#86efac'], [1_149_000_000, '#86efac'],
    [1_000_000_000, '#94a3b8'], [950_000_000, '#94a3b8'], [1_049_000_000, '#94a3b8'], [900_000_000, '#fca5a5'], [850_000_000, '#fca5a5'], [800_000_000, '#ef4444'],
  ])('a value of %s against a DCF of 1,000 M is %s', async (value, colour) => {
    const w = await open()
    expect(w.vm.sensitivityColor(value)).toBe(colour)
  })

  it('is grey when there is no DCF to compare with', async () => {
    const w = await open({ dcfData: { total_dcf: 0, rows: [] } })
    expect(w.vm.sensitivityColor(5)).toBe('#94a3b8')
  })

  it('shows every growth label and every row of the table', async () => {
    const w = await open()
    for (const t of ['g = 3%', 'g = 4%', 'g = 5%', 'r = 16%', 'r = 18%']) expect(text(w)).toContain(t)
    expect(text(w)).toContain('1,300,000,000')
    expect(text(w)).toContain('900,000,000')
  })

  it('opens without a sensitivity table (a study the server could not rate)', async () => {
    const w = await open({ sensitivity: { rows: [], growth_labels: [], base_row: 2, base_col: 2 } })
    expect(w.problems).toEqual([])
  })
})

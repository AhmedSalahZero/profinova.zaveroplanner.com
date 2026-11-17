// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Financial Results page
//  Location: tests/js/financial-studies/FinancialResultsPage.test.js
//
//  The page only READS results calculated on the server, so these tests check
//  how it presents them: monthly / annual columns (flows are summed, balance
//  sheet rows take the last month), colours, the executive summary (margins,
//  ROE, ROA, YoY badges), ratio analysis, the cash chain with equity
//  injections and minimum cash, and which rows appear for each product.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text, button } from '../helpers/behaviour.js'

const PAGE = 'FinancialStudies/FinancialResults.vue'
const MONTHS = ['2026-11', '2026-12', '2027-01', '2027-02']
const MONTHLY = {
  '2026-11': { total_revenue: 100, net_profit: 10, ebitda: 20, gross_profit: 60, ecl_provision: 5, bank_funding_cost: 15, new_disbursements: 400, bs_total_assets: 1000, bs_total_liabilities: 800, bs_portfolio: 700, bs_cash: 50, bs_check: 0, cf_outflow: 30 },
  '2026-12': { total_revenue: 120, net_profit: 20, ebitda: 30, gross_profit: 70, ecl_provision: 6, bank_funding_cost: 16, new_disbursements: 500, bs_total_assets: 1200, bs_total_liabilities: 900, bs_portfolio: 900, bs_cash: 60, bs_check: 0.4, cf_outflow: 40 },
  '2027-01': { total_revenue: 200, net_profit: 40, ebitda: 60, gross_profit: 120, ecl_provision: 8, bank_funding_cost: 20, new_disbursements: 600, bs_total_assets: 1500, bs_total_liabilities: 1000, bs_portfolio: 1100, bs_cash: 70, bs_check: 0, cf_outflow: 0 },
  '2027-02': { total_revenue: 220, net_profit: 50, ebitda: 70, gross_profit: 130, ecl_provision: 9, bank_funding_cost: 22, new_disbursements: 700, bs_total_assets: 1800, bs_total_liabilities: 1100, bs_portfolio: 1300, bs_cash: 80, bs_check: 7, cf_outflow: 0 },
}
const open = (extra = {}) => openPage(PAGE, {
  props: { company: { id: 4, name: 'Nile' }, study: { id: 6, name: 'Plan', study_currency: 'EGP' }, studyMonths: MONTHS, monthly: MONTHLY, revenueStreams: ['leasing'], ...extra },
})

beforeEach(() => resetInertia())

describe('the columns', () => {
  it('start monthly with one column per study month', async () => {
    const w = await open()
    expect(w.vm.granularity).toBe('Monthly')
    expect(w.vm.displayColumns.map((c) => c.key)).toEqual(MONTHS)
    expect(w.vm.displayColumns[0].label).toBe("Nov '26")
  })

  it('switch to one column per year in the Annual view', async () => {
    const w = await open()
    await button(w, 'Annual').trigger('click')
    expect(w.vm.displayColumns.map((c) => c.label)).toEqual(['FY 2026', 'FY 2027'])
    expect(text(w)).toContain('Annual view')
  })

  it('open on the Income Statement and offer five statements', async () => {
    const w = await open()
    expect(w.vm.activeStatement).toBe('income')
    expect(w.vm.statementTabs.map((t) => t.key)).toEqual(['income', 'balance', 'cashflow', 'oda', 'ratios'])
  })

  it('switch statement when a tab is pressed', async () => {
    const w = await open()
    await button(w, 'Balance Sheet').trigger('click')
    expect(w.vm.activeStatement).toBe('balance')
  })

  it('write a month as "Mon \'YY"', async () => {
    const w = await open()
    expect(w.vm.formatMonth('2027-03')).toBe("Mar '27")
    expect(w.vm.formatMonth('')).toBe('')
  })
})

describe('reading a figure', () => {
  it('a monthly figure is the stored figure', async () => {
    const w = await open()
    expect(w.vm.getVal('2026-12', 'total_revenue')).toBe(120)
  })

  it('a yearly flow is the sum of the months of that year', async () => {
    const w = await open()
    expect(w.vm.getVal('year_2026', 'total_revenue')).toBe(220)
    expect(w.vm.getVal('year_2027', 'net_profit')).toBe(90)
  })

  it('a yearly balance sheet figure is the LAST month, not a sum', async () => {
    const w = await open()
    expect(w.vm.getVal('year_2026', 'bs_total_assets')).toBe(1200)
    expect(w.vm.getVal('year_2027', 'bs_portfolio')).toBe(1300)
  })

  it('an ODA statement figure also takes the last month', async () => {
    const w = await open({ monthly: { ...MONTHLY, '2026-11': { oda_balance: 5 }, '2026-12': { oda_balance: 9 } } })
    expect(w.vm.getVal('year_2026', 'oda_balance')).toBe(9)
  })

  it('a missing month, row or year is zero', async () => {
    const w = await open()
    expect(w.vm.getVal('2030-01', 'total_revenue')).toBe(0)
    expect(w.vm.getVal('2026-11', 'no_such_row')).toBe(0)
    expect(w.vm.getVal('year_2030', 'bs_cash')).toBe(0)
    expect(w.vm.getVal('2026-11', null)).toBe(0)
  })

  it('writes a figure with separators and a dash for zero or nothing', async () => {
    const w = await open()
    expect(w.vm.fmtCell(1234567.4)).toBe('1,234,567')
    expect(w.vm.fmtCell(0)).toBe('—')
    expect(w.vm.fmtCell(0.3)).toBe('—')
    expect(w.vm.fmtCell(null)).toBe('—')
    expect(w.vm.fmtCell(-2500)).toBe('-2,500')
  })

  it('hides a row that is zero in every column', async () => {
    const w = await open()
    expect(w.vm.allZero('cf_outflow')).toBe(false)
    expect(w.vm.allZero('nothing_here')).toBe(true)
    expect(w.vm.allZero(null)).toBe(false)
  })
})

describe('the colours', () => {
  it('a negative ordinary figure is red', async () => {
    const w = await open({ monthly: { ...MONTHLY, '2026-11': { ...MONTHLY['2026-11'], some_cost: -5 } } })
    expect(w.vm.cellColor('2026-11', 'some_cost', false)).toBe('#ef4444')
    expect(w.vm.cellColor('2026-11', 'total_revenue', false)).toBe('#cbd5e1')
  })

  it('profit lines are green above zero and red below', async () => {
    const w = await open({ monthly: { ...MONTHLY, '2026-11': { net_profit: -3, ebitda: 4 } } })
    expect(w.vm.cellColor('2026-11', 'net_profit', true)).toBe('#ef4444')
    expect(w.vm.cellColor('2026-11', 'ebitda', true)).toBe('#22c55e')
  })

  it('total revenue is orange', async () => {
    const w = await open()
    expect(w.vm.cellColor('2026-11', 'total_revenue', true)).toBe('#FFA500')
  })

  it('the balance check is green only when the sheet balances to within one', async () => {
    const w = await open()
    expect(w.vm.bsCellColor('2026-11', 'bs_check', false)).toBe('#22c55e')
    expect(w.vm.bsCellColor('2026-12', 'bs_check', false)).toBe('#22c55e')
    expect(w.vm.bsCellColor('2027-02', 'bs_check', false)).toBe('#ef4444')
  })

  it('cash outflows are shown negative and in red, inflows in green', async () => {
    const w = await open()
    expect(w.vm.cfDisplayVal('2026-11', 'cf_outflow', true)).toBe(-30)
    expect(w.vm.cfDisplayVal('2026-11', 'cf_outflow', false)).toBe(30)
    expect(w.vm.cfCellColor(-30)).toBe('#ef4444')
    expect(w.vm.cfCellColor(30)).toBe('#22c55e')
    expect(w.vm.cfCellColor(0)).toBe('#475569')
  })
})

describe('the study years', () => {
  it('groups the months into years', async () => {
    const w = await open()
    expect(w.vm.studyYearColumns.map((y) => [y.key, y.months.length, y.lastYm])).toEqual([['year_2026', 2, '2026-12'], ['year_2027', 2, '2027-02']])
  })

  it('sums a flow over the year and takes the last month of a balance', async () => {
    const w = await open()
    expect(w.vm.yearSum('year_2027', 'total_revenue')).toBe(420)
    expect(w.vm.yearLast('year_2027', 'bs_cash')).toBe(80)
    expect(w.vm.yearSum('year_1999', 'total_revenue')).toBe(0)
  })

  it('averages the portfolio, the assets and the equity (assets less liabilities)', async () => {
    const w = await open()
    expect(w.vm.yearAvgPortfolio('year_2026')).toBe(800)
    expect(w.vm.yearAvgAssets('year_2026')).toBe(1100)
    expect(w.vm.yearAvgEquity('year_2026')).toBe(250)
  })
})

describe('the executive summary', () => {
  const row = (w, key) => w.vm.execSummaryRows.find((r) => r.key === key)

  it('shows the year\'s total for a flow and the year-end value for the portfolio', async () => {
    const w = await open()
    expect(w.vm.getExecVal('year_2026', row(w, 'total_revenue'))).toBe(220)
    expect(w.vm.getExecVal('year_2026', row(w, 'peak_portfolio'))).toBe(900)
    expect(w.vm.getExecVal('year_2026', row(w, 'new_disb'))).toBe(900)
  })

  it('works out the margins and returns of a year', async () => {
    const w = await open()
    expect(w.vm.calcRatioPct('net_margin_pct', 'year_2026')).toBeCloseTo(30 / 220 * 100)
    expect(w.vm.calcRatioPct('ebitda_margin_pct', 'year_2026')).toBeCloseTo(50 / 220 * 100)
    expect(w.vm.calcRatioPct('roe_pct', 'year_2026')).toBeCloseTo(30 / 250 * 100)
    expect(w.vm.calcRatioPct('roa_pct', 'year_2026')).toBeCloseTo(30 / 1100 * 100)
  })

  it('gives zero, not an error, when there is no revenue', async () => {
    const w = await open({ monthly: {} })
    expect(w.vm.calcRatioPct('net_margin_pct', 'year_2026')).toBe(0)
    expect(w.vm.calcRatioPct('roe_pct', 'year_2026')).toBe(0)
  })

  it('the grand total adds every month, takes the last portfolio and averages the ratios', async () => {
    const w = await open()
    expect(w.vm.getExecTotal(row(w, 'total_revenue'))).toBe(640)
    expect(w.vm.getExecTotal(row(w, 'peak_portfolio'))).toBe(1300)
    const avg = (w.vm.calcRatioPct('net_margin_pct', 'year_2026') + w.vm.calcRatioPct('net_margin_pct', 'year_2027')) / 2
    expect(w.vm.getExecTotal(row(w, 'net_margin_pct'))).toBeCloseTo(avg)
  })

  it('the year-on-year badge shows the percentage change with a plus sign', async () => {
    const w = await open()
    expect(w.vm.yoyBadge('year_2027', 'year_2026', row(w, 'total_revenue'))).toBe('+91%')
    expect(w.vm.yoyBadge('year_2026', 'year_2027', row(w, 'total_revenue'))).toBe('-48%')
  })

  it('has no badge when the earlier year was zero', async () => {
    const w = await open()
    expect(w.vm.yoyBadge('year_2027', 'year_1999', row(w, 'total_revenue'))).toBe('')
  })

  it('colours a rise green, but a rise in a cost red', async () => {
    const w = await open()
    expect(w.vm.yoyColor('year_2027', 'year_2026', row(w, 'total_revenue'))).toBe('#22c55e')
    expect(w.vm.yoyColor('year_2027', 'year_2026', row(w, 'ecl_provision'))).toBe('#ef4444')
    expect(w.vm.yoyColor('year_2026', 'year_2027', row(w, 'ecl_provision'))).toBe('#22c55e')
    expect(w.vm.yoyColor('year_2027', 'year_1999', row(w, 'total_revenue'))).toBe('#475569')
  })

  it('colours cells: costs red, profit by sign, revenue and disbursements blue, portfolio amber', async () => {
    const w = await open()
    expect(w.vm.execCellColor('year_2026', row(w, 'ecl_provision'))).toBe('#ef4444')
    expect(w.vm.execCellColor('year_2026', row(w, 'net_profit'))).toBe('#22c55e')
    expect(w.vm.execCellColor('year_2026', row(w, 'total_revenue'))).toBe('#60a5fa')
    expect(w.vm.execCellColor('year_2026', row(w, 'new_disb'))).toBe('#60a5fa')
    expect(w.vm.execCellColor('year_2026', row(w, 'peak_portfolio'))).toBe('#f59e0b')
    expect(w.vm.execTotalColor(row(w, 'peak_portfolio'))).toBe('#f59e0b')
  })
})

describe('ratio analysis', () => {
  const ratio = (w, key) => w.vm.ratioTableRows.find((r) => r.key === key)
  const value = async (key, yearKey = 'year_2026', extra = {}) => { const w = await open(extra); return w.vm.getRatioVal(ratio(w, key), yearKey) }

  it('net, EBITDA and gross margin are a share of revenue', async () => {
    expect(await value('net_margin')).toBeCloseTo(30 / 220 * 100)
    expect(await value('ebitda_margin')).toBeCloseTo(50 / 220 * 100)
    expect(await value('gross_margin')).toBeCloseTo(130 / 220 * 100)
  })

  it('cost-to-income is the operating cost (revenue less gross profit) over revenue', async () => {
    expect(await value('cost_income')).toBeCloseTo((220 - 130) / 220 * 100)
  })

  it('ECL coverage is the year-end reserve over the year-end portfolio', async () => {
    const w = await open({ monthly: { ...MONTHLY, '2026-12': { ...MONTHLY['2026-12'], bs_ecl_reserve: 27 } } })
    expect(w.vm.getRatioVal(ratio(w, 'ecl_coverage'), 'year_2026')).toBeCloseTo(27 / 900 * 100)
  })

  it('ECL cost over revenue uses the year\'s charge', async () => {
    expect(await value('ecl_to_revenue')).toBeCloseTo(11 / 220 * 100)
  })

  it('debt to equity is liabilities over equity at the year end', async () => {
    expect(await value('debt_equity')).toBeCloseTo(900 / 300)
  })

  it('leverage ratios use 1 instead of a negative equity so they never divide by it', async () => {
    const w = await open({ monthly: { '2026-12': { bs_total_assets: 100, bs_total_liabilities: 300, bs_portfolio: 50 } }, studyMonths: ['2026-12'] })
    expect(w.vm.getRatioVal(ratio(w, 'debt_equity'), 'year_2026')).toBe(300)
  })

  it('every ratio is zero, not an error, when the study has no figures', async () => {
    const w = await open({ monthly: {} })
    for (const r of w.vm.ratioTableRows.filter((x) => x.key)) expect(w.vm.getRatioVal(r, 'year_2026')).toBe(0)
  })

  it('an unknown ratio is zero', async () => {
    const w = await open()
    expect(w.vm.getRatioVal({ key: 'mystery' }, 'year_2026')).toBe(0)
  })

  it.each([
    [12.345, 'pct1', '12.3%'], [3.456, 'x1', '3.5x'], [3.456, 'x2', '3.46x'], [4.25, 'mo', '4.3 mo'], [180.4, 'bps', '180%'], [7.77, undefined, '7.8'],
    [null, 'pct1', '—'], [undefined, 'pct1', '—'], ['abc', 'pct1', '—'],
  ])('a ratio of %s in format %s is written "%s"', async (v, fmt, written) => {
    const w = await open()
    expect(w.vm.fmtRatio(v, fmt)).toBe(written)
  })

  it('"good when up" ratios are green when positive and red when negative', async () => {
    const w = await open()
    expect(w.vm.ratioDetailColor(ratio(w, 'net_margin'), 'year_2026')).toBe('#22c55e')
    const loss = await open({ monthly: { '2026-12': { total_revenue: 100, net_profit: -10 } }, studyMonths: ['2026-12'] })
    expect(loss.vm.ratioDetailColor(ratio(loss, 'net_margin'), 'year_2026')).toBe('#ef4444')
  })

  it('"good when down" ratios are green under their threshold and amber above', async () => {
    const w = await open()
    const r = ratio(w, 'ecl_to_revenue')
    expect(r.goodThreshold).toBe(8)
    expect(w.vm.ratioDetailColor(r, 'year_2026')).toBe('#22c55e')
    const high = await open({ monthly: { '2026-12': { total_revenue: 100, ecl_provision: 20 } }, studyMonths: ['2026-12'] })
    expect(high.vm.ratioDetailColor(ratio(high, 'ecl_to_revenue'), 'year_2026')).toBe('#f59e0b')
  })

  it('the card shows the last year of the study', async () => {
    const w = await open()
    expect(w.vm.ratioCardVal('net_margin')).toBeCloseTo(90 / 420 * 100)
    expect(w.vm.ratioCardVal('nothing')).toBe(0)
  })

  it('the sparkline is tallest for the largest year and never below 10', async () => {
    const w = await open()
    const heights = ['year_2026', 'year_2027'].map((y) => w.vm.ratioSparkHeight('net_margin', y))
    expect(Math.max(...heights)).toBe(100)
    expect(Math.min(...heights)).toBeGreaterThanOrEqual(10)
    expect(w.vm.ratioSparkHeight('nothing', 'year_2026')).toBe(20)
  })
})

describe('the equity injections', () => {
  it('start from what was saved, written with separators', async () => {
    const w = await open({ extraEquityInjections: { '2026-11': 71640300 } })
    expect(w.vm.equityInjections['2026-11']).toBe(71640300)
    expect(w.vm.equityRaw['2026-11']).toBe('71,640,300')
    expect(w.vm.equityRaw['2026-12']).toBe('')
  })

  it('leaving a box turns what was typed into a number and tidies the display', async () => {
    const w = await open()
    w.vm.equityRaw['2026-12'] = '1,250,000 EGP'
    w.vm.onEquityBlur('2026-12')
    expect(w.vm.equityInjections['2026-12']).toBe(1250000)
    expect(w.vm.equityRaw['2026-12']).toBe('1,250,000')
  })

  it('a blank or nonsense entry becomes zero and an empty box', async () => {
    const w = await open()
    w.vm.equityRaw['2026-12'] = 'abc'
    w.vm.onEquityBlur('2026-12')
    expect(w.vm.equityInjections['2026-12']).toBe(0)
    expect(w.vm.equityRaw['2026-12']).toBe('')
  })

  it('clicking into a box shows the plain number so it can be edited', async () => {
    const w = await open({ extraEquityInjections: { '2026-11': 5000 } })
    const event = { target: { value: '', select: () => {} } }
    w.vm.onEquityFocus('2026-11', event)
    expect(w.vm.equityRaw['2026-11']).toBe('5000')
    expect(event.target.value).toBe('5000')
  })

  it('a year\'s injections are added up for the Annual view', async () => {
    const w = await open({ extraEquityInjections: { '2026-11': 100, '2026-12': 50, '2027-01': 7 } })
    expect(w.vm.getEquityAnnual({ year: '2026' })).toBe(150)
    expect(w.vm.getEquityAnnual({ year: '2027' })).toBe(7)
    expect(w.vm.getEquityAnnual({})).toBe(0)
  })

  it('saving sends every injection to the extra-equity address and reports the result', async () => {
    const w = await open({ extraEquityInjections: { '2026-11': 100 } })
    w.vm.saveEquityInjections()
    const [url, body, options] = inertia.router.post.mock.calls[0]
    expect(url).toContain('company.financial-studies.results.extra-equity')
    expect(body.injections['2026-11']).toBe(100)
    expect(options).toMatchObject({ preserveScroll: false, preserveState: false })
    expect(w.vm.equitySaving).toBe(true)
    options.onSuccess()
    expect(w.vm.equitySaveMsg).toBe('✓ Saved')
    expect(w.vm.equitySaving).toBe(false)
  })

  it('says so when saving fails', async () => {
    const w = await open()
    w.vm.saveEquityInjections()
    inertia.router.post.mock.calls[0][2].onError({ x: 'bad' })
    expect(w.vm.equitySaveMsg).toContain('Save failed')
    expect(w.vm.equitySaving).toBe(false)
  })
})

describe('the cash chain (minimum cash and ODA)', () => {
  const m = (extra) => ({ cf_cash_beginning_balance: 1000, cf_net_change: 0, cf_min_cash_balance: 800, oda_beginning_balance: 0, bs_oda: 0, ...extra })
  const chain = async (monthly, equity = {}, months = Object.keys(monthly)) => {
    const w = await open({ studyMonths: months, monthly, extraEquityInjections: equity })
    return w.vm.liveChain
  }

  it('the first month starts from the opening cash', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: 100 }) })
    expect(c.beginBalance['2026-11']).toBe(1000)
    expect(c.cumulative['2026-11']).toBe(1100)
  })

  it('a shortfall below the minimum cash is covered by an extra ODA withdrawal', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: -500 }) })
    expect(c.extraODA['2026-11']).toBe(300)
    expect(c.cumulative['2026-11']).toBe(800)
  })

  it('equity the user enters covers the shortfall first, so less ODA is needed', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: -500 }) }, { '2026-11': 200 })
    expect(c.extraODA['2026-11']).toBe(100)
    expect(c.cumulative['2026-11']).toBe(800)
  })

  it('enough equity needs no ODA at all and keeps the cash above the minimum', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: -500 }) }, { '2026-11': 400 })
    expect(c.extraODA['2026-11']).toBe(0)
    expect(c.cumulative['2026-11']).toBe(900)
  })

  // The ODA outstanding is the one at the start of the month, as the server settles it (fix X2; these used bs_oda)
  it('a surplus above the minimum settles the ODA that is outstanding', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: 500, oda_beginning_balance: 1000, bs_oda: 1000 }) })
    expect(c.cumulative['2026-11']).toBe(800)
    expect(c.extraODA['2026-11']).toBe(0)
  })

  it('a surplus never settles more than the ODA outstanding', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: 500, oda_beginning_balance: 100, bs_oda: 100 }) })
    expect(c.cumulative['2026-11']).toBe(1400)
  })

  // Phase 5 (as Vero): the surplus also repays what the month drew on the ODA for its disbursements. It used to keep
  // that drawdown (paying ODA interest on it while the cash sat in the bank).
  it('the ODA drawn this month for a disbursement is settled from the surplus of the same month, as on the server', async () => {
    // nothing owed at the start of November; 1,000 drawn for a consumer-finance disbursement in November:
    // 1,500 − the minimum 800 = 700 repaid, the cash ends at the minimum
    const c = await chain({ '2026-11': m({ cf_net_change: 500, oda_beginning_balance: 0, consumer_finance_oda_received: 1000, bs_oda: 1000 }) })
    expect(c.cumulative['2026-11']).toBe(800)
    expect(c.extraODA['2026-11']).toBe(0)
  })

  it('an ODA balance that is not a drawdown of the month stays when nothing is owed at the start of it', async () => {
    // the end balance alone (bs_oda) is not owed at the start: the 500 surplus stays in cash
    const c = await chain({ '2026-11': m({ cf_net_change: 500, oda_beginning_balance: 0, bs_oda: 1000 }) })
    expect(c.cumulative['2026-11']).toBe(1500)
  })

  it('the settlement is worked out before the month\'s surplus interest, which the cash then keeps', async () => {
    // flows of 500 and the server's interest of 30 (a net change of 530 with no settlement in it): before the
    // interest the cash is 1,500, so 700 repays part of the ODA of 1,000 and the cash is 800; then the 30 → 830
    const c = await chain({ '2026-11': m({ cf_net_change: 530, cf_surplus_cash_interest: 30, oda_beginning_balance: 1000, bs_oda: 1000 }) })
    expect(c.cumulative['2026-11']).toBe(830)
  })

  it('a surplus with no ODA outstanding stays in cash', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: 500 }) })
    expect(c.cumulative['2026-11']).toBe(1500)
  })

  it('removes the equity and ODA the server already included, so the user\'s figure replaces them', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: 300, cf_extra_equity_injection: 200, cf_extra_oda_withdrawal: 100 }) })
    // pure base = 1000 + 300 - 200 - 100 = 1000 (above the minimum of 800, no ODA outstanding)
    expect(c.cumulative['2026-11']).toBe(1000)
  })

  it('adds back the ODA settlement that the server took out of the net change', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: -100, cf_oda_settlements: -250 }) })
    expect(c.cumulative['2026-11']).toBe(1150)
  })

  it('each month begins with the previous month\'s ending cash', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: -500 }), '2026-12': m({ cf_cash_beginning_balance: 9999, cf_net_change: 100 }) })
    expect(c.cumulative['2026-11']).toBe(800)
    expect(c.beginBalance['2026-12']).toBe(800)
    expect(c.cumulative['2026-12']).toBe(900)
  })

  it('a month with no results resets the chain to zero', async () => {
    const c = await chain({ '2026-11': m({ cf_net_change: 100 }), '2026-12': undefined, '2027-01': m({ cf_cash_beginning_balance: 50, cf_net_change: 10, cf_min_cash_balance: 0 }) }, {}, ['2026-11', '2026-12', '2027-01'])
    expect(c.cumulative['2026-12']).toBe(0)
    expect(c.beginBalance['2027-01']).toBe(0)
    expect(c.cumulative['2027-01']).toBe(10)
  })

  it('the helper getters read the chain and give zero for an unknown month', async () => {
    const w = await open({ studyMonths: ['2026-11'], monthly: { '2026-11': m({ cf_net_change: -500 }) } })
    expect(w.vm.getLiveExtraODA('2026-11')).toBe(300)
    expect(w.vm.getLiveCumulative('2026-11')).toBe(800)
    expect(w.vm.getLiveNetAfterPolicy('2026-11')).toBe(800)
    expect(w.vm.getLiveBeginBalance('2026-11')).toBe(1000)
    expect(w.vm.getLiveCumulative('2099-01')).toBe(0)
  })

  it('follows a change the user types into the equity box straight away', async () => {
    const w = await open({ studyMonths: ['2026-11'], monthly: { '2026-11': m({ cf_net_change: -500 }) } })
    expect(w.vm.getLiveExtraODA('2026-11')).toBe(300)
    w.vm.equityInjections['2026-11'] = 300
    await nextTick()
    expect(w.vm.getLiveExtraODA('2026-11')).toBe(0)
  })
})

describe('which rows appear', () => {
  const keys = (rows) => rows.filter((r) => r.key).map((r) => r.key)

  it('income statement: a Microfinance study has its Setup Fees on their own row', async () => {
    const w = await open({ revenueStreams: ['leasing', 'micro_finance'] })
    expect(keys(w.vm.incomeStatementRows)).toContain('micro_finance_setup_fee_income')
    expect(keys((await open({ revenueStreams: ['leasing'] })).vm.incomeStatementRows)).not.toContain('micro_finance_setup_fee_income')
  })

  it('income statement: Securitization adds its gain or loss line but is not a stream detail', async () => {
    const w = await open({ revenueStreams: ['leasing', 'securitization'] })
    expect(keys(w.vm.incomeStatementRows)).toContain('securitization_profit_loss')
    expect(keys(w.vm.incomeStatementRows)).not.toContain('securitization_accrued_revenue')
    expect(keys((await open()).vm.incomeStatementRows)).not.toContain('securitization_profit_loss')
  })

  it('income statement: shows one detail row per stream under each group', async () => {
    const w = await open({ revenueStreams: ['leasing', 'sukuk'] })
    expect(keys(w.vm.incomeStatementRows)).toEqual(expect.arrayContaining(['leasing_accrued_revenue', 'sukuk_accrued_revenue', 'leasing_admin_fee_income', 'sukuk_bank_funding_cost']))
  })

  // round 3: consumer finance draws its ODA share on the study's ODA, whose interest is the group total; its own line
  // showed a schedule at the page's rate, so the lines did not add up to the total
  it('income statement: the ODA funding cost has no consumer finance line', async () => {
    const w = await open({ revenueStreams: ['micro_finance', 'consumer_finance'] })
    expect(w.vm.incomeStatementRows.find((r) => r.totalKey === 'oda_funding_cost')).toBeTruthy()
    expect(keys(w.vm.incomeStatementRows)).toContain('micro_finance_oda_funding_cost')
    expect(keys(w.vm.incomeStatementRows)).not.toContain('consumer_finance_oda_funding_cost')
    // the group itself stays when consumer finance or sukuk is the only stream drawing on the ODA (its total is in Gross Profit)
    for (const only of [['consumer_finance'], ['sukuk']]) {
      const page = await open({ revenueStreams: only })
      expect(page.vm.incomeStatementRows.find((r) => r.totalKey === 'oda_funding_cost')).toBeTruthy()
    }
  })

  // round 3 (the user's decision): a sukuk bought and repaid is an investing cash flow; its custody fee is a cost
  it('sukuk bought: purchase and maturity are investing, the custody fee a cost of service', async () => {
    const w = await open({ revenueStreams: ['sukuk'] })
    expect(keys(w.vm.cashFlowRows)).toEqual(expect.arrayContaining(['cf_sukuk_purchase', 'cf_sukuk_matured', 'cf_sukuk_custody_fee_paid', 'cf_oda_received_sukuk']))
    expect(keys(w.vm.cashFlowRows)).not.toContain('cf_disbursement_sukuk')
    expect(w.vm.cashFlowRows.find((r) => r.key === 'cf_sukuk_purchase')).toMatchObject({ cfSection: 'investing' })
    expect(keys(w.vm.incomeStatementRows)).toContain('sukuk_custody_fee')
    expect(keys((await open()).vm.cashFlowRows)).not.toContain('cf_sukuk_purchase')
  })

  it('income statement: has Total Revenue as a total line', async () => {
    const w = await open()
    expect(w.vm.incomeStatementRows.find((r) => r.key === 'total_revenue')).toMatchObject({ isTotal: true })
  })

  it('balance sheet: shows the four profit distribution payables', async () => {
    const w = await open()
    expect(keys(w.vm.balanceSheetRows)).toEqual(expect.arrayContaining(['bs_employee_profit_share_payable', 'bs_shareholders_first_div_payable', 'bs_board_profit_share_payable', 'bs_shareholders_div_payable', 'bs_check']))
  })

  it('cash flow: shows the four profit distribution payments as outflows', async () => {
    const w = await open()
    for (const k of ['cf_employee_profit_share_paid', 'cf_shareholders_first_div_paid', 'cf_board_profit_share_paid', 'cf_shareholders_div_paid']) {
      expect(w.vm.cashFlowRows.find((r) => r.key === k)).toMatchObject({ isOutflow: true })
    }
  })

  it('cash flow: has the three minimum cash parts', async () => {
    const w = await open()
    expect(keys(w.vm.cashFlowRows)).toEqual(expect.arrayContaining(['cf_min_cash_balance']))
  })
})

describe('the toggles', () => {
  it('a group of streams opens and closes', async () => {
    const w = await open()
    w.vm.toggleGroup('interest_income')
    expect(w.vm.expandedGroups.interest_income).toBe(true)
    w.vm.toggleGroup('interest_income')
    expect(w.vm.expandedGroups.interest_income).toBe(false)
  })

  it('Expand All opens every group and Collapse All closes them', async () => {
    const w = await open()
    expect(Object.keys(w.vm.expandedGroups).length).toBeGreaterThan(0)
    await button(w, 'Expand All').trigger('click')
    expect(Object.values(w.vm.expandedGroups).every(Boolean)).toBe(true)
    await button(w, 'Collapse All').trigger('click')
    expect(Object.values(w.vm.expandedGroups).some(Boolean)).toBe(false)
  })

  it('the cash flow sections all start open', async () => {
    const w = await open()
    expect(w.vm.cfSectionOpen).toEqual({ operating: true, investing: true, financing: true, policy: true })
  })
})

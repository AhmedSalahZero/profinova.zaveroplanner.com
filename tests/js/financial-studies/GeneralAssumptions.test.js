// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the General Assumptions page
//  Location: tests/js/financial-studies/GeneralAssumptions.test.js
//
//  Study years and months, the CBE / bank-margin rows that appear for each
//  product, Net CBE = corridor + changes, yearly averages, fill-across,
//  standard values, restoring saved values, what is sent on Save (and Save &
//  Next), and the write-up summary table.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'

const PAGE = 'FinancialStudies/GeneralAssumptions.vue'
const STUDY = { id: 6, name: 'Plan', study_start_date: '2026-01-01', duration_years: 2 }
const open = (props = {}) => openPage(PAGE, { props: { company: { id: 4, name: 'Nile' }, study: STUDY, products: ['leasing'], existingAssumptions: {}, existingWriteup: {}, ...props } })

beforeEach(() => resetInertia())

describe('the study timeline', () => {
  // Rule changed (round 3, the user's decision, as Vero): a study ends in December of its last year. July 2026 for 3
  // years runs to December 2029: 6 + 12 + 12 + 12 = 42 months over 4 calendar years (it was 36 months, to June 2029,
  // shown as 3 study years [2026, 2027, 2028]).
  it('lists the calendar years of the study', async () => {
    const w = await open({ study: { ...STUDY, duration_years: 3, study_start_date: '2026-07-01' } })
    expect(w.vm.studyYears).toEqual([2026, 2027, 2028, 2029])
    expect(w.vm.totalMonths).toBe(42)
  })

  it('labels the twelve months of a year', async () => {
    const w = await open()
    const m = w.vm.monthsForYear(2027)
    expect(m).toHaveLength(12)
    expect(m[0]).toBe("Jan'2027")
    expect(m[11]).toBe("Dec'2027")
  })

  // Rule changed (round 3): the grid runs in calendar years, as Vero's. A July 2026 study of 2 years (to December
  // 2028): 2026 shows July to December, 2027 January to December (study month 6 is still January 2027, as in the
  // results). It used to show 12-month study years: Jul'2026 … Jun'2027 under 2026, Jul'2027 … under 2027.
  it('labels a study that starts in July from July: month 6 is January of the next year, as in the results', async () => {
    const w = await open({ study: { ...STUDY, study_start_date: '2026-07-01' } })
    const m = w.vm.monthsForYear(2026)
    expect(m).toHaveLength(6)
    expect(m[0]).toBe("Jul'2026")
    expect(m[5]).toBe("Dec'2026")
    expect(w.vm.monthsForYear(2027)[0]).toBe("Jan'2027")
    expect(w.vm.monthsForYear(2027)).toHaveLength(12)
    expect(w.vm.idx(1, 0)).toBe(6)          // January 2027 is study month 6
    expect(w.vm.totalMonths).toBe(30)       // July 2026 to December 2028
  })

  it('has one value per month for every monthly row', async () => {
    const w = await open()
    expect(w.vm.form.cbe.cbe_corridor).toHaveLength(24)
    expect(w.vm.form.cash.fixed).toHaveLength(24)
    expect(w.vm.form.profit.employee_share).toHaveLength(2)
  })
})

describe('the standard values', () => {
  it('start at 22% corridor, no changes, the standard bank margins, 16% credit interest and a fixed cash of 1,000,000', async () => {
    const w = await open()
    const c = w.vm.form.cbe
    expect([c.cbe_corridor[0], c.cbe_changes[0], c.margin_leasing[0], c.margin_direct_factoring[0], c.margin_ijara_mortgage[0], c.odas_margin[0], c.credit_interest[0]]).toEqual([22, 0, 2, 2.5, 3, 2.75, 16])
    expect(w.vm.form.cash.fixed[0]).toBe(1000000)
    expect(w.vm.form.cash.disbursement_of).toBe('next_1')
  })

  it('profit sharing starts at zero, paid in cash, with a 50 / 50 mix when mixed', async () => {
    const w = await open()
    const p = w.vm.form.profit
    expect([p.employee_share[0], p.bod_share[0], p.first_dividend[0], p.dividend_payout[0], p.dividend_type[0], p.mixed_cash_pct[0], p.mixed_shares_pct[0]]).toEqual([0, 0, 0, 0, 'cash', 50, 50])
  })
})

describe('restoring a saved study', () => {
  it('uses the saved month values when there is one for every month', async () => {
    const saved = Array.from({ length: 24 }, (_, i) => 20 + i)
    const w = await open({ existingAssumptions: { cbe_corridor: saved } })
    expect(w.vm.form.cbe.cbe_corridor[0]).toBe(20)
    expect(w.vm.form.cbe.cbe_corridor[23]).toBe(43)
  })

  // Client complaint: "editing the CBE corridor does not keep the old data". The page used to throw a saved row
  // away (back to 22%) whenever its length differed from the study's, e.g. after the study was made longer, and
  // the next Save stored the standard values. Saved months are kept now; new months take the last saved rate.
  it('keeps the saved months when the study was made longer, and fills the new months with the last saved rate', async () => {
    const saved = Array.from({ length: 12 }, (_, i) => (i < 6 ? 27.25 : 26.25))   // a one-year study, now two years
    const w = await open({ existingAssumptions: { cbe_corridor: saved, margin_leasing: [3, 3, 3] } })
    expect(w.vm.form.cbe.cbe_corridor).toHaveLength(24)
    expect(w.vm.form.cbe.cbe_corridor[0]).toBe(27.25)
    expect(w.vm.form.cbe.cbe_corridor[11]).toBe(26.25)
    expect(w.vm.form.cbe.cbe_corridor[12]).toBe(26.25)
    expect(w.vm.form.cbe.cbe_corridor[23]).toBe(26.25)
    expect(w.vm.form.cbe.margin_leasing[23]).toBe(3)
  })

  it('keeps the first saved months when the study was made shorter', async () => {
    const saved = Array.from({ length: 36 }, (_, i) => 20 + i)
    const w = await open({ existingAssumptions: { cbe_corridor: saved } })
    expect(w.vm.form.cbe.cbe_corridor).toEqual(saved.slice(0, 24))
  })

  it('keeps a saved 0 as 0 and uses the standard only for a row that was never saved', async () => {
    const w = await open({ existingAssumptions: { credit_interest: Array.from({ length: 24 }, () => 0) } })
    expect(w.vm.form.cbe.credit_interest[0]).toBe(0)
    expect(w.vm.form.cbe.odas_margin[0]).toBe(2.75)
  })

  it('keeps the yearly rows when the study gained a year', async () => {
    const w = await open({ existingAssumptions: { profit_employee_share: [10], profit_dividend_type: ['shares'] } })
    expect(w.vm.form.profit.employee_share).toEqual([10, 10])
    expect(w.vm.form.profit.dividend_type).toEqual(['shares', 'shares'])
  })

  it('reads saved text numbers as numbers', async () => {
    const saved = Array.from({ length: 24 }, () => '25.5')
    const w = await open({ existingAssumptions: { cbe_corridor: saved } })
    expect(w.vm.form.cbe.cbe_corridor[0]).toBe(25.5)
  })

  it('restores the yearly profit shares and the reserve rates', async () => {
    const w = await open({ existingAssumptions: { reserve: { legal_reserve_rate: 5, max_legal_reserve: 50, fra_reserve_rate: 2, max_fra_reserve: 10 }, profit_employee_share: [10, 12], profit_dividend_type: ['cash', 'shares'] } })
    expect(w.vm.form.reserve).toEqual({ legal_reserve_rate: 5, max_legal_reserve: 50, fra_reserve_rate: 2, max_fra_reserve: 10 })
    expect(w.vm.form.profit.employee_share).toEqual([10, 12])
    expect(w.vm.form.profit.dividend_type).toEqual(['cash', 'shares'])
  })

  it('restores the minimum cash settings', async () => {
    const w = await open({ existingAssumptions: { cash: { disbursement_of: 'next_3', costs_of: 'next_2' } } })
    expect(w.vm.form.cash).toMatchObject({ disbursement_of: 'next_3', costs_of: 'next_2' })
  })

  it('restores the written text and language', async () => {
    const w = await open({ existingWriteup: { text: 'Our assumptions', lang: 'ar' } })
    expect(w.vm.writeupText).toBe('Our assumptions')
    expect(w.vm.writeupLang).toBe('ar')
  })
})

describe('which cost-of-funds rows appear', () => {
  const keys = async (products) => (await open({ products })).vm.cbeRows.map((r) => r.key)

  it('always has the corridor, the changes, the net corridor, ODA margin and credit interest', async () => {
    expect(await keys([])).toEqual(['cbe_corridor', 'cbe_changes', 'net_cbe', 'odas_margin', 'credit_interest'])
  })

  it('adds one separate margin row for each product the study uses', async () => {
    expect(await keys(['leasing', 'direct_factoring'])).toEqual(['cbe_corridor', 'cbe_changes', 'net_cbe', 'margin_leasing', 'margin_direct_factoring', 'odas_margin', 'credit_interest'])
  })

  it('knows every product', async () => {
    const all = ['leasing', 'direct_factoring', 'reverse_factoring', 'ijara_mortgage', 'portfolio_mortgage', 'micro_finance', 'consumer_finance', 'sukuk', 'securitization']
    const k = await keys(all)
    for (const m of ['margin_leasing', 'margin_direct_factoring', 'margin_reverse_factoring', 'margin_ijara_mortgage', 'margin_portfolio_mortgage', 'margin_micro', 'margin_consumer', 'margin_sukuk', 'margin_securitization']) expect(k).toContain(m)
  })

  it('Sukuk adds both a purchase margin and an issuance distribution margin', async () => {
    const k = await keys(['sukuk'])
    expect(k).toContain('margin_sukuk')
    expect(k).toContain('margin_sukuk_issuance')
  })

  it('only the Net CBE row is calculated, never typed', async () => {
    const w = await open({ products: ['leasing'] })
    expect(w.vm.cbeRows.filter((r) => r.computed).map((r) => r.key)).toEqual(['net_cbe'])
  })
})

describe('the CBE calculations', () => {
  it('Net CBE for a month is the corridor plus the change', async () => {
    const w = await open()
    w.vm.form.cbe.cbe_corridor[3] = 24
    w.vm.form.cbe.cbe_changes[3] = 1.5
    expect(w.vm.computedCBE(0, 3)).toBe(25.5)
  })

  it('finds the right month in the second year', async () => {
    const w = await open()
    w.vm.form.cbe.cbe_corridor[12 + 2] = 19
    w.vm.form.cbe.cbe_changes[12 + 2] = -1
    expect(w.vm.computedCBE(1, 2)).toBe(18)
  })

  it('treats blank or text as zero', async () => {
    const w = await open()
    w.vm.form.cbe.cbe_corridor[0] = ''
    w.vm.form.cbe.cbe_changes[0] = 'abc'
    expect(w.vm.computedCBE(0, 0)).toBe(0)
  })

  it('the yearly average is the mean of the twelve months', async () => {
    const w = await open()
    for (let m = 0; m < 12; m++) { w.vm.form.cbe.cbe_corridor[m] = m < 6 ? 20 : 24; w.vm.form.cbe.cbe_changes[m] = 0 }
    expect(w.vm.avgComputedCBE(0)).toBe(22)
    expect(w.vm.yearAvg('cbe', 'cbe_corridor', 0)).toBe(22)
  })

  it('a row that does not exist averages to zero', async () => {
    const w = await open()
    expect(w.vm.yearAvg('cbe', 'no_such_row', 0)).toBe(0)
  })

  it('writes a percentage with two decimals', async () => {
    const w = await open()
    expect(w.vm.fmtPct(22)).toBe('22.00%')
    expect(w.vm.fmtPct('abc')).toBe('0.00%')
  })
})

describe('typing amounts', () => {
  it('shows an amount with thousands separators and nothing for zero', async () => {
    const w = await open()
    expect(w.vm.fmtFixed('1000000')).toBe('1,000,000')
    expect(w.vm.fmtFixed('1,250,000')).toBe('1,250,000')
    expect(w.vm.fmtFixed(0)).toBe('')
    expect(w.vm.fmtFixed('abc')).toBe('')
  })

  it('reads typed amounts back as numbers', async () => {
    const w = await open()
    expect(w.vm.parseRaw('1,250,000')).toBe(1250000)
    expect(w.vm.parseRaw('')).toBe(0)
  })
})

describe('fill across', () => {
  it('copies a month to all the months after it', async () => {
    const w = await open()
    w.vm.form.cbe.cbe_corridor[5] = 27
    w.vm.fillMonthsFrom('cbe', 'cbe_corridor', 5)
    expect(w.vm.form.cbe.cbe_corridor.slice(4, 8)).toEqual([22, 27, 27, 27])
    expect(w.vm.form.cbe.cbe_corridor[23]).toBe(27)
  })

  it('copies a year to the later years', async () => {
    const w = await open({ study: { ...STUDY, duration_years: 3 } })
    w.vm.form.profit.employee_share[0] = 10
    w.vm.fillAcross('profit', 'employee_share', 0)
    expect(w.vm.form.profit.employee_share).toEqual([10, 10, 10])
  })

  it('does not touch the months before the starting one', async () => {
    const w = await open()
    w.vm.form.cash.fixed[10] = 5
    w.vm.fillMonthsFrom('cash', 'fixed', 10)
    expect(w.vm.form.cash.fixed[9]).toBe(1000000)
  })
})

describe('Save', () => {
  const save = async (button = 'save', props = {}) => {
    const w = await open(props)
    w.vm.submitForm(button)
    const [url, body, options] = inertia.router.post.mock.calls[0]
    return { w, url, body, options }
  }

  it('posts to the general assumptions address of the study', async () => {
    const { url } = await save()
    expect(url).toBe('/companies/4/financial-studies/6/general-assumptions')
  })

  it('sends every row as a list, marks the step complete and carries the button', async () => {
    const { body } = await save('save')
    expect(body.submit_button).toBe('save')
    const a = body.assumptions
    expect(a.general_assumptions_complete).toBe(true)
    expect(a.cbe_corridor).toHaveLength(24)
    expect(a.profit_employee_share).toHaveLength(2)
    expect(a.cash_fixed[0]).toBe(1000000)
    expect(a.cash).toEqual({ disbursement_of: 'next_1', costs_of: 'next_1' })
    expect(a.margin_sukuk_issuance).toHaveLength(24)
  })

  it('sends the write-up text and language', async () => {
    const { body } = await save('save', { existingWriteup: { text: 'Notes', lang: 'ar' } })
    expect(body.assumptions.writeup).toEqual({ text: 'Notes', lang: 'ar' })
  })

  it('sends what the user changed', async () => {
    const w = await open()
    w.vm.form.cbe.cbe_corridor[0] = 30
    w.vm.form.reserve.legal_reserve_rate = 5
    w.vm.submitForm('save')
    const a = inertia.router.post.mock.calls[0][1].assumptions
    expect(a.cbe_corridor[0]).toBe(30)
    expect(a.reserve.legal_reserve_rate).toBe(5)
  })

  it('keeps the scroll position for Save but not for Save & Next', async () => {
    expect((await save('save')).options.preserveScroll).toBe(true)
    inertia.router.post.mockReset()
    expect((await save('next')).options.preserveScroll).toBe(false)
  })

  it('shows the busy state until the server answers', async () => {
    const { w, options } = await save()
    expect(w.vm.saving).toBe(true)
    options.onFinish()
    expect(w.vm.saving).toBe(false)
  })

  it('stops being busy after an error', async () => {
    const { w, options } = await save()
    options.onError()
    expect(w.vm.saving).toBe(false)
  })
})

describe('the write-up summary', () => {
  const rows = async (props) => (await open(props)).vm.writeupSummaryRows
  const row = (list, item) => list.find((r) => r.item === item)

  it('starts with the reserve rates and their caps', async () => {
    const list = await rows({ existingAssumptions: { reserve: { legal_reserve_rate: 5, max_legal_reserve: 50, fra_reserve_rate: 1, max_fra_reserve: 10 } } })
    expect(row(list, 'Legal Reserve Rate')).toMatchObject({ value: '5%', note: 'Max 50%' })
    expect(row(list, 'FRA Reserve Rate')).toMatchObject({ value: '1%', note: 'Max 10%' })
  })

  it('shows the first year of profit distribution', async () => {
    const list = await rows({ existingAssumptions: { profit_employee_share: [10, 12], profit_dividend_payout: [40, 40], profit_dividend_type: ['cash', 'shares'] } })
    expect(list.some((r) => r.item === '— Profit Distribution (Y2026)')).toBe(true)
    expect(row(list, 'Employee Share').value).toBe('10%')
    expect(row(list, 'Dividend Payout')).toMatchObject({ value: '40%', note: 'Cash' })
  })

  it('works out the Net CBE rate of month 1', async () => {
    const list = await rows({ existingAssumptions: { cbe_corridor: Array(24).fill(24), cbe_changes: Array(24).fill(1) } })
    expect(row(list, 'Net CBE Rate')).toMatchObject({ value: '25%', note: 'Corridor + Changes' })
  })

  it('lists a margin row for each active product', async () => {
    const list = await rows({ products: ['leasing', 'direct_factoring'] })
    expect(row(list, 'Leasing MTLs Margin').value).toBe('2%')
    expect(row(list, 'Direct Factoring MTLs Margin').value).toBe('2.5%')
  })

  it('lists the margin of Microfinance and Consumer Finance when the study uses them', async () => {
    const list = await rows({ products: ['micro_finance', 'consumer_finance'] })
    expect(row(list, 'Microfinance MTLs Margin')).toBeTruthy()
    expect(row(list, 'Consumer Finance MTLs Margin')).toBeTruthy()
  })

  it('shows the minimum cash settings of month 1', async () => {
    const list = await rows({ existingAssumptions: { cash: { disbursement_of: 'next_3', costs_of: 'next_2' } } })
    expect(row(list, '% of Disbursement').note).toBe('Next 3 Months')
    expect(row(list, '% of Costs').note).toBe('Next 2 Months')
    expect(row(list, 'Fixed Amount').value).toBe('1,000,000')
  })

  it('names the minimum cash period with the words of its drop-down, and a dash when it is unknown', async () => {
    const w = await open()
    expect(row(w.vm.writeupSummaryRows, '% of Disbursement').note).toBe('Next Month')
    const select = w.findAll('select').find((s) => s.element.value === 'next_1')
    expect(select.findAll('option').map((o) => [o.attributes('value'), o.text()])).toEqual([
      ['next_1', 'Next Month'], ['next_2', 'Next 2 Months'], ['next_3', 'Next 3 Months'],
    ])
    w.vm.form.cash.costs_of = 'next_9'
    expect(row(w.vm.writeupSummaryRows, '% of Costs').note).toBe('—')
  })

  it('shows a dash for an empty percentage', async () => {
    const w = await open()
    w.vm.form.reserve.legal_reserve_rate = ''
    expect(row(w.vm.writeupSummaryRows, 'Legal Reserve Rate').value).toBe('—')
  })

  it('has a coloured pill for each active product, including Microfinance and Consumer Finance', async () => {
    const w = await open({ products: ['leasing', 'micro_finance', 'consumer_finance', 'sukuk'] })
    expect(w.vm.writeupSummaryPills.map((p) => p.label)).toEqual(['Leasing', 'Microfinance', 'Consumer Finance', 'Sukuk'])
  })

  it('has no pills for unknown products', async () => {
    const w = await open({ products: ['mystery'] })
    expect(w.vm.writeupSummaryPills).toEqual([])
  })
})

describe('messages', () => {
  it('shows the success message the server flashes after saving', async () => {
    inertia.page.props.flash = { success: 'Assumptions saved.' }
    const w = await open()
    expect(w.vm.flashSuccess).toBe('Assumptions saved.')
    expect(text(w)).toContain('Assumptions saved.')
    delete inertia.page.props.flash
  })
})

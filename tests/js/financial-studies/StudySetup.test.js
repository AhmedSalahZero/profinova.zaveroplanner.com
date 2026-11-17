// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the study Setup form (Create / Edit)
//  Location: tests/js/financial-studies/StudySetup.test.js
//
//  Annual vs multi-year, the end date calculator, the valuation weights
//  (the DCF weight is what the three multiples leave out of 100%), clearing
//  the discount-rate fields for short studies, which Microfinance branches are
//  eligible, what is restored when editing, and what is sent on Save.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'

const PAGE = 'FinancialStudies/Create.vue'
const BRANCHES = [
  { id: 1, name: 'Cairo', start_date: '2024-01-01' },
  { id: 2, name: 'Alex', start_date: '2026-09-01' },
  { id: 3, name: 'Giza', start_date: null },
]
const open = (props = {}) => openPage(PAGE, { props: { company: { id: 4, name: 'Nile' }, branches: BRANCHES, study: null, ...props } })
const form = () => inertia.forms.at(-1)
const set = async (patch) => { Object.assign(form(), patch); await nextTick() }

beforeEach(() => resetInertia())

describe('annual and multi-year', () => {
  it('a plan is annual unless it says otherwise', async () => {
    const w = await open()
    expect(w.vm.isAnnual).toBe(true)
    expect(form().study_type).toBe('annual')
  })

  it('an annual plan always lasts one year', async () => {
    await open()
    expect(form().duration_years).toBe(1)
  })

  it('a multi-year plan starts with no duration chosen', async () => {
    const w = await open({ study_type: 'multiyear' })
    expect(w.vm.isAnnual).toBe(false)
    expect(form().duration_years).toBe('')
  })

  it('the type of a saved study wins over the one passed in', async () => {
    const w = await open({ study: { id: 9, name: 'S', study_type: 'multiyear', duration_years: 3 }, study_type: 'annual' })
    expect(w.vm.isAnnual).toBe(false)
    expect(form().study_type).toBe('multiyear')
  })
})

describe('the end date', () => {
  it('is empty until a start month and duration are set', async () => {
    const w = await open({ study_type: 'multiyear' })
    expect(w.vm.computedEndDate).toBe('')
  })

  it('a one year plan starting in January ends in December of the same year', async () => {
    const w = await open()
    await set({ start_date: '2026-01' })
    expect(w.vm.computedEndDate).toBe('December 2026')
  })

  it('a three year study starting in January ends in December of the third year', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ start_date: '2026-01', duration_years: 3 })
    expect(w.vm.computedEndDate).toBe('December 2028')
  })

  // Rule changed (round 3, the user's decision, as Vero): a study ends in December of its last year. July 2026 for 2
  // years ends in December 2028 (30 months); it ended in June 2028 (24 months).
  it('a study starting in July ends in December of its last year', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ start_date: '2026-07', duration_years: 2 })
    expect(w.vm.computedEndDate).toBe('December 2028')
  })

  it('follows a change of duration', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ start_date: '2026-01', duration_years: 3 })
    await set({ duration_years: 5 })
    expect(w.vm.computedEndDate).toBe('December 2030')
  })

  // Rule changed (round 3): December 2026 for 1 year runs to December 2027 (13 months); it ended in November 2027.
  it('a study that starts in December runs to December of the next year', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ start_date: '2026-12', duration_years: 1 })
    expect(w.vm.computedEndDate).toBe('December 2027')
  })
})

describe('the valuation weights', () => {
  it('start at 33 / 34 / 33 and leave nothing for the DCF', async () => {
    const w = await open()
    expect(w.vm.totalWeight).toBe(100)
    expect(w.vm.dcfWeight).toBe(0)
    expect(w.vm.weightsValid).toBe(true)
  })

  it('give the DCF whatever the three multiples leave out of 100%', async () => {
    const w = await open()
    await set({ revenues_multiplier_weight: 20, ebitda_multiplier_weight: 20, equity_multiplier_weight: 20 })
    expect(w.vm.totalWeight).toBe(60)
    expect(w.vm.dcfWeight).toBe(40)
  })

  it('read typed text as numbers and blanks as zero', async () => {
    const w = await open()
    await set({ revenues_multiplier_weight: '25', ebitda_multiplier_weight: '', equity_multiplier_weight: null })
    expect(w.vm.totalWeight).toBe(25)
    expect(w.vm.dcfWeight).toBe(75)
  })

  it('are invalid above 100% and then the DCF gets nothing, never a negative', async () => {
    const w = await open()
    await set({ revenues_multiplier_weight: 50, ebitda_multiplier_weight: 40, equity_multiplier_weight: 30 })
    expect(w.vm.weightsValid).toBe(false)
    expect(w.vm.dcfWeight).toBe(0)
  })

  it('exactly 100% is valid', async () => {
    const w = await open()
    await set({ revenues_multiplier_weight: 40, ebitda_multiplier_weight: 40, equity_multiplier_weight: 20 })
    expect(w.vm.weightsValid).toBe(true)
  })
})

describe('the discount rates', () => {
  it('start at 20% cost of equity and 4% growth, and tax at 22.5%', async () => {
    await open({ study_type: 'multiyear' })
    expect(form()).toMatchObject({ cost_of_equity_pct: 20, perpetual_growth_rate_pct: 4, corporate_tax_rate: 22.5, salary_tax_rate: 10, social_insurance_rate: 26 })
  })

  it('are cleared for a study of two years or less, where no DCF is made', async () => {
    await open({ study_type: 'multiyear' })
    await set({ duration_years: 2 })
    expect(form().cost_of_equity_pct).toBe('')
    expect(form().perpetual_growth_rate_pct).toBe('')
  })

  it('are kept for a study of three years or more', async () => {
    await open({ study_type: 'multiyear' })
    await set({ duration_years: 3 })
    expect(form().cost_of_equity_pct).toBe(20)
  })
})

describe('Microfinance branches', () => {
  it('only the branches opened before the study starts are eligible', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ start_date: '2026-01' })
    expect(w.vm.eligibleBranches.map((b) => b.id)).toEqual([1, 3])
    await set({ start_date: '2027-01' })
    expect(w.vm.eligibleBranches.map((b) => b.id)).toEqual([1, 2, 3])
  })

  it('a branch opening in the study\'s first month is not yet eligible', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ start_date: '2026-09' })
    expect(w.vm.eligibleBranches.map((b) => b.id)).toEqual([1, 3])
  })

  it('without a start date every branch is offered', async () => {
    const w = await open({ study_type: 'multiyear' })
    expect(w.vm.eligibleBranches).toHaveLength(3)
  })

  it('choosing By Branch ticks every eligible branch', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ start_date: '2026-01', micro_mode: 'by_branch' })
    expect(form().micro_branches).toEqual([1, 3])
  })

  it('choosing By Branch keeps a choice that was already made', async () => {
    await open({ study_type: 'multiyear' })
    await set({ micro_branches: [3] })
    await set({ micro_mode: 'by_branch' })
    expect(form().micro_branches).toEqual([3])
  })

  it('moving the start date drops branches that are no longer eligible', async () => {
    await open({ study_type: 'multiyear' })
    await set({ start_date: '2027-01', micro_mode: 'by_branch' })
    expect(form().micro_branches).toEqual([1, 2, 3])
    await set({ start_date: '2026-01' })
    expect(form().micro_branches).toEqual([1, 3])
  })

  it('writes a branch opening date, or N/A', async () => {
    const w = await open()
    expect(w.vm.formatBranchDate('2024-03-15')).toMatch(/Mar 2024/)
    expect(w.vm.formatBranchDate(null)).toBe('N/A')
  })
})

describe('editing a saved study', () => {
  const study = {
    id: 12, name: 'Plan 2026', study_type: 'multiyear', study_currency: 'USD', study_start_date: '2026-03-01', duration_years: 3, corporate_tax_rate: 25, perpetual_growth_rate_pct: 3,
    general_assumptions: JSON.stringify({ salary_tax_rate: 12, revenues_multiplier: 2.5, cost_of_equity_pct: 18, micro_mode: 'by_branch', micro_branches: [1], intro_paragraph: 'Hello' }),
    products: JSON.stringify(['leasing', 'sukuk']),
  }

  it('opens with the saved details', async () => {
    await open({ study })
    expect(form()).toMatchObject({ name: 'Plan 2026', study_currency: 'USD', start_date: '2026-03', duration_years: 3, corporate_tax_rate: 25, perpetual_growth_rate_pct: 3 })
  })

  it('opens with the saved assumptions, and standard values for what was never saved', async () => {
    await open({ study })
    expect(form()).toMatchObject({ salary_tax_rate: 12, social_insurance_rate: 26, revenues_multiplier: 2.5, ebitda_multiplier: 7, cost_of_equity_pct: 18, micro_mode: 'by_branch', micro_branches: [1], intro_paragraph: 'Hello' })
  })

  it('opens with the saved revenue streams', async () => {
    await open({ study })
    expect(form().revenue_streams).toEqual(['leasing', 'sukuk'])
  })

  it('does not break on saved text that is not valid', async () => {
    const w = await open({ study: { ...study, general_assumptions: '{not json', products: 'oops' } })
    expect(form()).toMatchObject({ salary_tax_rate: 10, revenues_multiplier: 3 })
    expect(form().revenue_streams).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('treats saved products that are not a list as none', async () => {
    await open({ study: { ...study, products: JSON.stringify({ a: 1 }) } })
    expect(form().revenue_streams).toEqual([])
  })
})

describe('Save', () => {
  it('a new study is posted to the company\'s studies address', async () => {
    const w = await open()
    w.vm.submitForm('save')
    const [url, options] = form().post.mock.calls[0]
    expect(url).toBe('/companies/4/financial-studies')
    expect(options.preserveScroll).toBe(true)
  })

  it('an existing study is put to its own address', async () => {
    const w = await open({ study: { id: 12, name: 'Plan', study_type: 'annual' } })
    w.vm.submitForm('save')
    expect(form().put.mock.calls[0][0]).toBe('/companies/4/financial-studies/12')
    expect(form().post).not.toHaveBeenCalled()
  })

  it('tells the server which button was pressed', async () => {
    const w = await open()
    w.vm.submitForm('save_next')
    expect(form().submit_button).toBe('save_next')
  })

  it('always sends the DCF weight worked out from the other three', async () => {
    const w = await open({ study_type: 'multiyear' })
    await set({ revenues_multiplier_weight: 20, ebitda_multiplier_weight: 20, equity_multiplier_weight: 20 })
    w.vm.submitForm('save')
    expect(form().dcf_weight).toBe(40)
  })

  it('shows the server errors and stops the busy state', async () => {
    const w = await open()
    w.vm.submitForm('save')
    expect(w.vm.processing).toBe(true)
    form().post.mock.calls[0][1].onError({ name: 'The name is required.' })
    await nextTick()
    expect(w.vm.processing).toBe(false)
    expect(w.vm.hasErrors).toBe(true)
    expect(text(w)).toContain('The name is required.')
  })

  it('clears old errors when saving again', async () => {
    const w = await open()
    w.vm.errors = { name: 'old' }
    w.vm.submitForm('save')
    expect(w.vm.errors).toEqual({})
  })

  it('stops the busy state when the save finishes', async () => {
    const w = await open()
    w.vm.submitForm('save')
    form().post.mock.calls[0][1].onFinish()
    expect(w.vm.processing).toBe(false)
  })
})

describe('what the form offers', () => {
  it('has the eight non-micro streams and the three Microfinance modes', async () => {
    const w = await open()
    expect(w.vm.nonMicroStreams.map((s) => s.key)).toEqual(['leasing', 'direct_factoring', 'reverse_factoring', 'ijara_mortgage', 'portfolio_mortgage', 'consumer_finance', 'sukuk', 'securitization'])
    expect(w.vm.microModes.map((m) => m.value)).toEqual(['all_branches', 'by_branch', 'by_category'])
  })

  it('has the three valuation multiples with a weight each', async () => {
    const w = await open()
    expect(w.vm.multipliers.map((m) => m.key)).toEqual(['revenues_multiplier', 'ebitda_multiplier', 'equity_multiplier'])
    expect(w.vm.multipliers.every((m) => m.weightKey === `${m.key}_weight`)).toBe(true)
  })

  it('shows the error colour only for a field with an error', async () => {
    const w = await open()
    expect(w.vm.ic(true)).toContain('border-red-500')
    expect(w.vm.ic(false)).toContain('border-slate-600')
  })
})

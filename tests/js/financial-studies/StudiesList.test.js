// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Financial Studies list
//  Location: tests/js/financial-studies/StudiesList.test.js
//
//  Annual / multi-year tabs, grouping by year (newest first), the 8-step
//  progress of each study, the "ready to start" checks from Company Settings,
//  the active dashboard study (one per company), copy, delete (type DELETE)
//  and the Continue links on a study card.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi, afterEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'

const S = (id, name, type, extra = {}) => ({
  id, name, study_type: type, study_start_date: '2026-01-01', created_at: '2026-01-01', updated_at: '2026-01-01',
  is_dashboard_study: false, revenue_streams: ['leasing'], has_general_assumptions: false, has_projection: false, has_manpower: false,
  has_expenses: false, has_fixed_assets: false, has_opening_balance: false, has_results: false, ...extra,
})
const READY = { has_manpower: true, has_expenses: true, has_fixed_assets: true }
const STUDIES = [
  S(1, 'Budget 2026', 'annual', { is_dashboard_study: true, has_results: true }),
  S(2, 'Budget 2025', 'annual', { study_start_date: '2025-01-01' }),
  S(3, 'Plan A', 'multiyear', { study_start_date: '2026-06-01', has_general_assumptions: true }),
  S(4, 'Budget 2026 B', 'annual', { study_start_date: null, created_at: '2026-03-10' }),
]
const list = (studies = STUDIES, readiness = READY) => openPage('FinancialStudies/Index.vue', { props: { studies, readiness } })

beforeEach(() => resetInertia())
afterEach(() => vi.useRealTimers())

describe('annual and multi-year', () => {
  it('opens on the annual tab', async () => {
    expect((await list()).vm.activeTab).toBe('annual')
  })

  it('splits the studies by type', async () => {
    const w = await list()
    expect(w.vm.annualStudies.map((s) => s.name)).toEqual(['Budget 2026', 'Budget 2025', 'Budget 2026 B'])
    expect(w.vm.multiYearStudies.map((s) => s.name)).toEqual(['Plan A'])
  })

  it('groups a type by the start year, newest year first', async () => {
    const w = await list()
    expect(w.vm.annualGroupedByYear.map((g) => g.year)).toEqual([2026, 2025])
    expect(w.vm.annualGroupedByYear[0].studies.map((s) => s.name)).toEqual(['Budget 2026', 'Budget 2026 B'])
  })

  it('uses the creation date when a study has no start date', async () => {
    const w = await list([S(9, 'No start', 'annual', { study_start_date: null, created_at: '2024-05-05' })])
    expect(w.vm.annualGroupedByYear.map((g) => g.year)).toEqual([2024])
  })

  it('year groups are open until the user closes them', async () => {
    const w = await list()
    expect(w.vm.isYearOpen('annual', 2026)).toBe(true)
    w.vm.toggleYear('annual', 2026)
    expect(w.vm.isYearOpen('annual', 2026)).toBe(false)
    expect(w.vm.isYearOpen('annual', 2025)).toBe(true)
    expect(w.vm.isYearOpen('multiyear', 2026)).toBe(true)
    w.vm.toggleYear('annual', 2026)
    expect(w.vm.isYearOpen('annual', 2026)).toBe(true)
  })

  it('shows the studies of the tab that is open', async () => {
    const w = await list()
    expect(text(w)).toContain('Budget 2026')
    w.vm.activeTab = 'multiyear'
    await nextTick()
    expect(text(w)).toContain('Plan A')
    expect(text(w)).not.toContain('Budget 2025')
  })
})

describe('the progress of a study', () => {
  it('has eight steps and only Setup is done for a new study', async () => {
    const w = await list()
    const steps = w.vm.wizardSteps(S(0, 'x', 'annual'))
    expect(steps.map((s) => s.label)).toEqual(['Setup', 'General Assumptions', 'Sales Projections', 'Manpower', 'Expenses', 'Fixed Assets', 'Opening Balance', 'Results'])
    expect(steps.map((s) => s.done)).toEqual([true, false, false, false, false, false, false, false])
  })

  it('marks the first step that is not done as the current one', async () => {
    const w = await list()
    const steps = w.vm.wizardSteps(S(0, 'x', 'annual', { has_general_assumptions: true, has_projection: true }))
    expect(steps.filter((s) => s.current).map((s) => s.label)).toEqual(['Manpower'])
  })

  it('has no current step when everything is done', async () => {
    const w = await list()
    const done = S(0, 'x', 'annual', { has_general_assumptions: true, has_projection: true, has_manpower: true, has_expenses: true, has_fixed_assets: true, has_opening_balance: true, has_results: true })
    expect(w.vm.wizardSteps(done).some((s) => s.current)).toBe(false)
  })

  it.each([
    [{}, 'Setup', 'Projections pending'],
    [{ has_projection: true }, 'Projections', 'Manpower next'],
    [{ has_projection: true, has_manpower: true }, 'Manpower', 'Expenses next'],
    [{ has_expenses: true }, 'Expenses', 'Fixed assets next'],
    [{ has_fixed_assets: true }, 'Fixed Assets', 'Opening balance next'],
    [{ has_opening_balance: true }, 'Opening Balance', 'Ready to calculate results'],
    [{ has_results: true }, 'Complete', 'All steps done'],
  ])('a study with %j is labelled "%s"', async (flags, label, detail) => {
    const w = await list()
    expect(w.vm.stageLabel(S(0, 'x', 'annual', flags))).toMatchObject({ text: label, detail })
  })

  it('counts complete and in-progress studies for the year header', async () => {
    const w = await list()
    expect(w.vm.countByStage(STUDIES, 'complete')).toBe(1)
    expect(w.vm.countByStage(STUDIES, 'inprogress')).toBe(3)
    expect(w.vm.countByStage(STUDIES, 'other')).toBe(0)
  })

  it('writes the nine streams with short names', async () => {
    const w = await list()
    expect(w.vm.formatStream('ijara_mortgage')).toBe('Ijara')
    expect(w.vm.formatStream('securitization')).toBe('Securitiz.')
    expect(w.vm.formatStream('some_new_stream')).toBe('some new stream')
  })
})

describe('time wording', () => {
  const at = (iso) => { vi.useFakeTimers(); vi.setSystemTime(new Date(iso)) }

  it.each([
    ['2026-11-13T12:00:00Z', 'Just now'], ['2026-11-13T11:30:00Z', '30m ago'], ['2026-11-13T07:00:00Z', '5h ago'], ['2026-11-08T12:00:00Z', '5d ago'],
  ])('a change at %s reads "%s"', async (when, label) => {
    const w = await list()
    at('2026-11-13T12:00:00Z')
    expect(w.vm.formatRelative(when)).toBe(label)
  })

  it('an old change reads as a date, and nothing reads as a dash', async () => {
    const w = await list()
    at('2026-11-13T12:00:00Z')
    expect(w.vm.formatRelative('2026-01-05T10:00:00Z')).toMatch(/5 Jan 2026/)
    expect(w.vm.formatRelative(null)).toBe('—')
    expect(w.vm.formatDate(null)).toBe('—')
  })
})

describe('ready to start a study', () => {
  it('can start when manpower, expenses and fixed assets are set up in Company Settings', async () => {
    const w = await list()
    expect(w.vm.canStartStudy).toBe(true)
    expect(w.vm.missingWarnings).toEqual([])
  })

  it('names what is missing and cannot start', async () => {
    const w = await list(STUDIES, { has_manpower: true, has_expenses: false, has_fixed_assets: false })
    expect(w.vm.canStartStudy).toBe(false)
    expect(w.vm.missingWarnings.map((m) => m.label)).toEqual(['Expense Categories', 'Fixed Assets'])
  })

  it('asks for Microfinance products and branches only when the company runs Microfinance', async () => {
    const without = await list(STUDIES, { ...READY, has_microfinance: false })
    expect(without.vm.warnings).toHaveLength(3)
    const w = await list(STUDIES, { ...READY, has_microfinance: true, has_micro_products: true, has_micro_branches: false })
    expect(w.vm.warnings.map((x) => x.label)).toContain('Microfinance Branches')
    expect(w.vm.canStartStudy).toBe(false)
  })

  it('asks for Consumer Finance products only when the company runs Consumer Finance', async () => {
    const w = await list(STUDIES, { ...READY, has_consumer_finance: true, has_consumer_products: false })
    expect(w.vm.missingWarnings.map((x) => x.label)).toEqual(['Consumer Finance Products'])
  })

  it('will not open the New Study box until ready', async () => {
    const w = await list(STUDIES, { has_manpower: false })
    w.vm.openCreateModal()
    expect(w.vm.createModal.show).toBe(false)
  })

  it('opens the New Study box when ready, with the type pre-selected', async () => {
    const w = await list()
    w.vm.openCreateModal('multiyear')
    expect(w.vm.createModal).toMatchObject({ show: true, selected: 'multiyear' })
  })

  it('choosing a type goes to the Create page of that type after a moment', async () => {
    const w = await list()
    vi.useFakeTimers()
    w.vm.goCreate('annual')
    expect(inertia.router.visit).not.toHaveBeenCalled()
    vi.advanceTimersByTime(200)
    const url = inertia.router.visit.mock.calls[0][0]
    expect(url).toContain('company.financial-studies.create')
    expect(w.vm.createModal.show).toBe(false)
  })
})

describe('the active dashboard study', () => {
  it('making a study active turns the others off at once and asks the server', async () => {
    const studies = STUDIES.map((s) => ({ ...s }))
    const w = await list(studies)
    w.vm.setActiveDashboard(studies[1])
    expect(studies.filter((s) => s.is_dashboard_study).map((s) => s.id)).toEqual([2])
    const [url, , options] = inertia.router.post.mock.calls[0]
    expect(url).toContain('company.financial-studies.set-active')
    expect(options).toMatchObject({ preserveScroll: true, preserveState: false })
  })

  it('does nothing for the study that is already active', async () => {
    const w = await list()
    w.vm.setActiveDashboard(STUDIES[0])
    expect(inertia.router.post).not.toHaveBeenCalled()
  })

  it('ignores a second click while the first is being saved, then allows it again', async () => {
    const studies = STUDIES.map((s) => ({ ...s }))
    const w = await list(studies)
    w.vm.setActiveDashboard(studies[1])
    w.vm.setActiveDashboard(studies[2])
    expect(inertia.router.post).toHaveBeenCalledTimes(1)
    expect(w.vm.activating).toBe(2)
    inertia.router.post.mock.calls[0][2].onFinish()
    expect(w.vm.activating).toBeNull()
  })
})

describe('copying a study', () => {
  it('suggests the name "<name> — Copy"', async () => {
    const w = await list()
    w.vm.openCopyModal(STUDIES[0])
    expect(w.vm.copyModal).toMatchObject({ show: true, newName: 'Budget 2026 — Copy', nameError: '' })
  })

  it('does nothing with an empty name', async () => {
    const w = await list()
    w.vm.openCopyModal(STUDIES[0])
    w.vm.copyModal.newName = '   '
    w.vm.executeCopy()
    expect(inertia.router.post).not.toHaveBeenCalled()
  })

  it('sends the trimmed name to the copy address and closes when it works', async () => {
    const w = await list()
    w.vm.openCopyModal(STUDIES[0])
    w.vm.copyModal.newName = '  Scenario B  '
    w.vm.executeCopy()
    const [url, body, options] = inertia.router.post.mock.calls[0]
    expect(url).toContain('company.financial-studies.copy')
    expect(body).toEqual({ name: 'Scenario B' })
    expect(w.vm.copyModal.loading).toBe(true)
    options.onSuccess()
    expect(w.vm.copyModal).toMatchObject({ show: false, loading: false })
  })

  it('does not send twice while it is working', async () => {
    const w = await list()
    w.vm.openCopyModal(STUDIES[0])
    w.vm.executeCopy()
    w.vm.executeCopy()
    expect(inertia.router.post).toHaveBeenCalledTimes(1)
  })

  it('shows the name error from the server, or a general one', async () => {
    const w = await list()
    w.vm.openCopyModal(STUDIES[0])
    w.vm.executeCopy()
    inertia.router.post.mock.calls[0][2].onError({ name: 'A study with this name exists.' })
    expect(w.vm.copyModal.nameError).toBe('A study with this name exists.')
    expect(w.vm.copyModal.loading).toBe(false)
    w.vm.executeCopy()
    inertia.router.post.mock.calls[1][2].onError({})
    expect(w.vm.copyModal.nameError).toBe('Something went wrong. Please try again.')
  })
})

describe('deleting a study', () => {
  it('opens a confirmation with nothing typed', async () => {
    const w = await list()
    w.vm.confirmDelete(STUDIES[1])
    expect(w.vm.deleteModal).toMatchObject({ show: true, confirmation: '', loading: false })
    expect(w.vm.deleteModal.study.id).toBe(2)
  })

  it('needs the word DELETE in capitals', async () => {
    const w = await list()
    w.vm.confirmDelete(STUDIES[1])
    for (const typed of ['', 'delete', 'Delete', 'DELET', 'DELETE ']) {
      w.vm.deleteModal.confirmation = typed
      w.vm.executeDelete()
    }
    expect(inertia.router.delete).not.toHaveBeenCalled()
  })

  it('sends the delete for that study once DELETE is typed, and only once', async () => {
    const w = await list()
    w.vm.confirmDelete(STUDIES[1])
    w.vm.deleteModal.confirmation = 'DELETE'
    w.vm.executeDelete()
    w.vm.executeDelete()
    expect(inertia.router.delete).toHaveBeenCalledTimes(1)
    const [url, options] = inertia.router.delete.mock.calls[0]
    expect(url).toContain('company.financial-studies.destroy')
    options.onSuccess()
    expect(w.vm.deleteModal.show).toBe(false)
  })

  it('stays open and can be tried again when the server refuses', async () => {
    const w = await list()
    w.vm.confirmDelete(STUDIES[1])
    w.vm.deleteModal.confirmation = 'DELETE'
    w.vm.executeDelete()
    inertia.router.delete.mock.calls[0][1].onError()
    expect(w.vm.deleteModal.show).toBe(true)
    expect(w.vm.deleteModal.loading).toBe(false)
  })

  it('the entry link of a study opens its General Assumptions', async () => {
    const w = await list()
    expect(w.vm.studyEntryUrl(STUDIES[0])).toContain('company.financial-studies.general-assumptions')
  })
})

describe('the study card Continue link', () => {
  const card = (study) => openPage('FinancialStudies/StudyCard.vue', { props: { study, company: { id: 5, name: 'Nile' }, type: 'annual' } })

  it('lists eight steps; a new study has only Setup done', async () => {
    const w = await card(S(7, 'x', 'annual'))
    expect(w.vm.totalSteps).toBe(8)
    expect(w.vm.completedSteps).toBe(1)
    expect(w.vm.nextStepLabel).toBe('Step 2: General Assumptions')
  })

  it.each([
    [{}, 'general-assumptions'],
    [{ has_general_assumptions: true }, 'financial-studies.sales'],
    [{ has_general_assumptions: true, has_sales: true }, 'financial-studies.manpower'],
    [{ has_general_assumptions: true, has_sales: true, has_manpower: true }, 'financial-studies.expenses'],
    [{ has_general_assumptions: true, has_sales: true, has_manpower: true, has_expenses: true }, 'financial-studies.fixed-assets'],
    [{ has_general_assumptions: true, has_sales: true, has_manpower: true, has_expenses: true, has_fixed_assets: true }, 'financial-studies.opening-balance'],
    [{ has_general_assumptions: true, has_sales: true, has_manpower: true, has_expenses: true, has_fixed_assets: true, has_opening_balance: true }, 'financial-studies.results'],
  ])('with %j Continue goes to %s', async (flags, target) => {
    const w = await card(S(7, 'x', 'annual', flags))
    expect(w.vm.continueLink).toContain(target)
  })

  it('a finished study continues to its results and says Complete', async () => {
    const w = await card(S(7, 'x', 'annual', { has_general_assumptions: true, has_sales: true, has_manpower: true, has_expenses: true, has_fixed_assets: true, has_opening_balance: true, has_results: true }))
    expect(w.vm.continueLink).toContain('company.financial-studies.results')
    expect(w.vm.nextStepLabel).toBe('Complete ✓')
    expect(w.vm.completedSteps).toBe(8)
  })

  it('the badge colour follows the study type', async () => {
    const annual = await card(S(7, 'x', 'annual'))
    expect(annual.vm.typeBadgeClass).toContain('bg-blue-600/20')
    const multi = await openPage('FinancialStudies/StudyCard.vue', { props: { study: S(7, 'x', 'multiyear'), company: { id: 5 }, type: 'multiyear' } })
    expect(multi.vm.typeBadgeClass).toContain('bg-purple-600/20')
  })
})

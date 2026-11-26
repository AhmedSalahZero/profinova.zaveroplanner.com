// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the studies list and the new study form in the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroStudiesHome.test.js
//
//  The list of a company's studies and the form that creates one move to the ZAVERO shell: ZAVERO tabs, notes,
//  badges, tables and buttons, the dialogs in ZvModal, and no inline colours.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton } from '../helpers/pages.js'
import StudiesIndex from '@/Pages/FinancialStudies/Index.vue'
import StudyCreate from '@/Pages/FinancialStudies/Create.vue'
import { nextTick } from 'vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

function open(Page, props = {}) {
  resetInertia()
  return mount(Page, {
    props: baseProps(props),
    global: { stubs: { ZaveroLayout: Shell }, mocks: { route: globalThis.route, $page: inertia.page }, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
}

// the inline colours of an element and everything in it
const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const dialogButton = (text) => [...dialog().querySelectorAll('button')].find((b) => b.textContent.replace(/\s+/g, ' ').trim() === text)

// ── Studies list ──────────────────────────────────────────────────────────────
const S = (id, name, type, extra = {}) => ({
  id, name, study_type: type, study_start_date: '2026-01-01', study_end_date: '2026-12-31', created_at: '2026-01-01', updated_at: '2026-01-01',
  is_dashboard_study: false, revenue_streams: ['leasing'], has_general_assumptions: false, has_projection: false, has_manpower: false,
  has_expenses: false, has_fixed_assets: false, has_opening_balance: false, has_results: false, duration_years: 1, ...extra,
})
const READY = { has_manpower: true, has_expenses: true, has_fixed_assets: true }
const STUDIES = [
  S(1, 'Budget 2026', 'annual', { is_dashboard_study: true, has_results: true }),
  S(2, 'Budget 2025', 'annual', { study_start_date: '2025-01-01', has_general_assumptions: true, has_projection: true, has_manpower: true }),
  S(3, 'Plan A', 'multiyear', { duration_years: 5, has_general_assumptions: true }),
]
const listProps = (extra = {}) => ({ company: { id: 7, name: 'Nile' }, studies: STUDIES.map((s) => ({ ...s })), readiness: READY, ...extra })

describe('Studies list in the ZAVERO design', () => {
  beforeEach(() => resetInertia())

  it('uses only white zv controls and paints nothing with an inline colour, on both tabs and in the dialogs', async () => {
    const w = open(StudiesIndex, listProps())
    expect(w.findAll('.subtabs button')).toHaveLength(2)
    for (const tab of w.findAll('.subtabs button')) {
      await tab.trigger('click')
      expect(painted(w.element)).toEqual([])
    }
    w.vm.openCopyModal(STUDIES[0])
    await flushPromises()
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.vm.copyModal.show = false
    w.vm.confirmDelete(STUDIES[0])
    await flushPromises()
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.unmount()
  })

  it('switches the study types with ZAVERO sub-tabs that count their studies', async () => {
    const w = open(StudiesIndex, listProps())
    const tabs = () => w.findAll('.subtabs button')
    expect(tabs().map((b) => b.text().replace(/\s+/g, ' '))).toEqual(['Annual Financial Plan 2', 'Multi-Year Plan 1'])
    expect(tabs()[0].classes()).toContain('on')
    await tabs()[1].trigger('click')
    expect(tabs()[1].classes()).toContain('on')
    expect(w.vm.activeTab).toBe('multiyear')
  })

  it('shows the setup state in a ZAVERO note: ready, or the missing items as red badges', async () => {
    const ready = open(StudiesIndex, listProps())
    expect(ready.find('.note.ok').text()).toContain('Company setup complete')
    expect(findButton(ready, /New Study/).attributes('disabled')).toBeUndefined()
    const missing = open(StudiesIndex, listProps({ readiness: { has_manpower: false, has_expenses: true, has_fixed_assets: true } }))
    expect(missing.find('.note.ok').exists()).toBe(false)
    expect(missing.find('.readiness').text()).toContain('Setup incomplete')
    expect(missing.findAll('.readiness .badge.b-red').length).toBeGreaterThan(0)
    expect(findButton(missing, /New Study/).attributes('disabled')).toBeDefined()
  })

  it('shows the stage, the progress and the dashboard study with ZAVERO classes', () => {
    const w = open(StudiesIndex, listProps())
    const row = (name) => w.findAll('tbody tr').find((tr) => tr.text().includes(name))
    expect(row('Budget 2026').find('.stage').classes()).toContain('b-green')
    expect(row('Budget 2025').find('.stage').classes()).not.toContain('b-green')
    expect(row('Budget 2026').find('.st-steps i[title="Results"]').classes()).toContain('done')
    expect(row('Budget 2025').find('.st-steps i[title="Results"]').classes()).not.toContain('done')
    expect(row('Budget 2025').findAll('.st-steps i.current')).toHaveLength(1)
    expect(row('Budget 2026').find('.dash-radio').classes()).toContain('on')
    expect(row('Budget 2025').find('.dash-radio').classes()).not.toContain('on')
  })

  it('opens the new study choice in the ZAVERO dialog', async () => {
    const w = open(StudiesIndex, listProps())
    await findButton(w, /New Study/).trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Create New Study')
    expect([...dialog().querySelectorAll('.choice')].map((c) => c.textContent.includes('Annual'))).toEqual([true, false])
    dialogButton('Cancel').click()
    await flushPromises()
    expect(dialog()).toBeNull()
    w.unmount()
  })

  it('asks for DELETE in the ZAVERO dialog before it deletes', async () => {
    const w = open(StudiesIndex, listProps())
    w.vm.confirmDelete(STUDIES[1])
    await flushPromises()
    expect(dialog().getAttribute('aria-label')).toBe('Delete Study')
    expect(dialogButton('Yes, Delete').disabled).toBe(true)
    const input = dialog().querySelector('input')
    input.value = 'DELETE'
    input.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(dialogButton('Yes, Delete').disabled).toBe(false)
    w.unmount()
  })
})

// ── New / edit study form ─────────────────────────────────────────────────────
const branches = [{ id: 1, name: 'Cairo Branch', start_date: '2020-01-01' }, { id: 2, name: 'Giza Branch', start_date: '2021-05-01' }]
const createProps = (extra = {}) => ({ company: { id: 7, name: 'Nile' }, study: null, study_type: 'multiyear', branches,
  currencies: { EGP: 'Egyptian Pound', USD: 'US Dollar' }, ...extra })

describe('Study setup form in the ZAVERO design', () => {
  beforeEach(() => resetInertia())

  it('shows the study bar only when a saved study is edited', () => {
    expect(open(StudyCreate, createProps()).findComponent({ name: 'StudyBar' }).exists()).toBe(false)
    const edit = open(StudyCreate, createProps({ study: { id: 9, name: 'Plan', study_type: 'multiyear', duration_years: 3 } }))
    expect(edit.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('setup')
  })

  it('uses only white zv controls and paints nothing with an inline colour, with every block open', async () => {
    const w = open(StudyCreate, createProps())
    w.vm.form.duration_years = 5
    w.vm.form.start_date = '2026-01'
    w.vm.form.revenue_streams = ['leasing', 'micro_finance']
    w.vm.form.micro_mode = 'by_branch'
    w.vm.showIntro = true
    await nextTick()
    expect(w.find('.mult-row').exists()).toBe(true)
    expect(w.find('.branch-card').exists()).toBe(true)
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
  })

  it('marks a field with an error and says why', async () => {
    const w = open(StudyCreate, createProps())
    w.vm.errors = { name: 'The name is required.' }
    await nextTick()
    const name = w.find('input[placeholder^="e.g. 5-Year"]')
    expect(name.classes()).toEqual(expect.arrayContaining(['inp', 'is-bad']))
    expect(name.element.closest('.fld').querySelector('small.c-neg').textContent).toBe('The name is required.')
    expect(w.find('.toolbar .c-neg').text()).toContain('Please fix the errors highlighted above.')
  })

  it('marks the chosen revenue streams and microfinance mode', async () => {
    const w = open(StudyCreate, createProps())
    const leasing = () => w.findAll('.stream-card').find((c) => c.text().includes('Leasing'))
    expect(leasing().classes()).not.toContain('on')
    await leasing().find('input').setValue(true)
    expect(leasing().classes()).toContain('on')
    w.vm.form.revenue_streams = [...w.vm.form.revenue_streams, 'micro_finance']
    w.vm.form.micro_mode = 'by_category'
    await nextTick()
    expect(w.find('.micro-box').classes()).toContain('on')
    expect(w.findAll('.mode-card.on').map((c) => c.text())).toEqual([expect.stringContaining('Category')])
    expect(w.find('.micro-box .note.info').exists()).toBe(true)
  })

  it('shows whether the valuation weights add up, and a DCF weight of zero, with ZAVERO classes', async () => {
    const w = open(StudyCreate, createProps())
    w.vm.form.duration_years = 5
    await nextTick()
    for (const m of w.vm.multipliers) w.vm.form[m.weightKey] = 20
    await nextTick()
    expect(w.find('.weights.badge').classes()).toContain('b-green')
    expect(w.find('.dcf-box').classes()).not.toContain('is-zero')
    for (const m of w.vm.multipliers) w.vm.form[m.weightKey] = 40
    await nextTick()
    expect(w.find('.weights.badge').classes()).toContain('b-amber')
    expect(w.find('.dcf-box').classes()).toContain('is-zero')
  })

  it('saves from one ZAVERO toolbar whose buttons lock while it saves', async () => {
    const w = open(StudyCreate, createProps())
    expect(w.findAll('.toolbar button').map((b) => b.text())).toEqual(['Save & Exit', 'Save & Next →'])
    w.vm.processing = true
    await nextTick()
    expect(w.findAll('.toolbar button').map((b) => b.attributes('disabled'))).toEqual(['', ''])
  })
})

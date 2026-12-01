import '../helpers/mocks.js'
import { afterEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import i18n from '@/i18n/index.js'
import StudyBar from '@/Components/Zavero/StudyBar.vue'

const wrappers = []
const baseProps = {
  companyId: 7,
  studyId: 9,
  studyName: 'Growth Study',
  currentPage: '',
  streams: ['leasing'],
  statuses: {},
}

function open(props = {}) {
  const wrapper = mount(StudyBar, {
    props: { ...baseProps, ...props },
    global: { plugins: [i18n], stubs: { Teleport: true } },
    attachTo: document.body,
  })
  wrappers.push(wrapper)
  return wrapper
}

const clean = (value) => value.replace(/\s+/g, ' ').trim()

afterEach(() => {
  while (wrappers.length) wrappers.pop().unmount()
})

describe('the ZAVERO study bar', () => {
  it('shows the study and steps in their business order', () => {
    const wrapper = open()
    expect(wrapper.find('.snav-name').text()).toBe('Growth Study')
    const labels = wrapper.findAll('.snav-bar > a, .snav-bar > button').map((node) => clean(node.text()))
    const wanted = [
      'Study Information',
      'General Assumptions',
      '1 Sales Projections 1▾',
      '2 Manpower',
      '3 Expenses',
      '4 Fixed Assets ▾',
      '5 Opening Balance',
      'Financial Results',
    ]
    wanted.forEach((label, index) => expect(labels[index]).toBe(label))
  })

  it('uses every company and study number in the links', () => {
    const wrapper = open({ companyId: 123, studyId: 456 })
    wrapper.findAll('a').forEach((link) => {
      expect(link.attributes('href')).toContain('/companies/123/financial-studies/456/')
    })
  })

  it('lists selected streams only and in canonical order', async () => {
    const wrapper = open({ streams: ['securitization', 'micro_finance', 'sukuk', 'leasing'] })
    await wrapper.find('[data-nav="sales"]').trigger('click')
    const links = wrapper.findAll('[data-snav-menu] a')
    expect(links.map((link) => link.attributes('href').split('/').at(-1))).toEqual([
      'leasing',
      'sukuk',
      'microfinance',
      'securitization',
    ])
  })

  it('adds New Branches fixed assets only for Microfinance studies', async () => {
    const withMicrofinance = open({ streams: ['leasing', 'micro_finance'] })
    await withMicrofinance.find('[data-nav="fixed-assets"]').trigger('click')
    expect(withMicrofinance.findAll('[data-snav-menu] a').map((link) => clean(link.text()))).toContain('New Branches Fixed Assets')

    const without = open({ streams: ['leasing'] })
    await without.find('[data-nav="fixed-assets"]').trigger('click')
    expect(without.findAll('[data-snav-menu] a').map((link) => clean(link.text()))).not.toContain('New Branches Fixed Assets')
  })

  it.each([
    ['setup', 'setup'],
    ['general_assumptions', 'general_assumptions'],
    ['leasing', 'sales'],
    ['micro_finance', 'sales'],
    ['manpower', 'manpower'],
    ['expenses', 'expenses'],
    ['fixed_assets_general', 'fixed-assets'],
    ['opening_balance', 'opening_balance'],
    ['results', 'results'],
  ])('marks %s in its one active pill', (currentPage, navKey) => {
    const wrapper = open({ currentPage, streams: ['leasing', 'micro_finance'] })
    const active = wrapper.findAll('.snav-bar .on')
    expect(active).toHaveLength(1)
    expect(active[0].attributes('data-nav')).toBe(navKey)
  })

  it('shows green, amber, and blue status dots and a recalc badge', async () => {
    const wrapper = open({
      streams: ['leasing', 'sukuk', 'micro_finance'],
      statuses: {
        leasing: { is_saved: true, is_calculated: true, needs_recalculation: false },
        sukuk: { is_saved: true, is_calculated: true, needs_recalculation: true },
        micro_finance: { is_saved: true, is_calculated: false, needs_recalculation: false },
      },
    })
    await wrapper.find('[data-nav="sales"]').trigger('click')
    const links = wrapper.findAll('[data-snav-menu] a')
    expect(links[0].find('.snav-dot').classes()).toContain('done')
    expect(links[1].find('.snav-dot').classes()).toContain('attn')
    expect(links[1].find('.snav-recalc').text()).toBe('recalc')
    expect(links[2].find('.snav-dot').classes()).toContain('info')
  })

  const dot = (wrapper) => wrapper.find('[data-nav="sales"] [title]')
  it.each([
    ['a copied study (saved, never calculated)', { is_saved: true, is_calculated: false, needs_recalculation: true }, 'Saved, calculate each projection to see results', 0, 'Needs recalculation'],
    ['a study whose General Assumptions changed', { is_saved: true, is_calculated: true, needs_recalculation: true }, 'One or more projections need recalculation after the General Assumptions change', 1, 'Previously calculated, recalculate after the General Assumptions change'],
    ['a calculated study', { is_saved: true, is_calculated: true, needs_recalculation: false }, 'All projections calculated and up to date', 0, 'Calculated and up to date'],
  ])('tells the state of %s on the menu button and in the menu', async (_, status, title, marks, itemTitle) => {
    const wrapper = open({ statuses: { leasing: status } })
    expect(dot(wrapper).attributes('title')).toBe(title)
    await wrapper.find('[data-nav="sales"]').trigger('click')
    expect(wrapper.findAll('.snav-recalc')).toHaveLength(marks)
    expect(wrapper.find('.snav-menu [title="' + itemTitle + '"]').exists()).toBe(true)
  })

  it('leads to every step of the study', () => {
    const hrefs = open().findAll('.snav-bar > a').map((a) => a.attributes('href').replace('/companies/7/financial-studies/9', ''))
    expect(hrefs).toEqual(expect.arrayContaining(['/edit', '/general-assumptions', '/manpower', '/expenses', '/opening-balance', '/results']))
  })

  it.each([
    ['leasing', 'leasing'], ['direct_factoring', 'direct-factoring'], ['reverse_factoring', 'reverse-factoring'],
    ['ijara_mortgage', 'ijara-mortgage'], ['portfolio_mortgage', 'portfolio-mortgage'], ['consumer_finance', 'consumer-finance'],
    ['sukuk', 'sukuk'], ['micro_finance', 'microfinance'], ['securitization', 'securitization'],
  ])('%s opens its own page', async (key, slug) => {
    const wrapper = open({ streams: [key] })
    await wrapper.find('[data-nav="sales"]').trigger('click')
    expect(wrapper.findAll('[data-snav-menu] a').map((a) => a.attributes('href'))).toEqual([`/companies/7/financial-studies/9/sales/${slug}`])
  })

  it('opens the three fixed assets pages', async () => {
    const wrapper = open({ streams: ['micro_finance'] })
    await wrapper.find('[data-nav="fixed-assets"]').trigger('click')
    expect(wrapper.findAll('[data-snav-menu] a').map((a) => a.attributes('href').split('/').slice(-2).join('/'))).toEqual([
      'fixed-assets/general', 'fixed-assets/per-employee', 'fixed-assets/new-branches',
    ])
  })

  it.each(['fixed_assets_per_employee', 'fixed_assets_new_branches'])('%s marks Fixed Assets', (currentPage) => {
    const active = open({ currentPage, streams: ['micro_finance'] }).findAll('.snav-bar .on')
    expect(active.map((a) => a.attributes('data-nav'))).toEqual(['fixed-assets'])
  })

  it.each([
    ['general_assumptions', 'general_assumptions'], ['manpower', 'manpower'], ['expenses', 'expenses'],
    ['opening_balance', 'opening_balance'], ['financial_results', 'results'],
  ])('shows the state of %s on its step', (key, nav) => {
    const done = open({ statuses: { [key]: { is_saved: true, is_calculated: true, needs_recalculation: false } } })
    expect(done.find(`[data-nav="${nav}"] .snav-dot`).classes()).toContain('done')
    expect(done.findAll('.snav-bar .snav-dot.done')).toHaveLength(1)
  })

  it('a group is done only when all of it is calculated', () => {
    const calculated = { is_saved: true, is_calculated: true, needs_recalculation: false }
    const saved = { is_saved: true, is_calculated: false, needs_recalculation: false }
    const salesTitle = (statuses) => open({ streams: ['leasing', 'sukuk'], statuses }).find('[data-nav="sales"] [title]').attributes('title')
    expect(salesTitle({ leasing: calculated, sukuk: calculated })).toBe('All projections calculated and up to date')
    expect(salesTitle({ leasing: calculated, sukuk: saved })).toBe('Saved, calculate each projection to see results')
  })

  it('closes its menu with a click outside or Escape', async () => {
    const wrapper = open()
    const toggle = () => wrapper.find('[data-nav="sales"]').trigger('click')
    const isOpen = () => wrapper.find('[data-snav-menu]').exists()
    await toggle()
    expect(isOpen()).toBe(true)
    document.body.click()
    await wrapper.vm.$nextTick()
    expect(isOpen()).toBe(false)
    await toggle()
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await wrapper.vm.$nextTick()
    expect(isOpen()).toBe(false)
  })
})

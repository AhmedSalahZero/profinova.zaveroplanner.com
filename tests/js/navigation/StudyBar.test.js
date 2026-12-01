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
})

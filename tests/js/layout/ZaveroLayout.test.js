import '../helpers/mocks.js'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { h } from 'vue'
import i18n from '@/i18n/index.js'
import { inertia } from '../helpers/inertia.js'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

const FEATURES = {
  sales_analysis: ['Origination Analysis'],
  revenues_analysis: ['Revenues Analysis'],
  expenses_analysis: ['Expenses Analysis', 'Profitability'],
  financial_statements: ['Financial Statements', 'KPIs'],
  financial_studies: ['Financial Studies'],
  projects_tasks: ['Projects & Tasks'],
  statistica: ['Statistica'],
  loan_calculator: ['Loan Calculator'],
  discount_calculator: ['Discount Calculator'],
  product_mix: ['Best Product Mix'],
  credit_rating: ['Portfolio Credit Rating'],
  customer_credit: ['Customer Credit Rating'],
}

const mounted = []
const user = (extra = {}) => ({
  id: 1,
  name: 'Mona Ali',
  email: 'mona@example.test',
  role: 'company_admin',
  company_id: 7,
  is_super_admin: false,
  theme: 'dark',
  ...extra,
})

function open({ enabledFeatures = null, userOverrides = {}, path = '/companies/7/financial-studies', props = {} } = {}) {
  inertia.page.props = { auth: { user: user(userOverrides) }, enabledFeatures }
  window.history.pushState({}, '', path)
  const wrapper = mount(ZaveroLayout, {
    props,
    global: {
      plugins: [i18n, createPinia()],
      stubs: { SubscriptionNote: true },
      config: { warnHandler: () => {} },
    },
    slots: {
      subnav: () => h('nav', { 'data-test': 'subnav' }, 'Study navigation'),
      default: () => h('div', 'Page body'),
    },
    attachTo: document.body,
  })
  mounted.push(wrapper)
  return wrapper
}

const menuLabels = (wrapper) =>
  wrapper.findAll('.sidenav a .sn-t').map((node) => node.text().trim())

beforeEach(() => {
  localStorage.clear()
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ json: () => Promise.resolve({ count: 3 }) })))
})

afterEach(() => {
  while (mounted.length) mounted.pop().unmount()
  vi.unstubAllGlobals()
  document.documentElement.classList.remove('zv', 'sn-min')
})

describe('the scoped ZAVERO layout', () => {
  it('activates the scope, renders both slots, and removes the scope on unmount', () => {
    const wrapper = open()
    expect(document.documentElement.classList.contains('zv')).toBe(true)
    expect(document.body.getAttribute('data-accent')).toBe('violet')
    expect(wrapper.find('[data-test="subnav"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Page body')
    wrapper.unmount()
    mounted.pop()
    expect(document.documentElement.classList.contains('zv')).toBe(false)
    expect(document.body.hasAttribute('data-accent')).toBe(false)
  })

  it.each(Object.keys(FEATURES))('shows only the menu links enabled by %s', (feature) => {
    const wrapper = open({ enabledFeatures: [feature] })
    expect(menuLabels(wrapper)).toEqual([...FEATURES[feature], 'Settings'])
  })

  it('gives a legacy company every module and keeps the three groups in order', () => {
    const wrapper = open({ enabledFeatures: null })
    const labels = menuLabels(wrapper)
    Object.values(FEATURES).flat().forEach((label) => expect(labels).toContain(label))
    expect(wrapper.findAll('.sn-group').map((node) => node.text())).toEqual(['Analysis', 'Planning', 'Tools'])
  })

  it('has no company side menu for a super admin outside a company', () => {
    const wrapper = open({
      userOverrides: { is_super_admin: true, company_id: null },
      enabledFeatures: [],
      path: '/companies',
    })
    expect(wrapper.find('.sidenav').exists()).toBe(false)
  })

  it('uses the company number in the address for a super admin menu', () => {
    const wrapper = open({
      userOverrides: { is_super_admin: true, company_id: null },
      path: '/companies/42/financial-studies',
    })
    expect(wrapper.find('.sidenav a').attributes('href')).toContain('/42')
  })

  it('remembers collapse state and keeps the links as icons', async () => {
    const wrapper = open({ enabledFeatures: ['statistica'] })
    await wrapper.find('.sn-toggle').trigger('click')
    expect(localStorage.getItem('fv_sidebar')).toBe('collapsed')
    expect(document.documentElement.classList.contains('sn-min')).toBe(true)
    expect(wrapper.find('.sidenav a').exists()).toBe(true)
  })

  it('names the Settings icon of a collapsed menu', async () => {
    const wrapper = open()
    const settings = () => wrapper.findAll('.sidenav a').at(-1)
    expect(settings().attributes('title')).toBe('')
    await wrapper.find('.sn-toggle').trigger('click')
    expect(settings().attributes('title')).toBe('Settings')
  })

  it.each([
    ['a press outside it', () => document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))],
    ['Esc', () => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))],
  ])('closes the account menu on %s, not on a press inside it', (_, act) => {
    const wrapper = open()
    const menu = wrapper.find('details.user-menu').element
    menu.open = true
    menu.querySelector('.user-pop').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'a' }))
    expect(menu.open).toBe(true)
    act()
    expect(menu.open).toBe(false)
  })

  it('switches theme and persists it', async () => {
    const wrapper = open()
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    await wrapper.find('.theme-btn').trigger('click')
    expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
    expect(localStorage.getItem('fv_theme')).toBe('dark')
  })

  // every page mounts its own layout, and the server still sends the theme stored on the account
  it.each(['light', 'dark'])('keeps the chosen theme on the next page when the account theme is %s', async (accountTheme) => {
    const first = open({ userOverrides: { theme: accountTheme } })
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    await first.find('.theme-btn').trigger('click')
    mounted.pop().unmount()
    const next = open({ userOverrides: { theme: accountTheme }, path: '/my-tasks' })
    expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
    // the button starts from the chosen theme, so one click goes back
    await next.find('.theme-btn').trigger('click')
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
  })

  it.each(['dark', 'light', null])('starts light before any choice in this browser when the account theme is %s', (theme) => {
    open({ userOverrides: { theme } })
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    expect(localStorage.getItem('fv_theme')).toBeNull()
  })

  it('shows top-level links according to the user role', () => {
    const admin = open({ userOverrides: { is_super_admin: true, company_id: null }, path: '/companies' })
    const top = admin.findAll('.tabbar a').map((node) => node.text().replace(/\s+/g, ' ').trim())
    expect(top).toEqual(expect.arrayContaining(['Dashboard', 'Companies', 'Users', 'My Tasks']))
  })
})

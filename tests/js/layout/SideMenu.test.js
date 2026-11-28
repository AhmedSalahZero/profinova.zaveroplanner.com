// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the main menu (side menu + top bar)
//  Location: tests/js/layout/SideMenu.test.js
//
//  The super admin ticks which of the 12 modules a company may use.
//  These tests check that the menu the user SEES follows that choice:
//   * a module that is switched off has no link in the menu,
//   * a group (Analysis / Planning / Tools) with nothing left has no title,
//   * old companies (nothing chosen yet) see everything,
//   * the super admin always sees everything.
//  (The server side of the same rule is tested in the PHP suite.)
//
//  The menu is the side menu of the ZAVERO shell (ZaveroLayout). A phone shows the same menu:
//  the ZAVERO styles turn it into a strip under 1000px wide, so it follows the same rules.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import fs from 'node:fs'
import path from 'node:path'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { h } from 'vue'
import { inertia } from '../helpers/inertia.js'
import i18n, { setLocale } from '@/i18n/index.js'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

// feature key -> the menu entries it controls (as the screen prints them)
const FEATURES = {
  sales_analysis:      { group: 'Analysis', items: ['Origination Analysis'] },
  revenues_analysis:   { group: 'Analysis', items: ['Revenues Analysis'] },
  expenses_analysis:   { group: 'Analysis', items: ['Expenses Analysis', 'Profitability'] },
  financial_statements:{ group: 'Analysis', items: ['Financial Statements', 'KPIs'] },
  financial_studies:   { group: 'Planning', items: ['Financial Studies'] },
  projects_tasks:      { group: 'Planning', items: ['Projects & Tasks'] },
  statistica:          { group: 'Planning', items: ['Statistica'] },
  loan_calculator:     { group: 'Tools', items: ['Loan Calculator'] },
  discount_calculator: { group: 'Tools', items: ['Discount Calculator'] },
  product_mix:         { group: 'Tools', items: ['Best Product Mix'] },
  credit_rating:       { group: 'Tools', items: ['Portfolio Credit Rating'] },
  customer_credit:     { group: 'Tools', items: ['Customer Credit Rating'] },
}
const ALL_KEYS = Object.keys(FEATURES)
const ALL_ITEMS = Object.values(FEATURES).flatMap((f) => f.items)
const GROUPS = ['Analysis', 'Planning', 'Tools']

function user(overrides = {}) {
  return { id: 1, name: 'Mona Ali', email: 'mona@example.test', is_super_admin: false, role: 'company_admin', company_id: 7, theme: 'dark', ...overrides }
}

function mountMenu({ enabledFeatures = null, userOverrides = {}, path: address = '/dashboard' } = {}) {
  inertia.page.props = { auth: { user: user(userOverrides) }, enabledFeatures }
  window.history.pushState({}, '', address)
  return mount(ZaveroLayout, {
    global: {
      plugins: [i18n, createPinia()],
      stubs: { SubscriptionNote: true },
      config: { warnHandler: () => {} },
    },
    slots: { default: () => h('div', 'page body') },
    attachTo: document.body,
  })
}

// What the side menu shows (a phone shows the same menu as a strip).
const sidebar = (w) => w.find('aside.sidenav')
const sidebarLinks = (w) => sidebar(w).findAll('a')
const sidebarLabels = (w) => w.findAll('.sidenav a .sn-t').map((a) => a.text().replace(/\s+/g, ' ').trim())
const sidebarGroups = (w) => w.findAll('.sidenav .sn-group').map((g) => g.text().trim())

beforeEach(() => {
  localStorage.clear()
  setLocale('en')
  inertia.page.props = { auth: { user: user() }, enabledFeatures: null }
  // the shell asks the server for the number of open tasks; none here, so the My Tasks link is just its name
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ json: () => Promise.resolve({ count: 0 }) })))
})

afterEach(() => {
  vi.unstubAllGlobals()
  document.documentElement.classList.remove('zv', 'sn-min')
})

// ───────────────────────────────────────────────────────────────────
describe('a company with every module switched on', () => {
  it('shows all 14 module links, in three groups', () => {
    const w = mountMenu({ enabledFeatures: ALL_KEYS })
    expect(sidebarLabels(w)).toEqual([...ALL_ITEMS, 'Settings'])
    expect(sidebarGroups(w)).toEqual(GROUPS)
  })

  it('keeps the groups in the order Analysis, Planning, Tools', () => {
    const labels = sidebarLabels(mountMenu({ enabledFeatures: ALL_KEYS }))
    expect(labels.indexOf('Origination Analysis')).toBeLessThan(labels.indexOf('Financial Studies'))
    expect(labels.indexOf('Statistica')).toBeLessThan(labels.indexOf('Loan Calculator'))
    expect(labels.at(-1)).toBe('Settings')
  })

  it('points every link at the company the user belongs to', () => {
    const w = mountMenu({ enabledFeatures: ALL_KEYS })
    const hrefs = sidebarLinks(w).map((a) => a.attributes('href'))
    const companyLinks = hrefs.filter((h) => /company\./.test(h))
    expect(companyLinks.length).toBeGreaterThan(8)
    companyLinks.forEach((h) => expect(h.endsWith('/7')).toBe(true))
  })
})

// ───────────────────────────────────────────────────────────────────
describe('one module at a time', () => {
  it.each(ALL_KEYS)('with only "%s" switched on, only its links appear', (key) => {
    const w = mountMenu({ enabledFeatures: [key] })
    expect(sidebarLabels(w)).toEqual([...FEATURES[key].items, 'Settings'])
  })

  it.each(ALL_KEYS)('with only "%s" switched OFF, exactly its links disappear', (key) => {
    const w = mountMenu({ enabledFeatures: ALL_KEYS.filter((k) => k !== key) })
    const labels = sidebarLabels(w)
    FEATURES[key].items.forEach((item) => expect(labels).not.toContain(item))
    const others = ALL_ITEMS.filter((i) => !FEATURES[key].items.includes(i))
    others.forEach((item) => expect(labels).toContain(item))
  })

  it('Expenses Analysis and Profitability are one switch', () => {
    const labels = sidebarLabels(mountMenu({ enabledFeatures: ['expenses_analysis'] }))
    expect(labels).toEqual(expect.arrayContaining(['Expenses Analysis', 'Profitability']))
  })

  it('Financial Statements and KPIs are one switch', () => {
    const labels = sidebarLabels(mountMenu({ enabledFeatures: ['financial_statements'] }))
    expect(labels).toEqual(expect.arrayContaining(['Financial Statements', 'KPIs']))
  })
})

// ───────────────────────────────────────────────────────────────────
describe('group titles', () => {
  it.each(GROUPS)('the "%s" title disappears when every module of that group is off', (group) => {
    const keep = ALL_KEYS.filter((k) => FEATURES[k].group !== group)
    expect(sidebarGroups(mountMenu({ enabledFeatures: keep }))).not.toContain(group)
  })

  it.each(GROUPS)('the "%s" title stays while one of its modules is on', (group) => {
    const one = ALL_KEYS.find((k) => FEATURES[k].group === group)
    expect(sidebarGroups(mountMenu({ enabledFeatures: [one] }))).toContain(group)
  })

  it('a company with everything off has no group titles and no module links, only Settings', () => {
    const w = mountMenu({ enabledFeatures: [] })
    expect(sidebarGroups(w)).toEqual([])
    expect(sidebarLabels(w)).toEqual(['Settings'])
  })
})

// ───────────────────────────────────────────────────────────────────
describe('who sees what', () => {
  it('an old company with no saved choice (empty value) sees every module', () => {
    expect(sidebarLabels(mountMenu({ enabledFeatures: null }))).toEqual([...ALL_ITEMS, 'Settings'])
  })

  it('a damaged value (not a list) is treated like "no choice" and shows everything', () => {
    expect(sidebarLabels(mountMenu({ enabledFeatures: 'oops' }))).toEqual([...ALL_ITEMS, 'Settings'])
  })

  it('the super admin sees every module even when the company switched all off', () => {
    const w = mountMenu({
      enabledFeatures: [],
      userOverrides: { is_super_admin: true, company_id: null, role: 'company_admin' },
      path: '/companies/7/financial-studies',
    })
    expect(sidebarLabels(w)).toEqual([...ALL_ITEMS, 'Settings'])
  })

  it('the super admin has no side menu outside a company', () => {
    const w = mountMenu({ userOverrides: { is_super_admin: true, company_id: null }, path: '/companies' })
    expect(w.find('aside').exists()).toBe(false)
  })

  it('the super admin side menu follows the company in the address', () => {
    const w = mountMenu({ userOverrides: { is_super_admin: true, company_id: null }, path: '/companies/42/sales' })
    const href = sidebarLinks(w)[0].attributes('href')
    expect(href.endsWith('/42')).toBe(true)
  })

  it('a user without a company has no side menu', () => {
    expect(mountMenu({ userOverrides: { company_id: null } }).find('aside').exists()).toBe(false)
  })

  it.each(['company_admin', 'manager', 'analyst', 'viewer'])('a %s sees the modules the company switched on', (role) => {
    const w = mountMenu({ enabledFeatures: ['financial_studies', 'loan_calculator'], userOverrides: { role } })
    expect(sidebarLabels(w)).toEqual(['Financial Studies', 'Loan Calculator', 'Settings'])
  })
})

// ───────────────────────────────────────────────────────────────────
// The ZAVERO top bar also carries My Tasks for everyone (the old one showed it as a separate button).
describe('the top bar', () => {
  const topLinks = (w) => w.find('nav.tabbar').findAll('a').map((a) => a.text().replace(/\s+/g, ' ').trim())

  it('the super admin sees Dashboard, Companies and Users', () => {
    const w = mountMenu({ userOverrides: { is_super_admin: true, company_id: null }, path: '/companies' })
    expect(topLinks(w)).toEqual(['Dashboard', 'Companies', 'Users', 'My Tasks'])
  })
  it('a company admin sees Dashboard and Users, not Companies', () => {
    expect(topLinks(mountMenu({ userOverrides: { role: 'company_admin' } }))).toEqual(['Dashboard', 'Users', 'My Tasks'])
  })
  it.each(['manager', 'analyst', 'viewer'])('a %s sees only Dashboard', (role) => {
    expect(topLinks(mountMenu({ userOverrides: { role } }))).toEqual(['Dashboard', 'My Tasks'])
  })
  it('shows the user name and the first letter in the round badge', () => {
    const w = mountMenu()
    expect(w.find('.user-avatar').text()).toBe('M')
    expect(w.text()).toContain('Mona Ali')
  })
})

// A phone has no second menu: it shows the same side menu, as a strip.
describe('the phone menu follows the same rules', () => {
  it('is the same menu: one side menu, no second list', () => {
    const w = mountMenu({ enabledFeatures: ALL_KEYS })
    expect(w.findAll('aside').length).toBe(1)
    expect(w.findAll('a .sn-t').length).toBe(ALL_ITEMS.length + 1)
  })

  it('lists only the modules switched on', () => {
    const labels = sidebarLabels(mountMenu({ enabledFeatures: ['statistica', 'product_mix'] }))
    expect(labels).toEqual(expect.arrayContaining(['Statistica', 'Best Product Mix']))
    ;['Origination Analysis', 'Financial Studies', 'Loan Calculator'].forEach((x) => expect(labels).not.toContain(x))
  })

  it('has no group title for a group with nothing in it', () => {
    const titles = sidebarGroups(mountMenu({ enabledFeatures: ['statistica'] }))
    expect(titles).not.toContain('Analysis')
    expect(titles).not.toContain('Tools')
    expect(titles).toContain('Planning')
  })

  it('a company with everything off shows no module link', () => {
    const labels = sidebarLabels(mountMenu({ enabledFeatures: [] }))
    ALL_ITEMS.forEach((i) => expect(labels).not.toContain(i))
  })

  // the side menu's own button rule (".sidenav :is(a,button)", one class and one element) would show the
  // collapse button again in the strip, where collapsing does nothing
  it('hides the collapse button on a phone with a rule as strong as the menu button rule', () => {
    const css = fs.readFileSync(path.join(process.cwd(), 'resources/css/zavero/navigation.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')
    const phone = css.slice(css.indexOf('@media(max-width:1000px)'))
    expect(css).toMatch(/\.sidenav :is\(a,button\)\{display:flex/)
    expect(phone).toMatch(/\.sidenav \.sn-toggle\{display:none\}/)
  })
})

// ───────────────────────────────────────────────────────────────────
describe('collapsing the side menu and the colour theme', () => {
  const toggle = (w) => w.find('.sidenav button.sn-toggle')
  const collapsed = () => document.documentElement.classList.contains('sn-min')

  it('the side menu remembers it was collapsed', async () => {
    const w = mountMenu()
    expect(toggle(w).attributes('title')).toBe('Collapse menu')
    await toggle(w).trigger('click')
    expect(localStorage.getItem('fv_sidebar')).toBe('collapsed')
    expect(toggle(w).attributes('title')).toBe('Expand menu')
    await toggle(w).trigger('click')
    expect(localStorage.getItem('fv_sidebar')).toBe('expanded')
  })

  // html.sn-min hides the names (navigation.css, wide screens only); the link keeps the name as its title
  it('a collapsed side menu hides the text but keeps the links', async () => {
    const w = mountMenu({ enabledFeatures: ['statistica'] })
    await toggle(w).trigger('click')
    const link = sidebarLinks(w)[0]
    expect(collapsed()).toBe(true)
    expect(link.attributes('title')).toBe('Statistica')
    const css = fs.readFileSync(path.join(process.cwd(), 'resources/css/zavero/navigation.css'), 'utf8')
    expect(css).toMatch(/&\.sn-min \.sn-t,&\.sn-min \.sn-tg-t\{display:none\}/)
  })

  it('starts collapsed when the user left it collapsed last time', async () => {
    localStorage.setItem('fv_sidebar', 'collapsed')
    const w = mountMenu({ enabledFeatures: ['statistica'] })
    await flushPromises()
    expect(collapsed()).toBe(true)
    expect(sidebarLinks(w)[0].attributes('title')).toBe('Statistica')
  })

  it('the theme button switches between dark and light and remembers it', async () => {
    const w = mountMenu()
    await flushPromises()
    expect(document.documentElement.getAttribute('data-theme')).toBe('dark')
    await w.find('button[title="Switch to light mode"]').trigger('click')
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
    expect(localStorage.getItem('fv_theme')).toBe('light')
  })
})

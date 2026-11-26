// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the study menu bar (StudyNav)
//  Location: tests/js/navigation/StudyMenu.test.js
//
//  Checks: which tabs appear and in what order, where each link goes,
//  which streams are listed (and in which order), and that every screen
//  highlights its own place in the menu.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import StudyNav from '@/Components/Study/StudyNav.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { knownIssue } from '../helpers/known-issue.js'
import { mountPage, STREAM_ORDER, STREAM_SLUG, STREAM_LABEL, BASE } from '../helpers/pages.js'

const nav = (props = {}) =>
  mount(StudyNav, { props: { companyId: 7, studyId: 9, streams: ['leasing'], statuses: {}, ...props }, attachTo: document.body })

const openDropdown = async (w, label) => {
  const button = w.findAll('button.nav-tab').find((b) => b.text().trim().startsWith(label))
  await button.trigger('click')
  return w.findAll('a.dropdown-item')
}

// ───────────────────────────────────────────────────────────────────
describe('the tabs of the study menu', () => {
  it('shows the steps in wizard order', () => {
    const w = nav()
    const labels = w.findAll('a, button.nav-tab').map((e) => e.text().replace(/\s+/g, ' ').trim())
    const wanted = ['Study Information', 'General Assumptions', 'Sales Projections', 'Manpower', 'Expenses', 'Fixed Assets', 'Opening Balance', 'Financial Results']
    const positions = wanted.map((t) => labels.findIndex((l) => l.startsWith(t)))
    expect(positions.every((p) => p >= 0)).toBe(true)
    expect([...positions].sort((a, b) => a - b)).toEqual(positions)
  })

  it.each([
    ['Study Information', `${BASE}/edit`],
    ['General Assumptions', `${BASE}/general-assumptions`],
    ['Manpower', `${BASE}/manpower`],
    ['Expenses', `${BASE}/expenses`],
    ['Opening Balance', `${BASE}/opening-balance`],
    ['Financial Results', `${BASE}/results`],
  ])('%s links to %s', (label, href) => {
    const link = nav().findAll('a').find((a) => a.text().trim().startsWith(label))
    expect(link.attributes('href')).toBe(href)
  })

  it('uses the company and study it was given in every link', () => {
    const w = nav({ companyId: 123, studyId: 456 })
    w.findAll('a').forEach((a) => expect(a.attributes('href')).toContain('/companies/123/financial-studies/456/'))
  })
})

// ───────────────────────────────────────────────────────────────────
describe('the Sales Projections dropdown', () => {
  it('lists only the streams the company selected', async () => {
    const rows = await openDropdown(nav({ streams: ['leasing', 'sukuk'] }), 'Sales Projections')
    expect(rows.map((r) => r.text())).toEqual(expect.arrayContaining(['Leasing Projection', 'Sukuk Projection']))
    expect(rows).toHaveLength(2)
  })

  it('lists them in business order, however they were ticked', async () => {
    const rows = await openDropdown(nav({ streams: ['securitization', 'sukuk', 'leasing', 'micro_finance'] }), 'Sales Projections')
    expect(rows.map((r) => r.attributes('href').split('/').pop())).toEqual(['leasing', 'sukuk', 'microfinance', 'securitization'])
  })

  it('shows Securitization last when all nine are active', async () => {
    const rows = await openDropdown(nav({ streams: [...STREAM_ORDER].reverse() }), 'Sales Projections')
    expect(rows).toHaveLength(9)
    expect(rows.at(-1).text()).toContain('Securitization')
    expect(rows[0].text()).toContain('Leasing')
  })

  it.each(STREAM_ORDER)('%s opens its own address', async (key) => {
    const rows = await openDropdown(nav({ streams: [key] }), 'Sales Projections')
    expect(rows[0].attributes('href')).toBe(`${BASE}/sales/${STREAM_SLUG[key]}`)
  })

  it('a company with no streams has an empty list', async () => {
    expect(await openDropdown(nav({ streams: [] }), 'Sales Projections')).toHaveLength(0)
  })
})

describe('the Fixed Assets dropdown', () => {
  it('has General and Per Employee for every company', async () => {
    const rows = await openDropdown(nav({ streams: ['leasing'] }), 'Fixed Assets')
    expect(rows.map((r) => r.attributes('href'))).toEqual([
      `${BASE}/fixed-assets/general`, `${BASE}/fixed-assets/per-employee`,
    ])
  })

  it('adds New Branches only when Microfinance is active', async () => {
    const withMf = await openDropdown(nav({ streams: ['leasing', 'micro_finance'] }), 'Fixed Assets')
    expect(withMf.map((r) => r.text())).toContain('New Branches Fixed Assets')
    const without = await openDropdown(nav({ streams: ['leasing'] }), 'Fixed Assets')
    expect(without.map((r) => r.text())).not.toContain('New Branches Fixed Assets')
  })
})

// ───────────────────────────────────────────────────────────────────
describe('the current page is highlighted', () => {
  const activeTabs = (w) => w.findAll('.nav-tab--active, .nav-tab-secondary--active').map((e) => e.text().replace(/\s+/g, ' ').trim())

  it.each([
    ['setup', 'Study Information'],
    ['general_assumptions', 'General Assumptions'],
    ['manpower', 'Manpower'],
    ['expenses', 'Expenses'],
    ['opening_balance', 'Opening Balance'],
    ['results', 'Financial Results'],
    ['fixed_assets_general', 'Fixed Assets'],
    ['fixed_assets_per_employee', 'Fixed Assets'],
    ['fixed_assets_new_branches', 'Fixed Assets'],
    ['leasing', 'Sales Projections'],
    ['micro_finance', 'Sales Projections'],
  ])('on page "%s" the tab "%s" is the highlighted one', (page, tab) => {
    const w = nav({ currentPage: page, streams: ['leasing', 'micro_finance'] })
    expect(activeTabs(w)).toEqual([tab])
  })

  it('only one tab is highlighted at a time', () => {
    expect(activeTabs(nav({ currentPage: 'manpower' }))).toHaveLength(1)
  })

  it('inside the list, the current stream is highlighted', async () => {
    const w = nav({ currentPage: 'sukuk', streams: ['leasing', 'sukuk'] })
    const rows = await openDropdown(w, 'Sales Projections')
    expect(rows.filter((r) => r.classes().includes('dropdown-item--active')).map((r) => r.text())).toEqual(['Sukuk Projection'])
  })
})

// ───────────────────────────────────────────────────────────────────
//  Does each real screen tell the menu the SAME name the menu understands?
//  The words a screen uses for "I am here" must be words the menu knows,
//  otherwise the menu cannot highlight where the user is.
// ───────────────────────────────────────────────────────────────────
const sources = import.meta.glob('/resources/js/Pages/FinancialStudies/**/*.vue', { query: '?raw', import: 'default', eager: true })
const MENU_WORDS = new Set([
  'setup', 'general_assumptions', ...STREAM_ORDER, 'manpower', 'expenses',
  'fixed_assets_general', 'fixed_assets_per_employee', 'fixed_assets_new_branches',
  'opening_balance', 'results',
])
const declared = Object.entries(sources).flatMap(([path, text]) => {
  const m = text.match(/<(?:StudyNav|StudyBar)[\s\S]*?current-page="([^"]*)"/)
  return m ? [[path.split('/FinancialStudies/')[1], m[1]]] : []
})

describe('every screen with the study menu names its own place correctly', () => {
  it('finds the screens that use the study menu', () => {
    expect(declared.length).toBeGreaterThanOrEqual(20)
  })

  it.for(declared)('%s says "%s"', ([file, word], ctx) => {
    if (!MENU_WORDS.has(word)) {
      knownIssue(ctx, `${file} tells the menu "${word}", which the menu does not know, so the menu cannot highlight this page`, () => {
        expect(MENU_WORDS.has(word)).toBe(true)
      })
    }
    expect(MENU_WORDS.has(word)).toBe(true)
  })
})

describe('with the real menu in place, a stream screen highlights Sales Projections', () => {
  const SCREENS = {
    leasing: { load: () => import('@/Pages/FinancialStudies/Sales/LeasingProjection.vue'), zavero: true },
    direct_factoring: { load: () => import('@/Pages/FinancialStudies/Sales/DirectFactoringProjection.vue'), zavero: true },
    reverse_factoring: { load: () => import('@/Pages/FinancialStudies/Sales/ReverseFactoringProjection.vue'), zavero: true },
    ijara_mortgage: { load: () => import('@/Pages/FinancialStudies/Sales/IjaraProjection.vue'), zavero: true },
    portfolio_mortgage: { load: () => import('@/Pages/FinancialStudies/Sales/PortfolioMortgageProjection.vue'), zavero: true },
    consumer_finance: { load: () => import('@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'), zavero: true },
    sukuk: { load: () => import('@/Pages/FinancialStudies/Sales/SukukProjection.vue'), zavero: true },
    securitization: { load: () => import('@/Pages/FinancialStudies/Sales/SecuritizationProjection.vue'), zavero: true },
  }

  it.for(Object.keys(SCREENS))('%s screen', async (key, ctx) => {
    const screen = SCREENS[key]
    const component = (await screen.load()).default
    const stubs = screen.zavero ? { StudyBar } : { StudyNav }
    const w = mountPage(component, { revenueStreams: STREAM_ORDER }, { stubs })
    const lit = screen.zavero
      ? w.find('[data-nav="sales"]').classes().includes('on')
      : w.findAll('button.nav-tab').find((b) => b.text().trim().startsWith('Sales Projections')).classes().includes('nav-tab--active')
    if (!lit) {
      knownIssue(ctx, `${STREAM_LABEL[key]} screen: "Sales Projections" is not highlighted in the menu`, () => {
        expect(lit).toBe(true)
      })
    }
    expect(lit).toBe(true)
    w.unmount()
  })
})

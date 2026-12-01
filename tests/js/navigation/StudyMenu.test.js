// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the screens and the study menu (StudyBar)
//  Location: tests/js/navigation/StudyMenu.test.js
//
//  Checks that every screen highlights its own place in the menu. The menu
//  itself (its steps, links, streams and dots) is in StudyBar.test.js.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect } from 'vitest'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { knownIssue } from '../helpers/known-issue.js'
import { mountPage, STREAM_ORDER, STREAM_LABEL } from '../helpers/pages.js'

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
  const m = text.match(/<StudyBar[\s\S]*?current-page="([^"]*)"/)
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
    leasing: () => import('@/Pages/FinancialStudies/Sales/LeasingProjection.vue'),
    direct_factoring: () => import('@/Pages/FinancialStudies/Sales/DirectFactoringProjection.vue'),
    reverse_factoring: () => import('@/Pages/FinancialStudies/Sales/ReverseFactoringProjection.vue'),
    ijara_mortgage: () => import('@/Pages/FinancialStudies/Sales/IjaraProjection.vue'),
    portfolio_mortgage: () => import('@/Pages/FinancialStudies/Sales/PortfolioMortgageProjection.vue'),
    consumer_finance: () => import('@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'),
    sukuk: () => import('@/Pages/FinancialStudies/Sales/SukukProjection.vue'),
    securitization: () => import('@/Pages/FinancialStudies/Sales/SecuritizationProjection.vue'),
  }

  it.for(Object.keys(SCREENS))('%s screen', async (key, ctx) => {
    const component = (await SCREENS[key]()).default
    const w = mountPage(component, { revenueStreams: STREAM_ORDER }, { stubs: { StudyBar } })
    const lit = w.find('[data-nav="sales"]').classes().includes('on')
    if (!lit) {
      knownIssue(ctx, `${STREAM_LABEL[key]} screen: "Sales Projections" is not highlighted in the menu`, () => {
        expect(lit).toBe(true)
      })
    }
    expect(lit).toBe(true)
    w.unmount()
  })
})

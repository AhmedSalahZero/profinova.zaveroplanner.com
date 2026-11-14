// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the rest of the Save & Next chain
//  Location: tests/js/studies/WizardChain.test.js
//
//  Study Wizard order:  ... Sales streams > Manpower > Expenses >
//  Fixed Assets (General > Per Employee > New Branches) > Opening Balance >
//  Financial Results.
//  Also checked: when the server REFUSES a save, Save & Next must keep the
//  user on the page (no moving on with unsaved data).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, vi, afterEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { inertia } from '../helpers/inertia.js'
import { knownIssue } from '../helpers/known-issue.js'
import { mountPage, clickSaveAndNext, findButton, fakeServer, BASE, STREAM_ORDER } from '../helpers/pages.js'

import Manpower from '@/Pages/FinancialStudies/ManpowerProjection.vue'
import Expenses from '@/Pages/FinancialStudies/ExpensesProjection.vue'
import FixedAssetsGeneral from '@/Pages/FinancialStudies/FixedAssetsGeneral.vue'
import FixedAssetsPerEmployee from '@/Pages/FinancialStudies/FixedAssetsPerEmployee.vue'
import FixedAssetsNewBranches from '@/Pages/FinancialStudies/FixedAssetsNewBranches.vue'
import OpeningBalance from '@/Pages/FinancialStudies/OpeningBalanceStep.vue'

import Leasing from '@/Pages/FinancialStudies/Sales/LeasingProjection.vue'
import DirectFactoring from '@/Pages/FinancialStudies/Sales/DirectFactoringProjection.vue'
import ReverseFactoring from '@/Pages/FinancialStudies/Sales/ReverseFactoringProjection.vue'
import Ijara from '@/Pages/FinancialStudies/Sales/IjaraProjection.vue'
import PortfolioMortgage from '@/Pages/FinancialStudies/Sales/PortfolioMortgageProjection.vue'
import ConsumerFinance from '@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'
import Sukuk from '@/Pages/FinancialStudies/Sales/SukukProjection.vue'
import MicrofinanceFunding from '@/Pages/FinancialStudies/Sales/MicrofinanceFunding.vue'

const props = { revenueStreams: ['leasing', 'micro_finance'], products: ['leasing', 'micro_finance'] }

afterEach(() => { vi.unstubAllGlobals() })

// ───────────────────────────────────────────────────────────────────
describe('the fixed steps lead on in wizard order', () => {
  it('Manpower > Expenses', async () => {
    fakeServer({ success: true })
    expect(await clickSaveAndNext(mountPage(Manpower, props))).toBe(`${BASE}/expenses`)
  })

  it('Fixed Assets General > Fixed Assets Per Employee', async () => {
    fakeServer({ success: true })
    expect(await clickSaveAndNext(mountPage(FixedAssetsGeneral, props))).toBe(`${BASE}/fixed-assets/per-employee`)
  })

  it('Fixed Assets Per Employee > Fixed Assets New Branches', async () => {
    fakeServer({ success: true })
    expect(await clickSaveAndNext(mountPage(FixedAssetsPerEmployee, props))).toBe(`${BASE}/fixed-assets/new-branches`)
  })

  it('Fixed Assets New Branches > Opening Balance', async () => {
    fakeServer({ success: true })
    expect(await clickSaveAndNext(mountPage(FixedAssetsNewBranches, props))).toBe(`${BASE}/opening-balance`)
  })

  it('Expenses > wherever the server says is next (Fixed Assets)', async () => {
    const server = fakeServer({ success: true, redirect: `${BASE}/fixed-assets/general` })
    expect(await clickSaveAndNext(mountPage(Expenses, props))).toBe(`${BASE}/fixed-assets/general`)
    const [url, options] = server.mock.calls[0]
    expect(url).toBe(`${BASE}/expenses`)
    expect(JSON.parse(options.body).submit_button).toBe('next')
  })

  it('each step saves to its own address before moving on', async () => {
    const saved = {}
    for (const [name, page] of [['manpower', Manpower], ['general', FixedAssetsGeneral], ['perEmployee', FixedAssetsPerEmployee], ['newBranches', FixedAssetsNewBranches]]) {
      const server = fakeServer({ success: true })
      await clickSaveAndNext(mountPage(page, props))
      saved[name] = server.mock.calls.map((c) => c[0])
    }
    expect(saved.manpower).toContain(`${BASE}/manpower`)
    expect(saved.general).toContain(`${BASE}/fixed-assets/general/save`)
    expect(saved.perEmployee).toContain(`${BASE}/fixed-assets/per-employee/save`)
    expect(saved.newBranches).toContain(`${BASE}/fixed-assets/new-branches/save`)
  })
})

describe('Opening Balance > Financial Results', () => {
  function fakeLocation() {
    const loc = { href: 'http://localhost/start', origin: 'http://localhost', pathname: '/start', search: '' }
    vi.stubGlobal('location', loc)
    Object.defineProperty(window, 'location', { value: loc, writable: true, configurable: true })
    return loc
  }

  it('goes to the page the server names', async () => {
    fakeServer({ success: true, redirect: `${BASE}/results` })
    const loc = fakeLocation()
    const w = mountPage(OpeningBalance, props)
    await findButton(w, /Save\s*&\s*Next/i).trigger('click')
    await flushPromises()
    expect(loc.href).toBe(`${BASE}/results`)
  })

  it('falls back to Financial Results when the server names no page', async () => {
    fakeServer({ success: true })
    const loc = fakeLocation()
    const w = mountPage(OpeningBalance, props)
    await findButton(w, /Save\s*&\s*Next/i).trigger('click')
    await flushPromises()
    expect(loc.href).toBe(`${BASE}/results`)
  })

  it('stays on the page and shows the error when the save fails', async () => {
    fakeServer({ success: false, message: 'Balance sheet does not balance' }, { ok: false })
    const loc = fakeLocation()
    const w = mountPage(OpeningBalance, props)
    await findButton(w, /Save\s*&\s*Next/i).trigger('click')
    await flushPromises()
    expect(loc.href).toBe('http://localhost/start')
    expect(w.text()).toContain('Balance sheet does not balance')
  })
})

// ───────────────────────────────────────────────────────────────────
describe('when the server refuses the save, the user is NOT moved on', () => {
  const FETCH_PAGES = [
    ['Expenses', Expenses],
    ['Fixed Assets General', FixedAssetsGeneral],
    ['Fixed Assets Per Employee', FixedAssetsPerEmployee],
    ['Fixed Assets New Branches', FixedAssetsNewBranches],
  ]
  it.each(FETCH_PAGES)('%s', async (_name, page) => {
    fakeServer({ success: false, message: 'Nope' }, { ok: false })
    const where = await clickSaveAndNext(mountPage(page, props))
    expect(where).toBe('STAYS')
  })

  it('Manpower', async (ctx) => {
    fakeServer({ success: false, message: 'Nope' }, { ok: false })
    const where = await clickSaveAndNext(mountPage(Manpower, props))
    if (where !== 'STAYS') {
      knownIssue(ctx, 'Manpower: Save & Next moves on to Expenses even when the server refused the save (the answer is never checked)', () => {
        expect(where).toBe('STAYS')
      })
    }
    expect(where).toBe('STAYS')
  })

  const STREAM_PAGES = [
    ['Leasing', Leasing], ['Direct Factoring', DirectFactoring], ['Reverse Factoring', ReverseFactoring],
    ['Ijara Mortgage', Ijara], ['Portfolio Mortgage', PortfolioMortgage], ['Consumer Finance', ConsumerFinance],
    ['Sukuk', Sukuk], ['Microfinance Funding', MicrofinanceFunding],
  ]
  it.each(STREAM_PAGES)('%s', async (_name, page) => {
    const where = await clickSaveAndNext(mountPage(page, { revenueStreams: STREAM_ORDER }), { server: 'error' })
    expect(where).toBe('STAYS')
  })
})

describe('the button cannot be pressed twice while saving', () => {
  it.each([['Manpower', Manpower], ['Fixed Assets General', FixedAssetsGeneral]])('%s', async (_n, page) => {
    // A server that never answers keeps the page in the "saving" state.
    globalThis.fetch = vi.fn(() => new Promise(() => {}))
    const w = mountPage(page, props)
    const button = findButton(w, /Save\s*&\s*Next/i)
    await button.trigger('click')
    await flushPromises()
    expect(button.attributes('disabled')).toBeDefined()
  })
})

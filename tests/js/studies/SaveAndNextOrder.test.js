// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the "Save & Next" order
//  Location: tests/js/studies/SaveAndNextOrder.test.js
//
//  What is checked, in plain words:
//   * On every revenue-stream screen, "Save & Next" must lead to the NEXT
//     stream the company really uses, in the business order:
//       Leasing > Direct Factoring > Reverse Factoring > Ijara Mortgage >
//       Portfolio Mortgage > Consumer Finance > Sukuk > Microfinance >
//       Securitization (always last).
//   * After the last stream the user must be taken on to Manpower.
//   * The address it goes to must be a page that really exists.
//
//  These tests open the REAL screens (the same .vue files the browser
//  uses) and press the real button. Only the server is replaced by a fake.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect } from 'vitest'
import { knownIssue } from '../helpers/known-issue.js'
import { mountPage, clickSaveAndNext, saveAndNextLabel, STREAM_ORDER, STREAM_LABEL, streamUrl, BASE } from '../helpers/pages.js'

import Leasing from '@/Pages/FinancialStudies/Sales/LeasingProjection.vue'
import DirectFactoring from '@/Pages/FinancialStudies/Sales/DirectFactoringProjection.vue'
import ReverseFactoring from '@/Pages/FinancialStudies/Sales/ReverseFactoringProjection.vue'
import Ijara from '@/Pages/FinancialStudies/Sales/IjaraProjection.vue'
import PortfolioMortgage from '@/Pages/FinancialStudies/Sales/PortfolioMortgageProjection.vue'
import ConsumerFinance from '@/Pages/FinancialStudies/Sales/ConsumerFinanceProjection.vue'
import Sukuk from '@/Pages/FinancialStudies/Sales/SukukProjection.vue'
// Microfinance has three screens; the LAST one (Funding) carries Save & Next.
import MicrofinanceFunding from '@/Pages/FinancialStudies/Sales/MicrofinanceFunding.vue'

const PAGES = {
  leasing: Leasing,
  direct_factoring: DirectFactoring,
  reverse_factoring: ReverseFactoring,
  ijara_mortgage: Ijara,
  portfolio_mortgage: PortfolioMortgage,
  consumer_finance: ConsumerFinance,
  sukuk: Sukuk,
  micro_finance: MicrofinanceFunding,
}
const SCREENS = Object.keys(PAGES)
const MANPOWER = `${BASE}/manpower`

// The rule, written once: the stream after `from` in business order, else Manpower.
function expectedDestination(streams, from) {
  const sorted = [...streams].sort((a, b) => STREAM_ORDER.indexOf(a) - STREAM_ORDER.indexOf(b))
  const next = sorted[sorted.indexOf(from) + 1]
  return next ? streamUrl(next) : MANPOWER
}

async function destinationFrom(screen, streams) {
  const wrapper = mountPage(PAGES[screen], { revenueStreams: streams })
  const result = await clickSaveAndNext(wrapper)
  wrapper.unmount()
  return result
}

// ───────────────────────────────────────────────────────────────────
describe('the whole chain with all nine streams active', () => {
  it.each(SCREENS)('%s sends the user to the next stream in business order', async (screen) => {
    const where = await destinationFrom(screen, STREAM_ORDER)
    expect(where).toBe(expectedDestination(STREAM_ORDER, screen))
  })

  it('walking Save & Next from Leasing visits all nine streams in order', async () => {
    const visited = ['leasing']
    let guard = 0
    while (guard++ < 12) {
      const current = visited.at(-1)
      if (!PAGES[current]) break
      const where = await destinationFrom(current, STREAM_ORDER)
      const key = STREAM_ORDER.find((k) => streamUrl(k) === where)
      if (!key) break
      visited.push(key)
    }
    expect(visited).toEqual(STREAM_ORDER)
  })
})

// ───────────────────────────────────────────────────────────────────
// Every "from > to" pair: a company that uses just these two streams.
const PAIRS = []
SCREENS.forEach((from) => {
  STREAM_ORDER.slice(STREAM_ORDER.indexOf(from) + 1).forEach((to) => PAIRS.push([from, to]))
})

describe('a company with two streams: the first leads to the second', () => {
  it.for(PAIRS)('%s > %s', async ([from, to], ctx) => {
    const where = await destinationFrom(from, [from, to])

    // Findings (see the report): these screens have no entry for some streams,
    // so they either hide the button or send the user to a page that does not exist.
    if (where !== streamUrl(to)) {
      knownIssue(ctx, `${STREAM_LABEL[from]} screen does not lead to ${STREAM_LABEL[to]} (gives: ${where})`, () => {
        expect(where).toBe(streamUrl(to))
      })
    }
    expect(where).toBe(streamUrl(to))
  })
})

// ───────────────────────────────────────────────────────────────────
describe('Securitization is always the last stream', () => {
  it.for(SCREENS.filter((s) => s !== 'micro_finance'))('%s > Securitization when it is the only other stream', async (screen, ctx) => {
    const where = await destinationFrom(screen, [screen, 'securitization'])
    if (where !== streamUrl('securitization')) {
      knownIssue(ctx, `${STREAM_LABEL[screen]} screen does not lead on to Securitization (gives: ${where})`, () => {
        expect(where).toBe(streamUrl('securitization'))
      })
    }
    expect(where).toBe(streamUrl('securitization'))
  })

  it('Microfinance > Securitization when it is the only other stream', async () => {
    expect(await destinationFrom('micro_finance', ['micro_finance', 'securitization'])).toBe(streamUrl('securitization'))
  })

  it.for(SCREENS)('%s never sends the user to Securitization while another stream is still to come', async (screen, ctx) => {
    // Securitization is ticked FIRST, then the screen's own stream, then one more after it.
    const after = STREAM_ORDER.slice(STREAM_ORDER.indexOf(screen) + 1).find((k) => k !== 'securitization')
    if (!after) return // nothing comes after Microfinance except Securitization itself
    const streams = ['securitization', screen, after]
    const where = await destinationFrom(screen, streams)
    if (where === streamUrl('securitization')) {
      knownIssue(ctx, `${STREAM_LABEL[screen]} jumps to Securitization before ${STREAM_LABEL[after]}`, () => {
        expect(where).not.toBe(streamUrl('securitization'))
      })
    }
    expect(where).not.toBe(streamUrl('securitization'))
  })
})

// ───────────────────────────────────────────────────────────────────
describe('after the last stream the user goes on to Manpower', () => {
  it.for(SCREENS)('%s as the only stream leads to Manpower', async (screen, ctx) => {
    const where = await destinationFrom(screen, [screen])
    if (where !== MANPOWER) {
      knownIssue(ctx, `${STREAM_LABEL[screen]} as the last stream gives "${where}" instead of Manpower`, () => {
        expect(where).toBe(MANPOWER)
      })
    }
    expect(where).toBe(MANPOWER)
  })

  it.each(SCREENS)('%s followed only by Securitization still ends in Securitization, not Manpower', async (screen) => {
    const where = await destinationFrom(screen, [screen, 'securitization'])
    expect(where).not.toBe(MANPOWER)
  })
})

// ───────────────────────────────────────────────────────────────────
describe('the order does not depend on the order the boxes were ticked', () => {
  // The study stores its streams in the order the user ticked them.
  const TICKED = ['securitization', 'sukuk', 'leasing', 'consumer_finance', 'micro_finance']

  it.for(TICKED.filter((k) => PAGES[k]))('%s > the next stream in business order', async (screen, ctx) => {
    const where = await destinationFrom(screen, TICKED)
    const expected = expectedDestination(TICKED, screen)
    if (where !== expected) {
      knownIssue(ctx, `streams ticked out of order: ${STREAM_LABEL[screen]} gives "${where}", business order says "${expected}"`, () => {
        expect(where).toBe(expected)
      })
    }
    expect(where).toBe(expected)
  })
})

// ───────────────────────────────────────────────────────────────────
describe('the button names the stream it leads to', () => {
  it.each([
    ['leasing', 'direct_factoring'],
    ['direct_factoring', 'reverse_factoring'],
    ['reverse_factoring', 'ijara_mortgage'],
    ['ijara_mortgage', 'portfolio_mortgage'],
    ['portfolio_mortgage', 'consumer_finance'],
    ['consumer_finance', 'sukuk'],
    ['sukuk', 'micro_finance'],
    ['micro_finance', 'securitization'],
  ])('%s shows %s on its button', (screen, next) => {
    const wrapper = mountPage(PAGES[screen], { revenueStreams: STREAM_ORDER })
    const label = saveAndNextLabel(wrapper)
    // "Micro-Finance", "Micro Finance" and "Microfinance" are all the same word to a reader.
    const clean = (t) => String(t).toLowerCase().replace(/[^a-z]/g, '')
    expect(clean(label)).toContain(clean(STREAM_LABEL[next]))
    wrapper.unmount()
  })
})

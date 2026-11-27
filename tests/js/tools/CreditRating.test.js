// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Portfolio Credit Rating screen
//  Location: tests/js/tools/CreditRating.test.js
//
//  Choosing the model (IFRS 9 or NPL), entering a stream's figures, what is
//  sent on Calculate, how the rating is shown, and saving / loading /
//  deleting / comparing sessions. (The rating maths is on the server and is
//  tested in the PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { http, resetHttp, openPage, button, text, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGE = 'Tools/CreditRating.vue'
const STREAMS = [{ key: 'leasing', label: 'Leasing' }, { key: 'ijara', label: 'Ijara Mortgage' }]
const SESSION = (id, name, rating, ecl, model = 'ifrs9') => ({
  id, session_name: name, created_at: '2026-11-01', model_type: model, overall_rating: rating, overall_ecl: ecl,
  streams: [{ stream_key: 'leasing', inputs: { total_portfolio: 1000, stage1_balance: 900 }, rating, ecl }],
})
const open = (props = {}) => openPage(PAGE, { props: { activeStreams: STREAMS, sessions: [], ...props } })

beforeEach(() => {
  resetHttp({ data: { overall_rating: 'BBB', overall_ecl: 4.5, streams: [] } })
  vi.spyOn(window, 'confirm').mockReturnValue(true)
  window.scrollTo = vi.fn()
})

describe('choosing the model', () => {
  it('shows no stream inputs and no Calculate button until a model is chosen', async () => {
    const w = await open()
    expect(w.vm.modelType).toBeNull()
    expect(button(w, 'Run Calculation')).toBeUndefined()
  })

  it('IFRS 9 staging shows the three stages for a stream that is opened', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    await nextTick()
    await button(w, 'Leasing').trigger('click')
    expect(text(w)).toContain('Stage 1 — Performing (0–29 DPD)')
    expect(text(w)).toContain('Stage 2 — Watch List (30–89 DPD)')
    expect(text(w)).toContain('Stage 3 — Non-Performing (90+ DPD)')
  })

  it('the NPL scorecard shows its six indicators with their weights', async () => {
    const w = await open()
    w.vm.modelType = 'npl'
    await nextTick()
    await button(w, 'Leasing').trigger('click')
    for (const label of ['NPL Ratio', 'Days Past Due Dist.', 'Collateral Coverage', 'Client Concentration', 'Portfolio Vintage', 'Sector Concentration']) {
      expect(text(w)).toContain(label)
    }
  })

  it('opening a stream twice closes it again', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    await nextTick()
    await button(w, 'Leasing').trigger('click')
    expect(w.vm.openStreams).toEqual(['leasing'])
    await button(w, 'Leasing').trigger('click')
    expect(w.vm.openStreams).toEqual([])
  })

  it('every active stream gets its own empty inputs', async () => {
    const w = await open()
    expect(Object.keys(w.vm.inputs)).toEqual(['leasing', 'ijara'])
  })
})

describe('what the page knows about the figures entered', () => {
  it('IFRS 9: a stream has data once its total portfolio is above zero', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    expect(w.vm.streamHasData('leasing')).toBe(false)
    w.vm.inputs.leasing.total_portfolio = 1000
    expect(w.vm.streamHasData('leasing')).toBe(true)
  })

  it('NPL: a stream has data when any indicator is above zero', async () => {
    const w = await open()
    w.vm.modelType = 'npl'
    expect(w.vm.streamHasData('leasing')).toBe(false)
    w.vm.inputs.leasing.npl_ratio = 3
    expect(w.vm.streamHasData('leasing')).toBe(true)
  })

  it('a stage share is its balance over the total portfolio, never above 100%', async () => {
    const w = await open()
    Object.assign(w.vm.inputs.leasing, { total_portfolio: 1000, stage1_balance: 750, stage2_balance: 5000 })
    expect(w.vm.stagePct('leasing', 'stage1')).toBe(75)
    expect(w.vm.stagePct('leasing', 'stage2')).toBe(100)
    expect(w.vm.stagePct('ijara', 'stage1')).toBe(0)
  })

  it('writes numbers with thousands separators and no decimals', async () => {
    const w = await open()
    expect(w.vm.formatNum(1234567.89)).toBe('1,234,568')
    expect(w.vm.formatNum(null)).toBe('0')
  })

  // ZAVERO tone classes now: the A grades green, BBB blue, BB amber, CCC red, D a deeper red, an unknown grade none
  it.each([['AAA', 'tone-green'], ['BBB', 'tone-blue'], ['BB', 'tone-amber'], ['CCC', 'tone-red'], ['D', 'cr-deep'], ['?', '']])(
    'the rating %s is shown in %s', async (rating, colour) => {
      const w = await open()
      expect(w.vm.ratingColor(rating)).toBe(colour)
    })

  it.each([[1.5, 'tone-green'], [2, 'tone-green'], [3, 'tone-amber'], [4, 'cr-orange'], [4.5, 'tone-red']])(
    'an NPL score of %s is shown in %s', async (score, colour) => {
      const w = await open()
      expect(w.vm.scoreColor(score)).toBe(colour)
    })
})

describe('Calculate', () => {
  it('sends the model and the figures of every active stream', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    w.vm.inputs.leasing.total_portfolio = 5000
    w.vm.inputs.leasing.stage1_balance = 4000
    await nextTick()
    await button(w, 'Run Calculation').trigger('click')
    await tick()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toContain('company.credit-rating.calculate')
    expect(body.model_type).toBe('ifrs9')
    expect(body.streams.map((s) => s.stream_key)).toEqual(['leasing', 'ijara'])
    expect(body.streams[0].inputs).toMatchObject({ total_portfolio: 5000, stage1_balance: 4000 })
  })

  it('shows the overall rating and the blended ECL', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    await nextTick()
    await button(w, 'Run Calculation').trigger('click')
    await tick()
    expect(text(w)).toContain('BBB')
    expect(text(w)).toContain('Blended ECL: 4.50%')
  })

  it('removes an old result while a new one is worked out', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    w.vm.results = { overall_rating: 'AAA', overall_ecl: 0.5, streams: [] }
    http.post.mockImplementation(() => new Promise(() => {}))
    await nextTick()
    await button(w, 'Run Calculation').trigger('click')
    expect(w.vm.results).toBeNull()
    expect(w.vm.calculating).toBe(true)
  })

  it('keeps the page working when the server refuses', async () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {})
    http.post.mockImplementation(() => Promise.reject({ response: { data: { message: 'bad' } } }))
    const w = await open()
    w.vm.modelType = 'ifrs9'
    await nextTick()
    await button(w, 'Run Calculation').trigger('click')
    await tick()
    expect(w.vm.results).toBeNull()
    expect(w.vm.calculating).toBe(false)
    spy.mockRestore()
  })
})

describe('saving a session', () => {
  it('the Save session button waits for a result to save', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    await nextTick()
    expect(button(w, 'Save Session')?.attributes('disabled')).toBeDefined()
    w.vm.results = { overall_rating: 'A', overall_ecl: 3, streams: [] }
    await nextTick()
    expect(button(w, 'Save Session').attributes('disabled')).toBeUndefined()
  })

  it('the Save button in the box cannot be used without a name', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    w.vm.results = { overall_rating: 'A', overall_ecl: 3, streams: [] }
    await nextTick()
    await button(w, 'Save Session').trigger('click')
    // the save box is a ZvModal now, shown on the page body
    const save = () => [...document.body.querySelectorAll('[role="dialog"] button')].find((b) => b.textContent.trim() === 'Save')
    expect(save().disabled).toBe(true)
    w.vm.sessionName = '   '
    await nextTick()
    expect(save().disabled).toBe(true)
    await w.vm.saveSession()
    expect(http.post).not.toHaveBeenCalled()
    w.vm.sessionName = 'Q4'
    await nextTick()
    expect(save().disabled).toBe(false)
  })

  it('sends the figures with the trimmed name and shows it in the history', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { session: SESSION(9, 'Q4 review', 'A', 3.2) } }))
    const w = await open()
    w.vm.modelType = 'ifrs9'
    w.vm.sessionName = '  Q4 review  '
    await w.vm.saveSession()
    await tick()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toContain('company.credit-rating.save')
    expect(body.session_name).toBe('Q4 review')
    expect(w.vm.savedSessions[0].session_name).toBe('Q4 review')
    expect(w.vm.showSaveModal).toBe(false)
    expect(w.vm.sessionName).toBe('')
    expect(w.vm.showHistory).toBe(true)
  })
})

describe('the session history', () => {
  const sessions = [SESSION(1, 'Q1 review', 'AA', 1.5), SESSION(2, 'Q2 review', 'BB', 7.1, 'npl')]

  it('lists every saved session with its rating', async () => {
    const w = await open({ sessions })
    w.vm.showHistory = true
    await nextTick()
    expect(text(w)).toContain('Q1 review')
    expect(text(w)).toContain('Q2 review')
    expect(text(w)).toContain('AA')
    expect(text(w)).toContain('IFRS 9')
    expect(text(w)).toContain('NPL')
  })

  it('loading a session puts its model and figures back into the form', async () => {
    const w = await open({ sessions })
    w.vm.loadSession(sessions[0])
    expect(w.vm.modelType).toBe('ifrs9')
    expect(w.vm.inputs.leasing.total_portfolio).toBe(1000)
    expect(w.vm.inputs.leasing.stage1_balance).toBe(900)
    expect(w.vm.showHistory).toBe(false)
  })

  it('ignores a stream in the session that this company no longer has', async () => {
    const w = await open({ sessions })
    w.vm.loadSession({ model_type: 'ifrs9', streams: [{ stream_key: 'sukuk', inputs: { total_portfolio: 5 } }] })
    expect(w.vm.inputs.sukuk).toBeUndefined()
  })

  it('deleting asks first and removes the session when confirmed', async () => {
    const w = await open({ sessions })
    await w.vm.deleteSession(1)
    expect(window.confirm).toHaveBeenCalled()
    expect(http.delete.mock.calls[0][0]).toContain('company.credit-rating.destroy')
    expect(w.vm.savedSessions.map((s) => s.id)).toEqual([2])
  })

  it('deleting does nothing when the user says no', async () => {
    window.confirm.mockReturnValue(false)
    const w = await open({ sessions })
    await w.vm.deleteSession(1)
    expect(http.delete).not.toHaveBeenCalled()
    expect(w.vm.savedSessions).toHaveLength(2)
  })

  it('compare lets the user pick two sessions and no more', async () => {
    const w = await open({ sessions: [...sessions, SESSION(3, 'Q3 review', 'A', 3)] })
    w.vm.toggleCompare(1)
    w.vm.toggleCompare(2)
    w.vm.toggleCompare(3)
    expect(w.vm.compareSelected).toEqual([1, 2])
    expect(w.vm.compareSessionObjects.map((s) => s.session_name)).toEqual(['Q1 review', 'Q2 review'])
  })

  it('picking a chosen session again removes it from the comparison', async () => {
    const w = await open({ sessions })
    w.vm.toggleCompare(1)
    w.vm.toggleCompare(1)
    expect(w.vm.compareSelected).toEqual([])
  })

  it('leaving compare mode forgets the choice', async () => {
    const w = await open({ sessions })
    w.vm.compareMode = true
    w.vm.toggleCompare(1)
    w.vm.exitCompare()
    expect(w.vm.compareMode).toBe(false)
    expect(w.vm.compareSelected).toEqual([])
  })
})

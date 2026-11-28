// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the portfolio credit rating in the ZAVERO design
//  Location: tests/js/tools/ZaveroCreditRating.test.js
//
//  The credit rating tool moves to ZAVERO: model choices and stream folds that are real buttons saying
//  their state, labelled ZAVERO fields, stage and score bars in their tones, the rating grade in its tone,
//  the saved sessions and their comparison in ZAVERO cards, and the save box in ZvModal — with no inline
//  colour. What it sends does not change.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { resetHttp, openPage, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=range]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')

const STREAMS = [{ key: 'leasing', label: 'Leasing' }, { key: 'ijara', label: 'Ijara Mortgage' }]
const SESSION = (id, name, rating, ecl, model = 'ifrs9') => ({
  id, session_name: name, created_at: '2026-11-01', model_type: model, overall_rating: rating, overall_ecl: ecl,
  streams: [{ stream_key: 'leasing', stream_label: 'Leasing', inputs: { total_portfolio: 1000, stage1_balance: 900 }, rating, weighted_ecl: ecl }],
})
const RESULTS = {
  overall_rating: 'BB', overall_ecl: 6.4, total_portfolio: 1000000,
  streams: [
    { stream_key: 'leasing', stream_label: 'Leasing', rating: 'BB', portfolio_balance: 600000, weighted_ecl: 6.1, suggested_ecl_min: 5, suggested_ecl_max: 8, weighted_score: 3.2, inputs: { total_portfolio: 600000 } },
    { stream_key: 'ijara', stream_label: 'Ijara Mortgage', rating: 'D', portfolio_balance: 400000, weighted_ecl: 30, suggested_ecl_min: 25, suggested_ecl_max: 100, weighted_score: 4.8, inputs: { total_portfolio: 400000 } },
  ],
}

beforeEach(() => { resetInertia(); resetHttp({ data: {} }); document.body.innerHTML = '' })
const open = (props = {}) => openPage('Tools/CreditRating.vue', { props: { company: { id: 4, name: 'Nile' }, activeStreams: STREAMS, sessions: [], ...props } })

describe('the portfolio credit rating in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing inline, in both models, with the results and the history open', async () => {
    const w = await open({ sessions: [SESSION(1, 'Q1', 'A', 2.1), SESSION(2, 'Q2', 'CCC', 12.4, 'npl')] })
    for (const model of ['ifrs9', 'npl']) {
      w.vm.modelType = model
      w.vm.openStreams.splice(0, w.vm.openStreams.length, 'leasing', 'ijara')
      w.vm.inputs.leasing.total_portfolio = 1000
      w.vm.inputs.leasing.stage1_balance = 600
      w.vm.results = RESULTS
      w.vm.showHistory = true
      await nextTick()
      expect(notZvIn(w.element)).toEqual([])
      expect(painted(w.element)).toEqual([])
    }
  })

  it('chooses the model with real buttons that say which one is chosen', async () => {
    const w = await open()
    const models = () => w.findAll('.cr-model')
    expect(models().map((b) => b.attributes('aria-pressed'))).toEqual(['false', 'false'])
    await models()[1].trigger('click')
    expect(w.vm.modelType).toBe('npl')
    expect(models().map((b) => [b.attributes('aria-pressed'), b.classes('on')])).toEqual([['false', false], ['true', true]])
  })

  it('folds a stream open with a button that says so, and labels every box inside', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    await nextTick()
    const acc = w.findAll('.cr-acc')[0]
    expect(acc.attributes('aria-expanded')).toBe('false')
    await acc.trigger('click')
    expect(acc.attributes('aria-expanded')).toBe('true')
    const boxes = [...w.element.querySelectorAll('.cr-panel input')]
    expect(boxes.filter((b) => !w.element.querySelector(`label[for="${b.id}"]`))).toEqual([])
    expect(w.findAll('.cr-stage-title').map((t) => t.classes().filter((c) => c.startsWith('tone-')))).toEqual([['tone-green'], ['tone-amber'], ['tone-red']])
  })

  it('draws the stage distribution in the stage tones', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    w.vm.openStreams.push('leasing')
    Object.assign(w.vm.inputs.leasing, { total_portfolio: 1000, stage1_balance: 600, stage2_balance: 300, stage3_balance: 100 })
    await nextTick()
    const bars = w.findAll('.cr-panel .cr-dist > span')
    expect(bars.map((b) => [b.classes(), b.attributes('style')])).toEqual([[['tone-green'], 'width: 60%;'], [['tone-amber'], 'width: 30%;'], [['tone-red'], 'width: 10%;']])
  })

  it('shows an NPL score in the tone of its level, on a labelled range', async () => {
    const w = await open()
    w.vm.modelType = 'npl'
    w.vm.openStreams.push('leasing')
    await nextTick()
    const score = w.find('.cr-inds .cr-score')
    expect(score.classes()).toContain('tone-green')
    const first = w.vm.nplIndicators[0].key
    w.vm.inputs.leasing[first] = 4
    await nextTick()
    expect(w.find('.cr-inds .cr-score').classes()).toContain('cr-orange')
    expect(w.find(`label[for="${w.find('.cr-range').attributes('id')}"]`).exists()).toBe(true)
  })

  it('shows the results in ZAVERO cards, each grade in its tone', async () => {
    const w = await open()
    w.vm.modelType = 'npl'
    w.vm.results = RESULTS
    await nextTick()
    expect(w.find('.cr-overall').classes()).toContain('tone-amber')
    expect(w.find('.cr-overall .cr-big').text()).toBe('BB')
    const grades = w.findAll('.cr-results .cr-grade')
    expect(grades.map((g) => [g.text(), g.classes().filter((c) => c.startsWith('tone-') || c.startsWith('cr-o') || c === 'cr-deep')])).toEqual([['BB', ['tone-amber']], ['D', ['cr-deep']]])
    expect(w.findAll('.cr-results .cr-scorebar > span').map((s) => [s.classes(), s.attributes('style')])).toEqual([[['tone-amber'], 'width: 64%;'], [['cr-deep'], 'width: 96%;']])
  })

  it('lists the saved sessions in ZAVERO cards and marks the two chosen to compare, then compares them', async () => {
    const w = await open({ sessions: [SESSION(1, 'Q1', 'A', 2.1), SESSION(2, 'Q2', 'CCC', 12.4)] })
    const history = w.findAll('.pagehead .actions button')[0]
    expect(history.attributes('aria-expanded')).toBe('false')
    await history.trigger('click')
    expect(history.attributes('aria-expanded')).toBe('true')
    const cards = () => w.findAll('.cr-session')
    expect(cards()[1].find('.cr-grade').classes()).toContain('tone-red')
    expect(cards()[0].findAll('.btn').map((b) => [b.text(), b.classes('dng')])).toEqual([['Load & Edit', false], ['Export XLSX', false], ['Delete', true]])
    await w.findAll('button').find((b) => b.text() === 'Compare two sessions').trigger('click')
    await cards()[0].trigger('click')
    await cards()[1].trigger('click')
    expect(cards().map((c) => c.classes('on'))).toEqual([true, true])
    expect(w.find('.cr-compare .cr-cmp').exists()).toBe(true)
    expect(w.findAll('.cr-compare .cr-cmp-card').map((c) => c.find('.cr-big').classes().filter((k) => k.startsWith('tone-')))).toEqual([['tone-green'], ['tone-red']])
    expect(painted(w.find('.cr-compare').element)).toEqual([])
  })

  it('compares only the two chosen sessions, each stream with its grade in its tone and its ECL', async () => {
    const w = await open({ sessions: [SESSION(1, 'Q1', 'A', 2.1), SESSION(2, 'Q2', 'CCC', 12.4), SESSION(3, 'Q3', 'B', 7.5, 'npl')] })
    await w.findAll('.pagehead .actions button')[0].trigger('click')
    await w.findAll('button').find((b) => b.text() === 'Compare two sessions').trigger('click')
    const cards = () => w.findAll('.cr-session')
    await cards()[0].trigger('click')
    expect(w.find('.cr-compare').exists()).toBe(false)
    await cards()[2].trigger('click')
    const cols = w.findAll('.cr-compare .cr-cmp-col')
    expect(cols.map((c) => c.findAll('.cr-cmp-card p').map((p) => p.text().trim()))).toEqual([
      ['Q1', '2026-11-01 · IFRS 9', 'Blended ECL', '2.10%'], ['Q3', '2026-11-01 · NPL', 'Blended ECL', '7.50%'],
    ])
    expect(cols.map((c) => c.findAll('.cr-cmp-row').map((r) => [r.find('span').text(), r.find('strong').text(), r.find('strong').classes().filter((k) => k.startsWith('tone-') || k === 'cr-orange'), r.find('.small').text()]))).toEqual([
      [['Leasing', 'A', ['tone-green'], '2.10%']], [['Leasing', 'B', ['cr-orange'], '7.50%']],
    ])
  })

  it('drops a deleted session from the comparison, so another one can be chosen', async () => {
    const confirm = window.confirm
    window.confirm = vi.fn(() => true)
    try {
      const w = await open({ sessions: [SESSION(1, 'Q1', 'A', 2.1), SESSION(2, 'Q2', 'CCC', 12.4), SESSION(3, 'Q3', 'B', 7.5)] })
      await w.findAll('.pagehead .actions button')[0].trigger('click')
      await w.findAll('button').find((b) => b.text() === 'Compare two sessions').trigger('click')
      const cards = () => w.findAll('.cr-session')
      await cards()[0].trigger('click')
      await cards()[1].trigger('click')
      await cards()[1].find('.dng').trigger('click')
      await tick()
      expect(cards().map((c) => c.find('strong').text())).toEqual(['Q1', 'Q3'])
      expect(w.find('.cr-compare').exists()).toBe(false)
      await cards()[1].trigger('click')
      expect(cards().map((c) => c.classes('on'))).toEqual([true, true])
      expect(w.findAll('.cr-compare .cr-cmp-card > p:first-child strong').map((s) => s.text())).toEqual(['Q1', 'Q3'])
    } finally {
      window.confirm = confirm
    }
  })

  it('leaves the compare mode when fewer than two sessions are left, and closes the card when the last one is deleted', async () => {
    const confirm = window.confirm
    window.confirm = vi.fn(() => true)
    try {
      const w = await open({ sessions: [SESSION(1, 'Q1', 'A', 2.1), SESSION(2, 'Q2', 'CCC', 12.4)] })
      const historyButton = () => w.findAll('.pagehead .actions button').find((b) => b.text().startsWith('History'))
      const sessionsCard = () => w.findAll('section.card').find((c) => c.text().includes('Saved Sessions'))
      await historyButton().trigger('click')
      expect(w.findAll('button').find((b) => b.text() === 'Compare two sessions').attributes('disabled')).toBeUndefined()
      await w.findAll('button').find((b) => b.text() === 'Compare two sessions').trigger('click')
      const cards = () => w.findAll('.cr-session')
      await cards()[0].trigger('click')
      // one of two deleted: the card stays open, but one session cannot be compared, so the compare mode ends
      await cards()[1].find('.dng').trigger('click')
      await tick()
      expect(cards().map((c) => c.find('strong').text())).toEqual(['Q1'])
      expect(sessionsCard()).toBeTruthy()
      expect(w.vm.compareMode).toBe(false)
      const compareButton = w.findAll('button').find((b) => b.text() === 'Compare two sessions')
      expect([compareButton.attributes('disabled'), compareButton.attributes('title')]).toEqual(['', 'Save at least two sessions to compare'])
      // the last one deleted: no empty card is left open, and no compare mode waits for it
      await cards()[0].find('.dng').trigger('click')
      await tick()
      expect(sessionsCard()).toBeUndefined()
      expect(historyButton()).toBeUndefined()
      expect([w.vm.showHistory, w.vm.compareMode, w.vm.compareSelected]).toEqual([false, false, []])
    } finally {
      window.confirm = confirm
    }
  })

  it('saves a session from the ZAVERO dialog', async () => {
    const w = await open()
    w.vm.modelType = 'ifrs9'
    w.vm.results = RESULTS
    await nextTick()
    await w.findAll('button').find((b) => b.text() === 'Save Session').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Save Session')
    expect(dialog().querySelector('label[for="cr-session-name"]').textContent).toBe('Session Name')
    expect(dialog().querySelector('#cr-session-name').classList.contains('inp')).toBe(true)
  })
})

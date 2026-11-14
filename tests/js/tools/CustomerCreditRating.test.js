// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Customer Credit Rating screen
//  Location: tests/js/tools/CustomerCreditRating.test.js
//
//  Choosing the product, scoring the criteria (universal + product add-ons),
//  the weights, the KPI policy check (pass / fail, thresholds changed),
//  what is sent on Calculate and Save, and the History and Compare tabs.
//  (The score and grade maths is on the server: tested in the PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { http, resetHttp, serverRefuses, openPage, button, text, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGE = 'Tools/CustomerCreditRating.vue'
const PROPS = {
  productTypes: ['leasing', 'ijara_mortgage'],
  universalCriteria: [{ key: 'u1', label: 'Credit history', name: 'Credit history' }, { key: 'u2', label: 'Cash flow', name: 'Cash flow' }],
  productCriteria: {
    leasing: [{ key: 'p1', label: 'Asset quality', name: 'Asset quality' }],
    ijara_mortgage: [{ key: 'p2', label: 'Property value', name: 'Property value' }],
  },
  weightsByProduct: { leasing: { u1: 30, u2: 30, p1: 40 } },
  kpiDefaults: [
    { kpi_key: 'dscr', kpi_label: 'DSCR', threshold_value: 1.2, threshold_operator: 'gte' },
    { kpi_key: 'ltv', kpi_label: 'LTV', threshold_value: 80, threshold_operator: 'lte' },
  ],
  sessions: [],
  gradeScale: [],
}
const SAVED = (id, name, score, flags) => ({
  id, session_name: name, product_type: 'leasing', created_at: '2026-11-01', overall_score: score, overall_grade: 'A', recommendation: 'Approve — With conditions', red_flags_count: flags,
  criteria_scores: [{ criterion_key: 'u1', score: 5, notes: 'solid' }, { criterion_key: 'p1', score: 2, notes: '' }],
  kpi_checks: [{ kpi_key: 'dscr', threshold_value: 1.5, actual_value: 1.8, threshold_overridden: true, passed: true }],
})
const open = (extra = {}) => openPage(PAGE, { props: { ...PROPS, ...extra } })
const kpi = (w, key) => w.vm.sessionKpis.find((k) => k.kpi_key === key)

beforeEach(() => {
  resetHttp({ data: { overall_score: 72.4, overall_grade: 'A', recommendation: 'Approve — With conditions', red_flags_count: 0, kpi_results: [] } })
})

describe('choosing the product', () => {
  it('starts on the first product', async () => {
    const w = await open()
    expect(w.vm.selectedProduct).toBe('leasing')
  })

  it('the criteria are the universal ones plus the product add-ons', async () => {
    const w = await open()
    expect(w.vm.allCriteria.map((c) => [c.key, c.layer])).toEqual([['u1', 'universal'], ['u2', 'universal'], ['p1', 'product']])
    w.vm.selectProduct('ijara_mortgage')
    await nextTick()
    expect(w.vm.allCriteria.map((c) => c.key)).toEqual(['u1', 'u2', 'p2'])
  })

  it('changing product clears the scores, notes, result and name', async () => {
    const w = await open()
    w.vm.setScore('u1', 5)
    w.vm.criterionNotes = { u1: 'x' }
    w.vm.result = { overall_score: 50 }
    w.vm.sessionName = 'draft'
    w.vm.selectProduct('ijara_mortgage')
    expect(w.vm.criterionScores).toEqual({})
    expect(w.vm.criterionNotes).toEqual({})
    expect(w.vm.result).toBeNull()
    expect(w.vm.sessionName).toBe('')
  })

  it('changing product also puts the KPI figures back to empty', async () => {
    const w = await open()
    kpi(w, 'dscr').actual_value = 2
    w.vm.selectProduct('ijara_mortgage')
    expect(kpi(w, 'dscr').actual_value).toBeNull()
  })
})

describe('scores and weights', () => {
  it('a criterion with no score yet counts as 0 on screen', async () => {
    const w = await open()
    expect(w.vm.scoreFor('u1')).toBe(0)
    w.vm.setScore('u1', 4)
    expect(w.vm.scoreFor('u1')).toBe(4)
  })

  it('scores 4 and 5 are high, 3 is middle, 1 and 2 are low', async () => {
    const w = await open()
    expect([5, 4].map(w.vm.scoreClass)).toEqual(['score-btn--high', 'score-btn--high'])
    expect(w.vm.scoreClass(3)).toBe('score-btn--mid')
    expect([2, 1].map(w.vm.scoreClass)).toEqual(['score-btn--low', 'score-btn--low'])
  })

  it('uses the weights the company saved for the product', async () => {
    const w = await open()
    expect(w.vm.getWeight('p1')).toBe(40)
    expect(w.vm.totalWeight).toBe(100)
    expect(w.vm.weightTotalOk).toBe(true)
    expect(text(w)).toContain('(balanced)')
  })

  it('shares 100% equally when no weights were saved for the product', async () => {
    const w = await open()
    w.vm.selectProduct('ijara_mortgage')
    await nextTick()
    expect(w.vm.getWeight('u1')).toBeCloseTo(33.333, 2)
    expect(w.vm.weightTotalOk).toBe(true)
  })

  it('warns when saved weights do not add up to 100', async () => {
    const w = await open({ weightsByProduct: { leasing: { u1: 30, u2: 30, p1: 20 } } })
    expect(w.vm.totalWeight).toBe(80)
    expect(w.vm.weightTotalOk).toBe(false)
    expect(text(w)).toContain('weights should sum to 100%')
  })
})

describe('the KPI policy check', () => {
  it('is empty until an actual value is typed', async () => {
    const w = await open()
    expect(w.vm.kpiPassed(kpi(w, 'dscr'))).toBeNull()
    expect(w.vm.kpiPassClass(kpi(w, 'dscr'))).toContain('text-slate-500')
  })

  it('"at least" passes when the actual is equal or above the threshold', async () => {
    const w = await open()
    kpi(w, 'dscr').actual_value = 1.2
    expect(w.vm.kpiPassed(kpi(w, 'dscr'))).toBe(true)
    kpi(w, 'dscr').actual_value = 1.19
    expect(w.vm.kpiPassed(kpi(w, 'dscr'))).toBe(false)
    expect(w.vm.kpiPassClass(kpi(w, 'dscr'))).toContain('text-red-400')
  })

  it('"at most" passes when the actual is equal or below the threshold', async () => {
    const w = await open()
    kpi(w, 'ltv').actual_value = 80
    expect(w.vm.kpiPassed(kpi(w, 'ltv'))).toBe(true)
    kpi(w, 'ltv').actual_value = 80.5
    expect(w.vm.kpiPassed(kpi(w, 'ltv'))).toBe(false)
  })

  it('a threshold typed over the default is marked as changed, and putting it back clears the mark', async () => {
    const w = await open()
    kpi(w, 'dscr').threshold_value = 1.5
    w.vm.markOverridden(kpi(w, 'dscr'))
    expect(kpi(w, 'dscr').threshold_overridden).toBe(true)
    expect(w.vm.overriddenCount).toBe(1)
    kpi(w, 'dscr').threshold_value = 1.2
    w.vm.markOverridden(kpi(w, 'dscr'))
    expect(w.vm.overriddenCount).toBe(0)
  })

  it('names a KPI by its label, or by its key when it is unknown', async () => {
    const w = await open()
    expect(w.vm.kpiLabel('dscr')).toBe('DSCR')
    expect(w.vm.kpiLabel('mystery')).toBe('mystery')
  })
})

describe('Calculate', () => {
  it('sends the product, every criterion with its weight, and the KPI checks', async () => {
    const w = await open()
    w.vm.setScore('u1', 5)
    w.vm.criterionNotes = { u1: 'strong' }
    kpi(w, 'dscr').actual_value = 1.5
    await nextTick()
    await w.vm.runCalculation()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toContain('company.customer-credit.calculate')
    expect(body.product_type).toBe('leasing')
    expect(body.criteria).toEqual([
      { key: 'u1', layer: 'universal', weight: 30, score: 5, notes: 'strong' },
      { key: 'u2', layer: 'universal', weight: 30, score: 3, notes: '' },
      { key: 'p1', layer: 'product', weight: 40, score: 3, notes: '' },
    ])
    expect(body.kpi_checks[0]).toMatchObject({ kpi_key: 'dscr', actual_value: 1.5, threshold_value: 1.2 })
  })

  it('a criterion that was not scored is sent as a middle score of 3', async () => {
    const w = await open()
    await w.vm.runCalculation()
    expect(http.post.mock.calls[0][1].criteria.every((c) => c.score === 3)).toBe(true)
  })

  it('shows the grade, the recommendation and a clear KPI line', async () => {
    const w = await open()
    await w.vm.runCalculation()
    await tick()
    expect(text(w)).toContain('Approve — With conditions')
    expect(text(w)).toContain('0 KPIs')
    expect(text(w)).toContain('all clear')
  })

  it('says how many KPI thresholds were not met', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { overall_score: 40, overall_grade: 'B', recommendation: 'Reject — High risk', red_flags_count: 2, kpi_results: [{ kpi_key: 'dscr', passed: false }, { kpi_key: 'ltv', passed: false }, { kpi_key: 'x', passed: true }] } }))
    const w = await open()
    await w.vm.runCalculation()
    await tick()
    expect(text(w)).toContain('2 KPIs')
    expect(text(w)).toContain('below threshold')
    expect(w.vm.failedKpis).toHaveLength(2)
  })

  it('shows the message the server gives when it refuses', async () => {
    http.post.mockImplementation(() => serverRefuses({ message: 'Weights are missing.' }))
    const w = await open()
    await w.vm.runCalculation()
    await tick()
    expect(w.vm.error).toBe('Weights are missing.')
    expect(text(w)).toContain('Weights are missing.')
  })

  it('shows the field errors when the server lists them', async () => {
    http.post.mockImplementation(() => serverRefuses({ errors: { criteria: ['Score must be 1-5.'], product_type: ['Unknown product.'] } }))
    const w = await open()
    await w.vm.runCalculation()
    expect(w.vm.error).toBe('Score must be 1-5. | Unknown product.')
  })

  it('shows a plain message when the server cannot be reached', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('network')))
    const w = await open()
    await w.vm.runCalculation()
    await tick()
    expect(w.vm.error).toBe('Calculation failed. Please check inputs.')
  })

  it('the error can be closed', async () => {
    http.post.mockImplementation(() => serverRefuses({ message: 'Nope' }))
    const w = await open()
    await w.vm.runCalculation()
    await tick()
    await button(w, '✕').trigger('click')
    expect(w.vm.error).toBeNull()
  })
})

describe('saving', () => {
  it('does nothing without a name', async () => {
    const w = await open()
    w.vm.sessionName = '   '
    await w.vm.saveSession()
    expect(http.post).not.toHaveBeenCalled()
  })

  it('sends the trimmed name with the figures, then opens History', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { success: true, session: SAVED(5, 'Acme Ltd', 71, 0) } }))
    const w = await open()
    w.vm.sessionName = '  Acme Ltd '
    await w.vm.saveSession()
    await tick()
    const [url, body] = http.post.mock.calls[0]
    expect(url).toContain('company.customer-credit.save')
    expect(body.session_name).toBe('Acme Ltd')
    expect(w.vm.activeTab).toBe('history')
    expect(w.vm.sessionName).toBe('')
  })

  it('the session just saved is listed in History straight away', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { success: true, session: SAVED(5, 'Acme Ltd', 71, 0) } }))
    const w = await open()
    w.vm.sessionName = 'Acme Ltd'
    await w.vm.saveSession()
    await tick()
    expect(text(w)).toContain('Acme Ltd')
  })

  it('shows a message when saving fails', async () => {
    http.post.mockImplementation(() => Promise.reject(new Error('network')))
    const w = await open()
    w.vm.sessionName = 'Acme'
    await w.vm.saveSession()
    expect(w.vm.error).toBe('Save failed. Please try again.')
  })
})

describe('the History tab', () => {
  const sessions = [SAVED(1, 'Acme Ltd', 71, 0), SAVED(2, 'Beta Co', 48, 2)]

  it('says so when there is nothing saved', async () => {
    const w = await open()
    w.vm.activeTab = 'history'
    await nextTick()
    expect(w.findAll('.history-row')).toHaveLength(0)
  })

  it('lists every saved session with its product, grade and red flags', async () => {
    const w = await open({ sessions })
    w.vm.activeTab = 'history'
    await nextTick()
    expect(w.findAll('.history-row')).toHaveLength(2)
    expect(text(w)).toContain('Acme Ltd')
    expect(text(w)).toContain('Leasing')
  })

  it('reloading a session restores its scores, notes, KPI figures and result', async () => {
    const w = await open({ sessions })
    w.vm.reloadSession(sessions[0])
    expect(w.vm.criterionScores).toEqual({ u1: 5, p1: 2 })
    expect(w.vm.criterionNotes.u1).toBe('solid')
    expect(kpi(w, 'dscr')).toMatchObject({ actual_value: 1.8, threshold_value: 1.5, threshold_overridden: true })
    expect(kpi(w, 'ltv').actual_value).toBeNull()
    expect(w.vm.result.overall_grade).toBe('A')
    expect(w.vm.sessionName).toBe('Acme Ltd')
    expect(w.vm.activeTab).toBe('assess')
  })

  it('asks before deleting, and Cancel keeps the session', async () => {
    const w = await open({ sessions })
    w.vm.confirmDelete(sessions[0])
    await nextTick()
    expect(w.vm.deleteTarget.id).toBe(1)
    await button(w, 'Cancel').trigger('click')
    expect(w.vm.deleteTarget).toBeNull()
    expect(http.delete).not.toHaveBeenCalled()
  })

  it('deleting calls the server and the session disappears from the list', async () => {
    const w = await open({ sessions })
    w.vm.activeTab = 'history'
    w.vm.confirmDelete(sessions[0])
    await nextTick()
    await w.vm.deleteSession()
    await tick()
    expect(http.delete.mock.calls[0][0]).toContain('company.customer-credit.destroy')
    expect(w.vm.deleteTarget).toBeNull()
    expect(w.findAll('.history-row')).toHaveLength(1)
    expect(text(w)).not.toContain('Acme Ltd')
  })

  it('shows a message when the delete fails', async () => {
    http.delete.mockImplementation(() => Promise.reject(new Error('x')))
    const w = await open({ sessions })
    w.vm.confirmDelete(sessions[0])
    await w.vm.deleteSession()
    expect(w.vm.error).toBe('Delete failed. Please try again.')
  })
})

describe('the Compare tab', () => {
  const a = SAVED(1, 'Acme Ltd', 71, 0)
  const b = SAVED(2, 'Beta Co', 48, 2)

  it('offers every saved session in both lists', async () => {
    const w = await open({ sessions: [a, b] })
    w.vm.activeTab = 'compare'
    await nextTick()
    expect(w.findAll('select')[0].findAll('option').filter((o) => o.text().includes('Co') || o.text().includes('Ltd'))).toHaveLength(2)
  })

  it('also offers a session saved a moment ago', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { success: true, session: SAVED(7, 'Fresh Session', 60, 0) } }))
    const w = await open({ sessions: [a] })
    w.vm.sessionName = 'Fresh Session'
    await w.vm.saveSession()
    w.vm.activeTab = 'compare'
    await nextTick()
    expect(w.findAll('select')[0].text()).toContain('Fresh Session')
  })

  it('finds the two chosen sessions', async () => {
    const w = await open({ sessions: [a, b] })
    w.vm.compareA = 1
    w.vm.compareB = 2
    expect(w.vm.sessionA.session_name).toBe('Acme Ltd')
    expect(w.vm.sessionB.session_name).toBe('Beta Co')
  })

  it('shows the higher score and the fewer red flags in green', async () => {
    const w = await open()
    const score = w.vm.compareFields.find((f) => f.key === 'overall_score')
    const flags = w.vm.compareFields.find((f) => f.key === 'red_flags_count')
    expect(w.vm.compareValueClass(score, a, b)).toContain('text-green-400')
    expect(w.vm.compareValueClass(score, b, a)).not.toContain('text-green-400')
    expect(w.vm.compareValueClass(flags, a, b)).toContain('text-green-400')
    expect(w.vm.compareValueClass(flags, b, a)).not.toContain('text-green-400')
  })

  it('writes the compare rows readably', async () => {
    const w = await open()
    const f = (key) => w.vm.compareFields.find((x) => x.key === key).format(a)
    expect(f('overall_score')).toBe('71.0 / 100')
    expect(f('red_flags_count')).toBe('0 KPI(s)')
    expect(f('product_type')).toBe('Leasing')
  })
})

describe('small helpers', () => {
  it('names the products', async () => {
    const w = await open()
    expect(w.vm.formatProductLabel('micro_finance')).toBe('Microfinance')
    expect(w.vm.formatProductLabel('sukuk')).toBe('Sukuk')
    expect(w.vm.formatProductLabel('new_thing')).toBe('new_thing')
  })

  it('colours each grade and uses grey for an unknown one', async () => {
    const w = await open()
    expect(w.vm.gradeColor('AAA')).toBe('#22c55e')
    expect(w.vm.gradeColor('D')).toBe('#ef4444')
    expect(w.vm.gradeColor('?')).toBe('#94a3b8')
  })

  it('writes a figure with one decimal, or a dash', async () => {
    const w = await open()
    expect(w.vm.fmt(72.46)).toBe('72.5')
    expect(w.vm.fmt(null)).toBe('—')
  })
})

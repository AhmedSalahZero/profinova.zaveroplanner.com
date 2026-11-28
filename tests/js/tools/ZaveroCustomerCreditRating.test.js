// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the customer credit rating in the ZAVERO design
//  Location: tests/js/tools/ZaveroCustomerCreditRating.test.js
//
//  The customer credit rating tool moves to ZAVERO: sub-tabs, product and score buttons that say their
//  state, labelled ZAVERO fields, a ZAVERO table for the KPI policy check, the result in tiles with the
//  grade in its tone, the grade scale in the tones of the grades, the saved sessions in ZAVERO cards,
//  the comparison in a ZAVERO table and the delete question in ZvModal — with no inline colour. What it
//  sends does not change.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import fs from 'node:fs'
import path from 'node:path'
import { http, resetHttp, openPage, tick, serverRefuses } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const parts = (el) => [...el.children].map((c) => clean(c.textContent))
const dialog = () => document.body.querySelector('[role="dialog"]')
const tones = (el) => el.classes().filter((c) => c.startsWith('tone-') || c.startsWith('cc-lime') || c === 'cc-orange' || c === 'cc-deep')

const PROPS = {
  company: { id: 4, name: 'Nile' },
  productTypes: ['leasing', 'ijara_mortgage'],
  universalCriteria: [{ key: 'u1', label: 'Credit history', description: 'Past repayments' }, { key: 'u2', label: 'Cash flow', description: 'Monthly surplus' }],
  productCriteria: { leasing: [{ key: 'p1', label: 'Asset quality', description: 'Resale value' }], ijara_mortgage: [{ key: 'p2', label: 'Property value', description: 'Market value' }] },
  weightsByProduct: { leasing: { u1: 30, u2: 30, p1: 40 } },
  kpiDefaults: [
    { kpi_key: 'dscr', kpi_label: 'DSCR', unit: 'x', threshold_value: 1.2, threshold_operator: 'gte' },
    { kpi_key: 'ltv', kpi_label: 'LTV', unit: '%', threshold_value: 80, threshold_operator: 'lte' },
  ],
  sessions: [],
  gradeScale: [
    { grade: 'AAA', min: 85, max: 100, color: '#22c55e' }, { grade: 'AA', min: 75, max: 84, color: '#4ade80' }, { grade: 'A', min: 65, max: 74, color: '#a3e635' },
    { grade: 'BBB', min: 55, max: 64, color: '#facc15' }, { grade: 'BB', min: 45, max: 54, color: '#fb923c' }, { grade: 'B', min: 35, max: 44, color: '#f87171' }, { grade: 'D', min: 0, max: 34, color: '#ef4444' },
  ],
}
const SAVED = (id, name, score, grade, flags) => ({
  id, session_name: name, product_type: 'leasing', created_at: '2026-11-01', overall_score: score, overall_grade: grade, recommendation: 'Approve — With conditions', red_flags_count: flags,
  criteria_scores: [{ criterion_key: 'u1', score: 5, notes: '' }], kpi_checks: [{ kpi_key: 'dscr', threshold_value: 1.2, actual_value: 1.0, threshold_overridden: false, passed: false }],
})
const RESULT = { overall_score: 72.4, overall_grade: 'A', recommendation: 'Approve — With conditions', red_flags_count: 1, kpi_results: [{ kpi_key: 'dscr', threshold_operator: 'gte', threshold_value: 1.2, actual_value: 1, passed: false }, { kpi_key: 'ltv', passed: true }] }

beforeEach(() => { resetHttp({ data: RESULT }); document.body.innerHTML = '' })
const open = (extra = {}) => openPage('Tools/CustomerCreditRating.vue', { props: { ...PROPS, ...extra } })
const kpi = (w, key) => w.vm.sessionKpis.find((k) => k.kpi_key === key)
const tab = (w, name) => w.findAll('nav.subtabs button').find((b) => clean(b.text()).startsWith(name))

describe('the customer credit rating in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing inline, on every tab, with a result, a refusal and the delete question open', async () => {
    const w = await open({ sessions: [SAVED(1, 'Acme Ltd', 71, 'A', 0), SAVED(2, 'Beta Co', 48, 'BB', 2)] })
    kpi(w, 'dscr').threshold_overridden = true
    kpi(w, 'dscr').actual_value = 1
    w.vm.result = RESULT
    w.vm.error = 'Weights are missing.'
    await nextTick()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    for (const name of ['history', 'compare']) {
      w.vm.activeTab = name
      w.vm.compareA = 1
      w.vm.compareB = 2
      await nextTick()
      expect(notZvIn(w.element)).toEqual([])
      expect(painted(w.element)).toEqual([])
    }
    w.vm.confirmDelete(w.vm.localSessions[0])
    await nextTick()
    expect(painted(dialog())).toEqual([])
  })

  it('switches the tabs with ZAVERO sub-tabs that say which one is on, the count of saved sessions as a badge', async () => {
    const w = await open({ sessions: [SAVED(1, 'Acme Ltd', 71, 'A', 0), SAVED(2, 'Beta Co', 48, 'BB', 2)] })
    const tabs = () => w.findAll('nav.subtabs button').map((b) => [clean(b.text()), b.attributes('aria-pressed'), b.classes('on')])
    expect(tabs()).toEqual([['New Assessment', 'true', true], ['History 2', 'false', false], ['Compare', 'false', false]])
    expect(tab(w, 'History').find('.badge').text()).toBe('2')
    await tab(w, 'History').trigger('click')
    expect(w.vm.activeTab).toBe('history')
    expect(tabs().map((t) => t[1])).toEqual(['false', 'true', 'false'])
    await tab(w, 'Compare').trigger('click')
    expect(w.vm.activeTab).toBe('compare')
    expect((await open()).find('nav.subtabs .badge').exists()).toBe(false)
  })

  it('chooses the product with buttons that say which one is chosen', async () => {
    const w = await open()
    const products = () => w.findAll('.cc-products button').map((b) => [b.text(), b.attributes('aria-pressed'), b.classes('btn-line')])
    expect(products()).toEqual([['Leasing', 'true', false], ['Ijara Mortgage', 'false', true]])
    await w.findAll('.cc-products button')[1].trigger('click')
    expect(w.vm.selectedProduct).toBe('ijara_mortgage')
    expect(products()).toEqual([['Leasing', 'false', true], ['Ijara Mortgage', 'true', false]])
    expect(w.findAll('.cc-crit .cc-crit-label').map((l) => l.text())).toEqual(['Credit history', 'Cash flow', 'Property value'])
  })

  it('scores each criterion with labelled buttons, the chosen one in the tone of its level, with a labelled note box', async () => {
    const w = await open()
    const rows = () => w.findAll('.cc-crit')
    expect(rows().map((r) => r.find('.cc-weight').text())).toEqual(['30.0%', '30.0%', '40.0%'])
    expect(rows()[0].findAll('.cc-scores button').map((b) => b.attributes('aria-label'))).toEqual([1, 2, 3, 4, 5].map((s) => `Credit history score ${s}`))
    const pick = async (row, s) => { await rows()[row].findAll('.cc-scores button')[s - 1].trigger('click') }
    await pick(0, 5); await pick(1, 3); await pick(2, 2)
    expect(w.vm.criterionScores).toEqual({ u1: 5, u2: 3, p1: 2 })
    expect(rows().map((r) => r.findAll('.cc-scores button').map((b) => [b.attributes('aria-pressed'), tones(b)]))).toEqual([
      [['false', []], ['false', []], ['false', []], ['false', []], ['true', ['tone-green']]],
      [['false', []], ['false', []], ['true', ['tone-amber']], ['false', []], ['false', []]],
      [['false', []], ['true', ['tone-red']], ['false', []], ['false', []], ['false', []]],
    ])
    await pick(0, 4)
    expect(tones(rows()[0].findAll('.cc-scores button')[3])).toEqual(['tone-green'])
    const note = rows()[0].find('textarea')
    expect([note.attributes('aria-label'), note.classes('inp')]).toEqual(['Credit history notes', true])
    await note.setValue('solid')
    expect(w.vm.criterionNotes.u1).toBe('solid')
  })

  it('writes the weight total in green when the weights make 100 and in amber when they do not', async () => {
    const total = async (weights) => { const w = await open({ weightsByProduct: { leasing: weights } }); const t = w.find('.cc-total'); return [clean(t.text()), t.classes().filter((c) => c === 'pos' || c === 't-amber')] }
    expect(await total({ u1: 30, u2: 30, p1: 40 })).toEqual(['✓ Total weight: 100.0% (balanced)', ['pos']])
    expect(await total({ u1: 30, u2: 30, p1: 20 })).toEqual(['⚠ Total weight: 80.0% — weights should sum to 100%', ['t-amber']])
  })

  it('checks the KPIs in a ZAVERO table with labelled boxes, each result in green or red', async () => {
    const w = await open()
    const rows = () => w.findAll('.cc-kpis tbody tr')
    expect(w.findAll('.cc-kpis thead th').map((th) => th.text())).toEqual(['KPI', 'Operator', 'Threshold', 'Actual Value', 'Result'])
    expect(rows().map((r) => r.findAll('input').map((i) => [i.attributes('aria-label'), i.classes('inp')]))).toEqual([
      [['DSCR threshold', true], ['DSCR actual value', true]], [['LTV threshold', true], ['LTV actual value', true]],
    ])
    expect(rows().map((r) => [clean(r.findAll('td')[0].text()), r.findAll('td')[1].text()])).toEqual([['DSCR (x)', '≥'], ['LTV (%)', '≤']])
    // ≥ and ≤ are mirrored in right-to-left text, so they sit in a left-to-right number span
    expect(rows().map((r) => r.findAll('td')[1].find('.num').text())).toEqual(['≥', '≤'])
    const result = (i) => { const s = rows()[i].findAll('td')[4].find('span'); return [s.text(), s.classes()] }
    expect(result(0)).toEqual(['—', ['mute']])
    await rows()[0].findAll('input')[1].setValue(1.5)
    await rows()[1].findAll('input')[1].setValue(90)
    expect([result(0), result(1)]).toEqual([['✅ Pass', ['pos']], ['❌ Fail', ['neg']]])
  })

  it('marks a threshold typed over the company default, and says how many in a ZAVERO note', async () => {
    const w = await open()
    expect(w.find('.cc-kpis-card .note').exists()).toBe(false)
    await w.findAll('.cc-kpis tbody tr')[0].findAll('input')[0].setValue(1.5)
    expect(clean(w.find('.cc-kpis-card .note').text())).toBe('1 threshold(s) overridden from company defaults in this session')
    const mark = w.findAll('.cc-kpis tbody tr')[0].find('.cc-mark')
    expect([mark.text(), mark.attributes('title')]).toEqual(['*', 'Overridden from default'])
    expect(w.findAll('.cc-kpis tbody tr')[1].find('.cc-mark').exists()).toBe(false)
  })

  it('runs with a ZAVERO button that stays busy, then saves with a labelled ZAVERO name box', async () => {
    let answer
    http.post.mockImplementation(() => new Promise((r) => { answer = r }))
    const w = await open()
    const run = () => w.find('.cc-actions .btn')
    expect(w.find('.cc-actions input').exists()).toBe(false)
    await run().trigger('click')
    expect([run().text(), run().attributes('disabled')]).toEqual(['Calculating…', ''])
    answer({ data: RESULT })
    await tick()
    expect([run().text(), run().attributes('disabled')]).toEqual(['Run Assessment', undefined])
    const name = w.find('.cc-actions input')
    expect([name.attributes('aria-label'), name.classes('inp')]).toEqual(['Session name', true])
    const save = w.findAll('.cc-actions .btn')[1]
    expect([save.text(), save.attributes('disabled')]).toEqual(['Save', ''])
    await name.setValue('Acme Ltd')
    expect(save.attributes('disabled')).toBeUndefined()
  })

  it('shows a refusal in a ZAVERO note that can be closed', async () => {
    http.post.mockImplementation(() => serverRefuses({ message: 'Weights are missing.' }))
    const w = await open()
    await w.find('.cc-actions .btn').trigger('click')
    await tick()
    const note = w.find('.note.bad')
    expect(clean(note.text())).toBe('Weights are missing. ✕')
    expect(note.find('button').attributes('aria-label')).toBe('Dismiss')
    await note.find('button').trigger('click')
    expect(w.find('.note.bad').exists()).toBe(false)
  })

  it('shows the result in tiles: the grade in its tone, the policy flags tile clear or warning', async () => {
    const w = await open()
    w.vm.result = RESULT
    await nextTick()
    const tiles = w.findAll('.cc-results .tiles .tile')
    expect(tiles.map((t) => parts(t.element))).toEqual([
      ['Credit Score', '72.4', '/ 100'], ['Grade', 'A'], ['Recommendation', 'Approve — With conditions'], ['Policy Flags', '1 KPI', 'below threshold'],
    ])
    expect(tones(tiles[1])).toEqual(['cc-lime'])
    expect(tiles[0].find('.num').text()).toBe('/ 100')
    expect(tiles[3].classes()).toContain('warn')
    w.vm.result = { ...RESULT, overall_grade: 'D', red_flags_count: 0 }
    await nextTick()
    expect(tones(w.findAll('.cc-results .tile')[1])).toEqual(['cc-deep'])
    expect(w.findAll('.cc-results .tile')[3].classes()).toContain('ok')
    expect(parts(w.findAll('.cc-results .tile')[3].element)).toEqual(['Policy Flags', '0 KPIs', 'all clear'])
  })

  it('draws the grade scale from the lowest score to the highest, on the same scale as the axis, with the needle in the band of the grade', async () => {
    const w = await open()
    w.vm.result = RESULT
    await nextTick()
    const bands = w.findAll('.cc-bar .cc-band')
    expect(bands.map((b) => [b.text(), tones(b), b.attributes('style')])).toEqual([
      ['D', ['cc-deep'], 'width: 35%;'], ['B', ['tone-red'], 'width: 10%;'], ['BB', ['cc-orange'], 'width: 10%;'], ['BBB', ['tone-amber'], 'width: 10%;'],
      ['A', ['cc-lime'], 'width: 10%;'], ['AA', ['tone-green'], 'width: 10%;'], ['AAA', ['tone-green'], 'width: 15%;'],
    ])
    // the needle stands at the score from the start side (left in English, right in Arabic)
    expect(w.find('.cc-needle').attributes('style')).toBe('--at: 72.4%;')
    let start = 0
    const under = bands.map((b) => { const width = parseFloat(b.attributes('style').slice(7)); const from = start; start += width; return [b.text(), from, start] }).find(([, from, to]) => from <= 72.4 && 72.4 < to)
    expect([under[0], start]).toEqual(['A', 100])
    // the server may send the grades in any order
    const shuffled = await open({ gradeScale: [4, 0, 6, 2, 5, 1, 3].map((i) => PROPS.gradeScale[i]) })
    shuffled.vm.result = RESULT
    await nextTick()
    expect(shuffled.findAll('.cc-bar .cc-band').map((b) => b.text())).toEqual(['D', 'B', 'BB', 'BBB', 'A', 'AA', 'AAA'])
    expect(w.findAll('.cc-axis span').map((s) => s.text())).toEqual(['0', '35', '45', '55', '65', '75', '85', '100'])
  })

  it('puts each axis number at the start of its band, on the same scale, so the needle at 72.4 stands between 65 and 75', async () => {
    const w = await open({ gradeScale: [4, 0, 6, 2, 5, 1, 3].map((i) => PROPS.gradeScale[i]) })
    w.vm.result = RESULT
    await nextTick()
    const bandWidths = w.findAll('.cc-bar .cc-band').map((b) => b.attributes('style'))
    const labels = w.findAll('.cc-axis > span:not(.cc-axis-end)')
    // each number is as wide as the band under it
    expect(labels.map((s) => s.attributes('style'))).toEqual(bandWidths)
    expect(bandWidths).toEqual(['width: 35%;', 'width: 10%;', 'width: 10%;', 'width: 10%;', 'width: 10%;', 'width: 10%;', 'width: 15%;'])
    // so each number starts where its own score is on the bar
    let start = 0
    const at = labels.map((s) => { const from = start; start += parseFloat(s.attributes('style').slice(7)); return [s.text(), from] })
    expect(at).toEqual([['0', 0], ['35', 35], ['45', 45], ['55', 55], ['65', 65], ['75', 75], ['85', 85]])
    expect(at.filter(([, from]) => from <= 72.4).pop()[0]).toBe('65')
    // and 100 closes the axis at the end side
    expect(w.find('.cc-axis-end').text()).toBe('100')
    // out of the row of numbers, or the seven numbers would shrink and move off their bands (jsdom does no layout, so the rule is read)
    const style = fs.readFileSync(path.resolve('resources/js/Pages/Tools/CustomerCreditRating.vue'), 'utf8').split('<style')[1]
    expect(style).toMatch(/\.cc-axis > \.cc-axis-end \{\s*position: absolute;\s*inset-inline-end: 0;\s*\}/)
  })

  it('lists the KPIs that missed their threshold as amber policy flags', async () => {
    const w = await open()
    w.vm.result = RESULT
    await nextTick()
    const flags = w.findAll('.cc-flag')
    expect(flags.map((f) => parts(f.element))).toEqual([['DSCR', 'Required ≥ 1.2 · Actual: 1.0']])
    expect(parts(w.find('.cc-flags-head').element)).toEqual(['1 KPI threshold not met', 'Policy check — informational only'])
    expect(w.find('.cc-flags-head .badge').classes()).toContain('b-amber')
    expect(flags[0].find('.num').text()).toBe('≥')
    w.vm.result = { ...RESULT, red_flags_count: 0 }
    await nextTick()
    expect(w.find('.cc-flags-head').exists()).toBe(false)
  })

  it('offers Excel only once the session is saved, and prints from a ZAVERO button', async () => {
    const w = await open()
    w.vm.result = RESULT
    await nextTick()
    const off = w.find('.cc-results-head .cc-off')
    expect([off.text(), off.attributes('aria-disabled'), off.attributes('title')]).toEqual(['Export Excel', 'true', 'Save the session first to export Excel'])
    window.print = vi.fn()
    await w.findAll('.cc-results-head button').find((b) => b.text() === 'Print').trigger('click')
    expect(window.print).toHaveBeenCalled()
    w.vm.lastSavedSession = { id: '9' }
    await nextTick()
    const link = w.find('.cc-results-head a.btn')
    expect([link.text(), link.attributes('href')]).toEqual(['Export Excel', expect.stringContaining('company.customer-credit.export')])
    expect(w.find('.cc-results-head .cc-off').exists()).toBe(false)
  })

  it('lists the saved sessions in ZAVERO cards: the grade in its tone, the red flags in green or red, ZAVERO buttons', async () => {
    const w = await open({ sessions: [SAVED(1, 'Acme Ltd', 71, 'A', 0), SAVED(2, 'Beta Co', 48, 'BB', 2)] })
    await tab(w, 'History').trigger('click')
    const cards = w.findAll('.cc-session')
    expect(cards.map((c) => [c.find('strong').text(), clean(c.find('.cc-sub').text())])).toEqual([['Acme Ltd', 'Leasing · 2026-11-01'], ['Beta Co', 'Leasing · 2026-11-01']])
    expect(cards.map((c) => c.findAll('.cc-stat').map((s) => parts(s.element)))).toEqual([
      [['Score', '71.0'], ['Grade', 'A'], ['Red Flags', '0']], [['Score', '48.0'], ['Grade', 'BB'], ['Red Flags', '2']],
    ])
    expect(cards.map((c) => [tones(c.findAll('.cc-stat')[1].findAll('*')[1]), c.findAll('.cc-stat')[2].findAll('*')[1].classes()])).toEqual([[['cc-lime'], ['pos']], [['cc-orange'], ['neg']]])
    expect(cards[0].findAll('.btn').map((b) => [b.text(), b.classes('dng')])).toEqual([['Load & Edit', false], ['Export Excel', false], ['Delete', true]])
    await cards[0].findAll('.btn')[0].trigger('click')
    expect([w.vm.activeTab, w.vm.sessionName]).toEqual(['assess', 'Acme Ltd'])
  })

  it('asks in the ZAVERO dialog before deleting a session', async () => {
    const w = await open({ sessions: [SAVED(1, 'Acme Ltd', 71, 'A', 0)] })
    await tab(w, 'History').trigger('click')
    await w.find('.cc-session .dng').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Session?')
    expect(clean(dialog().querySelector('p').textContent)).toBe('"Acme Ltd" will be permanently deleted.')
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete')
    expect(del.classList.contains('btn-red')).toBe(true)
    del.click()
    await tick()
    expect(http.delete).toHaveBeenCalled()
    expect(w.findAll('.cc-session')).toHaveLength(0)
  })

  it('says so in ZAVERO empty states when nothing is saved or chosen', async () => {
    const w = await open()
    await tab(w, 'History').trigger('click')
    expect(w.find('.empty').text()).toBe('No saved sessions yet. Run and save an assessment to see it here.')
    await tab(w, 'Compare').trigger('click')
    expect(w.find('.empty').text()).toBe('Select two sessions above to compare them side by side.')
  })

  it('compares two sessions picked in labelled ZAVERO selects, in a ZAVERO table, the better figure in green', async () => {
    const w = await open({ sessions: [SAVED(1, 'Acme Ltd', 71, 'A', 0), SAVED(2, 'Beta Co', 48, 'BB', 2)] })
    await tab(w, 'Compare').trigger('click')
    const selects = w.findAll('select.sel')
    expect(selects.map((s) => w.find(`label[for="${s.attributes('id')}"]`).text())).toEqual(['Session A', 'Session B'])
    await selects[0].setValue(1)
    await selects[1].setValue(2)
    expect(w.findAll('.cc-compare thead th').map((th) => th.text())).toEqual(['', 'Acme Ltd', 'Beta Co'])
    const rows = w.findAll('.cc-compare tbody tr')
    expect(rows.map((r) => parts(r.element))).toEqual([
      ['Product', 'Leasing', 'Leasing'], ['Score', '71.0 / 100', '48.0 / 100'], ['Grade', 'A', 'BB'],
      ['Recommendation', 'Approve — With conditions', 'Approve — With conditions'], ['Red Flags', '0 KPI(s)', '2 KPI(s)'], ['Date', '2026-11-01', '2026-11-01'],
    ])
    expect(rows.map((r) => r.findAll('td').slice(1).map((td) => td.classes('pos')))).toEqual([[false, false], [true, false], [false, false], [false, false], [true, false], [false, false]])
    expect(rows.map((r) => r.findAll('td .num').length)).toEqual([2, 2, 2, 2, 2, 2])
    await selects[0].setValue(2)
    await selects[1].setValue(1)
    expect(w.findAll('.cc-compare tbody tr').map((r) => r.findAll('td').slice(1).map((td) => td.classes('pos')))).toEqual([[false, false], [false, true], [false, false], [false, false], [false, true], [false, false]])
  })
})

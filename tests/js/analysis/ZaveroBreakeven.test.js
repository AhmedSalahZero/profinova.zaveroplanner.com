// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the breakeven analysis in the ZAVERO design
//  Location: tests/js/analysis/ZaveroBreakeven.test.js
//
//  The breakeven page moves to ZAVERO: ZAVERO fields and notes, the summary in tiles (the breakeven tile in
//  the state of the business), bars in the tone of what they measure, a segmented filter, ZAVERO tables
//  and badges for each expense item and category, and the formula steps — with no inline colour.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { resetHttp, openPage } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const parts = (el) => [...el.children].map((c) => clean(c.textContent))

beforeEach(() => { resetInertia(); resetHttp({ data: {} }); document.body.innerHTML = '' })

const ITEMS = [
  { category: 'Salaries', item: 'Basic', total: 500, nature: 'fixed', correlation: 0.1 },
  { category: 'Salaries', item: 'Overtime', total: 100, nature: 'variable', correlation: 0.9 },
  { category: 'Marketing', item: 'Ads', total: 250, nature: 'variable', correlation: 0.45 },
  { category: 'Rent', item: 'Office', total: 150, nature: 'fixed', correlation: null },
]
const RESULT = { items: ITEMS, fixed_total: 650, variable_total: 350, total_expense: 1000, total_revenue: 2000, cm_ratio: 82.5, breakeven_revenue: 787.88, breakeven_pct: 39.4, safety_margin: 1212.12, safety_margin_pct: 60.6 }
const open = (extra = {}) => openPage('ExpenseAnalysis/Breakeven.vue', { props: { company: { id: 4, name: 'Nile' }, defaultFrom: '2026-01-01', defaultTo: '2026-03-31', minDate: '2025-01-01', maxDate: '2026-12-31', hasRevenues: true, ...extra } })
const withResult = async (r = RESULT, extra = {}) => { const w = await open(extra); w.vm.result = r; await nextTick(); return w }

describe('the breakeven analysis in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing inline, before and after a calculation', async () => {
    const w = await open({ hasRevenues: false })
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.find('.empty').text()).toContain('Select a date range and click Calculate Breakeven')
    expect(w.find('.note.be-warn').text()).toContain('Sales data required for full breakeven calculation')
    w.vm.result = RESULT
    await nextTick()
    expect(painted(w.element)).toEqual([])
  })

  it('keeps the links of the page head, marks this page, and labels the dates', async () => {
    const w = await open()
    expect(w.findAll('.pagehead .actions a').map((a) => [a.text(), a.attributes('href')])).toEqual([
      ['Dashboard', '/companies/4/expenses/dashboard'], ['Reports', '/companies/4/expenses/reports'],
    ])
    expect(w.find('.pagehead .actions [aria-current="page"]').text()).toBe('Breakeven')
    expect(w.findAll('.be-dates input').map((i) => [i.attributes('aria-label'), i.attributes('min'), i.attributes('max')])).toEqual([['From', '2025-01-01', '2026-12-31'], ['To', '2025-01-01', '2026-12-31']])
  })

  it('shows the summary in tiles, the breakeven tile in the state of the business', async () => {
    const tile = async (r) => (await withResult(r)).findAll('.be-tiles .tile')[4].classes().filter((c) => ['ok', 'warn', 'bad'].includes(c))
    expect(await tile(RESULT)).toEqual(['ok'])
    expect(await tile({ ...RESULT, breakeven_pct: 90 })).toEqual(['warn'])
    expect(await tile({ ...RESULT, breakeven_pct: 120 })).toEqual(['bad'])
    const w = await withResult()
    expect(w.findAll('.be-tiles .tile').map((t) => parts(t.element).slice(0, 2))).toEqual([
      ['Total Revenue', '2,000'], ['Fixed Costs', '650'], ['Variable Costs', '350'], ['CM Ratio', '82.5%'], ['Breakeven Revenue', '788'], ['Safety Margin', '1,212'],
    ])
    expect(w.findAll('.be-tiles .tile')[5].find('b').classes()).toEqual(['pos'])
    expect((await withResult({ ...RESULT, safety_margin: -50 })).findAll('.be-tiles .tile')[5].find('b').classes()).toEqual(['neg'])
  })

  it('draws the bars in the tone of what they measure, the breakeven bar red when it is not healthy', async () => {
    const tones = (w) => w.findAll('.be-bar').map((b) => b.classes().filter((c) => c.startsWith('tone-')))
    expect(tones(await withResult())).toEqual([['tone-blue'], ['tone-pink'], ['tone-amber'], ['tone-blue']])
    expect(tones(await withResult({ ...RESULT, breakeven_pct: 90 }))[2]).toEqual(['tone-red'])
    const w = await withResult()
    expect(w.findAll('.be-bar .be-track > span').slice(0, 3).map((s) => s.attributes('style'))).toEqual(['width: 33%;', 'width: 18%;', 'width: 39.4%;'])
    expect(w.find('.be-bars + .row .badge').classes()).toContain('b-green')
  })

  it('says in a ZAVERO note when no breakeven can be worked out', async () => {
    const w = await withResult({ ...RESULT, breakeven_revenue: null, breakeven_pct: null })
    expect(w.find('.be-bars').exists()).toBe(false)
    expect(w.find('.note.be-warn').text()).toContain('Cannot Calculate Breakeven')
  })

  it('filters the items with a ZAVERO segmented control', async () => {
    const w = await withResult()
    const seg = () => w.findAll('.be-filter button')
    expect(seg().map((b) => [clean(b.text()), b.attributes('aria-pressed'), b.classes('btn-line')])).toEqual([['All (4)', 'true', false], ['Fixed (2)', 'false', true], ['Variable (2)', 'false', true]])
    await seg()[2].trigger('click')
    expect(seg().map((b) => b.classes('btn-line'))).toEqual([true, true, false])
    expect(w.findAll('.tw')[0].findAll('tbody tr')).toHaveLength(2)
    expect(w.vm.filteredItems.map((i) => i.item)).toEqual(['Overtime', 'Ads'])
  })

  it('colours each item: its correlation by strength, its class as a badge, its share as a small bar', async () => {
    const w = await withResult()
    const rows = w.findAll('.tw')[0].findAll('tbody tr')
    expect(rows.map((r) => { const c = r.findAll('td')[3]; return c.find('.be-r').exists() ? [c.text(), c.find('.be-r').classes().filter((k) => k !== 'be-r' && k !== 'num')] : [clean(c.text()), []] })).toEqual([
      ['+0.1', ['mute']], ['+0.9', ['be-var']], ['+0.45', ['be-fix']], ['No sales data', []],
    ])
    expect(rows.map((r) => r.find('.be-nature').classes().filter((k) => k.startsWith('tone-')))).toEqual([['tone-blue'], ['tone-pink'], ['tone-pink'], ['tone-blue']])
    expect(rows.map((r) => r.find('.be-mini > span').attributes('style'))).toEqual(['width: 50%;', 'width: 10%;', 'width: 25%;', 'width: 15%;'])
    expect(parts(w.findAll('.tw')[0].find('tfoot tr.tot').element)).toEqual(['Total', '1,000', ''])
  })

  it('sums each category into its fixed and variable parts, each with its share', async () => {
    const w = await withResult()
    const rows = w.findAll('.tw')[1].findAll('tbody tr')
    expect(rows.map((r) => parts(r.element).slice(0, 4))).toEqual([['Salaries', '500', '100', '600'], ['Marketing', '0', '250', '250'], ['Rent', '150', '0', '150']])
    expect(rows[0].findAll('td')[1].classes()).toContain('be-fix')
    expect(rows[0].findAll('td')[2].classes()).toContain('be-var')
    expect(rows[0].findAll('.be-mini > span').map((s) => s.attributes('style'))).toEqual(['width: 83%;', 'width: 17%;'])
  })

  it('shows the formula steps, the safety margin in green or red', async () => {
    const w = await withResult()
    expect(w.findAll('.be-step').map((s) => s.find('.be-step-v').text())).toEqual(['1,650', '82.5%', '788', '1,212'])
    expect(w.findAll('.be-step')[3].find('.be-step-v').classes()).toContain('pos')
    expect((await withResult({ ...RESULT, safety_margin: -5 })).findAll('.be-step')[3].find('.be-step-v').classes()).toContain('neg')
  })
})

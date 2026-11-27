// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the loan calculator in the ZAVERO design
//  Location: tests/js/tools/ZaveroLoanEngine.test.js
//
//  The loan calculator moves to ZAVERO: a segmented schedule-type switch, labelled ZAVERO fields, tiles
//  for the summary, a ZAVERO table whose row kinds and notes keep their colours as ZAVERO classes, and
//  schedule-type buttons in their tones — with no inline colour. What it sends does not change.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()

const ROWS = [
  { row_type: 'disbursement', month_num: 0, period_label: 'Jan 2026', disbursement: 1000000, closing_balance: 1000000, note: 'Disbursed' },
  { row_type: 'accrual', month_num: 1, period_label: 'Feb 2026', opening_balance: 1000000, monthly_interest: 17000, closing_balance: 1000000, note: 'Accrued' },
  { row_type: 'payment', month_num: 2, period_label: 'Mar 2026', opening_balance: 1000000, interest_payment: 34000, principal: 0, installment: 34000, closing_balance: 1000000, is_grace: true, note: 'Grace' },
  { row_type: 'payment', month_num: 3, period_label: 'Apr 2026', opening_balance: 1000000, interest_payment: 17000, principal: 500000, installment: 517000, closing_balance: 500000, is_adjusted: true, note: 'Adjusted' },
  { row_type: 'payment', month_num: 4, period_label: 'May 2026', opening_balance: 500000, interest_payment: 8500, principal: 500000, installment: 508500, closing_balance: 0, is_last: true, note: '' },
]
const ANSWER = {
  success: true,
  data: {
    params: { schedule_type: 'grace_cap', installment_interval: 'quarterly', months_per_period: 3, total_periods: 4, payment_timing: 'end', day_count_basis: 'Actual/360', grace_periods: 1, pmt_base: 517000, is_stepped: false, is_variable: false, is_expanded: true },
    schedule: ROWS,
    summary: { original_principal: 1000000, total_installments: 1059500, total_interest: 59500, total_principal_paid: 1000000 },
  },
}

beforeEach(() => { resetInertia(); resetHttp({ data: ANSWER }); document.body.innerHTML = '' })

const open = () => openPage('LoanEngine/Index.vue')
const calculated = async () => {
  http.post.mockImplementation(() => Promise.resolve({ data: ANSWER }))
  const w = await open()
  w.vm.form.installment_interval = 'quarterly'
  await nextTick()
  await w.findAll('button').find((b) => b.text().includes('Calculate Schedule')).trigger('click')
  await tick(); await tick()
  return w
}

describe('the loan calculator in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing inline, before and after a calculation, in every mode', async () => {
    const w = await open()
    for (const mode of ['normal', 'variable', 'step_up', 'grace_cap']) {
      w.vm.form.schedule_type = mode
      w.vm.form.corridor_changes = [{ date: '2026-06-01', corridor_rate: 20, margin: 1 }]
      await nextTick()
      expect(notZvIn(w.element)).toEqual([])
      expect(painted(w.element)).toEqual([])
    }
    const done = await calculated()
    expect(painted(done.element)).toEqual([])
  })

  it('switches the schedule type with a ZAVERO segmented control', async () => {
    const w = await open()
    const seg = () => w.findAll('.le-modes button')
    expect(seg().map((b) => [b.text(), b.attributes('aria-pressed'), b.classes('btn-line')])).toEqual([
      ['Annuity', 'true', false], ['Variable', 'false', true], ['Step-Up', 'false', true], ['Step-Down', 'false', true], ['Grace', 'false', true],
    ])
    await seg()[1].trigger('click')
    expect(w.vm.form.schedule_type).toBe('variable')
    expect(seg()[1].classes('btn-line')).toBe(false)
  })

  it('labels every field it asks for', async () => {
    const w = await open()
    w.vm.form.schedule_type = 'step_up_grace'
    w.vm.form.corridor_changes = [{ date: '', corridor_rate: 0, margin: 0 }]
    await nextTick()
    const unlabelled = [...w.element.querySelectorAll('input:not([type=checkbox]), select')].filter((f) => !f.id || !w.element.querySelector(`label[for="${f.id}"]`))
    expect(unlabelled.map((f) => f.outerHTML.slice(0, 60))).toEqual([])
    expect(w.find('.le-change button').attributes('aria-label')).toBe('Remove change 1')
  })

  it('shows the summary in tiles and the schedule in a ZAVERO table whose row kinds keep their tint', async () => {
    const w = await calculated()
    expect(w.findAll('.tiles .tile').map((t) => t.find('span').text())).toEqual(['Principal', 'PMT (quarterly)', 'Total Interest', 'Total Paid'])
    const rows = w.findAll('.le-sched tbody tr')
    expect(rows.map((r) => r.classes())).toEqual([['disbursement-row'], ['accrual-row'], ['grace-row'], ['normal-row'], ['last-row']])
    expect(w.find('.le-sched tfoot tr').classes()).toContain('tot')
    expect(w.find('.le-sched .badge').text()).toBe('5 rows')
  })

  it('writes each note in the colour of its row kind, as a ZAVERO class', async () => {
    const w = await calculated()
    const notes = w.findAll('.le-sched tbody tr').map((r) => r.findAll('td').at(-1).classes())
    expect(notes).toEqual([['le-blue', 'le-strong'], ['t-amber', 'le-italic'], ['t-amber'], ['t-amber'], ['mute']])
    expect(w.vm.noteClass({ row_type: 'payment' })).toBe('mute')
  })

  it('marks the fully paid closing balance in green and an adjusted installment in amber', async () => {
    const w = await calculated()
    const rows = w.findAll('.le-sched tbody tr')
    const closing = (r) => r.findAll('td').at(-2)
    expect(closing(rows[4]).classes()).toEqual(expect.arrayContaining(['pos', 'le-strong']))
    expect(closing(rows[3]).classes()).not.toContain('pos')
    expect(rows[3].findAll('td').at(-3).classes()).toContain('t-amber')
  })

  it('does not mark a closing balance below zero as paid off', async () => {
    const over = { ...ANSWER, data: { ...ANSWER.data, schedule: [...ROWS.slice(0, 4), { ...ROWS[4], closing_balance: -0.4 }] } }
    http.post.mockImplementation(() => Promise.resolve({ data: over }))
    const w = await open()
    await w.findAll('button').find((b) => b.text().includes('Calculate Schedule')).trigger('click')
    await tick(); await tick()
    expect(w.findAll('.le-sched tbody tr')[4].findAll('td').at(-2).classes()).not.toContain('pos')
  })

  it('offers each schedule type before a calculation as a button with its name in its tone', async () => {
    const w = await open()
    const types = w.findAll('.le-types button')
    expect(types).toHaveLength(10)
    expect(types.slice(0, 6).map((b) => b.find('strong').classes())).toEqual([['tone-blue'], ['tone-cyan'], ['tone-green'], ['tone-violet'], ['tone-amber'], ['tone-red']])
    await types[3].trigger('click')
    expect(w.vm.form.schedule_type).toBe('step_down')
  })

  it('shows a refusal in a ZAVERO note', async () => {
    http.post.mockImplementation(() => Promise.resolve({ data: { success: false, error: 'Principal is required' } }))
    const w = await open()
    await w.findAll('button').find((b) => b.text().includes('Calculate Schedule')).trigger('click')
    await tick(); await tick()
    expect(clean(w.find('.note.bad').text())).toBe('Principal is required')
  })
})

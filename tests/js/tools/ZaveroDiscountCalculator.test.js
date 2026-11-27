// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the discount calculator in the ZAVERO design
//  Location: tests/js/tools/ZaveroDiscountCalculator.test.js
//
//  The discount calculator moves to ZAVERO: labelled ZAVERO fields, a segmented funding mode switch,
//  the live preview and the result in tiles (net income in green or red), the invoice details, and the
//  schedules in ZAVERO tables under sub-tabs with their figures in ZAVERO colour classes — with no
//  inline colour. The answer has the shape DiscountCalculatorController::calculate sends. What the page
//  sends does not change.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { http, resetHttp, serverRefuses, openPage, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const parts = (el) => [...el.children].map((c) => clean(c.textContent))
const colours = (el) => el.classes().filter((c) => ['pos', 'neg', 't-amber', 'dc-blue', 'dc-orange', 'dc-strong'].includes(c))

const BRIDGE = [
  { row_type: 'disbursement', period: 0, date: '2026-01-15', days_in_period: 0, opening_balance: 0, interest: 0, installment: 0, principal: 0, closing_balance: 743771 },
  { row_type: 'payment', period: 1, date: '2026-02-15', days_in_period: 31, opening_balance: 743771, interest: 18733, installment: 266657, principal: 247924, closing_balance: 495847 },
]
const OVERDRAFT = [
  { period: 1, month: 'Jan 2026', balance: 743771, days: 31, interest: 18733 },
  { period: 2, month: 'Feb 2026', balance: 743771, days: 28, interest: 16921 },
]
const answer = (mode = 'bridge', netIncome = 58286) => ({
  invoice: {
    face_value: 1000000, net_disbursement: 929714, discount_fee: 70286, monthly_amort: 23428.67, client_rate_pct: 30.25, effective_annual: 31.4,
    cbe_rate_pct: 27.25, spread_rate_pct: 3, tenor_days: 90, term_months: 3, disbursement_date: '15 Jan 2026', maturity_date: '15 Apr 2026',
  },
  deferred_schedule: [
    { period: 1, month: 'Jan 2026', date: '2026-01-01', days: 31, recognised: 23428.67, deferred_balance: 46857.33 },
    { period: 2, month: 'Feb 2026', date: '2026-02-01', days: 28, recognised: 23428.67, deferred_balance: 23428.66 },
    { period: 3, month: 'Mar 2026', date: '2026-03-01', days: 31, recognised: 23428.66, deferred_balance: 0 },
  ],
  funding: {
    mode, loans_pct: 80, bank_principal: mode === 'self' ? 0 : 743771, bank_rate_pct: 29.25, bank_margin_pct: 2, total_bank_interest: mode === 'self' ? 0 : 35654, net_income: netIncome,
    bridge_schedule: mode === 'bridge' ? BRIDGE : [], bridge_summary: [], overdraft_schedule: mode === 'overdraft' ? OVERDRAFT : [],
  },
})

beforeEach(() => { resetHttp({ data: answer() }); document.body.innerHTML = '' })
const open = () => openPage('Tools/DiscountCalculator.vue')
const mode = (w, label) => w.findAll('.dc-modes button').find((b) => b.text() === label)
const calculated = async (data = answer()) => {
  http.post.mockImplementation(() => Promise.resolve({ data }))
  const w = await open()
  if (data.funding.mode !== 'bridge') await mode(w, data.funding.mode === 'self' ? 'Self' : 'Overdraft').trigger('click')
  await w.find('#dc-face').setValue(1000000)
  await w.find('.dc-calc').trigger('click')
  await tick()
  return w
}

describe('the discount calculator in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing inline: empty, in the live preview, and with each schedule', async () => {
    const w = await open()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    await w.find('#dc-face').setValue(1000000)
    expect(painted(w.element)).toEqual([])
    for (const data of [answer('bridge'), answer('overdraft'), answer('self', -10)]) {
      const done = await calculated(data)
      expect(notZvIn(done.element)).toEqual([])
      expect(painted(done.element)).toEqual([])
      if (done.findAll('nav.subtabs button').length > 1) {
        await done.findAll('nav.subtabs button')[0].trigger('click')
        expect(painted(done.element)).toEqual([])
      }
    }
  })

  it('labels every field, the funding mode switch included', async () => {
    const w = await open()
    const unlabelled = [...w.element.querySelectorAll('input')].filter((f) => !f.id || !w.element.querySelector(`label[for="${f.id}"]`))
    expect(unlabelled.map((f) => f.outerHTML.slice(0, 60))).toEqual([])
    expect(w.findAll('.fld-label').map((l) => l.text())).toEqual([
      'Face Value (Invoice Amount)', 'Tenor (Days)', 'Disbursement Date', 'CBE Corridor Rate (%)', 'Spread / Margin (%)',
      'Funding Mode', 'Bank Funding % (of Net Disbursement)', 'Bank Margin (% above CBE)',
    ])
    const group = w.find('.dc-modes')
    expect([group.attributes('role'), w.find(`#${group.attributes('aria-labelledby')}`).text()]).toEqual(['group', 'Funding Mode'])
    expect(w.find('#dc-tenor').attributes('aria-describedby')).toBe('dc-tenor-months')
    expect(clean(w.find('#dc-tenor-months').text())).toBe('≈ 3 month(s)')
  })

  it('switches the funding mode with a ZAVERO segmented control that says which mode is chosen', async () => {
    const w = await open()
    const modes = () => w.findAll('.dc-modes button').map((b) => [b.text(), b.attributes('aria-pressed'), b.classes('btn-line')])
    expect(modes()).toEqual([['Bridge', 'true', false], ['Overdraft', 'false', true], ['Self', 'false', true]])
    await mode(w, 'Overdraft').trigger('click')
    expect(w.vm.form.funding_mode).toBe('overdraft')
    expect(modes().map((m) => m[1])).toEqual(['false', 'true', 'false'])
    await mode(w, 'Self').trigger('click')
    expect(w.find('#dc-loans').exists()).toBe(false)
    expect(w.find('#dc-margin').exists()).toBe(false)
  })

  it('shows the client rate as it is typed, and the live preview in tiles', async () => {
    const w = await open()
    expect(parts(w.find('.dc-rate').element)).toEqual(['Client Rate (CBE + Spread)', '30.2500%'])
    expect(w.find('.dc-preview').exists()).toBe(false)
    expect(parts(w.find('.empty').element)).toEqual(['Enter invoice details to begin', 'Fill in the face value, tenor, rates and funding structure on the left, then click Calculate.'])
    await w.find('#dc-face').setValue(1000000)
    expect(w.find('.empty').exists()).toBe(false)
    const tiles = w.findAll('.dc-preview .tile')
    // worked out in the page: 1,000,000 / (1 + 30.25% x 90 / 360)
    expect(tiles.map((t) => parts(t.element))).toEqual([['Net Disbursement', '929,692'], ['Discount Fee', '70,308'], ['Client Rate', '30.2500%']])
    expect(tiles[2].classes()).toContain('dc-k4')
  })

  it('calculates with a ZAVERO button that waits for a face value and stays busy while it works', async () => {
    let reply
    http.post.mockImplementation(() => new Promise((r) => { reply = r }))
    const w = await open()
    const calc = () => w.find('.dc-calc')
    expect([calc().classes('btn'), calc().attributes('disabled')]).toEqual([true, ''])
    await w.find('#dc-face').setValue(1000000)
    expect(calc().attributes('disabled')).toBeUndefined()
    await calc().trigger('click')
    expect([clean(calc().text()), calc().attributes('disabled')]).toEqual(['Calculating…', ''])
    reply({ data: answer() })
    await tick()
    expect(clean(calc().text())).toBe('Calculate ›')
  })

  it('keeps Export and Reset in the page head as ZAVERO buttons', async () => {
    const w = await calculated()
    expect(w.findAll('.pagehead .actions .btn').map((b) => [b.text(), b.classes('btn-line')])).toEqual([['Export XLSX', true], ['Reset', true]])
    await w.findAll('.pagehead .actions .btn')[1].trigger('click')
    expect(w.findAll('.pagehead .actions .btn').map((b) => b.text())).toEqual(['Reset'])
  })

  it('shows a refusal in a ZAVERO note', async () => {
    http.post.mockImplementation(() => serverRefuses({ errors: { face_value: ['The face value must be positive.'] } }))
    const w = await open()
    await w.find('#dc-face').setValue(5)
    await w.find('.dc-calc').trigger('click')
    await tick()
    expect(clean(w.find('.note.bad').text())).toBe('The face value must be positive.')
  })

  it('shows the result in tiles, the net income in green when it is a profit and in red when it is a loss', async () => {
    const w = await calculated()
    const tiles = () => w.findAll('.dc-results > .tiles .tile')
    expect(tiles().map((t) => parts(t.element))).toEqual([
      ['Net Disbursement', '929,714', '1,000,000 face value'], ['Discount Fee', '70,286', '23,429/month amort.'],
      ['Client Rate', '30.2500%', 'Eff. Annual: 31.4000%'], ['Net Income (Spread)', '58,286', 'Bank cost: 35,654'],
    ])
    expect([tiles()[2].classes('dc-k4'), tiles()[3].classes().filter((c) => c === 'ok' || c === 'bad')]).toEqual([true, ['ok']])
    const loss = await calculated(answer('bridge', -1200))
    expect(loss.findAll('.dc-results > .tiles .tile')[3].classes().filter((c) => c === 'ok' || c === 'bad')).toEqual(['bad'])
  })

  it('lists the invoice details, the amounts in their colours, and the bank funding with the mode in its tone', async () => {
    const w = await calculated()
    const rows = w.findAll('.dc-details > div')
    expect(rows.map((r) => [r.find('dt').text(), clean(r.find('dd').text())])).toEqual([
      ['Disbursement Date', '15 Jan 2026'], ['Maturity Date', '15 Apr 2026'], ['Tenor (Days)', '90 days'], ['Term (Months)', '3'],
      ['CBE Rate', '27.2500%'], ['Spread', '3.0000%'], ['Face Value', '1,000,000'], ['Net Disbursed', '929,714'], ['Discount Fee', '70,286'],
    ])
    expect(rows.slice(6).map((r) => colours(r.find('dd')))).toEqual([['dc-strong'], ['dc-blue'], ['t-amber']])
    const funding = () => w.findAll('.dc-funding > div').map((d) => [...parts(d.element), colours(d.find('b'))])
    expect(funding()).toEqual([
      ['Funding Mode', 'bridge', ['pos']], ['Bank Principal', '743,771', []], ['Bank Rate', '29.2500%', []], ['Total Bank Interest', '35,654', ['neg']],
    ])
    const od = await calculated(answer('overdraft'))
    expect(colours(od.find('.dc-funding b'))).toEqual(['dc-orange'])
    expect((await calculated(answer('self'))).find('.dc-funding').exists()).toBe(false)
  })

  it('shows the schedules under ZAVERO sub-tabs, opening on the bank schedule when there is one', async () => {
    const w = await calculated()
    const tabs = () => w.findAll('nav.subtabs button').map((b) => [b.text(), b.attributes('aria-pressed'), b.classes('on')])
    expect(tabs()).toEqual([['Deferred Revenue Schedule', 'false', false], ['Bridge Schedule', 'true', true]])
    await w.findAll('nav.subtabs button')[0].trigger('click')
    expect(tabs().map((t) => t[1])).toEqual(['true', 'false'])
    expect((await calculated(answer('overdraft'))).findAll('nav.subtabs button').map((b) => b.text())).toEqual(['Deferred Revenue Schedule', 'Overdraft Schedule'])
    const self = await calculated(answer('self'))
    expect(self.findAll('nav.subtabs button').map((b) => [b.text(), b.attributes('aria-pressed')])).toEqual([['Deferred Revenue Schedule', 'true']])
  })

  it('writes the deferred revenue in a ZAVERO table: the fee in amber, the balance in blue until it reaches zero, then a total row', async () => {
    const w = await calculated(answer('self'))
    expect(w.findAll('.dc-deferred thead th').map((th) => th.text())).toEqual(['Period', 'Month', 'Days', 'Fee Recognised', 'Deferred Balance'])
    const rows = w.findAll('.dc-deferred tbody tr')
    expect(rows.map((r) => parts(r.element))).toEqual([['1', 'Jan 2026', '31', '23,429', '46,857'], ['2', 'Feb 2026', '28', '23,429', '23,429'], ['3', 'Mar 2026', '31', '23,429', '0']])
    expect(rows.map((r) => [colours(r.findAll('td')[3]), colours(r.findAll('td')[4])])).toEqual([[['t-amber'], ['dc-blue']], [['t-amber'], ['dc-blue']], [['t-amber'], ['pos']]])
    const total = w.find('.dc-deferred tfoot tr')
    expect([total.classes('tot'), parts(total.element), colours(total.findAll('td')[1])]).toEqual([true, ['Total Recognised', '70,286', ''], ['t-amber']])
  })

  it('writes the bridge schedule in a ZAVERO table: the disbursement row marked, interest red, principal amber, balance blue', async () => {
    const w = await calculated()
    const rows = w.findAll('.dc-bridge tbody tr')
    expect(rows.map((r) => r.classes('dc-disb'))).toEqual([true, false])
    expect(parts(rows[1].element)).toEqual(['1', '2026-02-15', '31', '743,771', '18,733', '266,657', '247,924', '495,847'])
    expect([4, 6, 7].map((i) => colours(rows[1].findAll('td')[i]))).toEqual([['neg'], ['t-amber'], ['dc-blue']])
    const total = w.find('.dc-bridge tfoot tr')
    expect([total.classes('tot'), parts(total.element).slice(0, 2), colours(total.findAll('td')[1])]).toEqual([true, ['Total Bank Interest', '35,654'], ['neg']])
  })

  it('writes the overdraft schedule in a ZAVERO table with the interest in red and its total', async () => {
    const w = await calculated(answer('overdraft'))
    const rows = w.findAll('.dc-overdraft tbody tr')
    expect(rows.map((r) => parts(r.element))).toEqual([['1', 'Jan 2026', '743,771', '31', '18,733'], ['2', 'Feb 2026', '743,771', '28', '16,921']])
    expect(rows.map((r) => colours(r.findAll('td')[4]))).toEqual([['neg', 'dc-strong'], ['neg', 'dc-strong']])
    const total = w.find('.dc-overdraft tfoot tr')
    expect([total.classes('tot'), parts(total.element), colours(total.findAll('td')[1])]).toEqual([true, ['Total Overdraft Interest', '35,654'], ['neg']])
  })

  it('keeps the figures and dates left to right on an Arabic page', async () => {
    const w = await calculated()
    expect(w.find('.dc-rate b').classes()).toContain('num')
    expect(w.findAll('.dc-details dd').every((dd) => dd.classes('num'))).toBe(true)
    expect(w.findAll('.dc-funding b').slice(1).every((b) => b.classes('num'))).toBe(true)
  })
})

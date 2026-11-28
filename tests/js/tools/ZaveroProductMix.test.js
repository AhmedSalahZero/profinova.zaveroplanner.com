// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the best product mix calculator in the ZAVERO design
//  Location: tests/js/tools/ZaveroProductMix.test.js
//
//  The product mix page moves to ZAVERO: labelled ZAVERO fields, a segmented strategy choice, the
//  liquidity bands and the products in their own tones (by product key, not by the colour the server
//  sends), the constraint health in ZAVERO badges and meters, the result in tiles, notes, sub-tabs and
//  ZAVERO tables, the donut drawn in token colours that follow the theme, and the "How it works" panel
//  in a ZAVERO drawer — with no inline colour. The answer has the shape ProductMixController::calculate
//  sends. What the page sends does not change.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { http, resetHttp, openPage, tick } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const unlabelled = (root) => [...root.querySelectorAll('input, select, textarea')].filter((f) => !f.id || !root.querySelector(`label[for="${f.id}"]`)).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const tone = (el) => el.classes().filter((c) => c.startsWith('tone-') || c === 'pm-orange')
const colours = (el) => el.classes().filter((c) => ['pos', 'neg', 't-amber', 'mute', 'pm-blue', 'pm-violet', 'pm-cyan', 'pm-tone-text'].includes(c))
const drawer = () => document.body.querySelector('[role="dialog"]')
const HEX = /#[0-9a-fA-F]{3,6}\b/

// a canvas that writes down every colour and text it is given
let strokes = []
const recorder = () => new Proxy({}, {
  get: (_, k) => (k === 'fillText' ? (t) => strokes.push(['text', t]) : () => {}),
  set: (_, k, v) => { if (['fillStyle', 'strokeStyle'].includes(k)) strokes.push([k, v]); return true },
})
HTMLCanvasElement.prototype.getContext = () => recorder()

const ROW = (key, label, extra) => ({
  key, label, color: '#3B82F6', carry_on: 0, total_portfolio: extra.new_disbursement, pct_of_total: extra.pct_of_new,
  ecl_cost_life: 1, funding_cost_life: 1, net_income_life: 1, yield_income: 1, ecl_cost: 1, funding_cost: 1, weight: 1, ...extra,
})
const ROWS = [
  ROW('microfinance', 'Microfinance', { new_disbursement: 150000000, pct_of_new: 30, yield_pct: 30, effective_yield_pct: 27.5, ecl_pct: 5, funding_drag: 8.5, net_spread: 14, liquidity_multiplier: 0.9, final_score: 12.6, avg_tenor_months: 18, installment_interval: 'monthly', is_engine: true, yield_income_life: 61875000, net_income: 21000000, min_pct: 5, max_pct: 100, funding_cost_pct: 17, funding_ratio_pct: 50 }),
  ROW('direct_factoring', 'Direct Factoring', { new_disbursement: 150000000, pct_of_new: 30, yield_pct: 24, effective_yield_pct: 24, ecl_pct: 1.5, funding_drag: 12.8, net_spread: 9.7, liquidity_multiplier: 1, final_score: 9.7, avg_tenor_months: 3, installment_interval: 'monthly', is_engine: false, yield_income_life: 9000000, net_income: -500000, min_pct: 0, max_pct: 30, funding_cost_pct: 16, funding_ratio_pct: 80 }),
  ROW('leasing', 'Leasing', { new_disbursement: 200000000, pct_of_new: 40, yield_pct: 22, effective_yield_pct: 23.1, ecl_pct: 2, funding_drag: 10.5, net_spread: 1.1, liquidity_multiplier: 0.7, final_score: 0.77, avg_tenor_months: 60, installment_interval: 'semi_annual', is_engine: true, yield_income_life: 136000000, net_income: 2200000, min_pct: 0, max_pct: 40, funding_cost_pct: 15, funding_ratio_pct: 70 }),
]
const answer = ({ net = 50000000, floors = 75, ceilings = 70, free = 25, warnings = true } = {}) => ({
  summary: { target: 500000000, discount_rate: 15, total_allocated: 500000000, total_carry_on: 0, grand_portfolio: 500000000, weighted_avg_score: 7.05, total_income_year: 120000000, total_ecl_cost: 20000000, total_funding_cost: 50000000, net_income_year: net, strategy: 'score' },
  rows: ROWS,
  sensitivity: [
    { delta_pct: -10, target: 450000000, gross_income: 108000000, ecl_cost: 18000000, funding_cost: 45000000, net_income: 45000000, vs_base: -5000000 },
    { delta_pct: 0, target: 500000000, gross_income: 120000000, ecl_cost: 20000000, funding_cost: 50000000, net_income: 50000000, vs_base: null },
    { delta_pct: 10, target: 550000000, gross_income: 132000000, ecl_cost: 22000000, funding_cost: 55000000, net_income: -1000, vs_base: 5000000 },
  ],
  liquidity_bands: [],
  warnings: warnings ? [
    { type: 'warning', message: 'Minimum floors sum to 75%. Only 25% remains for score-based distribution.' },
    { type: 'ceiling', message: 'Product ceilings sum to only 70%. The full target cannot be allocated.' },
  ] : [],
  constraint_summary: { total_min_pct: floors, total_max_pct: ceilings, free_to_score_pct: free, total_min_amt: 375000000 },
})

beforeEach(() => { resetHttp({ data: answer() }); document.body.innerHTML = ''; strokes = [] })
const open = () => openPage('Tools/ProductMix.vue', { props: { products: { leasing: { label: 'Leasing' }, microfinance: { label: 'Microfinance' } } } })
const card = (w, key) => w.findAll('.pm-product').find((c) => c.attributes('data-key') === key)
const calculated = async (data = answer()) => {
  http.post.mockImplementation(() => Promise.resolve({ data }))
  const w = await open()
  await w.find('.pm-calc').trigger('click')
  await tick()
  return w
}
const tab = async (w, label) => { await w.findAll('.pm-tabbar .subtabs button').find((b) => b.text() === label).trigger('click') }

describe('the product mix calculator in the ZAVERO design', () => {
  it('uses only labelled zv fields and paints nothing inline: empty, by weight, with a result on every tab and every info tab', async () => {
    const w = await open()
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.strategy = 'manual'
    await nextTick()
    expect(unlabelled(w.element)).toEqual([])
    const done = await calculated()
    for (const label of ['Allocation', 'Yield Comparison', 'Sensitivity']) {
      await tab(done, label)
      expect(painted(done.element)).toEqual([])
    }
    done.vm.showInfo = true
    for (const t of ['formula', 'engine', 'live']) {
      done.vm.infoTab = t
      await nextTick()
      expect(painted(drawer())).toEqual([])
    }
    expect(done.problems).toEqual([])
  })

  it('has a ZAVERO page head with the info, export and reset buttons', async () => {
    const w = await calculated()
    expect(w.find('.pagehead .eyebrow').text()).toBe('Tools')
    expect(w.find('.pagehead h2').text()).toBe('Best Product Mix Calculator')
    expect(w.findAll('.pagehead .actions button').map((b) => [clean(b.text()), b.classes('btn-line')])).toEqual([['How it works', true], ['Export XLSX', true], ['Reset', true]])
    expect(w.find('.pagehead .actions button').attributes('title')).toBe('How this calculator works')
  })

  it('chooses the strategy with buttons that say which one is chosen', async () => {
    const w = await open()
    const strategies = () => w.findAll('.pm-strategies button').map((b) => [clean(b.text()), b.attributes('aria-pressed'), b.classes('btn-line')])
    expect(w.find('.pm-strategies').attributes('aria-labelledby')).toBe('pm-strategy-label')
    expect(strategies()).toEqual([['📈 Max Score Option C', 'true', false], ['⚖️ Equal Split Then cap', 'false', true], ['🎯 By Weight Manual', 'false', true]])
    await w.findAll('.pm-strategies button')[2].trigger('click')
    expect(w.vm.strategy).toBe('manual')
    expect(strategies().map((s) => s.slice(1))).toEqual([['false', true], ['false', true], ['true', false]])
  })

  it('shows each liquidity band in its own tone, the last one open-ended', async () => {
    const w = await open()
    const bands = w.findAll('.pm-band')
    expect(bands.map((b) => tone(b.find('.pm-dot')))).toEqual([['tone-green'], ['tone-blue'], ['tone-amber'], ['pm-orange'], ['tone-violet'], ['tone-red']])
    expect(bands.map((b) => tone(b.find('input.pm-mult')))).toEqual([['tone-green'], ['tone-blue'], ['tone-amber'], ['pm-orange'], ['tone-violet'], ['tone-red']])
    expect(bands.map((b) => clean(b.find('.pm-band-max').text()))).toEqual(['≤ 6 months', '≤ 18 months', '≤ 36 months', '≤ 60 months', '≤ 84 months', '≤ ∞ months'])
    expect(bands[5].find('input[id^="pm-band-tenor"]').exists()).toBe(false)
    await w.find('#pm-band-mult-3').setValue('0.5')
    expect(w.vm.liquidityBands[3].multiplier).toBe(0.5)
  })

  it('shows each product card in the tone of its product, switched on and off by a button that says so', async () => {
    const w = await open()
    expect(w.findAll('.pm-product').map((c) => [c.attributes('data-key'), tone(c)])).toEqual([
      ['leasing', ['tone-blue']], ['direct_factoring', ['tone-violet']], ['reverse_factoring', ['tone-cyan']], ['ijara', ['tone-green']],
      ['portfolio_mortgage', ['tone-amber']], ['microfinance', ['pm-orange']], ['consumer_finance', ['tone-pink']],
    ])
    const head = card(w, 'leasing').find('button.pm-product-head')
    expect([head.attributes('aria-pressed'), clean(head.find('.pm-kind').text()), clean(head.find('.pm-score').text())]).toEqual(['true', '⚙ Engine', '6.65%'])
    expect(clean(card(w, 'direct_factoring').find('.pm-kind').text())).toBe('∫ Simple')
    expect(card(w, 'direct_factoring').find('.pm-kind').classes()).toContain('pm-simple')
    await head.trigger('click')
    expect(w.vm.productRows[0].enabled).toBe(false)
    expect(card(w, 'leasing').classes()).toContain('off')
    expect(card(w, 'leasing').find('button.pm-product-head').attributes('aria-pressed')).toBe('false')
    expect(card(w, 'leasing').find('input').exists()).toBe(false)
    expect(card(w, 'leasing').find('.pm-score').exists()).toBe(false)
    expect(card(w, 'ijara').classes()).not.toContain('off')
  })

  it('chooses the installment interval of an engine product with buttons that say which one is chosen', async () => {
    const w = await open()
    const intervals = () => card(w, 'leasing').findAll('.pm-intervals button').map((b) => [b.text(), b.attributes('aria-pressed'), b.classes('btn-line')])
    expect(card(w, 'leasing').find('.pm-intervals').attributes('aria-label')).toBe('Installment interval for Leasing')
    expect(intervals()).toEqual([['Monthly', 'true', false], ['Quarterly', 'false', true], ['Semi-Annual', 'false', true]])
    await card(w, 'leasing').findAll('.pm-intervals button')[2].trigger('click')
    expect(w.vm.productRows[0].installment_interval).toBe('semi_annual')
    expect(intervals().map((i) => i.slice(1))).toEqual([['false', true], ['false', true], ['true', false]])
    expect(card(w, 'direct_factoring').find('.pm-intervals').exists()).toBe(false)
  })

  it('marks each product field: the liquidity band in its tone, the yield amber, the ECL red and a ceiling under 100% amber', async () => {
    const w = await open()
    expect(['leasing', 'direct_factoring', 'microfinance', 'portfolio_mortgage'].map((k) => [clean(card(w, k).find('.pm-band-tag').text()), tone(card(w, k).find('.pm-band-tag'))])).toEqual([
      ['Band 4 (×0.70)', ['pm-orange']], ['Band 1 (×1.00)', ['tone-green']], ['Band 2 (×0.90)', ['tone-blue']], ['Band 6 (×0.50)', ['tone-red']],
    ])
    expect(card(w, 'leasing').find('#pm-leasing-yield').classes()).toContain('pm-yield')
    expect(card(w, 'leasing').find('#pm-leasing-ecl').classes()).toContain('pm-ecl')
    expect(['leasing', 'microfinance'].map((k) => card(w, k).find(`#pm-${k}-max`).classes('pm-capped'))).toEqual([true, false])
    // the remaining tenor waits for a carried-on amount
    expect(card(w, 'leasing').find('#pm-leasing-remaining').attributes('disabled')).toBeDefined()
    await card(w, 'leasing').find('#pm-leasing-carry').setValue('1000000')
    expect(card(w, 'leasing').find('#pm-leasing-remaining').attributes('disabled')).toBeUndefined()
    // the weight only by weight
    expect(w.find('#pm-leasing-weight').exists()).toBe(false)
    w.vm.strategy = 'manual'
    await nextTick()
    expect(w.find('#pm-leasing-weight').exists()).toBe(true)
  })

  it('shows the constraint health in ZAVERO badges and meters in the tone of their state', async () => {
    const w = await open()
    const badges = () => w.findAll('.pm-health .pm-head .badge').map((b) => [clean(b.text()), b.classes().filter((c) => c.startsWith('b-'))])
    const meters = () => w.findAll('.pm-health .pm-meter > span').map((m) => [m.attributes('style'), tone(m)])
    const values = () => w.findAll('.pm-health .pm-meter-head b').map((b) => colours(b))
    // the start: microfinance keeps a 5% floor, the ceilings add up to 310%
    expect(badges()).toEqual([['✓ Ready', ['b-green']]])
    expect(meters()).toEqual([['width: 5%;', ['tone-blue']], ['width: 100%;', ['tone-green']]])
    expect(values()).toEqual([['pm-blue'], ['pos']])
    expect(w.findAll('.pm-health .pm-amounts span').map((s) => clean(s.text()))).toEqual(['EGP 25,000,000 guaranteed to floors', 'EGP 475,000,000 distributed by score'])
    // tight floors, and ceilings that cannot take the whole target
    w.vm.productRows.forEach((p) => { p.max_pct = 10 })
    w.vm.productRows[0].min_pct = 40
    w.vm.productRows[3].min_pct = 30
    await nextTick()
    expect(badges()).toEqual([['⚠ Tight floors', ['b-amber']], ['⚠ Ceilings < 100%', ['b-red']]])
    expect(meters()).toEqual([['width: 75%;', ['tone-amber']], ['width: 70%;', ['tone-red']]])
    expect(values()).toEqual([['t-amber'], ['neg']])
    // floors over 100%
    w.vm.productRows[3].min_pct = 70
    await nextTick()
    expect(badges()[0]).toEqual(['✕ Cannot allocate', ['b-red']])
    expect(meters()[0]).toEqual(['width: 100%;', ['tone-red']])
    expect(values()[0]).toEqual(['neg'])
    expect(clean(w.find('.pm-health p.neg').text())).toBe('✕ Floors total 115% — reduce some minimum % values before calculating.')
  })

  it('runs with a ZAVERO button that stays busy, and shows a refusal in a ZAVERO note', async () => {
    let answerNow
    http.post.mockImplementation(() => new Promise((resolve) => { answerNow = resolve }))
    const w = await open()
    await w.find('.pm-calc').trigger('click')
    expect([w.find('.pm-calc').attributes('disabled'), clean(w.find('.pm-calc').text())]).toEqual(['', 'Running LoanEngine…'])
    expect(w.find('.pm-loading').attributes('role')).toBe('status')
    answerNow({ data: answer() })
    await tick()
    expect(w.find('.pm-calc').attributes('disabled')).toBeUndefined()
    http.post.mockImplementation(() => Promise.reject({ response: { data: { message: 'Minimums exceed 100%.' } } }))
    await w.find('.pm-calc').trigger('click')
    await tick()
    expect(w.find('.pm-inputs p.note.bad').text()).toBe('Minimums exceed 100%.')
  })

  it('shows the result in tiles, the net income tile green or red', async () => {
    const w = await calculated()
    const tiles = w.findAll('.pm-tiles .tile')
    expect(tiles.map((t) => [...t.element.children].map((c) => clean(c.textContent)))).toEqual([
      ['New Disbursement', '500.0M', 'EGP 500,000,000'], ['Grand Portfolio', '500.0M', 'Carry-On: 0.0M'],
      ['Gross Income / Year (PV)', '120.0M', 'Avg Score: 7.05%'], ['Net Income / Year (PV)', '50.0M', 'ECL+Funding: 70.0M'],
    ])
    expect(tiles.map((t) => t.classes().filter((c) => c !== 'tile'))).toEqual([[], ['pm-k4'], ['pm-k2'], ['ok']])
    const loss = await calculated(answer({ net: -3000000 }))
    expect(loss.findAll('.pm-tiles .tile')[3].classes()).toContain('bad')
  })

  it('shows the server warnings as ZAVERO notes: a ceiling red, a floor amber', async () => {
    const w = await calculated()
    expect(w.findAll('.pm-warnings .note').map((n) => [n.classes().filter((c) => ['ok', 'bad', 'warn', 'info'].includes(c)), n.find('strong').text()])).toEqual([
      [['warn'], 'Floor Constraint'], [['bad'], 'Ceiling Constraint'],
    ])
    expect(w.find('.pm-pv').classes()).toEqual(expect.arrayContaining(['note', 'info']))
    const calm = await calculated(answer({ warnings: false }))
    expect(calm.find('.pm-warnings').exists()).toBe(false)
  })

  it('shows the constraint summary of the answer, each figure in the colour of its state', async () => {
    const w = await calculated()
    const cells = () => w.findAll('.pm-cs > div').map((d) => [clean(d.find('dt').text()), clean(d.find('dd.num').text()), colours(d.find('dd.num')), colours(d.find('dd.small'))])
    expect(cells()).toEqual([
      ['Min Floors', '75%', ['t-amber'], ['mute']], ['Free to Score', '25%', ['t-amber'], ['mute']], ['Max Ceilings', '70%', ['neg'], ['neg']],
    ])
    const easy = await calculated(answer({ floors: 5, ceilings: 310, free: 95 }))
    expect(easy.findAll('.pm-cs > div').map((d) => [colours(d.find('dd.num')), colours(d.find('dd.small'))])).toEqual([
      [['pm-blue'], ['mute']], [['pos'], ['mute']], [['pos'], ['mute']],
    ])
  })

  it('switches the result tabs with ZAVERO sub-tabs that say which one is on', async () => {
    const w = await calculated()
    const tabs = () => w.findAll('.pm-tabbar .subtabs button').map((b) => [b.text(), b.classes('on'), b.attributes('aria-pressed')])
    expect(tabs()).toEqual([['Allocation', true, 'true'], ['Yield Comparison', false, 'false'], ['Sensitivity', false, 'false']])
    await tab(w, 'Sensitivity')
    expect(w.vm.activeTab).toBe('sensitivity')
    expect(tabs().map((t) => t.slice(1))).toEqual([[false, 'false'], [false, 'false'], [true, 'true']])
  })

  it('lists the allocation in the tone of each product, with a bar as wide as its share', async () => {
    const w = await calculated()
    const legend = w.findAll('.pm-legend > li')
    expect(legend.map((li) => [clean(li.find('.pm-legend-name').text()), tone(li), clean(li.find('b').text()), li.find('.pm-bar > span').attributes('style')])).toEqual([
      ['Microfinance', ['pm-orange'], '30.00%', 'width: 30%;'], ['Direct Factoring', ['tone-violet'], '30.00%', 'width: 30%;'], ['Leasing', ['tone-blue'], '40.00%', 'width: 40%;'],
    ])
    expect(w.find('canvas.pm-donut').attributes('role')).toBe('img')
    expect(w.find('canvas.pm-donut').attributes('aria-label')).toBe('New disbursement by product')
  })

  it('shows the allocation detail in a ZAVERO table: figures in their colours, the net income green or red, a ceiling as an amber badge', async () => {
    const w = await calculated()
    const rows = w.findAll('.pm-alloc-table tbody tr')
    expect(rows.map((r) => tone(r))).toEqual([['pm-orange'], ['tone-violet'], ['tone-blue']])
    expect(rows.map((r) => r.findAll('td').slice(1).map((td) => colours(td)))[0]).toEqual([['pm-blue'], ['pm-violet'], ['pm-tone-text'], ['t-amber'], ['mute'], ['pos'], ['pos'], []])
    expect(rows.map((r) => colours(r.findAll('td')[7]))).toEqual([['pos'], ['neg'], ['pos']])
    expect(rows.map((r) => [clean(r.findAll('td')[8].text()), r.findAll('td')[8].find('.badge').exists() && r.findAll('td')[8].find('.badge').classes('b-amber')])).toEqual([['—', false], ['≤30%', true], ['≤40%', true]])
    expect(rows.map((r) => clean(r.find('.pm-kind').text()))).toEqual(['⚙', '∫', '⚙'])
    const total = w.find('.pm-alloc-table tfoot tr')
    expect(total.classes()).toContain('tot')
    expect(total.findAll('td').map((td) => colours(td))).toEqual([[], ['pm-blue'], ['pm-violet'], ['pm-blue'], [], [], ['pos'], ['pos'], []])
    const loss = await calculated(answer({ net: -3000000 }))
    expect(colours(loss.findAll('.pm-alloc-table tfoot td')[7])).toEqual(['neg'])
  })

  it('compares the yields in a ZAVERO table: the effective yield and its difference green when it beats the rate, red when not', async () => {
    const w = await calculated()
    await tab(w, 'Yield Comparison')
    const rows = w.findAll('.pm-yield-table tbody tr')
    expect(rows.map((r) => [clean(r.findAll('td')[1].text()), r.findAll('td')[1].find('.badge').classes('pm-simple')])).toEqual([['⚙ Engine', false], ['∫ Simple', true], ['⚙ Engine', false]])
    expect(rows.map((r) => [clean(r.findAll('td')[2].text()), clean(r.findAll('td')[3].text())])).toEqual([['monthly', '18m'], ['monthly', '3m'], ['semi-annual', '60m']])
    expect(rows.map((r) => [clean(r.findAll('td')[5].text()), colours(r.findAll('td')[5]), clean(r.findAll('td')[6].text()), colours(r.findAll('td')[6].find('span'))])).toEqual([
      ['27.50%', ['neg'], '-2.50%', ['neg']], ['24.00%', ['pos'], '+0.00%', ['pos']], ['23.10%', ['pos'], '+1.10%', ['pos']],
    ])
    expect(rows.map((r) => colours(r.findAll('td')[4]).concat(colours(r.findAll('td')[7])))[0]).toEqual(['t-amber', 'pm-cyan'])
    const total = w.find('.pm-yield-table tfoot tr')
    expect([total.classes('tot'), clean(total.findAll('td')[1].text()), colours(total.findAll('td')[1])]).toEqual([true, '206,875,000', ['pm-cyan']])
  })

  it('shows the sensitivity in a ZAVERO table: the base row marked, a rise green and a fall red', async () => {
    const w = await calculated()
    await tab(w, 'Sensitivity')
    const rows = w.findAll('.pm-sens-table tbody tr')
    expect(rows.map((r) => [r.classes('pm-base'), clean(r.find('td span').text()), colours(r.find('td span'))])).toEqual([
      [false, '▼ -10%', ['neg']], [true, '▶ Base', ['pm-blue']], [false, '▲ +10%', ['pos']],
    ])
    expect(rows.map((r) => r.findAll('td').slice(2, 6).map((td) => colours(td)))).toEqual([
      [['t-amber'], ['neg'], ['neg'], ['pos']], [['t-amber'], ['neg'], ['neg'], ['pos']], [['t-amber'], ['neg'], ['neg'], ['neg']],
    ])
    expect(rows.map((r) => [clean(r.findAll('td')[6].text()), colours(r.findAll('td')[6].find('span'))])).toEqual([['-5,000,000', ['neg']], ['—', ['mute']], ['+5,000,000', ['pos']]])
  })

  it('explains the calculator in a ZAVERO drawer with sub-tabs, the live numbers only after a calculation', async () => {
    const w = await open()
    await w.find('.pagehead .actions button').trigger('click')
    expect(drawer().getAttribute('aria-label')).toBe('How This Calculator Works')
    const tabs = () => [...drawer().querySelectorAll('.subtabs button')].map((b) => [clean(b.textContent), b.classList.contains('on'), b.getAttribute('aria-pressed'), b.disabled])
    expect(tabs()).toEqual([['The Formula', true, 'true', false], ['Engine Logic', false, 'false', false], ['My Numbers', false, 'false', true]])
    expect([...drawer().querySelectorAll('.pm-steps .pm-step-num')].map((s) => [...s.classList].filter((c) => c.startsWith('tone-')))).toEqual([['tone-violet'], ['tone-blue'], ['tone-amber'], ['tone-green'], ['tone-violet']])
    expect([...drawer().querySelectorAll('.pm-band-mults b')].map((b) => [clean(b.textContent), [...b.classList].filter((c) => c.startsWith('tone-') || c === 'pm-orange')])).toEqual([
      ['× 1', ['tone-green']], ['× 0.9', ['tone-blue']], ['× 0.8', ['tone-amber']], ['× 0.7', ['pm-orange']], ['× 0.6', ['tone-violet']], ['× 0.5', ['tone-red']],
    ])
    drawer().querySelectorAll('.subtabs button')[1].click()
    await nextTick()
    expect(w.vm.infoTab).toBe('engine')
    expect([...drawer().querySelectorAll('.note')].map((n) => [...n.classList].filter((c) => ['ok', 'bad', 'warn', 'info'].includes(c)))).toEqual([['ok'], ['bad']])
    drawer().querySelector('.drawer-x').click()
    await nextTick()
    expect(w.vm.showInfo).toBe(false)
  })

  it('shows my numbers in the drawer for each product in its tone, opened from the result tabs', async () => {
    const w = await calculated()
    await w.find('.pm-tabbar > button').trigger('click')
    expect(w.vm.infoTab).toBe('live')
    const cards = [...drawer().querySelectorAll('.pm-live')]
    expect(cards.map((c) => [c.querySelector('strong').textContent, [...c.classList].filter((k) => k.startsWith('tone-') || k === 'pm-orange')])).toEqual([
      ['Microfinance', ['pm-orange']], ['Direct Factoring', ['tone-violet']], ['Leasing', ['tone-blue']],
    ])
    const lines = (c) => [...c.querySelectorAll('.pm-lines > div')].map((d) => [clean(d.querySelector('dt').textContent), [...d.querySelector('dd').classList].filter((k) => ['pos', 'neg', 't-amber', 'pm-violet', 'pm-tone-text'].includes(k))])
    expect(lines(cards[0])).toEqual([
      ['Rate Yield % p.a.', ['t-amber']], ['Eff. Yield % p.a. (PV engine)', ['neg']], ['− ECL %', ['neg']], ['− Funding Drag (17% × 50%)', ['neg']],
      ['= Net Spread', ['pos']], ['× Liquidity Multiplier', ['pm-violet']], ['= Final Score', ['pm-tone-text']],
    ])
    expect([...cards[1].querySelectorAll('.pm-live-foot b')].map((b) => [clean(b.textContent), [...b.classList].filter((k) => ['pos', 'neg', 'pm-blue', 'pm-cyan'].includes(k))])).toEqual([
      ['30.00%', ['pm-blue']], ['-0.5M', ['neg']], ['9,000,000', ['pm-cyan']],
    ])
  })

  it('draws the donut in the token colours of each product, never in the colour the server sends', async () => {
    await calculated()
    const fills = strokes.filter(([k]) => k === 'fillStyle').map(([, v]) => v)
    expect(fills.slice(0, 3)).toEqual(['color-mix(in srgb, var(--amber) 55%, var(--red))', 'var(--k4)', 'var(--k1)'])
    expect(strokes.filter(([, v]) => HEX.test(String(v)))).toEqual([])
    expect(strokes.filter(([k]) => k === 'text').map(([, t]) => t)).toEqual(['EGP 500.0M', 'New Disbursement'])
    // the slices are outlined in the card colour, the centre is the card, the total in ink and its label muted
    expect(strokes.filter(([k]) => k === 'strokeStyle').map(([, v]) => v)).toEqual(['var(--card)', 'var(--card)', 'var(--card)'])
    expect(strokes.slice(strokes.findIndex(([k, v]) => k === 'fillStyle' && v === 'var(--card)'))).toEqual([
      ['fillStyle', 'var(--card)'], ['fillStyle', 'var(--ink)'], ['text', 'EGP 500.0M'], ['fillStyle', 'var(--mute)'], ['text', 'New Disbursement'],
    ])
  })

  it('draws the donut again when the theme changes, and stops watching when the page closes', async () => {
    const w = await calculated()
    strokes = []
    document.documentElement.setAttribute('data-theme', 'dark')
    await tick()
    expect(strokes.filter(([k]) => k === 'text').length).toBe(2)
    const disconnect = vi.spyOn(MutationObserver.prototype, 'disconnect')
    w.unmount()
    expect(disconnect).toHaveBeenCalledTimes(1)
    disconnect.mockRestore()
    document.documentElement.removeAttribute('data-theme')
  })
})

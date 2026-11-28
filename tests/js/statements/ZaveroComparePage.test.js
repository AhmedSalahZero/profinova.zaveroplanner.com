// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the multi-period statements view in the ZAVERO design
//  Location: tests/js/statements/ZaveroComparePage.test.js
//
//  The Compare page moves to ZAVERO: a segmented mode switch, ZAVERO selects and switches, sub-tabs,
//  ZAVERO tables with sub-total rows, the quarter and year-to-date columns in their tones, sections that
//  fold with a real button, ZAVERO tiles for the year-on-year summary and ratio tables in the tone of
//  their group, with no inline colours. The columns have the shape FinancialStatementController sends.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage } from '../helpers/behaviour.js'

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()

beforeEach(() => { resetInertia(); document.body.innerHTML = '' })

const ROWS = [
  { key: 'sales_revenue', label: 'Sales Revenue', statement_type: 'income', is_computed: false, line_item_labels: ['Interest income', 'Fees'] },
  { key: 'cogs', label: 'COGS', statement_type: 'income', is_computed: false, line_item_labels: ['Funding cost'] },
  { key: 'gross_profit', label: 'Gross Profit', statement_type: 'income', is_computed: true, line_item_labels: [] },
  { key: 'net_profit', label: 'Net Profit', statement_type: 'income', is_computed: true, line_item_labels: [] },
  { key: 'total_assets', label: 'Total Assets', statement_type: 'balance_sheet', is_computed: true, line_item_labels: [] },
]
const column = (label, colType, totals, lineItems = {}, monthNum = null) => ({ id: colType === 'month' ? label.length : null, period_from: null, period_to: null, month_num: monthNum, label, col_type: colType, totals, line_items: lineItems })
const MONTHLY = [
  column('Jan 2026', 'month', { sales_revenue: 1000, cogs: 400, gross_profit: 600, net_profit: -50, total_assets: 5000 }, { sales_revenue: { 'Interest income': 800, Fees: 200 }, cogs: { 'Funding cost': 400 } }, 1),
  column('Q1 2026', 'quarter', { sales_revenue: 3000, cogs: 1200, gross_profit: 1800, net_profit: 20, total_assets: 5000 }, { sales_revenue: { 'Interest income': 2400, Fees: 0 } }),
  column('YTD 2026', 'ytd', { sales_revenue: 3000, cogs: 1200, gross_profit: 1800, net_profit: 20, total_assets: 5000 }, {}),
]
const open = (extra = {}) => openPage('FinancialStatements/Compare.vue', { props: { company: { id: 4, name: 'Nile' }, mode: 'monthly', rows: ROWS, columns: MONTHLY, columnsA: MONTHLY, columnsB: [], yearA: 2026, yearB: 2025, availableYears: [2025, 2026], ...extra } })
const button = (w, label) => w.findAll('button').find((b) => clean(b.text()) === label)
const rowOf = (w, label) => w.findAll('.cmp-table tbody tr').find((r) => r.find('td').text().includes(label))

describe('the multi-period view in the ZAVERO design: the monthly mode', () => {
  it('uses only zv fields and paints nothing with an inline colour, with the sections open and the common-size on', async () => {
    const w = await open()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.toggleAllSections()
    w.vm.showCommonSize = true
    await nextTick()
    expect(painted(w.element)).toEqual([])
  })

  it('switches the mode with a ZAVERO segmented control and the statement with ZAVERO sub-tabs', async () => {
    const w = await open()
    expect(w.findAll('.cmp-modes button').map((b) => [clean(b.text()), b.attributes('aria-pressed'), b.classes('btn-line')])).toEqual([
      ['📅 Monthly', 'true', false], ['🔁 Year vs Year', 'false', true], ['⚙️ Custom', 'false', true],
    ])
    expect(w.findAll('.subtabs button').map((b) => b.classes('on'))).toEqual([true, false, false, false])
    await w.findAll('.subtabs button')[1].trigger('click')
    expect(w.vm.activeTab).toBe('balance_sheet')
    expect(w.findAll('.subtabs button')[1].attributes('aria-pressed')).toBe('true')
    expect(w.find('select.sel').attributes('aria-label')).toBe('Year')
  })

  it('marks the quarter and the year-to-date columns in their tones, in the head and in the cells', async () => {
    const w = await open()
    expect(w.findAll('.cmp-table thead th').map((th) => [clean(th.text()), th.classes().filter((c) => c.startsWith('cmp-'))])).toEqual([
      ['Description', []], ['Jan 2026', []], ['Q1 2026Quarterly', ['cmp-q']], ['YTD 2026Year-to-Date', ['cmp-ytd']],
    ])
    expect(rowOf(w, 'Sales Revenue').findAll('td').slice(1).map((td) => td.classes().filter((c) => c.startsWith('cmp-')))).toEqual([[], ['cmp-q'], ['cmp-ytd']])
  })

  it('shows computed sections as ZAVERO sub-total rows and colours each total: red below zero, then the column tone, then blue', async () => {
    const w = await open()
    expect(rowOf(w, 'Gross Profit').classes()).toContain('sub')
    expect(rowOf(w, 'Gross Profit').find('.badge').text()).toBe('AUTO')
    expect(rowOf(w, 'Sales Revenue').classes()).toContain('cmp-sec')
    const tones = (label) => rowOf(w, label).findAll('td').slice(1).map((td) => td.find('.cmp-v').classes().filter((c) => c !== 'cmp-v'))
    expect(tones('Sales Revenue')).toEqual([[], ['cmp-q-v'], ['cmp-ytd-v']])
    expect(tones('Gross Profit')).toEqual([['st-auto'], ['cmp-q-v'], ['cmp-ytd-v']])
    expect(tones('Net Profit')).toEqual([['neg'], ['cmp-q-v'], ['cmp-ytd-v']])
  })

  it('folds a section with a real button that says whether it is open, and the row still opens it on a click', async () => {
    const w = await open()
    const toggle = () => rowOf(w, 'Sales Revenue').find('button.cmp-toggle')
    expect(toggle().attributes('aria-expanded')).toBe('false')
    expect(rowOf(w, 'Gross Profit').find('button.cmp-toggle').exists()).toBe(false)
    await toggle().trigger('click')
    expect(w.vm.expandedSections.has('sales_revenue')).toBe(true)
    expect(toggle().attributes('aria-expanded')).toBe('true')
    const items = w.findAll('.cmp-table tbody tr.cmp-li')
    expect(items.map((r) => clean(r.find('td').text()))).toEqual(['Interest income', 'Fees'])
    // a line item of zero is a dash
    expect(items[1].findAll('td').slice(1).map((td) => [clean(td.text()), td.find('span').classes().filter((c) => c !== 'cmp-lv')])).toEqual([['200', []], ['—', ['mute']], ['—', ['mute']]])
    await rowOf(w, 'Sales Revenue').trigger('click')
    expect(w.vm.expandedSections.has('sales_revenue')).toBe(false)
  })

  it('Expand All and Collapse All', async () => {
    const w = await open()
    await button(w, 'Expand All').trigger('click')
    expect([...w.vm.expandedSections]).toEqual(['sales_revenue', 'cogs'])
    expect(button(w, 'Collapse All')).toBeTruthy()
  })

  it('turns the common-size line on with a ZAVERO switch', async () => {
    const w = await open()
    const sw = w.find('input.cmp-switch[type=checkbox]')
    expect(sw.element.checked).toBe(false)
    expect(w.find('.cmp-cs').exists()).toBe(false)
    await sw.setValue(true)
    expect(w.vm.showCommonSize).toBe(true)
    expect(clean(rowOf(w, 'COGS').findAll('td')[1].find('.cmp-cs').text())).toBe('40.0%')
  })

  it('has a legend with the three column kinds', async () => {
    const w = await open()
    expect(w.findAll('.cmp-leg span i').map((i) => i.classes().filter((c) => c.startsWith('cmp-k')))).toEqual([['cmp-k-m'], ['cmp-k-q'], ['cmp-k-y']])
  })

  it('says so in a ZAVERO empty state when the statement has no rows', async () => {
    const w = await open({ rows: [] })
    expect(w.find('.empty').text()).toBe('No data available for the selected period and statement type.')
  })
})

describe('the multi-period view in the ZAVERO design: year against year', () => {
  const A = [column('Jan 2026', 'month', { sales_revenue: 1200, cogs: 500, gross_profit: 700, net_profit: 100, ebitda: 300 }, { sales_revenue: { 'Interest income': 1000, Fees: 200 } }, 1), column('YTD 2026', 'ytd', { sales_revenue: 1200, cogs: 500, gross_profit: 700, net_profit: 100, ebitda: 300 }, {})]
  const B = [column('Jan 2025', 'month', { sales_revenue: 1000, cogs: 400, gross_profit: 600, net_profit: 120, ebitda: 250 }, { sales_revenue: { 'Interest income': 800, Fees: 200 } }, 1), column('YTD 2025', 'ytd', { sales_revenue: 1000, cogs: 400, gross_profit: 600, net_profit: 120, ebitda: 250 }, {})]
  const yoy = (extra = {}) => open({ mode: 'yoy', columns: A, columnsA: A, columnsB: B, ...extra })

  it('paints nothing with an inline colour and uses zv fields', async () => {
    const w = await yoy()
    w.vm.toggleAllSections()
    await nextTick()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.findAll('select.sel').map((s) => s.attributes('aria-label'))).toEqual(['Year', 'Compare with'])
  })

  it('shows the year-to-date summary in ZAVERO tiles, the change as a green or red badge', async () => {
    const w = await yoy()
    const tiles = w.findAll('.tiles .tile')
    expect(tiles.map((t) => t.find('span').text())).toEqual(['Revenue YTD', 'Gross Profit YTD', 'EBITDA YTD', 'Net Profit YTD'])
    expect(tiles.map((t) => [clean(t.find('.badge').text()), t.find('.badge').classes().filter((c) => c.startsWith('b-'))])).toEqual([
      ['▲ 20.0% vs 2025', ['b-green']], ['▲ 16.7% vs 2025', ['b-green']], ['▲ 20.0% vs 2025', ['b-green']], ['▼ 16.7% vs 2025', ['b-red']],
    ])
  })

  it('shows a dash and no change badge in a tile when the other year has no year to date, like the table', async () => {
    // a year with one statement has no year-to-date column
    const w = await yoy({ columnsB: [B[0]] })
    const tiles = w.findAll('.tiles .tile')
    expect(tiles.map((t) => t.find('span').text())).toEqual(['Revenue YTD', 'Gross Profit YTD', 'EBITDA YTD', 'Net Profit YTD'])
    expect(tiles.map((t) => [t.find('b').text(), clean(t.findAll(':scope > span')[1].text()), t.find('.badge').exists()])).toEqual([
      ['1,200', '—', false], ['700', '—', false], ['300', '—', false], ['100', '—', false],
    ])
  })

  it('puts each month over its two years and the change, and drops the change columns with the Δ% switch', async () => {
    const w = await yoy()
    const groups = () => w.findAll('.cmp-table thead tr')[0].findAll('th').slice(1).map((th) => [clean(th.text()), th.attributes('colspan')])
    expect(groups()).toEqual([['Jan', '3'], ['Full YTD', '3']])
    const sw = w.find('input.cmp-switch[type=checkbox]')
    expect(sw.element.checked).toBe(true)
    await sw.setValue(false)
    expect(groups()).toEqual([['Jan', '2'], ['Full YTD', '2']])
  })

  it('writes the year-to-date of the current year in green, and in red below zero', async () => {
    const ytdA = (w) => w.findAll('.cmp-table tbody tr').find((r) => r.find('td').text().includes('Sales Revenue')).findAll('td')[4].find('.cmp-v')
    expect(ytdA(await yoy()).classes()).toContain('cmp-ytd-v')
    const loss = [A[0], column('YTD 2026', 'ytd', { sales_revenue: -5 }, {})]
    const w = await yoy({ columns: loss, columnsA: loss })
    expect([ytdA(w).text(), ytdA(w).classes()]).toEqual(['-5', ['cmp-v', 'neg']])
  })

  it('colours a change by whether it is good: more revenue is green, more cost is red', async () => {
    const w = await yoy()
    w.vm.toggleAllSections()
    await nextTick()
    // the line items have their own change, worked out from their own figures
    const items = w.findAll('.cmp-table tbody tr.cmp-li')
    const interest = items.find((r) => r.find('td').text().includes('Interest income'))
    expect(clean(interest.findAll('td')[3].text())).toBe('+25.0%')
    expect(interest.findAll('td')[3].find('span').classes()).toContain('pos')
    expect(w.vm.changePctColor('cogs', 25)).toBe('neg')
  })

  it('works out the change of each section row from its own two years, for the month and the year to date', async () => {
    const w = await yoy()
    const change = (label) => { const tds = rowOf(w, label).findAll('td'); return [tds[3], tds[6]].map((td) => [clean(td.text()), td.find('span').classes().filter((c) => c === 'pos' || c === 'neg')]) }
    expect(change('Sales Revenue')).toEqual([['+20.0%', ['pos']], ['+20.0%', ['pos']]])
    expect(change('COGS')).toEqual([['+25.0%', ['neg']], ['+25.0%', ['neg']]])
    expect(change('Net Profit')).toEqual([['-16.7%', ['neg']], ['-16.7%', ['neg']]])
  })

  it('works out every month from its own figures, and shows no change where the current year has no statement', async () => {
    const A2 = [
      column('Jan 2026', 'month', { sales_revenue: 1200, cogs: 500 }, { sales_revenue: { Fees: 200 } }, 1),
      column('Feb 2026', 'month', { sales_revenue: 900, cogs: 450 }, { sales_revenue: { Fees: 300 } }, 2),
      column('YTD 2026', 'ytd', { sales_revenue: 2100, cogs: 950 }, { sales_revenue: { Fees: 600 } }),
    ]
    const B3 = [
      column('Jan 2025', 'month', { sales_revenue: 1000, cogs: 400 }, { sales_revenue: { Fees: 250 } }, 1),
      column('Feb 2025', 'month', { sales_revenue: 1000, cogs: 500 }, { sales_revenue: { Fees: 200 } }, 2),
      column('Mar 2025', 'month', { sales_revenue: 1000, cogs: 500 }, { sales_revenue: { Fees: 100 } }, 3),
      column('YTD 2025', 'ytd', { sales_revenue: 3000, cogs: 1400 }, { sales_revenue: { Fees: 550 } }),
    ]
    // the change is every third cell after the label: Jan, Feb, Mar, then the year to date
    const changes = (r) => r.findAll('td').filter((_, i) => i > 0 && i % 3 === 0).map((td) => [clean(td.text()), td.find('span').classes().filter((c) => ['pos', 'neg', 'mute'].includes(c))])
    const w = await yoy({ columns: A2, columnsA: A2, columnsB: B3 })
    expect(changes(rowOf(w, 'Sales Revenue'))).toEqual([['+20.0%', ['pos']], ['-10.0%', ['neg']], ['—', ['mute']], ['-30.0%', ['neg']]])
    expect(changes(rowOf(w, 'COGS'))).toEqual([['+25.0%', ['neg']], ['-10.0%', ['pos']], ['—', ['mute']], ['-32.1%', ['pos']]])
    w.vm.toggleAllSections()
    await nextTick()
    const fees = w.findAll('.cmp-table tbody tr.cmp-li').find((r) => r.find('td').text().includes('Fees'))
    expect(changes(fees)).toEqual([['-20.0%', ['neg']], ['+50.0%', ['pos']], ['—', ['mute']], ['+9.1%', ['pos']]])
    // a year with one statement has no year-to-date column, so there is no change to show for it
    const one = await yoy({ columns: [A2[0]], columnsA: [A2[0]], columnsB: B3 })
    expect(changes(rowOf(one, 'Sales Revenue')).map((c) => c[0])).toEqual(['+20.0%', '—', '—', '—'])
    one.vm.toggleAllSections()
    await nextTick()
    expect(changes(one.findAll('.cmp-table tbody tr.cmp-li').find((r) => r.find('td').text().includes('Fees'))).map((c) => c[0])).toEqual(['-20.0%', '—', '—', '—'])
  })

  it('counts a rise in the non-performing portfolio or the ECL reserve as bad, like a cost', async () => {
    const w = await yoy()
    expect(['portfolio_non_performing', 'ecl_reserve', 'cogs'].map((k) => [w.vm.changePctColor(k, 50), w.vm.changePctColor(k, -50)])).toEqual([['neg', 'pos'], ['neg', 'pos'], ['neg', 'pos']])
    expect(['portfolio_performing', 'sales_revenue'].map((k) => w.vm.changePctColor(k, 50))).toEqual(['pos', 'pos'])
  })

  it('paints the change of the non-performing portfolio and the ECL reserve rows on the balance sheet: a rise red, a fall green', async () => {
    const BS = [
      { key: 'portfolio_performing', label: 'Performing Portfolio', statement_type: 'balance_sheet', is_computed: false, line_item_labels: [] },
      { key: 'portfolio_non_performing', label: 'Non-Performing Portfolio', statement_type: 'balance_sheet', is_computed: false, line_item_labels: [] },
      { key: 'ecl_reserve', label: 'ECL Reserve', statement_type: 'balance_sheet', is_computed: false, line_item_labels: [] },
    ]
    const A2 = [
      column('Jan 2026', 'month', { portfolio_performing: 4400, portfolio_non_performing: 600, ecl_reserve: 90 }, {}, 1),
      column('Feb 2026', 'month', { portfolio_performing: 3600, portfolio_non_performing: 400, ecl_reserve: 130 }, {}, 2),
      column('YTD 2026', 'ytd', { portfolio_performing: 3600, portfolio_non_performing: 400, ecl_reserve: 130 }, {}),
    ]
    const B2 = [
      column('Jan 2025', 'month', { portfolio_performing: 4000, portfolio_non_performing: 500, ecl_reserve: 100 }, {}, 1),
      column('Feb 2025', 'month', { portfolio_performing: 4000, portfolio_non_performing: 500, ecl_reserve: 100 }, {}, 2),
      column('YTD 2025', 'ytd', { portfolio_performing: 4000, portfolio_non_performing: 500, ecl_reserve: 100 }, {}),
    ]
    // the change is every third cell after the label: Jan, Feb, then the year to date
    const changes = (r) => r.findAll('td').filter((_, i) => i > 0 && i % 3 === 0).map((td) => [clean(td.text()), td.find('span').classes().filter((c) => ['pos', 'neg', 'mute'].includes(c))])
    const w = await yoy({ rows: [...ROWS, ...BS], columns: A2, columnsA: A2, columnsB: B2 })
    await w.findAll('.subtabs button')[1].trigger('click')
    expect(w.vm.activeTab).toBe('balance_sheet')
    expect(changes(rowOf(w, 'Non-Performing Portfolio'))).toEqual([['+20.0%', ['neg']], ['-20.0%', ['pos']], ['-20.0%', ['pos']]])
    expect(changes(rowOf(w, 'ECL Reserve'))).toEqual([['-10.0%', ['pos']], ['+30.0%', ['neg']], ['+30.0%', ['neg']]])
    // a performing portfolio that grows is good news, so its rise stays green
    expect(changes(rowOf(w, 'Performing Portfolio'))).toEqual([['+10.0%', ['pos']], ['-10.0%', ['neg']], ['-10.0%', ['neg']]])
  })

  it('asks to switch mode on the ratios tab instead of showing the year-on-year table', async () => {
    const w = await yoy()
    await button(w, '📐 Ratio Analysis').trigger('click')
    expect([...w.find('.empty').element.children].map((c) => clean(c.textContent))).toEqual(['📐 Ratio Analysis', 'Switch to Monthly or Custom mode to view ratio trends across periods.'])
    expect(w.find('.cmp-table').exists()).toBe(false)
    expect(w.find('.tiles').exists()).toBe(false)
  })

})

describe('the multi-period view in the ZAVERO design: custom periods and ratios', () => {
  it('compares the chosen periods, with a link to change them', async () => {
    const w = await open({ mode: 'custom' })
    expect(clean(w.find('.cmp-custom-head').text())).toContain('Comparing 3 selected period(s)')
    expect(w.find('.cmp-custom-head a').attributes('href')).toBe('/companies/4/financial-statements')
    expect(w.findAll('.cmp-table thead th').map((th) => clean(th.text()))).toEqual(['Description', 'Jan 2026', 'Q1 2026', 'YTD 2026'])
  })

  it('with no chosen periods shows a ZAVERO empty state that leads back to the list', async () => {
    const w = await open({ mode: 'custom', columns: [], columnsA: [] })
    expect(w.find('.empty').text()).toContain('Custom Period Comparison')
    expect(w.find('.empty a').attributes('href')).toBe('/companies/4/financial-statements')
  })

  it('shows each ratio group as a ZAVERO table in its tone, and each value in its tone', async () => {
    const T = { sales_revenue: 1000, gross_profit: 600, net_profit: -20, total_assets: 5000, total_equity: 1000 }
    const w = await open({ columns: [column('Jan 2026', 'month', T, {}, 1)], columnsA: [column('Jan 2026', 'month', T, {}, 1)] })
    await button(w, '📐 Ratio Analysis').trigger('click')
    expect(w.find('.note.info').text()).toContain('Ratio Analysis — Computed from Statement Totals')
    const groups = w.findAll('.cmp-ratio')
    expect(groups.map((g) => g.find('thead th').classes().filter((c) => c.startsWith('tone-')))).toEqual([['tone-blue'], ['tone-green'], ['tone-amber'], ['tone-violet'], ['tone-red']])
    const value = (label) => w.findAll('.cmp-ratio tbody tr').find((r) => r.text().includes(label)).findAll('td')[1].find('span')
    expect([value('Gross Profit Margin').text(), value('Gross Profit Margin').classes()]).toEqual(['60.0%', ['num', 'pos']])
    expect(value('Net Profit Margin').classes()).toContain('neg')
    expect([value('Debt-to-Equity').text(), value('Debt-to-Equity').classes()]).toEqual(['—', ['num', 'mute']])
    expect(w.findAll('.cmp-ratio tbody tr')[0].find('.badge').text()).toBe('%')
  })
})

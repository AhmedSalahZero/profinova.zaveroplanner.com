// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the statements list and the statement view in the ZAVERO design
//  Location: tests/js/statements/ZaveroStatementPages.test.js
//
//  The list moves to ZAVERO cards per year, ZAVERO tables and badges, and the copy and delete questions
//  to ZvModal. The view moves to ZAVERO sub-tabs, notes, tables with sub-total rows and ratio cards,
//  with no inline colours. The data has the shape FinancialStatementController::show sends.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, button } from '../helpers/behaviour.js'

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const parts = (el) => [...el.children].map((c) => clean(c.textContent))

beforeEach(() => { resetInertia(); document.body.innerHTML = '' })

// ════════ the list ════════════════════════════════════════════════
const S = (id, from, to, extra = {}) => ({ id, period_from: from, period_to: to, status: 'final', currency: 'EGP', created_at: '2026-05-01', ...extra })
const STATEMENTS = [S(1, '2025-01-01', '2025-01-31'), S(2, '2026-01-01', '2026-01-31'), S(3, '2026-02-01', '2026-02-28', { status: 'draft' }), S(4, '2025-02-01', '2025-02-28')]
const list = (statements = STATEMENTS, page = {}) => openPage('FinancialStatements/Index.vue', { props: { company: { id: 4, name: 'Nile' }, statements }, page })
const action = (row, label) => row.find(`[aria-label="${label}"]`)

describe('the statements list in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing with an inline colour, in the list and in both questions', async () => {
    const w = await list()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.confirmCopy(STATEMENTS[0])
    await nextTick()
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.vm.copyTarget = null
    w.vm.confirmDelete(STATEMENTS[0])
    await nextTick()
    expect(painted(dialog())).toEqual([])
  })

  it('keeps the links of the page head, and offers Multi-Period View and Compare only when they can work', async () => {
    const w = await list()
    const head = () => w.findAll('.pagehead .actions > *').map((a) => [clean(a.text()), a.attributes('href') ?? null])
    expect(head()).toEqual([
      ['📊 Multi-Period View', '/companies/4/financial-statements/compare?mode=monthly'],
      ['New Statement', '/companies/4/financial-statements/create'],
      ['Upload Excel', '/companies/4/financial-statements/upload'],
    ])
    w.vm.selected = [1, 2]
    await nextTick()
    expect(head()[1]).toEqual(['Compare 2 Selected', null])
    expect((await list([S(1, '2025-01-01', '2025-01-31')])).findAll('.pagehead .actions > *').map((a) => clean(a.text()))).toEqual(['New Statement', 'Upload Excel'])
  })

  it('shows the saved message and the compare tip as ZAVERO notes', async () => {
    try {
      const w = await list(STATEMENTS, { flash: { success: 'Statement saved.' } })
      expect(w.find('.note.ok').text()).toBe('Statement saved.')
      expect(w.find('.note.info').text()).toContain('Tick the checkboxes on 2 or more statements')
      w.vm.selected = [1, 2]
      await nextTick()
      expect(w.find('.note.info').exists()).toBe(false)
    } finally {
      delete inertia.page.props.flash
    }
  })

  it('shows a ZAVERO empty state with a link to the first statement', async () => {
    const w = await list([])
    expect(w.find('.empty').text()).toContain('No financial statements yet')
    expect(w.find('.empty a').attributes('href')).toBe('/companies/4/financial-statements/create')
  })

  it('puts each year in a card that folds with a button, with its final and draft counts', async () => {
    const w = await list()
    const cards = w.findAll('.st-year')
    expect(cards.map((c) => c.find('.st-year-head .badge').text())).toEqual(['2026', '2025'])
    const head = cards[0].find('button.st-year-head')
    expect(head.attributes('aria-expanded')).toBe('true')
    expect(cards[0].findAll('.st-counts .badge').map((b) => [b.text(), b.classes().filter((c) => c.startsWith('b-'))])).toEqual([['1 Final', ['b-green']], ['1 Draft', ['b-amber']]])
    await head.trigger('click')
    expect(head.attributes('aria-expanded')).toBe('false')
    expect(cards[0].find('.tw').isVisible()).toBe(false)
    expect(cards[1].find('.tw').isVisible()).toBe(true)
  })

  it('lists each statement in a ZAVERO table with its status badge and labelled actions', async () => {
    const w = await list()
    const rows = w.findAll('.st-year')[0].findAll('tbody tr')
    expect(rows.map((r) => parts(r.element).slice(1, 5))).toEqual([
      ['Feb 1, 2026to Feb 28, 2026', 'EGP', '✏ Draft', '2026-05-01'],
      ['Jan 1, 2026to Jan 31, 2026', 'EGP', '✓ Final', '2026-05-01'],
    ])
    expect(rows.map((r) => r.find('.badge').classes().filter((c) => c.startsWith('b-')))).toEqual([['b-amber'], ['b-green']])
    expect(action(rows[1], 'View & Analysis').attributes('href')).toBe('/companies/4/financial-statements/2')
    expect(action(rows[1], 'Export to Excel').attributes('href')).toBe('/companies/4/financial-statements/2/export')
    expect(action(rows[1], 'Edit').attributes('href')).toBe('/companies/4/financial-statements/2/edit')
    expect(action(rows[1], 'Delete').classes()).toContain('dng')
    await rows[1].find('input[type=checkbox]').setValue(true)
    expect(w.vm.selected).toEqual([2])
  })

  it('asks in the ZAVERO dialog before deleting, and Yes deletes that statement', async () => {
    const w = await list()
    const row = w.findAll('.st-year')[0].findAll('tbody tr')[1]
    await action(row, 'Delete').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Statement?')
    expect(clean(dialog().textContent)).toContain('Jan 1, 2026 — Jan 31, 2026')
    const yes = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Yes, Delete')
    expect(yes.classList.contains('btn-red')).toBe(true)
    yes.click()
    expect(inertia.router.delete.mock.calls[0][0]).toBe('/companies/4/financial-statements/2')
    ;[...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancel').click()
    await nextTick()
    expect(w.vm.deleteTarget).toBeNull()
  })

  it('copies in the ZAVERO dialog: labelled dates, the amounts choice, the error and the busy button', async () => {
    const w = await list()
    const row = w.findAll('.st-year')[0].findAll('tbody tr')[1]
    await action(row, 'Copy Statement').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Copy Statement')
    const from = dialog().querySelector('#copy-from')
    expect(dialog().querySelector('label[for="copy-from"]').textContent).toBe('New Period From')
    expect(from.value).toBe('2026-02-01')
    expect(dialog().querySelector('#copyAmounts').checked).toBe(true)
    w.vm.copyForm.period_to = '2026-01-01'
    const create = () => [...dialog().querySelectorAll('button')].find((b) => /Create Copy|Copying/.test(b.textContent))
    create().click()
    await nextTick()
    expect(dialog().querySelector('.note.bad').textContent).toContain('Period To must be after Period From.')
    w.vm.copyForm.period_to = '2026-02-28'
    create().click()
    await nextTick()
    expect(inertia.router.post.mock.calls[0][0]).toBe('/companies/4/financial-statements/2/copy')
    expect(create().disabled).toBe(true)
    expect(create().textContent.trim()).toBe('Copying…')
    expect(create().classList.contains('btn-amber')).toBe(true)
  })
})

// ════════ the view ════════════════════════════════════════════════
const section = (key, name, total, items = [], extra = {}) => ({ id: key.length, section_key: key, display_name: name, is_computed: false, total, common_size: 50, line_items: items.map(([label, amount]) => ({ label, amount })), ...extra })
const SECTIONS = {
  income: [
    section('sales_revenue', 'Sales Revenues', 1000, [['Interest income', 800], ['Fees', 200]], { common_size: 100 }),
    section('gross_profit', 'Gross Profit', 400, [], { is_computed: true, common_size: 40 }),
    section('net_profit', 'Net Profit', -50, [], { is_computed: true, common_size: null }),
  ],
  balance_sheet: [section('cash', 'Cash & Banks', 500, [['Cash', 500]])],
  cashflow: [section('operating', 'Operating Cash Flow', 300, [['Collections', 300]])],
}
const RATIOS = {
  profitability: [{ key: 'net_margin_pct', label: 'Net margin', value: 12.345 }, { key: 'roe', label: 'ROE', value: null }, { key: 'gross_margin_pct', label: 'Gross margin', value: 40 }],
  leverage: [{ key: 'debt_to_equity', label: 'Debt to equity', value: 7 }],
}
const view = (extra = {}) => openPage('FinancialStatements/Show.vue', { props: { company: { id: 4, name: 'Nile' }, statement: { id: 7, period_from: '2026-01-01', period_to: '2026-01-31', status: 'final', currency: 'EGP', notes: 'Reviewed by the CFO' }, sections: SECTIONS, ratios: RATIOS, bsBalance: { balanced: true, difference: 0 }, ...extra } })
const tab = (w, label) => w.findAll('.subtabs button').find((b) => b.text().includes(label))

describe('the statement view in the ZAVERO design', () => {
  it('paints nothing with an inline colour on any tab', async () => {
    const w = await view()
    expect(w.findAll('.subtabs button')).toHaveLength(4)
    for (const label of ['Income Statement', 'Balance Sheet', 'Cash Flow', 'Ratios']) {
      await tab(w, label).trigger('click')
      expect(painted(w.element)).toEqual([])
    }
  })

  it('switches the statements with ZAVERO sub-tabs that say which one is open', async () => {
    const w = await view()
    expect(w.findAll('.subtabs button').map((b) => [b.classes('on'), b.attributes('aria-pressed')])).toEqual([[true, 'true'], [false, 'false'], [false, 'false'], [false, 'false']])
    await tab(w, 'Cash Flow').trigger('click')
    expect(w.vm.activeTab).toBe('cashflow')
    expect(tab(w, 'Cash Flow').classes()).toContain('on')
  })

  it('has the back link, the period with its status badge, and the edit and export links', async () => {
    const w = await view()
    expect(w.find('.backlink').attributes('href')).toBe('/companies/4/financial-statements')
    expect(w.find('.pagehead .lead .badge').classes()).toContain('b-green')
    const draft = await view({ statement: { id: 7, period_from: '2026-01-01', period_to: '2026-01-31', status: 'draft', currency: 'EGP' } })
    expect(draft.find('.pagehead .lead .badge').classes()).toContain('b-amber')
    expect(w.findAll('.pagehead .actions a').map((a) => [clean(a.text()), a.attributes('href')])).toEqual([
      ['Edit', '/companies/4/financial-statements/7/edit'], ['Export Excel', '/companies/4/financial-statements/7/export'],
    ])
  })

  it('lays out a statement with section rows, ZAVERO sub-total rows for the computed ones, and the line items under them', async () => {
    const w = await view()
    const rows = w.findAll('.st-table tbody tr')
    expect(rows.map((r) => r.classes().filter((c) => ['st-sec', 'sub', 'st-li'].includes(c)))).toEqual([['st-sec'], ['st-li'], ['st-li'], ['sub'], ['sub']])
    expect(rows[3].find('.badge').text()).toBe('AUTO')
    expect(rows.map((r) => r.findAll('td')[1].classes().filter((c) => c !== 'num'))).toEqual([['pos'], [], [], ['st-auto'], ['neg']])
    expect(rows.map((r) => parts(r.element))).toEqual([
      ['Sales Revenues', '1,000', '100%'], ['→ Interest income', '800', ''], ['→ Fees', '200', ''], ['AUTOGross Profit', '400', '40%'], ['AUTONet Profit', '-50', '—'],
    ])
  })

  it('turns the common-size column on and off with a ZAVERO switch', async () => {
    const w = await view()
    const sw = w.find('input.st-switch[type=checkbox]')
    expect(sw.element.checked).toBe(true)
    expect(w.findAll('.st-table thead th')).toHaveLength(3)
    await sw.setValue(false)
    expect(w.vm.showCommonSize).toBe(false)
    expect(w.findAll('.st-table thead th')).toHaveLength(2)
    // the cash flow never has the % column, even with the switch on
    await sw.setValue(true)
    await tab(w, 'Cash Flow').trigger('click')
    expect(w.findAll('.st-table thead th').map((th) => clean(th.text()))).toEqual(['Description', 'Amount (EGP)'])
  })

  it('says on the balance sheet whether it balances, in a ZAVERO note', async () => {
    const ok = await view()
    await tab(ok, 'Balance Sheet').trigger('click')
    expect(ok.find('.note.ok').text()).toContain('Balance sheet is balanced')
    const off = await view({ bsBalance: { balanced: false, difference: 1250.5 } })
    await tab(off, 'Balance Sheet').trigger('click')
    expect(clean(off.find('.note.bad').text())).toContain('Out of balance by 1,250.5 EGP')
  })

  it('shows a ZAVERO empty state for a statement with no data', async () => {
    const w = await view({ sections: { ...SECTIONS, cashflow: [] } })
    await tab(w, 'Cash Flow').trigger('click')
    expect(w.find('.empty').text()).toBe('No cash flow data entered yet.')
  })

  it('shows the ratios in ZAVERO cards, each value in its tone, and the notes', async () => {
    const w = await view()
    await tab(w, 'Ratios').trigger('click')
    const cards = w.findAll('.st-ratios .card')
    expect(cards.map((c) => clean(c.find('h3').text()))).toEqual(['💰 profitability Ratios', '⚖️ leverage Ratios'])
    const value = (label) => w.findAll('.st-ratio').find((r) => r.text().includes(label)).find('.st-ratio-value')
    // num: a number stays left to right in Arabic (rtl.css), so -2.8% is not written 2.8%-
    expect([value('Net margin').text(), value('Net margin').classes()]).toEqual(['12.35%', ['st-ratio-value', 'num', 't-amber']])
    expect(value('Gross margin').classes()).toContain('pos')
    expect(value('Debt to equity').classes()).toContain('neg')
    expect(value('ROE').text()).toBe('Need data')
    expect(value('ROE').classes()).toContain('mute')
    expect(w.find('.note.info').text()).toContain('NBFS Ratios')
    expect(w.find('.st-notes').text()).toContain('Reviewed by the CFO')
  })
})

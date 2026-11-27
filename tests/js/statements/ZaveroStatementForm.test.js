// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the statement entry form in the ZAVERO design
//  Location: tests/js/statements/ZaveroStatementForm.test.js
//
//  The new / edit statement form moves to ZAVERO: a period card of ZAVERO fields, sub-tabs that tick the
//  filled statements, section cards with labelled rows, the balance sheet in three cards whose parts keep
//  their tones, schedule buttons that show when a schedule is set, and the schedule editor in ZvModal —
//  with no inline colour and no colour changed by a mouse handler. Nothing it sends changes.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage } from '../helpers/behaviour.js'

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const clean = (t) => t.replace(/\s+/g, ' ').trim()

beforeEach(() => { resetInertia(); document.body.innerHTML = '' })

const INCOME = [
  { key: 'revenue', label: 'Revenue', computed: false },
  { key: 'expenses', label: 'Expenses', computed: false },
  { key: 'net_profit', label: 'Net Profit', computed: true, from: [{ key: 'revenue', sign: 1 }, { key: 'expenses', sign: -1 }] },
]
const CASHFLOW = [
  { key: 'cf_in', label: 'Cash In', computed: false },
  { key: 'cf_net', label: 'Net Cash', computed: true, from: [{ key: 'cf_in', sign: 1 }] },
]
const open = (extra = {}) => openPage('FinancialStatements/Create.vue', { props: { company: { id: 7, name: 'Nile Finance', currency: 'EGP' }, statement: null, existingSections: null, incomeSections: INCOME, balanceSections: [], cashflowSections: CASHFLOW, ...extra } })
const button = (root, label) => [...root.querySelectorAll('button')].find((b) => clean(b.textContent) === label)
const sub = (w, title) => w.findAll('.fs-sub').find((s) => s.find('.fs-sub-title').text().includes(title))

describe('the statement form in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing inline, with rows on every part and the schedule editor open', async () => {
    const w = await open()
    const vm = w.vm
    vm.addLineItem('income', 'revenue'); vm.addLineItem('cashflow', 'cf_in')
    vm.addFixedAsset(); vm.addLtInvestment(); vm.addOtherLtAsset(); vm.addRouAsset(); vm.addOtherDebtor()
    vm.addLeaseRentLiability(); vm.addOtherCreditor(); vm.addLtBankLoan(); vm.addOtherLtLiability()
    vm.ltInvestments[0].settlement_schedule = [{ month: '2026-02', amount: 100 }]
    vm.cashBanks = 1000
    await nextTick()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.html()).not.toMatch(/onmouse|currentTarget/)
    vm.form.period_from = '2026-01-01'; vm.form.period_to = '2026-03-31'
    vm.openModal('settlement', 'lt_investments', 0)
    await nextTick()
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
  })

  it('has the back link, a title for a new or an edited statement, and the period in ZAVERO fields', async () => {
    const w = await open()
    expect(w.find('.backlink').attributes('href')).toBe('/companies/7/financial-statements')
    expect(w.find('.pagehead h2').text()).toBe('📄 New Financial Statement')
    expect(w.find('.pagehead .lead').text()).toBe('Nile Finance · EGP')
    expect(w.findAll('.fs-period .fld-label').map((l) => [l.text(), l.attributes('for')])).toEqual([
      ['From *', 'fs-from'], ['To *', 'fs-to'], ['Status', 'fs-status'], ['Notes (optional)', 'fs-notes'],
    ])
    expect(w.find('#fs-status').classes()).toContain('sel')
  })

  it('marks a missing date on its field and says so under it', async () => {
    const w = await open()
    w.vm.submitForm()
    await nextTick()
    expect(w.find('#fs-from').attributes('aria-invalid')).toBe('true')
    expect(w.find('#fs-from-error').text()).toBe('Required')
    expect(w.find('#fs-from').attributes('aria-describedby')).toBe('fs-from-error')
    expect(w.find('#fs-to').attributes('aria-invalid')).toBe('false')
    expect(inertia.router.post).not.toHaveBeenCalled()
  })

  it('switches the statements with ZAVERO sub-tabs that tick the filled ones, and the head pills follow', async () => {
    const w = await open()
    const tabs = () => w.findAll('.subtabs button')
    expect(tabs().map((b) => [b.classes('on'), b.attributes('aria-pressed')])).toEqual([[true, 'true'], [false, 'false'], [false, 'false']])
    w.vm.addLineItem('cashflow', 'cf_in')
    await nextTick()
    expect(tabs()[2].find('.fs-done').exists()).toBe(true)
    await tabs()[1].trigger('click')
    expect(w.vm.activeTab).toBe('balance_sheet')
    expect(w.findAll('.fs-progress button').map((b) => b.classes().filter((c) => ['on', 'done'].includes(c)))).toEqual([[], ['on'], ['done']])
    await w.findAll('.fs-progress button')[0].trigger('click')
    expect(w.vm.activeTab).toBe('income')
  })

  it('shows a section as a card: the computed one with its formula, the others with labelled rows that can be removed', async () => {
    const w = await open()
    const card = (label) => w.findAll('.fs-sec').find((c) => c.find('h3').text().includes(label))
    expect(card('Net Profit').find('.badge').text()).toBe('Auto')
    expect(card('Net Profit').find('.fs-formula').text()).toContain('Auto-calculated:')
    expect(card('Revenue').find('.fs-empty').text()).toBe('No rows yet — click "+ Add Row"')
    await button(card('Revenue').element, '+ Add Row').click()
    await nextTick()
    const row = card('Revenue').find('.fs-line')
    expect(row.find('input[type=text]').attributes('aria-label')).toBe('Description')
    expect(row.find('input[type=number]').attributes('aria-label')).toBe('Amount (EGP)')
    await row.find('input[type=number]').setValue('1500')
    expect(clean(card('Revenue').find('.fs-sec-total').text())).toBe('1,500 EGP')
    expect(card('Revenue').find('.fs-sec-total').classes()).toContain('pos')
    expect(card('Net Profit').find('.fs-sec-total').classes()).toContain('st-auto')
    await row.find('button[aria-label="Remove row"]').trigger('click')
    expect(w.vm.getSectionItems('income', 'revenue')).toHaveLength(0)
  })

  it('lays the balance sheet out in three cards whose parts keep their tones', async () => {
    const w = await open()
    expect(w.findAll('.fs-block').map((b) => clean(b.find('.fs-block-head').text()))).toEqual([
      '📦 ASSETS 0 EGP', '⚖️ LIABILITIES 0 EGP', "🏛 SHAREHOLDERS' EQUITY 0 EGP",
    ])
    const tone = (title) => sub(w, title).classes().filter((c) => c.startsWith('tone-'))
    expect(tone('Fixed Assets')).toEqual(['tone-blue'])
    expect(tone('Long-Term Investments')).toEqual(['tone-violet'])
    expect(tone('Right of Use Assets')).toEqual(['tone-amber'])
    expect(tone('Portfolio Outstanding')).toEqual(['tone-cyan'])
    expect(tone('Other Debtors')).toEqual([])
    expect(tone('Long-Term Bank Loans')).toEqual(['tone-blue'])
    expect(sub(w, 'Right of Use Assets').find('.badge').classes()).toContain('b-amber')
    expect(sub(w, 'Other Debtors').find('.badge').classes()).toContain('b-green')
  })

  it('shows on a schedule button whether a schedule is set, with its total', async () => {
    const w = await open()
    w.vm.addLtBankLoan()
    await nextTick()
    const sched = (label) => sub(w, 'Long-Term Bank Loans').findAll('.fs-sched').find((b) => b.text().includes(label))
    expect(sched('Installment').classes()).not.toContain('on')
    w.vm.ltBankLoans[0].installment_schedule = [{ month: '2026-02', amount: 500 }, { month: '2026-03', amount: 250 }]
    w.vm.ltBankLoans[0].interest_schedule = [{ month: '2026-02', amount: 40 }]
    await nextTick()
    expect([sched('Installment').classes(), clean(sched('Installment').text())]).toEqual([expect.arrayContaining(['on', 'tone-cyan']), '📅 Installment Payment Schedule (750)'])
    expect(sched('Interest').classes()).toEqual(expect.arrayContaining(['on', 'tone-violet']))
  })

  it('edits a schedule in the ZAVERO dialog: the months, the balance against the scheduled total, Clear All and Save', async () => {
    const w = await open()
    w.vm.form.period_from = '2026-01-01'; w.vm.form.period_to = '2026-03-31'
    w.vm.addOtherDebtor()
    w.vm.otherDebtors[0].amount = 300
    await nextTick()
    await sub(w, 'Other Debtors').find('.fs-sched').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe(w.vm.modal.title)
    const months = [...dialog().querySelectorAll('input.inp[type=number]')]
    expect(months.length).toBe(w.vm.modal.slots.length)
    expect(dialog().querySelector('label.fld-label').getAttribute('for')).toBe(months[0].id)
    w.vm.modal.slots.forEach((s) => { s.amount = 100 })
    await nextTick()
    const scheduled = () => dialog().querySelector('.fs-scheduled')
    expect(scheduled().classList.contains(w.vm.scheduledMatchesBalance ? 'pos' : 't-amber')).toBe(true)
    button(dialog(), 'Clear All').click()
    expect(w.vm.modal.slots.every((s) => s.amount === 0)).toBe(true)
    w.vm.modal.slots[0].amount = 300
    button(dialog(), 'Save Schedule').click()
    await nextTick()
    expect(w.vm.modal.open).toBe(false)
    expect(w.vm.otherDebtors[0].settlement_schedule.map((s) => s.amount)).toContain(300)
  })

  it('says in a ZAVERO note whether the balance sheet balances', async () => {
    const w = await open()
    w.vm.cashBanks = 1000; w.vm.fundingLoans.amount = 600; w.vm.equityData.paid_up_capital = 300
    await nextTick()
    expect(clean(w.find('.fs-balance.note').text())).toContain('Out of balance by 100 EGP')
    expect(w.find('.fs-balance').classes()).toContain('bad')
    expect(w.find('.fs-check').classes()).toContain('bad')
    w.vm.equityData.paid_up_capital = 400
    await nextTick()
    expect(w.find('.fs-balance').classes()).toContain('ok')
    expect(clean(w.find('.fs-check').text())).toContain('Balance sheet is balanced')
  })

  it('saves with a ZAVERO button that says what it does and stays busy while it saves', async () => {
    const w = await open({ statement: { id: 5, period_from: '2026-01-01', period_to: '2026-01-31', status: 'final', notes: '' } })
    expect(w.find('.pagehead h2').text()).toBe('✏️ Edit Financial Statement')
    const save = () => w.findAll('button').find((b) => /Update Statement|Saving/.test(b.text()))
    expect(save().classes()).toContain('btn')
    await save().trigger('click')
    expect(inertia.router.put.mock.calls[0][0]).toBe('/companies/7/financial-statements/5')
    expect(save().text()).toBe('Saving...')
    expect(save().attributes('disabled')).toBeDefined()
  })
})

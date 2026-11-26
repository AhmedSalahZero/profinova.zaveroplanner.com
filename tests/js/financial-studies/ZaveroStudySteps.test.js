// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the study step pages in the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroStudySteps.test.js
//
//  The study steps move to the ZAVERO shell the way the Sales pages did: white
//  .inp/.sel/.pin fields, ZAVERO tables and buttons, no inline colours, and the
//  write-up box in the ZAVERO drawer.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton, fakeServer, BASE } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import GeneralAssumptions from '@/Pages/FinancialStudies/GeneralAssumptions.vue'
import PageWriteup from '@/Pages/FinancialStudies/StudyWriteup.vue'
import Manpower from '@/Pages/FinancialStudies/ManpowerProjection.vue'
import Expenses from '@/Pages/FinancialStudies/ExpensesProjection.vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

function open(Page, props = {}) {
  resetInertia()
  return mount(Page, {
    props: baseProps(props),
    global: { stubs: { ZaveroLayout: Shell, StudyBar: true }, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
}

const study = { id: 9, name: 'Test Study', company_id: 7, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01' }
const painted = (root) => [...root.querySelectorAll('[style]')].map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZv = (w) => w.findAll('input, select, textarea').filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classes().includes(c))).map((f) => f.html().slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const bodyButton = (text) => [...document.body.querySelectorAll('button')].find((b) => b.textContent.replace(/\s+/g, ' ').trim() === text)
const toast = useZvToast()
const answer = (json, ok = true) => ({ ok, status: ok ? 200 : 422, json: () => Promise.resolve(json) })
// a server whose answer comes only when the test says so
function slowServer() {
  const pending = []
  globalThis.fetch = vi.fn(() => new Promise((resolve) => pending.push(resolve)))
  return (json) => pending.shift()(answer(json))
}

// ── General Assumptions ───────────────────────────────────────────────────────
const gaProps = (extra = {}) => ({ study, products: ['leasing', 'micro_finance'],
  existingAssumptions: { profit_dividend_type: ['mixed', 'cash'] }, ...extra })

describe('General Assumptions page in the ZAVERO design', () => {
  beforeEach(() => resetInertia())

  it('sits in the study bar as the General Assumptions page', () => {
    const w = open(GeneralAssumptions, gaProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('general_assumptions')
  })

  it('uses only white zv controls and paints nothing with an inline colour', () => {
    const w = open(GeneralAssumptions, gaProps())
    expect(notZv(w)).toEqual([])
    expect(painted(w.element)).toEqual([])
  })

  it('splits a mixed dividend: the cash share typed leaves the rest in shares', async () => {
    const w = open(GeneralAssumptions, gaProps())
    await w.find('[data-test="mixed-cash-pct"]').setValue(70)
    expect(w.vm.form.profit.mixed_shares_pct[0]).toBe(30)
    expect(w.find('.mix-bar-cash').attributes('style')).toBe('width: 70%;')
  })

  it('marks the computed Net CBE row and the first month of each year with classes', () => {
    const w = open(GeneralAssumptions, gaProps())
    const net = w.findAll('tr').find((tr) => tr.find('td').exists() && tr.find('td').text() === 'Net CBE Lending Corridor %')
    expect(net.classes()).toContain('computed-row')
    const headers = w.findAll('th.yr-start')
    expect(headers.map((th) => th.text())).toEqual(["Jan'2026", "Jan'2027", "Jan'2026", "Jan'2027"])
  })

  it('locks both save buttons while the assumptions are being saved', async () => {
    const w = open(GeneralAssumptions, gaProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    expect(findButton(w, /Save\s*&\s*Exit/).attributes('disabled')).toBeDefined()
    expect(findButton(w, /Saving/).attributes('disabled')).toBeDefined()
    expect(inertia.router.post.mock.calls[0][1].submit_button).toBe('next')
    inertia.router.post.mock.calls[0][2].onFinish()
    await nextTick()
    expect(findButton(w, /Save\s*&\s*Exit/).attributes('disabled')).toBeUndefined()
  })

  it('shows the message the server sent after a save', () => {
    inertia.page.props = { ...(inertia.page.props ?? {}), flash: { success: 'General assumptions saved.' } }
    const w = open(GeneralAssumptions, gaProps())
    expect(w.find('.note.ok').text()).toBe('General assumptions saved.')
    inertia.page.props = { ...inertia.page.props, flash: {} }
  })
})

// ── The page write-up box (General Assumptions) ───────────────────────────────
describe('the page write-up box in the ZAVERO design', () => {
  const box = (props = {}) => mount(PageWriteup, {
    props: { stepKey: 'general_assumptions', stepLabel: 'General Assumptions', studyName: 'Plan', ...props },
    attachTo: document.body,
  })

  it('shows a dot on its button when there is text, and opens in the ZAVERO drawer', async () => {
    const w = box({ savedText: 'Our assumptions', summaryColumns: [{ key: 'item', label: 'Item' }, { key: 'value', label: 'Value' }],
      summaryRows: [{ item: '— Reserve', _section: true }, { item: 'Legal Reserve Rate', value: '10%' }, { item: 'Total', value: '10%', _total: true }],
      summaryPills: [{ label: 'Leasing', tone: 'k1' }] })
    expect(w.find('span.writeup-dot').exists()).toBe(true)
    await w.find('button').trigger('click')
    const d = dialog()
    expect(d).not.toBeNull()
    expect(d.querySelectorAll('tbody tr.sub')).toHaveLength(1)
    expect(d.querySelectorAll('tbody tr.tot')).toHaveLength(1)
    expect(d.querySelector('.pill').classList.contains('pill-k1')).toBe(true)
    expect(d.querySelector('textarea').classList.contains('pin')).toBe(true)
    expect(painted(d)).toEqual([])
    w.unmount()
  })

  it('has no dot when there is no text', () => {
    const w = box()
    expect(w.find('span.writeup-dot').exists()).toBe(false)
    w.unmount()
  })
})

// ── Manpower ──────────────────────────────────────────────────────────────────
const mpDepts = [
  { id: 1, name: 'Operations', titles: [{ title_id: 10, title_name: 'Manager', dept_id: 1 }] },
  { id: 2, name: 'Finance', titles: [{ title_id: 20, title_name: 'Accountant', dept_id: 2 }] },
]
const mpSaved = [{ manpower_title_id: 10, net_salary: 10000, salary_taxes_pct: 10, social_insurance_pct: 20, annual_increase_pct: 0,
  y1_count: Array(12).fill(2), y2_count: Array(12).fill(3), annual_count: [], existing_count: null }]
const mpMonth = (i) => ({ month_index: i, month: `2026-0${i}`, net_salary_cost: 20000, salary_taxes_expense: 2000, salary_taxes_payable: 2000,
  social_ins_expense: 4000, social_ins_payable: 4000, gross_salary_cost: 26000,
  department_breakdown: { Operations: { net: 20000, taxes: 2000, soc_ins: 4000, gross: 26000 } } })
const mpProps = (extra = {}) => ({ study, departmentData: mpDepts, savedRows: mpSaved, savedResults: [mpMonth(1), mpMonth(2)], ...extra })

describe('Manpower page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast() })

  it('sits in the study bar as the Manpower page', () => {
    const w = open(Manpower, mpProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('manpower')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in the page and the write-up', async () => {
    const w = open(Manpower, mpProps())
    expect(notZv(w)).toEqual([])
    expect(painted(w.element)).toEqual([])
    await findButton(w, /^By Department$/).trigger('click')
    expect(painted(w.element)).toEqual([])
    await findButton(w, /Write-up/).trigger('click')
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.unmount()
  })

  it('shows the section status as a ZAVERO badge', () => {
    const w = open(Manpower, mpProps({ sectionStatuses: { manpower: { is_saved: true, needs_recalculation: true } } }))
    expect(w.find('.badge.b-amber').text()).toBe('Needs Recalculation')
  })

  it('switches departments with ZAVERO sub-tabs that count their positions', async () => {
    const w = open(Manpower, mpProps())
    const tabs = () => w.findAll('.subtabs button')
    expect(tabs().map((b) => b.text().replace(/\s+/g, ' '))).toEqual(['Operations 1', 'Finance 1', 'All Departments 2'])
    expect(tabs()[0].classes()).toContain('on')
    await tabs()[2].trigger('click')
    expect(tabs()[2].classes()).toContain('on')
    expect(tabs()[0].classes()).not.toContain('on')
    expect(w.findAll('[data-test="existing-count"]')).toHaveLength(2)
  })

  it('copies a headcount to the following months with its ⋯ button', async () => {
    const w = open(Manpower, mpProps())
    await w.find('[data-test="y1-0"]').setValue(5)
    await w.find('[data-test="y1-0"]').element.closest('td').querySelector('button.cin-dots').click()
    expect(w.vm.rows[0].y1_count).toEqual(Array(12).fill(5))
  })

  it('shows what the server said about a save in the ZAVERO toast', async () => {
    const w = open(Manpower, mpProps())
    fakeServer({ success: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Saved successfully', type: 'success' })
    fakeServer({ success: false, message: 'Headcount refused' })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Headcount refused', type: 'error' })
  })

  it('drops the answer to a save that comes after the user left the page', async () => {
    const reply = slowServer()
    const w = open(Manpower, mpProps())
    // positive control: the same answer while the user is still here is shown
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Saved successfully', type: 'success' })
    toast.clearToast()
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    w.unmount()
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toBe('')
  })

  it('lays the results out in ZAVERO tables: a total row and a department breakdown', async () => {
    const w = open(Manpower, mpProps())
    expect(w.findAll('tr.tot').map((tr) => tr.find('td').text())).toContain('Total Gross Cost Net + Tax + Social Insurance')
    expect(findButton(w, /^Total$/).classes()).not.toContain('btn-line')
    expect(findButton(w, /^By Department$/).classes()).toContain('btn-line')
    await findButton(w, /^By Department$/).trigger('click')
    expect(findButton(w, /^By Department$/).classes()).not.toContain('btn-line')
    expect(findButton(w, /^Total$/).classes()).toContain('btn-line')
    expect(w.findAll('tr.sub').map((tr) => tr.text())).toEqual(['Operations'])
  })

  it('opens the write-up in the ZAVERO drawer and saves it', async () => {
    const server = fakeServer({ success: true })
    const w = open(Manpower, mpProps())
    await findButton(w, /Write-up/).trigger('click')
    const d = dialog()
    expect(d.textContent).toContain('Department Manpower Plan')
    expect([...d.querySelectorAll('tbody tr.tot td')].map((td) => td.textContent.trim())).toEqual(['Total', '2', w.vm.fmt(w.vm.totalMonthlyCostY1)])
    d.querySelector('textarea').value = 'Two managers'
    d.querySelector('textarea').dispatchEvent(new Event('input'))
    bodyButton('Save Write-up').click()
    await flushPromises()
    expect(server.mock.calls[0][0]).toBe(`${BASE}/writeup`)
    expect(JSON.parse(server.mock.calls[0][1].body)).toEqual({ step: 'manpower', text: 'Two managers', lang: 'en' })
    expect(toast.message.value).toEqual({ message: 'Write-up saved', type: 'success' })
    w.unmount()
  })

  it('locks Save, Calculate and Save & Next while one of them runs', async () => {
    globalThis.fetch = vi.fn(() => new Promise(() => {}))
    const w = open(Manpower, mpProps())
    await findButton(w, /Calculate/).trigger('click')
    expect(findButton(w, /Saving/).attributes('disabled')).toBeDefined()
    expect(findButton(w, /Calculate/).attributes('disabled')).toBeDefined()
    expect(findButton(w, /Save\s*&\s*Next/).attributes('disabled')).toBeDefined()
  })
})

// ── Expenses ──────────────────────────────────────────────────────────────────
const expCats = [{ id: 1, name: 'Admin', items: [{ id: 11, name: 'Rent' }, { id: 12, name: 'Medical', is_employee_expense: true }] }]
const expRows = () => [
  { tab_type: 'percentage', expense_category_id: 1, expense_item_id: 11, rate: 2, pct_basis: 'pct_revenue', applied_streams: ['leasing'], start_date: '2026-01' },
  { tab_type: 'fixed_recurring', expense_category_id: 1, expense_item_id: 11, amount: 1000, frequency: 'monthly' },
  { tab_type: 'one_time', amount: 12000, amortization_months: 12 },
  { tab_type: 'per_employee', expense_item_id: 12, amount: 300, applied_departments: [1] },
]
const expProps = (extra = {}) => ({ study, expensesData: expRows(), expenseCategories: expCats,
  departments: [{ id: 1, department_name: 'Operations', titles: [{ id: 10, title_name: 'Manager' }] }],
  revenueStreams: ['leasing', 'sukuk'], streamProducts: { leasing: [{ id: 1, name: 'Cars' }] }, ...extra })

describe('Expenses page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast() })

  it('sits in the study bar as the Expenses page', () => {
    const w = open(Expenses, expProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('expenses')
  })

  it('uses only white zv controls and paints nothing in every tab, the lists, the policy box and the write-up', async () => {
    const w = open(Expenses, expProps())
    for (const tab of w.findAll('.subtabs button')) {
      await tab.trigger('click')
      expect(notZv(w).filter((f) => !f.includes('type="checkbox"'))).toEqual([])
      expect(painted(w.element)).toEqual([])
    }
    await w.findAll('.subtabs button')[0].trigger('click')
    await w.find('.stream-dropdown .ms-box').trigger('click')
    expect(painted(w.element)).toEqual([])
    await w.find('[data-test="policy-button"]').trigger('click')
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    bodyButton('Cancel').click()
    await flushPromises()
    await findButton(w, /Write-up/).trigger('click')
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    w.unmount()
  })

  it('switches the expense types with ZAVERO sub-tabs that count their rows', async () => {
    const w = open(Expenses, expProps())
    const tabs = () => w.findAll('.subtabs button')
    expect(tabs().map((b) => b.text().replace(/\s+/g, ' '))).toEqual(['📊 % / Cost Per Contract 1', '🔁 Fixed Recurring 1', '⚡ One-Time 1', '👤 Per Employee 1'])
    expect(tabs()[0].classes()).toContain('on')
    await tabs()[1].trigger('click')
    expect(tabs()[1].classes()).toContain('on')
    expect(tabs()[0].classes()).not.toContain('on')
  })

  it('picks the streams in a ZAVERO list: a chip per stream, removed with its ×, closed by a click outside', async () => {
    const w = open(Expenses, expProps())
    await w.find('.stream-dropdown .ms-box').trigger('click')
    const sukuk = w.findAll('.ms-panel label').find((l) => l.text().includes('Sukuk'))
    await sukuk.find('input').setValue(true)
    expect(w.findAll('.stream-dropdown .chip').map((c) => c.text())).toEqual(['Leasing ×', 'Sukuk ×'])
    await w.findAll('.stream-dropdown .chip')[0].find('button').trigger('click')
    expect(w.vm.allRows[0].applied_streams).toEqual(['sukuk'])
    document.body.click()
    await flushPromises()
    expect(w.find('.ms-panel').exists()).toBe(false)
    w.unmount()
  })

  it('names a chosen product by its name and its stream, and still saves its stream::name key', async () => {
    const w = open(Expenses, expProps())
    const products = () => w.find('[data-id$="-product"]')
    await products().find('.ms-box').trigger('click')
    await products().find('.ms-panel input').setValue(true)
    expect(w.vm.allRows[0].applied_products).toEqual(['leasing::Cars'])
    const chip = products().find('.chip')
    expect(chip.text().replace(/\s+/g, '')).toBe('CarsLeasing×')
    expect(chip.find('.chip-stream').text()).toBe('Leasing')
    expect(chip.find('button').attributes('aria-label')).toBe('Remove Cars (Leasing)')
    await chip.find('button').trigger('click')
    expect(w.vm.allRows[0].applied_products).toEqual([])
    // a product saved by its bare name shows that name
    w.vm.allRows[0].applied_products = ['Trucks']
    await nextTick()
    expect(products().find('.chip').text().replace(/\s+/g, '')).toBe('Trucks×')
    expect(products().find('.chip-stream').exists()).toBe(false)
    w.unmount()
  })

  it('opens the payment policy in the ZAVERO dialog, with the presets as a segmented toggle', async () => {
    const w = open(Expenses, expProps())
    await w.find('[data-test="policy-button"]').trigger('click')
    const d = dialog()
    expect(d.getAttribute('aria-label')).toBe('Payment Policy & Taxes')
    const presets = [...d.querySelectorAll('.seg button')]
    expect(presets.map((b) => b.textContent.trim())).toEqual(['Cash', 'Quarterly', 'Semi-Annual', 'Annual', 'Custom'])
    expect(presets.filter((b) => !b.classList.contains('btn-line')).map((b) => b.textContent.trim())).toEqual(['Cash'])
    bodyButton('Custom').click()
    await flushPromises()
    expect(dialog().querySelector('.badge.b-green').textContent).toContain('Tranches sum to 100%')
    const first = dialog().querySelector('input[data-test="tranche-pct-0"]')
    first.value = '50'
    first.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(dialog().querySelector('.badge.b-amber').textContent).toContain('Tranches sum to 50%')
    expect(bodyButton('Apply Policy').disabled).toBe(true)
    bodyButton('Cancel').click()
    await flushPromises()
    expect(dialog()).toBeNull()
    expect(w.vm.allRows[0].payment_policy.preset).toBe('cash')
    w.unmount()
  })

  it('shows what the server said about a save in the ZAVERO toast, and drops a late answer', async () => {
    const w = open(Expenses, expProps())
    fakeServer({ success: true })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Expenses saved successfully.', type: 'success' })
    toast.clearToast()
    const reply = slowServer()
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    w.unmount()
    reply({ success: false })
    await flushPromises()
    expect(toast.message.value).toBe('')
  })

  it('keeps Save and Save & Next locked until the next page has loaded', async () => {
    fakeServer({ success: true, redirect: `${BASE}/fixed-assets/general` })
    const w = open(Expenses, expProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    await flushPromises()
    const toolbar = () => w.findAll('.toolbar button')   // Save shows "Saving…" while Save & Next runs
    expect(inertia.router.visit.mock.calls[0][0]).toBe(`${BASE}/fixed-assets/general`)
    expect(toolbar().map((b) => b.attributes('disabled'))).toEqual(['', ''])
    inertia.router.visit.mock.calls[0][1].onFinish()
    await nextTick()
    expect(toolbar().map((b) => b.attributes('disabled'))).toEqual([undefined, undefined])
  })

  it('opens the save buttons again at once when the server refuses Save & Next', async () => {
    fakeServer({ success: false })
    const w = open(Expenses, expProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    await flushPromises()
    expect(inertia.router.visit).not.toHaveBeenCalled()
    expect(w.findAll('.toolbar button').map((b) => b.attributes('disabled'))).toEqual([undefined, undefined])
    expect(toast.message.value).toEqual({ message: 'Save failed. Please try again.', type: 'error' })
  })

  it('opens the write-up in the ZAVERO drawer with the summary total row', async () => {
    const w = open(Expenses, expProps())
    await findButton(w, /Write-up/).trigger('click')
    const d = dialog()
    expect(d.textContent).toContain('Expenses Plan Commentary')
    expect([...d.querySelectorAll('tr.tot td')].map((td) => td.textContent.trim())).toEqual(['TOTAL', '4', '24,000'])
    expect(d.querySelector('textarea').classList.contains('pin')).toBe(true)
    w.unmount()
  })

  it('tells the user in a ZAVERO note when no employee expense is set up', async () => {
    const w = open(Expenses, expProps({ expenseCategories: [{ id: 1, name: 'Admin', items: [{ id: 11, name: 'Rent' }] }] }))
    await w.findAll('.subtabs button')[3].trigger('click')
    expect(w.find('.note').text()).toContain('No Employee Expense Items Configured')
  })
})

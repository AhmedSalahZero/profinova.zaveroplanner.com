// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the fixed assets pages in the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroFixedAssets.test.js
//
//  The three fixed assets steps move to the ZAVERO shell the way the study steps did: white .inp/.sel/.pin fields,
//  ZAVERO cards, badges and buttons, the dialogs in ZvModal, the write-up in ZvDrawer, the messages in the layout
//  toast, and no inline colours.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton, fakeServer, BASE } from '../helpers/pages.js'
import { useZvToast } from '@/Utils/zvToast.js'
import FixedAssetsGeneral from '@/Pages/FinancialStudies/FixedAssetsGeneral.vue'
import FixedAssetsPerEmployee from '@/Pages/FinancialStudies/FixedAssetsPerEmployee.vue'
import FixedAssetsNewBranches from '@/Pages/FinancialStudies/FixedAssetsNewBranches.vue'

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
// the inline colours of an element and everything in it
const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const bodyButton = (text) => [...document.body.querySelectorAll('button')].find((b) => b.textContent.replace(/\s+/g, ' ').trim() === text)
// a button of the open dialog (the page has its own "Save")
const dialogButton = (text) => [...dialog().querySelectorAll('button')].find((b) => b.textContent.replace(/\s+/g, ' ').trim() === text)
const toolbar = (w) => w.findAll('.toolbar button')
const toast = useZvToast()
const answer = (json, ok = true) => ({ ok, status: ok ? 200 : 422, json: () => Promise.resolve(json) })
// a server whose answer comes only when the test says so
function slowServer() {
  const pending = []
  globalThis.fetch = vi.fn(() => new Promise((resolve) => pending.push(resolve)))
  return (json) => pending.shift()(answer(json))
}
async function typeIn(input, value) {
  input.value = String(value)
  input.dispatchEvent(new Event('input'))
  await flushPromises()
}

// ── Fixed Assets (General) ────────────────────────────────────────────────────
const faAsset = (extra = {}) => ({ asset_name: 'Servers', count: 2, unit_amount: 50000, unit_amount_increase_pct: 0, total: 100000,
  depreciation_duration: 5, start_date: '2026-01', end_date: '', admin_dep_pct: 40, cos_dep_pct: 60, product_allocation: [],
  alloc_mode: 'revenue', replacement_cost_pct: 0, replacement_interval: '5y', payment_term: 'installment', installment_config: null,
  custom_payment: null, equity_pct: 70, debt_pct: 30, interest_pct: 12, grace_months: 0, tenor_months: 24, ...extra })
const faProps = (extra = {}) => ({ study, products: ['Leasing', 'Microfinance'], fixedAssetsData: [faAsset()],
  generalAssetSettings: [{ id: 1, asset_name: 'Servers' }, { id: 2, asset_name: 'Furniture' }], ...extra })

describe('Fixed Assets (General) page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast() })

  it('sits in the study bar as the general fixed assets page', () => {
    const w = open(FixedAssetsGeneral, faProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('fixed_assets_general')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in the page, the dialogs and the write-up', async () => {
    const w = open(FixedAssetsGeneral, faProps())
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    for (const [button, close] of [[/Allocate/, 'Cancel'], [/Edit payment/, 'Cancel'], [/Write-up/, 'Close']]) {
      await w.findAll('button').find((b) => button.test(b.text() + (b.attributes('aria-label') ?? ''))).trigger('click')
      expect(notZvIn(dialog())).toEqual([])
      expect(painted(dialog())).toEqual([])
      bodyButton(close).click()
      await flushPromises()
    }
    w.unmount()
  })

  it('shows the section status as a ZAVERO badge', () => {
    const w = open(FixedAssetsGeneral, faProps({ sectionStatuses: { fixed_assets_general: { is_saved: true, needs_recalculation: true } } }))
    expect(w.find('.badge.b-amber').text()).toBe('● Stale')
  })

  it('splits the cost of service depreciation in a ZAVERO dialog, by revenue or by hand', async () => {
    const w = open(FixedAssetsGeneral, faProps())
    await findButton(w, /Allocate/).trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Allocate CoS Depreciation')
    const modes = [...dialog().querySelectorAll('.seg button')]
    expect(modes.map((b) => [b.textContent.trim(), b.classList.contains('btn-line')])).toEqual([['By Revenue %', false], ['Manual', true]])
    const inputs = () => [...dialog().querySelectorAll('input[data-test="alloc-pct"]')]
    expect(inputs().map((i) => [i.value, i.readOnly])).toEqual([['50', true], ['50', true]])
    expect(dialog().querySelector('.badge.b-green').textContent.trim()).toBe('100.00%')
    bodyButton('Manual').click()
    await flushPromises()
    expect([...dialog().querySelectorAll('.seg button')].map((b) => b.classList.contains('btn-line'))).toEqual([true, false])
    expect(inputs()[0].readOnly).toBe(false)
    await typeIn(inputs()[0], 70)
    expect(dialog().querySelector('.badge.b-red').textContent.trim()).toBe('120.00%')
    expect(bodyButton('Save Allocation').disabled).toBe(true)
    await typeIn(inputs()[0], 50)
    bodyButton('Save Allocation').click()
    await flushPromises()
    expect(w.vm.assets[0].product_allocation).toEqual([{ product_name: 'Leasing', pct: 50 }, { product_name: 'Microfinance', pct: 50 }])
    expect(w.vm.assets[0].alloc_mode).toBe('manual')
    expect(findButton(w, /Manual ✓/).classes()).toContain('is-set')
    w.unmount()
  })

  it('sets the installment terms in a ZAVERO dialog that shows what is left to pay', async () => {
    const w = open(FixedAssetsGeneral, faProps())
    const edit = () => w.find('button[aria-label="Edit payment terms"]')
    expect(edit().classes()).not.toContain('is-set')
    await edit().trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Installment Payment')
    await typeIn(dialog().querySelector('[data-test="reservation-pct"]'), 20)
    await typeIn(dialog().querySelector('[data-test="contractual-pct"]'), 30)
    expect(dialog().querySelector('.badge.b-green').textContent.trim()).toBe('50.0%')
    await typeIn(dialog().querySelector('[data-test="reservation-pct"]'), 80)
    expect(dialog().querySelector('.badge.b-red').textContent.trim()).toBe('-10.0%')
    await typeIn(dialog().querySelector('[data-test="reservation-pct"]'), 20)
    dialogButton('Save').click()
    await flushPromises()
    expect(w.vm.assets[0].installment_config).toMatchObject({ reservation_pct: 20, contractual_pct: 30, count: 1 })
    expect(edit().classes()).toContain('is-set')
    w.unmount()
  })

  it('removes an asset with its ✕ button', async () => {
    const w = open(FixedAssetsGeneral, faProps({ fixedAssetsData: [faAsset(), faAsset({ asset_name: 'Furniture' })] }))
    await w.findAll('button.xbtn')[0].trigger('click')
    expect(w.vm.assets.map((a) => a.asset_name)).toEqual(['Furniture'])
  })

  it('shows what the server said in the ZAVERO toast, and drops an answer that comes after the user left', async () => {
    const w = open(FixedAssetsGeneral, faProps())
    fakeServer({ success: false, message: 'Asset refused' })
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Asset refused', type: 'error' })
    toast.clearToast()
    const reply = slowServer()
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Saved successfully.', type: 'success' })
    toast.clearToast()
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    w.unmount()
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toBe('')
  })

  it('keeps Save, Calculate and Save & Next locked until the next page has loaded', async () => {
    fakeServer({ success: true })
    const w = open(FixedAssetsGeneral, faProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    await flushPromises()
    expect(inertia.router.visit.mock.calls[0][0]).toBe(`${BASE}/fixed-assets/per-employee`)
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual(['', '', ''])
    inertia.router.visit.mock.calls[0][1].onFinish()
    await nextTick()
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual([undefined, undefined, undefined])
  })

  it('opens the buttons again at once when the server refuses Save & Next', async () => {
    fakeServer({ success: false, message: 'Refused' })
    const w = open(FixedAssetsGeneral, faProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    await flushPromises()
    expect(inertia.router.visit).not.toHaveBeenCalled()
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual([undefined, undefined, undefined])
  })

  it('opens the write-up in the ZAVERO drawer and saves it', async () => {
    const server = fakeServer({ success: true })
    const w = open(FixedAssetsGeneral, faProps())
    await findButton(w, /Write-up/).trigger('click')
    expect([...dialog().querySelectorAll('tr.tot td')].map((td) => td.textContent.trim())).toEqual(['TOTAL', '100,000', ''])
    expect(dialog().querySelector('textarea').classList.contains('pin')).toBe(true)
    bodyButton('Save Write-up').click()
    await flushPromises()
    expect(server.mock.calls[0][0]).toBe(`${BASE}/writeup`)
    expect(JSON.parse(server.mock.calls[0][1].body).step).toBe('fixed_assets_general')
    expect(dialog()).toBeNull()
    expect(toast.message.value).toEqual({ message: 'Write-up saved.', type: 'success' })
    w.unmount()
  })

  it('tells the user in a ZAVERO note when no general asset is set up', () => {
    const w = open(FixedAssetsGeneral, faProps({ generalAssetSettings: [] }))
    expect(w.find('.note').text()).toContain('No General Fixed Assets Configured')
  })
})

// ── Fixed Assets (Per Employee) ───────────────────────────────────────────────
const peAsset = (extra = {}) => ({ asset_name: 'Laptop', unit_amount: 30000, unit_amount_increase_pct: 0, depreciation_duration: 3,
  admin_dep_pct: 0, cos_dep_pct: 100, product_allocation: [], alloc_mode: 'revenue', applied_departments: [], applied_titles: [],
  replacement_cost_pct: 0, replacement_interval: '5y', ...extra })
const peProps = (extra = {}) => ({ study, products: ['Leasing'], savedAssets: [peAsset()],
  employeeAssetSettings: [{ id: 1, asset_name: 'Laptop' }],
  departments: [{ id: 1, name: 'Operations' }, { id: 2, name: 'Finance' }],
  allTitles: [{ id: 10, title_name: 'Manager', manpower_department_id: 1 }, { id: 20, title_name: 'Accountant', manpower_department_id: 2 }], ...extra })
const panel = () => document.body.querySelector('.ms-panel')

describe('Fixed Assets per employee page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast() })

  it('sits in the study bar as the per-employee fixed assets page', () => {
    const w = open(FixedAssetsPerEmployee, peProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('fixed_assets_per_employee')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in the page, the lists, the dialog and the write-up', async () => {
    const w = open(FixedAssetsPerEmployee, peProps())
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    await w.findAll('.ms-box')[0].trigger('click')
    expect(painted(panel())).toEqual([])
    document.body.click()
    await flushPromises()
    for (const [button, close] of [[/Allocate/, 'Cancel'], [/Write-up/, 'Close']]) {
      await findButton(w, button).trigger('click')
      expect(notZvIn(dialog())).toEqual([])
      expect(painted(dialog())).toEqual([])
      bodyButton(close).click()
      await flushPromises()
    }
    w.unmount()
  })

  it('shows the section status as a ZAVERO badge', () => {
    const w = open(FixedAssetsPerEmployee, peProps({ sectionStatuses: { fixed_assets_per_employee: { is_calculated: true } } }))
    expect(w.find('.badge.b-green').text()).toBe('● Calculated')
  })

  it('picks the departments in a ZAVERO list: a chip each, removed with its ×, closed by a click outside', async () => {
    const w = open(FixedAssetsPerEmployee, peProps())
    await w.findAll('.ms-box')[0].trigger('click')
    const option = () => [...panel().querySelectorAll('button.ms-opt')].find((b) => b.textContent.includes('Operations'))
    expect(option().classList.contains('on')).toBe(false)
    option().click()
    await flushPromises()
    expect(option().classList.contains('on')).toBe(true)
    expect(w.findAll('.ms-box')[0].findAll('.chip').map((c) => c.text())).toEqual(['Operations ×'])
    document.body.click()
    await flushPromises()
    expect(panel()).toBeNull()
    await w.findAll('.ms-box')[0].find('.chip button').trigger('click')
    expect(w.vm.assets[0].applied_departments).toEqual([])
    w.unmount()
  })

  it('stops listening for clicks outside its lists when the user leaves the page', () => {
    const add = vi.spyOn(window, 'addEventListener')
    const remove = vi.spyOn(window, 'removeEventListener')
    try {
      const w = open(FixedAssetsPerEmployee, peProps())
      const clicks = add.mock.calls.filter(([type]) => type === 'click').map(([, fn]) => fn)
      expect(clicks).toHaveLength(1)
      expect(remove.mock.calls.filter(([type]) => type === 'click')).toEqual([])
      w.unmount()
      expect(remove.mock.calls.filter(([type, fn]) => type === 'click' && fn === clicks[0])).toHaveLength(1)
    } finally {
      add.mockRestore()
      remove.mockRestore()
    }
  })

  it('opens the allocation in the ZAVERO dialog', async () => {
    const w = open(FixedAssetsPerEmployee, peProps())
    await findButton(w, /Allocate/).trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Allocate CoS Depreciation')
    expect([...dialog().querySelectorAll('.seg button')].map((b) => b.classList.contains('btn-line'))).toEqual([false, true])
    expect(dialog().querySelector('.badge.b-green').textContent.trim()).toBe('100.00%')
    w.unmount()
  })

  it('shows what the server said in the ZAVERO toast, and drops an answer that comes after the user left', async () => {
    const reply = slowServer()
    const w = open(FixedAssetsPerEmployee, peProps())
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Saved successfully.', type: 'success' })
    toast.clearToast()
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    w.unmount()
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toBe('')
  })

  it('keeps Save, Calculate and Save & Next locked until the next page has loaded', async () => {
    fakeServer({ success: true })
    const w = open(FixedAssetsPerEmployee, peProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    await flushPromises()
    expect(inertia.router.visit.mock.calls[0][0]).toBe(`${BASE}/fixed-assets/new-branches`)
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual(['', '', ''])
    inertia.router.visit.mock.calls[0][1].onFinish()
    await nextTick()
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual([undefined, undefined, undefined])
  })

  it('tells the user in ZAVERO notes how the assets are bought, and when none is set up', () => {
    const w = open(FixedAssetsPerEmployee, peProps({ employeeAssetSettings: [] }))
    expect(w.find('.note:not(.info)').text()).toContain('No Employee Fixed Assets Configured')
    expect(w.find('.note.info').text()).toContain('Employee assets are purchased when a new hire joins')
  })

  it('opens the write-up in the ZAVERO drawer', async () => {
    const w = open(FixedAssetsPerEmployee, peProps())
    await findButton(w, /Write-up/).trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Per-Employee Assets Write-up')
    expect([...dialog().querySelectorAll('tbody td')].map((td) => td.textContent.trim())).toEqual(['Laptop', '30,000', '3'])
    w.unmount()
  })
})

// ── Fixed Assets (New Branches) ───────────────────────────────────────────────
const nbAsset = (extra = {}) => ({ asset_name: 'Safe', count: 2, unit_amount: 40000, unit_amount_increase_pct: 0, total: 80000,
  depreciation_duration: 5, admin_dep_pct: 0, cos_dep_pct: 100, product_allocation: [], alloc_mode: 'revenue',
  replacement_cost_pct: 0, replacement_interval: '5y', payment_term: 'customize', installment_config: null, custom_payment: null, ...extra })
const nbProps = (extra = {}) => ({ study, products: ['Microfinance'], savedAssets: [nbAsset()], newBranchMonths: ['2026-03', '2026-09'],
  branchAssetSettings: [{ id: 1, asset_name: 'Safe' }], ...extra })

describe('Fixed Assets new branches page in the ZAVERO design', () => {
  beforeEach(() => { resetInertia(); toast.clearToast() })

  it('sits in the study bar as the new branches fixed assets page', () => {
    const w = open(FixedAssetsNewBranches, nbProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('fixed_assets_new_branches')
  })

  it('uses only white zv controls and paints nothing with an inline colour, in the page, the dialogs and the write-up', async () => {
    const w = open(FixedAssetsNewBranches, nbProps())
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    for (const [button, close] of [[/Allocate/, 'Cancel'], [/Edit payment/, 'Cancel'], [/Write-up/, 'Close']]) {
      await w.findAll('button').find((b) => button.test(b.text() + (b.attributes('aria-label') ?? ''))).trigger('click')
      expect(notZvIn(dialog())).toEqual([])
      expect(painted(dialog())).toEqual([])
      bodyButton(close).click()
      await flushPromises()
    }
    w.unmount()
  })

  it('shows a ZAVERO empty card with a link to the branch plan when no new branch is planned, and locks Save and Calculate', () => {
    const w = open(FixedAssetsNewBranches, nbProps({ newBranchMonths: [] }))
    expect(w.find('.empty').text()).toContain('No New Branches Planned')
    expect(w.find('.empty a.btn').attributes('href')).toBe(`${BASE}/sales/microfinance/new-branches`)
    expect(w.find('.asset-card').exists()).toBe(false)
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual(['', '', undefined])
  })

  it('names the branch opening months in a ZAVERO note', () => {
    const w = open(FixedAssetsNewBranches, nbProps())
    expect(w.find('.note.info').text()).toContain('New branch opening months detected: 2026-03, 2026-09')
  })

  it('sets custom payment tranches in a ZAVERO dialog that shows their total', async () => {
    const w = open(FixedAssetsNewBranches, nbProps())
    await w.find('button[aria-label="Edit payment terms"]').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Custom Payment')
    expect(dialog().querySelector('.badge.b-red').textContent.trim()).toBe('0%')
    await typeIn(dialog().querySelector('[data-test="tranche-rate-0"]'), 100)
    expect(dialog().querySelector('.badge.b-green').textContent.trim()).toBe('100%')
    dialogButton('Save').click()
    await flushPromises()
    expect(w.vm.assets[0].custom_payment.tranches[0]).toEqual({ rate: 100, days: 0, basis: 'execution' })
    expect(w.find('button[aria-label="Edit payment terms"]').classes()).toContain('is-set')
    w.unmount()
  })

  it('shows what the server said in the ZAVERO toast, and drops an answer that comes after the user left', async () => {
    const reply = slowServer()
    const w = open(FixedAssetsNewBranches, nbProps())
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    reply({ success: false, message: 'Branch refused' })
    await flushPromises()
    expect(toast.message.value).toEqual({ message: 'Branch refused', type: 'error' })
    toast.clearToast()
    await findButton(w, /^\s*Save\s*$/).trigger('click')
    w.unmount()
    reply({ success: true })
    await flushPromises()
    expect(toast.message.value).toBe('')
  })

  it('keeps Save, Calculate and Save & Next locked until the next page has loaded', async () => {
    fakeServer({ success: true })
    const w = open(FixedAssetsNewBranches, nbProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    await flushPromises()
    expect(inertia.router.visit.mock.calls[0][0]).toBe(`${BASE}/opening-balance`)
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual(['', '', ''])
    inertia.router.visit.mock.calls[0][1].onFinish()
    await nextTick()
    expect(toolbar(w).map((b) => b.attributes('disabled'))).toEqual([undefined, undefined, undefined])
  })

  it('opens the write-up in the ZAVERO drawer with the opening months and the CAPEX per branch', async () => {
    const w = open(FixedAssetsNewBranches, nbProps())
    await findButton(w, /Write-up/).trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('New Branch Assets Write-up')
    expect([...dialog().querySelectorAll('.month-badges .badge')].map((b) => b.textContent.trim())).toEqual(['2026-03', '2026-09'])
    expect([...dialog().querySelectorAll('tr.tot td')].map((td) => td.textContent.trim())).toEqual(['CAPEX / Branch', '80,000'])
    w.unmount()
  })

  it('tells the user in a ZAVERO note when no branch asset is set up', () => {
    const w = open(FixedAssetsNewBranches, nbProps({ branchAssetSettings: [] }))
    expect(w.find('.note:not(.info)').text()).toContain('No Branch Fixed Assets Configured')
  })
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: Company Settings
//  Location: tests/js/workspace/CompanySettings.test.js
//
//  Every list on the page (products, departments, titles, expenses, fixed
//  assets, branches) must send the right request to the right address, and
//  the Credit Rating tab (KPI thresholds and scorecard weights) must save
//  what was typed.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { inertia } from '../helpers/inertia.js'
import { openPage, text, tick } from '../helpers/behaviour.js'

const R = (name, ...p) => `/__route__/${name}/${p.join('/')}`
const open = (props = {}) => openPage('CompanySettings/Index.vue', { props: {
  company: { id: 4, name: 'Acme' }, leasingProducts: [], consumerProducts: [], microfinanceProducts: [], departments: [], branchTitles: [],
  expenseCategories: [], fixedAssets: [], branches: [], costCenters: [], defaultLeasingProducts: [], customerCreditWeights: {}, customerCreditKpis: [], ...props } })
const last = (m) => inertia.router[m].mock.calls.at(-1)
beforeEach(() => { vi.useRealTimers(); Object.values(inertia.router).forEach((f) => f.mockReset?.()) })

describe('Company Settings', () => {
  it('opens without errors and has all eight tabs', async () => {
    const w = await open(); expect(w.problems).toEqual([]); expect(w.vm.tabs).toHaveLength(8); expect(w.vm.activeTab).toBe('leasing')
  })
  it('loading the defaults posts to the seed address and keeps the scroll position', async () => {
    const w = await open(); w.vm.seedDefaults()
    expect(last('post')[0]).toBe(R('company.settings.seed-defaults', 4)); expect(last('post')[2]).toEqual({ preserveScroll: true })
  })
  it('labels', async () => {
    const w = await open()
    expect(w.vm.ccLabel('opex')).toBe('OPEX'); expect(w.vm.ccLabel('weird')).toBe('weird')
    expect(w.vm.assetTypeLabel('branch')).toBe('Branch Asset')
  })

  // The three product lists behave the same way
  describe.each([
    ['leasing', 'Leasing', 'addingLeasing', 'leasingNewName', 'editingLeasing', 'leasingEditName'],
    ['consumer', 'Consumer', 'addingConsumer', 'consumerNewName', 'editingConsumer', 'consumerEditName'],
    ['microfinance', 'Microfinance', 'addingMicro', 'microNewName', 'editingMicro', 'microEditName'],
  ])('%s products', (key, Name, adding, newName, editing, editName) => {
    it('adds a product and clears the box', async () => {
      const w = await open(); w.vm[adding] = true; w.vm[newName] = 'Trucks'
      w.vm[`submit${Name}Product`]()
      expect(last('post')[0]).toBe(R(`company.settings.${key}.store`, 4)); expect(last('post')[1]).toEqual({ name: 'Trucks' })
      expect(w.vm[newName]).toBe(''); expect(w.vm[adding]).toBe(false)
    })
    it('ignores a blank name', async () => {
      const w = await open(); w.vm[newName] = '   '; w.vm[`submit${Name}Product`]()
      expect(inertia.router.post).not.toHaveBeenCalled()
    })
    it('renames a product at its own address', async () => {
      const w = await open(); w.vm[editing] = 8; w.vm[editName] = 'Vans'
      w.vm[`save${Name}Product`]({ id: 8 })
      expect(last('put')[0]).toBe(R(`company.settings.${key}.update`, 4, 8)); expect(last('put')[1]).toEqual({ name: 'Vans' }); expect(w.vm[editing]).toBeNull()
    })
    it('removes a product', async () => {
      const w = await open(); w.vm[`remove${Name}Product`]({ id: 8 })
      expect(last('delete')[0]).toBe(R(`company.settings.${key}.destroy`, 4, 8))
    })
  })

  describe('departments and titles', () => {
    it('adds a department with its cost centre, then clears', async () => {
      const w = await open(); w.vm.newDept.department_name = 'Risk'; w.vm.newDept.cost_center = 'opex'; w.vm.submitDept()
      expect(last('post')[0]).toBe(R('company.settings.departments.store', 4)); expect(last('post')[1]).toEqual({ department_name: 'Risk', cost_center: 'opex' })
      expect(w.vm.newDept.department_name).toBe('')
    })
    it('editing a department starts from its own values', async () => {
      const w = await open(); w.vm.startEditDept({ id: 3, department_name: 'IT', cost_center: 'admin_general' })
      expect(w.vm.editingDept).toBe(3); expect(w.vm.deptEdit).toEqual({ department_name: 'IT', cost_center: 'admin_general' })
      w.vm.deptEdit.department_name = 'IT Ops'; w.vm.saveDept({ id: 3 })
      expect(last('put')[0]).toBe(R('company.settings.departments.update', 4, 3)); expect(last('put')[1].department_name).toBe('IT Ops')
    })
    it('removes a department', async () => { const w = await open(); w.vm.removeDept({ id: 3 }); expect(last('delete')[0]).toBe(R('company.settings.departments.destroy', 4, 3)) })
    it('a title is added under its department, not as a branch title', async () => {
      const w = await open(); w.vm.startAddTitle(3); w.vm.newTitle.title_name = 'Analyst'; w.vm.newTitle.cost_center = 'opex'; w.vm.submitTitle(3, false)
      expect(last('post')[0]).toBe(R('company.settings.titles.store', 4))
      expect(last('post')[1]).toEqual({ title_name: 'Analyst', cost_center: 'opex', manpower_department_id: 3, is_branch_title: false })
      expect(w.vm.addingTitleToDept).toBeNull()
    })
    it('starting to add a title clears the last one typed', async () => {
      const w = await open(); w.vm.newTitle.title_name = 'old'; w.vm.startAddTitle(5)
      expect(w.vm.newTitle.title_name).toBe(''); expect(w.vm.addingTitleToDept).toBe(5)
    })
    it('a branch title is always flagged as a branch title', async () => {
      const w = await open(); w.vm.newBranchTitle.title_name = 'Loan Officer'; w.vm.newBranchTitle.cost_center = 'opex'; w.vm.submitBranchTitle()
      expect(last('post')[1]).toMatchObject({ title_name: 'Loan Officer', is_branch_title: true }); expect(w.vm.addingBranchTitle).toBe(false)
    })
    it('a department, title or branch title without a cost centre stays open and says why', async () => {
      const w = await open(); 
      w.vm.addingDept = true; w.vm.newDept.department_name = 'Risk'; w.vm.submitDept()
      expect(w.vm.addingDept).toBe(true); expect(w.vm.formErr.dept).toMatch(/cost center/i)
      w.vm.startAddTitle(3); w.vm.newTitle.title_name = 'Analyst'; w.vm.submitTitle(3, false)
      expect(w.vm.addingTitleToDept).toBe(3); expect(w.vm.formErr.title).toMatch(/cost center/i)
      w.vm.addingBranchTitle = true; w.vm.newBranchTitle.cost_center = 'opex'; w.vm.submitBranchTitle()
      expect(w.vm.addingBranchTitle).toBe(true); expect(w.vm.formErr.branchTitle).toMatch(/name/i)
    })
    it('edits and removes a title', async () => {
      const w = await open(); w.vm.startEditTitle({ id: 6, title_name: 'CFO', cost_center: 'admin_general' }); w.vm.saveTitle({ id: 6 })
      expect(last('put')[0]).toBe(R('company.settings.titles.update', 4, 6)); expect(last('put')[1]).toEqual({ title_name: 'CFO', cost_center: 'admin_general' })
      w.vm.removeTitle({ id: 6 }); expect(last('delete')[0]).toBe(R('company.settings.titles.destroy', 4, 6))
    })
  })

  describe('expenses', () => {
    it('category: add, edit, remove', async () => {
      const w = await open(); w.vm.newCat.category_name = 'Travel'; w.vm.newCat.cost_center = 'opex'; w.vm.submitCat()
      expect(last('post')[0]).toBe(R('company.settings.expense-categories.store', 4)); expect(last('post')[1]).toEqual({ category_name: 'Travel', cost_center: 'opex' })
      w.vm.startEditCat({ id: 2, category_name: 'Rent', cost_center: 'opex' }); w.vm.catEdit.category_name = 'Rents'; w.vm.saveCat({ id: 2 })
      expect(last('put')[0]).toBe(R('company.settings.expense-categories.update', 4, 2)); expect(last('put')[1].category_name).toBe('Rents')
      w.vm.removeCat({ id: 2 }); expect(last('delete')[0]).toBe(R('company.settings.expense-categories.destroy', 4, 2))
    })
    it('an item is added to its category with both flags', async () => {
      const w = await open(); w.vm.startAddItem(2); w.vm.newItem.item_name = 'Taxi'; w.vm.newItem.is_branch_expense = true; w.vm.submitItem(2)
      expect(last('post')[0]).toBe(R('company.settings.expense-items.store', 4, 2))
      expect(last('post')[1]).toEqual({ item_name: 'Taxi', coa_code: '', is_employee_expense: false, is_branch_expense: true })
    })
    it('starting a new item wipes the previous one\'s flags', async () => {
      const w = await open(); w.vm.newItem.is_employee_expense = true; w.vm.startAddItem(1)
      expect(w.vm.newItem.is_employee_expense).toBe(false)
    })
    it('editing an item copes with a missing account code and null flags', async () => {
      const w = await open(); w.vm.startEditItem({ id: 9, item_name: 'Fuel', coa_code: null, is_employee_expense: 1, is_branch_expense: null })
      expect(w.vm.itemEdit).toEqual({ item_name: 'Fuel', coa_code: '', is_employee_expense: true, is_branch_expense: false })
      w.vm.saveItem({ id: 9 }); expect(last('put')[0]).toBe(R('company.settings.expense-items.update', 4, 9))
      w.vm.removeItem({ id: 9 }); expect(last('delete')[0]).toBe(R('company.settings.expense-items.destroy', 4, 9))
    })
  })

  describe('fixed assets and branches', () => {
    it('asset: add, edit, remove', async () => {
      const w = await open(); w.vm.newAsset.asset_name = 'Laptops'; w.vm.newAsset.is_employee_asset = true; w.vm.submitAsset()
      expect(last('post')[0]).toBe(R('company.settings.fixed-assets.store', 4)); expect(last('post')[1]).toEqual({ asset_name: 'Laptops', is_employee_asset: true, is_branch_asset: false })
      w.vm.startEditAsset({ id: 1, asset_name: 'Cars', is_employee_asset: 0, is_branch_asset: 1 }); expect(w.vm.assetEdit.is_branch_asset).toBe(true)
      w.vm.saveAsset({ id: 1 }); expect(last('put')[0]).toBe(R('company.settings.fixed-assets.update', 4, 1))
      w.vm.removeAsset({ id: 1 }); expect(last('delete')[0]).toBe(R('company.settings.fixed-assets.destroy', 4, 1))
    })
    it('asset badges', async () => {
      const w = await open(); expect(w.vm.assetTypeBadge('employee')).toContain('tone-violet'); expect(w.vm.assetTypeBadge('branch')).toContain('tone-amber')
    })
    it('branch: add posts the typed branch', async () => {
      const w = await open(); Object.assign(w.vm.newBranch, { branch_name: 'Tanta', location: 'Gharbia', start_date: '2026-05-01', category: 'B' }); w.vm.submitBranch()
      expect(last('post')[0]).toBe(R('company.settings.branches.store', 4)); expect(last('post')[1]).toEqual({ branch_name: 'Tanta', location: 'Gharbia', start_date: '2026-05-01', category: 'B' })
    })
    it('branch: editing trims the date to a plain day and asks for a new effective date', async () => {
      const w = await open(); w.vm.startEditBranch({ id: 2, branch_name: 'Giza', location: null, start_date: '2026-05-01T00:00:00.000000Z', category: 'A', is_active: true })
      expect(w.vm.branchEdit).toMatchObject({ start_date: '2026-05-01', location: '', effective_from: '' })
      w.vm.saveBranch({ id: 2 }); expect(last('put')[0]).toBe(R('company.settings.branches.update', 4, 2))
    })
    it('branch: no start date stays empty', async () => {
      const w = await open(); w.vm.startEditBranch({ id: 2, branch_name: 'Giza', start_date: null, category: 'A', is_active: false })
      expect(w.vm.branchEdit.start_date).toBe(''); expect(w.vm.branchEdit.is_active).toBe(false)
    })
    it('branch: remove, and history opens and closes', async () => {
      const w = await open(); w.vm.removeBranch({ id: 2 }); expect(last('delete')[0]).toBe(R('company.settings.branches.destroy', 4, 2))
      w.vm.toggleBranchHistory(2); expect(w.vm.showingHistory).toBe(2); w.vm.toggleBranchHistory(2); expect(w.vm.showingHistory).toBeNull()
      w.vm.toggleBranchHistory(2); w.vm.toggleBranchHistory(3); expect(w.vm.showingHistory).toBe(3)
    })
  })

  describe('credit rating - KPI thresholds', () => {
    it('start from the eight standard checks when none are saved', async () => {
      const w = await open(); expect(w.vm.kpiSettings).toHaveLength(8)
      expect(w.vm.kpiSettings.find((k) => k.kpi_key === 'debt_to_equity')).toMatchObject({ threshold_operator: 'lte', threshold_value: 3 })
    })
    it('use the saved ones, as a copy that does not change the page data', async () => {
      const saved = [{ kpi_key: 'x', kpi_label: 'X', threshold_operator: 'gte', threshold_value: 1, unit: 'x', is_active: true }]
      const w = await open({ customerCreditKpis: saved }); expect(w.vm.kpiSettings).toHaveLength(1)
      w.vm.kpiSettings[0].threshold_value = 99; expect(saved[0].threshold_value).toBe(1)
    })
    it('save posts the edited list and shows "saved" for a moment', async () => {
      vi.useFakeTimers(); const w = await open(); w.vm.kpiSettings[0].threshold_value = 2; w.vm.saveKpiSettings()
      const [url, data, opts] = last('post'); expect(url).toBe(R('company.settings.customer-credit.kpis', 4)); expect(data.kpis[0].threshold_value).toBe(2)
      expect(w.vm.savingKpis).toBe(true)
      opts.onSuccess(); expect(w.vm.kpiSaved).toBe(true); vi.advanceTimersByTime(2600); expect(w.vm.kpiSaved).toBe(false)
      opts.onFinish(); expect(w.vm.savingKpis).toBe(false)
    })
    it('a failed save is not announced as saved but the button is released', async () => {
      const w = await open(); w.vm.saveKpiSettings(); last('post')[2].onFinish()
      expect(w.vm.kpiSaved).toBe(false); expect(w.vm.savingKpis).toBe(false)
    })
  })

  describe('credit rating - scorecard weights', () => {
    it('shows ten criteria (5 universal + 5 product) at 10% each by default', async () => {
      const w = await open(); w.vm.onProductChange('leasing')
      expect(w.vm.currentCriteria).toHaveLength(10); expect(Object.values(w.vm.productWeights).every((v) => v === 10)).toBe(true)
      expect(w.vm.weightTotal).toBe(100); expect(w.vm.weightTotalOk).toBe(true)
    })
    it.each(['leasing', 'ijara_mortgage', 'direct_factoring', 'reverse_factoring', 'portfolio_mortgage', 'micro_finance', 'consumer_finance', 'sukuk', 'securitization'])('%s gets ten distinct criteria that total 100', async (p) => {
      const w = await open(); w.vm.onProductChange(p)
      expect(new Set(w.vm.currentCriteria.map((c) => c.key)).size).toBe(10); expect(w.vm.weightTotal).toBeCloseTo(100, 5)
    })
    it('saved weights replace the defaults; missing ones get the default', async () => {
      const w = await open({ customerCreditWeights: { leasing: [{ criterion_key: 'repayment_history', weight: '30.5' }] } })
      w.vm.onProductChange('leasing')
      expect(w.vm.productWeights.repayment_history).toBe(30.5); expect(w.vm.productWeights.legal_status).toBe(10)
      expect(w.vm.weightTotalOk).toBe(false)
    })
    it('total must be within half a point of 100', async () => {
      const w = await open(); w.vm.onProductChange('sukuk'); w.vm.productWeights.repayment_history = 10.4
      expect(w.vm.weightTotalOk).toBe(true); w.vm.productWeights.repayment_history = 11
      expect(w.vm.weightTotalOk).toBe(false)
    })
    it('blank boxes count as zero, not NaN', async () => {
      const w = await open(); w.vm.onProductChange('sukuk'); w.vm.productWeights.repayment_history = ''
      expect(w.vm.weightTotal).toBe(90)
    })
    it('"Distribute evenly" resets every weight', async () => {
      const w = await open(); w.vm.onProductChange('leasing'); w.vm.productWeights.repayment_history = 55; w.vm.distributeWeightsEvenly()
      expect(w.vm.weightTotal).toBe(100)
    })
    it('does nothing until a product is chosen', async () => {
      const w = await open(); w.vm.saveWeights(); w.vm.onProductChange(''); expect(inertia.router.post).not.toHaveBeenCalled(); expect(w.vm.productWeights).toEqual({})
    })
    it('save posts the product with every criterion, its layer and weight', async () => {
      vi.useFakeTimers(); const w = await open(); w.vm.onProductChange('leasing'); w.vm.productWeights.repayment_history = 20; w.vm.productWeights.asset_age = 0
      w.vm.saveWeights()
      const [url, data, opts] = last('post'); expect(url).toBe(R('company.settings.customer-credit.weights', 4))
      expect(data.product_type).toBe('leasing'); expect(data.weights).toHaveLength(10)
      expect(data.weights[0]).toEqual({ key: 'repayment_history', layer: 'universal', weight: 20 })
      expect(data.weights.find((x) => x.key === 'asset_age')).toEqual({ key: 'asset_age', layer: 'product', weight: 0 })
      opts.onSuccess(); expect(w.vm.weightsSaved).toBe(true); vi.advanceTimersByTime(2600); expect(w.vm.weightsSaved).toBe(false)
      opts.onFinish(); expect(w.vm.savingWeights).toBe(false)
    })
  })
})

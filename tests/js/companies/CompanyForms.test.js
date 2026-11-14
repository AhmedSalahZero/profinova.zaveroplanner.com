// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Company create / edit forms
//  Location: tests/js/companies/CompanyForms.test.js
//
//  The super admin chooses which of the 12 modules a company may use (grouped
//  Analysis / Planning / Tools, All / None buttons, Settings is always on),
//  the subscription end date, product types, and what Create and Edit send.
//  (The server side of the same rules is tested in the PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick, reactive } from 'vue'
import { mount } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, button, text } from '../helpers/behaviour.js'
import CompanyForm from '@/Pages/Companies/CompanyForm.vue'

const FEATURES = [
  { value: 'sales_analysis', label: 'Sales Analysis', group: 'Analysis' },
  { value: 'revenues_analysis', label: 'Revenues Analysis', group: 'Analysis' },
  { value: 'financial_studies', label: 'Financial Studies', group: 'Planning' },
  { value: 'projects_tasks', label: 'Projects & Tasks', group: 'Planning' },
  { value: 'loan_calculator', label: 'Loan Calculator', group: 'Tools' },
]
const PRODUCTS = [{ value: 'leasing', label: 'Leasing' }, { value: 'sukuk', label: 'Sukuk' }]
const blankForm = (extra = {}) => reactive({
  name: '', trade_name: '', legal_structure: '', product_types: [], enabled_features: FEATURES.map((f) => f.value),
  fiscal_year_start: null, currency: 'EGP', country: 'Egypt', city: '', phone: '', email: '', website: '',
  established_year: null, parent_id: null, notes: '', is_active: true,
  subscription_start_date: '', subscription_duration_months: null, subscription_end_date: '', ...extra,
})
const mountForm = (form, props = {}) => mount(CompanyForm, {
  props: { form, featureOptions: FEATURES, productTypes: PRODUCTS, parents: [], ...props },
  global: { config: { warnHandler: () => {} } },
})
const box = (w, value) => w.findAll('input[type="checkbox"]').find((c) => c.element.value === value)

beforeEach(() => resetInertia())

describe('the module checkboxes', () => {
  it('group the modules as Analysis, Planning and Tools', () => {
    const w = mountForm(blankForm())
    expect(w.vm.featureGroups.map((g) => g.label)).toEqual(['Analysis', 'Planning', 'Tools'])
    expect(w.vm.featureGroups.map((g) => g.items.length)).toEqual([2, 2, 1])
  })

  it('leave out a group that has no modules', () => {
    const w = mountForm(blankForm(), { featureOptions: FEATURES.filter((f) => f.group !== 'Tools') })
    expect(w.vm.featureGroups.map((g) => g.label)).toEqual(['Analysis', 'Planning'])
  })

  it('show every module ticked for a new company', () => {
    const w = mountForm(blankForm())
    for (const f of FEATURES) expect(box(w, f.value).element.checked).toBe(true)
  })

  it('unticking a module removes it from the list that is saved', async () => {
    const form = blankForm()
    const w = mountForm(form)
    await box(w, 'financial_studies').setValue(false)
    expect(form.enabled_features).not.toContain('financial_studies')
    expect(form.enabled_features).toHaveLength(4)
  })

  it('ticking it again puts it back', async () => {
    const form = blankForm()
    const w = mountForm(form)
    await box(w, 'financial_studies').setValue(false)
    await box(w, 'financial_studies').setValue(true)
    expect(form.enabled_features).toContain('financial_studies')
  })

  it('None unticks every module', async () => {
    const form = blankForm()
    const w = mountForm(form)
    await button(w, 'None').trigger('click')
    expect(form.enabled_features).toEqual([])
    expect(w.findAll('input[type="checkbox"]').filter((c) => FEATURES.some((f) => f.value === c.element.value)).every((c) => !c.element.checked)).toBe(true)
  })

  it('All ticks every module again', async () => {
    const form = blankForm({ enabled_features: [] })
    const w = mountForm(form)
    await button(w, 'All').trigger('click')
    expect(form.enabled_features.sort()).toEqual(FEATURES.map((f) => f.value).sort())
  })

  it('say that Settings is always visible and cannot be switched off', () => {
    const w = mountForm(blankForm())
    expect(text(w)).toContain('Settings is always visible and cannot be disabled.')
    expect(box(w, 'settings')).toBeUndefined()
  })
})

describe('the subscription end date', () => {
  it('is worked out from the start date and the number of months', async () => {
    const w = mountForm(blankForm({ subscription_start_date: '2026-01-15', subscription_duration_months: 12 }))
    expect(w.vm.calculatedEndDate).toBe('2027-01-15')
    expect(text(w)).toContain('Calculated End Date: 2027-01-15')
  })

  it('follows a change of the duration', async () => {
    const form = blankForm({ subscription_start_date: '2026-03-01', subscription_duration_months: 6 })
    const w = mountForm(form)
    expect(w.vm.calculatedEndDate).toBe('2026-09-01')
    form.subscription_duration_months = 24
    await nextTick()
    expect(w.vm.calculatedEndDate).toBe('2028-03-01')
  })

  it('is not shown without a start date or without a duration', () => {
    expect(mountForm(blankForm({ subscription_duration_months: 12 })).vm.calculatedEndDate).toBeNull()
    expect(mountForm(blankForm({ subscription_start_date: '2026-01-01' })).vm.calculatedEndDate).toBeNull()
    expect(text(mountForm(blankForm({ subscription_start_date: '2026-01-01' })))).not.toContain('Calculated End Date')
  })

  it('is not shown for a duration below one month', () => {
    expect(mountForm(blankForm({ subscription_start_date: '2026-01-01', subscription_duration_months: 0 })).vm.calculatedEndDate).toBeNull()
  })
})

describe('the other fields', () => {
  it('offer the product types and tick the ones chosen', async () => {
    const form = blankForm()
    const w = mountForm(form)
    await box(w, 'leasing').setValue(true)
    expect(form.product_types).toEqual(['leasing'])
  })

  it('offer the other companies as a parent, with "none" first', () => {
    const w = mountForm(blankForm(), { parents: [{ id: 4, name: 'Nile Holding' }] })
    const options = w.findAll('option').map((o) => o.text())
    expect(options).toContain('— None (top-level) —')
    expect(options).toContain('Nile Holding')
  })

  it('say when there are no other companies to be a parent', () => {
    expect(text(mountForm(blankForm()))).toContain('No other companies exist yet')
  })

  it('offer six currencies and twelve months', () => {
    const w = mountForm(blankForm())
    expect(w.vm.currencies.map((c) => c.value)).toEqual(['EGP', 'USD', 'EUR', 'GBP', 'SAR', 'AED'])
    expect(w.vm.months).toHaveLength(12)
  })

  it('show the server errors next to the fields', () => {
    const w = mountForm(blankForm(), { errors: { name: 'The name is required.', email: 'Not a valid email.' } })
    expect(text(w)).toContain('The name is required.')
    expect(text(w)).toContain('Not a valid email.')
  })

  it('the Active switch turns the company on and off', async () => {
    const form = blankForm()
    const w = mountForm(form)
    await w.find('.fv-toggle').trigger('click')
    expect(form.is_active).toBe(false)
    await w.find('.fv-toggle').trigger('click')
    expect(form.is_active).toBe(true)
  })

  it('submitting the form tells the page to save', async () => {
    const w = mountForm(blankForm())
    await w.find('form').trigger('submit')
    expect(w.emitted('submit')).toHaveLength(1)
  })
})

describe('the New Company page', () => {
  const create = () => openPage('Companies/Create.vue', { props: { parents: [], productTypes: PRODUCTS, featureOptions: FEATURES } })

  it('starts with every module on, Egypt, EGP and active', async () => {
    await create()
    const form = inertia.forms.at(-1)
    expect(form.enabled_features).toEqual(FEATURES.map((f) => f.value))
    expect(form).toMatchObject({ currency: 'EGP', country: 'Egypt', is_active: true, name: '', parent_id: null })
  })

  it('saves to the company store address', async () => {
    const w = await create()
    await w.find('form').trigger('submit')
    expect(inertia.forms.at(-1).post).toHaveBeenCalledTimes(1)
    expect(inertia.forms.at(-1).post.mock.calls[0][0]).toContain('companies.store')
  })

  it('sends what the super admin typed and ticked', async () => {
    const w = await create()
    await w.find('input[placeholder="e.g. Nile Leasing S.A.E."]').setValue('Delta Finance')
    await box(w, 'loan_calculator').setValue(false)
    const form = inertia.forms.at(-1)
    expect(form.name).toBe('Delta Finance')
    expect(form.enabled_features).not.toContain('loan_calculator')
  })
})

describe('the Edit Company page', () => {
  const company = { id: 12, name: 'Old Name', trade_name: null, product_types: ['leasing'], enabled_features: ['sales_analysis'], currency: 'USD', subscription_start_date: '2026-02-01T00:00:00.000000Z', subscription_end_date: '2027-02-01T00:00:00.000000Z', subscription_duration_months: 12, is_active: false }
  const edit = (c = company) => openPage('Companies/Edit.vue', { props: { company: c, parents: [], productTypes: PRODUCTS, featureOptions: FEATURES } })

  it('opens with the saved details', async () => {
    await edit()
    expect(inertia.forms.at(-1)).toMatchObject({ name: 'Old Name', trade_name: '', currency: 'USD', is_active: false, product_types: ['leasing'] })
  })

  it('shows only the modules the company was given', async () => {
    const w = await edit()
    expect(box(w, 'sales_analysis').element.checked).toBe(true)
    expect(box(w, 'financial_studies').element.checked).toBe(false)
  })

  it('a company created before the setting existed opens with every module on', async () => {
    await edit({ ...company, enabled_features: null })
    expect(inertia.forms.at(-1).enabled_features).toEqual(FEATURES.map((f) => f.value))
  })

  it('shows the subscription dates as plain dates', async () => {
    await edit()
    expect(inertia.forms.at(-1).subscription_start_date).toBe('2026-02-01')
    expect(inertia.forms.at(-1).subscription_end_date).toBe('2027-02-01')
  })

  it('saves to the update address of that company', async () => {
    const w = await edit()
    await w.find('form').trigger('submit')
    const put = inertia.forms.at(-1).put
    expect(put).toHaveBeenCalledTimes(1)
    expect(put.mock.calls[0][0]).toContain('companies.update')
    expect(put.mock.calls[0][0]).toContain('12')
  })
})

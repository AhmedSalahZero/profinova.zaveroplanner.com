// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Companies list and Company page
//  Location: tests/js/companies/CompaniesPages.test.js
//
//  Search and the three filters, the "time left" wording for subscriptions,
//  the initials badge, delete with confirmation, and the company details.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'

const CO = (id, name, extra = {}) => ({
  id, name, trade_name: null, is_active: true, product_types: ['leasing'], is_expired: false, is_expiring_soon: false, remaining_days: 200, currency: 'EGP', users_count: 2, ...extra,
})
const COMPANIES = [
  CO(1, 'Nile Leasing', { trade_name: 'NileLease', product_types: ['leasing', 'sukuk'] }),
  CO(2, 'Delta Finance', { is_active: false, product_types: ['micro_finance'], remaining_days: -5, is_expired: true }),
  CO(3, 'Cairo Factoring', { product_types: ['direct_factoring'], remaining_days: 12, is_expiring_soon: true }),
  CO(4, 'Alex Capital', { product_types: ['leasing'] }),
]
const list = (companies = COMPANIES, extra = {}) => openPage('Companies/Index.vue', { props: { companies, ...extra } })
const names = (w) => w.vm.filtered.map((c) => c.name)

beforeEach(() => resetInertia())

describe('the companies list', () => {
  it('shows every company at first', async () => {
    const w = await list()
    expect(names(w)).toEqual(['Nile Leasing', 'Delta Finance', 'Cairo Factoring', 'Alex Capital'])
    expect(text(w)).toContain('Nile Leasing')
  })

  it('search finds a company by part of its name, in any letter case', async () => {
    const w = await list()
    w.vm.search = 'CAIRO'
    expect(names(w)).toEqual(['Cairo Factoring'])
  })

  it('search also finds a company by its trade name', async () => {
    const w = await list()
    w.vm.search = 'nilelease'
    expect(names(w)).toEqual(['Nile Leasing'])
  })

  it('search with no match leaves nothing', async () => {
    const w = await list()
    w.vm.search = 'zzz'
    expect(names(w)).toEqual([])
  })

  it('the status filter separates active from inactive companies', async () => {
    const w = await list()
    w.vm.filterStatus = 'inactive'
    expect(names(w)).toEqual(['Delta Finance'])
    w.vm.filterStatus = 'active'
    expect(names(w)).toEqual(['Nile Leasing', 'Cairo Factoring', 'Alex Capital'])
  })

  it('the product filter keeps the companies that run that product', async () => {
    const w = await list()
    w.vm.filterType = 'leasing'
    expect(names(w)).toEqual(['Nile Leasing', 'Alex Capital'])
    w.vm.filterType = 'sukuk'
    expect(names(w)).toEqual(['Nile Leasing'])
  })

  it('the subscription filter finds expired, expiring soon and healthy ones', async () => {
    const w = await list()
    w.vm.filterSubscription = 'expired'
    expect(names(w)).toEqual(['Delta Finance'])
    w.vm.filterSubscription = 'expiring'
    expect(names(w)).toEqual(['Cairo Factoring'])
    w.vm.filterSubscription = 'active'
    expect(names(w)).toEqual(['Nile Leasing', 'Alex Capital'])
  })

  it('the filters work together', async () => {
    const w = await list()
    w.vm.filterStatus = 'active'
    w.vm.filterType = 'leasing'
    w.vm.search = 'alex'
    expect(names(w)).toEqual(['Alex Capital'])
  })

  it('the screen follows the filter', async () => {
    const w = await list()
    w.vm.search = 'delta'
    await nextTick()
    expect(text(w)).toContain('Delta Finance')
    expect(text(w)).not.toContain('Nile Leasing')
  })
})

describe('the wording and colours', () => {
  it('uses the first letters of the first two words as initials', async () => {
    const w = await list()
    expect(w.vm.initials('Nile Leasing')).toBe('NL')
    expect(w.vm.initials('delta finance holding')).toBe('DF')
    expect(w.vm.initials('Solo')).toBe('S')
  })

  it('names the products, and keeps an unknown one as it is', async () => {
    const w = await list()
    expect(w.vm.formatProductType('micro_finance')).toBe('Micro Finance')
    expect(w.vm.formatProductType('new_product')).toBe('new_product')
  })

  it.each([
    [null, 'Not set'], [undefined, 'Not set'], [-1, 'Expired'], [0, '0 days'], [1, '1 day'], [12, '12 days'],
    [30, '30 days'], [31, '2 months'], [60, '2 months'], [61, '3 months'], [365, '13 months'],
  ])('%s days left reads "%s"', async (days, label) => {
    const w = await list()
    expect(w.vm.remainingTimeLabel({ remaining_days: days })).toBe(label)
  })

  it('a single month reads "1 month"', async () => {
    const w = await list(COMPANIES, { warningDays: 5, displayDaysPerMonth: 30 })
    expect(w.vm.remainingTimeLabel({ remaining_days: 20 })).toBe('1 month')
  })

  it('follows the warning period the server sends', async () => {
    const w = await list(COMPANIES, { warningDays: 60 })
    expect(w.vm.remainingTimeLabel({ remaining_days: 45 })).toBe('45 days')
  })

  it('colours the time left red when it is within the warning period and green otherwise', async () => {
    const w = await list()
    expect(w.vm.remainingTimeClass({ remaining_days: 10 })).toContain('text-red-400')
    expect(w.vm.remainingTimeClass({ remaining_days: 200 })).toContain('text-emerald-400')
    expect(w.vm.remainingTimeClass({ remaining_days: null })).toBe('fv-text-muted')
  })
})

describe('deleting a company', () => {
  it('asks first and sends nothing yet', async () => {
    const w = await list()
    w.vm.confirmDelete(COMPANIES[0])
    expect(w.vm.deleteTarget.id).toBe(1)
    expect(inertia.router.delete).not.toHaveBeenCalled()
  })

  it('confirming sends the delete for that company', async () => {
    const w = await list()
    w.vm.confirmDelete(COMPANIES[1])
    w.vm.doDelete()
    const [url, options] = inertia.router.delete.mock.calls[0]
    expect(url).toContain('companies.destroy')
    expect(url).toContain('2')
    options.onFinish()
    expect(w.vm.deleteTarget).toBeNull()
  })

  it('doing nothing is safe when no company was chosen', async () => {
    const w = await list()
    w.vm.doDelete()
    expect(inertia.router.delete).not.toHaveBeenCalled()
  })
})

describe('the Company page', () => {
  const company = { id: 9, name: 'Nile Leasing', legal_structure: 'S.A.E. (Joint Stock)', established_year: 2010, currency: 'EGP', fiscal_year_start: 7, country: 'Egypt', city: 'Cairo', phone: '+20 2 1234', email: 'info@nile.test', website: null, product_types: ['leasing', 'securitization'], is_active: true }
  const show = () => openPage('Companies/Show.vue', { props: { company } })

  it('shows the details the company has', async () => {
    const w = await show()
    for (const t of ['Nile Leasing', 'S.A.E. (Joint Stock)', '2010', 'Cairo', 'info@nile.test']) expect(text(w)).toContain(t)
  })

  it('writes the fiscal year start as a month name', async () => {
    const w = await show()
    expect(w.vm.detailFields.find((f) => f.label === 'Fiscal Year Start').value).toBe('July')
    expect(w.vm.monthName(12)).toBe('December')
    expect(w.vm.monthName(1)).toBe('January')
  })

  it('leaves a missing fiscal year start empty', async () => {
    const w = await openPage('Companies/Show.vue', { props: { company: { ...company, fiscal_year_start: null } } })
    expect(w.vm.detailFields.find((f) => f.label === 'Fiscal Year Start').value).toBeNull()
  })

  it('names its products', async () => {
    const w = await show()
    expect(text(w)).toContain('Leasing')
    expect(text(w)).toContain('Securitization')
  })

  it('has initials for the badge', async () => {
    const w = await show()
    expect(w.vm.initials('Nile Leasing')).toBe('NL')
  })

  it('delete asks first and then sends the delete', async () => {
    const w = await show()
    w.vm.confirmDelete = true
    await nextTick()
    w.vm.doDelete()
    expect(inertia.router.delete.mock.calls[0][0]).toContain('companies.destroy')
    expect(inertia.router.delete.mock.calls[0][0]).toContain('9')
  })
})

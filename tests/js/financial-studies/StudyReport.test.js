// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Study Report page
//  Location: tests/js/financial-studies/StudyReport.test.js
//
//  (This page belongs to the older general-business version of the product
//   - products, price x volume - but it is still reachable at
//   /companies/{id}/financial-studies/{id}/report, so it is tested.)
//
//  Which sections appear, the links back to each step (they must use the
//  /companies/ address), and the summary table built for each section.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { resetInertia } from '../helpers/inertia.js'
import { openPage, text, button } from '../helpers/behaviour.js'

const PAGE = 'FinancialStudies/StudyReport.vue'
const STUDY = { id: 6, name: 'Plan 2026', business_type: 'Manufacturing', business_sector: 'Food', duration_years: 3, study_currency: 'EGP', study_start_date: '2026-01-15', study_end_date: '2028-12-31' }
const open = (extra = {}) => openPage(PAGE, { props: { company: { id: 4, name: 'Nile' }, study: STUDY, writeups: {}, products: [], projections: {}, manpowerData: [], expensesData: [], fixedAssetsData: [], openingBalance: null, ...extra } })
const section = (w, key) => w.vm.availableSections.find((s) => s.key === key)

beforeEach(() => resetInertia())

describe('which sections appear', () => {
  it('a study with nothing entered shows only the Setup section', async () => {
    const w = await open()
    expect(w.vm.availableSections.map((s) => s.key)).toEqual(['setup'])
  })

  it('a section appears once it has data', async () => {
    const w = await open({ manpowerData: [{ dept: 'direct_labor' }], expensesData: [{ category: 'sales' }], fixedAssetsData: [{ name: 'Truck' }], projections: { products: [{ name: 'A' }] }, openingBalance: { sections: {} } })
    expect(w.vm.availableSections.map((s) => s.key)).toEqual(['setup', 'sales', 'manpower', 'expenses', 'fixed_assets', 'opening_balance'])
  })

  it('keeps the sections in step order', async () => {
    const w = await open({ writeups: { results: { text: 'Conclusion' }, sales: { text: 'x' } } })
    expect(w.vm.availableSections.map((s) => s.stepNumber)).toEqual(['Step 1', 'Step 2', 'Step 7'])
  })

  it('a section with only a write-up still appears', async () => {
    const w = await open({ writeups: { manpower: { text: 'We hire 5 people.' } } })
    expect(w.vm.availableSections.map((s) => s.key)).toContain('manpower')
    expect(section(w, 'manpower').tableData).toBeNull()
  })

  it('a write-up of only spaces does not count', async () => {
    const w = await open({ writeups: { manpower: { text: '   ' } } })
    expect(w.vm.hasWriteup('manpower')).toBe(false)
    expect(w.vm.availableSections.map((s) => s.key)).not.toContain('manpower')
  })

  it('the Results section appears only when it has a write-up (its numbers are on the Results page)', async () => {
    const without = await open()
    expect(without.vm.hasData('results')).toBe(false)
    const withText = await open({ writeups: { results: { text: 'Strong year' } } })
    expect(withText.vm.hasData('results')).toBe(true)
    expect(section(withText, 'results').tableData).toBeNull()
  })

  it('an unknown section has no data', async () => {
    expect((await open()).vm.hasData('mystery')).toBe(false)
  })
})

describe('the links back to each step', () => {
  it('Setup goes to the Edit page of the study', async () => {
    const w = await open()
    expect(w.vm.sectionEditLink('setup')).toBe('/companies/4/financial-studies/6/edit')
  })

  it.each([['sales', 'sales'], ['manpower', 'manpower'], ['expenses', 'expenses'], ['fixed_assets', 'fixed-assets'], ['opening_balance', 'opening-balance'], ['results', 'results']])(
    '%s goes to /%s of the study', async (key, step) => {
      const w = await open()
      expect(w.vm.sectionEditLink(key)).toBe(`/companies/4/financial-studies/6/${step}`)
    })

  it('never uses the old /portfolio-companies/ address', async () => {
    const w = await open({ writeups: { sales: { text: 'x' }, results: { text: 'y' } } })
    expect(w.html()).not.toContain('portfolio-companies')
    for (const k of ['setup', 'sales', 'manpower', 'expenses', 'fixed_assets', 'opening_balance', 'results']) expect(w.vm.sectionEditLink(k)).not.toContain('portfolio-companies')
  })

  it('an unknown section has no link', async () => {
    expect((await open()).vm.sectionEditLink('mystery')).toBe('#')
  })

  it('the back link goes to the list of studies of this company', async () => {
    const w = await open()
    expect(w.find('a[href="/companies/4/financial-studies"]').exists()).toBe(true)
  })
})

describe('the Setup table', () => {
  it('lists the study details and leaves out the ones that are empty', async () => {
    const w = await open({ study: { ...STUDY, business_sector: null } })
    const rows = section(w, 'setup').tableData.rows
    expect(rows.map((r) => r.item)).toEqual(['Business Type', 'Study Duration', 'Study Currency', 'Start Date', 'End Date'])
    expect(rows.find((r) => r.item === 'Study Duration').value).toBe('3 years')
  })

  it('lists the products and services', async () => {
    const w = await open({ products: [{ name: 'Widget' }, { name: 'Repairs' }] })
    expect(section(w, 'setup').tableData.rows.at(-1)).toEqual({ item: 'Products / Services', value: 'Widget, Repairs' })
  })

  it('writes dates as month and year', async () => {
    const w = await open()
    expect(w.vm.fmtDate('2026-03-15')).toMatch(/Mar 2026/)
    expect(w.vm.fmtDate(null)).toBe('—')
  })
})

describe('the Sales table', () => {
  const product = (name, y1, y2, annual = []) => ({
    name, nature: 'trading', market_split: { local_pct: 70, export_pct: 30 },
    year1_months: Array.from({ length: 12 }, () => ({ price: 10, volume: y1 })),
    year2_months: Array.from({ length: 12 }, () => ({ price: 10, volume: y2 })),
    annual_years: annual,
  })

  it('has no table without products', async () => {
    expect(section(await open({ projections: { products: [] }, writeups: { sales: { text: 'x' } } }), 'sales').tableData).toBeNull()
  })

  it('totals each year as price x volume of every month', async () => {
    const w = await open({ projections: { products: [product('A', 100, 150)] } })
    const t = section(w, 'sales').tableData
    expect(t.rows[0]).toMatchObject({ product: 'A', nature: 'Trading', y1: '12,000', y2: '18,000', split: '70% / 30%' })
  })

  it('adds the annual years from the third year on', async () => {
    const w = await open({ projections: { products: [product('A', 100, 150, [{ price: 12, volume: 2000 }])] } })
    expect(section(w, 'sales').tableData.rows[0].y3).toBe('24,000')
  })

  it('shows only as many year columns as the study lasts (at most five)', async () => {
    const w = await open({ study: { ...STUDY, duration_years: 1 }, projections: { products: [product('A', 100, 150)] } })
    const cols = section(w, 'sales').tableData.columns.map((c) => c.key)
    expect(cols).toContain('y1')
    expect(cols).not.toContain('y2')
    const long = await open({ study: { ...STUDY, duration_years: 8 }, projections: { products: [product('A', 100, 150)] } })
    expect(section(long, 'sales').tableData.columns.filter((c) => /^y\d$/.test(c.key))).toHaveLength(5)
  })

  it('labels each year with its calendar year', async () => {
    const w = await open({ projections: { products: [product('A', 1, 1)] } })
    expect(section(w, 'sales').tableData.columns.filter((c) => /^y\d$/.test(c.key)).map((c) => c.label)).toEqual(['Y1 (2026)', 'Y2 (2027)', 'Y3 (2028)'])
  })

  it('adds a TOTAL row over all products', async () => {
    const w = await open({ projections: { products: [product('A', 100, 150), product('B', 50, 50)] } })
    expect(section(w, 'sales').tableData.totals).toMatchObject({ product: 'TOTAL', y1: '18,000', y2: '24,000' })
  })
})

describe('the Manpower table', () => {
  const rows = [
    { dept: 'direct_labor', net_salary: 1000, salary_taxes_pct: 10, social_insurance_pct: 20, y1_count: Array(12).fill(2) },
    { dept: 'admin_management', net_salary: 2000, salary_taxes_pct: 0, social_insurance_pct: 0, y1_count: Array(12).fill(1) },
  ]

  // Gross = net ÷ (1 − taxes − insurance), the same rule as the Manpower page and the server (phase 4):
  // 1,000 ÷ (1 − 10 % − 20 %) = 1,428.57 × 2 people = 2,857.14 a month, 34,285.71 a year.
  // (The old rule added the rates to the net: 1,300 × 2 = 2,600.)
  it('works out the monthly cost: net salary grossed up for taxes and insurance, times the average headcount', async () => {
    const w = await open({ manpowerData: rows })
    const t = section(w, 'manpower').tableData
    expect(t.rows.find((r) => r.dept === 'Direct Labor')).toMatchObject({ count: 1, monthly: '2,857', annual: '34,286' })
    expect(t.rows.find((r) => r.dept === 'Admin & Management')).toMatchObject({ monthly: '2,000', annual: '24,000' })
  })

  it('shows only the departments that have positions', async () => {
    const w = await open({ manpowerData: rows })
    expect(section(w, 'manpower').tableData.rows.map((r) => r.dept)).toEqual(['Direct Labor', 'Admin & Management'])
  })

  it('totals the positions and the cost', async () => {
    const w = await open({ manpowerData: rows })
    // 2,857.14 + 2,000 = 4,857.14 a month; 34,285.71 + 24,000 = 58,285.71 a year
    expect(section(w, 'manpower').tableData.totals).toEqual({ dept: 'TOTAL', count: 2, monthly: '4,857', annual: '58,286' })
  })

  it('averages a headcount that changes during the year', async () => {
    const w = await open({ manpowerData: [{ dept: 'direct_labor', net_salary: 1200, y1_count: [0, 0, 0, 0, 0, 0, 12, 12, 12, 12, 12, 12] }] })
    expect(section(w, 'manpower').tableData.rows[0].monthly).toBe('7,200')
  })
})

describe('the Expenses table', () => {
  const rows = [
    { category: 'sales', expense_type: 'fixed_monthly', amount: 1000 },
    { category: 'sales', expense_type: 'one_time', amount: 5000 },
    { category: 'sales', expense_type: 'pct_revenue', amount: 3 },
    { category: 'finance', expense_type: 'fixed_monthly', amount: 200 },
  ]

  it('a monthly expense counts twelve times, a one-time expense once, a percentage item not at all', async () => {
    const w = await open({ expensesData: rows })
    const t = section(w, 'expenses').tableData
    expect(t.rows.find((r) => r.category === 'Sales Expenses')).toMatchObject({ count: 3, annual: '17,000', pct: '+1 % items' })
    expect(t.rows.find((r) => r.category === 'Finance Expenses')).toMatchObject({ count: 1, annual: '2,400', pct: '—' })
  })

  it('shows the total of fixed annual cost and the number of percentage items', async () => {
    const w = await open({ expensesData: rows })
    expect(section(w, 'expenses').tableData.totals).toEqual({ category: 'TOTAL', count: 4, annual: '19,400', pct: '1 items' })
  })

  it('leaves out categories without items', async () => {
    const w = await open({ expensesData: rows })
    expect(section(w, 'expenses').tableData.rows.map((r) => r.category)).toEqual(['Sales Expenses', 'Finance Expenses'])
  })
})

describe('the Fixed Assets table', () => {
  const assets = [
    { name: 'Truck', count: 2, total: 1000000, depreciation_duration: 5, equity_pct: 40, debt_pct: 60, payment_term: 'quarterly' },
    { name: 'Land', count: 1, total: 500000, depreciation_duration: 0, equity_pct: 0 },
  ]

  it('describes depreciation, funding and payment for each asset', async () => {
    const w = await open({ fixedAssetsData: assets })
    const rows = section(w, 'fixed_assets').tableData.rows
    expect(rows[0]).toMatchObject({ name: 'Truck', total: '1,000,000', dep: '5 yrs', funding: '40% Equity / 60% Debt', term: 'quarterly' })
    expect(rows[1]).toMatchObject({ dep: 'None', funding: 'Full Debt', term: 'cash' })
  })

  it('totals the cost and splits it into equity and debt', async () => {
    const w = await open({ fixedAssetsData: assets })
    expect(section(w, 'fixed_assets').tableData.totals).toMatchObject({ total: '1,500,000', funding: '400,000 equity / 1,100,000 debt' })
  })
})

describe('the Opening Balance table', () => {
  const ob = (assets, liab, equity) => ({ as_of_date: '2025-12-31', sections: { non_current_assets: [{ amount: assets }], non_current_liabilities: [{ amount: liab }], equity: [{ amount: equity }] } })

  it('totals each section and labels it an asset or liabilities-and-equity', async () => {
    const w = await open({ openingBalance: ob(1000, 400, 600) })
    expect(section(w, 'opening_balance').tableData.rows).toEqual([
      { section: 'Non-Current Assets', items: 1, total: '1,000', note: 'Asset' },
      { section: 'Non-Current Liabilities', items: 1, total: '400', note: 'L + E' },
      { section: 'Equity', items: 1, total: '600', note: 'L + E' },
    ])
  })

  it('says Balanced when assets equal liabilities plus equity', async () => {
    const w = await open({ openingBalance: ob(1000, 400, 600) })
    expect(section(w, 'opening_balance').tableData.totals).toMatchObject({ total: '✅ Balanced', note: 'Assets: 1,000' })
  })

  it('names the gap when it does not balance', async () => {
    const w = await open({ openingBalance: ob(1000, 400, 500) })
    expect(section(w, 'opening_balance').tableData.totals.total).toBe('⚠️ Diff: 100')
  })

  it('treats a gap under one as balanced', async () => {
    const w = await open({ openingBalance: ob(1000.4, 400, 600) })
    expect(section(w, 'opening_balance').tableData.totals.total).toBe('✅ Balanced')
  })

  it('shows the date of the balance in the heading', async () => {
    const w = await open({ openingBalance: ob(1, 1, 0) })
    expect(section(w, 'opening_balance').tableData.columns[0].label).toMatch(/as of Dec 2025/)
  })
})

describe('the buttons', () => {
  it('writes numbers without decimals and a dash for nothing', async () => {
    const w = await open()
    expect(w.vm.fmtNumber(1234.7)).toBe('1,235')
    expect(w.vm.fmtNumber(null)).toBe('—')
  })

  it('the PDF button opens the print box', async () => {
    window.print = vi.fn()
    const w = await open()
    w.vm.downloadPdf()
    expect(window.print).toHaveBeenCalled()
  })

  it('jumping to a section scrolls to it', async () => {
    const target = document.createElement('div')
    target.id = 'section-sales'
    target.scrollIntoView = vi.fn()
    document.body.appendChild(target)
    const w = await open()
    w.vm.scrollTo('sales')
    expect(target.scrollIntoView).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' })
    expect(() => w.vm.scrollTo('missing')).not.toThrow()
  })
})

describe('the removed COGS step', () => {
  it('never appears in the report, even if old cost data is sent', async () => {
    const w = await open({ cogsData: [{ product_name: 'A', nature: 'service' }] })
    expect(w.vm.availableSections.map((s) => s.key)).not.toContain('cogs')
  })
})

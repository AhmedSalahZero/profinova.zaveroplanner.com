// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the admin pages in the ZAVERO design
//  Location: tests/js/admin/ZaveroAdminPages.test.js
//
//  The command center, companies, settings, users, projects, tasks and profile pages move to ZAVERO:
//  a ZAVERO page head, sub-tabs, cards, tiles, labelled ZAVERO fields, tables, badges and dialogs, with
//  every colour from a token or a tone class and none inline. The props have the shape the controllers
//  send (DashboardController, …).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import fs from 'node:fs'
import { inertia } from '../helpers/inertia.js'
import { openPage, tick } from '../helpers/behaviour.js'
import { mount } from '@vue/test-utils'
import UserForm from '@/Pages/Users/UserForm.vue'

export const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border|fill|stroke/.test(st))
// a text field must be a ZAVERO .inp / .sel / .pin (checkboxes, radios and range sliders are not text fields)
export const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=range]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
export const unlabelled = (root) => [...root.querySelectorAll('input:not([type=hidden]), select, textarea')].filter((f) => !f.getAttribute('aria-label') && !f.closest('label') && !(f.id && root.querySelector(`label[for="${f.id}"]`))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const pick = (el, list) => el.classes().filter((c) => list.includes(c))
const TONES = ['tone-blue', 'tone-cyan', 'tone-amber', 'tone-violet', 'tone-green', 'tone-red']

beforeEach(() => {
  Object.values(inertia.router).forEach((f) => f.mockReset?.())
  inertia.page.props.flash = {}
  inertia.page.props.auth = { user: { id: 1, name: 'Mona Ali', role: 'company_admin', is_super_admin: false, company_id: 4 } }
  document.body.innerHTML = ''
})
const superAdmin = { page: { auth: { user: { id: 1, name: 'Root', role: 'super_admin', is_super_admin: true, company_id: null } } } }

// ───────────────────────── the command center ────────────────────────────
const MODULE = (current, extra = {}) => ({ current, mom_pct: 4.5, l3: current * 3, ytd: current * 9, monthly: { 'Jan 2026': current * 0.8, 'Feb 2026': current }, has_data: true, ...extra })
const PERFORMANCE = {
  as_of_label: 'February 2026',
  sales: MODULE(1500000), revenues: MODULE(320000, { mom_pct: -2 }), expenses: MODULE(90000, { mom_pct: 12 }),
  profitability: MODULE(-40000, { mom_pct: null, monthly: { 'Jan 2026': 20000, 'Feb 2026': -40000 } }),
}
const PLAN = {
  study_id: 7, study_name: 'Plan 2026', study_type: 'leasing',
  rows: [
    { key: 'total_revenue', label: 'Total Revenue', color: 'blue', budget: 1200000, actual: 300000, var: 50000, var_pct: 20 },
    { key: 'gross_profit', label: 'Gross Profit', color: 'cyan', budget: 800000, actual: 150000, var: -20000, var_pct: -11.8 },
    { key: 'ecl_provision', label: 'ECL Provision', color: 'amber', budget: 50000, actual: 0, var: 0, var_pct: null },
    { key: 'bank_funding_cost', label: 'Funding Cost', color: 'rose', budget: 90000, actual: 20000, var: 5000, var_pct: 25 },
  ],
}
const STATEMENTS = [
  { id: 3, period_from: '2026-01-01', period_to: '2026-01-31', label: 'Jan 2026', status: 'final', revenue: 300000, net_profit: 60000, total_assets: 5000000, total_equity: 1200000, net_margin: 20, roe: 5, nim: 6.2, cost_income: 41 },
  { id: 4, period_from: '2026-02-01', period_to: '2026-02-28', label: 'Feb 2026', status: 'draft', revenue: 280000, net_profit: -15000, total_assets: 5100000, total_equity: 1185000, net_margin: -5.4, roe: -1.2, nim: 5.8, cost_income: 55 },
]
const KPIS = [
  { id: 1, name: 'NPL ratio', category: 'risk', unit: 'percentage', higher_is_better: false, actual: 2.1, target: 3, variance_pct: -30, status: 'on_track', trend: [3, 2.6, 2.1] },
  { id: 2, name: 'Collection rate', category: 'operations', unit: 'percentage', higher_is_better: true, actual: 91, target: 95, variance_pct: -4.2, status: 'at_risk', trend: [93, 92, 91] },
  { id: 3, name: 'Cost to income', category: 'finance', unit: 'ratio', higher_is_better: false, actual: 0.7, target: 0.5, variance_pct: 40, status: 'off_track', trend: [0, 0, 0] },
  { id: 4, name: 'New clients', category: 'growth', unit: 'number', higher_is_better: true, actual: 12, target: null, variance_pct: null, status: 'no_target', trend: [] },
]
const COMPANY = { id: 4, name: 'Nile Leasing', currency: 'EGP' }
const openHome = (props = {}, extra = {}) => openPage('Dashboard/Index.vue', { props: { companies: [], currentCompany: COMPANY, performance: PERFORMANCE, annualPlan: PLAN, financialStatements: STATEMENTS, kpiCards: KPIS, ...props }, ...extra })
const tab = async (w, label) => { await w.findAll('.subtabs button').find((b) => clean(b.text()).endsWith(label)).trigger('click') }

describe('the command center in the ZAVERO design', () => {
  it('paints nothing inline but bar heights, on every tab', async () => {
    const w = await openHome()
    for (const label of ['Performance', 'Annual Plans & Variance', 'Financial Statements', 'KPIs']) {
      await tab(w, label)
      expect(painted(w.element)).toEqual([])
      expect(notZvIn(w.element)).toEqual([])
    }
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head: the company, today and the user, the live month badge', async () => {
    const w = await openHome()
    expect([w.find('.pagehead .eyebrow').text(), w.find('.pagehead h2').text()]).toEqual(['ProFinova NBFS · Command Center', 'Nile Leasing'])
    expect(w.find('.pagehead .lead').text()).toContain('· Mona Ali')
    expect(w.find('.pagehead .hm-period .hm-live').exists()).toBe(true)
    expect(w.find('#hm-company').exists()).toBe(false)
  })

  it('lets a super admin choose the company in a labelled ZAVERO select, and lists every company when none is chosen', async () => {
    const companies = [{ id: 4, name: 'Nile Leasing', legal_structure: 'S.A.E', is_active: true }, { id: 5, name: 'Delta Micro', legal_structure: null, is_active: false }]
    const w = await openHome({ currentCompany: null, companies, performance: {}, annualPlan: null, financialStatements: [], kpiCards: [] }, superAdmin)
    expect(w.find('label[for="hm-company"]').text()).toBe('Company')
    expect(w.find('#hm-company').classes()).toContain('sel')
    expect(w.find('.pagehead .actions a.btn').text()).toBe('+ Add Company')
    expect(w.findAll('.hm-company').map((c) => [clean(c.find('strong').text()), clean(c.find('.small').text()), clean(c.find('.badge').text()), pick(c.find('.badge'), ['b-green', 'hm-flat'])])).toEqual([
      ['Nile Leasing', 'S.A.E', 'Active', ['b-green']], ['Delta Micro', 'NBFS Company', 'Inactive', ['hm-flat']],
    ])
    await w.find('#hm-company').setValue(5)
    expect(inertia.router.get.mock.calls[0][1]).toMatchObject({ company_id: 5 })
  })

  it('says so in a ZAVERO empty state for a user with no company', async () => {
    const w = await openHome({ currentCompany: null }, { page: { auth: { user: { id: 2, name: 'Sam', role: 'viewer', is_super_admin: false, company_id: null } } } })
    expect(clean(w.find('.empty strong').text())).toBe('No Company Assigned')
    expect(w.find('.subtabs').exists()).toBe(false)
  })

  it('switches the tabs with ZAVERO sub-tabs that say which one is on', async () => {
    const w = await openHome()
    const tabs = () => w.findAll('.subtabs button').map((b) => [clean(b.text()), b.classes('on'), b.attributes('aria-pressed')])
    expect(tabs()).toEqual([['📈 Performance', true, 'true'], ['📋 Annual Plans & Variance', false, 'false'], ['🗂️ Financial Statements', false, 'false'], ['🎯 KPIs', false, 'false']])
    await tab(w, 'KPIs')
    expect(w.vm.activeTab).toBe('kpis')
    expect(tabs().map((t) => t.slice(1))).toEqual([[false, 'false'], [false, 'false'], [false, 'false'], [true, 'true']])
  })

  it('shows each module in a card in its tone: a change badge green or red (a rise in expenses red), profit by its sign', async () => {
    const w = await openHome()
    const cards = w.findAll('.hm-perf-card')
    expect(cards.map((c) => [c.attributes('data-key'), pick(c, TONES), clean(c.find('.hm-label').text())])).toEqual([
      ['sales', ['tone-blue'], 'Sales / Disbursements'], ['revenues', ['tone-cyan'], 'Revenues Analysis'], ['expenses', ['tone-amber'], 'Expenses Analysis'], ['profitability', ['tone-violet'], 'Profitability Analysis'],
    ])
    expect(cards.map((c) => [clean(c.find('.hm-main .badge').text()), pick(c.find('.hm-main .badge'), ['b-green', 'b-red', 'hm-flat'])])).toEqual([
      ['+4.5%', ['b-green']], ['-2%', ['b-red']], ['+12%', ['b-red']], ['—', ['hm-flat']],
    ])
    expect(cards.map((c) => pick(c.find('.hm-main b'), ['pos', 'neg', 'hm-tone-text']))).toEqual([['hm-tone-text'], ['hm-tone-text'], ['hm-tone-text'], ['neg']])
    expect(cards[0].findAll('.hm-trio dd').map((d) => d.text())).toEqual(['EGP 1.50M', 'EGP 4.50M', 'EGP 13.50M'])
    expect(cards[3].findAll('.hm-trio dd').map((d) => pick(d, ['pos', 'neg', 'hm-tone-text']))).toEqual([['neg'], ['hm-tone-text'], ['hm-tone-text']])
  })

  // the old page named the profit figures by statements, not by months
  it('names the three figures of each card as before: the profit card by its latest statement and its last 3 periods', async () => {
    const w = await openHome()
    const MONTHS = ['Current Month', 'Last 3 Months', 'Year-to-Date']
    expect(w.findAll('.hm-perf-card').map((c) => c.findAll('.hm-trio dt').map((d) => d.text()))).toEqual([
      MONTHS, MONTHS, MONTHS, ['Net Profit (Latest)', 'Last 3 Periods', 'Year-to-Date'],
    ])
  })

  it('draws the monthly bars in the card tone, a profit bar green or red by its sign', async () => {
    const w = await openHome()
    const bars = (i) => w.findAll('.hm-perf-card')[i].findAll('.hm-bar')
    expect(bars(0).map((b) => [b.attributes('style'), pick(b, TONES)])).toEqual([['height: 72%;', []], ['height: 90%;', []]])
    expect(bars(3).map((b) => pick(b, TONES))).toEqual([['tone-green'], ['tone-red']])
    expect(w.findAll('.hm-perf-card')[0].find('.hm-bars').attributes('aria-label')).toBe('Sales / Disbursements by month')
    expect(w.findAll('.hm-perf-card')[0].find('.hm-bar-wrap').attributes('title')).toBe('Jan 2026: EGP 1.20M')
  })

  it('says when a module has no data yet', async () => {
    const w = await openHome({ performance: { sales: { has_data: false } } })
    expect(w.findAll('.hm-perf-card').map((c) => c.find('p.mute').text())).toEqual(['No sales data uploaded yet', 'No revenues data uploaded yet', 'No expenses data uploaded yet', 'No financial statements yet'])
  })

  it('compares the plan in a ZAVERO table: each metric in its tone, the variance green or red, the status as a badge', async () => {
    const w = await openHome()
    await tab(w, 'Annual Plans & Variance')
    expect(clean(w.find('.hm-plan').text())).toBe('Active Plan: Plan 2026 leasing')
    const rows = w.findAll('.hm-var tbody tr')
    expect(rows.map((r) => [r.classes('sub'), pick(r.find('.hm-dot'), TONES)])).toEqual([[false, ['tone-blue']], [true, ['tone-cyan']], [false, ['tone-amber']], [false, ['tone-red']]])
    expect(rows.map((r) => [pick(r.findAll('td')[3], ['pos', 'neg']), clean(r.findAll('td')[4].text()), clean(r.findAll('td')[5].text()), pick(r.findAll('td')[5].find('.badge'), ['b-green', 'b-red', 'hm-flat'])])).toEqual([
      [['pos'], '+20%', '✓ On Track', ['b-green']], [['neg'], '-11.8%', '✗ Behind', ['b-red']], [['pos'], '—', 'No Data', ['hm-flat']], [['pos'], '+25%', '✓ On Track', ['b-green']],
    ])
    expect(w.findAll('.hm-actions a').map((a) => [clean(a.text()), a.classes('btn-line')])).toEqual([['✏️ Enter Actuals', true], ['📊 Full Variance Report', false]])
    const none = await openHome({ annualPlan: null })
    await tab(none, 'Annual Plans & Variance')
    expect(clean(none.find('.empty strong').text())).toBe('No Active Dashboard Study')
  })

  it('lists the statements in a ZAVERO table: profit green or red, the status as a green or amber badge', async () => {
    const w = await openHome()
    await tab(w, 'Financial Statements')
    const rows = w.findAll('.hm-fs tbody tr')
    expect(rows.map((r) => [pick(r.findAll('td')[2], ['pos', 'neg']), clean(r.findAll('td')[9].text()), pick(r.findAll('td')[9].find('.badge'), ['b-green', 'b-amber'])])).toEqual([[['pos'], 'final', ['b-green']], [['neg'], 'draft', ['b-amber']]])
    expect(rows[0].findAll('td').slice(1, 5).map((td) => pick(td, ['hm-blue', 'pos', 'hm-cyan', 'hm-violet']))).toEqual([['hm-blue'], ['pos'], ['hm-cyan'], ['hm-violet']])
    const none = await openHome({ financialStatements: [] })
    await tab(none, 'Financial Statements')
    expect(clean(none.find('.empty strong').text())).toBe('No Financial Statements Yet')
  })

  it('shows each KPI in a card in the tone of its status, its value and its variance green, amber or red', async () => {
    const w = await openHome()
    await tab(w, 'KPIs')
    const cards = w.findAll('.hm-kpi')
    expect(cards.map((c) => pick(c, ['tone-green', 'tone-amber', 'tone-red']))).toEqual([['tone-green'], ['tone-amber'], ['tone-red'], []])
    expect(cards.map((c) => pick(c.find('.hm-kpi-val'), ['pos', 't-amber', 'neg', 'mute']))).toEqual([['pos'], ['t-amber'], ['neg'], ['mute']])
    expect(cards.map((c) => [clean(c.findAll('p')[2].text()), pick(c.findAll('p')[2], ['pos', 'neg', 'mute'])])).toEqual([
      ['-30.0% vs target', ['pos']], ['-4.2% vs target', ['neg']], ['+40.0% vs target', ['neg']], ['No target set', ['mute']],
    ])
    // a trend with values draws a sparkline in the card tone
    expect(cards.map((c) => c.find('svg.hm-spark').exists())).toEqual([true, true, false, false])
    expect(cards[0].find('polyline').attributes('stroke')).toBeUndefined()
  })
})

// ───────────────────────── companies ─────────────────────────────────────
const dialog = () => document.body.querySelector('[role="dialog"]')
const CO = (id, name, o = {}) => ({
  id, name, trade_name: null, is_active: true, legal_structure: 'S.A.E. (Joint Stock)', country: 'Egypt', city: 'Cairo', currency: 'EGP',
  subscription_end_date: '2027-01-15', remaining_days: 200, is_expired: false, is_expiring_soon: false,
  product_types: ['leasing', 'sukuk', 'micro_finance', 'securitization'], users_count: 3, parent: null, ...o,
})
const COMPANIES = [CO(1, 'Nile Leasing', { trade_name: 'NileLease' }), CO(2, 'Delta Finance', { is_active: false, remaining_days: 10, is_expiring_soon: true, product_types: ['leasing'], parent: { id: 1, name: 'Nile Leasing' } }), CO(3, 'Sinai Micro', { remaining_days: null, subscription_end_date: null, product_types: [] })]
const openCompanies = (companies = COMPANIES, extra = {}) => openPage('Companies/Index.vue', { props: { companies, warningDays: 30, displayDaysPerMonth: 30 }, ...extra })

describe('the companies list in the ZAVERO design', () => {
  it('uses only labelled zv fields and paints nothing inline, also in the delete question', async () => {
    const w = await openCompanies()
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.confirmDelete(COMPANIES[0])
    await nextTick()
    expect(painted(dialog())).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head with the count and New Company, and shows the messages as ZAVERO notes', async () => {
    const w = await openCompanies(COMPANIES, { page: { flash: { success: 'Company created.', error: 'Cannot delete.' } } })
    expect([w.find('.pagehead .eyebrow').text(), w.find('.pagehead h2').text(), w.find('.pagehead .lead').text()]).toEqual(['Super Admin · Company Management', 'Companies', '3 companies registered'])
    expect(w.find('.pagehead .actions a.btn').text()).toBe('+ New Company')
    expect(w.findAll('.note').map((n) => [n.text(), pick(n, ['ok', 'bad'])])).toEqual([['Company created.', ['ok']], ['Cannot delete.', ['bad']]])
  })

  it('shows each company in a card: the status badge, the time left green or red, at most three product tags', async () => {
    const w = await openCompanies()
    const cards = w.findAll('.co-card')
    expect(cards.map((c) => [c.find('h3').text(), clean(c.find('.co-card-head .badge').text()), pick(c.find('.co-card-head .badge'), ['b-green', 'co-off'])])).toEqual([
      ['Nile Leasing', 'Active', ['b-green']], ['Delta Finance', 'Inactive', ['co-off']], ['Sinai Micro', 'Active', ['b-green']],
    ])
    expect(cards.map((c) => [clean(c.findAll('.co-dates dd')[1].text()), pick(c.findAll('.co-dates dd')[1], ['pos', 'neg', 'mute'])])).toEqual([['7 months', ['pos']], ['10 days', ['neg']], ['Not set', ['mute']]])
    expect(cards[0].findAll('.co-tags .badge').map((b) => [b.text(), pick(b, ['co-tag', 'co-off'])])).toEqual([['Leasing', ['co-tag']], ['Sukuk', ['co-tag']], ['Micro Finance', ['co-tag']], ['+1', ['co-off']]])
    expect(cards[1].find('.co-foot p').text()).toBe('3 users · Sub of Nile Leasing')
    expect(cards[0].findAll('.co-tools > *').map((a) => a.attributes('aria-label'))).toEqual(['Enter Nile Leasing', 'View Nile Leasing', 'Settings of Nile Leasing', 'Edit Nile Leasing', 'Delete Nile Leasing'])
  })

  it('filters with labelled ZAVERO fields, and says so when nothing is left', async () => {
    const w = await openCompanies()
    await w.find('#co-status').setValue('inactive')
    expect(w.findAll('.co-card h3').map((h) => h.text())).toEqual(['Delta Finance'])
    await w.find('#co-search').setValue('zzz')
    expect([clean(w.find('.empty strong').text()), w.find('.empty p').text(), w.find('.empty a').exists()]).toEqual(['No Companies Found', 'Try adjusting your search or filters.', false])
    const none = await openCompanies([])
    expect(none.find('.empty a').text()).toBe('Create First Company')
  })

  it('asks in a ZAVERO dialog before deleting a company', async () => {
    const w = await openCompanies()
    await w.findAll('.co-card')[1].find('.co-tools .dng').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Company')
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete Company')
    expect(del.classList.contains('btn-red')).toBe(true)
    del.click()
    expect(inertia.router.delete.mock.calls[0][0]).toContain('companies.destroy')
  })
})

const ONE_COMPANY = {
  ...CO(1, 'Nile Leasing', { trade_name: 'NileLease' }), established_year: 2010, fiscal_year_start: 7, phone: '+20 2 1234', email: 'info@nile.eg', website: null, notes: 'Key client\nSince 2010',
  parent: { id: 9, name: 'Nile Holding' }, subsidiaries: [{ id: 2, name: 'Delta Finance', legal_structure: 'Branch', is_active: false }],
  users: [{ id: 5, name: 'Mona Ali', email: 'mona@nile.eg', job_title: 'CFO', is_active: true }],
}
describe('one company in the ZAVERO design', () => {
  it('paints nothing inline, also in the delete question', async () => {
    const w = await openPage('Companies/Show.vue', { props: { company: ONE_COMPANY } })
    expect(painted(w.element)).toEqual([])
    w.vm.confirmDelete = true
    await nextTick()
    expect(painted(dialog())).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('shows the company in ZAVERO cards: details, products, structure and users with their status badges', async () => {
    const w = await openPage('Companies/Show.vue', { props: { company: ONE_COMPANY } })
    expect([w.find('.pagehead h2').text(), clean(w.find('.pagehead .cs-name .badge').text()), w.find('.pagehead .lead').text()]).toEqual(['Nile Leasing', 'Active', 'NileLease'])
    expect(w.findAll('.pagehead .actions > *').map((a) => [a.text(), a.classes('dng')])).toEqual([['Edit', false], ['Delete', true]])
    expect(w.findAll('.cs-fields > div').slice(0, 4).map((d) => [d.find('dt').text(), d.find('dd').text()])).toEqual([['Legal Structure', 'S.A.E. (Joint Stock)'], ['Established Year', '2010'], ['Currency', 'EGP'], ['Fiscal Year Start', 'July']])
    expect(w.findAll('.cs-tag').map((t) => t.text())).toEqual(['Leasing', 'Sukuk', 'Micro Finance', 'Securitization'])
    const items = w.findAll('.cs-list li')
    expect(items.map((li) => li.find('strong').text())).toEqual(['Nile Holding', 'Delta Finance', 'Mona Ali'])
    expect(items.slice(1).map((li) => pick(li.find('.badge'), ['b-green', 'cs-off']))).toEqual([['cs-off'], ['b-green']])
    expect(w.find('.cs-notes').text()).toBe('Key client\nSince 2010')
  })

  it('asks in a ZAVERO dialog before deleting the company', async () => {
    const w = await openPage('Companies/Show.vue', { props: { company: ONE_COMPANY } })
    await w.findAll('.pagehead .actions > *')[1].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Company')
    expect([...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete Company').classList.contains('btn-red')).toBe(true)
  })
})

const FORM_PROPS = {
  parents: [{ id: 9, name: 'Nile Holding' }],
  productTypes: [{ value: 'leasing', label: 'Leasing' }, { value: 'sukuk', label: 'Sukuk' }],
  featureOptions: [{ value: 'sales_analysis', label: 'Sales Analysis', group: 'Analysis' }, { value: 'financial_studies', label: 'Financial Studies', group: 'Planning' }, { value: 'loan_calculator', label: 'Loan Calculator', group: 'Tools' }],
}
describe('the company form in the ZAVERO design', () => {
  it('uses only labelled zv fields in toned ZAVERO cards and paints nothing inline', async () => {
    const w = await openPage('Companies/Create.vue', { props: FORM_PROPS })
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.findAll('.cmp-form > section').map((s) => [s.find('h3').text(), pick(s, ['tone-blue', 'tone-violet', 'tone-cyan', 'tone-green', 'tone-amber'])])).toEqual([
      ['Basic Information', ['tone-blue']], ['NBFS Product Types', ['tone-violet']], ['Platform Features', ['tone-cyan']], ['Financial Settings', ['tone-green']],
      ['Subscription', ['tone-violet']], ['Contact & Location', ['tone-blue']], ['Notes & Status', ['tone-amber']],
    ])
    expect([w.find('.pagehead .eyebrow').text(), w.find('.pagehead h2').text(), w.find('.pagehead a').attributes('href')]).toEqual(['Companies · New', 'Create Company', '/__route__/companies.index'])
    expect(w.problems).toEqual([])
  })

  it('marks a chosen product or feature card, grouped under labelled groups', async () => {
    const w = await openPage('Companies/Create.vue', { props: FORM_PROPS })
    const card = (value) => w.findAll('.cmp-check').find((c) => c.find('input').element.value === value)
    expect(w.findAll('.cmp-group .eyebrow').map((p) => p.text())).toEqual(['Analysis', 'Planning', 'Tools'])
    expect(card('sales_analysis').classes('on')).toBe(true)
    expect(card('leasing').classes('on')).toBe(false)
    await card('leasing').find('input').setValue(true)
    expect(card('leasing').classes('on')).toBe(true)
    await w.findAll('.cmp-head button').find((b) => b.text() === 'None').trigger('click')
    expect(card('sales_analysis').classes('on')).toBe(false)
  })

  it('shows a field error under its labelled box and marks the box invalid, and the end date in a ZAVERO note', async () => {
    const w = await openPage('Companies/Create.vue', { props: FORM_PROPS })
    w.vm.form.errors = { name: 'The name is required.' }
    w.vm.form.subscription_start_date = '2026-01-15'
    w.vm.form.subscription_duration_months = 12
    await nextTick()
    expect([w.find('#cmp-name').attributes('aria-invalid'), w.find('#cmp-name').attributes('aria-describedby'), w.find('#cmp-name-error').text()]).toEqual(['true', 'cmp-name-error', 'The name is required.'])
    expect(clean(w.findAll('.note.info').at(-1).text())).toBe('Calculated End Date: 2027-01-15')
    const toggle = w.find('#cmp-active')
    expect([toggle.attributes('role'), w.find('label[for="cmp-active"]').exists()]).toEqual(['switch', true])
  })

  it('edits a company under its own name', async () => {
    const w = await openPage('Companies/Edit.vue', { props: { ...FORM_PROPS, company: { ...ONE_COMPANY, enabled_features: [] } } })
    expect([w.find('.pagehead .eyebrow').text(), w.find('.pagehead h2').text(), w.find('button[type=submit]').text()]).toEqual(['Companies · Edit', 'Nile Leasing', 'Save Changes'])
  })
})

// ───────────────────────── users ─────────────────────────────────────────
const ROLES = [
  { value: 'company_admin', label: 'Company Admin', description: 'Runs the company.' },
  { value: 'manager', label: 'Manager', description: 'Manages studies.' },
  { value: 'viewer', label: 'Viewer', description: 'Reads only.' },
]
const USERS = [
  { id: 1, name: 'Mona Ali', email: 'mona@nile.eg', job_title: 'CFO', role: 'company_admin', is_active: true, company_id: 1, company: { id: 1, name: 'Nile Leasing' } },
  { id: 2, name: 'Omar Said', email: 'omar@nile.eg', job_title: null, role: 'manager', is_active: false, company_id: 1, company: { id: 1, name: 'Nile Leasing' } },
  { id: 3, name: 'Hala Adel', email: 'hala@delta.eg', job_title: null, role: 'analyst', is_active: true, company_id: 2, company: { id: 2, name: 'Delta Finance' } },
  { id: 4, name: 'Sam Lee', email: 'sam@delta.eg', job_title: null, role: 'viewer', is_active: true, company_id: 2, company: { id: 2, name: 'Delta Finance' } },
]
const openUsers = (extra = {}) => openPage('Users/Index.vue', { props: { users: USERS, companies: [{ id: 1, name: 'Nile Leasing' }, { id: 2, name: 'Delta Finance' }], authRole: 'super_admin', myCompanyId: 1, ...extra } })

describe('the users list in the ZAVERO design', () => {
  it('draws what the button does: a stop sign for an active user, a tick for a switched-off one', async () => {
    const w = await openUsers()
    const rows = w.findAll('.us-row')
    const active = USERS.findIndex((u) => u.is_active)
    const off = USERS.findIndex((u) => !u.is_active)
    const icon = (i) => rows[i].find('.us-ic path').attributes('d')
    expect(icon(active)).toMatch(/^M18\.364/)
    expect(icon(off)).toMatch(/^M9 12l2 2 4-4/)
  })

  it('uses only labelled zv fields and paints nothing inline, also in the delete question', async () => {
    const w = await openUsers()
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.confirmDelete(USERS[0])
    await nextTick()
    expect(painted(dialog())).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('lists the users: each role badge in the tone of its role, an inactive user marked, labelled tools', async () => {
    const w = await openUsers()
    const rows = w.findAll('.us-row')
    expect(rows.map((r) => [r.find('strong').text(), clean(r.find('.us-role').text()), pick(r.find('.us-role'), ['tone-blue', 'tone-violet', 'tone-amber', 'us-flat'])])).toEqual([
      ['Mona Ali', 'Company Admin', ['tone-blue']], ['Omar Said', 'Manager', ['tone-violet']], ['Hala Adel', 'Analyst', ['tone-amber']], ['Sam Lee', 'Viewer', ['us-flat']],
    ])
    expect(rows.map((r) => r.classes('us-off'))).toEqual([false, true, false, false])
    expect(rows[1].find('.us-main .badge').text()).toBe('Inactive')
    expect(rows[0].findAll('.us-tools > *').map((b) => [b.attributes('aria-label'), b.classes('us-on'), b.classes('dng')])).toEqual([
      ['Deactivate Mona Ali', true, false], ['Edit Mona Ali', false, false], ['Delete Mona Ali', false, true],
    ])
    expect(rows[1].find('.us-tools button').classes('us-on')).toBe(false)
  })

  it('filters with labelled ZAVERO fields, the company filter only for the super admin', async () => {
    const w = await openUsers()
    await w.find('#us-role').setValue('manager')
    expect(w.findAll('.us-row strong').map((s) => s.text())).toEqual(['Omar Said'])
    expect(w.find('#us-company').exists()).toBe(true)
    const admin = await openUsers({ authRole: 'company_admin' })
    expect([admin.find('#us-company').exists(), admin.find('.us-company').exists()]).toEqual([false, false])
  })

  it('hides the add button and the tools from a user who cannot manage users', async () => {
    const w = await openUsers({ authRole: 'manager' })
    expect([w.find('.pagehead .actions').exists(), w.find('.us-tools').exists()]).toEqual([false, false])
  })

  it('asks in a ZAVERO dialog before deleting a user', async () => {
    const w = await openUsers()
    await w.findAll('.us-row')[3].find('.us-tools .dng').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete User')
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete')
    expect(del.classList.contains('btn-red')).toBe(true)
  })
})

describe('the user form in the ZAVERO design', () => {
  const create = (extra = {}) => openPage('Users/Create.vue', { props: { companies: [{ id: 1, name: 'Nile Leasing' }], roles: ROLES, authRole: 'super_admin', myCompanyId: 1, ...extra } })

  it('uses only labelled zv fields in ZAVERO cards and paints no theme colour inline', async () => {
    const w = await create()
    w.vm.form.role = 'company_admin'
    await nextTick()
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect([w.find('.pagehead .eyebrow').text(), w.find('.pagehead h2').text()]).toEqual(['Users · New', 'Add User'])
    expect(w.problems).toEqual([])
  })

  it('explains the chosen role in a ZAVERO note, and warns in an amber note about a third company admin', async () => {
    const w = await create()
    w.vm.form.role = 'company_admin'
    await nextTick()
    expect(w.findAll('.ufm-note').map((n) => [clean(n.text()), pick(n, ['info', 'warn'])])).toEqual([['Company Admin: Runs the company.', ['info']]])
    expect(w.find('.ufm-limit').exists()).toBe(true)
    // the pages pass no admin count (the server checks it on save), so the warning is seen on the form itself
    const f = mount(UserForm, { props: { form: { role: 'company_admin' }, errors: {}, companies: [], roles: ROLES, authRole: 'super_admin', adminCount: 2 }, global: { config: { warnHandler: () => {} } } })
    expect(f.findAll('.ufm-note').map((n) => pick(n, ['info', 'warn']))).toEqual([['info'], ['warn']])
  })

  it('shows the quota in a bar in the tone of how full it is', async () => {
    const quota = async (count) => (await create({ authRole: 'company_admin', userLimit: 10, userCount: count })).find('.ufm-meter')
    const meters = await Promise.all([3, 8, 10].map(quota))
    expect(meters.map((m) => [m.find('span').attributes('style'), pick(m.find('span'), ['tone-blue', 'tone-amber', 'tone-red'])])).toEqual([
      ['width: 30%;', ['tone-blue']], ['width: 80%;', ['tone-amber']], ['width: 100%;', ['tone-red']],
    ])
    expect([meters[0].attributes('role'), meters[0].attributes('aria-valuenow'), meters[0].attributes('aria-valuemax')]).toEqual(['progressbar', '3', '10'])
  })

  it('marks a field with an error invalid, shows and hides the password with a labelled button, and switches the user on and off', async () => {
    const w = await create()
    w.vm.form.errors = { email: 'Email taken.' }
    await nextTick()
    expect([w.find('#ufm-email').attributes('aria-invalid'), w.find('#ufm-email').attributes('aria-describedby'), w.find('#ufm-email-error').text()]).toEqual(['true', 'ufm-email-error', 'Email taken.'])
    const eye = w.find('.ufm-eye')
    expect([eye.attributes('aria-label'), eye.attributes('aria-pressed')]).toEqual(['Show password', 'false'])
    await eye.trigger('click')
    expect([w.find('#ufm-password').attributes('type'), w.find('.ufm-eye').attributes('aria-pressed')]).toEqual(['text', 'true'])
    expect(w.find('#ufm-active').attributes('role')).toBe('switch')
    await w.find('#ufm-active').setValue(false)
    expect(w.vm.form.is_active).toBe(false)
  })
})

// ───────────────────────── company settings ──────────────────────────────
const SETTINGS = {
  company: { id: 4, name: 'Acme', trade_name: 'Acme Leasing' },
  leasingProducts: [{ id: 1, name: 'Cars', is_default: true }, { id: 2, name: 'Trucks', is_default: false }],
  consumerProducts: [], microfinanceProducts: [],
  departments: [{ id: 3, department_name: 'Finance', cost_center: 'opex', titles: [{ id: 7, title_name: 'CFO', cost_center: 'opex' }] }],
  branchTitles: [{ id: 8, title_name: 'Teller', cost_center: 'opex' }],
  expenseCategories: [{ id: 5, category_name: 'Office', cost_center: 'opex', items: [{ id: 9, item_name: 'Rent', coa_code: '6100', is_employee_expense: false, is_branch_expense: true, is_active: true }, { id: 10, item_name: 'Laptops', coa_code: null, is_employee_expense: true, is_branch_expense: false, is_active: false }] }],
  fixedAssets: [{ id: 11, asset_name: 'Desk', is_employee_asset: true, is_branch_asset: false, is_active: true }],
  branches: [{ id: 12, branch_name: 'Tanta', location: 'Gharbia', start_date: '2026-05-01T00:00:00', category: 'B', is_active: true, category_history: [{ id: 1, category: 'A', effective_from: '2026-01-01', changed_by: 'Mona' }] }],
  costCenters: [{ value: 'opex', label: 'OPEX' }], defaultLeasingProducts: [], customerCreditWeights: {}, customerCreditKpis: [],
}
const openSettings = () => openPage('CompanySettings/Index.vue', { props: SETTINGS })
const settingsTab = async (w, label) => { await w.findAll('.subtabs button').find((b) => b.text() === label).trigger('click') }
// one rule of the page's own styles, by its selector
const scopedRule = (file, selector) => {
  const css = fs.readFileSync(file, 'utf8').split('<style scoped>')[1]
  const at = css.indexOf(`\n${selector} {`)
  return at < 0 ? '' : css.slice(at, css.indexOf('}', at))
}

describe('the company settings in the ZAVERO design', () => {
  // a grid column is as wide as its widest child unless it may shrink: the branches table then widened the
  // whole page on a phone instead of scrolling inside its card
  it('lets a wide table scroll inside its card instead of widening the page', () => {
    expect(scopedRule('resources/js/Pages/CompanySettings/Index.vue', '.cg-tab')).toMatch(/grid-template-columns:\s*minmax\(0,\s*1fr\)/)
  })

  it('uses only labelled zv fields and paints nothing inline but bar widths, on every tab and while editing', async () => {
    const w = await openSettings()
    for (const label of ['Leasing Products', 'Manpower Structure', 'Costs & Expenses', 'Fixed Assets', 'Microfinance Branches', 'Credit Rating']) {
      await settingsTab(w, label)
      expect(notZvIn(w.element)).toEqual([])
      expect(unlabelled(w.element)).toEqual([])
      expect(painted(w.element)).toEqual([])
    }
    Object.assign(w.vm, { addingDept: true, addingBranchTitle: true, addingCat: true, addingAsset: true, addingBranch: true })
    w.vm.startEditDept(SETTINGS.departments[0]); w.vm.startEditItem(SETTINGS.expenseCategories[0].items[0]); w.vm.startEditBranch(SETTINGS.branches[0])
    w.vm.startAddItem(5); w.vm.startAddTitle(3)
    for (const label of ['Manpower Structure', 'Costs & Expenses', 'Fixed Assets', 'Microfinance Branches']) {
      await settingsTab(w, label)
      expect(notZvIn(w.element)).toEqual([])
      expect(unlabelled(w.element)).toEqual([])
    }
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head and switches the tabs with ZAVERO sub-tabs that say which one is on', async () => {
    const w = await openSettings()
    expect([w.find('.pagehead h2').text(), w.find('.pagehead .lead').text(), clean(w.find('.pagehead .actions button').text())]).toEqual(['Company Settings', 'Acme Leasing', '↻ Seed FRA Defaults'])
    expect(w.findAll('.subtabs button').map((b) => b.attributes('aria-pressed'))[0]).toBe('true')
    await settingsTab(w, 'Fixed Assets')
    expect(w.vm.activeTab).toBe('fixed-assets')
    expect(w.findAll('.subtabs button').find((b) => b.classes('on')).text()).toBe('Fixed Assets')
  })

  it('lists the products with labelled tools and the FRA ones marked', async () => {
    const w = await openSettings()
    const items = w.findAll('.cg-item')
    expect(items.map((i) => [clean(i.find('.cg-grow').text()), i.findAll('.cg-ic').map((b) => b.attributes('aria-label'))])).toEqual([
      ['Cars FRA', ['Edit Cars', 'Remove Cars']], ['Trucks', ['Edit Trucks', 'Remove Trucks']],
    ])
    expect(pick(items[0].find('.badge'), ['tone-blue'])).toEqual(['tone-blue'])
    await settingsTab(w, 'Consumer Finance')
    expect(w.find('.cg-empty').text()).toBe('No products yet.')
  })

  it('marks the employee and branch expenses and assets in violet and amber, and a stopped item struck through', async () => {
    const w = await openSettings()
    await settingsTab(w, 'Costs & Expenses')
    const rows = w.findAll('.cg-table tbody tr')
    expect(rows.map((r) => [r.findAll('td')[2].find('.badge').exists() && pick(r.findAll('td')[2].find('.badge'), ['tone-violet']), r.findAll('td')[3].find('.badge').exists() && pick(r.findAll('td')[3].find('.badge'), ['tone-amber'])])).toEqual([[false, ['tone-amber']], [['tone-violet'], false]])
    expect(rows[1].find('.cg-off').text()).toBe('Laptops')
    expect(w.vm.assetTypeBadge('employee')).toBe('badge cg-tone tone-violet')
    await settingsTab(w, 'Fixed Assets')
    expect(pick(w.find('.cg-table tbody td:nth-child(2) .badge'), ['tone-violet'])).toEqual(['tone-violet'])
    expect(pick(w.find('.cg-table tbody td:nth-child(4) span'), ['pos', 'mute'])).toEqual(['pos'])
  })

  it('opens a branch history with a button that says whether it is open', async () => {
    const w = await openSettings()
    await settingsTab(w, 'Microfinance Branches')
    const history = w.findAll('.cg-ic').find((b) => b.attributes('aria-label') === 'History of Tanta')
    expect(history.attributes('aria-expanded')).toBe('false')
    await history.trigger('click')
    expect(w.findAll('.cg-ic').find((b) => b.attributes('aria-label') === 'History of Tanta').attributes('aria-expanded')).toBe('true')
    expect(clean(w.find('.cg-history').text())).toContain('Effective: 2026-01-01')
  })

  it('chooses the weights product with buttons that say which one is chosen, the total green when it makes 100', async () => {
    const w = await openSettings()
    await settingsTab(w, 'Credit Rating')
    const products = () => w.findAll('.cg-products button').map((b) => [b.attributes('aria-pressed'), b.classes('btn-line')])
    expect(products().every(([p, line]) => p === 'false' && line)).toBe(true)
    await w.findAll('.cg-products button')[0].trigger('click')
    expect(products()[0]).toEqual(['true', false])
    expect(pick(w.find('.cg-total'), ['pos', 't-amber'])).toEqual([w.vm.weightTotalOk ? 'pos' : 't-amber'])
    const firstKey = w.vm.currentCriteria[0].key
    w.vm.productWeights[firstKey] = 999
    await nextTick()
    expect(pick(w.find('.cg-total'), ['pos', 't-amber'])).toEqual(['t-amber'])
    expect(w.findAll('.cg-table tbody .badge').map((b) => pick(b, ['tone-blue', 'tone-violet'])[0])).toContain('tone-blue')
  })
})

// ───────────────────────── projects ──────────────────────────────────────
const PROJECT = (id, name, status, o = {}) => ({ id, name, status, phase: null, description: null, task_done: 2, task_total: 5, start_date: '2026-01-01', end_date: '2026-06-30', total_cost: 0, currency: 'USD', ...o })
const PROJECTS = [
  PROJECT(1, 'Due Diligence', 'in_progress', { phase: 'Phase 1', description: 'Review the books', total_cost: 12000 }),
  PROJECT(2, 'Licensing', 'on_hold'), PROJECT(3, 'Launch', 'completed', { task_done: 5 }), PROJECT(4, 'Old idea', 'cancelled', { task_total: 0, task_done: 0 }), PROJECT(5, 'Next year', 'not_started'),
]
const openProjects = (projects = PROJECTS) => openPage('Projects/Index.vue', { props: { company: { id: 4, name: 'Acme' }, projects, companyUsers: [{ id: 1, name: 'Mona Ali' }], costRates: [] } })

describe('the projects list in the ZAVERO design', () => {
  it('paints nothing inline but bar widths, with labelled fields in every dialog', async () => {
    const w = await openProjects()
    expect(painted(w.element)).toEqual([])
    for (const open of [() => w.vm.openCreateModal(), () => w.vm.openCostRatesModal(), () => w.vm.confirmDelete(PROJECTS[0])]) {
      open()
      await nextTick()
      const d = [...document.body.querySelectorAll('[role="dialog"]')].pop()
      expect(notZvIn(d)).toEqual([])
      expect(unlabelled(d)).toEqual([])
      expect(painted(d)).toEqual([])
      w.vm.showProjectModal = false; w.vm.showCostRatesModal = false; w.vm.deleteTarget = null
      await nextTick()
    }
    expect(w.problems).toEqual([])
  })

  it('shows each project in a card in the tone of its status, with its task progress and cost', async () => {
    const w = await openProjects()
    const cards = w.findAll('.wk-project')
    expect(cards.map((c) => [c.find('h3').text(), pick(c, TONES), clean(c.find('.wk-status').text()), pick(c.find('.wk-status'), ['wk-tag', 'wk-flat'])])).toEqual([
      ['Due Diligence', ['tone-blue'], 'In Progress', ['wk-tag']], ['Licensing', ['tone-amber'], 'On Hold', ['wk-tag']], ['Launch', ['tone-green'], 'Completed', ['wk-tag']],
      ['Old idea', ['tone-red'], 'Cancelled', ['wk-tag']], ['Next year', [], 'Not Started', ['wk-flat']],
    ])
    expect(cards.map((c) => c.find('.wk-meter span').attributes('style'))).toEqual(['width: 40%;', 'width: 40%;', 'width: 100%;', 'width: 0%;', 'width: 40%;'])
    expect(cards[0].find('.wk-meter').attributes('aria-label')).toBe('Tasks done in Due Diligence')
    expect(clean(cards[0].find('.wk-cost').text())).toContain('External Cost')
    expect(cards[1].find('.wk-cost').exists()).toBe(false)
    expect(cards[0].findAll('.wk-ic').map((b) => [b.attributes('aria-label'), b.classes('dng')])).toEqual([['Edit Due Diligence', false], ['Delete Due Diligence', true]])
  })

  it('has a ZAVERO page head with the cost rates and New Project, and an empty state', async () => {
    const w = await openProjects()
    expect(w.findAll('.pagehead .actions button').map((b) => [b.text(), b.classes('btn-line')])).toEqual([['💰 Cost Rates', true], ['+ New Project', false]])
    expect(w.find('.pagehead .lead').text()).toBe('5 projects')
    const none = await openProjects([])
    expect(clean(none.find('.empty strong').text())).toBe('No projects yet')
  })

  it('asks in a ZAVERO dialog before deleting a project', async () => {
    const w = await openProjects()
    await w.findAll('.wk-project')[2].find('.wk-ic.dng').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Project?')
    expect([...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete').classList.contains('btn-red')).toBe(true)
  })
})

// ───────────────────────── one project ───────────────────────────────────
const TASK = (id, order, name, status, priority, o = {}) => ({ id, order, name, status, priority, description: null, depends_on_task_id: null, progress_pct: 40, due_date: '2026-03-01', start_date: '2026-01-01', estimated_days: 5, total_hours: 6, assignees: [{ id: 1, name: 'Mona Ali' }], logs: [], ...o })
const ONE_PROJECT = {
  id: 1, name: 'Due Diligence', phase: 'Phase 1', status: 'in_progress', start_date: '2026-01-01', end_date: '2026-06-30', currency: 'USD',
  total_internal_cost: 3000, total_external_cost: 1200, total_project_cost: 4200,
  tasks: [TASK(1, 1, 'Collect files', 'completed', 'low', { progress_pct: 100, logs: [{ id: 3, user_name: 'Mona Ali', log_date: '2026-01-05', hours: 2, progress_pct: 50, notes: 'Started' }] }), TASK(2, 2, 'Review books', 'in_progress', 'high', { depends_on_task_id: 1 }), TASK(3, 3, 'Sign off', 'blocked', 'medium'), TASK(4, 4, 'Report', 'not_started', 'low')],
  expenses: [{ id: 9, category: 'legal', display_category: null, description: 'Lawyer', expense_date: '2026-02-01', amount: 1000, created_by_name: 'Mona Ali' }, { id: 10, category: 'maintenance', display_category: 'Repairs', description: 'Fix', expense_date: '2026-02-02', amount: 200, created_by_name: 'Omar' }],
}
const openProject = (project = ONE_PROJECT) => openPage('Projects/Show.vue', { props: { company: { id: 4, name: 'Acme' }, project, companyUsers: [{ id: 1, name: 'Mona Ali' }, { id: 2, name: 'Omar Said' }] } })

describe('one project in the ZAVERO design', () => {
  it('opens the time logs from anywhere on the task row, once per click, and not from its tools', async () => {
    const w = await openProject()
    const open = () => w.find('.wk-task-toggle').attributes('aria-expanded')
    await w.find('.wk-task-row .badge').trigger('click')
    expect(open()).toBe('true')
    await w.find('.wk-task-toggle').trigger('click')
    expect(open()).toBe('false')
    await w.find('.wk-tools').trigger('click')
    expect(open()).toBe('false')
  })

  it('uses labelled zv fields and paints nothing inline but bar widths, in both views and every dialog', async () => {
    const w = await openProject()
    expect(painted(w.element)).toEqual([])
    w.vm.viewMode = 'kanban'
    await nextTick()
    expect(painted(w.element)).toEqual([])
    for (const open of [() => { w.vm.showAddTaskModal = true }, () => w.vm.openLogModal(ONE_PROJECT.tasks[0]), () => { w.vm.showExpenseModal = true }]) {
      open()
      await nextTick()
      const d = [...document.body.querySelectorAll('[role="dialog"]')].pop()
      expect(notZvIn(d)).toEqual([])
      expect(unlabelled(d)).toEqual([])
      expect(painted(d)).toEqual([])
      w.vm.closeTaskModal(); w.vm.showLogModal = false; w.vm.showExpenseModal = false
      await nextTick()
    }
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head with the status, a segmented view switch and Add Task, and the figures in tiles', async () => {
    const w = await openProject()
    expect([w.find('.pagehead h2').text(), clean(w.find('.pagehead .wk-status').text()), pick(w.find('.pagehead .wk-status'), ['tone-blue'])]).toEqual(['Due Diligence', 'In Progress', ['tone-blue']])
    expect(w.findAll('.pagehead .seg button').map((b) => [b.text(), b.attributes('aria-pressed'), b.classes('btn-line')])).toEqual([['List', 'true', false], ['Kanban', 'false', true]])
    expect(w.findAll('.wk-tiles .tile b').map((b) => b.text())).toEqual(['4', '1', expect.any(String), expect.any(String), expect.any(String)])
    expect(w.find('.wk-big').attributes('role')).toBe('progressbar')
  })

  it('lists the tasks: the status dot, priority and status badges in their tones, a toggle that says whether the logs are open', async () => {
    const w = await openProject()
    const rows = w.findAll('.wk-task')
    expect(rows.map((r) => [pick(r.find('.wk-dot'), TONES), r.findAll('.wk-status').map((b) => pick(b, [...TONES, 'wk-flat']))])).toEqual([
      [['tone-green'], [['wk-flat'], ['tone-green']]], [['tone-blue'], [['tone-red'], ['tone-blue']]], [['tone-red'], [['tone-amber'], ['tone-red']]], [[], [['wk-flat'], ['wk-flat']]],
    ])
    const toggle = rows[0].find('.wk-task-toggle')
    expect([toggle.attributes('aria-expanded'), toggle.attributes('aria-label')]).toEqual(['false', 'Time logs of Collect files'])
    await toggle.trigger('click')
    expect(w.findAll('.wk-task')[0].find('.wk-task-toggle').attributes('aria-expanded')).toBe('true')
    expect(clean(w.findAll('.wk-task')[0].find('.wk-logs li').text())).toContain('Mona Ali')
    expect(rows[1].findAll('.wk-tools button').map((b) => b.attributes('aria-label'))).toEqual(['Log time on Review books', 'Edit Review books', 'Delete Review books'])
  })

  it('shows the kanban columns headed in the tone of their status', async () => {
    const w = await openProject()
    await w.findAll('.pagehead .seg button')[1].trigger('click')
    expect(w.findAll('.wk-col').map((c) => [c.find('.wk-col-head strong').text(), pick(c, TONES), c.findAll('.wk-kcard').length])).toEqual([
      ['Not Started', [], 1], ['In Progress', ['tone-blue'], 1], ['Blocked', ['tone-red'], 1], ['Completed', ['tone-green'], 1],
    ])
  })

  it('lists the external expenses in a ZAVERO table, each category in its tone or grey', async () => {
    const w = await openProject()
    const rows = w.findAll('.tw tbody tr')
    expect(rows.map((r) => [clean(r.find('.badge').text()), pick(r.find('.badge'), [...TONES, 'wk-flat'])])).toEqual([['legal', ['tone-red']], ['Repairs', ['wk-flat']]])
    expect(w.find('.tw tfoot tr').classes()).toContain('tot')
    expect(w.vm.expenseCategoryClass('accounting')).toBe('wk-tag wk-orange')
  })

  it('assigns a task with buttons that say who is chosen', async () => {
    const w = await openProject()
    w.vm.showAddTaskModal = true
    await nextTick()
    const people = () => [...dialog().querySelectorAll('.wk-assign button')].map((b) => [b.getAttribute('aria-pressed'), b.classList.contains('btn-line')])
    expect(people()).toEqual([['false', true], ['false', true]])
    dialog().querySelectorAll('.wk-assign button')[1].click()
    await nextTick()
    expect(people()).toEqual([['false', true], ['true', false]])
  })
})

// ───────────────────────── my tasks ──────────────────────────────────────
const MY = (id, o = {}) => ({ id, title: `Task ${id}`, description: '', priority: 'medium', status: 'not_started', company_id: 1, company_name: null, expected_start_date: null, expected_duration_days: null, expected_end_date: null, actual_start_date: null, actual_duration_days: null, actual_end_date: null, reminder_enabled: true, completion_notes: '', is_overdue: false, is_due_today: false, delay_days: null, ...o })
const MY_TASKS = [
  MY(1, { title: 'Prepare budget', status: 'in_progress', priority: 'high', expected_end_date: '2026-03-01', delay_days: 3 }),
  MY(2, { title: 'Send report', status: 'completed', priority: 'low', actual_end_date: '2026-02-01' }),
  MY(3, { title: 'Chase client', is_overdue: true, expected_end_date: '2026-01-10' }),
  MY(4, { title: 'Call bank', is_due_today: true, expected_end_date: '2026-11-28', company_name: 'Acme' }),
]
const openTasks = (tasks = MY_TASKS) => openPage('Tasks/Index.vue', { props: { tasks, companies: [{ id: 1, name: 'Acme' }], counts: { total: 4, in_progress: 1, completed: 1, overdue: 1, due_today: 1 } } })

describe('my tasks in the ZAVERO design', () => {
  it('shows why a save failed next to the buttons, outside the form that scrolls', async () => {
    const w = await openTasks()
    w.vm.openModal()
    await tick()
    w.vm.errors.form = 'The task could not be saved. Please try again.'
    await tick()
    const error = document.querySelector('.zv-modal [role=alert]')
    expect(error.textContent).toContain('could not be saved')
    expect(error.closest('.zv-modal-body')).toBe(null)
    expect(error.closest('.acts')).not.toBe(null)
  })

  it('uses labelled zv fields and paints nothing inline, also in its dialogs', async () => {
    const w = await openTasks()
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.openModal(MY_TASKS[0])
    await nextTick()
    expect(notZvIn(dialog())).toEqual([])
    expect(unlabelled(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('counts the tasks in cards that filter and say which one is on, each count in its tone', async () => {
    const w = await openTasks()
    const cards = () => w.findAll('.tk-card').map((c) => [clean(c.find('.tk-card-label').text()), pick(c, TONES), c.attributes('aria-pressed')])
    expect(cards()).toEqual([['Total', [], 'true'], ['In Progress', ['tone-blue'], 'false'], ['Completed', ['tone-green'], 'false'], ['Overdue', ['tone-red'], 'false'], ['Due Today', ['tone-amber'], 'false']])
    await w.findAll('.tk-card')[3].trigger('click')
    expect(w.vm.filterStatus).toBe('overdue')
    expect(cards()[3][2]).toBe('true')
    expect(w.findAll('.tk-filters .seg')[0].findAll('button').map((b) => b.attributes('aria-pressed'))).toEqual(['false', 'false', 'false', 'false', 'true'])
  })

  it('shows each task: an overdue one framed red, one due today amber, the badges in their tones, a labelled status circle', async () => {
    const w = await openTasks()
    const cards = w.findAll('.tk-task')
    expect(cards.map((c) => pick(c, ['tone-red', 'tone-amber']))).toEqual([[], [], ['tone-red'], ['tone-amber']])
    expect(cards.map((c) => c.findAll('.tk-badges .badge').map((b) => pick(b, [...TONES, 'tk-flat'])))).toEqual([
      [['tone-red'], ['tone-blue']], [['tone-green'], ['tone-green']], [['tone-amber'], ['tk-flat']], [['tone-amber'], ['tk-flat']],
    ])
    expect(cards.map((c) => c.find('.tk-circle').classes().filter((k) => k.startsWith('tk-') && k !== 'tk-circle'))).toEqual([['tk-going'], ['tk-done'], [], []])
    expect(cards[0].find('.tk-circle').attributes('aria-label')).toBe('Move Prepare budget to the next status')
    expect(cards[1].find('.tk-struck').exists()).toBe(true)
    expect(pick(cards[2].find('.tk-meta span'), ['neg', 't-amber'])).toEqual(['neg'])
    expect(pick(cards[0].findAll('.tk-meta span').at(-1), ['neg', 'pos'])).toEqual(['neg'])
  })

  it('asks in a ZAVERO dialog before deleting a task', async () => {
    const w = await openTasks()
    await w.findAll('.tk-task')[1].find('.tk-ic.dng').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete this task?')
    expect([...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete').classList.contains('btn-red')).toBe(true)
  })

  it('says in the dialog how far a task is behind, and turns the reminder on and off with a switch', async () => {
    const w = await openTasks()
    w.vm.openModal(MY_TASKS[0])
    Object.assign(w.vm.form, { expected_end_date: '2026-03-01', actual_end_date: '2026-03-04' })
    await nextTick()
    const delay = [...dialog().querySelectorAll('.tk-set p')].find((p) => p.textContent.includes('schedule'))
    expect([delay?.textContent.trim(), delay && [...delay.classList].includes('neg')]).toEqual(['⚠️ 3 day(s) behind schedule', true])
    expect(dialog().querySelector('#tk-reminder').getAttribute('role')).toBe('switch')
  })
})

// ───────────────────────── the profile ───────────────────────────────────
describe('the profile in the ZAVERO design', () => {
  beforeEach(() => { inertia.page.props.auth = { user: { id: 1, name: 'Mona Ali', email: 'mona@test.test', email_verified_at: null, role: 'company_admin', is_super_admin: false, company_id: 4 } } })

  it('shows the three forms in ZAVERO cards with labelled zv fields, ZAVERO Save buttons and nothing painted inline', async () => {
    const w = await openPage('Profile/Edit.vue', { props: { mustVerifyEmail: true, status: null } })
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.findAll('.card h3').map((h) => h.text())).toEqual(['Profile Information', 'Update Password', 'Delete Account'])
    expect(w.findAll('button[type=submit]').map((b) => [b.text(), b.classes('btn')])).toEqual([['Save', true], ['Save', true]])
    expect(w.find('.note.warn').text()).toContain('Your email address is unverified.')
    expect(w.problems).toEqual([])
  })

  it('marks a refused field invalid and says Saved. in a status line', async () => {
    const w = await openPage('Profile/Partials/UpdatePasswordForm.vue')
    const form = w.vm.form
    form.errors = { current_password: 'Wrong password.' }
    form.recentlySuccessful = true
    await nextTick()
    expect([w.find('#current_password').attributes('aria-invalid'), w.find('#current_password-error').text()]).toEqual(['true', 'Wrong password.'])
    expect([w.find('[role=status]').text(), w.find('[role=status]').classes('pos')]).toEqual(['Saved.', true])
  })

  it('asks for the password in a ZAVERO dialog before deleting the account', async () => {
    const w = await openPage('Profile/Partials/DeleteUserForm.vue')
    await w.find('button.btn-red').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Are you sure you want to delete your account?')
    expect(unlabelled(dialog())).toEqual([])
    expect([...dialog().querySelectorAll('button')].map((b) => [b.textContent.trim(), b.classList.contains('btn-red')])).toContainEqual(['Delete Account', true])
  })

  // the dialog puts the focus on its first control (the close button) unless the page already put it inside
  it('puts the cursor in the password box when the dialog opens, so Enter deletes the account', async () => {
    const w = await openPage('Profile/Partials/DeleteUserForm.vue')
    await w.find('button.btn-red').trigger('click')
    await tick()
    expect(document.activeElement.id).toBe('delete-password')
    expect(w.vm.confirmingUserDeletion).toBe(true)
  })
})

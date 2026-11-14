// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the status dots in the study menu
//  Location: tests/js/navigation/StatusDots.test.js
//
//  The four states (project rule):
//     green  = calculated and up to date
//     amber  = was calculated, but something changed - calculate again
//     blue   = saved, not calculated yet
//     grey   = not started
//  Single tabs show no dot for "not started"; the dropdown lists show a grey dot.
// ════════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import NavTab from '@/Components/Study/NavTab.vue'
import NavDropdown from '@/Components/Study/NavDropdown.vue'
import StudyNav from '@/Components/Study/StudyNav.vue'

// The four states as the server sends them (StudySectionStatus::forStudy).
const S = {
  notStarted: { is_saved: false, is_calculated: false, needs_recalculation: false },
  saved:      { is_saved: true,  is_calculated: false, needs_recalculation: false },
  calculated: { is_saved: true,  is_calculated: true,  needs_recalculation: false },
  stale:      { is_saved: true,  is_calculated: true,  needs_recalculation: true },
  staleUncalculated: { is_saved: true, is_calculated: false, needs_recalculation: true },
}

const dotOf = (wrapper) => {
  const dot = wrapper.find('.status-dot')
  if (!dot.exists()) return null
  const m = dot.classes().join(' ').match(/status-dot--(green|amber|blue|empty)/)
  return m ? m[1] : null
}

// ───────────────────────────────────────────────────────────────────
describe('a single tab (NavTab)', () => {
  const tab = (status) => mount(NavTab, { props: { label: 'Manpower', href: '/x', status } })

  it('shows no dot when the server sent no status at all', () => {
    expect(dotOf(tab(null))).toBeNull()
  })
  it('shows no dot for a section that was not started', () => {
    expect(dotOf(tab(S.notStarted))).toBeNull()
  })
  it('shows a BLUE dot when saved but not calculated', () => {
    expect(dotOf(tab(S.saved))).toBe('blue')
  })
  it('shows a GREEN dot when calculated and up to date', () => {
    expect(dotOf(tab(S.calculated))).toBe('green')
  })
  it('shows an AMBER dot when it was calculated but is now stale', () => {
    expect(dotOf(tab(S.stale))).toBe('amber')
  })
  it('shows an AMBER dot when saved, then marked stale before the first calculation', () => {
    expect(dotOf(tab(S.staleUncalculated))).toBe('amber')
  })
  it('a stale section is never green, even though it was calculated', () => {
    expect(dotOf(tab(S.stale))).not.toBe('green')
  })

  it('explains each dot in words when the mouse rests on it', () => {
    const title = (s) => tab(s).find('.status-dot').attributes('title')
    expect(title(S.calculated)).toMatch(/calculated/i)
    expect(title(S.stale)).toMatch(/recalculation/i)
    expect(title(S.saved)).toMatch(/saved/i)
  })

  it('shows the label and links to the address it was given', () => {
    const w = tab(S.calculated)
    expect(w.text()).toContain('Manpower')
    expect(w.find('a').attributes('href')).toBe('/x')
  })
  it('without an address it is a button, not a link', () => {
    const w = mount(NavTab, { props: { label: 'Soon' } })
    expect(w.find('button').exists()).toBe(true)
    expect(w.find('a').exists()).toBe(false)
  })
  it('the active tab is marked active', () => {
    expect(mount(NavTab, { props: { label: 'A', href: '/a', active: true } }).find('a').classes()).toContain('nav-tab--active')
    expect(mount(NavTab, { props: { label: 'A', href: '/a' } }).find('a').classes()).not.toContain('nav-tab--active')
  })
})

// ───────────────────────────────────────────────────────────────────
describe('a dropdown tab (NavDropdown): the dot on the button', () => {
  const item = (key, status) => ({ key, label: key, href: `/${key}`, status })
  const drop = (items) => mount(NavDropdown, { props: { label: 'Sales Projections', items }, attachTo: document.body })
  const triggerDot = (w) => dotOf(w.find('button.nav-tab'))

  it('has no dot when nothing is started', () => {
    expect(triggerDot(drop([item('a', S.notStarted), item('b', null)]))).toBeNull()
  })
  it('has no dot when there are no items', () => {
    expect(triggerDot(drop([]))).toBeNull()
  })
  it('is BLUE when something is saved but not everything is calculated', () => {
    expect(triggerDot(drop([item('a', S.saved), item('b', S.notStarted)]))).toBe('blue')
  })
  it('is GREEN only when every item is calculated and up to date', () => {
    expect(triggerDot(drop([item('a', S.calculated), item('b', S.calculated)]))).toBe('green')
  })
  it('is not green while one item is still not calculated', () => {
    expect(triggerDot(drop([item('a', S.calculated), item('b', S.saved)]))).not.toBe('green')
  })
  it('is AMBER as soon as ANY item is stale, even if the others are green', () => {
    expect(triggerDot(drop([item('a', S.calculated), item('b', S.stale)]))).toBe('amber')
  })
  it('amber wins over blue', () => {
    expect(triggerDot(drop([item('a', S.saved), item('b', S.stale)]))).toBe('amber')
  })
})

describe('a dropdown tab (NavDropdown): the dots inside the list', () => {
  const open = async (items) => {
    const w = mount(NavDropdown, { props: { label: 'Fixed Assets', items }, attachTo: document.body })
    await w.find('button.nav-tab').trigger('click')
    return w
  }
  const rows = (w) => w.findAll('a.dropdown-item')
  const rowDot = (row) => dotOf(row)

  it('the list is closed until the button is clicked', () => {
    const w = mount(NavDropdown, { props: { label: 'X', items: [{ key: 'a', label: 'A', href: '/a', status: null }] }, attachTo: document.body })
    expect(w.findAll('a.dropdown-item')).toHaveLength(0)
  })

  it('one dot colour per item: green / amber / blue / grey', async () => {
    const w = await open([
      { key: 'g', label: 'Green one', href: '/g', status: S.calculated },
      { key: 'a', label: 'Amber one', href: '/a', status: S.stale },
      { key: 'b', label: 'Blue one',  href: '/b', status: S.saved },
      { key: 'n', label: 'Grey one',  href: '/n', status: S.notStarted },
      { key: 'x', label: 'No status', href: '/x', status: null },
    ])
    expect(rows(w).map(rowDot)).toEqual(['green', 'amber', 'blue', 'empty', 'empty'])
  })

  it('an item that was calculated and is now stale also shows a "recalc" badge', async () => {
    const w = await open([
      { key: 'a', label: 'Stale', href: '/a', status: S.stale },
      { key: 'g', label: 'Fine',  href: '/g', status: S.calculated },
    ])
    expect(rows(w)[0].find('.stale-badge').exists()).toBe(true)
    expect(rows(w)[1].find('.stale-badge').exists()).toBe(false)
  })

  it('a green or blue item has no "recalc" badge', async () => {
    const w = await open([
      { key: 'g', label: 'G', href: '/g', status: S.calculated },
      { key: 'b', label: 'B', href: '/b', status: S.saved },
    ])
    expect(w.findAll('.stale-badge')).toHaveLength(0)
  })

  it('the current page is highlighted in the list', async () => {
    const w = mount(NavDropdown, { props: { label: 'X', currentPage: 'b', items: [
      { key: 'a', label: 'A', href: '/a', status: null }, { key: 'b', label: 'B', href: '/b', status: null },
    ] }, attachTo: document.body })
    await w.find('button.nav-tab').trigger('click')
    expect(rows(w).map((r) => r.classes().includes('dropdown-item--active'))).toEqual([false, true])
  })

  it('clicking outside closes the list', async () => {
    const w = await open([{ key: 'a', label: 'A', href: '/a', status: null }])
    expect(rows(w)).toHaveLength(1)
    document.body.click()
    await w.vm.$nextTick()
    expect(rows(w)).toHaveLength(0)
  })

  it('clicking the button again closes the list', async () => {
    const w = await open([{ key: 'a', label: 'A', href: '/a', status: null }])
    await w.find('button.nav-tab').trigger('click')
    expect(rows(w)).toHaveLength(0)
  })
})

// ───────────────────────────────────────────────────────────────────
describe('the whole study menu (StudyNav) reads the right status for each tab', () => {
  const nav = (statuses, streams = ['leasing', 'micro_finance']) =>
    mount(StudyNav, { props: { companyId: 7, studyId: 9, streams, statuses }, attachTo: document.body })

  const tabByText = (w, text) => w.findAll('.nav-tab, a, button').find((el) => el.text().trim().startsWith(text))

  it('Study Information, General Assumptions, Manpower, Expenses each show their own dot', () => {
    const w = nav({
      setup: S.calculated, general_assumptions: S.stale, manpower: S.saved, expenses: S.notStarted,
    })
    expect(dotOf(tabByText(w, 'Study Information'))).toBe('green')
    expect(dotOf(tabByText(w, 'General Assumptions'))).toBe('amber')
    expect(dotOf(tabByText(w, 'Manpower'))).toBe('blue')
    expect(dotOf(tabByText(w, 'Expenses'))).toBeNull()
  })

  it('Financial Results reads the "financial_results" status', () => {
    const w = nav({ financial_results: S.calculated })
    expect(dotOf(tabByText(w, 'Financial Results'))).toBe('green')
  })

  it('Opening Balance shows a small blue dot once it is saved, nothing before', () => {
    const before = nav({ opening_balance: S.notStarted })
    const after = nav({ opening_balance: S.saved })
    const link = (w) => w.find('a.nav-tab-secondary')
    expect(link(before).find('.status-dot').exists()).toBe(false)
    expect(link(after).find('.status-dot--blue').exists()).toBe(true)
  })

  it('the Sales Projections button turns amber when General Assumptions made a stream stale', () => {
    const w = nav({ leasing: S.stale, micro_finance: S.calculated })
    expect(dotOf(tabByText(w, 'Sales Projections'))).toBe('amber')
  })

  it('the Sales Projections button is green when every active stream is calculated', () => {
    const w = nav({ leasing: S.calculated, micro_finance: S.calculated })
    expect(dotOf(tabByText(w, 'Sales Projections'))).toBe('green')
  })

  it('a stream the company does not use has no say in the Sales Projections colour', () => {
    // Sukuk is stale in the database but this company only uses Leasing.
    const w = nav({ leasing: S.calculated, sukuk: S.stale }, ['leasing'])
    expect(dotOf(tabByText(w, 'Sales Projections'))).toBe('green')
  })

  it('the Fixed Assets button follows its sub-pages', () => {
    const w = nav({ fixed_assets_general: S.calculated, fixed_assets_per_employee: S.calculated }, ['leasing'])
    expect(dotOf(tabByText(w, 'Fixed Assets'))).toBe('green')
  })

  it('with no statuses at all (a brand new study) no tab shows a dot', () => {
    const w = nav({})
    expect(w.findAll('.status-dot')).toHaveLength(0)
  })
})

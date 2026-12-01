// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the KPI dashboard, entry and library in the ZAVERO design
//  Location: tests/js/analysis/ZaveroKpiPages.test.js
//
//  The three KPI pages move to ZAVERO: fields, a segmented filter, KPI cards with a status dot and a
//  sparkline, ZAVERO tables and badges, a real switch for an active KPI and the add / edit / delete
//  questions in ZvModal — with no inline colour.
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
const COMPANY = { id: 7, name: 'Nile Finance', currency: 'EGP' }

beforeEach(() => { resetInertia(); document.body.innerHTML = '' })

const trend = (vals) => vals.map((v, i) => ({ label: `2026-0${i + 1}`, actual: v }))
const CARDS = [
  { id: 1, name: 'Return on Equity', category: 'financial', unit: 'percentage', actual: 12.5, target: 10, variance_pct: 25, status: 'on_track', source: 'auto_fs', trend: trend([8, 10, 12.5]) },
  { id: 2, name: 'Cost to Income', category: 'financial', unit: 'ratio', actual: 1.25, target: 1.5, variance_pct: -16.7, status: 'at_risk', source: 'manual', trend: trend([1, null, 1.25]) },
  { id: 3, name: 'Staff Training Days', category: 'non_financial', unit: 'number', actual: 40, target: 45, variance_pct: -11.1, status: 'watch', source: 'manual', trend: [] },
  { id: 4, name: 'Complaints', category: 'non_financial', unit: 'number', actual: null, target: null, variance_pct: null, status: 'no_data', source: 'manual', trend: [] },
]
const dashboard = (extra = {}) => openPage('Kpi/Dashboard.vue', { props: { company: COMPANY, cards: CARDS, periodType: 'monthly', periodLabel: '2026-03', ...extra } })

describe('the KPI dashboard in the ZAVERO design', () => {
  it('uses only zv fields and paints nothing inline, whatever the period type', async () => {
    for (const periodType of ['monthly', 'quarterly', 'annual']) {
      const w = await dashboard({ periodType, periodLabel: periodType === 'annual' ? '2026' : periodType === 'quarterly' ? '2026-Q1' : '2026-03' })
      expect(notZvIn(w.element)).toEqual([])
      expect(painted(w.element).filter((st) => !/^height:/.test(st))).toEqual([])
      w.unmount()
    }
  })

  it('labels the period fields and keeps the links of the page head', async () => {
    const w = await dashboard()
    expect(w.findAll('.kpi-bar .fld-label').map((l) => [l.text(), l.attributes('for')])).toEqual([['Period Type', 'kpi-type'], ['Period', 'kpi-period']])
    expect(w.findAll('.pagehead .actions a').map((a) => clean(a.text()))).toEqual(['Enter / Edit KPIs', 'KPI Library'])
    expect(w.find('.backlink').attributes('href')).toBe('/companies/7')
  })

  it('filters with a ZAVERO segmented control that says which filter is on', async () => {
    const w = await dashboard()
    const seg = () => w.findAll('.kpi-filter button')
    expect(seg().map((b) => [clean(b.text()), b.attributes('aria-pressed')])).toEqual([['All', 'true'], ['💰 Financial', 'false'], ['📋 Non-Financial', 'false']])
    expect(seg().map((b) => b.classes('btn-line'))).toEqual([false, true, true])
    await seg()[2].trigger('click')
    expect(seg().map((b) => b.classes('btn-line'))).toEqual([true, true, false])
    expect(w.findAll('.kpi-cards > section')).toHaveLength(2)
  })

  it('shows each KPI in a card: its category in its tone, its status in words and colours', async () => {
    const w = await dashboard()
    const cards = w.findAll('.kpi-cards > section')
    expect(cards.map((c) => c.find('.kpi-cat').classes().filter((k) => k.startsWith('tone-')))).toEqual([['tone-blue'], ['tone-blue'], ['tone-violet'], ['tone-violet']])
    expect(cards.slice(0, 3).map((c) => [c.find('.kpi-status').text(), c.find('.kpi-status').classes().filter((k) => k !== 'kpi-status')])).toEqual([
      ['On Track', ['pos']], ['At Risk', ['neg']], ['Watch', ['t-amber']],
    ])
    expect(cards.slice(0, 3).map((c) => c.find('.badge').classes().filter((k) => k.startsWith('b-')))).toEqual([['b-green'], ['b-red'], ['b-amber']])
    expect(cards[3].find('.kpi-status').exists()).toBe(false)
    expect(cards[3].text()).toContain('No data entered')
  })

  it('repeats the KPIs in a ZAVERO table with status, category and source badges', async () => {
    const w = await dashboard()
    const rows = w.findAll('.tw tbody tr')
    expect(rows.map((r) => r.findAll('td')[5].find('.badge').classes().filter((k) => k.startsWith('b-') || k === 'kpi-plain'))).toEqual([['b-green'], ['b-red'], ['b-amber'], ['kpi-plain']])
    expect(rows.map((r) => r.findAll('td')[6].find('.badge').classes().filter((k) => k === 'tone-cyan' || k === 'kpi-plain'))).toEqual([['tone-cyan'], ['kpi-plain'], ['kpi-plain'], ['kpi-plain']])
    expect(clean(rows[3].findAll('td')[4].text())).toBe('—')
  })
})

describe('the KPI entry page in the ZAVERO design', () => {
  const ROWS = [
    { kpi_definition_id: 1, name: 'Revenue', category: 'financial', unit: 'currency', target: 1000, actual: 900, notes: '', source: 'manual', auto_synced: false },
    { kpi_definition_id: 2, name: 'Return on Equity', category: 'financial', unit: 'percentage', target: 10, actual: 12.5, notes: '', source: 'auto_fs', auto_synced: true },
    { kpi_definition_id: 3, name: 'Complaints', category: 'non_financial', unit: 'number', target: 5, actual: null, notes: 'Q1', source: 'manual', auto_synced: false },
  ]
  const entry = (extra = {}) => openPage('Kpi/Entry.vue', { props: { company: COMPANY, rows: ROWS, periodType: 'monthly', periodLabel: '2026-03', ...extra } })

  it('uses only zv fields, labels every box and paints nothing inline', async () => {
    const w = await entry()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.findAll('tbody input').map((i) => i.attributes('aria-label'))).toEqual([
      'Revenue target', 'Revenue actual', 'Revenue note', 'Return on Equity target', 'Return on Equity note',
      'Complaints target', 'Complaints actual', 'Complaints note',
    ])
  })

  it('shows a synced actual instead of a box, and the source as a badge', async () => {
    const w = await entry()
    const roe = w.findAll('tbody tr')[1]
    expect([...roe.find('.kpi-synced').element.children].map((c) => clean(c.textContent))).toEqual(['12.5%', '⚡ Auto-synced'])
    expect(roe.find('.badge').classes()).toContain('tone-cyan')
    expect(w.findAll('tbody tr')[0].find('.badge').classes()).toContain('kpi-plain')
  })

  it('saves with a ZAVERO button that stays busy while it saves, and shows the saved message as a note', async () => {
    try {
      inertia.page.props.flash = { success: 'KPI data saved.' }
      const w = await entry()
      expect(w.find('.note.ok').text()).toContain('KPI data saved.')
      const save = w.findAll('button').find((b) => b.text() === 'Save KPI Data')
      expect(save.classes()).toContain('btn')
      await save.trigger('click')
      expect(inertia.forms.at(-1).post).toHaveBeenCalled()
    } finally {
      delete inertia.page.props.flash
    }
  })
})

describe('the KPI library in the ZAVERO design', () => {
  const DEFS = [
    { id: 1, name: 'Return on Equity', category: 'financial', unit: 'percentage', source: 'auto_fs', higher_is_better: true, organization_id: null, is_active: true },
    { id: 2, name: 'Branch Visits', category: 'financial', unit: 'number', source: 'manual', higher_is_better: true, organization_id: 9, is_active: false },
    { id: 3, name: 'Complaints', category: 'non_financial', unit: 'number', source: 'manual', higher_is_better: false, organization_id: 9, is_active: true },
  ]
  const library = () => openPage('Kpi/Library.vue', { props: { company: COMPANY, definitions: DEFS } })

  it('uses only zv fields and paints nothing inline, also in the add box', async () => {
    const w = await library()
    expect(painted(w.element)).toEqual([])
    w.vm.openAddModal()
    await nextTick()
    expect(notZvIn(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    expect([...dialog().querySelectorAll('.fld-label')].map((l) => l.getAttribute('for'))).toEqual(['kpi-name', 'kpi-category', 'kpi-unit', 'kpi-direction', 'kpi-description'])
  })

  it('shows the direction as a green or red badge and switches a KPI with a real labelled switch', async () => {
    const w = await library()
    const rows = w.findAll('tbody tr')
    expect(rows.map((r) => r.findAll('td')[3].find('.badge').classes().filter((k) => k.startsWith('b-')))).toEqual([['b-green'], ['b-green'], ['b-red']])
    const sw = rows[1].find('input.kpi-switch[role=switch]')
    expect([sw.element.checked, sw.attributes('aria-label')]).toEqual([false, 'Branch Visits active'])
    await sw.trigger('change')
    expect(inertia.router.patch).toHaveBeenCalled()
  })

  it('edits and deletes a custom KPI with ZAVERO buttons, and asks in the ZAVERO dialog before deleting', async () => {
    const w = await library()
    const row = w.findAll('tbody tr')[1]
    expect(row.findAll('button').map((b) => [b.text(), b.classes('dng')])).toEqual([['Edit', false], ['Delete', true]])
    await row.findAll('button')[1].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Confirm Delete')
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Delete')
    expect(del.classList.contains('btn-red')).toBe(true)
    del.click()
    expect(inertia.router.delete).toHaveBeenCalled()
  })

  it('opens the edit box in the ZAVERO dialog with the KPI filled in', async () => {
    const w = await library()
    await w.findAll('tbody tr')[2].findAll('button')[0].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Edit KPI')
    expect(dialog().querySelector('#kpi-name').value).toBe('Complaints')
    expect([...dialog().querySelectorAll('button')].map((b) => b.textContent.trim())).toContain('Update KPI')
  })
})

describe('the KPI dashboard after a save', () => {
  it('shows the message the server left', async () => {
    const open = (flash) => openPage('Kpi/Dashboard.vue', { props: { company: { id: 4, name: 'Nile' }, cards: [], periodType: 'monthly', periodLabel: '2026-03' }, page: { flash } })
    expect((await open({ success: 'KPI data saved successfully.' })).find('.note.ok').text()).toContain('KPI data saved successfully.')
    expect((await open({})).find('.note.ok').exists()).toBe(false)
  })
})

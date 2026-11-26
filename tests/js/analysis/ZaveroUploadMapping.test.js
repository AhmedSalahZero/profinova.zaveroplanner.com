// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the upload and mapping pages in the ZAVERO design
//  Location: tests/js/analysis/ZaveroUploadMapping.test.js
//
//  The Sales, Revenues, Expenses and Financial Statements upload pages, the Sales and Revenues field
//  mapping and the P&L mapping move to the ZAVERO shell: a page head with the module steps, cards, a
//  drop area, zv fields, badges, notes and the delete question in ZvModal, and no inline colours.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

// the inline colours of an element and everything in it
const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')
const dialogButton = (text) => [...dialog().querySelectorAll('button')].find((b) => b.textContent.replace(/\s+/g, ' ').trim() === text)
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const steps = (w) => w.findAll('.flow-steps li').map((li) => ({
  label: clean(li.text()).replace(/^[✓\d]\s*/, ''),
  link: li.find('a').exists() ? li.find('a').attributes('href') : null,
  current: li.attributes('aria-current') === 'step',
  done: li.classes('done'),
}))

beforeEach(() => { resetInertia(); resetHttp({ data: {} }); document.body.innerHTML = '' })
afterEach(() => vi.useRealTimers())

// ── the three upload pages with a history ──────────────────────────────────────
const UPLOADS = [
  { name: 'Sales', file: 'Sales/Upload.vue', done: 'completed', deletedNote: true, fileError: true, mapping: '/companies/4/sales/field-mappings' },
  { name: 'Revenues', file: 'Revenues/Upload.vue', done: 'done', deletedNote: true, fileError: true, mapping: '/companies/4/revenues/field-mappings' },
  { name: 'Expenses', file: 'ExpenseAnalysis/Upload.vue', done: 'completed', deletedNote: false, fileError: false, mapping: null },
]
const upload = (id, status, extra = {}) => ({ id, original_filename: `file${id}.xlsx`, period_from: '2026-01-01', period_to: '2026-03-31', row_count: 1250, status, date_format: 'DD/MM/YYYY', created_at: '2026-04-01', ...extra })
const xlsx = (name = 'data.xlsx', size = 2048) => new File([new Uint8Array(size)], name)

describe.each(UPLOADS)('the $name upload page in the ZAVERO design', (cfg) => {
  const open = (uploads = [upload(1, cfg.done), upload(2, 'failed', { row_count: 7 }), upload(3, 'processing')], page = {}) =>
    openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, uploads }, page })
  const pick = async (w, f = xlsx()) => { (w.vm.onDrop ?? w.vm.handleDrop)({ dataTransfer: { files: [f] } }); await nextTick() }

  it('uses only zv fields and paints nothing with an inline colour, with a file chosen and in the delete dialog', async () => {
    const w = await open()
    await pick(w)
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.confirmDelete(w.vm.uploadList[0])
    await flushPromises()
    expect(painted(dialog())).toEqual([])
  })

  it('marks the drop area while a file is dragged over it and shows the chosen file', async () => {
    const w = await open()
    const drop = () => w.find('.drop')
    await drop().trigger('dragover')
    expect(drop().classes()).toContain('over')
    await drop().trigger('dragleave')
    expect(drop().classes()).not.toContain('over')
    await pick(w, xlsx('loans-q1.xlsx'))
    expect(drop().text()).toContain('loans-q1.xlsx')
  })

  it('shows the state of each earlier upload as a ZAVERO badge', async () => {
    const w = await open()
    const badge = (status) => w.findAll('tbody .badge').find((b) => b.text() === status)
    expect(badge(cfg.done).classes()).toContain('b-green')
    expect(badge('failed').classes()).toContain('b-red')
    expect(badge('processing').classes()).toContain('b-amber')
    expect(w.findAll('thead th')).toHaveLength(w.findAll('tbody tr')[0].findAll('td').length)
  })

  it('asks in the ZAVERO dialog before it deletes; Cancel keeps the upload', async () => {
    const w = await open()
    const del = () => w.findAll('tbody tr')[0].find('button')
    await del().trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Upload?')
    expect(clean(dialog().textContent)).toContain('All 1,250 data rows will be permanently deleted.')
    dialogButton('Cancel').click()
    await flushPromises()
    expect(dialog()).toBeNull()
    expect(http.delete).not.toHaveBeenCalled()
    await del().trigger('click')
    dialogButton('Yes, Delete Everything').click()
    await flushPromises()
    expect(http.delete).toHaveBeenCalledTimes(1)
    expect(dialog()).toBeNull()
    expect(w.findAll('tbody tr')).toHaveLength(2)
    expect(w.find('.note.ok').exists()).toBe(cfg.deletedNote)
  })

  it('shows what the server said in ZAVERO notes', async () => {
    const w = await open([], { flash: { success: 'File imported.' }, errors: { file: 'The file is too large.' } })
    expect(w.find('.note.ok').text()).toContain('File imported.')
    expect(w.find('.note.bad').exists()).toBe(cfg.fileError)
    if (cfg.fileError) expect(w.find('.note.bad').text()).toContain('The file is too large.')
    inertia.page.props.flash = {}
    inertia.page.props.errors = {}
  })

  it('locks Upload until a file is chosen', async () => {
    const w = await open([])
    const submit = () => w.find('form button[type="submit"]')
    expect(submit().attributes('disabled')).toBeDefined()
    await pick(w)
    expect(submit().attributes('disabled')).toBeUndefined()
  })

  if (cfg.mapping) {
    it('shows the module steps: mapping done and a link, upload current, reports next', async () => {
      const w = await open([])
      expect(steps(w)).toEqual([
        { label: 'Field Mapping', link: cfg.mapping, current: false, done: true },
        { label: 'Upload Data', link: null, current: true, done: false },
        { label: 'Reports', link: null, current: false, done: false },
      ])
    })
  }
})

// ── the financial statement upload ─────────────────────────────────────────────
describe('the statement upload page in the ZAVERO design', () => {
  const S = { id: 1, label: 'Jan 2026', period_from: '2026-01-01', period_to: '2026-01-31' }
  const open = (extra = {}) => openPage('FinancialStatements/Upload.vue', { props: { company: { id: 4, name: 'Nile' }, statements: [S], hasData: true, ...extra } })

  it('asks for a first statement in a ZAVERO empty card when there is none', async () => {
    const w = await open({ hasData: false, statements: [] })
    expect(w.find('.empty').text()).toContain('No Statements Found')
    expect(w.find('.empty a.btn').attributes('href')).toBe('/companies/4/financial-statements/create')
    expect(w.find('.drop').exists()).toBe(false)
  })

  it('uses only zv fields and paints nothing with an inline colour, with the template, the errors and a file', async () => {
    const w = await open()
    w.vm.selectedStatementId = 1
    w.vm.errors = { period_from: 'Required', file: 'Bad file' }
    w.vm.onDrop({ dataTransfer: { files: [xlsx()] } })
    await nextTick()
    expect(notZvIn(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
  })

  it('offers the template of the chosen statement for download', async () => {
    const w = await open()
    expect(w.find('a[href*="download-template"]').exists()).toBe(false)
    w.vm.selectedStatementId = 1
    await nextTick()
    expect(w.find('a[href*="download-template"]').attributes('href')).toBe('/companies/4/financial-statements/download-template?statement_id=1')
  })

  it('marks a date the user still has to give, and says what is wrong with the file in a ZAVERO note', async () => {
    const w = await open()
    w.vm.errors = { period_to: 'Required', file: 'The sheet "Income" is missing.' }
    await nextTick()
    const to = w.findAll('input[type="date"]')[1]
    expect(to.classes()).toEqual(expect.arrayContaining(['inp', 'is-bad']))
    expect(to.element.closest('.fld').querySelector('small.neg').textContent).toBe('Required')
    expect(w.findAll('input[type="date"]')[0].classes()).not.toContain('is-bad')
    expect(w.find('.note.bad').text()).toContain('The sheet "Income" is missing.')
  })

  it('marks the drop area while dragging and once a file is chosen', async () => {
    const w = await open()
    const drop = () => w.find('.drop')
    await drop().trigger('dragover')
    expect(drop().classes()).toContain('over')
    w.vm.onDrop({ dataTransfer: { files: [xlsx('fs.xlsx')] } })
    await nextTick()
    expect(drop().classes()).not.toContain('over')
    expect(drop().classes()).toContain('is-set')
    expect(drop().text()).toContain('fs.xlsx')
  })

  it('locks Upload until a template and a file are chosen', async () => {
    const w = await open()
    const go = () => w.findAll('button').find((b) => clean(b.text()) === 'Upload & Import')
    expect(go().attributes('disabled')).toBeDefined()
    w.vm.selectedStatementId = 1
    w.vm.selectedFile = xlsx()
    await nextTick()
    expect(go().attributes('disabled')).toBeUndefined()
  })
})

// ── the field mapping pages ────────────────────────────────────────────────────
const F = (key, active = true) => ({ key, label: key, is_active: active })
const MAPPINGS = [
  { name: 'Sales', file: 'Sales/FieldMapping.vue', fields: [F('loan_amount'), F('branch'), F('sector', false)], badges: { loan_amount: 'Key', sector: null } },
  { name: 'Revenues', file: 'Revenues/FieldMapping.vue', fields: [F('interest_revenues_amount'), F('date'), F('notes', false)], badges: { interest_revenues_amount: 'Metric', date: 'Dimension', notes: null } },
]

describe.each(MAPPINGS)('the $name field mapping in the ZAVERO design', (cfg) => {
  const open = () => openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, fields: cfg.fields.map((f) => ({ ...f })) } })
  const field = (w, key) => w.findAll('button.fm-field').find((b) => b.text().includes(key))

  it('paints nothing with an inline colour', async () => {
    const w = await open()
    expect(painted(w.element)).toEqual([])
  })

  it('switches a field on and off with a button that says whether it is on', async () => {
    const w = await open()
    expect(field(w, cfg.fields[2].key).attributes('aria-pressed')).toBe('false')
    expect(field(w, cfg.fields[0].key).attributes('aria-pressed')).toBe('true')
    expect(field(w, cfg.fields[0].key).classes()).toContain('on')
    await field(w, cfg.fields[2].key).trigger('click')
    expect(field(w, cfg.fields[2].key).attributes('aria-pressed')).toBe('true')
    expect(w.find('.fm-count').text()).toBe('3 selected')
  })

  it('marks the key fields with ZAVERO badges', async () => {
    const w = await open()
    for (const [key, label] of Object.entries(cfg.badges)) {
      const badge = field(w, key).find('.badge')
      if (label) expect(badge.text()).toBe(label)
      else expect(badge.exists()).toBe(false)
    }
  })

  it('shows the module steps with mapping as the current one', async () => {
    const w = await open()
    expect(steps(w)).toEqual([
      { label: 'Field Mapping', link: null, current: true, done: false },
      { label: 'Upload Data', link: null, current: false, done: false },
      { label: 'Reports', link: null, current: false, done: false },
    ])
  })

  it('locks Save while it saves', async () => {
    const w = await open()
    const save = () => w.findAll('button').find((b) => clean(b.text()).startsWith('Sav'))
    expect(save().attributes('disabled')).toBeUndefined()
    w.vm.saving = true
    await nextTick()
    expect(clean(save().text())).toBe('Saving...')
    expect(save().attributes('disabled')).toBeDefined()
  })
})

// ── the P&L mapping ────────────────────────────────────────────────────────────
describe('the P&L mapping in the ZAVERO design', () => {
  const PL = { cogs: 'Cost of goods sold', opex: 'Operating expenses', da: 'Depreciation', interest: 'Interest', tax: 'Tax', other: 'Other' }
  const open = (mappings = { Salaries: 'opex' }) => openPage('Profitability/Mapping.vue', { props: { company: { id: 4, name: 'Nile' }, categories: ['Salaries', 'Rent'], mappings, plLines: PL } })
  const row = (w, cat) => w.findAll('.pl-row').find((r) => r.text().includes(cat))

  it('paints nothing with an inline colour', async () => {
    const w = await open()
    expect(painted(w.element)).toEqual([])
  })

  it('names each P&L line in its ZAVERO tone', async () => {
    const w = await open()
    expect(w.findAll('.pl-key').map((k) => [k.find('strong').text(), k.classes().find((c) => c.startsWith('tone-')) ?? ''])).toEqual([
      ['COGS', 'tone-red'], ['OpEx', 'tone-amber'], ['D&A', 'tone-violet'], ['Interest', 'tone-blue'], ['Tax', 'tone-cyan'], ['Other', ''],
    ])
  })

  it('marks the line of each category with a pressed pill in that tone, and a plain dot when it has none', async () => {
    const w = await open()
    const pressed = (cat) => row(w, cat).findAll('button[aria-pressed="true"]')
    expect(pressed('Salaries').map((b) => [b.text(), b.classes('tone-amber')])).toEqual([['OpEx', true]])
    expect(pressed('Rent')).toHaveLength(0)
    expect(row(w, 'Rent').find('.pl-dot').classes().some((c) => c.startsWith('tone-'))).toBe(false)
    await row(w, 'Rent').findAll('button').find((b) => b.text() === 'COGS').trigger('click')
    expect(pressed('Rent').map((b) => b.text())).toEqual(['COGS'])
    expect(row(w, 'Rent').find('.pl-dot').classes()).toContain('tone-red')
  })

  it('assigns every category from the bulk buttons', async () => {
    const w = await open()
    await w.findAll('.pl-bulk button').find((b) => clean(b.text()) === 'All → Tax').trigger('click')
    expect(w.vm.localMappings).toEqual({ Salaries: 'tax', Rent: 'tax' })
    expect(w.find('.pl-count').text()).toBe('0 unmapped')
  })

  it('says the mappings were saved in a ZAVERO note, and locks both Save buttons while it saves', async () => {
    const w = await open()
    await w.vm.saveAll()
    await nextTick()
    expect(w.find('.note.ok').text()).toContain('Mappings saved successfully!')
    w.vm.saving = true
    await nextTick()
    const saves = w.findAll('button').filter((b) => clean(b.text()).startsWith('Sav'))
    expect(saves.map((b) => clean(b.text()))).toEqual(['Saving...', 'Saving...'])
    expect(saves.map((b) => b.attributes('disabled'))).toEqual(['', ''])
  })
})

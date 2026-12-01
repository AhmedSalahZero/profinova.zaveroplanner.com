// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the cash forecast and the data room in the ZAVERO design
//  Location: tests/js/workspace/ZaveroCashDataRoom.test.js
//
//  Both pages move to ZAVERO: a ZAVERO page head, tiles, cards, labelled ZAVERO fields, ZAVERO tables and
//  dialogs, with no inline colour. The cash forecast chart takes its colours from the tokens and draws
//  again when the theme changes. The data room shows each section and each file type in a tone class.
//  The props have the shape CashForecastController and DocumentController send.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertia } from '../helpers/inertia.js'
import { openPage, tick } from '../helpers/behaviour.js'

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const unlabelled = (root) => [...root.querySelectorAll('input, select, textarea')].filter((f) => !f.getAttribute('aria-label') && !f.closest('label') && !(f.id && root.querySelector(`label[for="${f.id}"]`))).map((f) => f.outerHTML.slice(0, 80))
const clean = (t) => t.replace(/\s+/g, ' ').trim()
const dialog = () => document.body.querySelector('[role="dialog"]')
const pick = (el, list) => el.classes().filter((c) => list.includes(c))
const HEX = /#[0-9a-fA-F]{3,6}\b/

beforeEach(() => {
  Object.values(inertia.router).forEach((f) => f.mockReset?.())
  inertia.page.props.flash = {}
  document.body.innerHTML = ''
  window.Chart = vi.fn(function (ctx, config) { this.config = config; this.destroy = vi.fn() })
  HTMLCanvasElement.prototype.getContext = () => ({})
})

// ───────────────────────── the cash forecast ─────────────────────────────
const COMPANY = { id: 5, name: 'Acme', currency: 'EGP' }
const GRID = [
  { month: '2026-01', label: 'Jan 2026', cash_in: 1000, cash_out: 400, net: 600, accumulated: 600 },
  { month: '2026-02', label: 'Feb 2026', cash_in: 0, cash_out: 900, net: -900, accumulated: -300 },
  { month: '2026-03', label: 'Mar 2026', cash_in: 700, cash_out: 0, net: 700, accumulated: 400 },
]
const SETTLEMENTS = [
  { section_key: 'current_assets', section_label: 'Current Assets', line_item_id: 11, line_item_label: 'Receivables', line_item_amount: 1000, cash_direction: 'in', schedules: [{ month: '2026-01', amount: 1000 }, { month: '2026-02', amount: 0 }] },
  { section_key: 'current_liabilities', section_label: 'Current Liabilities', line_item_id: 12, line_item_label: 'Suppliers', line_item_amount: 400, cash_direction: 'out', schedules: [{ month: '2026-01', amount: 400 }] },
]
const ENTRIES = [
  { id: 1, type: 'in', category: 'financing', description: 'Bank loan', amount: 700, month: '2026-03', is_recurring: false, recurring_end_month: null, notes: 'Signed' },
  { id: 2, type: 'out', category: 'operating', description: 'Rent', amount: 900, month: '2026-02', is_recurring: true, recurring_end_month: '2026-06', notes: null },
]
const openCash = (props = {}) => openPage('CashForecast/Index.vue', { props: {
  company: COMPANY, allStatements: [{ id: 3, label: 'Jan 2026 — Dec 2026' }], activeStatement: { id: 3, label: 'Jan 2026 — Dec 2026' },
  forecastMonths: ['2026-01', '2026-02', '2026-03'], settlementData: SETTLEMENTS, manualEntries: ENTRIES, grid: GRID, ...props,
} })

describe('the cash forecast in the ZAVERO design', () => {
  it('uses only labelled zv fields and paints nothing inline, also in the entry dialog', async () => {
    const w = await openCash()
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    w.vm.openNewEntry()
    w.vm.entryModal.form.is_recurring = true
    w.vm.entryModal.error = 'Description, amount and month are required.'
    await nextTick()
    expect(notZvIn(dialog())).toEqual([])
    expect(unlabelled(dialog())).toEqual([])
    expect(painted(dialog())).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head with the way back, a labelled statement choice and the two dashboards', async () => {
    const w = await openCash()
    expect(w.find('.pagehead a.cf-back').attributes('href')).toBe('/companies/5/financial-statements')
    expect(clean(w.find('.pagehead h2').text())).toBe('💧 Cash Flow Forecast')
    expect(w.find('label[for="cf-statement"]').text()).toBe('Based on statement')
    expect(w.findAll('.pagehead .actions a').map((a) => [a.text(), a.classes('btn-line'), a.attributes('href')])).toEqual([
      ['Sales Dashboard', true, '/companies/5/sales'], ['Expenses Dashboard', true, '/companies/5/expenses'],
    ])
    await w.find('#cf-statement').trigger('change')
    expect(inertia.router.visit).toHaveBeenCalledWith('/companies/5/cash-forecast/3')
  })

  it('shows the totals in tiles: cash in green, cash out red, the net and the end balance in the colour of their sign', async () => {
    const w = await openCash()
    const tiles = () => w.findAll('.cf-tiles .tile')
    expect(tiles().map((t) => [...t.element.children].map((c) => clean(c.textContent)))).toEqual([
      ['Total Cash In', '1,700', 'over 12 months'], ['Total Cash Out', '1,300', 'over 12 months'], ['Net Position', '+400', '12-month net'], ['Accumulated End', '400', 'cumulative cash'],
    ])
    expect(tiles().map((t) => pick(t, ['ok', 'bad', 'cf-blue']))).toEqual([['ok'], ['bad'], ['ok'], ['cf-blue']])
    const short = await openCash({ grid: [{ month: '2026-01', label: 'Jan 2026', cash_in: 100, cash_out: 500, net: -400, accumulated: -400 }] })
    expect(short.findAll('.cf-tiles .tile').map((t) => pick(t, ['ok', 'bad', 'cf-blue']))).toEqual([['ok'], ['bad'], ['bad'], ['bad']])
  })

  it('lists the months in a ZAVERO table, each figure in the colour of its kind and sign, with a total row', async () => {
    const w = await openCash()
    const colours = ['pos', 'neg', 'cf-blue']
    expect(w.findAll('.cf-grid tbody tr').map((r) => r.findAll('td').slice(1).map((td) => [clean(td.text()), pick(td, colours)]))).toEqual([
      [['1,000', ['pos']], ['400', ['neg']], ['+600', ['cf-blue']], ['600', ['pos']]],
      [['—', ['pos']], ['900', ['neg']], ['-900', ['neg']], ['-300', ['neg']]],
      [['700', ['pos']], ['—', ['neg']], ['+700', ['cf-blue']], ['400', ['pos']]],
    ])
    const total = w.find('.cf-grid tfoot tr')
    expect([total.classes('tot'), total.findAll('td').slice(1).map((td) => pick(td, colours))]).toEqual([true, [['pos'], ['neg'], ['cf-blue'], ['pos']]])
  })

  it('draws the chart in the token colours, and draws it again when the theme changes until the page closes', async () => {
    const w = await openCash()
    const config = window.Chart.mock.instances.at(-1).config
    expect(config.data.datasets.map((d) => [d.label, d.borderColor, d.pointBackgroundColor])).toEqual([['Net Cash / Month', 'var(--k1)', 'var(--k1)'], ['Accumulated Balance', 'var(--k3)', 'var(--k3)']])
    expect(JSON.stringify(config)).not.toMatch(HEX)
    expect(config.options.plugins.tooltip).toMatchObject({ backgroundColor: 'var(--card)', borderColor: 'var(--line)', titleColor: 'var(--ink)', bodyColor: 'var(--mute)' })
    expect(config.options.scales.x.ticks.color).toBe('var(--mute)')
    expect(w.find('canvas').attributes('role')).toBe('img')
    const drawn = window.Chart.mock.instances.length
    document.documentElement.setAttribute('data-theme', 'dark')
    await tick()
    expect(window.Chart.mock.instances.length).toBe(drawn + 1)
    const disconnect = vi.spyOn(MutationObserver.prototype, 'disconnect')
    w.unmount()
    expect(disconnect).toHaveBeenCalledTimes(1)
    disconnect.mockRestore()
    document.documentElement.removeAttribute('data-theme')
  })

  it('lists the balance sheet settlements with an in or out badge, or says there are none', async () => {
    const w = await openCash()
    const items = w.findAll('.cf-two > section:first-child .cf-list > li')
    expect(items.map((li) => [clean(li.find('.cf-item-head > span').text()), clean(li.find('.badge').text()), pick(li.find('.badge'), ['b-green', 'b-red'])])).toEqual([
      ['Receivables Current Assets', '↑ In', ['b-green']], ['Suppliers Current Liabilities', '↓ Out', ['b-red']],
    ])
    // a month with nothing to settle is left out
    expect(items[0].findAll('.cf-chip').map((c) => clean(c.text()))).toEqual(['Jan 2026: 1,000'])
    expect(w.find('.cf-two > section:first-child a.btn').attributes('href')).toBe('/companies/5/financial-statements/3/edit')
    const none = await openCash({ settlementData: [] })
    expect(none.findAll('.cf-two > section:first-child .cf-empty p').map((p) => p.text())).toEqual(['No settlement schedules yet.', 'Edit the financial statement and add monthly schedules to balance sheet line items.'])
  })

  it('lists the manual entries: in green, out red, a recurring one marked, each with labelled tools', async () => {
    const w = await openCash()
    const entries = w.findAll('.cf-entry')
    expect(entries.map((e) => [clean(e.find('strong').text()), pick(e.find('strong'), ['pos', 'neg']), e.findAll('.badge').map((b) => clean(b.text()))])).toEqual([
      ['↑ Bank loan', ['pos'], ['financing']], ['↓ Rent', ['neg'], ['operating', '🔁 recurring']],
    ])
    expect(clean(entries[1].find('p.small').text())).toBe('Feb 2026 → Jun 2026 · 900 EGP')
    expect(entries[0].findAll('.cf-ic').map((b) => [b.attributes('aria-label'), b.classes('dng')])).toEqual([['Edit Bank loan', false], ['Delete Bank loan', true]])
    const none = await openCash({ manualEntries: [] })
    expect(none.find('.cf-two > section:last-child p.cf-empty').text()).toBe('No manual entries yet. Click "Add Entry" to add a forecast cash flow.')
  })

  it('adds an entry in a ZAVERO dialog: the direction as buttons that say which one is chosen, the repeat as a switch', async () => {
    const w = await openCash()
    await w.find('.cf-two > section:last-child .cf-head button').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('New Forecast Entry')
    const dirs = () => [...dialog().querySelectorAll('.cf-dirs button')].map((b) => [b.textContent.trim(), b.getAttribute('aria-pressed'), ['cf-dir-in', 'btn-red', 'btn-line'].filter((c) => b.classList.contains(c))])
    expect(dirs()).toEqual([['↑ Cash In', 'true', ['cf-dir-in']], ['↓ Cash Out', 'false', ['btn-line']]])
    dialog().querySelectorAll('.cf-dirs button')[1].click()
    await nextTick()
    expect(dirs()).toEqual([['↑ Cash In', 'false', ['btn-line']], ['↓ Cash Out', 'true', ['btn-red']]])
    expect(w.vm.entryModal.form.month).toBe('2026-01')
    const repeat = dialog().querySelector('#cf-recurring')
    expect([repeat.getAttribute('role'), repeat.checked, !!dialog().querySelector('#cf-until')]).toEqual(['switch', false, false])
    repeat.click()
    await nextTick()
    expect(w.vm.entryModal.form.is_recurring).toBe(true)
    expect(!!dialog().querySelector('#cf-until')).toBe(true)
    // a missing field is said in a ZAVERO note
    await w.vm.saveEntry()
    await nextTick()
    expect(dialog().querySelector('.note.bad').textContent.trim()).toBe('Description, amount and month are required.')
  })

  it('edits an entry in the same dialog', async () => {
    const w = await openCash()
    await w.findAll('.cf-entry')[1].findAll('.cf-ic')[0].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Edit Entry')
    expect(dialog().querySelector('#cf-description').value).toBe('Rent')
  })
})

// ───────────────────────── the data room ─────────────────────────────────
const SECTIONS = { due_diligence: 'Due Diligence', contracts_legal: 'Contracts & Legal', financial_documents: 'Financial Documents', corporate_documents: 'Corporate Documents', operational: 'Operational', other: 'Other' }
const DOC = (id, name, category, mime) => ({ id, name, category, mime_type: mime, uploader: 'Mona Ali', created_at: '2026-03-02 10:00:00' })
const DOCS = [
  DOC(1, 'Audit 2025.pdf', 'financial_documents', 'application/pdf'),
  DOC(2, 'Model.xlsx', 'financial_documents', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
  DOC(3, 'Board minutes.docx', 'corporate_documents', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
  DOC(4, 'Pitch.pptx', 'due_diligence', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'),
  DOC(5, 'Site.png', 'operational', 'image/png'),
  DOC(6, 'Notes.zip', 'other', 'application/zip'),
]
const COUNTS = { due_diligence: 1, contracts_legal: 0, financial_documents: 2, corporate_documents: 1, operational: 1, other: 1 }
const openRoom = (props = {}, extra = {}) => openPage('Documents/DataRoom.vue', { props: { company: { id: 5, name: 'Acme' }, documents: DOCS, sections: SECTIONS, sectionCounts: COUNTS, lastUpload: '2026-03-02 10:00:00', ...props }, ...extra })
const TONES = ['tone-red', 'tone-green', 'tone-blue', 'tone-violet', 'tone-amber', 'dr-orange']

describe('the data room in the ZAVERO design', () => {
  it('uses only labelled zv fields and paints nothing inline, in each dialog too', async () => {
    const w = await openRoom()
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    for (const open of [() => w.vm.openUploadModal('due_diligence'), () => w.vm.openRenameModal(DOCS[0]), () => w.vm.confirmDelete(DOCS[0])]) {
      open()
      await nextTick()
      const d = [...document.body.querySelectorAll('[role="dialog"]')].pop()
      expect(notZvIn(d)).toEqual([])
      expect(unlabelled(d)).toEqual([])
      expect(painted(d)).toEqual([])
      w.vm.closeUploadModal(); w.vm.renameModal.show = false; w.vm.deleteModal.show = false
      await nextTick()
    }
    expect(w.problems).toEqual([])
  })

  it('has a ZAVERO page head with the way back, the counts and the upload button', async () => {
    const w = await openRoom()
    expect([w.find('.pagehead a.dr-back').attributes('href'), w.find('.pagehead a.dr-back').text()]).toEqual(['/companies/5', '← Acme'])
    expect(w.findAll('.dr-stats > div').map((d) => [d.find('dt').text(), d.find('dd').text()])).toEqual([['Total Files', '6'], ['Sections Used', '5'], ['Last Upload', 'Mar 2, 2026']])
    expect(w.find('.pagehead .actions button').text()).toBe('Upload Document')
  })

  it('shows the saved and refused messages as ZAVERO notes', async () => {
    const w = await openRoom({}, { page: { flash: { success: 'Uploaded.', error: 'Too big.' } } })
    expect(w.findAll('.note').map((n) => [n.text(), pick(n, ['ok', 'bad'])])).toEqual([['Uploaded.', ['ok']], ['Too big.', ['bad']]])
  })

  it('chooses the section with buttons that say which one is on, each icon in the tone of its section', async () => {
    const w = await openRoom()
    const secs = () => w.findAll('.dr-sec').map((b) => [clean(b.find('.dr-sec-name').text()), b.find('.dr-count').text(), b.attributes('aria-pressed'), pick(b.find('.dr-ic'), TONES.concat(['tone-blue']))])
    expect(secs()).toEqual([
      ['All Documents', '6', 'true', ['tone-blue']], ['Due Diligence', '1', 'false', ['tone-violet']], ['Contracts & Legal', '0', 'false', ['tone-amber']],
      ['Financial Documents', '2', 'false', ['tone-green']], ['Corporate Documents', '1', 'false', ['tone-blue']], ['Operational', '1', 'false', ['dr-orange']], ['Other', '1', 'false', []],
    ])
    await w.findAll('.dr-sec')[3].trigger('click')
    expect(w.vm.activeSection).toBe('financial_documents')
    expect(w.findAll('.dr-sec')[3].classes('on')).toBe(true)
    expect(w.findAll('.dr-doc').map((d) => d.find('.dr-doc-name').text())).toEqual(['Audit 2025.pdf', 'Model.xlsx'])
    // the section tags show only in the All view
    expect(w.find('.dr-tag').exists()).toBe(false)
    expect(w.find('.dr-add').text()).toBe('+ Add to Financial Documents')
  })

  it('shows each document in the tone of its file type, its section tag in the tone of its section', async () => {
    const w = await openRoom()
    const docs = w.findAll('.dr-doc')
    expect(docs.map((d) => [d.find('.dr-doc-name').text(), d.find('.dr-doc-title .small').text(), pick(d, TONES)])).toEqual([
      ['Audit 2025.pdf', 'PDF Document', ['tone-red']], ['Model.xlsx', 'Excel Spreadsheet', ['tone-green']], ['Board minutes.docx', 'Word Document', ['tone-blue']],
      ['Pitch.pptx', 'PowerPoint', ['dr-orange']], ['Site.png', 'Image', ['tone-violet']], ['Notes.zip', 'File', []],
    ])
    expect(docs.map((d) => pick(d.find('.dr-tag'), TONES))).toEqual([['tone-green'], ['tone-green'], ['tone-blue'], ['tone-violet'], ['dr-orange'], []])
    // a PowerPoint file is not taken for a Word one, though its type holds "document"
    expect(docs.map((d) => d.find('.dr-file-ic').text())).toEqual(['📕', '📗', '📘', '📙', '🖼️', '📄'])
    expect(docs[0].find('a.dr-download').attributes('href')).toBe('/companies/5/data-room/1/download')
    expect(docs[0].findAll('.dr-ic-btn').map((b) => [b.attributes('aria-label'), b.classes('dng')])).toEqual([['Rename Audit 2025.pdf', false], ['Delete Audit 2025.pdf', true]])
  })

  it('searches with a labelled box, and says so when nothing matches or a section is empty', async () => {
    const w = await openRoom()
    await w.find('#dr-search').setValue('board')
    expect(w.findAll('.dr-doc').map((d) => d.find('.dr-doc-name').text())).toEqual(['Board minutes.docx'])
    await w.find('#dr-search').setValue('nothing')
    expect([clean(w.find('.empty strong').text()), w.find('.empty button').exists()]).toEqual(['No documents match your search', false])
    await w.find('#dr-search').setValue('')
    await w.findAll('.dr-sec')[2].trigger('click')
    expect([clean(w.find('.empty strong').text()), w.find('.empty p').text(), w.find('.empty button').text()]).toEqual(['No documents here yet', 'Upload your first document to Contracts & Legal', 'Upload Document'])
  })

  it('uploads in a ZAVERO dialog: a drop zone that works by keyboard, the section as buttons that say which one is chosen', async () => {
    const w = await openRoom()
    await w.findAll('.dr-sec')[1].trigger('click')
    await w.find('.dr-add').trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Upload Document')
    const drop = dialog().querySelector('.dr-drop')
    expect([drop.getAttribute('role'), drop.getAttribute('tabindex'), drop.classList.contains('drop')]).toEqual(['button', '0', true])
    const sections = () => [...dialog().querySelectorAll('.dr-pick-sections button')].map((b) => [b.getAttribute('aria-pressed'), b.classList.contains('btn-line')])
    expect(sections()[0]).toEqual(['true', false])
    expect(sections()[1]).toEqual(['false', true])
    const upload = () => [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Upload Document')
    expect(upload().disabled).toBe(true)
    w.vm.uploadModal.dragging = true
    await nextTick()
    expect(drop.classList.contains('over')).toBe(true)
    w.vm.setFile(new File(['x'], 'Deck.pdf', { type: 'application/pdf' }))
    await nextTick()
    expect([drop.classList.contains('is-set'), clean(dialog().querySelector('.dr-picked strong').textContent)]).toEqual([true, 'Deck.pdf'])
    expect(dialog().querySelector('.dr-picked button').getAttribute('aria-label')).toBe('Remove the file')
    expect(upload().disabled).toBe(false)
  })

  it('opens the file chooser from the drop zone by a click, by Enter and by Space, and puts the focus in the dialog', async () => {
    const w = await openRoom()
    await w.find('.dr-add').trigger('click')
    await tick()
    expect(dialog().contains(document.activeElement)).toBe(true)
    const drop = dialog().querySelector('.dr-drop')
    const chooser = vi.spyOn(dialog().querySelector('input[type=file]'), 'click').mockImplementation(() => {})
    const press = (key) => drop.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }))
    press('Enter')
    expect(chooser).toHaveBeenCalledTimes(1)
    press(' ')
    expect(chooser).toHaveBeenCalledTimes(2)
    press('a')
    expect(chooser).toHaveBeenCalledTimes(2)
    drop.click()
    expect(chooser).toHaveBeenCalledTimes(3)
  })

  it('leaves the keys of the remove button to that button', async () => {
    const w = await openRoom()
    await w.find('.dr-add').trigger('click')
    await tick()
    const input = dialog().querySelector('input[type=file]')
    Object.defineProperty(input, 'files', { value: [new File(['x'], 'Deck.pdf', { type: 'application/pdf' })], configurable: true })
    input.dispatchEvent(new Event('change'))
    await tick()
    const chooser = vi.spyOn(input, 'click').mockImplementation(() => {})
    for (const key of ['Enter', ' ']) {
      const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true })
      dialog().querySelector('.dr-picked button').dispatchEvent(event)
      expect(event.defaultPrevented).toBe(false)
    }
    expect(chooser).not.toHaveBeenCalled()
  })

  it('renames and deletes in ZAVERO dialogs', async () => {
    const w = await openRoom()
    await w.findAll('.dr-doc')[0].findAll('.dr-ic-btn')[0].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Rename Document')
    const save = () => [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Save Name')
    expect(save().classList.contains('btn-amber')).toBe(true)
    w.vm.renameModal.name = '  '
    await nextTick()
    expect(save().disabled).toBe(true)
    w.vm.renameModal.show = false
    await w.findAll('.dr-doc')[1].findAll('.dr-ic-btn')[1].trigger('click')
    expect(dialog().getAttribute('aria-label')).toBe('Delete Document?')
    expect(dialog().querySelector('.dr-name-box').textContent.trim()).toBe('Model.xlsx')
    const del = [...dialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Yes, Delete')
    expect(del.classList.contains('btn-red')).toBe(true)
    del.click()
    expect(inertia.router.delete.mock.calls[0][0]).toBe('/companies/5/data-room/2')
  })
})

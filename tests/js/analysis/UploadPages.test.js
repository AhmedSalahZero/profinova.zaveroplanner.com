// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the three Upload pages
//  (Sales, Revenues, Expenses)
//  Location: tests/js/analysis/UploadPages.test.js
//
//  The same checks run on each page: choosing or dropping a file, the
//  default date format, what is sent when you press Upload, how the list of
//  earlier uploads looks, and deleting an upload (ask first, call the right
//  address, remove the row, message fades, a failure keeps the row).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { http, resetHttp, openPage, text } from '../helpers/behaviour.js'

vi.mock('axios', async () => (await import('../helpers/behaviour.js')).axiosModule())

const PAGES = [
  { name: 'Sales', file: 'Sales/Upload.vue', done: 'completed', select: 'onFileSelect', drop: 'onDrop', submit: 'submit', filtersExtension: true, deleteUrl: (c, id) => `/companies/${c}/sales/uploads/${id}`, postsTo: (url) => url.includes('company.sales.upload'), hasHelpers: true },
  { name: 'Revenues', file: 'Revenues/Upload.vue', done: 'done', select: 'onFileSelect', drop: 'onDrop', submit: 'submit', filtersExtension: true, deleteUrl: (c, id) => `/companies/${c}/revenues/uploads/${id}`, postsTo: (url) => url.includes('company.revenues.upload'), hasHelpers: true },
  { name: 'Expenses', file: 'ExpenseAnalysis/Upload.vue', done: 'completed', select: 'handleFileSelect', drop: 'handleDrop', submit: 'submitUpload', filtersExtension: false, deleteUrl: (c, id) => `/companies/${c}/expenses/uploads/${id}`, postsTo: (url) => url === '/companies/4/expenses/upload', hasHelpers: false },
]
const upload = (id, status, extra = {}) => ({ id, original_filename: `file${id}.xlsx`, filename: `file${id}.xlsx`, period_from: '2026-01-01', period_to: '2026-03-31', row_count: 1250, status, date_format: 'DD/MM/YYYY', created_at: '2026-04-01', ...extra })
const fileOf = (name, size = 2048) => new File([new Uint8Array(size)], name)

beforeEach(() => { resetInertia(); resetHttp({ data: {} }) })
afterEach(() => vi.useRealTimers())

describe.each(PAGES)('the $name Upload page', (cfg) => {
  const open = (uploads = []) => openPage(cfg.file, { props: { company: { id: 4, name: 'Nile' }, uploads } })
  const form = () => inertia.forms.at(-1)
  const selectEvent = (file) => ({ target: { files: [file] } })
  const dropEvent = (file) => ({ dataTransfer: { files: [file] } })

  it('starts with no file, and a Day / Month / Year date format', async () => {
    await open()
    expect(form()).toMatchObject({ file: null, period_from: '', period_to: '', date_format: 'DD/MM/YYYY' })
  })

  it('choosing a file selects it', async () => {
    const w = await open()
    const f = fileOf('sales.xlsx')
    w.vm[cfg.select](selectEvent(f))
    expect(w.vm.selectedFile).toBe(f)
    if (cfg.name !== 'Expenses') expect(form().file).toBe(f)
  })

  it('choosing nothing changes nothing', async () => {
    const w = await open()
    w.vm[cfg.select]({ target: { files: [] } })
    expect(form().file).toBeNull()
    expect(w.vm.selectedFile).toBeNull()
  })

  it('dropping a spreadsheet selects it', async () => {
    const w = await open()
    const f = fileOf('data.xlsx')
    w.vm[cfg.drop](dropEvent(f))
    expect(form().file === f || w.vm.selectedFile === f).toBe(true)
  })

  it('dropping an old .xls spreadsheet also works', async () => {
    const w = await open()
    const f = fileOf('old.xls')
    w.vm[cfg.drop](dropEvent(f))
    expect(form().file === f || w.vm.selectedFile === f).toBe(true)
  })

  if (cfg.filtersExtension) {
    it('dropping something that is not a spreadsheet is ignored', async () => {
      const w = await open()
      w.vm[cfg.drop](dropEvent(fileOf('photo.png')))
      expect(form().file).toBeNull()
      expect(w.vm.selectedFile).toBeNull()
    })
  }

  it('clearing forgets the file', async () => {
    const w = await open()
    w.vm[cfg.drop](dropEvent(fileOf('data.xlsx')))
    w.vm.clearFile()
    expect(w.vm.selectedFile).toBeNull()
    expect(form().file).toBeNull()
  })

  if (cfg.hasHelpers) {
    it('writes file sizes in B, KB or MB', async () => {
      const w = await open()
      expect(w.vm.formatFileSize(512)).toBe('512 B')
      expect(w.vm.formatFileSize(2048)).toBe('2.0 KB')
      expect(w.vm.formatFileSize(5 * 1048576)).toBe('5.0 MB')
    })

    it('colours finished uploads green, failed red, processing amber, anything else plain', async () => {
      const w = await open()
      expect(w.vm.statusClass(cfg.done)).toContain('b-green')
      expect(w.vm.statusClass('failed')).toContain('b-red')
      expect(w.vm.statusClass('processing')).toContain('b-amber')
      expect(w.vm.statusClass('mystery')).toBe('badge')
    })
  }

  it('pressing Upload sends the chosen file to the upload address of this company', async () => {
    const w = await open()
    const f = fileOf('data.xlsx')
    w.vm[cfg.drop](dropEvent(f))
    w.vm[cfg.submit]()
    expect(form().file).toBe(f)
    const [url, options] = form().post.mock.calls[0]
    expect(cfg.postsTo(url)).toBe(true)
    if (cfg.name !== 'Expenses') expect(options).toEqual({ forceFormData: true })
  })

  if (cfg.name === 'Expenses') {
    it('does nothing when no file was chosen', async () => {
      const w = await open()
      w.vm.submitUpload()
      expect(form().post).not.toHaveBeenCalled()
    })

    it('shows the busy state until the server answers', async () => {
      const w = await open()
      w.vm.handleDrop(dropEvent(fileOf('d.xlsx')))
      w.vm.submitUpload()
      expect(w.vm.uploading).toBe(true)
      form().post.mock.calls[0][1].onFinish()
      expect(w.vm.uploading).toBe(false)
    })
  }

  it('lists the earlier uploads with their period and number of rows', async () => {
    const w = await open([upload(1, cfg.done), upload(2, 'failed', { row_count: 7 })])
    expect(text(w)).toContain('1,250')
    expect(text(w)).toContain('2026-01-01')
    expect(w.vm.uploadList).toHaveLength(2)
    expect(text(w)).toContain(cfg.done)
    expect(text(w)).toContain('failed')
  })

  it('opens fine with no earlier uploads', async () => {
    const w = await open([])
    expect(w.vm.uploadList).toEqual([])
    expect(w.problems).toEqual([])
  })

  it('deleting asks first and calls nothing yet', async () => {
    const w = await open([upload(1, cfg.done)])
    w.vm.confirmDelete(w.vm.uploadList[0])
    expect(w.vm.deleteTarget.id).toBe(1)
    expect(http.delete).not.toHaveBeenCalled()
  })

  it('confirming deletes that upload on the server and removes the row', async () => {
    const w = await open([upload(1, cfg.done), upload(2, cfg.done)])
    w.vm.confirmDelete(w.vm.uploadList[0])
    await w.vm.executeDelete()
    expect(http.delete.mock.calls[0][0]).toBe(cfg.deleteUrl(4, 1))
    expect(w.vm.uploadList.map((u) => u.id)).toEqual([2])
    expect(w.vm.deleteTarget).toBeNull()
    expect(w.vm.deleteSuccess).toBe(true)
    expect(text(w)).toContain('deleted')
  })

  it('the "deleted" message disappears after four seconds', async () => {
    const w = await open([upload(1, cfg.done)])
    w.vm.confirmDelete(w.vm.uploadList[0])
    vi.useFakeTimers()
    await w.vm.executeDelete()
    expect(w.vm.deleteSuccess).toBe(true)
    vi.advanceTimersByTime(4100)
    expect(w.vm.deleteSuccess).toBe(false)
  })

  it('a failed delete keeps the row and stops the "Deleting..." state', async () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {})
    http.delete.mockImplementation(() => Promise.reject(new Error('boom')))
    const w = await open([upload(1, cfg.done)])
    w.vm.confirmDelete(w.vm.uploadList[0])
    await w.vm.executeDelete()
    expect(w.vm.uploadList).toHaveLength(1)
    expect(w.vm.uploadList[0].deleting).toBe(false)
    expect(w.vm.deleteSuccess).toBe(false)
    spy.mockRestore()
  })

  it('confirming with nothing chosen does nothing', async () => {
    const w = await open([upload(1, cfg.done)])
    await w.vm.executeDelete()
    expect(http.delete).not.toHaveBeenCalled()
    expect(w.vm.uploadList).toHaveLength(1)
  })
})

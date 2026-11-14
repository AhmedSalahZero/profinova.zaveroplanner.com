// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Write-up boxes
//  Location: tests/js/financial-studies/WriteupBoxes.test.js
//
//  There are two Write-up slide-over boxes:
//   * the page version (General Assumptions) hands the text back to the page,
//     which saves it together with the assumptions;
//   * the component version (Sales / COGS) saves by itself 1.2 seconds after
//     you stop typing.
//  These tests check typing, language, auto-save timing, the address it saves
//  to, what is sent, honest "Saved" / "Not saved" messages, and that General
//  Assumptions really receives and sends what was typed.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { mount } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'
import AutoSaveBox from '@/Components/StudyWriteup.vue'

const PAGE_BOX = 'FinancialStudies/StudyWriteup.vue'
const boxProps = { stepKey: 'general_assumptions', stepLabel: 'General Assumptions', studyName: 'Plan' }
const textarea = () => document.body.querySelector('textarea')
const bodyButton = (label) => [...document.body.querySelectorAll('button')].find((b) => b.textContent.trim() === label)
const type = async (value) => { const ta = textarea(); ta.value = value; ta.dispatchEvent(new Event('input')); await nextTick() }

beforeEach(() => { resetInertia(); document.body.innerHTML = '' })
afterEach(() => { vi.useRealTimers(); document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT' })

describe('the page version (hands the text to the page)', () => {
  const open = (props = {}) => openPage(PAGE_BOX, { props: { ...boxProps, ...props } })

  it('starts closed, with no dot when there is no text', async () => {
    const w = await open()
    expect(w.vm.open).toBe(false)
    expect(w.vm.hasText).toBe(false)
    expect(w.find('span.bg-cyan-400').exists()).toBe(false)
  })

  it('shows a dot on the button when text was written', async () => {
    const w = await open({ savedText: 'Our assumptions' })
    expect(w.vm.hasText).toBe(true)
    expect(w.find('span.bg-cyan-400').exists()).toBe(true)
  })

  it('a text of only spaces counts as empty', async () => {
    expect((await open({ savedText: '   \n ' })).vm.hasText).toBe(false)
  })

  it('opens when the button is pressed and shows the saved text', async () => {
    const w = await open({ savedText: 'Existing note' })
    await w.find('button').trigger('click')
    expect(w.vm.open).toBe(true)
    expect(textarea().value).toBe('Existing note')
  })

  it('tells the page about every change of the text', async () => {
    const w = await open()
    await w.find('button').trigger('click')
    await type('New paragraph')
    await nextTick()
    expect(w.emitted('update:savedText').at(-1)).toEqual(['New paragraph'])
  })

  it('tells the page when the language is switched', async () => {
    const w = await open()
    await w.find('button').trigger('click')
    bodyButton('AR').click()
    await nextTick()
    expect(w.emitted('update:savedLang').at(-1)).toEqual(['ar'])
    bodyButton('EN').click()
    await nextTick()
    expect(w.emitted('update:savedLang').at(-1)).toEqual(['en'])
  })

  it('follows a change made by the page', async () => {
    const w = await open({ savedText: 'one' })
    await w.setProps({ savedText: 'two', savedLang: 'ar' })
    expect(w.vm.localText).toBe('two')
    expect(w.vm.lang).toBe('ar')
  })

  it('Done closes the box', async () => {
    const w = await open()
    await w.find('button').trigger('click')
    w.vm.done()
    expect(w.vm.open).toBe(false)
  })

  it('shows the automatic summary rows, with section headings and pills', async () => {
    const w = await open({
      summaryColumns: [{ key: 'item', label: 'Item' }, { key: 'value', label: 'Value' }],
      summaryRows: [{ item: '— Reserve & Regulatory', value: '', _section: true }, { item: 'Legal Reserve Rate', value: '10%' }],
      summaryPills: [{ label: 'Leasing', bg: 'x', color: '#3b82f6', border: 'y' }],
    })
    await w.find('button').trigger('click')
    expect(document.body.textContent).toContain('Legal Reserve Rate')
    expect(document.body.textContent).toContain('10%')
    expect(document.body.textContent).toContain('Reserve & Regulatory')
    expect(document.body.textContent).toContain('Leasing')
  })

  it('shows no summary area when there is nothing to summarise', async () => {
    const w = await open()
    await w.find('button').trigger('click')
    expect(document.body.textContent).not.toContain('Legal Reserve')
  })
})

describe('General Assumptions and its Write-up box', () => {
  const ga = (extra = {}) => openPage('FinancialStudies/GeneralAssumptions.vue', {
    props: { company: { id: 4, name: 'N' }, study: { id: 6, name: 'P', study_start_date: '2026-01-01', duration_years: 1 }, products: ['leasing'], existingAssumptions: {}, existingWriteup: { text: 'old', lang: 'en' }, ...extra },
  })
  const openBox = async (w) => { await w.findAll('button').find((b) => /write-up/i.test(b.text())).trigger('click'); await nextTick() }

  it('opens the box with the saved write-up', async () => {
    const w = await ga()
    await openBox(w)
    expect(textarea().value).toBe('old')
  })

  it('what is typed in the box reaches the page', async () => {
    const w = await ga()
    await openBox(w)
    await type('NEW TEXT')
    await nextTick()
    expect(w.vm.writeupText).toBe('NEW TEXT')
  })

  it('what is typed is sent when the page is saved', async () => {
    const w = await ga()
    await openBox(w)
    await type('Assumptions explained')
    await nextTick()
    w.vm.submitForm('save')
    expect(inertia.router.post.mock.calls[0][1].assumptions.writeup).toEqual({ text: 'Assumptions explained', lang: 'en' })
  })

  it('the language chosen in the box is sent too', async () => {
    const w = await ga()
    await openBox(w)
    bodyButton('AR').click()
    await nextTick()
    w.vm.submitForm('save')
    expect(inertia.router.post.mock.calls[0][1].assumptions.writeup.lang).toBe('ar')
  })
})

describe('the auto-saving version', () => {
  const props = { companyId: 4, studyId: 6, stepKey: 'sales', stepLabel: 'Sales Projection' }
  const box = (extra = {}) => mount(AutoSaveBox, { props: { ...props, ...extra }, attachTo: document.body, global: { config: { warnHandler: () => {} } } })
  const okFetch = () => { globalThis.fetch = vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({ success: true }) })) }
  const opened = async (extra) => { const w = box(extra); await w.find('button').trigger('click'); await nextTick(); return w }

  it('shows a dot when there is text', async () => {
    expect(box({ savedText: 'x' }).vm.hasContent).toBe(true)
    expect(box().vm.hasContent).toBe(false)
  })

  it('opens with the saved text', async () => {
    await opened({ savedText: 'Existing' })
    expect(textarea().value).toBe('Existing')
  })

  it('says "Saving..." straight away and does not send yet', async () => {
    okFetch()
    vi.useFakeTimers()
    const w = await opened()
    await type('Draft')
    expect(w.vm.saveStatus).toBe('saving')
    expect(fetch).not.toHaveBeenCalled()
  })

  it('saves 1.2 seconds after the last key, to the study\'s write-up address', async () => {
    okFetch()
    vi.useFakeTimers()
    await opened()
    await type('Sales grow 10%')
    vi.advanceTimersByTime(1250)
    await vi.runAllTicks()
    expect(fetch).toHaveBeenCalledTimes(1)
    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe('/companies/4/financial-studies/6/writeup')
    expect(options.method).toBe('POST')
    expect(JSON.parse(options.body)).toEqual({ step: 'sales', text: 'Sales grow 10%', lang: 'en' })
  })

  it('keeps waiting while the user is still typing, then sends once', async () => {
    okFetch()
    vi.useFakeTimers()
    await opened()
    await type('A')
    vi.advanceTimersByTime(1000)
    await type('AB')
    vi.advanceTimersByTime(1000)
    expect(fetch).not.toHaveBeenCalled()
    vi.advanceTimersByTime(300)
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(JSON.parse(fetch.mock.calls[0][1].body).text).toBe('AB')
  })

  it('says "Saved" once the server accepts it, then the message fades', async () => {
    okFetch()
    vi.useFakeTimers()
    const w = await opened()
    await type('x')
    vi.advanceTimersByTime(1250)
    await vi.runAllTicks()
    await Promise.resolve(); await Promise.resolve()
    expect(w.vm.saveStatus).toBe('saved')
    vi.advanceTimersByTime(2100)
    expect(w.vm.saveStatus).toBe('')
  })

  it('does NOT say "Saved" when the server refuses (for example an unknown address or a 422)', async () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {})
    globalThis.fetch = vi.fn(() => Promise.resolve({ ok: false, status: 404 }))
    const w = await opened()
    await type('x')
    await w.vm.saveWriteup()
    expect(w.vm.saveStatus).toBe('failed')
    await nextTick()
    expect(document.body.textContent).toContain('Not saved')
    spy.mockRestore()
  })

  it('says "Not saved" when the server cannot be reached', async () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {})
    globalThis.fetch = vi.fn(() => Promise.reject(new Error('offline')))
    const w = await opened()
    await w.vm.saveWriteup()
    expect(w.vm.saveStatus).toBe('failed')
    spy.mockRestore()
  })

  it('sends the security token from the cookie', async () => {
    okFetch()
    document.cookie = 'XSRF-TOKEN=abc%3D%3D'
    const w = await opened()
    await w.vm.saveWriteup()
    expect(fetch.mock.calls[0][1].headers['X-XSRF-TOKEN']).toBe('abc==')
    expect(fetch.mock.calls[0][1].credentials).toBe('include')
  })

  it('sends the language chosen', async () => {
    okFetch()
    const w = await opened()
    w.vm.lang = 'ar'
    await w.vm.saveWriteup()
    expect(JSON.parse(fetch.mock.calls[0][1].body).lang).toBe('ar')
  })

  it('closing the box while a save is waiting saves straight away', async () => {
    okFetch()
    vi.useFakeTimers()
    const w = await opened()
    await type('Unsaved words')
    w.vm.closePanel()
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(w.vm.open).toBe(false)
    vi.advanceTimersByTime(2000)
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it('closing with nothing waiting sends nothing', async () => {
    okFetch()
    const w = await opened()
    w.vm.closePanel()
    expect(fetch).not.toHaveBeenCalled()
  })

  it('clearing asks first, and saves the empty text when confirmed', async () => {
    okFetch()
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    const w = await opened({ savedText: 'Old text' })
    w.vm.clearText()
    expect(window.confirm).toHaveBeenCalled()
    expect(w.vm.localText).toBe('')
    expect(JSON.parse(fetch.mock.calls[0][1].body).text).toBe('')
  })

  it('clearing does nothing when the user says no', async () => {
    okFetch()
    vi.spyOn(window, 'confirm').mockReturnValue(false)
    const w = await opened({ savedText: 'Old text' })
    w.vm.clearText()
    expect(w.vm.localText).toBe('Old text')
    expect(fetch).not.toHaveBeenCalled()
  })

  it('takes text the page loads later, but never overwrites what the user already wrote', async () => {
    const empty = box()
    await empty.setProps({ savedText: 'Loaded later' })
    expect(empty.vm.localText).toBe('Loaded later')
    const written = box({ savedText: 'Mine' })
    await written.setProps({ savedText: 'Server copy' })
    expect(written.vm.localText).toBe('Mine')
  })

  it('shows the summary table and totals when the page provides them', async () => {
    await opened({
      summaryColumns: [{ key: 'product', label: 'Product', align: 'left' }, { key: 'method', label: 'Method', align: 'left' }],
      summaryRows: [{ product: 'Widget', method: 'Bill of Materials' }],
      summaryTotals: { product: '1 products', method: '' },
    })
    expect(document.body.textContent).toContain('Widget')
    expect(document.body.textContent).toContain('Bill of Materials')
    expect(document.body.textContent).toContain('1 products')
  })
})

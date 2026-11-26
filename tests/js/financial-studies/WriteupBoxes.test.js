// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Write-up boxes
//  Location: tests/js/financial-studies/WriteupBoxes.test.js
//
//  The Write-up slide-over box of General Assumptions hands the text back to
//  the page, which saves it together with the assumptions.
//  These tests check typing, language, and that General Assumptions really
//  receives and sends what was typed.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'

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
    expect(w.find('span.writeup-dot').exists()).toBe(false)
  })

  it('shows a dot on the button when text was written', async () => {
    const w = await open({ savedText: 'Our assumptions' })
    expect(w.vm.hasText).toBe(true)
    expect(w.find('span.writeup-dot').exists()).toBe(true)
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

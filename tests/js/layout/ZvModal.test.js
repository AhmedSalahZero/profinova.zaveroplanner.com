import { afterEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import i18n from '@/i18n/index.js'
import ZvModal from '@/Components/Zavero/ZvModal.vue'

let wrapper
const open = async (props = {}, slots = { default: '<input type="file" /><input id="name" /><textarea></textarea>' }) => {
  wrapper = mount(ZvModal, { props: { open: true, title: 'Dialog', ...props }, slots, global: { plugins: [i18n] }, attachTo: document.body })
  await nextTick()
  await nextTick()
}
const esc = () => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
const outside = () => document.querySelector('.modal-bg').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))
const closes = () => wrapper.emitted('close')?.length ?? 0

afterEach(() => wrapper.unmount())

describe('what closes a ZAVERO dialog', () => {
  it.each([
    ['all', 1, 1],
    ['backdrop', 0, 1],
    ['none', 0, 0],
  ])('dismiss="%s": Esc closes %i, a press outside closes %i', async (dismiss, byEsc, byPress) => {
    await open({ dismiss })
    esc()
    expect(closes()).toBe(byEsc)
    outside()
    expect(closes()).toBe(byEsc + byPress)
  })

  it('always closes with its own close button', async () => {
    await open({ dismiss: 'none' })
    document.querySelector('.zv-modal-x').click()
    expect(closes()).toBe(1)
  })
})

describe('where a dialog puts the focus', () => {
  it('on itself when it has fields: not on the close button, and not in a field that would take the Enter that opened it', async () => {
    await open()
    expect(document.activeElement).toBe(document.querySelector('section[role=dialog]'))
  })

  it('on the close button when there is nothing to fill', async () => {
    await open({}, { default: '<p>Delete?</p>' })
    expect(document.activeElement.className).toContain('zv-modal-x')
  })
})

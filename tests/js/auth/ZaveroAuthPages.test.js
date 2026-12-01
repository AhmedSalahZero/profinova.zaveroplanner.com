// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the sign-in screens in the ZAVERO design
//  Location: tests/js/auth/ZaveroAuthPages.test.js
//
//  The guest layout draws the ZAVERO sign-in screen (resources/css/zavero/auth.css: a picture side and a
//  form side) and puts the page under html.zv while it is open, so the ZAVERO styles apply. The sign-in,
//  register, password and email screens use labelled ZAVERO fields, ZAVERO buttons, field errors tied to
//  their box, and status messages in ZAVERO notes, with no inline colour.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import fs from 'node:fs'
import { mount } from '@vue/test-utils'
import { inertia } from '../helpers/inertia.js'
import { openPage } from '../helpers/behaviour.js'
import GuestLayout from '@/Layouts/GuestLayout.vue'

const painted = (root) => [root, ...root.querySelectorAll('[style]')].filter((el) => el.hasAttribute('style')).map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZvIn = (root) => [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]), select, textarea')].filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classList.contains(c))).map((f) => f.outerHTML.slice(0, 80))
const unlabelled = (root) => [...root.querySelectorAll('input, select, textarea')].filter((f) => !f.getAttribute('aria-label') && !f.closest('label') && !(f.id && root.querySelector(`label[for="${f.id}"]`))).map((f) => f.outerHTML.slice(0, 80))

beforeEach(() => {
  Object.values(inertia.router).forEach((f) => f.mockReset?.())
  document.documentElement.classList.remove('zv')
  document.documentElement.removeAttribute('data-theme')
})

describe('the guest layout in the ZAVERO design', () => {
  const layout = (props = {}, slots = {}) => mount(GuestLayout, { props, slots: { default: '<form id="f"><button>Go</button></form>', ...slots }, global: { stubs: { Link: { template: '<a :href="href"><slot /></a>', props: ['href'] } } } })

  it('draws the ZAVERO sign-in screen: the picture side with its words, the form side with the logo, the title and the page', () => {
    const w = layout({ title: 'Welcome back', subtitle: 'Sign in to continue' })
    expect(w.find('.lg-split > .lg-art .lg-copy .lg-eyebrow').text()).toBe('PROFINOVA NBFS')
    expect(w.find('.lg-split > main.lg-side .lg-form img.lg-logoimg').attributes('alt')).toBe('ProFinova')
    expect([w.find('.lg-form h1').text(), w.find('.lg-form .lg-sub').text()]).toEqual(['Welcome back', 'Sign in to continue'])
    expect(w.find('.lg-form #f').exists()).toBe(true)
    expect(painted(w.element)).toEqual([])
  })

  it('takes its own words on the picture side, and leaves out an empty title', () => {
    const w = layout({}, { art: '<p class="mine">Hello</p>' })
    expect(w.find('.lg-copy .mine').text()).toBe('Hello')
    expect([w.find('.lg-form h1').exists(), w.find('.lg-form .lg-sub').exists()]).toEqual([false, false])
  })

  it('puts the page under html.zv while it is open, so the ZAVERO styles apply, and takes it off when it closes', async () => {
    const w = layout()
    await nextTick()
    expect(document.documentElement.classList.contains('zv')).toBe(true)
    w.unmount()
    expect(document.documentElement.classList.contains('zv')).toBe(false)
  })

  // The app shell puts the user's theme on <html> and leaves it there. After Log Out, or when the app asks to
  // confirm the password, this screen opens in the same document: its white form must not take the dark notes.
  // The form side scrolls. A form taller than a small screen, centred, starts above the top of its side,
  // where no scroll reaches: the logo was cut off on a phone. "safe" keeps the start of the form in view.
  it('starts a form taller than the screen at the top of its side, where the scroll reaches it', () => {
    const css = fs.readFileSync('resources/css/zavero/auth.css', 'utf8')
    const side = css.match(/\.lg-side\{([^}]*)\}/)[1]
    expect(side).toMatch(/align-content:safe center/)
    expect(css.match(/\.lg-side\{[^}]*\}/g).filter((rule) => /align-content:(?!safe)/.test(rule))).toEqual([])
  })

  it('keeps the sign-in screen light when the app left the dark theme on the page', async () => {
    document.documentElement.setAttribute('data-theme', 'dark')
    layout()
    await nextTick()
    expect(document.documentElement.getAttribute('data-theme')).toBe('light')
  })
})

describe('the sign-in screens in the ZAVERO design', () => {
  const PAGES = [
    ['Auth/Login.vue', { canResetPassword: true, status: 'Your password has been reset.' }],
    ['Auth/Register.vue', {}],
    ['Auth/ForgotPassword.vue', { status: 'We have emailed your password reset link.' }],
    ['Auth/ResetPassword.vue', { email: 'mona@test.test', token: 'abc' }],
    ['Auth/ConfirmPassword.vue', {}],
    ['Auth/VerifyEmail.vue', { status: 'verification-link-sent' }],
  ]

  it.each(PAGES)('%s uses only labelled zv fields, a ZAVERO button, and paints nothing inline', async (page, props) => {
    const w = await openPage(page, { props })
    expect(notZvIn(w.element)).toEqual([])
    expect(unlabelled(w.element)).toEqual([])
    expect(painted(w.element)).toEqual([])
    expect(w.find('button[type=submit]').classes()).toEqual(expect.arrayContaining(['btn', 'lg-btn']))
    expect(w.problems).toEqual([])
  })

  it.each(PAGES.filter(([, p]) => p.status))('%s shows the message of the server in a ZAVERO note that is read out', async (page, props) => {
    const w = await openPage(page, { props })
    const note = w.find('.note.ok')
    expect([note.attributes('role'), note.text().length > 0]).toEqual(['status', true])
  })

  it('ties a refused field to its box and marks the box invalid', async () => {
    const w = await openPage('Auth/Register.vue')
    w.vm.form.errors = { email: 'The email has already been taken.' }
    await nextTick()
    const box = w.find('#email')
    expect([box.attributes('aria-invalid'), box.attributes('aria-describedby'), w.find('#email-error').text(), w.find('#email-error').classes()]).toEqual(['true', 'email-error', 'The email has already been taken.', ['lg-err']])
  })

  it('signs in with a labelled password box that shows and hides with a labelled button, and a real Remember me box', async () => {
    const w = await openPage('Auth/Login.vue', { props: { canResetPassword: true } })
    const eye = w.find('.lo-eye')
    expect([eye.attributes('aria-label'), eye.attributes('aria-pressed')]).toEqual(['Show password', 'false'])
    await eye.trigger('click')
    expect([w.find('#password').attributes('type'), w.find('.lo-eye').attributes('aria-label')]).toEqual(['text', 'Hide password'])
    const remember = w.find('.lg-check input[type=checkbox]')
    await remember.setValue(true)
    expect(w.vm.form.remember).toBe(true)
    expect(w.find('a.lg-link').text()).toBe('Forgot password?')
  })
})

describe('the first field when Inertia opens the page', () => {
  it.each([
    ['Auth/ForgotPassword.vue', 'email'], ['Auth/Register.vue', 'name'], ['Auth/ResetPassword.vue', 'email'],
    ['Auth/ConfirmPassword.vue', 'password'], ['Profile/Partials/UpdateProfileInformationForm.vue', 'name'],
  ])('%s puts the cursor in %s', async (page, id) => {
    const w = await openPage(page, { props: { token: 't', email: 'a@b.c' } })
    if (!w.element.isConnected) document.body.appendChild(w.element)
    const field = w.find('#' + id).element
    expect(document.activeElement).toBe(field)
  })
})

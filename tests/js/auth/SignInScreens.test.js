// ════════════════════════════════════════════════════════════════════
//  ProFinova - JavaScript tests: the sign-in screens
//  Location: tests/js/auth/SignInScreens.test.js
//
//  Fields have names a screen reader and a click on the words can use, the
//  reason of a forced sign-out shows, the form fills a phone, and the first
//  field has the cursor when Inertia opens a page.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { beforeEach, describe, expect, it } from 'vitest'
import fs from 'node:fs'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage } from '../helpers/behaviour.js'

beforeEach(() => resetInertia())
const login = (options = {}) => openPage('Auth/Login.vue', { props: { canResetPassword: true }, ...options })

describe('the sign-in page', () => {
  it('names its fields and buttons', async () => {
    const w = await login()
    const named = (selector) => w.find(selector).element.labels[0]?.textContent.trim()
    expect([named('input[type=email]'), named('input[type=password]')]).toEqual(['Email Address', 'Password'])
    const eye = w.find('.fv-eye-btn')
    expect([eye.attributes('aria-label'), eye.attributes('tabindex')]).toEqual(['Show password', undefined])
    await eye.trigger('click')
    expect([w.find('#password').attributes('type'), eye.attributes('aria-label')]).toEqual(['text', 'Hide password'])
  })

  it('Remember me switches with its box and with its words', async () => {
    const w = await login()
    const box = w.find('.fv-checkbox')
    expect([box.attributes('role'), box.attributes('aria-checked')]).toEqual(['checkbox', 'false'])
    await box.trigger('click')
    expect([w.vm.form.remember, box.attributes('aria-checked')]).toEqual([true, 'true'])
    const words = w.find('.fv-remember-text')
    expect([words.element.tagName, words.element.control]).toEqual(['LABEL', box.element])
    words.element.click()
    expect(w.vm.form.remember).toBe(false)
  })

  it('ties an error to its field', async () => {
    const w = await login()
    const form = inertia.forms.at(-1)
    form.errors = { email: 'These credentials do not match our records.' }
    await w.vm.$nextTick()
    const email = w.find('#email')
    expect(email.attributes('aria-invalid')).toBe('true')
    expect(w.find('#' + email.attributes('aria-describedby')).text()).toContain('do not match')
  })

  it('says why the user was signed out', async () => {
    const w = await login({ props: { signedOutReason: 'Your account has been deactivated.' } })
    expect(w.find('[role="alert"]').text()).toBe('Your account has been deactivated.')
    expect((await login()).find('[role="alert"]').exists()).toBe(false)
  })

  it('from that size up gives the picture side the bigger part and fills the height', () => {
    const css = fs.readFileSync('resources/js/Pages/Auth/Login.vue', 'utf8')
    const large = css.match(/@media \(min-width: 1024px\) \{([\s\S]*?)\n\}/)?.[1] ?? ''
    expect(large).toMatch(/\.fv-left \{[^}]*flex: 1;[^}]*justify-content: space-between/)
    expect(large).toMatch(/\.fv-right \{[^}]*width: clamp\(400px, 31vw, 760px\)/)
  })

  it('gives the form the whole width below the size that shows the picture side', () => {
    const css = fs.readFileSync('resources/js/Pages/Auth/Login.vue', 'utf8')
    const small = css.match(/@media \(max-width: 1023px\) \{([\s\S]*?)\n\}/)?.[1] ?? ''
    expect(small).toMatch(/\.fv-right \{[^}]*width: 100%/)
    expect(small).toMatch(/\.fv-logo-area \{[^}]*display: none/)
  })
})

describe('the words of the sign-in screens', () => {
  it('promise only what is true: no 30 days, and no thanks for a sign-up that does not exist', async () => {
    const w = await login()
    expect(w.find('.fv-remember-text').text()).toBe('Remember me')
    const verify = await openPage('Auth/VerifyEmail.vue', { props: { status: 'verification-link-sent' } })
    expect(verify.text()).not.toMatch(/sign(ing|ed)? up|registration/i)
    expect(verify.text()).toContain('verify your email address')
  })
})

describe('the first field when Inertia opens the page', () => {
  it.each([
    ['Auth/ForgotPassword.vue', 'email'], ['Auth/ResetPassword.vue', 'email'],
    ['Auth/ConfirmPassword.vue', 'password'], ['Profile/Partials/UpdateProfileInformationForm.vue', 'name'],
  ])('%s puts the cursor in %s', async (page, id) => {
    const w = await openPage(page, { props: { token: 't', email: 'a@b.c' } })
    if (!w.element.isConnected) document.body.appendChild(w.element)
    expect(document.activeElement).toBe(w.find('#' + id).element)
  })
})

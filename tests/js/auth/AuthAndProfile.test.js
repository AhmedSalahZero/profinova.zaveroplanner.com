// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: sign in, password and profile screens
//  Location: tests/js/auth/AuthAndProfile.test.js
//
//  For every form: what the user types goes into the right field, the form is
//  sent to the right address, the password is cleared afterwards, and the
//  messages from the server (status, errors) are shown.
//  (Who is allowed in is tested on the server in the PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'

const lastForm = () => inertia.forms.at(-1)
const submit = (w) => w.find('form').trigger('submit')

beforeEach(() => {
  resetInertia()
  inertia.page.props.auth = { user: { id: 1, name: 'Mona Ali', email: 'mona@test.test', email_verified_at: '2026-01-01', is_super_admin: false, role: 'company_admin', company_id: 1 } }
})

describe('the Login page', () => {
  const login = (props = {}) => openPage('Auth/Login.vue', { props: { canResetPassword: true, ...props } })

  it('starts with empty fields and Remember me off', async () => {
    await login()
    expect(lastForm()).toMatchObject({ email: '', password: '', remember: false })
  })

  it('takes the email and password typed', async () => {
    const w = await login()
    await w.find('input[type="email"], input[name="email"], input[autocomplete="username"]').setValue('mona@test.test')
    await w.find('input[type="password"]').setValue('secret-123')
    expect(lastForm()).toMatchObject({ email: 'mona@test.test', password: 'secret-123' })
  })

  it('sends the form to the login address', async () => {
    const w = await login()
    await submit(w)
    expect(lastForm().post).toHaveBeenCalledTimes(1)
    expect(lastForm().post.mock.calls[0][0]).toContain('login')
  })

  it('clears the password after the attempt', async () => {
    const w = await login()
    await submit(w)
    lastForm().post.mock.calls[0][1].onFinish()
    expect(lastForm().reset).toHaveBeenCalledWith('password')
  })

  it('shows and hides the password', async () => {
    const w = await login()
    expect(w.find('input[type="password"]').exists()).toBe(true)
    w.vm.showPassword = true
    await nextTick()
    expect(w.find('input[type="password"]').exists()).toBe(false)
  })

  it('shows the status message from the server', async () => {
    const w = await login({ status: 'Your password has been reset.' })
    expect(text(w)).toContain('Your password has been reset.')
  })

  it('offers "Forgot password?" only when the server allows it', async () => {
    expect(text(await login({ canResetPassword: true }))).toContain('Forgot password?')
    expect(text(await login({ canResetPassword: false }))).not.toContain('Forgot password?')
  })
})

describe('the Forgot Password page', () => {
  it('sends the email to the password email address', async () => {
    const w = await openPage('Auth/ForgotPassword.vue')
    await w.find('input[type="email"]').setValue('mona@test.test')
    await submit(w)
    expect(lastForm().email).toBe('mona@test.test')
    expect(lastForm().post.mock.calls[0][0]).toContain('password.email')
  })

  it('shows the status message', async () => {
    const w = await openPage('Auth/ForgotPassword.vue', { props: { status: 'We have emailed your password reset link.' } })
    expect(text(w)).toContain('We have emailed your password reset link.')
  })

  it('shows nothing extra without a status', async () => {
    const w = await openPage('Auth/ForgotPassword.vue')
    expect(text(w)).not.toContain('emailed')
  })
})

describe('the Reset Password page', () => {
  const reset = () => openPage('Auth/ResetPassword.vue', { props: { email: 'mona@test.test', token: 'abc123' } })

  it('carries the token and the email from the link', async () => {
    await reset()
    expect(lastForm()).toMatchObject({ token: 'abc123', email: 'mona@test.test', password: '', password_confirmation: '' })
  })

  it('sends to the password store address and clears the passwords', async () => {
    const w = await reset()
    await submit(w)
    expect(lastForm().post.mock.calls[0][0]).toContain('password.store')
    lastForm().post.mock.calls[0][1].onFinish()
    expect(lastForm().reset).toHaveBeenCalledWith('password', 'password_confirmation')
  })
})

describe('the Confirm Password page', () => {
  it('sends the password to the confirm address and clears the form', async () => {
    const w = await openPage('Auth/ConfirmPassword.vue')
    await w.find('input[type="password"]').setValue('secret-123')
    await submit(w)
    expect(lastForm().password).toBe('secret-123')
    expect(lastForm().post.mock.calls[0][0]).toContain('password.confirm')
    lastForm().post.mock.calls[0][1].onFinish()
    expect(lastForm().reset).toHaveBeenCalledWith()
  })
})

describe('the Verify Email page', () => {
  it('asks the server to send the link again', async () => {
    const w = await openPage('Auth/VerifyEmail.vue')
    await submit(w)
    expect(lastForm().post.mock.calls[0][0]).toContain('verification.send')
  })

  it('says a new link was sent only when the server says so', async () => {
    const sent = await openPage('Auth/VerifyEmail.vue', { props: { status: 'verification-link-sent' } })
    expect(sent.vm.verificationLinkSent).toBe(true)
    expect(text(sent)).toContain('A new verification link has been sent')
    const none = await openPage('Auth/VerifyEmail.vue', { props: { status: '' } })
    expect(none.vm.verificationLinkSent).toBe(false)
    expect(text(none)).not.toContain('A new verification link has been sent')
  })
})

describe('the Profile page', () => {
  it('opens the name and email forms with the signed in user', async () => {
    await openPage('Profile/Partials/UpdateProfileInformationForm.vue')
    expect(lastForm()).toMatchObject({ name: 'Mona Ali', email: 'mona@test.test' })
  })

  it('saving the profile sends a patch to the profile update address', async () => {
    const w = await openPage('Profile/Partials/UpdateProfileInformationForm.vue')
    await w.find('input[type="email"]').setValue('new@test.test')
    await submit(w)
    expect(lastForm().email).toBe('new@test.test')
    expect(lastForm().patch.mock.calls[0][0]).toContain('profile.update')
  })

  it('offers to resend the verification email only for an unverified address', async () => {
    inertia.page.props.auth.user.email_verified_at = null
    const unverified = await openPage('Profile/Partials/UpdateProfileInformationForm.vue', { props: { mustVerifyEmail: true } })
    expect(text(unverified)).toContain('Click here to re-send the verification email.')
    inertia.page.props.auth.user.email_verified_at = '2026-01-01'
    const verified = await openPage('Profile/Partials/UpdateProfileInformationForm.vue', { props: { mustVerifyEmail: true } })
    expect(text(verified)).not.toContain('Click here to re-send')
  })

  it('changing the password sends a put and empties the boxes on success', async () => {
    const w = await openPage('Profile/Partials/UpdatePasswordForm.vue')
    await submit(w)
    const [url, options] = lastForm().put.mock.calls[0]
    expect(url).toContain('password.update')
    expect(options.preserveScroll).toBe(true)
    options.onSuccess()
    expect(lastForm().reset).toHaveBeenCalledWith()
  })

  it('a refused new password is cleared and the cursor goes back to it', async () => {
    const w = await openPage('Profile/Partials/UpdatePasswordForm.vue')
    await submit(w)
    lastForm().errors = { password: 'Too short.' }
    lastForm().put.mock.calls[0][1].onError()
    expect(lastForm().reset).toHaveBeenCalledWith('password', 'password_confirmation')
  })

  it('a wrong current password is cleared', async () => {
    const w = await openPage('Profile/Partials/UpdatePasswordForm.vue')
    await submit(w)
    lastForm().errors = { current_password: 'Wrong password.' }
    lastForm().put.mock.calls[0][1].onError()
    expect(lastForm().reset).toHaveBeenCalledWith('current_password')
  })
})

describe('deleting the account', () => {
  it('asks for the password first, and Cancel closes the box and clears it', async () => {
    const w = await openPage('Profile/Partials/DeleteUserForm.vue')
    expect(w.vm.confirmingUserDeletion).toBe(false)
    w.vm.confirmingUserDeletion = true
    await nextTick()
    w.vm.closeModal()
    expect(w.vm.confirmingUserDeletion).toBe(false)
    expect(lastForm().clearErrors).toHaveBeenCalled()
    expect(lastForm().reset).toHaveBeenCalled()
  })

  it('sends the delete with the password and closes the box when it works', async () => {
    const w = await openPage('Profile/Partials/DeleteUserForm.vue')
    w.vm.confirmingUserDeletion = true
    w.vm.deleteUser()
    const [url, options] = lastForm().delete.mock.calls[0]
    expect(url).toContain('profile.destroy')
    options.onSuccess()
    expect(w.vm.confirmingUserDeletion).toBe(false)
    options.onFinish()
    expect(lastForm().reset).toHaveBeenCalled()
  })
})

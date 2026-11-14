// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the Users screens
//  Location: tests/js/users/UsersPages.test.js
//
//  The users list (search, filters, roles, activate / deactivate, delete),
//  the user form (role description, quota bar and limit, super admin's
//  max-users box, show / hide password) and what Create and Edit send.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { nextTick, reactive } from 'vue'
import { mount } from '@vue/test-utils'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { openPage, button, text } from '../helpers/behaviour.js'
import UserForm from '@/Pages/Users/UserForm.vue'

const U = (id, name, role, extra = {}) => ({ id, name, email: `${name.split(' ')[0].toLowerCase()}@test.test`, role, company_id: 1, is_active: true, ...extra })
const USERS = [
  U(1, 'Mona Ali', 'company_admin'),
  U(2, 'Omar Hassan', 'manager', { is_active: false }),
  U(3, 'Sara Nabil', 'analyst', { company_id: 2 }),
  U(4, 'Karim Fathy', 'viewer'),
]
const COMPANIES = [{ id: 1, name: 'Nile' }, { id: 2, name: 'Delta' }]
const ROLES = [
  { value: 'company_admin', label: 'Company Admin', description: 'Runs the company.' },
  { value: 'manager', label: 'Manager', description: 'Manages studies.' },
  { value: 'viewer', label: 'Viewer', description: 'Reads only.' },
]
const list = (extra = {}) => openPage('Users/Index.vue', { props: { users: USERS, companies: COMPANIES, authRole: 'super_admin', myCompanyId: 1, ...extra } })
const names = (w) => w.vm.filteredUsers.map((u) => u.name)

beforeEach(() => resetInertia())

describe('the users list', () => {
  it('shows every user at first', async () => {
    const w = await list()
    expect(names(w)).toHaveLength(4)
    expect(text(w)).toContain('Mona Ali')
  })

  it('search finds a user by name or by email', async () => {
    const w = await list()
    w.vm.search = 'OMAR'
    expect(names(w)).toEqual(['Omar Hassan'])
    w.vm.search = 'sara@test'
    expect(names(w)).toEqual(['Sara Nabil'])
  })

  it('filters by company, by role and by active status', async () => {
    const w = await list()
    w.vm.filterCompany = 2
    expect(names(w)).toEqual(['Sara Nabil'])
    w.vm.filterCompany = ''
    w.vm.filterRole = 'manager'
    expect(names(w)).toEqual(['Omar Hassan'])
    w.vm.filterRole = ''
    w.vm.filterStatus = 'inactive'
    expect(names(w)).toEqual(['Omar Hassan'])
    w.vm.filterStatus = 'active'
    expect(names(w)).toEqual(['Mona Ali', 'Sara Nabil', 'Karim Fathy'])
  })

  it('combines the filters', async () => {
    const w = await list()
    w.vm.filterCompany = 1
    w.vm.filterStatus = 'active'
    w.vm.search = 'a'
    expect(names(w)).toEqual(['Mona Ali', 'Karim Fathy'])
  })

  it('the screen follows the filter', async () => {
    const w = await list()
    w.vm.filterRole = 'viewer'
    await nextTick()
    expect(text(w)).toContain('Karim Fathy')
    expect(text(w)).not.toContain('Mona Ali')
  })

  it('only the super admin and company admins can manage users', async () => {
    expect((await list({ authRole: 'super_admin' })).vm.canManageUsers).toBe(true)
    expect((await list({ authRole: 'company_admin' })).vm.canManageUsers).toBe(true)
    expect((await list({ authRole: 'manager' })).vm.canManageUsers).toBe(false)
    expect((await list({ authRole: 'viewer' })).vm.canManageUsers).toBe(false)
  })

  it('names the roles and keeps an unknown one as it is', async () => {
    const w = await list()
    expect(w.vm.roleLabel('company_admin')).toBe('Company Admin')
    expect(w.vm.roleLabel('analyst')).toBe('Analyst')
    expect(w.vm.roleLabel('auditor')).toBe('auditor')
  })

  it('gives each role its own badge colour and an unknown role the viewer colour', async () => {
    const w = await list()
    expect(w.vm.roleBadgeClass('company_admin')).toContain('text-blue-300')
    expect(w.vm.roleBadgeClass('manager')).toContain('text-violet-300')
    expect(w.vm.roleBadgeClass('analyst')).toContain('text-amber-300')
    expect(w.vm.roleBadgeClass('viewer')).toContain('text-slate-400')
    expect(w.vm.roleBadgeClass('auditor')).toContain('text-slate-400')
  })

  it('writes two capital letters as the initials', async () => {
    const w = await list()
    expect(w.vm.initials('mona ali hassan')).toBe('MA')
    expect(w.vm.initials('Solo')).toBe('S')
  })
})

describe('the actions', () => {
  it('activate / deactivate sends a patch for that user and keeps the scroll position', async () => {
    const w = await list()
    w.vm.toggleActive(USERS[1])
    const [url, body, options] = inertia.router.patch.mock.calls[0]
    expect(body).toEqual({})
    expect(url).toContain('users.toggle-active')
    expect(url).toContain('2')
    expect(options).toEqual({ preserveScroll: true })
  })

  it('delete asks first, then sends the delete for that user', async () => {
    const w = await list()
    w.vm.confirmDelete(USERS[2])
    expect(w.vm.deleteTarget.id).toBe(3)
    expect(inertia.router.delete).not.toHaveBeenCalled()
    w.vm.doDelete()
    const [url, options] = inertia.router.delete.mock.calls[0]
    expect(url).toContain('users.destroy')
    expect(url).toContain('3')
    options.onFinish()
    expect(w.vm.deleteTarget).toBeNull()
  })
})

describe('the user form', () => {
  const blank = (extra = {}) => reactive({ name: '', email: '', password: '', password_confirmation: '', company_id: 1, role: null, job_title: '', phone: '', is_active: true, max_users: null, ...extra })
  const form = (f, props = {}) => mount(UserForm, { props: { form: f, errors: {}, companies: COMPANIES, roles: ROLES, authRole: 'super_admin', ...props }, global: { config: { warnHandler: () => {} } } })

  it('describes the role that is chosen', async () => {
    const f = blank()
    const w = form(f)
    expect(text(w)).not.toContain('Runs the company.')
    f.role = 'company_admin'
    await nextTick()
    expect(text(w)).toContain('Company Admin: Runs the company.')
  })

  it('lets only the super admin choose the company', () => {
    expect(form(blank(), { authRole: 'super_admin' }).find('select[disabled]').exists()).toBe(false)
    expect(form(blank(), { authRole: 'company_admin' }).find('select[disabled]').exists()).toBe(true)
  })

  it('asks the super admin for a user limit when the role is Company Admin', async () => {
    const f = blank({ role: 'company_admin' })
    const w = form(f)
    expect(text(w)).toContain('Set how many users this Company Admin is allowed to create.')
    f.role = 'viewer'
    await nextTick()
    expect(text(w)).not.toContain('Set how many users this Company Admin is allowed to create.')
  })

  it('does not ask a company admin for a user limit', () => {
    expect(text(form(blank({ role: 'company_admin' }), { authRole: 'company_admin' }))).not.toContain('Set how many users')
  })

  it('warns when the company already has two or more Company Admins', () => {
    const w = form(blank({ role: 'company_admin' }), { adminCount: 2 })
    expect(text(w)).toContain('This company has 2 of 3 allowed Company Admins.')
    expect(text(form(blank({ role: 'company_admin' }), { adminCount: 1 }))).not.toContain('allowed Company Admins')
    expect(text(form(blank({ role: 'manager' }), { adminCount: 3 }))).not.toContain('allowed Company Admins')
  })

  it.each([[0, 10, 0, 'bg-blue-500'], [5, 10, 50, 'bg-blue-500'], [8, 10, 80, 'bg-amber-500'], [10, 10, 100, 'bg-red-500'], [15, 10, 100, 'bg-red-500']])(
    'with %s of %s users the quota bar is %s%% and %s', (count, limit, percent, colour) => {
      const w = form(blank(), { authRole: 'company_admin', userCount: count, userLimit: limit })
      expect(w.vm.barPercent).toBe(percent)
      expect(w.vm.barColor).toBe(colour)
    })

  it('shows a company admin how many user slots remain', () => {
    const w = form(blank(), { authRole: 'company_admin', userCount: 7, userLimit: 10 })
    expect(text(w)).toContain('7 / 10')
    expect(text(w)).toContain('3 user slots remaining.')
    expect(text(form(blank(), { authRole: 'company_admin', userCount: 9, userLimit: 10 }))).toContain('1 user slot remaining.')
  })

  it('at the limit, says so and switches the Save button off', async () => {
    const w = form(blank(), { authRole: 'company_admin', userCount: 10, userLimit: 10 })
    expect(w.vm.isAtLimit).toBe(true)
    expect(text(w)).toContain('You have reached your limit of 10 users.')
    expect(w.findAll('button').find((b) => b.attributes('title')?.includes('User limit reached')).attributes('disabled')).toBeDefined()
  })

  it('has no limit for a company admin without a limit, and none for the super admin', () => {
    expect(form(blank(), { authRole: 'company_admin', userLimit: null, userCount: 99 }).vm.isAtLimit).toBe(false)
    expect(form(blank(), { authRole: 'super_admin', userLimit: 1, userCount: 5 }).vm.isAtLimit).toBe(false)
    expect(text(form(blank(), { authRole: 'company_admin', userLimit: null }))).not.toContain('slots remaining')
  })

  it('shows and hides the password', async () => {
    const w = form(blank())
    expect(w.findAll('input[type="password"]').length).toBeGreaterThanOrEqual(2)
    await w.find('button[type="button"]').trigger('click')
    expect(w.findAll('input[type="password"]')).toHaveLength(0)
    await w.find('button[type="button"]').trigger('click')
    expect(w.findAll('input[type="password"]').length).toBeGreaterThanOrEqual(2)
  })

  it('on an edit says a blank password keeps the old one', () => {
    expect(text(form(blank(), { isEdit: true }))).toContain('Leave')
  })

  it('shows the server errors next to the fields', () => {
    const w = form(blank(), { errors: { name: 'Name is required.', email: 'Email taken.', password: 'Too short.', role: 'Pick a role.' } })
    for (const t of ['Name is required.', 'Email taken.', 'Too short.', 'Pick a role.']) expect(text(w)).toContain(t)
  })

  it('the Save button tells the page to submit, unless it is busy', async () => {
    const w = form(blank(), { processing: false })
    await w.findAll('button').find((b) => b.attributes('type') !== 'button' || b.text().includes('Save')).trigger('click')
    expect(w.emitted('submit')).toBeTruthy()
    const busy = form(blank(), { processing: true })
    expect(busy.findAll('button').some((b) => b.attributes('disabled') !== undefined)).toBe(true)
  })
})

describe('the Create User page', () => {
  const create = (extra = {}) => openPage('Users/Create.vue', { props: { companies: COMPANIES, roles: ROLES, authRole: 'company_admin', myCompanyId: 1, ...extra } })

  it('starts empty, in the admin\'s own company, and active', async () => {
    await create()
    expect(inertia.forms.at(-1)).toMatchObject({ name: '', email: '', password: '', company_id: 1, role: null, is_active: true, max_users: null })
  })

  it('saves to the user store address', async () => {
    const w = await create()
    w.vm.submit()
    expect(inertia.forms.at(-1).post.mock.calls[0][0]).toContain('users.store')
  })

  it('shows the quota the server sent', async () => {
    const w = await create({ userLimit: 5, userCount: 4 })
    expect(text(w)).toContain('4 / 5')
  })
})

describe('the Edit User page', () => {
  const user = { id: 8, name: 'Omar Hassan', email: 'omar@test.test', company_id: 1, role: 'manager', job_title: 'Analyst', is_active: false, max_users: 3 }
  const edit = () => openPage('Users/Edit.vue', { props: { user, companies: COMPANIES, roles: ROLES, authRole: 'super_admin', myCompanyId: 1 } })

  it('opens with the saved details and no password', async () => {
    await edit()
    expect(inertia.forms.at(-1)).toMatchObject({ name: 'Omar Hassan', email: 'omar@test.test', role: 'manager', job_title: 'Analyst', is_active: false, max_users: 3, password: '', password_confirmation: '' })
  })

  it('saves to the update address of that user', async () => {
    const w = await edit()
    w.vm.submit()
    const put = inertia.forms.at(-1).put
    expect(put.mock.calls[0][0]).toContain('users.update')
    expect(put.mock.calls[0][0]).toContain('8')
  })
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: pages that are translated into Arabic
//  Location: tests/js/language/ArabicPages.test.js
//
//  Every page listed in TRANSLATED is opened in Arabic. The screen must show
//  Arabic words, and none of the English wording of that page may be left on it
//  (data such as names and e-mail addresses is not translated, only the screen).
//  When a page is translated, add it to TRANSLATED.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { resetInertia } from '../helpers/inertia.js'
import { openPage, text } from '../helpers/behaviour.js'
import en from '@/i18n/en.js'

const ARABIC_LETTERS = /[؀-ۿ]/
const U = (id, name, role, extra = {}) => ({ id, name, email: `${name.split(' ')[0].toLowerCase()}@test.test`, role, company_id: 1, is_active: true, ...extra })
const USERS = [U(1, 'Mona Ali', 'company_admin'), U(2, 'Omar Hassan', 'manager', { is_active: false })]
const ROLES = [
  { value: 'company_admin', label: 'Company Admin', description: 'Full access + can manage users (max 3 per company)' },
  { value: 'viewer', label: 'Viewer', description: 'Read-only access to results and reports' },
]
const COMPANIES = [{ id: 1, name: 'Nile' }]
const USER_PROPS = { companies: COMPANIES, roles: ROLES, authRole: 'super_admin', userLimit: 5, userCount: 2, adminCount: 2 }

// page name -> props, and the English texts that must NOT be visible in Arabic
const english = (obj, keys) => keys.map((k) => k.split('.').reduce((o, p) => o[p], obj))
const TRANSLATED = {
  'Users/Index.vue': { props: { users: USERS, companies: COMPANIES, authRole: 'super_admin', myCompanyId: 1 },
    banned: english(en, ['users.administration', 'users.addUser', 'users.allCompanies', 'users.allRoles', 'users.allStatus', 'roles.company_admin', 'roles.manager', 'common.inactive']) },
  'Users/Create.vue': { props: USER_PROPS,
    banned: english(en, ['users.basicInfo', 'users.fullName', 'users.emailAddress', 'users.companyAndRole', 'users.selectCompany', 'users.creationLimit', 'users.userQuota', 'users.confirmPassword', 'users.addUser', 'common.cancel']) },
  'Users/Edit.vue': { props: { ...USER_PROPS, user: USERS[0], authRole: 'company_admin' },
    banned: english(en, ['users.basicInfo', 'users.fullName', 'users.resetPassword', 'users.keepPassword', 'users.userQuota', 'common.saveChanges', 'common.cancel']) },
}

beforeEach(() => resetInertia())

describe('translated pages in Arabic', () => {
  for (const [name, { props, banned }] of Object.entries(TRANSLATED)) {
    it(`${name} shows Arabic and no leftover English`, async () => {
      const w = await openPage(name, { props, locale: 'ar' })
      expect(w.problems ?? []).toEqual([])
      const shown = text(w)
      expect(ARABIC_LETTERS.test(shown)).toBe(true)
      const left = banned.filter((phrase) => shown.includes(phrase))
      expect(left, `${name} still shows English text`).toEqual([])
    })
  }

  it('the role names and descriptions sent by the server are shown in Arabic', async () => {
    const w = await openPage('Users/Create.vue', { props: { ...USER_PROPS, form: undefined }, locale: 'ar' })
    const options = w.findAll('option').map((o) => o.text())
    expect(options).toContain(en.roles.company_admin === 'Company Admin' ? 'مدير الشركة' : '')
    expect(options).not.toContain('Company Admin')
  })
})

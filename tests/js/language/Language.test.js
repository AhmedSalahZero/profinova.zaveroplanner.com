// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: Arabic and English
//  Location: tests/js/language/Language.test.js
//
//  Checks: the two translation files match each other, switching language
//  turns the page right-to-left and back, the choice is remembered, and the
//  language button in the top bar really changes the words on the screen.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { h } from 'vue'
import { inertia } from '../helpers/inertia.js'
import { knownIssue } from '../helpers/known-issue.js'
import i18n, { setLocale } from '@/i18n/index.js'
import en from '@/i18n/en.js'
import ar from '@/i18n/ar.js'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'

const flat = (obj, prefix = '') =>
  Object.entries(obj).flatMap(([k, v]) => (v && typeof v === 'object' ? flat(v, `${prefix}${k}.`) : [[`${prefix}${k}`, v]]))
const EN = Object.fromEntries(flat(en))
const AR = Object.fromEntries(flat(ar))
const ARABIC_LETTERS = /[؀-ۿ]/
const placeholders = (text) => (String(text).match(/\{[^}]+\}/g) ?? []).sort().join(',')

beforeEach(() => {
  setLocale('en')
  localStorage.clear()
  // the shell asks the server for the number of open tasks; none here
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ json: () => Promise.resolve({ count: 0 }) })))
})

afterEach(() => {
  vi.unstubAllGlobals()
  document.documentElement.classList.remove('zv', 'sn-min')
})

// the ZAVERO shell, as every page inside the app shows it
function mountShell() {
  return mount(ZaveroLayout, {
    global: { plugins: [i18n, createPinia()], stubs: { SubscriptionNote: true }, config: { warnHandler: () => {} } },
    slots: { default: () => h('div', 'body') },
    attachTo: document.body,
  })
}

// ───────────────────────────────────────────────────────────────────
describe('the two translation files', () => {
  it('have the same number of texts', () => {
    expect(Object.keys(AR).length).toBe(Object.keys(EN).length)
    expect(Object.keys(EN).length).toBeGreaterThan(100)
  })

  it('every English text has an Arabic text', () => {
    const missing = Object.keys(EN).filter((k) => !(k in AR))
    expect(missing).toEqual([])
  })

  it('there is no Arabic text without an English one', () => {
    const extra = Object.keys(AR).filter((k) => !(k in EN))
    expect(extra).toEqual([])
  })

  it('no text is empty in either language', () => {
    const empty = [...Object.entries(EN), ...Object.entries(AR)].filter(([, v]) => !String(v).trim()).map(([k]) => k)
    expect(empty).toEqual([])
  })

  it('every Arabic text really contains Arabic letters (nothing left in English by mistake)', () => {
    const notArabic = Object.entries(AR).filter(([, v]) => !ARABIC_LETTERS.test(String(v))).map(([k, v]) => `${k} = ${v}`)
    expect(notArabic).toEqual([])
  })

  it('no English text contains Arabic letters', () => {
    const wrong = Object.entries(EN).filter(([, v]) => ARABIC_LETTERS.test(String(v))).map(([k]) => k)
    expect(wrong).toEqual([])
  })

  it('placeholders such as {name} are the same in both languages', () => {
    const different = Object.keys(EN).filter((k) => k in AR && placeholders(EN[k]) !== placeholders(AR[k]))
    expect(different).toEqual([])
  })

  it('the menu words exist in both languages', () => {
    ;['nav.dashboard', 'nav.companies', 'nav.users', 'nav.myTasks', 'nav.profile', 'nav.logout'].forEach((key) => {
      expect(EN[key], `English ${key}`).toBeTruthy()
      expect(AR[key], `Arabic ${key}`).toBeTruthy()
    })
  })
})

// ───────────────────────────────────────────────────────────────────
describe('switching the language', () => {
  const html = document.documentElement

  it('English is left-to-right', () => {
    setLocale('en')
    expect(html.getAttribute('dir')).toBe('ltr')
    expect(html.getAttribute('lang')).toBe('en')
  })

  it('Arabic turns the whole page right-to-left', () => {
    setLocale('ar')
    expect(html.getAttribute('dir')).toBe('rtl')
    expect(html.getAttribute('lang')).toBe('ar')
  })

  it('switching back to English restores left-to-right', () => {
    setLocale('ar')
    setLocale('en')
    expect(html.getAttribute('dir')).toBe('ltr')
    expect(html.getAttribute('lang')).toBe('en')
  })

  it('the words change with the language', () => {
    expect(i18n.global.t('nav.users')).toBe(EN['nav.users'])
    setLocale('ar')
    expect(i18n.global.t('nav.users')).toBe(AR['nav.users'])
    setLocale('en')
    expect(i18n.global.t('nav.users')).toBe(EN['nav.users'])
  })

  it('the choice is remembered for the next visit', () => {
    setLocale('ar')
    expect(localStorage.getItem('fv_locale')).toBe('ar')
    setLocale('en')
    expect(localStorage.getItem('fv_locale')).toBe('en')
  })

  it('English is the fallback when a text is missing in Arabic', () => {
    expect(i18n.global.fallbackLocale.value).toBe('en')
  })

  it('a missing text shows its key instead of crashing the page', () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
    expect(i18n.global.t('this.key.does.not.exist')).toBe('this.key.does.not.exist')
    warn.mockRestore()
  })

  it('opens in the language saved last time', async () => {
    localStorage.setItem('fv_locale', 'ar')
    vi.resetModules()
    const fresh = (await import('@/i18n/index.js')).default
    expect(fresh.global.locale.value).toBe('ar')
  })

  it('opens in English when nothing was saved', async () => {
    localStorage.removeItem('fv_locale')
    vi.resetModules()
    const fresh = (await import('@/i18n/index.js')).default
    expect(fresh.global.locale.value).toBe('en')
  })
})

// ───────────────────────────────────────────────────────────────────
describe('the language button in the top bar', () => {
  function mountTopBar() {
    inertia.page.props = {
      auth: { user: { id: 1, name: 'Mona Ali', email: 'm@x.test', is_super_admin: true, role: 'company_admin', company_id: null } },
      enabledFeatures: null,
    }
    window.history.pushState({}, '', '/companies')
    return mountShell()
  }
  // the two language buttons: the one in use is pressed, the other one is the choice a click makes
  const active = (w) => w.find('.top-lang button[aria-pressed="true"]')
  const other = (w) => w.find('.top-lang button[aria-pressed="false"]')
  const topLinks = (w) => w.find('nav.tabbar').findAll('a').map((a) => a.text().replace(/\s+/g, ' ').trim())

  it('starts in English: shows EN as active and Arabic as the other choice', () => {
    const w = mountTopBar()
    expect(active(w).text()).toBe('EN')
    expect(other(w).text()).toBe('ع')
  })

  it('one click switches to Arabic: the page turns right-to-left and the button flips', async () => {
    const w = mountTopBar()
    await other(w).trigger('click')
    expect(document.documentElement.getAttribute('dir')).toBe('rtl')
    expect(active(w).text()).toBe('ع')
    expect(other(w).text()).toBe('EN')
  })

  it('a second click returns to English', async () => {
    const w = mountTopBar()
    await other(w).trigger('click')
    await other(w).trigger('click')
    expect(document.documentElement.getAttribute('dir')).toBe('ltr')
    expect(active(w).text()).toBe('EN')
  })

  it('the translated menu words change: Companies and Users', async () => {
    const w = mountTopBar()
    expect(topLinks(w)).toEqual(expect.arrayContaining([EN['nav.companies'], EN['nav.users']]))
    await other(w).trigger('click')
    expect(topLinks(w)).toEqual(expect.arrayContaining([AR['nav.companies'], AR['nav.users']]))
  })

  it('"My Tasks" changes to Arabic', async () => {
    const w = mountTopBar()
    await other(w).trigger('click')
    expect(topLinks(w)).toContain(AR['nav.myTasks'])
  })

  it('the language is remembered after a click', async () => {
    const w = mountTopBar()
    await other(w).trigger('click')
    expect(localStorage.getItem('fv_locale')).toBe('ar')
  })

  it('the button tells the user where it leads, in the language of the destination', async () => {
    const w = mountTopBar()
    expect(other(w).attributes('title')).toBe('Switch to Arabic')
    await other(w).trigger('click')
    expect(other(w).attributes('title')).toBe('التبديل إلى الإنجليزية')
  })
})

// ───────────────────────────────────────────────────────────────────
//  What does NOT change when the user picks Arabic. The translation files
//  already hold the Arabic words for most of these; the screens simply do
//  not use them yet. Listed here so we can see it turn green when done.
// ───────────────────────────────────────────────────────────────────
describe('words that should follow the language but still stay in English', () => {
  function layoutIn(locale) {
    inertia.page.props = {
      auth: { user: { id: 1, name: 'Mona', email: 'm@x.test', is_super_admin: false, role: 'company_admin', company_id: 7 } },
      enabledFeatures: null,
    }
    window.history.pushState({}, '', '/dashboard')
    setLocale(locale)
    return mountShell()
  }

  it('the Dashboard link in the top bar', (ctx) => {
    const w = layoutIn('ar')
    const dashboard = w.find('nav.tabbar').find('a').text().replace(/\s+/g, ' ').trim()
    knownIssue(ctx, 'the "Dashboard" link stays English in Arabic although nav.dashboard exists in ar.js', () => {
      expect(dashboard).toBe(AR['nav.dashboard'])
    })
    expect(dashboard).toBe(AR['nav.dashboard'])
  })

  it('the module names in the side menu', (ctx) => {
    const w = layoutIn('ar')
    const labels = w.find('aside').findAll('a .sn-t').map((a) => a.text().trim())
    const stillEnglish = labels.filter((l) => !ARABIC_LETTERS.test(l))
    knownIssue(ctx, `side menu stays English in Arabic (${stillEnglish.length} of ${labels.length} entries)`, () => {
      expect(stillEnglish).toEqual([])
    })
    expect(stillEnglish).toEqual([])
  })

  it('the tab names of the study menu', (ctx) => {
    setLocale('ar')
    const w = mount(StudyBar, { props: { companyId: 7, studyId: 9, streams: ['leasing'], statuses: {} }, attachTo: document.body })
    const tabs = w.findAll('.snav-bar a, .snav-bar [data-nav]').map((e) => e.text().replace(/\s+/g, ' ').trim()).filter(Boolean)
    const stillEnglish = tabs.filter((t) => !ARABIC_LETTERS.test(t))
    knownIssue(ctx, `study menu stays English in Arabic (${stillEnglish.length} of ${tabs.length} tabs)`, () => {
      expect(stillEnglish).toEqual([])
    })
    expect(stillEnglish).toEqual([])
  })
})

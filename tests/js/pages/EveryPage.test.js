// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: EVERY page of the app opens
//  Location: tests/js/pages/EveryPage.test.js
//
//  The list of pages is found automatically (every .vue file inside
//  resources/js/Pages), so a page added tomorrow is tested tomorrow with
//  no extra work. Each page is opened in English and in Arabic, and the
//  test fails if the page crashes while it is being built or shown.
//
//  This proves the page OPENS. What each page DOES is tested in the other
//  folders (menu, Save & Next, status dots, KPI cards, statement form...).
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { createPinia } from 'pinia'
import { inertia } from '../helpers/inertia.js'
import { STANDARD, PAGE_PROPS, SERVER_ANSWER } from '../helpers/pageProps.js'
import i18n, { setLocale } from '@/i18n/index.js'

// No real network: every request a page makes at start-up gets a standard (empty) answer.
vi.mock('axios', () => {
  const answer = () => Promise.resolve({ data: SERVER_ANSWER, status: 200 })
  const api = { get: answer, post: answer, put: answer, patch: answer, delete: answer, create: () => api, defaults: { headers: { common: {} } }, interceptors: { request: { use() {} }, response: { use() {} } } }
  return { default: api, ...api }
})
// jsdom cannot draw. Give charts a canvas that accepts every drawing command and ignores it.
const drawing = new Proxy(function () {}, { get: (_, k) => (k === 'canvas' ? document.createElement('canvas') : drawing), apply: () => drawing, set: () => true })
HTMLCanvasElement.prototype.getContext = () => drawing

const loaders = import.meta.glob('../../../resources/js/Pages/**/*.vue')
const PAGES = Object.keys(loaders).map((p) => p.split('/resources/js/Pages/')[1]).sort()

const Shell = defineComponent({
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

// Give the page the data it declares, the way the server would.
function propsFor(name, component) {
  const declared = component.props ?? {}
  const list = Array.isArray(declared) ? Object.fromEntries(declared.map((k) => [k, {}])) : declared
  const props = {}
  for (const [key, spec] of Object.entries(list)) {
    const s = spec && typeof spec === 'object' && !Array.isArray(spec) ? spec : { type: spec }
    if (key in STANDARD) { props[key] = structuredClone(STANDARD[key]); continue }
    if ('default' in s) continue                         // the page has its own default
    const type = Array.isArray(s.type) ? s.type[0] : s.type
    props[key] = type === Array ? [] : type === Object ? {} : type === String ? '' : type === Number ? 0 : type === Boolean ? false : null
  }
  return { ...props, ...(PAGE_PROPS[name] ?? {}) }
}

async function openPage(name, locale) {
  setLocale(locale)
  const { default: component } = await loaders[Object.keys(loaders).find((k) => k.endsWith(`/Pages/${name}`))]()
  const problems = []
  const wrapper = mount(component, {
    props: propsFor(name, component),
    global: {
      plugins: [i18n, createPinia()],
      mocks: { route: globalThis.route, $page: inertia.page },
      stubs: { AuthenticatedLayout: Shell, ZaveroLayout: Shell, GuestLayout: Shell, StudyBar: true },
      config: { warnHandler: () => {}, errorHandler: (e) => problems.push(e?.stack ?? String(e)) },
    },
  })
  await flushPromises()
  return { wrapper, problems }
}

afterEach(() => setLocale('en'))

describe('finding the pages', () => {
  it('finds every page of the app', () => {
    expect(PAGES.length).toBeGreaterThanOrEqual(83)
    expect(PAGES).toContain('Auth/Login.vue')
    expect(PAGES).toContain('FinancialStudies/FinancialResults.vue')
    expect(PAGES).toContain('Kpi/Dashboard.vue')
  })
})

describe('every page opens in English', () => {
  it.each(PAGES)('%s', async (name) => {
    const { wrapper, problems } = await openPage(name, 'en')
    expect(problems, `${name} crashed while opening`).toEqual([])
    expect(wrapper.html().length, `${name} showed nothing`).toBeGreaterThan(20)
  })
})

describe('every page opens in Arabic', () => {
  it.each(PAGES)('%s', async (name) => {
    const { wrapper, problems } = await openPage(name, 'ar')
    expect(problems, `${name} crashed while opening in Arabic`).toEqual([])
    expect(document.documentElement.getAttribute('dir')).toBe('rtl')
    expect(wrapper.html().length).toBeGreaterThan(20)
  })
})

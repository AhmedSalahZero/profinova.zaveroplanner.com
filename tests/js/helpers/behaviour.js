// Shared tools for the "what does the page DO" tests.
//
//   openPage('Tools/DiscountCalculator.vue', { props })   opens a real page
//   http.post / http.get ...                              spies for every axios request
//   button(w, 'Calculate')                                finds a button by its words
//   type(w, selector, value)                              types into a box
import { vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { createPinia } from 'pinia'
import { inertia } from './inertia.js'
import { STANDARD, PAGE_PROPS, SERVER_ANSWER } from './pageProps.js'
import i18n, { setLocale } from '@/i18n/index.js'

// ── axios: every request is recorded, the answer is set by the test ─────────
export const http = { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }
export function resetHttp(answer = { data: SERVER_ANSWER, status: 200 }) {
  for (const f of Object.values(http)) { f.mockReset(); f.mockImplementation(() => Promise.resolve(answer)) }
}
export function axiosModule() {
  const api = { ...http, create: () => api, defaults: { headers: { common: {} } }, interceptors: { request: { use() {} }, response: { use() {} } } }
  return { default: api, ...api }
}
// a failed request the way axios reports it
export const serverRefuses = (data, status = 422) => Promise.reject({ response: { status, data } })

// ── opening a page ──────────────────────────────────────────────────────────
const loaders = import.meta.glob('../../../resources/js/Pages/**/*.vue')
const Shell = defineComponent({
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

function defaultProps(name, component) {
  const declared = component.props ?? {}
  const list = Array.isArray(declared) ? Object.fromEntries(declared.map((k) => [k, {}])) : declared
  const props = {}
  for (const [key, spec] of Object.entries(list)) {
    const s = spec && typeof spec === 'object' && !Array.isArray(spec) ? spec : { type: spec }
    if (key in STANDARD) { props[key] = structuredClone(STANDARD[key]); continue }
    if ('default' in s) continue
    const type = Array.isArray(s.type) ? s.type[0] : s.type
    props[key] = type === Array ? [] : type === Object ? {} : type === String ? '' : type === Number ? 0 : type === Boolean ? false : null
  }
  return { ...props, ...(PAGE_PROPS[name] ?? {}) }
}

export async function openPage(name, { props = {}, locale = 'en', page = {} } = {}) {
  setLocale(locale)
  Object.assign(inertia.page.props, page)
  const key = Object.keys(loaders).find((k) => k.endsWith(`/Pages/${name}`))
  if (!key) throw new Error(`No page called ${name}`)
  const { default: component } = await loaders[key]()
  const problems = []
  const wrapper = mount(component, {
    props: { ...defaultProps(name, component), ...props },
    attachTo: document.body,
    global: {
      plugins: [i18n, createPinia()],
      mocks: { route: globalThis.route, $page: inertia.page },
      stubs: { AuthenticatedLayout: Shell, ZaveroLayout: Shell, GuestLayout: Shell, StudyBar: true },
      config: { warnHandler: () => {}, errorHandler: (e) => problems.push(e?.stack ?? String(e)) },
    },
  })
  await flushPromises()
  wrapper.problems = problems
  return wrapper
}

// ── finding and using things on the page ────────────────────────────────────
const clean = (t) => t.replace(/\s+/g, ' ').trim()
export const button = (w, words) => w.findAll('button').find((b) => clean(b.text()).includes(words))
export const buttons = (w) => w.findAll('button').map((b) => clean(b.text()))
export const link = (w, words) => w.findAll('a').find((a) => clean(a.text()).includes(words))
export const text = (w) => clean(w.text())
export async function type(w, selector, value) { const el = w.find(selector); await el.setValue(value); return el }
export const tick = flushPromises

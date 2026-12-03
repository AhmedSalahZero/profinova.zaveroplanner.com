// Runs before every JavaScript test file.
// The real app gets `route()` from Ziggy and `router` from Inertia.
// In tests we replace them with small fakes so no server is needed.
import { vi, beforeEach, afterEach } from 'vitest'
import { config, enableAutoUnmount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

// Newer Node versions (like v25) ship their own half-working `localStorage`
// that hides the browser-like one and breaks (".clear is not a function").
// We always install a simple in-memory one so the tests behave the same on
// every Node version.
class MemoryStorage {
  #data = new Map()
  get length() { return this.#data.size }
  key(i) { return [...this.#data.keys()][i] ?? null }
  getItem(k) { return this.#data.has(String(k)) ? this.#data.get(String(k)) : null }
  setItem(k, v) { this.#data.set(String(k), String(v)) }
  removeItem(k) { this.#data.delete(String(k)) }
  clear() { this.#data.clear() }
}
for (const target of [globalThis, typeof window !== 'undefined' ? window : globalThis]) {
  Object.defineProperty(target, 'localStorage', { value: new MemoryStorage(), configurable: true, writable: true })
  Object.defineProperty(target, 'sessionStorage', { value: new MemoryStorage(), configurable: true, writable: true })
}

// Every screen a test opens is closed again when the test ends, so one test
// can never disturb the next.
enableAutoUnmount(afterEach)

// A fake route() that just returns the route name (enough for links).
const fakeRoute = (name, params) => {
  if (name === undefined) return { current: () => false }
  const extra = params === undefined ? '' : `/${typeof params === 'object' ? Object.values(params).join('/') : params}`
  return `/__route__/${name}${extra}`
}
fakeRoute.current = () => false
globalThis.route = fakeRoute
// Templates call route() through the Vue instance (Ziggy installs it there).
config.global.mocks = { route: fakeRoute }

// Every screen can use t() - give all test mounts the real translations.
// (imported after the localStorage polyfill above is in place)
const { default: i18n } = await import('@/i18n/index.js')
config.global.plugins = [i18n]

// The test helpers give every page the same big set of sample data (baseProps), so a page that does not declare
// some of it is told "Extraneous non-props attributes". That is only the sample data, not a fault of the page,
// so this one message is left out; every other Vue warning is still printed.
config.global.config.warnHandler = (msg, _instance, trace) => {
  if (msg.startsWith('Extraneous non-props attributes')) return
  console.warn(`[Vue warn]: ${msg}${trace}`)
}

// jsdom has no fetch for the badge counter in the layout.
globalThis.fetch = vi.fn(() => Promise.resolve({ json: () => Promise.resolve({ count: 0 }) }))

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  document.documentElement.removeAttribute('dir')
  document.documentElement.removeAttribute('lang')
})

// The charts come from chart.js/auto (Utils/loadChart.js). A test draws with the window.Chart it sets, so it can read
// what was drawn; jsdom cannot draw.
vi.mock('chart.js/auto', () => ({
  default: function (...args) { return window.Chart ? new window.Chart(...args) : { destroy() {} } },
}))

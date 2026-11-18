// Mounts a real Vue screen of FinVero with the server replaced by fakes.
// Only the layout shell and the navigation bar are stubbed; the screen's own
// code (buttons, Save & Next logic) is the real code from resources/js.
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { inertia, resetInertia } from './inertia.js'
import i18n from '@/i18n/index.js'

export const COMPANY_ID = 7
export const STUDY_ID = 9
export const BASE = `/companies/${COMPANY_ID}/financial-studies/${STUDY_ID}`

// The business order of the nine revenue streams (same as the study menu and
// as the server's own routing list). Securitization is always last.
export const STREAM_ORDER = [
  'leasing', 'direct_factoring', 'reverse_factoring', 'ijara_mortgage',
  'portfolio_mortgage', 'consumer_finance', 'sukuk', 'micro_finance', 'securitization',
]

// The address segment each stream page really lives on (taken from routes/web.php).
export const STREAM_SLUG = {
  leasing: 'leasing',
  direct_factoring: 'direct-factoring',
  reverse_factoring: 'reverse-factoring',
  ijara_mortgage: 'ijara-mortgage',
  portfolio_mortgage: 'portfolio-mortgage',
  consumer_finance: 'consumer-finance',
  sukuk: 'sukuk',
  micro_finance: 'microfinance',
  securitization: 'securitization',
}

export const STREAM_LABEL = {
  leasing: 'Leasing',
  direct_factoring: 'Direct Factoring',
  reverse_factoring: 'Reverse Factoring',
  ijara_mortgage: 'Ijara Mortgage',
  portfolio_mortgage: 'Portfolio Mortgage',
  consumer_finance: 'Consumer Finance',
  sukuk: 'Sukuk',
  micro_finance: 'Microfinance',
  securitization: 'Securitization',
}

export const streamUrl = (key) => `${BASE}/sales/${STREAM_SLUG[key]}`

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})
const NavStub = defineComponent({ name: 'StudyNav', props: ['companyId', 'studyId', 'currentPage', 'streams', 'statuses'], render: () => h('nav') })

// One bag of props that satisfies every screen. A screen takes what it needs.
export function baseProps(extra = {}) {
  return {
    company: { id: COMPANY_ID, name: 'Test Co' },
    study: { id: STUDY_ID, name: 'Test Study', duration_years: 3, start_date: '2026-01-01', study_type: 'multiyear' },
    revenueStreams: [],
    sectionStatuses: {},
    savedRows: [], savedResults: [], savedConfigs: [], savedSecuritizations: [],
    gaMarginLeasing: [], gaMarginPM: [], gaMarginConsumer: [], gaOdaRate: [], gaCbeRates: [],
    cbeCorridor: [], cbeChanges: [], cfProducts: [], totalMonths: 36,
    ...extra,
  }
}

export function mountPage(component, props = {}, options = {}) {
  resetInertia()
  return mount(component, {
    props: baseProps(props),
    global: {
      stubs: {
        AuthenticatedLayout: Shell,
        ZaveroLayout: Shell,
        StudyNav: NavStub,
        StudyBar: NavStub,
        ...(options.stubs ?? {}),
      },
      config: { warnHandler: () => {} },
    },
    attachTo: document.body,
  })
}

export const findButton = (wrapper, pattern) =>
  wrapper.findAll('button').find((b) => pattern.test(b.text().replace(/\s+/g, ' ')))

// Clicks "Save & Next" and reports where the user ends up.
//   'NO_BUTTON' - the screen shows no Save & Next button at all
//   'STAYS'     - button exists but nothing navigates after a successful save
//   '/companies/...' - the address the user is sent to
export async function clickSaveAndNext(wrapper, { server = 'ok' } = {}) {
  const button = findButton(wrapper, /Save\s*&\s*Next/i)
  if (!button) return 'NO_BUTTON'
  await button.trigger('click')
  await flushPromises()

  // Screens that save with Inertia: pretend the server answered "saved"
  // (server = 'ok') or refused the save (server = 'error').
  const calls = [...inertia.router.post.mock.calls, ...inertia.router.put.mock.calls]
  for (const [, , opts] of calls) {
    if (server === 'ok') opts?.onSuccess?.({})
    else opts?.onError?.({ general: 'Refused by the server' })
    opts?.onFinish?.()
  }
  await flushPromises()

  const visits = [...inertia.router.visit.mock.calls.map((c) => c[0]), ...inertia.router.get.mock.calls.map((c) => c[0])]
  const last = visits.at(-1)
  if (typeof last === 'string') return last
  return 'STAYS'
}

// A fake server for the screens that save with fetch() instead of Inertia.
//   answer: { ok, json }  - what the server says
import { vi } from 'vitest'
export function fakeServer(answer = { success: true }, { ok = true } = {}) {
  const fn = vi.fn(() => Promise.resolve({ ok, status: ok ? 200 : 422, json: () => Promise.resolve(answer) }))
  globalThis.fetch = fn
  return fn
}

// The label printed on the button, e.g. "Save & Next -> Sukuk" -> "Sukuk"
export function saveAndNextLabel(wrapper) {
  const button = findButton(wrapper, /Save\s*&\s*Next/i)
  if (!button) return null
  return button.text().replace(/\s+/g, ' ').replace(/Save\s*&\s*Next\s*[→\-–>]*\s*/i, '').trim()
}

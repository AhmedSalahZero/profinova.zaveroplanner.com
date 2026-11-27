// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the KPI Dashboard cards
//  Location: tests/js/analysis/KpiDashboard.test.js
//
//  Opens the real KPI Dashboard screen with sample KPIs and checks what the
//  user SEES: values in the right format, the colour status words, the
//  variance badge, the Financial / Non-Financial filter and the period picker.
//  (How the status is decided is tested on the server side in the PHP suite.)
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import Dashboard from '@/Pages/Kpi/Dashboard.vue'

const Shell = defineComponent({ name: 'AuthenticatedLayout', render() { return h('div', this.$slots.default?.()) } })

const trend = (vals) => vals.map((v, i) => ({ label: `2026-0${i + 1}`, actual: v }))

const CARDS = [
  { id: 1, name: 'Return on Equity', category: 'financial', unit: 'percentage', actual: 12.5, target: 10, variance_pct: 25, status: 'on_track', source: 'auto_fs', trend: trend([8, 10, 12.5]) },
  { id: 2, name: 'Cost to Income', category: 'financial', unit: 'ratio', actual: 1.25, target: 1.5, variance_pct: -16.7, status: 'at_risk', source: 'manual', trend: trend([1, null, 1.25]) },
  { id: 3, name: 'Revenue', category: 'financial', unit: 'currency', actual: 1500000, target: 1600000, variance_pct: -6.3, status: 'watch', source: 'manual', trend: [] },
  { id: 4, name: 'Staff Training Days', category: 'non_financial', unit: 'number', actual: null, target: null, variance_pct: null, status: 'no_data', source: 'manual', trend: [] },
]

function open(extra = {}, company = { id: 7, name: 'Nile Finance', currency: 'EGP' }) {
  return mount(Dashboard, {
    props: { company, cards: CARDS, periodType: 'monthly', periodLabel: '2026-03', ...extra },
    global: { stubs: { AuthenticatedLayout: Shell, ZaveroLayout: Shell }, config: { warnHandler: () => {} } },
  })
}

// the card grid is the first group of cards; the detail table repeats the names
const cardBoxes = (w) => w.findAll('.kpi-cards > section')
const tableRows = (w) => w.findAll('tbody tr')

beforeEach(() => resetInertia())

describe('the KPI cards', () => {
  it('shows one card and one table row for every KPI', () => {
    const w = open()
    expect(cardBoxes(w)).toHaveLength(4)
    expect(tableRows(w)).toHaveLength(4)
  })

  it('writes a percentage with one decimal and a ratio with two decimals and an x', () => {
    const text = open().text()
    expect(text).toContain('12.5%')
    expect(text).toContain('1.25x')
    expect(text).toContain('Target: 10.0%')
    expect(text).toContain('Target: 1.50x')
  })

  it('writes a currency figure without decimals', () => {
    const text = open().text()
    expect(text).toContain('1,500,000')
    expect(text).toContain('Target: ')
  })

  it('writes a currency KPI in the currency of the company, not in dollars', () => {
    const egp = open()
    expect(egp.vm.companyCurrency).toBe('EGP')
    expect(egp.text()).toContain('EGP')
    expect(egp.text()).not.toContain('$')
    const usd = open({}, { id: 7, name: 'Nile Finance', currency: 'USD' })
    expect(usd.vm.companyCurrency).toBe('USD')
    expect(usd.text()).toContain('$1,500,000')
  })

  it('prints a dash for a KPI with no figures', () => {
    const card = cardBoxes(open())[3]
    expect(card.text()).toContain('—')
    expect(card.text()).toContain('No data entered')
  })

  it('names the status of each KPI in words, on the right card', () => {
    const cards = cardBoxes(open())
    expect(cards[0].text()).toContain('On Track')
    expect(cards[1].text()).toContain('At Risk')
    expect(cards[2].text()).toContain('Watch')
    expect(cards[3].text()).not.toMatch(/On Track|At Risk|Watch/)
  })

  it('repeats the same status word in the detail table', () => {
    const rows = tableRows(open())
    expect(rows[0].text()).toContain('On Track')
    expect(rows[1].text()).toContain('At Risk')
    expect(rows[2].text()).toContain('Watch')
    expect(rows[3].text()).toContain('No Data')
  })

  it('colours the status dot green, red, yellow and grey', () => {
    // ZAVERO tone classes: green, red and amber; no data has no tone (the grey of the dot)
    const dots = cardBoxes(open()).map((c) => c.find('.kpi-dot').classes())
    expect(dots[0]).toContain('tone-green')
    expect(dots[1]).toContain('tone-red')
    expect(dots[2]).toContain('tone-amber')
    expect(dots[3].some((c) => c.startsWith('tone-'))).toBe(false)
  })

  it('puts a plus sign on a positive variance and none on a negative one', () => {
    const w = open()
    expect(cardBoxes(w)[0].text()).toContain('+25.0%')
    expect(cardBoxes(w)[1].text()).toContain('-16.7%')
    expect(cardBoxes(w)[1].text()).not.toContain('+-')
  })

  it('draws one sparkline bar per period of the trend', () => {
    const w = open()
    expect(cardBoxes(w)[0].findAll('.kpi-spark > span')).toHaveLength(3)
    expect(cardBoxes(w)[2].findAll('.kpi-spark > span')).toHaveLength(0)
  })

  it('shows a period with no figure as a grey bar', () => {
    const bars = cardBoxes(open())[1].findAll('.kpi-spark > span')
    expect(bars[1].classes()).toContain('kpi-gap')
    expect(bars[0].classes()).toContain('kpi-v')
  })

  it('tells apart figures that came from a statement and figures typed by hand', () => {
    const rows = tableRows(open())
    expect(rows[0].text()).toContain('Auto')
    expect(rows[1].text()).toContain('Manual')
  })

  it('shows a friendly message when there are no KPIs at all', () => {
    const w = open({ cards: [] })
    expect(w.text()).toContain('No KPIs to display for this filter.')
  })
})

describe('the Financial / Non-Financial filter', () => {
  const press = async (w, label) => {
    await w.findAll('button').find((b) => b.text().includes(label)).trigger('click')
  }

  it('starts by showing every KPI', () => {
    expect(cardBoxes(open())).toHaveLength(4)
  })

  it('Financial keeps only the financial KPIs', async () => {
    const w = open()
    await press(w, 'Financial')
    expect(cardBoxes(w)).toHaveLength(3)
    expect(w.text()).not.toContain('Staff Training Days')
  })

  it('Non-Financial keeps only the non financial KPIs', async () => {
    const w = open()
    await press(w, 'Non-Financial')
    expect(cardBoxes(w)).toHaveLength(1)
    expect(tableRows(w)).toHaveLength(1)
    expect(w.text()).toContain('Staff Training Days')
  })

  it('All brings every KPI back', async () => {
    const w = open()
    await press(w, 'Non-Financial')
    await press(w, 'All')
    expect(cardBoxes(w)).toHaveLength(4)
  })

  it('says so when the chosen filter has nothing in it', async () => {
    const w = open({ cards: CARDS.filter((c) => c.category === 'financial') })
    await press(w, 'Non-Financial')
    expect(w.text()).toContain('No KPIs to display for this filter.')
  })
})

describe('the period picker', () => {
  it('opens on the period the server sent', () => {
    const w = open()
    expect(w.find('input[type="month"]').element.value).toBe('2026-03')
  })

  it('shows a month picker, a year box or a quarter list to match the period type', () => {
    expect(open({ periodType: 'monthly' }).find('input[type="month"]').exists()).toBe(true)
    expect(open({ periodType: 'annual', periodLabel: '2026' }).find('input[type="number"]').exists()).toBe(true)
    const q = open({ periodType: 'quarterly', periodLabel: '2026-Q1' })
    expect(q.findAll('select')).toHaveLength(2)
    expect(q.text()).toContain('2026-Q4')
  })

  it('changing the period asks the server for that period', async () => {
    const w = open()
    const input = w.find('input[type="month"]')
    await input.setValue('2026-05')
    await input.trigger('change')
    expect(inertia.router.get).toHaveBeenCalled()
    const [, data] = inertia.router.get.mock.calls.at(-1)
    expect(data).toEqual({ period_type: 'monthly', period_label: '2026-05' })
  })

  it('changing the period type moves to a valid period of the new type', async () => {
    const w = open()
    const type = w.findAll('select')[0]
    await type.setValue('annual')
    const [, data] = inertia.router.get.mock.calls.at(-1)
    expect(data.period_type).toBe('annual')
    expect(data.period_label).toMatch(/^\d{4}$/)

    await type.setValue('quarterly')
    const [, q] = inertia.router.get.mock.calls.at(-1)
    expect(q.period_label).toMatch(/^\d{4}-Q[1-4]$/)
  })
})

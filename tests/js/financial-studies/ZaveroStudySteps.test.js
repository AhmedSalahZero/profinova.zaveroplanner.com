// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the study step pages in the ZAVERO design
//  Location: tests/js/financial-studies/ZaveroStudySteps.test.js
//
//  The study steps move to the ZAVERO shell the way the Sales pages did: white
//  .inp/.sel/.pin fields, ZAVERO tables and buttons, no inline colours, and the
//  write-up box in the ZAVERO drawer.
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { inertia, resetInertia } from '../helpers/inertia.js'
import { baseProps, findButton } from '../helpers/pages.js'
import GeneralAssumptions from '@/Pages/FinancialStudies/GeneralAssumptions.vue'
import PageWriteup from '@/Pages/FinancialStudies/StudyWriteup.vue'

const Shell = defineComponent({
  name: 'LayoutShell',
  render() {
    return h('div', [this.$slots.subnav?.(), this.$slots.default?.()])
  },
})

function open(Page, props = {}) {
  resetInertia()
  return mount(Page, {
    props: baseProps(props),
    global: { stubs: { ZaveroLayout: Shell, StudyBar: true }, config: { warnHandler: () => {} } },
    attachTo: document.body,
  })
}

const study = { id: 9, name: 'Test Study', company_id: 7, duration_years: 2, study_start_date: '2026-01-01', start_date: '2026-01' }
const painted = (root) => [...root.querySelectorAll('[style]')].map((el) => el.getAttribute('style')).filter((st) => /color|background|border/.test(st))
const notZv = (w) => w.findAll('input, select, textarea').filter((f) => !['inp', 'sel', 'pin'].some((c) => f.classes().includes(c))).map((f) => f.html().slice(0, 80))
const dialog = () => document.body.querySelector('[role="dialog"]')

// ── General Assumptions ───────────────────────────────────────────────────────
const gaProps = (extra = {}) => ({ study, products: ['leasing', 'micro_finance'],
  existingAssumptions: { profit_dividend_type: ['mixed', 'cash'] }, ...extra })

describe('General Assumptions page in the ZAVERO design', () => {
  beforeEach(() => resetInertia())

  it('sits in the study bar as the General Assumptions page', () => {
    const w = open(GeneralAssumptions, gaProps())
    expect(w.findComponent({ name: 'StudyBar' }).props('currentPage')).toBe('general_assumptions')
  })

  it('uses only white zv controls and paints nothing with an inline colour', () => {
    const w = open(GeneralAssumptions, gaProps())
    expect(notZv(w)).toEqual([])
    expect(painted(w.element)).toEqual([])
  })

  it('splits a mixed dividend: the cash share typed leaves the rest in shares', async () => {
    const w = open(GeneralAssumptions, gaProps())
    await w.find('[data-test="mixed-cash-pct"]').setValue(70)
    expect(w.vm.form.profit.mixed_shares_pct[0]).toBe(30)
    expect(w.find('.mix-bar-cash').attributes('style')).toBe('width: 70%;')
  })

  it('marks the computed Net CBE row and the first month of each year with classes', () => {
    const w = open(GeneralAssumptions, gaProps())
    const net = w.findAll('tr').find((tr) => tr.find('td').exists() && tr.find('td').text() === 'Net CBE Lending Corridor %')
    expect(net.classes()).toContain('computed-row')
    const headers = w.findAll('th.yr-start')
    expect(headers.map((th) => th.text())).toEqual(["Jan'2026", "Jan'2027", "Jan'2026", "Jan'2027"])
  })

  it('locks both save buttons while the assumptions are being saved', async () => {
    const w = open(GeneralAssumptions, gaProps())
    await findButton(w, /Save\s*&\s*Next/).trigger('click')
    expect(findButton(w, /Save\s*&\s*Exit/).attributes('disabled')).toBeDefined()
    expect(findButton(w, /Saving/).attributes('disabled')).toBeDefined()
    expect(inertia.router.post.mock.calls[0][1].submit_button).toBe('next')
    inertia.router.post.mock.calls[0][2].onFinish()
    await nextTick()
    expect(findButton(w, /Save\s*&\s*Exit/).attributes('disabled')).toBeUndefined()
  })

  it('shows the message the server sent after a save', () => {
    inertia.page.props = { ...(inertia.page.props ?? {}), flash: { success: 'General assumptions saved.' } }
    const w = open(GeneralAssumptions, gaProps())
    expect(w.find('.note.ok').text()).toBe('General assumptions saved.')
    inertia.page.props = { ...inertia.page.props, flash: {} }
  })
})

// ── The page write-up box (General Assumptions) ───────────────────────────────
describe('the page write-up box in the ZAVERO design', () => {
  const box = (props = {}) => mount(PageWriteup, {
    props: { stepKey: 'general_assumptions', stepLabel: 'General Assumptions', studyName: 'Plan', ...props },
    attachTo: document.body,
  })

  it('shows a dot on its button when there is text, and opens in the ZAVERO drawer', async () => {
    const w = box({ savedText: 'Our assumptions', summaryColumns: [{ key: 'item', label: 'Item' }, { key: 'value', label: 'Value' }],
      summaryRows: [{ item: '— Reserve', _section: true }, { item: 'Legal Reserve Rate', value: '10%' }, { item: 'Total', value: '10%', _total: true }],
      summaryPills: [{ label: 'Leasing', tone: 'k1' }] })
    expect(w.find('span.writeup-dot').exists()).toBe(true)
    await w.find('button').trigger('click')
    const d = dialog()
    expect(d).not.toBeNull()
    expect(d.querySelectorAll('tbody tr.sub')).toHaveLength(1)
    expect(d.querySelectorAll('tbody tr.tot')).toHaveLength(1)
    expect(d.querySelector('.pill').classList.contains('pill-k1')).toBe(true)
    expect(d.querySelector('textarea').classList.contains('pin')).toBe(true)
    expect(painted(d)).toEqual([])
    w.unmount()
  })

  it('has no dot when there is no text', () => {
    const w = box()
    expect(w.find('span.writeup-dot').exists()).toBe(false)
    w.unmount()
  })
})

// The write-up of Reverse Factoring lists the tranches with the tenor that was saved, in months.
import '../helpers/mocks.js'
import { beforeEach, expect, it } from 'vitest'
import { resetInertia } from '../helpers/inertia.js'
import { openPage } from '../helpers/behaviour.js'

beforeEach(() => resetInertia())

it('shows the tenor of every tranche', async () => {
  const row = (client_name, tenor_months) => ({ client_name, tenor_months, spread_rate: 2, payment_structure: 'amortizing' })
  const w = await openPage('FinancialStudies/Sales/ReverseFactoringProjection.vue', { props: { savedRows: [row('Alpha', 12), row('Beta', 6)] } })
  w.vm.writeupOpen = true
  await w.vm.$nextTick()
  const details = [...document.body.querySelectorAll('.writeup-detail')].map((d) => d.textContent.replace(/\s+/g, ' ').trim())
  expect(details).toHaveLength(2)
  expect(details[0]).toMatch(/^12 months · 2% spread/)
  expect(details[1]).toMatch(/^6 months · 2% spread/)
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: Welcome
//  Location: tests/js/workspace/WelcomePage.test.js
// ════════════════════════════════════════════════════════════════════
import '../helpers/mocks.js'
import { describe, it, expect, beforeEach } from 'vitest'
import { inertia } from '../helpers/inertia.js'
import { openPage } from '../helpers/behaviour.js'

beforeEach(() => { Object.values(inertia.router).forEach((f) => f.mockReset?.()) })

describe('Welcome page', () => {
  const welcome = () => openPage('Welcome.vue', { props: { canLogin: true, canRegister: true, laravelVersion: '12', phpVersion: '8.4' } })
  it('opens without errors', async () => { const w = await welcome(); expect(w.problems).toEqual([]) })
  it('a missing screenshot hides the decorations and does not crash', async () => {
    const w = await welcome()
    const ids = ['screenshot-container', 'docs-card', 'docs-card-content', 'background']
    for (const id of ids) if (!document.getElementById(id)) { const el = document.createElement('div'); el.id = id; document.body.appendChild(el) }
    expect(() => w.vm.handleImageError()).not.toThrow()
    expect(document.getElementById('background').classList.contains('!hidden')).toBe(true)
  })
  it('does not crash when the page parts are absent', async () => {
    const w = await welcome(); ['screenshot-container', 'docs-card', 'docs-card-content', 'background'].forEach((id) => document.getElementById(id)?.remove())
    expect(() => w.vm.handleImageError()).not.toThrow()
  })
})

// The script in app.blade.php that sets the saved theme before the first paint of an app page.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const read = (file) => fs.readFileSync(path.join(process.cwd(), 'resources', file), 'utf8')
const root = document.documentElement
function run() {
  const script = read('views/app.blade.php').match(/<script>([\s\S]*?)<\/script>/)?.[1]
  expect(script, 'the first paint script').toBeTruthy()
  new Function(script)()
}

beforeEach(() => {
  localStorage.clear()
  root.removeAttribute('data-theme')
})

describe('first paint theme', () => {
  it('a user who chose dark starts dark', () => {
    localStorage.setItem('fv_theme', 'dark')
    run()
    expect(root.getAttribute('data-theme')).toBe('dark')
  })

  it.each([null, 'light', 'junk'])('saved %s starts light', (saved) => {
    if (saved) localStorage.setItem('fv_theme', saved)
    run()
    expect(root.getAttribute('data-theme')).not.toBe('dark')
  })

  it('a browser that blocks storage still loads, light', () => {
    const spy = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('blocked') })
    expect(run).not.toThrow()
    expect(root.getAttribute('data-theme')).not.toBe('dark')
    spy.mockRestore()
  })

  it('the dark first ground is the dark ground of the pages', () => {
    const bg = read('css/zavero/tokens.css').match(/data-theme="dark"\] \{[^}]*--bg:(#[0-9A-F]{6})/i)[1]
    expect(read('css/app.css')).toMatch(new RegExp(`html\\[data-theme="dark"\\]:not\\(\\.zv\\) body \\{\\s*background-color: ${bg};`))
  })
})

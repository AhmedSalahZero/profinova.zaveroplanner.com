// The frame of the app pages: the side menu sits at the edge of a wide screen, and the logo has no white box.
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'

const css = (name) => fs.readFileSync(`resources/css/zavero/${name}.css`, 'utf8')
const last = (text, re) => [...text.matchAll(re)].map((m) => m[1])

describe('the frame of the app pages', () => {
  // at 2120px a 1720px frame in the middle left 210px of empty page beside the menu
  it('a page with the side menu takes the whole width, so the menu sits at the edge', () => {
    const rules = last(css('layout'), /\.wrap:has\(\.split\)\{([^}]*)\}/g)
    expect(rules.length).toBeGreaterThan(0)
    expect(rules.join(';').match(/max-width:[^;}]+/g)).toEqual(['max-width:none'])
  })

  it('the logo of the top bar has no background, shadow or frame of its own', () => {
    const [pill] = last(css('navigation'), /\.logo-pill\{([^}]*)\}/g)
    expect(pill).toBeTruthy()
    expect(pill).not.toMatch(/background|box-shadow|border/)
  })

  it('the top bar, the study bar and the subscription note of such a page take the whole width too', () => {
    const [bars] = last(css('layout'), /\.zv-shell:has\(\.split\) :is\(\.top \.wrap,\.snav \.wrap,\.subscription-note\)\{([^}]*)\}/g)
    expect(bars).toBe('max-width:none')
  })
})

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: the chart colours of the ZAVERO design
//  Location: tests/js/utils/zvChartColors.test.js
//
//  chart.js draws on a canvas, so it cannot use CSS classes: the pages ask zvChartColors.js for the colours of
//  the ZAVERO tokens (series --c1..--c8, text, grid lines…) when they draw, and draw again when the user switches
//  between the light and the dark theme.
// ════════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach, vi } from 'vitest'
import { cssColour, withAlpha, shade, chartColours, seriesColour, onThemeChange } from '@/Utils/zvChartColors.js'

afterEach(() => {
  vi.restoreAllMocks()
  document.documentElement.removeAttribute('data-theme')
})

describe('the colour of a token', () => {
  it('is the colour the browser computed for it', () => {
    expect(cssColour('#2563EB')).toBe('rgb(37, 99, 235)')
  })

  it('leaves nothing behind on the page', () => {
    const before = document.body.children.length
    cssColour('var(--k1)')
    expect(document.body.children.length).toBe(before)
  })
})

describe('a colour with an opacity', () => {
  it('turns rgb(), rgba() and color(srgb) into rgba() with that opacity', () => {
    expect(withAlpha('rgb(37, 99, 235)', 0.2)).toBe('rgba(37, 99, 235, 0.2)')
    expect(withAlpha('rgba(37, 99, 235, 0.9)', 0.5)).toBe('rgba(37, 99, 235, 0.5)')
    expect(withAlpha('color(srgb 0.5 0 1)', 0.1)).toBe('rgba(128, 0, 255, 0.1)')
  })

  it('leaves a colour it cannot read as it is', () => {
    expect(withAlpha('var(--k1)', 0.3)).toBe('var(--k1)')
    expect(withAlpha('', 0.3)).toBe('')
  })
})

describe('a lighter or darker shade of a colour', () => {
  // the dominant slice of a donut is drawn as a gradient from a lighter to a darker shade of its colour
  it('adds the amount of 255 to each channel to lighten it, and takes it away to darken it', () => {
    expect(shade('rgb(100, 100, 100)', 0.35)).toBe('rgb(189, 189, 189)')
    expect(shade('rgb(100, 100, 100)', -0.25)).toBe('rgb(36, 36, 36)')
  })

  it('stays between 0 and 255', () => {
    expect(shade('rgb(240, 10, 128)', 0.35)).toBe('rgb(255, 99, 217)')
    expect(shade('rgb(240, 10, 128)', -0.25)).toBe('rgb(176, 0, 64)')
  })

  it('reads rgba() and color(srgb), and drops the opacity', () => {
    expect(shade('rgba(100, 100, 100, 0.5)', 0.1)).toBe('rgb(126, 126, 126)')
    expect(shade('color(srgb 0.5 0 1)', -0.1)).toBe('rgb(102, 0, 229)')
  })

  it('leaves a colour it cannot read as it is', () => {
    expect(shade('var(--c1)', 0.35)).toBe('var(--c1)')
    expect(shade(undefined, 0.35)).toBe('')
  })
})

describe('the colours of a chart', () => {
  it('come from the tokens: eight series, then the text, the grid and the signs', () => {
    const asked = []
    vi.spyOn(window, 'getComputedStyle').mockImplementation((el) => { asked.push(el.style.color); return { color: `computed ${el.style.color}` } })
    const c = chartColours()
    expect(c.series).toEqual(['--c1', '--c2', '--c3', '--c4', '--c5', '--c6', '--c7', '--c8'].map((t) => `computed var(${t})`))
    expect(c).toMatchObject({
      text: 'computed var(--mute)', ink: 'computed var(--ink)', grid: 'computed var(--line)', card: 'computed var(--card)',
      pos: 'computed var(--pos)', neg: 'computed var(--neg)',
      tone: {
        blue: 'computed var(--k1)', amber: 'computed var(--k2)', green: 'computed var(--k3)', violet: 'computed var(--k4)',
        pink: 'computed var(--k5)', cyan: 'computed var(--k6)', red: 'computed var(--red)',
      },
    })
    expect(asked).toHaveLength(21)
  })

  it('go round the eight series colours', () => {
    const c = { series: ['a', 'b', 'c'] }
    expect([0, 1, 2, 3, 7].map((i) => seriesColour(c, i))).toEqual(['a', 'b', 'c', 'a', 'b'])
  })
})

describe('switching the theme', () => {
  const flush = () => new Promise((r) => setTimeout(r, 0))

  it('draws again when the theme changes, and not after it was stopped', async () => {
    const draw = vi.fn()
    const stop = onThemeChange(draw)
    document.documentElement.setAttribute('data-theme', 'dark')
    await flush()
    expect(draw).toHaveBeenCalledTimes(1)
    stop()
    document.documentElement.setAttribute('data-theme', 'light')
    await flush()
    expect(draw).toHaveBeenCalledTimes(1)
  })

  it('does not draw again for other changes of the page root', async () => {
    const draw = vi.fn()
    const stop = onThemeChange(draw)
    document.documentElement.setAttribute('dir', 'rtl')
    document.documentElement.classList.add('sn-min')
    await flush()
    expect(draw).not.toHaveBeenCalled()
    stop()
    document.documentElement.removeAttribute('dir')
    document.documentElement.classList.remove('sn-min')
  })
})

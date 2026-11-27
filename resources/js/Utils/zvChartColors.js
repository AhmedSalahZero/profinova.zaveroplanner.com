// ════════════════════════════════════════════════════════════════════
//  The colours of the chart.js charts in the ZAVERO design.
//
//  chart.js draws on a canvas, so it cannot use CSS classes. A page asks here for the colours of the
//  ZAVERO tokens (resources/css/zavero/tokens.css) each time it draws, so a chart matches the page in the
//  light and the dark theme, and it draws again when the user switches the theme (onThemeChange).
// ════════════════════════════════════════════════════════════════════

// the series colours of the design, in order
const SERIES = ['--c1', '--c2', '--c3', '--c4', '--c5', '--c6', '--c7', '--c8']

// the colour the browser computed for a CSS colour such as "var(--k1)", e.g. "rgb(37, 99, 235)"
export function cssColour(value) {
  if (typeof document === 'undefined' || !document.body) return ''
  const probe = document.createElement('i')
  probe.hidden = true
  probe.style.color = value
  document.body.appendChild(probe)
  const colour = getComputedStyle(probe).color
  probe.remove()
  return colour
}

// the red, green and blue (0-255) of a computed colour: rgb(), rgba() or color(srgb …); null when it cannot read it
function channels(text) {
  const rgb = text.match(/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/)
  if (rgb) return [rgb[1], rgb[2], rgb[3]].map(Number)
  const srgb = text.match(/^color\(srgb\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)/)
  if (srgb) return [srgb[1], srgb[2], srgb[3]].map((v) => Math.round(Number(v) * 255))
  return null
}

// the same colour with an opacity, for the fill under a line or a bar, e.g. "rgba(37, 99, 235, 0.2)".
// A colour it cannot read is returned as it is.
export function withAlpha(colour, alpha) {
  const text = String(colour ?? '')
  const rgb = channels(text)
  return rgb ? `rgba(${rgb.join(', ')}, ${alpha})` : text
}

// a lighter (amount > 0) or darker (amount < 0) shade of a colour: the amount of 255 is added to each channel,
// kept between 0 and 255, e.g. shade("rgb(100, 100, 100)", 0.35) is "rgb(189, 189, 189)".
// A colour it cannot read is returned as it is.
export function shade(colour, amount) {
  const text = String(colour ?? '')
  const rgb = channels(text)
  if (!rgb) return text
  const step = Math.round(255 * Math.abs(amount)) * Math.sign(amount)
  return `rgb(${rgb.map((v) => Math.min(255, Math.max(0, v + step))).join(', ')})`
}

// every colour a chart needs, read from the tokens of the theme the page shows now
export function chartColours() {
  const read = (token) => cssColour(`var(${token})`)
  return {
    series: SERIES.map(read),
    text: read('--mute'),
    ink: read('--ink'),
    grid: read('--line'),
    card: read('--card'),
    pos: read('--pos'),
    neg: read('--neg'),
    // the named tones, for a chart whose colours mean something (a state, a P&L line)
    tone: {
      blue: read('--k1'), amber: read('--k2'), green: read('--k3'), violet: read('--k4'),
      pink: read('--k5'), cyan: read('--k6'), red: read('--red'),
    },
  }
}

// the colour of series number i, going round the series colours
export const seriesColour = (colours, i) => colours.series[i % colours.series.length]

// calls draw() again when the user switches between the light and the dark theme (data-theme on <html>);
// returns the function that stops it — call that when the page closes
export function onThemeChange(draw) {
  if (typeof MutationObserver === 'undefined' || typeof document === 'undefined') return () => {}
  const observer = new MutationObserver(() => draw())
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] })
  return () => observer.disconnect()
}

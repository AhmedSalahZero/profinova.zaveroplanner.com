// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: every page is on the ZAVERO shell
//  Location: tests/js/guards/ZaveroPages.test.js
//
//  No page uses the old AuthenticatedLayout or the old StudyNav any more.
//  A page that still has its old markup says <ZaveroLayout legacy>; the
//  colour bridge (resources/css/zavero/legacy-bridge.css) maps its old
//  Tailwind colours onto the ZAVERO tokens. A page without "legacy" is fully
//  ported and carries no old colours at all.
// ════════════════════════════════════════════════════════════════════
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const ROOT = process.cwd()
const BRIDGE = path.join(ROOT, 'resources/css/zavero/legacy-bridge.css')

function vueFiles(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(dir, entry.name)
    if (entry.isDirectory()) return vueFiles(full)
    return entry.name.endsWith('.vue') ? [full] : []
  })
}

const read = (file) => fs.readFileSync(file, 'utf8').replace(/<!--[\s\S]*?-->/g, '')
const rel = (file) => path.relative(ROOT, file)
const templateOf = (src) => {
  const start = src.indexOf('<template>')
  return start < 0 ? '' : src.slice(start, src.lastIndexOf('</template>'))
}
const stylesOf = (src) => [...src.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map((m) => m[1]).join('\n')

const pages = vueFiles(path.join(ROOT, 'resources/js/Pages')).map((file) => {
  const src = read(file)
  const shell = src.match(/<ZaveroLayout\b([^>]*)>/)
  return { file: rel(file), src, onShell: !!shell, legacy: !!shell && /(^|\s)legacy(\s|=|$)/.test(shell[1]) }
})
const ported = pages.filter((p) => p.onShell && !p.legacy)
const legacy = pages.filter((p) => p.legacy)
// the sign-in screens are not on the shell: they sit on the guest layout, which is ported the same way
const GUEST_LAYOUT = path.join(ROOT, 'resources/js/Layouts/GuestLayout.vue')
const guest = pages.filter((p) => /<GuestLayout\b/.test(p.src))

// Tailwind colour utilities, with the state prefixes the old pages use (hover:, focus: …)
const COLOUR_CLASS =
  /(?<![\w:/-])((?:hover|focus|group-hover|placeholder|disabled|active):)?(text|bg|border|divide|ring|from|to|via|placeholder|accent|fill|stroke)(?:-[trblxy])?-(white|black|(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-(?:50|[1-9]00|950))(?:\/(\d+))?(?![\w-])/g
const HEX = /#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/g

const FAMILY = {
  slate: 'grey', gray: 'grey', zinc: 'grey', neutral: 'grey', stone: 'grey',
  blue: 'blue', indigo: 'blue', sky: 'blue',
}

// The classes the bridge deliberately leaves alone: solid coloured buttons and
// badges, focus rings, gradients, black overlays, white surfaces, black text.
function keptByBridge(kind, colour, opacity) {
  if (['ring', 'accent', 'stroke', 'from', 'to', 'via'].includes(kind)) return true
  const group = ['text', 'placeholder'].includes(kind) ? 'text' : ['bg', 'fill'].includes(kind) ? 'bg' : 'line'
  if (colour === 'white' || colour === 'black') {
    if (group === 'text') return colour === 'black'
    if (group === 'bg') return true
    return colour === 'white' && !opacity
  }
  const cut = colour.lastIndexOf('-')
  const family = FAMILY[colour.slice(0, cut)] ?? 'colour'
  const shade = Number(colour.slice(cut + 1))
  if (group === 'text') return false
  if (group === 'bg') {
    if (family === 'grey') return shade <= 500
    if (family === 'blue' && shade >= 950) return false
    return shade < 800
  }
  if (family === 'grey') return false
  return !(shade >= 700 || (opacity && Number(opacity) <= 60))
}

// The class names the bridge has a rule for, with the CSS escapes undone (hover\:text-white → hover:text-white)
function bridgeClasses() {
  const css = fs.readFileSync(BRIDGE, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')
  return new Set([...css.matchAll(/\.((?:[\w-]|\\.)+)/g)].map((m) => m[1].replace(/\\(.)/g, '$1')))
}

const OLD_THEME = ['#0c203d', '#0c1829', '#1490a8', '#112240', '#162032', '#163050', '#0b1120']
// bg-[#0C1829], border-[#1490A8]/50 … written with an old theme colour
const OLD_THEME_CLASS =
  /(?<![\w:/-])((?:hover|focus|group-hover|placeholder|disabled|active):)?(?:text|bg|border|divide|placeholder|fill)(?:-[trblxy])?-\[(#[0-9a-fA-F]{6})\](?:\/\d+)?(?![\w-])/g

describe('every page is on the ZAVERO shell', () => {
  it('no page uses the old AuthenticatedLayout', () => {
    const old = pages.filter((p) => /from\s+['"]@\/Layouts\/AuthenticatedLayout\.vue['"]/.test(p.src)).map((p) => p.file)
    expect(old).toEqual([])
  })

  it('no page uses the old study menu', () => {
    expect(pages.filter((p) => /<StudyNav\b/.test(p.src)).map((p) => p.file)).toEqual([])
  })

  // the progress of the full ports: a page joins this list when it drops "legacy"
  it('the pages already ported are not marked legacy', () => {
    const names = ported.map((p) => path.basename(p.file))
    expect(names).toEqual(expect.arrayContaining([
      'IjaraProjection.vue', 'LeasingProjection.vue', 'MicrofinanceProjection.vue',
      'PortfolioMortgageProjection.vue', 'ConsumerFinanceProjection.vue',
      'DirectFactoringProjection.vue', 'ReverseFactoringProjection.vue',
      'MicrofinanceBranchStatus.vue', 'MicrofinanceFunding.vue', 'MicrofinanceNewBranches.vue',
      'SecuritizationProjection.vue', 'SukukProjection.vue',
      'GeneralAssumptions.vue', 'ManpowerProjection.vue', 'ExpensesProjection.vue',
      'FixedAssetsGeneral.vue', 'FixedAssetsPerEmployee.vue', 'FixedAssetsNewBranches.vue',
      'OpeningBalanceStep.vue', 'FinancialResults.vue', 'EnterActuals.vue', 'VariancePage.vue', 'StudyReport.vue', 'Valuation.vue',
    ]))
    // pages whose file name other folders share are named by their path
    expect(ported.map((p) => p.file)).toEqual(expect.arrayContaining([
      'resources/js/Pages/FinancialStudies/Index.vue', 'resources/js/Pages/FinancialStudies/Create.vue',
      'resources/js/Pages/Sales/Upload.vue', 'resources/js/Pages/Revenues/Upload.vue', 'resources/js/Pages/ExpenseAnalysis/Upload.vue',
      'resources/js/Pages/FinancialStatements/Upload.vue', 'resources/js/Pages/Sales/FieldMapping.vue',
      'resources/js/Pages/Revenues/FieldMapping.vue', 'resources/js/Pages/Profitability/Mapping.vue',
      'resources/js/Pages/Revenues/Reports.vue', 'resources/js/Pages/Sales/Reports.vue', 'resources/js/Pages/ExpenseAnalysis/Reports.vue',
      'resources/js/Pages/Revenues/Dashboard.vue', 'resources/js/Pages/Sales/Dashboard.vue',
      'resources/js/Pages/ExpenseAnalysis/Dashboard.vue', 'resources/js/Pages/Profitability/Dashboard.vue',
      'resources/js/Pages/FinancialStatements/Index.vue', 'resources/js/Pages/FinancialStatements/Show.vue',
      'resources/js/Pages/FinancialStatements/Compare.vue', 'resources/js/Pages/FinancialStatements/Create.vue',
      'resources/js/Pages/Kpi/Dashboard.vue', 'resources/js/Pages/Kpi/Entry.vue', 'resources/js/Pages/Kpi/Library.vue',
      'resources/js/Pages/ExpenseAnalysis/Breakeven.vue', 'resources/js/Pages/LoanEngine/Index.vue',
      'resources/js/Pages/Tools/CreditRating.vue',
      'resources/js/Pages/Tools/CustomerCreditRating.vue', 'resources/js/Pages/Tools/DiscountCalculator.vue',
      'resources/js/Pages/Tools/ProductMix.vue',
      'resources/js/Pages/Statistica/Index.vue', 'resources/js/Pages/Statistica/Show.vue', 'resources/js/Pages/Statistica/Compare.vue',
      'resources/js/Pages/Statistica/MultivariateForcast.vue', 'resources/js/Pages/CashForecast/Index.vue', 'resources/js/Pages/Documents/DataRoom.vue',
      'resources/js/Pages/Dashboard/Index.vue', 'resources/js/Pages/Companies/Index.vue', 'resources/js/Pages/Companies/Show.vue',
      'resources/js/Pages/Companies/Create.vue', 'resources/js/Pages/Companies/Edit.vue',
      'resources/js/Pages/Users/Index.vue', 'resources/js/Pages/Users/Create.vue', 'resources/js/Pages/Users/Edit.vue',
      'resources/js/Pages/CompanySettings/Index.vue', 'resources/js/Pages/Projects/Index.vue', 'resources/js/Pages/Projects/Show.vue',
      'resources/js/Pages/Tasks/Index.vue', 'resources/js/Pages/Profile/Edit.vue',
    ]))
  })
})

describe('a fully ported page carries no old colours', () => {
  it('checks the sign-in screens and their layout too', () => {
    expect(guest.map((p) => path.basename(p.file)).sort()).toEqual([
      'ConfirmPassword.vue', 'ForgotPassword.vue', 'Login.vue', 'Register.vue', 'ResetPassword.vue', 'VerifyEmail.vue',
    ])
  })

  const checked = [...ported, ...guest, { file: rel(GUEST_LAYOUT), src: read(GUEST_LAYOUT) }]
  it.each(checked.map((p) => [p.file, p]))('%s', (_file, page) => {
    const template = templateOf(page.src)
    expect(template.match(COLOUR_CLASS) ?? []).toEqual([])
    expect(template.match(HEX) ?? []).toEqual([])
    expect(template).not.toMatch(/class="[^"]*(?<![\w-])in(?![\w-])/)
    // nor in its script or its own styles: colours come from the tokens
    expect(page.src.match(HEX) ?? []).toEqual([])
    expect(page.src.match(/rgba?\(/g) ?? []).toEqual([])
  })
})

// The old pages and the shared parts rendered inside them.
// Classes reach the page from the template and from class names built in the script.
const OLD_FILES = [
  ...legacy.map((p) => p.file),
  // shared parts rendered inside the old pages
  'resources/js/Components/Modal.vue',
  // form parts of the profile page
  'resources/js/Components/TextInput.vue',
  'resources/js/Components/PrimaryButton.vue',
  'resources/js/Components/SecondaryButton.vue',
  'resources/js/Components/DangerButton.vue',
  'resources/js/Components/InputLabel.vue',
  'resources/js/Components/InputError.vue',
  'resources/js/Components/Checkbox.vue',
]

describe('the colour bridge covers the old pages', () => {
  const files = OLD_FILES

  // 72 pages are on the shell (two dead pages were deleted): the old ones still marked legacy, and the ones fully
  // ported leave this list
  it('finds the pages, and none of them is still marked legacy', () => {
    expect(legacy.length + ported.length).toBeGreaterThanOrEqual(72)
    // every page inside the app is fully ported; the bridge only serves the shared old parts left in OLD_FILES
    expect(legacy.map((p) => p.file)).toEqual([])
  })

  it('has a rule for every old colour class the old pages still use', () => {
    const covered = bridgeClasses()
    const missing = new Set()
    for (const file of files) {
      for (const m of read(path.join(ROOT, file)).matchAll(COLOUR_CLASS)) {
        const [whole, , kind, colour, opacity] = m
        if (!keptByBridge(kind, colour, opacity) && !covered.has(whole)) missing.add(whole)
      }
      for (const m of read(path.join(ROOT, file)).matchAll(OLD_THEME_CLASS)) {
        if (OLD_THEME.includes(m[2].toLowerCase()) && !covered.has(m[0])) missing.add(m[0])
      }
    }
    expect([...missing].sort()).toEqual([])
  })

  // The old layout's own <style> loaded only with it; a class it alone defined needs a rule in the bridge now.
  it('still styles every fv- class an old page uses, without the old layout', () => {
    const definedIn = (css) =>
      new Set([...css.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{/g)].flatMap((m) => [...m[1].matchAll(/\.(fv-[\w-]+)/g)].map((c) => c[1])))
    const shared = new Set([
      ...definedIn(fs.readFileSync(path.join(ROOT, 'resources/css/app.css'), 'utf8')),
      ...definedIn(fs.readFileSync(BRIDGE, 'utf8')),
    ])
    const unstyled = legacy.flatMap((p) => {
      const own = definedIn(stylesOf(p.src))
      const used = new Set([...templateOf(p.src).matchAll(/(?<![\w-])(fv-[a-z][\w-]*[a-z0-9])(?![\w-])/g)].map((m) => m[1]))
      return [...used].filter((c) => !own.has(c) && !shared.has(c)).map((c) => `${p.file} ${c}`)
    })
    expect(unstyled).toEqual([])
  })

  // On a page background white text becomes --ink, but on a solid coloured button it stays white.
  it('gives text its old colour back on a solid coloured button', () => {
    const css = fs.readFileSync(BRIDGE, 'utf8')
    expect(css).toMatch(/\.text-white\{color:var\(--ink\);--zvl-text:#ffffff\}/)
    expect(css).toMatch(/:is\([^)]*\.bg-blue-600[,)][^{]*\{color:var\(--zvl-text,#fff\)\}/)
  })

  // Inline styles, style bindings, hover handlers and <style> blocks; class names are the bridge's job.
  it('leaves none of the old theme surfaces in the inline styles of an old page', () => {
    const inlineStyles = (template) =>
      [...template.matchAll(/\s(?:style|:style|v-bind:style|on[a-z]+|@[a-z.-]+|v-on:[a-z.-]+)="([^"]*)"/g)].map((m) => m[1]).join('\n')
    // declarations only: a selector may name an old class on purpose (StudyReport prints .bg-[#0C1829] white)
    const declarations = (css) => [...css.matchAll(/\{([^{}]*)\}/g)].map((m) => m[1]).join('\n')
    const left = legacy.flatMap((p) => {
      const text = `${inlineStyles(templateOf(p.src))}\n${declarations(stylesOf(p.src))}`.toLowerCase()
      return OLD_THEME.filter((hex) => new RegExp(`${hex}\\b`).test(text)).map((hex) => `${p.file} ${hex}`)
    })
    expect(left).toEqual([])
  })
})

// ── how the bridge meets the rest of the CSS ──────────────────────────────
const uncomment = (css) => css.replace(/\/\*[\s\S]*?\*\//g, '')
const bridgeCss = () => uncomment(fs.readFileSync(BRIDGE, 'utf8'))
const zaveroCss = () =>
  fs
    .readdirSync(path.join(ROOT, 'resources/css/zavero'))
    .filter((name) => name.endsWith('.css') && name !== 'legacy-bridge.css')
    .map((name) => ({ name, css: uncomment(fs.readFileSync(path.join(ROOT, 'resources/css/zavero', name), 'utf8')) }))

// a selector list split at its own commas, not the ones inside :not(…) or :is(…)
function splitSelectors(list) {
  const parts = []
  let depth = 0
  let start = 0
  for (let i = 0; i < list.length; i++) {
    if (list[i] === '(') depth++
    else if (list[i] === ')') depth--
    else if (list[i] === ',' && depth === 0) {
      parts.push(list.slice(start, i).trim())
      start = i + 1
    }
  }
  parts.push(list.slice(start).trim())
  return parts
}

// the innermost rules of a stylesheet: { selector, body }
const rulesOf = (css) => [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map((m) => ({ selector: m[1].trim(), body: m[2] }))

function dropGroup(text, name) {
  for (let i = text.indexOf(name); i >= 0; i = text.indexOf(name)) {
    let depth = 0
    let j = i + name.length - 1
    do {
      if (text[j] === '(') depth++
      else if (text[j] === ')') depth--
      j++
    } while (depth > 0 && j < text.length)
    text = text.slice(0, i) + text.slice(j)
  }
  return text
}

// [ids, classes + attributes + pseudo-classes, elements] of one selector; :where() counts nothing
function specificity(selector) {
  const s = dropGroup(selector.replace(/&/g, ':where(html.zv)').replace(/\\./g, '_'), ':where(')
  const pseudoElements = (s.match(/::[\w-]+/g) ?? []).length
  const rest = s.replace(/::[\w-]+/g, ' ')
  const ids = (rest.match(/#[\w-]+/g) ?? []).length
  const classes = (rest.match(/\.[\w-]+|\[[^\]]*\]|:[\w-]+/g) ?? []).length
  const elements = (rest.replace(/#[\w-]+|\.[\w-]+|\[[^\]]*\]|:[\w-]+/g, ' ').match(/(?:^|[\s>+~])[a-z][\w-]*/gi) ?? []).length
  return [ids, classes, elements + pseudoElements]
}
const outranks = (a, b) => (a[0] - b[0] || a[1] - b[1] || a[2] - b[2]) > 0

// the @media print blocks of a stylesheet
function printBlocks(css) {
  return [...css.matchAll(/@media\s+print\b[^{]*\{/g)].map((m) => {
    let depth = 1
    let j = m.index + m[0].length
    while (depth > 0 && j < css.length) {
      if (css[j] === '{') depth++
      else if (css[j] === '}') depth--
      j++
    }
    return css.slice(m.index, j)
  })
}

describe('the colour bridge keeps the old pages readable', () => {
  // Tailwind 3 writes hover:, focus: … after everything else (app.css has no @tailwind variants),
  // so a bridge rule only wins by being stronger, not by coming later.
  it('gives every hover, focus or active colour a stronger rule than Tailwind’s own one', () => {
    const raw = fs.readFileSync(BRIDGE, 'utf8')
    const rules = rulesOf(uncomment(raw.slice(raw.indexOf('/* 6 -'))))
    const weak = []
    for (const { selector } of rules) {
      for (const part of splitSelectors(selector)) {
        const escaped = part.match(/\.((?:[\w-]|\\.)+?\\:(?:[\w-]|\\.)+)/)?.[1]
        if (!escaped) continue
        const variant = escaped.slice(0, escaped.indexOf('\\:'))
        const tailwind =
          variant === 'group-hover' ? `.group:hover .${escaped}`
          : variant === 'placeholder' ? `.${escaped}::placeholder`
          : `.${escaped}:${variant}`
        if (!outranks(specificity(part), specificity(tailwind))) weak.push(part)
      }
    }
    expect(rules.length).toBeGreaterThan(40)
    expect(weak).toEqual([])
  })

  // The old layout never set html.light, so these colours always sat on a dark card; the bridge
  // makes the card white in the light theme. A variable keeps the page's own rules winning.
  it('changes the fixed text colours of the old shared classes through a variable the bridge sets', () => {
    const app = uncomment(fs.readFileSync(path.join(ROOT, 'resources/css/app.css'), 'utf8'))
    const fvBlock = bridgeCss().match(/&\.zv-legacy body\{([^}]*)\}/)?.[1] ?? ''
    const set = new Set([...fvBlock.matchAll(/(--fv-[\w-]+):/g)].map((m) => m[1]))
    // colours that read on a light card and on a dark card alike
    const KEEP = {
      '.fv-avatar': 'white text on its own blue gradient',
      '.fv-badge-inactive': 'slate, 4.8:1 on white',
      '.fv-tag-more': 'slate, 4.8:1 on white',
    }
    const left = []
    for (const { selector, body } of rulesOf(app)) {
      if (!/\.fv-/.test(selector) || selector in KEEP) continue
      const value = body.match(/(?:^|;)\s*color\s*:\s*([^;]+)/)?.[1]?.trim()
      if (!value) continue
      const name = value.match(/^var\((--fv-[\w-]+)/)?.[1]
      if (!name || !set.has(name)) left.push(`${selector} ${value}`)
    }
    expect(left).toEqual([])
  })

  it('keeps the ZAVERO rules off the class names the old pages give their own elements', () => {
    const used = new Set(
      OLD_FILES.flatMap((file) =>
        [...templateOf(read(path.join(ROOT, file))).matchAll(/(?<![:\w-])class="([^"]*)"/g)].flatMap((m) => m[1].split(/\s+/)),
      ),
    )
    // the page's own rule sets everything the ZAVERO rule sets, and the ZAVERO top bar uses it too
    const ALLOWED = ['btn-ghost']
    const reach = []
    for (const { name, css } of zaveroCss()) {
      for (const { selector } of rulesOf(css)) {
        for (const part of splitSelectors(selector)) {
          if (part.includes(':where(:not(.zv-legacy))') || part.startsWith('@')) continue
          const named = [...dropGroup(part.replace(/\\./g, '_'), ':not(').matchAll(/\.([a-zA-Z_][\w-]*)/g)].map((m) => m[1]).filter((c) => c !== 'zv')
          if (named.length && named.every((c) => used.has(c)) && !named.some((c) => ALLOWED.includes(c))) reach.push(`${name}: ${part}`)
        }
      }
    }
    expect(reach).toEqual([])
  })

  it('keeps the line under the last row of an old table', () => {
    const tables = zaveroCss().find((f) => f.name === 'tables.css').css
    const rule = rulesOf(tables).find((r) => /tbody tr:last-child td$/.test(r.selector))
    expect(rule.selector).toContain(':where(:not(.zv-legacy))')
  })

  it('lets a heading without a colour of its own keep the colour around it', () => {
    const reset = rulesOf(bridgeCss()).find((r) => /h1,.*h5$/.test(r.selector))
    expect(reset.body).toMatch(/(^|;)color:inherit(;|$)/)
  })

  // A kept gradient stays dark in the light theme, and what sits on it is mapped for a light page.
  it('leaves no dark grey gradient on an old page', () => {
    const dark = /bg-gradient-to-[trbl]{1,2}\s+from-(?:gray|slate|zinc|neutral|stone)-(?:[7-9]00|950)\b/
    expect(OLD_FILES.filter((file) => dark.test(read(path.join(ROOT, file))))).toEqual([])
  })

  it('gives text its old colour back only on a background still written in a colour, not on a token gradient', () => {
    expect(bridgeCss()).not.toMatch(/\[style\*="background(?:-image)?: linear-gradient"\]/)
  })

  it('writes the text colour of a style object in an old template as a theme token', () => {
    const left = OLD_FILES.flatMap((file) =>
      (templateOf(read(path.join(ROOT, file))).match(/\{\s*color\s*:\s*'#[0-9a-fA-F]{3,6}'\s*\}/g) ?? []).map((m) => `${file} ${m}`),
    )
    expect(left).toEqual([])
  })

  // print is always on white paper: the colours written for it stay as they are
  it('leaves the print styles of an old page as they were written', () => {
    const tokened = OLD_FILES.flatMap((file) =>
      printBlocks(stylesOf(read(path.join(ROOT, file))))
        .filter((block) => block.includes('var(--'))
        .map(() => file),
    )
    expect(tokened).toEqual([])
  })
})

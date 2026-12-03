// jsdom has no layout, so these rules were measured in Chrome (2026-12-01) and are kept by reading the source:
// each one fixed a defect that a class-name test cannot see.
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const read = (file) => fs.readFileSync(path.join(process.cwd(), 'resources', file), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')
const css = (name) => read(`css/zavero/${name}.css`).replace(/\s+/g, ' ')
const page = (name) => read(`js/Pages/${name}.vue`)
const pages = (dir = 'js/Pages') => fs.readdirSync(path.join(process.cwd(), 'resources', dir), { withFileTypes: true })
  .flatMap((e) => (e.isDirectory() ? pages(`${dir}/${e.name}`) : e.name.endsWith('.vue') ? [`${dir}/${e.name}`] : []))

describe('table rules', () => {
  it('no row or first-column rule sets a colour stronger than a cell colour class', () => {
    for (const name of ['tables', 'additions']) {
      const rules = [...css(name).matchAll(/([^{}]+)\{([^{}]*)\}/g)].filter(([, , body]) => /(^|[;\s])color:/.test(body))
      const strong = rules.map(([, sel]) => sel.trim()).filter((sel) => /^(\.tw )?tr\.(sub|tot|yt) td|^\.tw td:first-child$/.test(sel))
      expect(strong).toEqual([])
    }
    expect(css('tables')).toContain(':where(.tw td):first-child{color:var(--ink)}')
  })

  it('a cell over several columns is not pinned over the figures', () => {
    expect(css('tables')).toContain('.tw td:where([colspan]):first-child{position:static;box-shadow:none}')
  })

  it.each(['ConsumerFinance', 'Microfinance'].map((n) => `FinancialStudies/Sales/${n}Projection`).concat('FinancialStudies/Sales/MicrofinanceNewBranches'))(
    '%s: a month is never pinned as if it were the name column', (name) => {
      expect(page(name)).toMatch(/\.month-cell:first-child \{\s*position: static;/)
    })
})

describe('shared rules', () => {
  it('a text box keeps its rows, a ticked box is blue, the first paint is light', () => {
    expect(css('controls')).toMatch(/textarea\.inp\{height:auto/)
    expect(css('base')).toMatch(/input:is\(\[type=checkbox\],\[type=radio\]\)\{color:var\(--blue\)\}/)
    expect(read('css/app.css')).toMatch(/html:not\(\.zv\) body \{\s*background-color: #F3F5F9;/)
  })

  it('the body of a dialog scrolls, its buttons stay in the box', () => {
    expect(css('additions')).toMatch(/\.zv-modal \{ display: flex; flex-direction: column;/)
    expect(css('additions')).toMatch(/\.zv-modal-body \{ min-height: 0; flex: 0 1 auto; overflow: auto;/)
  })

  it('the link back and the wrapping name cell exist for every page', () => {
    expect(css('additions')).toMatch(/\.backlink \{ color: var\(--sec-ink\)/)
    expect(css('additions')).toMatch(/\.name-cell \{[^}]*white-space: normal/)
  })

  it('every dialog the user types into says what may close it', () => {
    const silent = pages().flatMap((file) => [...read(file).matchAll(/<ZvModal\b([\s\S]*?)>\n([\s\S]*?)<\/ZvModal>/g)]
      .filter(([, attrs, inner]) => /<(input|textarea|CopyInput)\b/.test(inner) && !/dismiss="(none|backdrop)"/.test(attrs))
      .map(([, attrs]) => `${file}: ${attrs.match(/title="([^"]*)"/)?.[1]?.replace(/^tx\('(.*)'\)$/, '$1')}`))
    // the old dialog of this one also closed on a press outside and on Esc
    expect(silent).toEqual(['js/Pages/Profile/Partials/DeleteUserForm.vue: Are you sure you want to delete your account?'])
  })

  it('Valuation and the ratio cards do not widen the page', () => {
    for (const [file, cls] of [['FinancialStudies/Valuation', 'va-stack'], ['FinancialStudies/FinancialResults', 'fr-ratios']]) {
      expect(page(file)).toMatch(new RegExp(`\\.${cls} \\{\\s*display: grid;\\s*grid-template-columns: minmax\\(0, 1fr\\);`))
    }
  })
})

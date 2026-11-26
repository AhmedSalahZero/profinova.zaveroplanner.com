import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'
import postcss from 'postcss'

const root = path.resolve(process.cwd(), 'resources/css/zavero')
const files = fs.readdirSync(root).filter((name) => name.endsWith('.css') && name !== 'index.css')
const contents = Object.fromEntries(files.map((name) => [name, fs.readFileSync(path.join(root, name), 'utf8')]))

describe('the trial design CSS stays inside html.zv', () => {
  it.each(files)('%s has one scoped top-level rule', (name) => {
    const parsed = postcss.parse(contents[name], { from: name })
    const rules = parsed.nodes.filter((node) => node.type !== 'comment')
    expect(rules).toHaveLength(1)
    expect(rules[0].type).toBe('rule')
    expect(rules[0].selector).toBe(':where(html.zv)')
  })

  it('has no global print page rule or specificity escape hatch', () => {
    const all = Object.values(contents).join('\n')
    expect(all).not.toMatch(/@page\b/)
    expect(all).not.toContain('!important')
    expect(all).not.toMatch(/prefers-color-scheme/)
  })

  it('defines every custom property used without a fallback', () => {
    const all = Object.values(contents).join('\n')
    const definitions = new Set([...all.matchAll(/(--[\w-]+)\s*:/g)].map((match) => match[1]))
    const usedWithoutFallback = [...all.matchAll(/var\((--[\w-]+)\s*\)/g)].map((match) => match[1])
    const missing = [...new Set(usedWithoutFallback)].filter((variable) => !definitions.has(variable))
    expect(missing).toEqual([])
  })
})

describe('numbers on Arabic pages', () => {
  // Chrome lays a number field out right to left on an Arabic page, so "-5" reads "5-"
  it('writes a typed number left to right in every zv number field, and keeps it on the right', () => {
    const rtl = contents['rtl.css']
    const fields = 'input.inp:is([type=number],[inputmode=numeric],[inputmode=decimal])'
    expect(rtl).toContain(`&[dir="rtl"] ${fields}{direction:ltr;unicode-bidi:isolate}`)
    expect(rtl).toContain(`&[dir="rtl"] :where(${fields}){text-align:right}`)
  })
})

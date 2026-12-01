// ════════════════════════════════════════════════════════════════════
//  ProFinova - JavaScript tests: names, links and libraries of the pages
//  Location: tests/js/guards/NamesAndLinks.test.js
//
//  The app is called ProFinova everywhere a user reads it, no page links to the
//  old /portfolio-companies addresses, and the charts use the chart.js that is
//  installed with the app instead of loading one from the internet.
// ════════════════════════════════════════════════════════════════════
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const ROOT = process.cwd()
const files = (dir) => fs.readdirSync(path.join(ROOT, dir), { withFileTypes: true }).flatMap((e) => {
  const p = `${dir}/${e.name}`
  return e.isDirectory() ? files(p) : /\.(vue|js|php)$/.test(e.name) ? [p] : []
})
const OLD_NAME = /FinVero|InvestaWatch|ZAVERO Service Pro/i
// what a user can read: the source without its comments
const code = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8')
  .replace(/finvero-logo\d*\.png|clearFinveroInlineVars/g, '')   // the logo files and a colour helper keep their names
  .replace(/<!--[\s\S]*?-->/g, '').replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:'"`])\/\/[^\n]*/g, '$1')
const linesWith = (list, re) => list.flatMap((f) => code(f).split('\n').filter((l) => re.test(l)).map((l) => `${f}: ${l.trim()}`))

const front = files('resources/js').filter((f) => !f.endsWith('ziggy.js'))

describe('the name of the app', () => {
  it('is never an old name on a page', () => {
    expect(linesWith(front, OLD_NAME)).toEqual([])
  })

  it('is found beside the name of a logo file too (the check itself)', () => {
    expect(OLD_NAME.test('<img src="/images/finvero-logo12.png" alt="FinVero">'.replace(/finvero-logo\d*\.png/g, ''))).toBe(true)
  })

  it('is never an old name in the text a seeder stores', () => {
    expect(linesWith(files('database/seeders').filter((f) => /DocTemplate/.test(f)), OLD_NAME)).toEqual([])
  })

  it('is never an old name in an email or on the page frame', () => {
    expect(linesWith(files('resources/views'), OLD_NAME)).toEqual([])
  })

  it('is never an old name in an Excel file', () => {
    expect(linesWith([...files('app/Http/Controllers'), ...files('app/Exports')], /FinVero|InvestaWatch/i)).toEqual([])
  })

  it('is added to the tab title by the app, so a page title does not repeat it', () => {
    expect(linesWith(front.filter((f) => f.includes('/Pages/')), /<Head[^>]*ProFinova/)).toEqual([])
  })
})

describe('links and libraries', () => {
  it('no page links to /portfolio-companies', () => {
    expect(linesWith(front, /portfolio-companies/)).toEqual([])
  })

  it('no page loads chart.js from the internet', () => {
    // Cash Forecast has no address yet and waits for its own task
    expect(linesWith(front.filter((f) => !f.includes('Pages/CashForecast/')), /https?:\/\/[^'"]*chart/i)).toEqual([])
  })

  it('the Dashboard button of Breakeven opens the expense dashboard', () => {
    expect(code('resources/js/Pages/ExpenseAnalysis/Breakeven.vue')).toMatch(/\/expenses\/dashboard`"[^>]*>Dashboard</)
  })
})

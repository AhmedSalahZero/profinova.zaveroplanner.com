// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: no component carries its markup as a runtime template string
//  Location: tests/js/guards/NoRuntimeTemplates.test.js
//
//  The browser build uses the runtime-only Vue (vue.runtime.esm-bundler.js), which has no template
//  compiler: a component written as { template: `...` } renders nothing there. The tests run on the
//  full Vue build, which does compile it, so a page test cannot see the problem. This guard reads the
//  source instead: every component's markup must sit in a <template> block that Vite compiles.
// ════════════════════════════════════════════════════════════════════
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const root = path.resolve(process.cwd(), 'resources/js')
const walk = (dir) => fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
  const full = path.join(dir, entry.name)
  return entry.isDirectory() ? walk(full) : /\.(vue|js)$/.test(entry.name) ? [full] : []
})
const withoutComments = (text) => text.replace(/<!--[\s\S]*?-->/g, '').replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '')

describe('components are compiled at build time', () => {
  it('has no component with a template string, which the runtime-only Vue of the browser build cannot render', () => {
    const offenders = walk(root)
      .filter((file) => /\btemplate\s*:\s*[`'"]/.test(withoutComments(fs.readFileSync(file, 'utf8'))))
      .map((file) => path.relative(process.cwd(), file))
    expect(offenders).toEqual([])
  })
})

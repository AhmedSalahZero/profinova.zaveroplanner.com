// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: no component carries its markup as a runtime template string
//  Location: tests/js/guards/NoRuntimeTemplates.test.js
//
//  The browser build uses the runtime-only Vue (vue.runtime.esm-bundler.js), which has no template
//  compiler: a component written as { template: `...` } renders nothing there. The tests run on the
//  full Vue build, which does compile it, so a page test cannot see the problem. This guard reads the
//  source instead: every component's markup must sit in a <template> block that Vite compiles.
//  It reads only script code (the <script> blocks of a .vue file) and looks for a template key whose
//  value is a string of markup. A template given through a variable ({ template: tpl }) is not seen.
// ════════════════════════════════════════════════════════════════════
import { describe, expect, it } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const root = path.resolve(process.cwd(), 'resources/js')
const walk = (dir) => fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
  const full = path.join(dir, entry.name)
  return entry.isDirectory() ? walk(full) : /\.(vue|js|mjs|ts|jsx|tsx)$/.test(entry.name) ? [full] : []
})

const SCRIPT_BLOCK = /<script\b[^>]*>([\s\S]*?)<\/script>/g
// a template key (bare or quoted, not part of a longer name such as grid-template) set to a string that holds
// markup or a {{ }} anywhere before the next quote of the same kind (an escaped quote does not end it). A backtick
// inside ${} does end it, so markup in a template literal nested inside another one is not seen.
const TEMPLATE_STRING = /(?<![\w$.-])(['"]?)template\1\s*:\s*(?:String\.raw\s*)?([`'"])(?:\\[\s\S]|(?!\2)[^\\])*?(?:<|\{\{)/
const scriptOf = (file, text) => (file.endsWith('.vue') ? [...text.matchAll(SCRIPT_BLOCK)].map((match) => match[1]).join('\n') : text)
// comments that start a line; a "/*" inside a string such as 'image/*' is left alone
const withoutComments = (code) => code.replace(/^\s*\/\*[\s\S]*?\*\//gm, '').replace(/^\s*\/\/.*$/gm, '')
const hasTemplateString = (file, text) => TEMPLATE_STRING.test(withoutComments(scriptOf(file, text)))

describe('components are compiled at build time', () => {
  it('has no component with a template string, which the runtime-only Vue of the browser build cannot render', () => {
    const offenders = walk(root)
      .filter((file) => hasTemplateString(file, fs.readFileSync(file, 'utf8')))
      .map((file) => path.relative(process.cwd(), file))
    expect(offenders).toEqual([])
  })

  it('finds a template string however the key is written', () => {
    const found = ['template: `<div/>`', 'template: `\n    <div class="x">`', "'template': '<p/>'", '"template": "<p/>"', 'template: String.raw`<p/>`', "{ components: { Panel: { props: ['a'], template: '<b>{{ a }}</b>' } } }",
      // a "/*" inside a string must not start a comment that swallows the code after it
      "const accept = 'image/*'\nconst Panel = { template: '<div/>' }\n/* the end */",
      // markup that does not open the string: text or a {{ }} first
      "{ template: '{{ t }}' }", "{ template: 'Hello <b>x</b>' }", '{ template: `\n  {{ a }} <b/>`\n}', "{ template: 'it\\'s <b>x</b>' }"]
    expect(found.filter((code) => !hasTemplateString('a.js', code))).toEqual([])
  })

  it('leaves alone what only looks like one', () => {
    const fine = [
      "grid-template: 'a b' / 1fr 1fr",
      "grid-template: '<x>' / 1fr",
      "{ template: 'standard' }",
      "templateUrl: '<x>'",
      "  // template: `<div/>`",
      "/* template: `<div/>` */",
      "const accept = 'image/*'\nconst label = 'Upload'",
      // a "<" or "{{" after the template string has closed belongs to other code
      "{ template: 'a' }, b = '<x>'",
      "{ template: 'it\\'s plain' }, c = '{{ x }}'",
    ]
    expect(fine.filter((code) => hasTemplateString('a.js', code))).toEqual([])
  })

  it('reads only the script of a .vue file, not its markup or its styles', () => {
    const vue = (script) => `<template><p>template: '<b>'</p></template>\n<script setup>\n${script}\n</script>\n<style scoped>.g { grid-template: 'a' }</style>`
    expect(hasTemplateString('Page.vue', vue('const a = 1'))).toBe(false)
    expect(hasTemplateString('Page.vue', vue("const Panel = { template: '<div/>' }"))).toBe(true)
  })
})

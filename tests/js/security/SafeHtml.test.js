// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript security tests: notes and HTML
//  Location: tests/js/security/SafeHtml.test.js
//
//  1. cleanHtml removes everything that could run code and keeps the formatting
//  2. it is the twin of the PHP cleaner (same lists)
//  3. every v-html / innerHTML in a page goes through it (new unsafe ones fail)
// ════════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'
import { cleanHtml, ALLOWED_TAGS, DROPPED_WITH_CONTENT, ALLOWED_ATTRIBUTES, ALLOWED_STYLE_PROPERTIES } from '@/Utils/safeHtml.js'

const ATTACKS = {
  'script tag': '<script>alert(1)</script>hello',
  'image error handler': '<img src=x onerror=alert(1)>',
  'click handler': '<p onclick="steal()">p</p>',
  'javascript link': '<a href="javascript:alert(1)">x</a>',
  'javascript link, spaced': '<a href="java\tscript:alert(1)">x</a>',
  'javascript link, encoded': '<a href="java&#x09;script:alert(1)">x</a>',
  'javascript link, upper': '<a href="JaVaScRiPt:alert(1)">x</a>',
  'data html link': '<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>',
  'svg onload': '<svg onload=alert(1)><circle/></svg>',
  'math link': '<math><mi xlink:href="javascript:alert(1)">x</mi></math>',
  'iframe': '<iframe src="https://evil.example"></iframe>',
  'object': '<object data="x"></object>',
  'embed': '<embed src="x">',
  'form': '<form action="https://evil.example"><input name=p></form>',
  'style tag': '<style>body{display:none}</style>t',
  'style url': '<div style="background:url(javascript:alert(1))">t</div>',
  'style expression': '<div style="width:expression(alert(1))">t</div>',
  'nested script trick': '<<script>script>alert(1)<</script>/script>',
  'body onload': '<body onload=alert(1)>t',
  'meta refresh': '<meta http-equiv="refresh" content="0;url=https://evil.example">',
  'base tag': '<base href="https://evil.example/">',
  'image data html': '<img src="data:text/html;base64,AAAA">',
  'autofocus handler': '<div onfocus=alert(1) tabindex=0 autofocus>t</div>',
}

describe('cleanHtml removes everything that can run code', () => {
  it.each(Object.entries(ATTACKS))('%s', (_name, attack) => {
    const clean = cleanHtml(attack).toLowerCase()
    for (const bad of ['<script', '<iframe', '<object', '<embed', '<form', '<svg', '<math', '<style', '<meta', '<base', ' on', 'javascript', 'expression', 'data:text', 'url(']) {
      expect(clean, `'${bad}' survived in: ${attack}`).not.toContain(bad)
    }
  })

  it('what is left, once put on a real page, has no handler, script or active element', () => {
    const box = document.createElement('div')
    for (const attack of Object.values(ATTACKS)) box.innerHTML += cleanHtml(attack)
    expect(box.querySelectorAll('script,iframe,object,embed,form,svg,math,style,meta,base,input').length).toBe(0)
    for (const el of box.querySelectorAll('*')) {
      for (const attr of el.attributes) {
        expect(attr.name.startsWith('on'), `${el.tagName} kept ${attr.name}`).toBe(false)
        if (['href', 'src'].includes(attr.name)) expect(attr.value.replace(/\s/g, '').toLowerCase()).not.toMatch(/^javascript:|^data:text/)
      }
    }
  })

  it('cleaning twice changes nothing', () => {
    for (const attack of Object.values(ATTACKS)) { const once = cleanHtml(attack); expect(cleanHtml(once)).toBe(once) }
  })
})

describe('cleanHtml keeps the formatting the editors make', () => {
  it.each([
    '<b>bold</b> <i>it</i> <u>under</u>',
    '<ul><li>a</li><li>b</li></ul>',
    '<ol><li>1</li></ol>',
    '<h1>Title</h1><h2>Sub</h2>',
    '<font color="#ff0000" size="3">red</font>',
    '<span style="background-color: yellow">marked</span>',
    '<a href="https://example.com/p" rel="noopener noreferrer nofollow" target="_blank">link</a>',
    '<img src="data:image/png;base64,AAAA" alt="a">',
    'مرحبا <b>عالم</b> &amp; 5 &lt; 6',
  ])('%s', (good) => { expect(cleanHtml(good)).toBe(good) })

  it('a table with its cell style survives (the Sales editor builds these)', () => {
    const out = cleanHtml('<table><tbody><tr><td style="border:1px solid #374151;padding:8px 12px;background:#1f2937;color:#d1d5db">c</td></tr></tbody></table>')
    expect(out).toContain('<td'); expect(out).toContain('border: 1px solid #374151'); expect(out).toContain('padding: 8px 12px')
  })
  it('dangerous parts go, text stays', () => {
    expect(cleanHtml('<script>alert(1)</script>hello')).toBe('hello')
    expect(cleanHtml('<p onclick="x()">p</p>')).toBe('<p>p</p>')
    expect(cleanHtml('<custom-tag>x</custom-tag>')).toBe('x')
  })
  it('empty and missing give an empty string', () => { expect(cleanHtml(null)).toBe(''); expect(cleanHtml(undefined)).toBe(''); expect(cleanHtml('  ')).toBe('') })
  it('numbers are accepted', () => { expect(cleanHtml(5)).toBe('5') })
})

// ── the two cleaners must agree ──────────────────────────────────────────────
describe('the browser cleaner is the twin of the PHP cleaner', () => {
  const php = fs.readFileSync(path.join(process.cwd(), 'app/Support/SafeHtml.php'), 'utf8')
  const listOf = (name) => {
    const m = php.match(new RegExp(`const ${name} = \\[([\\s\\S]*?)\\];`))
    expect(m, `${name} not found in SafeHtml.php`).toBeTruthy()
    return [...m[1].matchAll(/'([^']+)'/g)].map((x) => x[1])
  }
  it.each([['ALLOWED_TAGS', ALLOWED_TAGS], ['DROPPED_WITH_CONTENT', DROPPED_WITH_CONTENT], ['ALLOWED_ATTRIBUTES', ALLOWED_ATTRIBUTES], ['ALLOWED_STYLE_PROPERTIES', ALLOWED_STYLE_PROPERTIES]])('%s are identical', (name, js) => {
    expect(listOf(name)).toEqual(js)
  })
  it('no list allows a tag that is also dropped', () => {
    expect(ALLOWED_TAGS.filter((t) => DROPPED_WITH_CONTENT.includes(t))).toEqual([])
  })
  it('no allowed attribute can carry a script handler', () => {
    expect(ALLOWED_ATTRIBUTES.filter((a) => a.startsWith('on'))).toEqual([])
  })
})

// ── every place that turns text into live HTML ───────────────────────────────
describe('every v-html and innerHTML in the pages is cleaned first', () => {
  const walk = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((e) => {
    const p = path.join(d, e.name)
    return e.isDirectory() ? walk(p) : /\.(vue|js)$/.test(e.name) ? [p] : []
  })
  const files = walk(path.join(process.cwd(), 'resources/js')).filter((f) => !f.endsWith('Utils/safeHtml.js'))
  const hits = []
  for (const f of files) {
    fs.readFileSync(f, 'utf8').split(/\r?\n/).forEach((line, i) => {
      const rel = path.relative(process.cwd(), f).replace(/\\/g, '/')
      for (const m of line.matchAll(/v-html\s*=\s*"([^"]*)"/g)) hits.push({ rel, line: i + 1, kind: 'v-html', expr: m[1] })
      const a = line.match(/\.(?:inner|outer)HTML\s*=(?!=)\s*(.*)$/)
      if (a) hits.push({ rel, line: i + 1, kind: 'innerHTML', expr: a[1].trim() })
      if (/insertAdjacentHTML\s*\(|document\.write(ln)?\s*\(|(?<![\w.$])eval\s*\(|new\s+Function\s*\(/.test(line)) hits.push({ rel, line: i + 1, kind: 'other', expr: line.trim() })
    })
  }

  // Text the code itself writes (never user text): empty strings and a plain space.
  const CONSTANT = /^(''|""|'&nbsp;'|"&nbsp;"|``)\s*;?\s*(\}|\)|$)/
  // Places checked by hand. None now: the old layout drew its module icons with v-html and went with it.
  const REVIEWED = []

  it('finds the places', () => { expect(hits.length).toBeGreaterThan(10) })

  it('each one is cleaned, constant, or reviewed', () => {
    const unsafe = hits.filter((h) => {
      if (/cleanHtml\(/.test(h.expr) || h.expr === 'introInitialHtml') return false
      if (h.kind === 'innerHTML' && CONSTANT.test(h.expr)) return false
      if (REVIEWED.some((r) => r.rel === h.rel && r.expr === h.expr)) return false
      return true
    })
    expect(unsafe.map((h) => `${h.rel}:${h.line} ${h.kind} ${h.expr}`), 'These put text on the page as live HTML without cleaning it').toEqual([])
  })

  // The ZAVERO shell names each menu icon in its own menu list and draws it from its own icon list as plain
  // <path d="…">, so the server never puts markup into the menu.
  it('the layout icons come from the layout\'s own list, not from the server', () => {
    const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8')
    const menu = read('resources/js/Utils/appMenu.js')
    expect(menu).toMatch(/icon\s*:\s*['"`]/)                       // icons are named in the file
    expect(menu).not.toMatch(/page\.props|usePage/)
    const icon = read('resources/js/Components/Zavero/ZvIcon.vue')
    expect(icon).toMatch(/import \{ icons \} from '\.\/icons\.js'/)
    expect(icon).toMatch(/<path v-for="path in paths" :key="path" :d="path" \/>/)
    expect(icon).not.toMatch(/v-html|innerHTML/)
  })
})

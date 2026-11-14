// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - JavaScript tests: every address a page asks for exists
//  Location: tests/js/guards/RouteNames.test.js
//
//  Reads routes/web.php and routes/auth.php to learn every route NAME and the
//  {parameters} it needs, then reads every Vue page and checks each
//  route('some.name', {...}) call:
//    1. the name exists (for example "company.sales.get-notes", never the
//       short "sales.get-notes"),
//    2. every parameter the address needs is given, with the right word
//       (for example "noteId", not "note"),
//    3. every address typed by hand, such as `/companies/${id}/expenses/notes`,
//       matches a real route.
//  A wrong name makes a button silently do nothing in the browser, so this
//  test finds the mistake before a user does.
// ════════════════════════════════════════════════════════════════════
import { describe, it, expect } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'

const ROOT = process.cwd()   // tests are always run from the project folder (npm run test)
const read = (p) => fs.readFileSync(path.join(ROOT, p), 'utf8').replace(/\r/g, '')

// ── learn the routes ────────────────────────────────────────────────
function learnRoutes(files) {
  const found = {}
  for (const file of files) {
    let s = read(file)
    s = s.replace(/\/\/[^\n]*/g, '').replace(/->\s*\n\s*/g, '->').replace(/\n\s*->/g, '->')
    // a route written across several lines is joined into one statement
    const joined = []
    let buf = ''
    for (const ln of s.split('\n')) {
      const t = ln.trim()
      if (!t) continue
      buf = buf ? `${buf} ${t}` : t
      if (buf.startsWith('Route::') && !/[;{]$/.test(buf)) continue
      joined.push(buf)
      buf = ''
    }
    if (buf) joined.push(buf)
    s = joined.join('\n')
    const stack = []
    let depth = 0
    for (const raw of s.split('\n')) {
      const line = raw.trim()
      if (!line) continue
      const opens = (line.match(/\{/g) || []).length
      const closes = (line.match(/\}/g) || []).length
      const isGroup = /->group\(\s*function/.test(line)
      const names = [...line.matchAll(/->name\('([^']*)'\)|Route::name\('([^']*)'\)/g)].map((m) => m[1] ?? m[2])
      const namePrefix = names.join('')
      const uriPrefix = [...line.matchAll(/(?:Route::|->)prefix\('([^']*)'\)/g)].map((m) => m[1].replace(/^\/|\/$/g, '')).join('/')
      if (isGroup && line.endsWith('{')) {
        stack.push({ depth: depth + 1, name: namePrefix, uri: uriPrefix })
      } else if (names.length && line.includes('Route::') && !isGroup) {
        const m = line.match(/Route::(?:get|post|put|patch|delete|any|match)\(\s*(?:\[[^\]]*\]\s*,\s*)?'([^']*)'/)
        const uri = [...stack.map((g) => g.uri).filter(Boolean), (m ? m[1] : '').replace(/^\/|\/$/g, '')].join('/')
        found[stack.map((g) => g.name).join('') + namePrefix] = uri
      }
      depth += opens - closes
      while (stack.length && depth < stack[stack.length - 1].depth) stack.pop()
    }
  }
  return found
}

const ROUTES = learnRoutes(['routes/web.php', 'routes/auth.php'])

// ── find every route() call in the pages ────────────────────────────
function walk(dir) {
  return fs.readdirSync(path.join(ROOT, dir), { withFileTypes: true }).flatMap((e) => {
    const p = path.join(dir, e.name)
    if (e.isDirectory()) return walk(p)
    return (/\.(vue|js)$/.test(e.name) && e.name !== 'ziggy.js') ? [p] : []
  })
}
const calls = []
for (const file of walk('resources/js')) {
  const s = read(file)
  for (const m of s.matchAll(/route\(\s*['"]([\w.\-]+)['"]\s*(?:,\s*(\{[^}]*\}|[^)]*))?\)/g)) {
    calls.push({ file: file.replace(/\\/g, '/'), name: m[1], arg: (m[2] ?? '').trim() })
  }
}
const required = (uri) => [...uri.matchAll(/\{(\w+)(\?)?\}/g)].filter((m) => !m[2]).map((m) => m[1])

describe('learning the routes', () => {
  it('finds the routes file and a healthy number of names', () => {
    expect(Object.keys(ROUTES).length).toBeGreaterThan(250)
  })

  it('knows names that are inside several levels of groups', () => {
    for (const n of ['company.sales.get-notes', 'company.revenues.dashboard-data', 'company.financial-studies.results.extra-equity', 'company.credit-rating.calculate', 'login', 'password.email', 'profile.update', 'users.toggle-active', 'loan-engine.calculate']) {
      expect(ROUTES, n).toHaveProperty([n])
    }
  })

  it('does not invent names', () => {
    for (const n of ['sales.get-notes', 'sales.update-note', 'revenues.destroy-note', 'company.sales.nonsense']) expect(ROUTES).not.toHaveProperty([n])
  })

  it('learns the parameters of an address', () => {
    expect(required(ROUTES['company.sales.update-note'])).toEqual(['company', 'noteId'])
    expect(required(ROUTES['company.revenues.update-note'])).toEqual(['company', 'note'])
    expect(required(ROUTES['users.update'])).toEqual(['user'])
  })
})

describe('every page asks for an address that exists', () => {
  it('finds the route() calls of the pages', () => {
    expect(calls.length).toBeGreaterThan(150)
  })

  it('every route name used by a page is a real route name', () => {
    const unknown = [...new Map(calls.filter((c) => !(c.name in ROUTES)).map((c) => [`${c.name}  (${c.file})`, 1])).keys()]
    expect(unknown, 'These pages ask for a route name that does not exist: ' + unknown.join('; ')).toEqual([])
  })

  it('every address is given all the parameters it needs, spelled the way the route spells them', () => {
    const problems = []
    for (const c of calls) {
      if (!(c.name in ROUTES) || !c.arg.startsWith('{')) continue
      const given = new Set([...c.arg.matchAll(/(\w+)\s*:/g)].map((m) => m[1]).concat([...c.arg.matchAll(/(?:^|[{,])\s*(\w+)\s*(?=[,}])/g)].map((m) => m[1])))
      const missing = required(ROUTES[c.name]).filter((p) => !given.has(p))
      if (missing.length) problems.push(`${c.name} needs {${missing.join(', ')}} but ${c.file} gives ${c.arg}`)
    }
    expect(problems).toEqual([])
  })

  it('a single value passed to route() is only used for an address with exactly one parameter', () => {
    const problems = []
    for (const c of calls) {
      if (!(c.name in ROUTES) || !c.arg || c.arg.startsWith('{') || c.arg.startsWith('[')) continue
      const n = required(ROUTES[c.name]).length
      if (n !== 1) problems.push(`${c.name} needs ${n} parameters but ${c.file} gives one value (${c.arg.slice(0, 40)})`)
    }
    expect(problems).toEqual([])
  })

  it('the rule "company routes always start with company." holds for the analysis pages', () => {
    const bare = calls.filter((c) => /^(sales|revenues|expenses|profitability)\./.test(c.name))
    expect(bare.map((c) => `${c.name} (${c.file})`)).toEqual([])
  })
})

// ── addresses typed by hand: /companies/${company.id}/something/... ─────────
const segmentsOf = (s) => s.replace(/^\/|\/$/g, '').split('/')
const matches = (typed, uri) => {
  const a = segmentsOf(typed)
  const b = segmentsOf(uri)
  return a.length === b.length && a.every((x, i) => x === 'X' || /^\{\w+\??\}$/.test(b[i]) || x === b[i])
}
const typedAddresses = new Map()
for (const file of walk('resources/js')) {
  const s = read(file)
  for (const m of s.matchAll(/[`'"](\/companies\/(?:\$\{[^}]+\}|[\w-]+)(?:\/[\w-]+|\/\$\{[^}]+\})*)(?:\?[^`'"]*)?[`'"]/g)) {
    const norm = m[1].replace(/\$\{[^}]+\}/g, 'X')
    if (!typedAddresses.has(norm)) typedAddresses.set(norm, new Set())
    typedAddresses.get(norm).add(file.replace(/\\/g, '/'))
  }
}
const uris = Object.values(ROUTES)

const KNOWN_UNROUTED = []   // pages that exist but have no route yet (none at the moment)
const isKnownGap = (addr) => KNOWN_UNROUTED.some((g) => addr.replace(/^\//, '') === g.replace(/^\//, '') || addr.replace(/^\//, '').startsWith(g.replace(/^\//, '') + '/'))
const isStatementsCashLink = () => false

describe('every address typed by hand in a page matches a real route', () => {
  it('finds the typed addresses', () => {
    expect(typedAddresses.size).toBeGreaterThan(40)
  })

  it('every typed address (except the known gaps) matches a route', () => {
    const dead = [...typedAddresses.entries()]
      .filter(([addr]) => !uris.some((u) => matches(addr, u)))
      .filter(([addr]) => !isKnownGap(addr) && !isStatementsCashLink(addr))
      .map(([addr, files]) => `${addr}  (${[...files].join(', ')})`)
    expect(dead, 'These addresses typed in a page match no route: ' + dead.join('; ')).toEqual([])
  })

  it('the known gaps are still gaps (list is empty now; add a gap here only on purpose)', () => {
    for (const gap of KNOWN_UNROUTED) {
      const routed = uris.some((u) => matches(gap, u) || u.replace(/^\/|\/$/g, '').includes(gap.replace('/companies/X/', '')))
      expect(routed, `${gap} now has a route: remove it from KNOWN_UNROUTED`).toBe(false)
    }
  })

  it('the Sukuk issuance addresses (written across several lines in the routes file) are found', () => {
    expect(Object.keys(ROUTES).some((n) => n.endsWith('sukuk.save-issuance'))).toBe(true)
    expect(Object.keys(ROUTES).some((n) => n.endsWith('sukuk.issuance-report'))).toBe(true)
  })
})

// ── the /tasks addresses typed by hand in the Tasks page ───────────────────
describe('the /tasks addresses typed in the Tasks page match real routes', () => {
  const typed = []
  for (const m of read('resources/js/Pages/Tasks/Index.vue').matchAll(/[`'"](\/tasks(?:\/\$\{[^}]+\}|\/[\w-]+)*)[`'"]/g)) typed.push(m[1].replace(/\$\{[^}]+\}/g, 'X'))
  it('finds them', () => { expect(typed.length).toBeGreaterThanOrEqual(3) })
  it('every one matches a route', () => {
    const dead = typed.filter((addr) => !uris.some((u) => matches(addr, u)))
    expect(dead, 'These /tasks addresses match no route: ' + dead.join('; ')).toEqual([])
  })
})

// ── the study card "Continue" button builds its address from the step name ──
describe('every step the study card can continue to is a real route', () => {
  it.each(['edit', 'general-assumptions', 'sales', 'manpower', 'expenses', 'fixed-assets', 'opening-balance', 'results'])('company.financial-studies.%s exists', (step) => {
    expect(ROUTES, step).toHaveProperty([`company.financial-studies.${step}`])
  })
  it('the removed COGS and old Sales-save routes are gone', () => {
    expect(ROUTES).not.toHaveProperty(['company.financial-studies.cogs'])
    expect(ROUTES).not.toHaveProperty(['company.financial-studies.save-cogs'])
    expect(ROUTES).not.toHaveProperty(['company.financial-studies.save-sales'])
  })
})

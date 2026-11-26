const owners = new Map()
let originalAccent = null

function syncScope() {
  const root = document.documentElement
  const body = document.body

  if (owners.size === 0) {
    root.classList.remove('zv', 'sn-min', 'zv-legacy')
    if (originalAccent === null) body.removeAttribute('data-accent')
    else body.setAttribute('data-accent', originalAccent)
    originalAccent = null
    return
  }

  root.classList.add('zv')
  const { accent, legacy } = [...owners.values()].at(-1)
  body.setAttribute('data-accent', accent)
  // a page that still has its old markup: resources/css/zavero/legacy-bridge.css maps its colours
  root.classList.toggle('zv-legacy', legacy)
}

export function enterZaveroScope(accent = 'violet', { legacy = false } = {}) {
  const owner = Symbol('zavero-scope')
  if (owners.size === 0) originalAccent = document.body.getAttribute('data-accent')
  owners.set(owner, { accent, legacy })
  syncScope()

  return () => {
    owners.delete(owner)
    syncScope()
  }
}

export function setZaveroSidebarCollapsed(collapsed) {
  document.documentElement.classList.toggle('sn-min', collapsed)
}

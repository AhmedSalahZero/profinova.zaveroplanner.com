const owners = new Map()
let originalAccent = null

function syncScope() {
  const root = document.documentElement
  const body = document.body

  if (owners.size === 0) {
    root.classList.remove('zv', 'sn-min')
    if (originalAccent === null) body.removeAttribute('data-accent')
    else body.setAttribute('data-accent', originalAccent)
    originalAccent = null
    return
  }

  root.classList.add('zv')
  const { accent } = [...owners.values()].at(-1)
  body.setAttribute('data-accent', accent)
}

export function enterZaveroScope(accent = 'violet') {
  const owner = Symbol('zavero-scope')
  if (owners.size === 0) originalAccent = document.body.getAttribute('data-accent')
  owners.set(owner, { accent })
  syncScope()

  return () => {
    owners.delete(owner)
    syncScope()
  }
}

export function setZaveroSidebarCollapsed(collapsed) {
  document.documentElement.classList.toggle('sn-min', collapsed)
}

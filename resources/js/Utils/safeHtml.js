// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS - safeHtml
//  Location: resources/js/Utils/safeHtml.js
//
//  The note editors save formatted text as HTML and the dashboards show it with
//  v-html. Without cleaning, <img src=x onerror=...> would RUN in the browser of
//  everybody who opens the note. cleanHtml() keeps only harmless formatting.
//  Twin of app/Support/SafeHtml.php (same lists - keep them identical; a test
//  compares them).
// ════════════════════════════════════════════════════════════════════

export const ALLOWED_TAGS = [
  'p', 'div', 'span', 'br', 'hr', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'del', 'sub', 'sup',
  'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'font', 'a',
  'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'colgroup', 'col', 'img',
]

export const DROPPED_WITH_CONTENT = [
  'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
  'svg', 'math', 'form', 'input', 'button', 'select', 'textarea', 'link', 'meta', 'base', 'title', 'head',
  'audio', 'video', 'source', 'canvas', 'dialog', 'xmp', 'plaintext',
]

export const ALLOWED_ATTRIBUTES = [
  'style', 'colspan', 'rowspan', 'align', 'dir', 'color', 'face', 'size', 'href', 'src', 'alt', 'width', 'height', 'span',
]

export const ALLOWED_STYLE_PROPERTIES = [
  'color', 'background', 'background-color', 'font-size', 'font-weight', 'font-style', 'font-family',
  'text-align', 'text-decoration', 'text-indent', 'line-height', 'vertical-align', 'white-space', 'direction',
  'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'border-collapse', 'border-color',
  'border-style', 'border-width', 'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
  'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'width', 'height', 'min-width', 'list-style-type',
]

function safeUrl(url, image) {
  // Browsers ignore spaces, tabs and line breaks inside "java\nscript:".
  const compact = String(url).replace(/[\u0000- \u007f]+/g, '').toLowerCase()
  if (compact === '') return false
  if (image && /^data:image\/(png|jpe?g|gif|webp);base64,[a-z0-9+/=]+$/.test(compact)) return true
  if (/^(https?:|mailto:)/.test(compact)) return !image || compact.startsWith('http')
  return !/^[a-z][a-z0-9+.-]*:/.test(compact) && !compact.startsWith('//')
}

function cleanStyle(style) {
  const kept = []
  for (const declaration of String(style).split(';')) {
    const at = declaration.indexOf(':')
    if (at === -1) continue
    const property = declaration.slice(0, at).trim().toLowerCase()
    const value = declaration.slice(at + 1).trim()
    if (!ALLOWED_STYLE_PROPERTIES.includes(property)) continue
    if (value === '' || /url\s*\(|expression|javascript|behavior|binding|@import|\\|\/\*|<|>|&#/i.test(value)) continue
    kept.push(`${property}: ${value}`)
  }
  return kept.join('; ')
}

function cleanAttributes(el, tag) {
  for (const attr of Array.from(el.attributes)) {
    const name = attr.name.toLowerCase()
    let keep = ALLOWED_ATTRIBUTES.includes(name)
    if (keep && name === 'href') keep = tag === 'a' && safeUrl(attr.value, false)
    else if (keep && name === 'src') keep = tag === 'img' && safeUrl(attr.value, true)
    else if (keep && name === 'style') {
      const clean = cleanStyle(attr.value)
      if (clean === '') keep = false
      else el.setAttribute('style', clean)
    }
    if (!keep) el.removeAttribute(attr.name)
  }
  if (tag === 'a' && el.hasAttribute('href')) {
    el.setAttribute('rel', 'noopener noreferrer nofollow')
    el.setAttribute('target', '_blank')
  }
  if (tag === 'img' && !el.hasAttribute('src')) el.remove()
}

function cleanChildren(parent) {
  for (const node of Array.from(parent.childNodes)) {
    if (node.nodeType === 3) continue                       // text is safe: it is escaped when written out
    if (node.nodeType !== 1) { parent.removeChild(node); continue }   // comments and the like
    const tag = node.tagName.toLowerCase()
    if (DROPPED_WITH_CONTENT.includes(tag)) { parent.removeChild(node); continue }
    cleanChildren(node)
    if (!ALLOWED_TAGS.includes(tag)) {
      while (node.firstChild) parent.insertBefore(node.firstChild, node)
      parent.removeChild(node)
      continue
    }
    cleanAttributes(node, tag)
  }
}

/** Returns the HTML with everything but harmless formatting removed. Safe for v-html. */
export function cleanHtml(html) {
  if (html === null || html === undefined) return ''
  const text = String(html)
  if (text.trim() === '') return ''
  // A detached document: nothing in it runs, loads or fires events while we clean it.
  const doc = new DOMParser().parseFromString(`<!doctype html><body>${text}`, 'text/html')
  cleanChildren(doc.body)
  return doc.body.innerHTML
}

export default cleanHtml

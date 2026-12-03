// tx('English text')  ->  the text in the language the user chose.
// tx('Back to {name}', { name: company.name })  ->  fills the {name} placeholder.
// English is the default. Arabic texts live in ar.pages.js; a text with no Arabic entry stays English.
import i18n from './index.js'
import arPages from './ar.pages.js'

const dictionaries = { ar: arPages }

function lookup(dict, text) {
  if (!dict || typeof text !== 'string') return text
  if (dict[text] !== undefined) return dict[text]
  // a value such as "product" may be listed as "Product"
  const capital = text.charAt(0).toUpperCase() + text.slice(1)
  return dict[capital] !== undefined ? dict[capital] : text
}

export function tx(text, params) {
  const dict = dictionaries[i18n.global.locale.value]
  let out = lookup(dict, text)
  if (params) {
    out = out.replace(/\{(\w+)\}/g, (match, key) => {
      if (!(key in params)) return match
      const value = params[key]
      // words passed in (like a column label) are translated too when we have them
      return value === null || value === undefined ? '' : lookup(dict, value)
    })
  }
  return out
}

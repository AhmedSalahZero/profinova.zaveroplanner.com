// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — putting saved monthly / yearly values back on a page
//  Location: resources/js/Utils/restoreSeries.js
//
//  Rule: a saved series is never thrown away because the study got longer
//  or shorter. Every saved value that still fits is kept; the months the
//  study gained take the last saved value (a rate stays until it changes)
//  or the default (amounts such as disbursements start at zero); the default
//  is used only when nothing was saved. A saved 0 stays 0.
// ══════════════════════════════════════════════════════════════════

/** A number from a saved value: "1,250.5" → 1250.5; anything that is not a number → the default. */
export function toNumber(value, def = 0) {
  if (value === null || value === undefined || value === '') return def
  const n = parseFloat(String(value).replace(/,/g, ''))
  return Number.isFinite(n) ? n : def
}

/**
 * @param {Array|Object|null|undefined} saved   saved series: a list, or an {index: value} object
 * @param {number} length                       months (or years) of the study now
 * @param {*} def                               value for a month that has nothing saved before it
 * @param {{extend?: 'last'|'default', parse?: (v: *, def: *) => *}} options
 *        extend: what the months after the last saved one take ('last' for rates, 'default' for amounts)
 *        parse:  how a saved value is read (numbers by default; pass v => v for text such as 'cash' / 'shares')
 * @returns {Array} exactly `length` values
 */
export function restoreSeries(saved, length, def = 0, { extend = 'last', parse = toNumber } = {}) {
  const out = Array.from({ length }, () => def)
  if (!saved || typeof saved !== 'object') return out

  const at = Array.isArray(saved)
    ? (i) => (i < saved.length ? { found: true, value: saved[i] } : { found: false })
    : (i) => (Object.prototype.hasOwnProperty.call(saved, String(i)) ? { found: true, value: saved[String(i)] } : { found: false })

  let last
  let hasLast = false
  for (let i = 0; i < length; i++) {
    const cell = at(i)
    if (cell.found) {
      out[i] = parse(cell.value, def)
      last = out[i]
      hasLast = true
    } else if (extend === 'last' && hasLast) {
      out[i] = last
    }
  }
  return out
}

/**
 * A stream's monthly amounts. Old studies saved one total per year (fewer than 12 values): each year's total is
 * spread evenly over its 12 months. Months the study gained start at 0.
 */
export function restoreMonthlyAmounts(saved, totalMonths) {
  if (Array.isArray(saved) && saved.length > 0 && saved.length < 12 && saved.length < totalMonths) {
    const monthly = []
    for (let yi = 0; yi < saved.length; yi++) {
      const mo = Math.round(toNumber(saved[yi], 0) / 12)
      for (let m = 0; m < 12; m++) monthly.push(mo)
    }
    return restoreSeries(monthly, totalMonths, 0, { extend: 'default' })
  }
  return restoreSeries(saved, totalMonths, 0, { extend: 'default' })
}

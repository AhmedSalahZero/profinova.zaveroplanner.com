// The writing direction of a short text (a product name in a select): 'rtl' when its first strong letter is Arabic or
// Hebrew, else 'ltr'. A select that is left to right cuts off the START of a long Arabic name; written right to left it
// shows the start and cuts the end.
const STRONG = /[A-Za-z\u00C0-\u024F\u0590-\u08FF\uFB1D-\uFDFF\uFE70-\uFEFF]/
const RIGHT_TO_LEFT = /[\u0590-\u08FF\uFB1D-\uFDFF\uFE70-\uFEFF]/

export function textDirection(text) {
  const first = String(text ?? '').match(STRONG)?.[0]
  return first && RIGHT_TO_LEFT.test(first) ? 'rtl' : 'ltr'
}

// ════════════════════════════════════════════════════════════════════
//  FinVero NBFS — one rule for "Save & Next" between revenue streams
//  Location: resources/js/Utils/streamOrder.js
//
//  Business order (same as the study menu and the server):
//    Leasing > Direct Factoring > Reverse Factoring > Ijara Mortgage >
//    Portfolio Mortgage > Consumer Finance > Sukuk > Microfinance >
//    Securitization (always last).
//  The order the boxes were ticked in never matters.
//  After the last stream the user goes on to Manpower.
// ════════════════════════════════════════════════════════════════════

export const STREAM_ORDER = [
  'leasing',
  'direct_factoring',
  'reverse_factoring',
  'ijara_mortgage',
  'portfolio_mortgage',
  'consumer_finance',
  'sukuk',
  'micro_finance',
  'securitization', // always last
]

// label = what the button says, slug = the real address of the page
export const STREAM_META = {
  leasing:            { label: 'Leasing',            slug: 'leasing' },
  direct_factoring:   { label: 'Direct Factoring',   slug: 'direct-factoring' },
  reverse_factoring:  { label: 'Reverse Factoring',  slug: 'reverse-factoring' },
  ijara_mortgage:     { label: 'Ijara Mortgage',     slug: 'ijara-mortgage' },
  portfolio_mortgage: { label: 'Portfolio Mortgage', slug: 'portfolio-mortgage' },
  consumer_finance:   { label: 'Consumer Finance',   slug: 'consumer-finance' },
  sukuk:              { label: 'Sukuk',              slug: 'sukuk' },
  micro_finance:      { label: 'Microfinance',       slug: 'microfinance' },
  securitization:     { label: 'Securitization',     slug: 'securitization' },
}

// The company's streams, in business order (unknown names are ignored).
export function sortStreams(streams) {
  return STREAM_ORDER.filter((key) => (streams ?? []).includes(key))
}

// Where "Save & Next" goes from `current`: { key, label, url }.
// Always returns a destination (the last stream leads to Manpower).
export function nextStepAfter(streams, current, companyId, studyId) {
  const base = `/companies/${companyId}/financial-studies/${studyId}`
  const ordered = sortStreams([...(streams ?? []), current])
  const nextKey = ordered[ordered.indexOf(current) + 1]

  if (!nextKey) {
    return { key: 'manpower', label: 'Manpower', url: `${base}/manpower` }
  }
  const meta = STREAM_META[nextKey]
  return { key: nextKey, label: meta.label, url: `${base}/sales/${meta.slug}` }
}

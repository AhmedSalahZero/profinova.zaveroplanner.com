// Sample data for opening every page of the app in a test.
//
// A page is given:  1) the standard objects below when it declares a prop with that name
//                   2) otherwise an empty value of the type it declares (list, object, text...)
//                   3) anything in PAGE_PROPS for that exact page (the data the server always sends)
//
// If you add a NEW page that needs special data to open, add one line to PAGE_PROPS.

export const STANDARD = {
  company: { id: 1, name: 'Test Co', currency: 'EGP', invested_currency: 'EGP', product_types: [], enabled_features: null, users_count: 0 },
  study: { id: 1, name: 'Study', company_id: 1, duration_years: 3, start_date: '2026-01-01', study_type: 'multiyear', products: [], status: 'draft', general_assumptions: {} },
  user: { id: 1, name: 'Test User', email: 't@t.test', role: 'company_admin', is_active: true },
}

export const PAGE_PROPS = {
  'FinancialStudies/Valuation.vue': {
    assumptions: {
      cost_of_equity_pct: 15, perpetual_growth_rate_pct: 3,
      rev_multiplier: 2, rev_weight: 20, ebitda_multiplier: 8, ebitda_weight: 20, pbv_multiplier: 1, pbv_weight: 20, dcf_weight: 40,
    },
  },
  'Projects/Show.vue': {
    project: { id: 1, name: 'Project', description: '', status: 'active', tasks: [], members: [], expenses: [], comments: [], documents: [] },
  },
  'Statistica/Show.vue': {
    series: { id: 1, name: 'Series', category: 'sales_data', frequency: 'monthly' },
    growth: {}, filters: {},
  },
}

// What the server answers when a dashboard asks for its figures after opening.
// (Every KPI the page may read is present and zero; the lists are empty.)
const zeroKpis = new Proxy({}, { get: (_, key) => (typeof key === 'symbol' ? undefined : /label$/.test(key) ? '' : 0) })
export const SERVER_ANSWER = {
  kpis: zeroKpis,
  category_breakdown: [], monthly_trend: [], top_items: [], stats_per_category: [],
  breakdowns: [], top_achievers: [], insights: [], customer_nature: null, notes: [],
}

<template>
  <Head :title="`Financial Analysis — ${company.name}`" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-statements`" class="backlink">← Back to Statements</Link>
        <p class="eyebrow mt2">Financial Statements</p>
        <h2>📊 Financial Analysis</h2>
        <p class="lead mb0">
          {{ company.name }} · <strong>{{ formatDate(statement.period_from) }}</strong> <span class="mute" aria-hidden="true">→</span> <strong>{{ formatDate(statement.period_to) }}</strong>
          <span class="badge st-status" :class="statement.status === 'final' ? 'b-green' : 'b-amber'">{{ statement.status === 'final' ? '✓ Final' : '✏ Draft' }}</span>
        </p>
      </div>
      <div class="actions">
        <Link :href="`/companies/${company.id}/financial-statements/${statement.id}/edit`" class="btn btn-line">Edit</Link>
        <a :href="`/companies/${company.id}/financial-statements/${statement.id}/export`" class="btn">Export Excel</a>
      </div>
    </div>

    <!-- the statements -->
    <nav class="subtabs" aria-label="Statements">
      <button v-for="tab in viewTabs" :key="tab.key" type="button" :class="{ on: activeTab === tab.key }" :aria-pressed="String(activeTab === tab.key)" @click="activeTab = tab.key">
        {{ tab.icon }} {{ tab.label }}
      </button>
    </nav>

    <!-- does the balance sheet balance -->
    <p v-if="bsBalance && activeTab === 'balance_sheet'" class="note" :class="bsBalance.balanced ? 'ok' : 'bad'">
      <span aria-hidden="true">{{ bsBalance.balanced ? '✅' : '⚠️' }}</span>
      <span v-if="bsBalance.balanced">Balance sheet is balanced — Total Assets = Total Liabilities &amp; Equity</span>
      <span v-else>
        Out of balance by <strong>{{ formatNum(bsBalance.difference) }} {{ statement.currency }}</strong>.
        Total Assets must equal Total Liabilities + Equity.
      </span>
    </p>

    <!-- the common-size column -->
    <div v-if="activeTab === 'income' || activeTab === 'balance_sheet'" class="row st-cs">
      <p class="mute small mb0">
        <span v-if="activeTab === 'income'">% column = each line as % of Sales Revenue</span>
        <span v-else>% column = each section as % of Total Assets</span>
      </p>
      <label class="row gap2 st-cs-toggle">
        <span class="small">Show Common-Size %</span>
        <input v-model="showCommonSize" type="checkbox" role="switch" class="st-switch" />
      </label>
    </div>

    <!-- one statement: income, balance sheet or cash flow -->
    <template v-for="kind in statementKinds" :key="kind.key">
      <template v-if="activeTab === kind.key">
        <div v-if="!sections[kind.key] || !sections[kind.key].length" class="empty">{{ kind.empty }}</div>
        <div v-else class="tw nomax st-table">
          <table>
            <thead>
              <tr>
                <th>Description</th>
                <th class="num">Amount ({{ statement.currency }})</th>
                <th v-if="kind.commonSize && showCommonSize" class="num">%</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="sec in sections[kind.key]" :key="sec.section_key">
                <tr :class="sec.is_computed ? 'sub' : 'st-sec'">
                  <td class="name-cell"><span v-if="sec.is_computed" class="badge st-auto-badge">AUTO</span>{{ sec.display_name }}</td>
                  <td class="num" :class="sectionTotalClass(sec)">{{ formatNum(sec.total) }}</td>
                  <td v-if="kind.commonSize && showCommonSize" class="num">{{ sec.common_size !== null ? sec.common_size + '%' : '—' }}</td>
                </tr>
                <tr v-for="li in sec.line_items" :key="li.label" class="st-li">
                  <td class="name-cell">→ {{ li.label }}</td>
                  <td class="num">{{ formatNum(li.amount) }}</td>
                  <td v-if="kind.commonSize && showCommonSize"></td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </template>
    </template>

    <!-- the ratios -->
    <template v-if="activeTab === 'ratios'">
      <div v-if="!ratios || !Object.keys(ratios).length" class="empty">
        Ratios appear once Income Statement and Balance Sheet data are saved.
      </div>
      <div v-else class="dgrid st-ratios">
        <section v-for="(groupRatios, groupName) in ratios" :key="groupName" class="card">
          <h3><span aria-hidden="true">{{ groupIcon(groupName) }}</span> <span class="st-group">{{ groupName }}</span> Ratios</h3>
          <div v-for="ratio in groupRatios" :key="ratio.key" class="st-ratio">
            <div>
              <p class="mb0">{{ ratio.label }}</p>
              <p class="mute small mb0">{{ ratioHint(ratio.key) }}</p>
            </div>
            <span v-if="ratio.value !== null" class="st-ratio-value num" :class="ratioColor(ratio.key, ratio.value)">{{ formatRatio(ratio.key, ratio.value) }}</span>
            <span v-else class="st-ratio-value mute small"><i>Need data</i></span>
          </div>
        </section>
      </div>

      <p class="note info">
        💡 <strong>NBFS Ratios</strong> are computed from your Income Statement and Balance Sheet totals.
        Portfolio metrics use <em>Gross Portfolio</em> (Performing + Non-Performing before ECL).
        NIM = Gross Profit ÷ Gross Portfolio · Capital Adequacy = Equity ÷ Gross Portfolio.
      </p>

      <section v-if="statement.notes" class="card st-notes">
        <p class="eyebrow">Analyst Notes</p>
        <p class="mb0">{{ statement.notes }}</p>
      </section>
    </template>

  </ZaveroLayout>
</template>

<script setup>
import { ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

const props = defineProps({
  company:   Object,
  statement: Object,
  sections:  Object,
  ratios:    Object,
  bsBalance: Object,
})

const activeTab      = ref('income')
const showCommonSize = ref(true)

const viewTabs = [
  { key: 'income',        label: 'Income Statement', icon: '📊' },
  { key: 'balance_sheet', label: 'Balance Sheet',    icon: '⚖️' },
  { key: 'cashflow',      label: 'Cash Flow',        icon: '💧' },
  { key: 'ratios',        label: 'Ratios & Analysis',icon: '📐' },
]

// the three statements share one table; the cash flow has no common-size column
const statementKinds = [
  { key: 'income',        empty: 'No income statement data entered yet.', commonSize: true },
  { key: 'balance_sheet', empty: 'No balance sheet data entered yet.',    commonSize: true },
  { key: 'cashflow',      empty: 'No cash flow data entered yet.',        commonSize: false },
]

// the colour of a section total, as a ZAVERO class: red below zero, blue for a computed one, green otherwise
function sectionTotalClass(sec) {
  return sec.total < 0 ? 'neg' : sec.is_computed ? 'st-auto' : 'pos'
}

function groupIcon(group) {
  const map = {
    profitability: '💰',
    portfolio:     '📈',
    efficiency:    '⚙️',
    liquidity:     '💧',
    leverage:      '⚖️',
  }
  return map[group] ?? '📐'
}

function ratioHint(key) {
  const hints = {
    // Profitability
    gross_margin_pct:     'Gross Profit ÷ Revenue',
    ebitda_margin_pct:    'EBITDA ÷ Revenue',
    net_margin_pct:       'Net Profit ÷ Revenue',
    roa:                  'Net Profit ÷ Total Assets',
    roe:                  'Net Profit ÷ Total Equity',
    // Portfolio Quality (NBFS)
    portfolio_yield:      'Revenue ÷ Gross Portfolio',
    nim:                  'Gross Profit ÷ Gross Portfolio',
    funding_cost_ratio:   'Finance Expenses ÷ Revenue',
    ecl_coverage:         'ECL Reserve ÷ Gross Portfolio',
    portfolio_to_equity:  'Gross Portfolio ÷ Total Equity',
    funding_ratio:        'Funding Loans ÷ Gross Portfolio',
    // Efficiency
    cost_income_ratio:    '(OpEx + Dep) ÷ Revenue',
    opex_ratio:           'Operating Expenses ÷ Revenue',
    dep_revenue_ratio:    'Depreciation ÷ Revenue',
    // Liquidity
    cash_to_st_liab:      'Cash & Banks ÷ Other Creditors',
    liquid_assets_ratio:  'Cash & Banks ÷ Total Assets',
    // Leverage
    debt_to_equity:       'Total Liabilities ÷ Total Equity',
    equity_ratio:         'Total Equity ÷ Total Assets',
    interest_coverage:    'EBIT ÷ Finance Expenses',
    capital_adequacy:     'Total Equity ÷ Gross Portfolio',
  }
  return hints[key] ?? ''
}

function formatRatio(key, value) {
  const pctKeys = [
    'gross_margin_pct','ebitda_margin_pct','net_margin_pct','roa','roe',
    'portfolio_yield','nim','funding_cost_ratio','ecl_coverage','funding_ratio',
    'cost_income_ratio','opex_ratio','dep_revenue_ratio','liquid_assets_ratio',
    'equity_ratio','capital_adequacy',
  ]
  const xKeys = [
    'portfolio_to_equity','debt_to_equity','interest_coverage','cash_to_st_liab',
  ]
  if (pctKeys.includes(key)) return value.toFixed(2) + '%'
  if (xKeys.includes(key))   return value.toFixed(2) + 'x'
  return value.toFixed(2)
}

// the colour of a ratio as a ZAVERO class: good (pos), watch (t-amber), poor (neg), unknown (st-info)
function ratioColor(key, value) {
  // Profitability
  if (['gross_margin_pct','ebitda_margin_pct','net_margin_pct'].includes(key))
    return value >= 20 ? 'pos' : value >= 8 ? 't-amber' : 'neg'
  if (key === 'roa')
    return value >= 3  ? 'pos' : value >= 1 ? 't-amber' : 'neg'
  if (key === 'roe')
    return value >= 12 ? 'pos' : value >= 6 ? 't-amber' : 'neg'
  // Portfolio Quality
  if (key === 'portfolio_yield')
    return value >= 12 ? 'pos' : value >= 8 ? 't-amber' : 'neg'
  if (key === 'nim')
    return value >= 4  ? 'pos' : value >= 2 ? 't-amber' : 'neg'
  if (key === 'funding_cost_ratio')
    return value <= 30 ? 'pos' : value <= 50 ? 't-amber' : 'neg'
  if (key === 'ecl_coverage')
    return value >= 1 && value <= 5 ? 'pos' : value <= 10 ? 't-amber' : 'neg'
  if (key === 'funding_ratio')
    return value <= 70 ? 'pos' : value <= 85 ? 't-amber' : 'neg'
  if (key === 'portfolio_to_equity')
    return value <= 5  ? 'pos' : value <= 8  ? 't-amber' : 'neg'
  // Efficiency
  if (key === 'cost_income_ratio')
    return value <= 40 ? 'pos' : value <= 60 ? 't-amber' : 'neg'
  if (key === 'opex_ratio')
    return value <= 25 ? 'pos' : value <= 40 ? 't-amber' : 'neg'
  if (key === 'dep_revenue_ratio')
    return value <= 5  ? 'pos' : value <= 10 ? 't-amber' : 'neg'
  // Liquidity
  if (key === 'cash_to_st_liab')
    return value >= 1.5 ? 'pos' : value >= 1 ? 't-amber' : 'neg'
  if (key === 'liquid_assets_ratio')
    return value >= 10 ? 'pos' : value >= 5 ? 't-amber' : 'neg'
  // Leverage
  if (key === 'debt_to_equity')
    return value <= 3  ? 'pos' : value <= 6  ? 't-amber' : 'neg'
  if (key === 'equity_ratio')
    return value >= 15 ? 'pos' : value >= 8  ? 't-amber' : 'neg'
  if (key === 'interest_coverage')
    return value >= 3  ? 'pos' : value >= 1.5 ? 't-amber' : 'neg'
  if (key === 'capital_adequacy')
    return value >= 15 ? 'pos' : value >= 10 ? 't-amber' : 'neg'
  return 'st-info'
}

function formatDate(d) {
  if (!d) return '—'
  // timeZone UTC: a date like 2026-01-31 is a calendar day, so it must not move by a day for people west of UTC
  return new Date(d).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' })
}

function formatNum(val) {
  if (val === null || val === undefined) return '—'
  return parseFloat(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })
}
</script>

<style scoped>
.st-status {
  margin-inline-start: 6px;
}

/* the common-size switch */
.st-cs {
  justify-content: space-between;
  margin-bottom: var(--s3);
}

.st-cs-toggle {
  cursor: pointer;
}

.st-switch {
  position: relative;
  width: 38px;
  height: 22px;
  margin: 0;
  border-radius: 999px;
  background: var(--surface-3);
  box-shadow: inset 0 0 0 1.5px var(--line-2);
  cursor: pointer;
  appearance: none;
}

.st-switch::after {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--card);
  box-shadow: 0 1px 3px color-mix(in srgb, var(--ink) 25%, transparent);
  content: "";
  transition: transform .15s;
}

.st-switch:checked {
  background: var(--sec-btn);
  box-shadow: none;
}

.st-switch:checked::after {
  transform: translateX(16px);
}

.st-switch:focus-visible {
  outline: 2px solid var(--sec);
  outline-offset: 2px;
}

/* a statement: sections, the computed sub-totals and the line items under them */
.st-sec td {
  font-weight: 600;
}

.st-auto-badge {
  height: 18px;
  margin-inline-end: 8px;
  padding: 0 6px;
  font-size: 10.5px;
}

.st-li td {
  color: var(--mute);
  font-size: 12.5px;
}

.st-li td:first-child {
  padding-inline-start: 34px;
}

.st-auto,
.st-info {
  color: var(--blue-ink);
}

/* a computed row is a ZAVERO sub-total row, whose own colour would hide the sign and the blue of its total */
.st-table tr.sub td.neg {
  color: var(--neg);
}

.st-table tr.sub td.st-auto {
  color: var(--blue-ink);
}

/* the ratios */
.st-group {
  text-transform: capitalize;
}

.st-ratio {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--s3);
  padding: 10px 0;
  border-top: 1px solid var(--line);
}

.st-ratio-value {
  flex: none;
  font-size: 15px;
  font-weight: 700;
}

.st-notes {
  margin-top: var(--s4);
}
</style>

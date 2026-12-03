<template>
  <Head :title="tx('Valuation — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">

    <div class="pagehead">
      <div>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/results`" class="backlink">{{ tx('← Back to Financial Results') }}</a>
        <h2 class="mt2">{{ tx('💎 Company Valuation') }}</h2>
        <p class="lead mb0">
          {{ tx('{name} · {name2} · {duration_years}-Year Study · {study_currency}', { name: company.name, name2: study.name, duration_years: study.duration_years, study_currency: study.study_currency }) }}
        </p>
      </div>
    </div>

    <div class="va-page">

        <!-- ── BLENDED VALUATION HERO ── -->
        <div class="va-hero">

          <!-- Method value cards (the colour of a method comes from its key) -->
          <div v-for="m in methods" :key="m.key" class="card va-method" :class="`mv-${m.key}`">
            <p class="va-method-label">{{ tx(m.label) }}</p>
            <p class="va-method-value num">{{ fmtVal(m.value) }}</p>
            <div class="va-weight">
              <span class="small mute">{{ tx('Weight') }}</span>
              <b class="va-tone num">{{ m.weight.toFixed(1) }}%</b>
            </div>
            <!-- Weight bar -->
            <div class="va-bar"><div class="va-bar-fill" :style="{ width: `${m.weight}%` }"></div></div>
          </div>

          <!-- Blended value hero card -->
          <div class="card va-blended">
            <div>
              <p class="va-method-label">{{ tx('Blended Valuation') }}</p>
              <p class="va-blended-value num">{{ fmtVal(blendedValue) }}</p>
              <p class="small mute mb0">{{ study.study_currency }}</p>
            </div>
            <!-- Weighted breakdown bar -->
            <div>
              <p class="small mute mb2">{{ tx('Weight distribution') }}</p>
              <div class="va-split">
                <div v-for="m in methods" :key="m.key" class="va-split-part" :class="`mv-${m.key}`"
                  :style="{ flex: m.weight, minWidth: m.weight > 0 ? '2px' : '0' }"></div>
              </div>
              <div class="va-split-keys">
                <span v-for="m in methods" :key="m.key" class="small mute" :class="`mv-${m.key}`">
                  <i class="va-dot" aria-hidden="true"></i>{{ m.key.toUpperCase() }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- ── ASSUMPTIONS STRIP ── -->
        <section class="card va-assumptions">
          <p class="eyebrow mb0">{{ tx('Assumptions') }}</p>
          <div v-for="a in assumptionPills" :key="a.label" class="va-pill">
            <span class="small mute">{{ tx(a.label) }}</span>
            <b class="num">{{ a.value }}</b>
          </div>
        </section>

        <!-- ── TWO COLUMN LAYOUT: DCF Schedule + Method Breakdown ── -->
        <div class="va-cols">

          <!-- DCF Schedule Table -->
          <section class="card">
            <h3 class="mb0">{{ tx('DCF Schedule') }}</h3>
            <p class="mute small">
              {{ tx('Free Cash Flow = Net Profit + Depreciation & Amortisation − CAPEX · Discount rate {n}%', { n: assumptions.cost_of_equity_pct.toFixed(1) }) }}
            </p>
            <div class="tw nomax">
              <table class="va-table">
                <thead>
                  <tr>
                    <th>{{ tx('Year') }}</th>
                    <th class="num">{{ tx('FCF') }}</th>
                    <th class="num">{{ tx('Disc. Factor') }}</th>
                    <th class="num">{{ tx('PV of FCF') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in dcfData.rows" :key="row.year">
                    <td class="mute">{{ tx('FY {year}', { year: row.year }) }}</td>
                    <td class="num" :class="row.fcf >= 0 ? 'c-pos' : 'c-neg'">{{ fmtCell(row.fcf) }}</td>
                    <td class="num mute">{{ row.df.toFixed(4) }}</td>
                    <td class="num" :class="row.pv >= 0 ? 'c-info' : 'c-neg'">{{ fmtCell(row.pv) }}</td>
                  </tr>
                  <!-- Terminal value row -->
                  <tr class="yt">
                    <td class="c-k4">{{ tx('Terminal Value') }}</td>
                    <td class="num mute">{{ fmtCell(dcfData.terminal_value) }}</td>
                    <td class="num mute">{{ tx('Gordon Growth') }}</td>
                    <td class="num c-k4">{{ fmtCell(dcfData.terminal_pv) }}</td>
                  </tr>
                  <!-- Totals -->
                  <tr class="tot">
                    <td>{{ tx('Total DCF Value') }}</td>
                    <td colspan="2"></td>
                    <td class="num c-info">{{ fmtCell(dcfData.total_dcf) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- DCF bridge: pre-terminal vs terminal split -->
            <div class="va-bridge">
              <div>
                <p class="small mute mb0">{{ tx('PV of FCFs') }}</p>
                <b class="num c-info">{{ fmtCell(dcfData.pre_terminal_pv) }}</b>
              </div>
              <div>
                <p class="small mute mb0">{{ tx('PV of Terminal') }}</p>
                <b class="num c-k4">{{ fmtCell(dcfData.terminal_pv) }}</b>
              </div>
              <div>
                <p class="small mute mb0">{{ tx('Terminal % of Total') }}</p>
                <b class="num mute">{{ dcfData.total_dcf > 0 ? Math.round(dcfData.terminal_pv / dcfData.total_dcf * 100) : 0 }}%</b>
              </div>
            </div>
          </section>

          <!-- Method breakdown + year P&L summary -->
          <div class="va-stack">

            <!-- Method breakdown table -->
            <section class="card">
              <h3 class="mb0">{{ tx('Method Breakdown') }}</h3>
              <p class="mute small">{{ tx('Last year as base for multiples') }}</p>
              <div class="tw nomax">
                <table class="va-table">
                  <thead>
                    <tr>
                      <th>{{ tx('Method') }}</th>
                      <th class="num">{{ tx('Base') }}</th>
                      <th class="num">{{ tx('Multiple') }}</th>
                      <th class="num">{{ tx('Value') }}</th>
                      <th class="num">{{ tx('Wt.') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in methodBreakdownRows" :key="row.key" :class="row.tone">
                      <td><i class="va-dot" aria-hidden="true"></i><span class="mute">{{ tx(row.label) }}</span></td>
                      <td class="num mute">{{ fmtCell(row.base) }}</td>
                      <td class="num mute">{{ row.multiple }}</td>
                      <td class="num va-tone">{{ fmtCell(row.value) }}</td>
                      <td class="num mute">{{ row.weight.toFixed(1) }}%</td>
                    </tr>
                    <tr class="tot">
                      <td colspan="3" class="wide-cell c-k4">{{ tx('Blended Valuation') }}</td>
                      <td class="num c-k4">{{ fmtCell(blendedValue) }}</td>
                      <td class="num mute">100%</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <!-- Year-by-year P&L for context -->
            <section class="card">
              <h3 class="mb0">{{ tx('Annual P&L Context') }}</h3>
              <p class="mute small">{{ tx('Key metrics used in valuation') }}</p>
              <div class="tw nomax">
                <table class="va-table">
                  <thead>
                    <tr>
                      <th>{{ tx('Metric') }}</th>
                      <th v-for="yr in years" :key="yr" class="num">{{ tx('FY {yr}', { yr: yr }) }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in plContextRows" :key="row.key" :class="{ tot: row.isTotal }">
                      <td :class="{ mute: !row.isTotal }">{{ tx(row.label) }}</td>
                      <td v-for="yr in years" :key="yr" class="num" :class="plContextColor(row, yr)">
                        {{ fmtCell(yearBuckets[yr]?.[row.key] ?? 0) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>
          </div>
        </div>

        <!-- ── SENSITIVITY TABLE ── -->
        <section class="card">
          <h3 class="mb0">{{ tx('DCF Sensitivity Analysis') }}</h3>
          <p class="mute small">{{ tx('Discount rate (rows) vs. Perpetual growth rate (columns) — highlighted cell = base case') }}</p>
          <div class="tw nomax">
            <table class="va-sens">
              <thead>
                <tr>
                  <th class="tc">{{ tx('Disc. Rate ↓ / Growth →') }}</th>
                  <th v-for="(gl, ci) in sensitivity.growth_labels" :key="ci" class="num" :class="{ 'c-warn': ci === sensitivity.base_col }">
                    {{ tx('g = {gl}', { gl: gl }) }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in sensitivity.rows" :key="ri">
                  <td class="tc" :class="ri === sensitivity.base_row ? 'c-warn' : 'mute'">{{ tx('r = {rate}%', { rate: row.rate }) }}</td>
                  <td v-for="(val, ci) in row.cols" :key="ci" class="num"
                    :class="[sensitivityColor(val), { 'is-base': ri === sensitivity.base_row && ci === sensitivity.base_col }]">
                    {{ fmtCell(val) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="small mute mt3 mb0">
            <i class="va-base-key" aria-hidden="true"></i>
            {{ tx('Base case: discount rate {n}% · growth {n2}%', { n: assumptions.cost_of_equity_pct.toFixed(1), n2: assumptions.perpetual_growth_rate_pct.toFixed(1) }) }}
          </p>
        </section>

        <!-- ── FOOTNOTES ── -->
        <section class="card">
          <p class="eyebrow">{{ tx('Methodology Notes') }}</p>
          <ul class="va-notes small mute">
            <li class="mv-dcf">
              <i class="va-dot" aria-hidden="true"></i>
              <strong>{{ tx('DCF:') }}</strong>
              {{ tx('Free Cash Flow = Net Profit + Depreciation & Amortisation − CAPEX. Terminal value uses Gordon Growth Model: FCF × (1 + g) / (r − g). All future cash flows discounted at the cost of equity ({n}%).', { n: assumptions.cost_of_equity_pct.toFixed(1) }) }}
            </li>
            <li class="mv-rev">
              <i class="va-dot" aria-hidden="true"></i>
              <strong>{{ tx('Revenue Multiple:') }}</strong>
              {{ tx('Last study year total revenue × {rev_multiplier}x. Suitable for early-stage or high-growth companies.', { rev_multiplier: assumptions.rev_multiplier }) }}
            </li>
            <li class="mv-ebitda">
              <i class="va-dot" aria-hidden="true"></i>
              <strong>{{ tx('EBITDA Multiple:') }}</strong>
              {{ tx('Last study year EBITDA after the ECL provision × {ebitda_multiplier}x. Industry standard for mature NBFIs.', { ebitda_multiplier: assumptions.ebitda_multiplier }) }}
            </li>
            <li class="mv-pbv">
              <i class="va-dot" aria-hidden="true"></i>
              <strong>{{ tx('P/BV Multiple:') }}</strong>
              {{ tx('Last study year book equity × {pbv_multiplier}x. Derived from end-of-year balance sheet (Total Assets − Total Liabilities).', { pbv_multiplier: assumptions.pbv_multiplier }) }}
            </li>
            <li class="mv-dcf">
              <i class="va-dot" aria-hidden="true"></i>
              <strong>{{ tx('Blended Value:') }}</strong>
              {{ tx('Weighted average of the four methods. DCF weight ({n}%) is auto-computed as 100% minus the three multiplier weights set in Study Setup.', { n: assumptions.dcf_weight.toFixed(1) }) }}
            </li>
          </ul>
        </section>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:      { type: Object, required: true },
  study:        { type: Object, required: true },
  assumptions:  { type: Object, required: true },
  yearBuckets:  { type: Object, default: () => ({}) },
  years:        { type: Array,  default: () => [] },
  dcfData:      { type: Object, default: () => ({}) },
  methods:      { type: Array,  default: () => [] },
  blendedValue: { type: Number, default: 0 },
  sensitivity:  { type: Object, default: () => ({ rows: [], growth_labels: [], base_row: 2, base_col: 2 }) },
})

// ── Formatting ───────────────────────────────────────────────────────────────
function fmtCell(v) {
  if (v === null || v === undefined) return '—'
  const n = Math.round(v)
  if (n === 0) return '—'
  return n.toLocaleString('en-US')
}
function fmtVal(v) {
  if (!v) return '—'
  const n = Math.abs(Math.round(v))
  if (n >= 1_000_000_000) return (v / 1_000_000_000).toFixed(2) + ' B'
  if (n >= 1_000_000)     return (v / 1_000_000).toFixed(1) + ' M'
  if (n >= 1_000)         return (v / 1_000).toFixed(0) + ' K'
  return Math.round(v).toLocaleString('en-US')
}

// ── Assumption pills ─────────────────────────────────────────────────────────
const assumptionPills = computed(() => [
  { label: tx('Cost of Equity'),      value: props.assumptions.cost_of_equity_pct.toFixed(1) + '%' },
  { label: tx('Perpetual Growth'),    value: props.assumptions.perpetual_growth_rate_pct.toFixed(1) + '%' },
  { label: tx('Revenue Multiple'),    value: props.assumptions.rev_multiplier + 'x  (' + props.assumptions.rev_weight.toFixed(0) + '%)' },
  { label: tx('EBITDA Multiple'),     value: props.assumptions.ebitda_multiplier + 'x  (' + props.assumptions.ebitda_weight.toFixed(0) + '%)' },
  { label: tx('P/BV Multiple'),       value: props.assumptions.pbv_multiplier + 'x  (' + props.assumptions.pbv_weight.toFixed(0) + '%)' },
  { label: tx('DCF Weight'),          value: props.assumptions.dcf_weight.toFixed(1) + '%  (auto)' },
])

// ── Method breakdown rows for the table ─────────────────────────────────────
const methodBreakdownRows = computed(() => {
  const lastYear = props.years.at(-1)
  const lb = props.yearBuckets[lastYear] ?? {}
  const m = props.methods

  const dcf    = m.find(x => x.key === 'dcf')
  const rev    = m.find(x => x.key === 'rev')
  const ebitda = m.find(x => x.key === 'ebitda')
  const pbv    = m.find(x => x.key === 'pbv')

  return [
    { key: 'dcf',    label: tx('DCF'),             tone: 'mv-dcf', base: props.dcfData.total_dcf,  multiple: '—',                                              value: dcf?.value    ?? 0, weight: dcf?.weight    ?? 0 },
    { key: 'rev',    label: tx('Revenue'),          tone: 'mv-rev', base: lb.total_revenue ?? 0,    multiple: props.assumptions.rev_multiplier + 'x',           value: rev?.value    ?? 0, weight: rev?.weight    ?? 0 },
    // the multiple is on the EBITDA after the ECL (ValuationController::buildYearBuckets): the income statement shows
    // the ECL below EBITDA, the valuation stays as it was before that change
    { key: 'ebitda', label: tx('EBITDA after ECL'), tone: 'mv-ebitda', base: lb.ebitda_after_ecl ?? 0, multiple: props.assumptions.ebitda_multiplier + 'x',      value: ebitda?.value ?? 0, weight: ebitda?.weight ?? 0 },
    { key: 'pbv',    label: tx('P/BV (Equity)'),    tone: 'mv-pbv', base: lb.last_equity   ?? 0,    multiple: props.assumptions.pbv_multiplier + 'x',           value: pbv?.value    ?? 0, weight: pbv?.weight    ?? 0 },
  ]
})

// ── P&L context rows ─────────────────────────────────────────────────────────
const plContextRows = [
  { key: 'total_revenue',      label: tx('Total Revenue'),       isTotal: false },
  { key: 'ebitda',             label: tx('EBITDA'),              isTotal: false, signColor: true },
  { key: 'net_profit',         label: tx('Net Profit'),          isTotal: true,  signColor: true },
  { key: 'last_equity',        label: tx('Book Equity (EoY)'),   isTotal: false },
  { key: 'last_portfolio',     label: tx('Loan Portfolio (EoY)'),isTotal: false },
]

// the colour functions return a tone class of this page (see the style)
function plContextColor(row, yr) {
  const v = props.yearBuckets[yr]?.[row.key] ?? 0
  if (row.signColor) return v >= 0 ? 'c-pos' : 'c-neg'
  if (row.key === 'total_revenue') return 'c-info'
  return 'c-dim'
}

// ── Sensitivity heatmap coloring ─────────────────────────────────────────────
function sensitivityColor(val) {
  const base = props.dcfData.total_dcf
  if (!base || base === 0) return 'sens-mid'
  const ratio = val / base
  if (ratio >= 1.15) return 'sens-hi'
  if (ratio >= 1.05) return 'sens-up'
  if (ratio >= 0.95) return 'sens-mid'
  if (ratio >= 0.85) return 'sens-down'
  return 'sens-lo'
}
</script>

<style scoped>
.va-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.va-page .card {
  margin-bottom: 0;
}

.backlink {
  color: var(--sec-ink);
  font-size: 12.5px;
  font-weight: 600;
  text-decoration: none;
}

.backlink:hover {
  text-decoration: underline;
}

/* a method's colour, by its key (the server's colour field is not used: the page follows the theme) */
.mv-dcf { --mv: var(--k1); }
.mv-rev { --mv: var(--k3); }
.mv-ebitda { --mv: var(--k2); }
.mv-pbv { --mv: var(--k4); }

.va-tone,
.va-method-label {
  color: color-mix(in srgb, var(--mv, var(--k4)) 72%, var(--ink));
}

.va-dot {
  display: inline-block;
  width: 8px;
  height: 8px;
  margin-inline-end: 6px;
  border-radius: 50%;
  background: var(--mv, var(--k4));
  vertical-align: 0;
}

.va-hero {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: var(--s3);
}

.va-method {
  border-top: 3px solid var(--mv);
}

.va-method-label {
  margin-bottom: 8px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .07em;
  text-transform: uppercase;
}

.va-method-value {
  margin-bottom: 8px;
  font-size: 22px;
  font-weight: 700;
}

.va-weight {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.va-bar {
  height: 4px;
  margin-top: 8px;
  overflow: hidden;
  border-radius: 2px;
  background: var(--surface-3);
}

.va-bar-fill {
  height: 100%;
  border-radius: 2px;
  background: var(--mv);
}

.va-blended {
  --mv: var(--k4);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: var(--s3);
  border: 1.5px solid color-mix(in srgb, var(--k4) 55%, var(--line));
}

.va-blended-value {
  margin: 0;
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
  font-size: 30px;
  font-weight: 700;
  line-height: 1.1;
}

.va-split {
  display: flex;
  gap: 1px;
  height: 8px;
  overflow: hidden;
  border-radius: 4px;
}

.va-split-part {
  background: var(--mv);
}

.va-split-keys {
  display: flex;
  justify-content: space-between;
  margin-top: 6px;
}

.va-assumptions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s3) var(--s5);
}

.va-pill {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.va-cols {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
  gap: var(--s4);
  align-items: start;
}

@media (max-width: 600px) {
  .va-cols {
    grid-template-columns: minmax(0, 1fr);
  }
}

.va-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.va-table {
  min-width: 100%;
}

.va-table td.wide-cell {
  max-width: none;
}

.va-bridge {
  display: flex;
  flex-wrap: wrap;
  gap: var(--s4);
  margin-top: var(--s3);
  padding-top: var(--s3);
  border-top: 1px solid var(--line);
}

/* the sensitivity grid: each value by its band against the base DCF; the base case boxed */
.va-sens td.num {
  min-width: 110px;
}

.va-sens td.is-base {
  outline: 1.5px solid color-mix(in srgb, var(--k4) 70%, var(--line));
  outline-offset: -3px;
  --row-bg: color-mix(in srgb, var(--k4) 10%, var(--card));
  font-weight: 700;
}

.sens-hi { color: var(--green-ink); font-weight: 600; }
.sens-up { color: color-mix(in srgb, var(--green-ink) 70%, var(--mute)); }
.sens-mid { color: var(--mute); }
.sens-down { color: color-mix(in srgb, var(--red-ink) 70%, var(--mute)); }
.sens-lo { color: var(--red-ink); font-weight: 600; }

.va-base-key {
  display: inline-block;
  width: 12px;
  height: 12px;
  margin-inline-end: 6px;
  border: 1.5px solid color-mix(in srgb, var(--k4) 70%, var(--line));
  border-radius: 2px;
  background: color-mix(in srgb, var(--k4) 10%, var(--card));
  vertical-align: -2px;
}

.va-notes {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.c-pos { color: var(--green-ink); }
.c-neg { color: var(--red-ink); }
.c-info { color: var(--blue-ink); }
.c-dim { color: var(--mute); }
.c-warn { color: var(--amber-ink); }
.c-k4 { color: color-mix(in srgb, var(--k4) 72%, var(--ink)); }
</style>

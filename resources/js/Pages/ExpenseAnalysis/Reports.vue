<template>
  <Head :title="tx('Expense Reports')" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <h2>{{ tx('Expense Reports') }}</h2>
        <p class="lead mb0">{{ company.name }}</p>
      </div>
      <div class="actions">
        <nav class="seg" :aria-label="tx('Expense Analysis')">
          <a :href="`/companies/${company.id}/expenses/dashboard`" class="btn btn-line sm">{{ tx('Dashboard') }}</a>
          <a :href="`/companies/${company.id}/expenses`" class="btn btn-line sm">{{ tx('Upload') }}</a>
          <span class="btn sm" aria-current="page">{{ tx('Reports') }}</span>
        </nav>
        <a :href="`/companies/${company.id}/expenses/breakeven`" class="btn btn-amber sm">{{ tx('📊 Breakeven') }}</a>
      </div>
    </div>

    <div class="ex-layout">

      <!-- the choices -->
      <aside class="ex-side">
        <section class="card">
          <p class="eyebrow">{{ tx('Report Type') }}</p>
          <div class="ex-types" role="group" :aria-label="tx('Report Type')">
            <button v-for="rt in reportTypes" :key="rt.value" type="button" class="rp-type" :class="{ on: form.report_type === rt.value }"
              :aria-pressed="String(form.report_type === rt.value)" @click="form.report_type = rt.value">{{ tx(rt.label) }}</button>
          </div>
        </section>

        <section class="card">
          <p class="eyebrow">{{ form.report_type === 'period_comparison' ? tx('Period 1') : tx('Date Range') }}</p>
          <label class="fld">
            <span class="fld-label">{{ tx('From') }}</span>
            <input v-model="form.date_from" type="date" :min="minDate" :max="maxDate" class="inp" />
          </label>
          <label class="fld mt2">
            <span class="fld-label">{{ tx('To') }}</span>
            <input v-model="form.date_to" type="date" :min="minDate" :max="maxDate" class="inp" />
          </label>
        </section>

        <section v-if="form.report_type === 'period_comparison'" class="card">
          <p class="eyebrow">{{ tx('Period 2') }}</p>
          <label class="fld">
            <span class="fld-label">{{ tx('Compare From') }}</span>
            <input v-model="form.compare_from" type="date" :min="minDate" :max="maxDate" class="inp" />
          </label>
          <label class="fld mt2">
            <span class="fld-label">{{ tx('Compare To') }}</span>
            <input v-model="form.compare_to" type="date" :min="minDate" :max="maxDate" class="inp" />
          </label>
        </section>

        <section v-if="form.report_type === 'period_comparison'" class="card">
          <label class="fld">
            <span class="eyebrow">{{ tx('Compare By') }}</span>
            <select v-model="form.compare_by" class="sel">
              <option value="category">{{ tx('Expense Category') }}</option>
              <option value="sub_category">{{ tx('Sub Category') }}</option>
              <option value="item">{{ tx('Expense Item') }}</option>
            </select>
          </label>
        </section>

        <section v-if="form.report_type === 'trend'" class="card">
          <label class="fld">
            <span class="eyebrow">{{ tx('Period Group') }}</span>
            <select v-model="form.period" class="sel">
              <option value="monthly">{{ tx('Monthly') }}</option>
              <option value="quarterly">{{ tx('Quarterly (Q1-Q4)') }}</option>
              <option value="semi_annually">{{ tx('Semi-Annually (H1-H2)') }}</option>
              <option value="annually">{{ tx('Annually') }}</option>
            </select>
          </label>
        </section>

        <section v-if="showCategoryFilter" class="card">
          <label class="fld">
            <span class="eyebrow">{{ tx('Filter by Category') }}</span>
            <select v-model="form.category" class="sel">
              <option value="">{{ tx('All Categories') }}</option>
              <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
            </select>
          </label>
        </section>

        <button type="button" class="btn ex-run" :disabled="loading" @click="runReport">
          {{ loading ? tx('Running...') : tx('Run Report') }}
        </button>
      </aside>

      <!-- the result -->
      <div class="ex-main">

        <div v-if="!result" class="empty ex-empty">
          <p class="mute mb0">{{ tx('Select a report type and click Run Report') }}</p>
        </div>

        <template v-else>
          <div class="row ex-head">
            <div>
              <h3 class="mb0">{{ currentReportLabel }}</h3>
              <p class="mute small mb0">
                {{ tx('{date_from} → {date_to} · Total Expense:', { date_from: form.date_from, date_to: form.date_to }) }} <strong class="ex-ink">{{ fmt(totalExpense) }}</strong>
                <template v-if="totalRevenue > 0"> {{ tx('· Revenue:') }} <strong class="ex-ink">{{ fmt(totalRevenue) }}</strong></template>
              </p>
            </div>
            <button type="button" class="btn btn-line" @click="exportReport">
              <ZvIcon name="download" :size="16" />
              {{ tx('Export Excel') }}
            </button>
          </div>

          <!-- category breakdown -->
          <template v-if="form.report_type === 'category_breakdown'">
            <div class="tw nomax">
              <table>
                <thead>
                  <tr>
                    <th>{{ tx('Category') }}</th>
                    <th class="num">{{ tx('Total Amount') }}</th>
                    <th class="num">{{ tx('% of Expense') }}</th>
                    <th class="num">{{ tx('% of Revenue') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, i) in result" :key="i">
                    <td class="name-cell">{{ row.category }}</td>
                    <td class="num">{{ fmt(row.total) }}</td>
                    <td class="num">
                      <span class="ex-share">
                        <span class="ex-bar"><i :style="{ width: `${Math.min(row.pct_of_expense, 100)}%` }"></i></span>
                        {{ row.pct_of_expense }}%
                      </span>
                    </td>
                    <td class="num">{{ row.pct_of_revenue }}%</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <section class="card mt3">
              <p class="eyebrow">{{ tx('Category Breakdown Chart') }}</p>
              <div v-for="row in result" :key="row.category" class="ex-hrow">
                <span class="ex-hname mute small">{{ row.category }}</span>
                <span class="ex-htrack"><i :style="{ width: `${Math.max(row.pct_of_expense, 2)}%` }"></i></span>
                <span class="small ex-ink">{{ fmt(row.total) }}</span>
                <span class="mute small">{{ row.pct_of_expense }}%</span>
              </div>
            </section>
          </template>

          <!-- sub-category breakdown -->
          <div v-if="form.report_type === 'subcategory_breakdown'" class="tw nomax">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('Category') }}</th>
                  <th>{{ tx('Sub Category') }}</th>
                  <th class="num">{{ tx('Total') }}</th>
                  <th class="num">{{ tx('% Expense') }}</th>
                  <th class="num">{{ tx('% Revenue') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result" :key="i">
                  <td class="name-cell">{{ row.category }}</td>
                  <td class="name-cell ex-ink">{{ row.sub_category }}</td>
                  <td class="num">{{ fmt(row.total) }}</td>
                  <td class="num">{{ row.pct_of_expense }}%</td>
                  <td class="num">{{ row.pct_of_revenue }}%</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- item breakdown -->
          <div v-if="form.report_type === 'item_breakdown'" class="tw nomax">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('Category') }}</th>
                  <th>{{ tx('Expense Item') }}</th>
                  <th class="num">{{ tx('Total') }}</th>
                  <th class="num">{{ tx('% Expense') }}</th>
                  <th class="num">{{ tx('% Revenue') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result" :key="i">
                  <td class="name-cell">{{ row.category }}</td>
                  <td class="name-cell ex-ink">{{ row.item }}</td>
                  <td class="num">{{ fmt(row.total) }}</td>
                  <td class="num">{{ row.pct_of_expense }}%</td>
                  <td class="num">{{ row.pct_of_revenue }}%</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- trend: the total at the end, the growth of each period -->
          <div v-if="form.report_type === 'trend'" class="tw nomax">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('Category / Item') }}</th>
                  <th v-for="m in result.months" :key="m" class="num">{{ formatPeriod(m) }}</th>
                  <th class="num">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="cat in result.rows" :key="cat.category">
                  <tr class="sub ex-parent" @click="toggleCat(cat.category)">
                    <td class="name-cell">
                      <button type="button" class="ex-toggle" :aria-expanded="String(expandedCats.has(cat.category))" @click.stop="toggleCat(cat.category)">
                        <span aria-hidden="true">{{ expandedCats.has(cat.category) ? '▾' : '▸' }}</span> {{ cat.category }}
                      </button>
                    </td>
                    <td v-for="(m, mi) in result.months" :key="m" class="num">
                      {{ fmt(cat.months[m] || 0) }}
                      <small v-if="mi > 0" class="ex-gr" :class="getCatGR(cat, result.months, mi) >= 0 ? 'pos' : 'neg'">
                        {{ tx('[GR {v}{getCatGR}%]', { v: getCatGR(cat, result.months, mi) >= 0 ? '+' : '', getCatGR: getCatGR(cat, result.months, mi) }) }}
                      </small>
                      <small v-else class="ex-gr dim">—</small>
                    </td>
                    <td class="num">{{ fmt(cat.total) }}</td>
                  </tr>
                  <template v-if="expandedCats.has(cat.category)">
                    <tr v-for="item in cat.items" :key="item.item">
                      <td class="name-cell ex-child">{{ item.item }}</td>
                      <td v-for="(m, mi) in result.months" :key="m" class="num">
                        <span :class="{ dim: !(item.months[m] > 0) }">{{ item.months[m] > 0 ? fmt(item.months[m]) : '—' }}</span>
                        <small v-if="item.months[m] > 0 && mi > 0" class="ex-gr" :class="getItemGR(item, result.months, mi) >= 0 ? 'pos' : 'neg'">
                          [{{ getItemGR(item, result.months, mi) >= 0 ? '+' : '' }}{{ getItemGR(item, result.months, mi) }}%]
                        </small>
                      </td>
                      <td class="num">{{ fmt(item.total) }}</td>
                    </tr>
                  </template>
                </template>
              </tbody>
            </table>
          </div>

          <!-- period comparison: a rise in an expense is red -->
          <template v-if="form.report_type === 'period_comparison' && result?.type === 'period_comparison'">
            <div class="tw nomax">
              <table>
                <thead>
                  <tr>
                    <th>{{ compareByLabel }}</th>
                    <th class="num">{{ tx('Period 1') }}<br><span class="ex-th-sub">{{ result.period1.from }} → {{ result.period1.to }}</span></th>
                    <th class="num">{{ tx('Period 2') }}<br><span class="ex-th-sub">{{ result.period2.from }} → {{ result.period2.to }}</span></th>
                    <th class="num">{{ tx('Change %') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in result.rows" :key="row.label">
                    <td class="name-cell">{{ tx(row.label) }}</td>
                    <td class="num">{{ fmt(row.period1) }}</td>
                    <td class="num">{{ fmt(row.period2) }}</td>
                    <td v-if="row.change !== null" class="num" :class="row.change >= 0 ? 'neg' : 'pos'">
                      {{ row.change >= 0 ? '+' : '' }}{{ row.change }}%
                    </td>
                    <td v-else class="num dim">{{ tx('N/A') }}</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr class="tot">
                    <td>{{ tx('Total') }}</td>
                    <td class="num">{{ fmt(result.rows.reduce((s,r) => s + r.period1, 0)) }}</td>
                    <td class="num">{{ fmt(result.rows.reduce((s,r) => s + r.period2, 0)) }}</td>
                    <td class="num" :class="periodTotalChange >= 0 ? 'neg' : 'pos'">
                      {{ periodTotalChange >= 0 ? '+' : '' }}{{ periodTotalChange }}%
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>
            <div class="chart mt3">
              <p class="eyebrow">{{ tx('Period Comparison Chart') }}</p>
              <div class="ex-canvas"><canvas ref="chartCanvas"></canvas></div>
            </div>
          </template>

          <!-- min / avg / max and the months out of line -->
          <div v-if="form.report_type === 'min_avg_max'" class="tw nomax">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('Category') }}</th>
                  <th>{{ tx('Expense Item') }}</th>
                  <th class="num">{{ tx('Min (Monthly)') }}</th>
                  <th class="num">{{ tx('Average') }}</th>
                  <th class="num">{{ tx('Max (Monthly)') }}</th>
                  <th class="tc">{{ tx('Outliers') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, i) in result" :key="i">
                  <tr class="ex-parent" @click="toggleOutlier(i)">
                    <td class="name-cell">{{ row.category }}</td>
                    <td class="name-cell ex-ink">{{ row.item }}</td>
                    <td class="num pos">{{ fmt(row.min) }}</td>
                    <td class="num ex-avg">{{ fmt(row.avg) }}</td>
                    <td class="num neg">{{ fmt(row.max) }}</td>
                    <td class="tc">
                      <button v-if="row.outlier_count > 0" type="button" class="badge b-amber ex-out" :aria-expanded="String(expandedOutliers.has(i))" @click.stop="toggleOutlier(i)">
                        {{ tx('{outlier_count} outlier{v}', { outlier_count: row.outlier_count, v: row.outlier_count > 1 ? 's' : '' }) }}
                      </button>
                      <span v-else class="dim">—</span>
                    </td>
                  </tr>
                  <tr v-if="expandedOutliers.has(i) && row.outlier_count > 0">
                    <td colspan="6" class="ex-wrap">
                      <span v-for="o in row.outlier_months" :key="o.month" class="badge b-amber">{{ formatMonth(o.month) }}: {{ fmt(o.value) }}</span>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>

        </template>
      </div>
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { loadChart } from '@/Utils/loadChart.js'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { chartColours, withAlpha, onThemeChange } from '@/Utils/zvChartColors.js'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:    Object,
  minDate:    String,
  maxDate:    String,
  categories: Array,
})

const reportTypes = [
  { value: 'category_breakdown',    label: tx('Category Breakdown') },
  { value: 'subcategory_breakdown', label: tx('Sub-Category Breakdown') },
  { value: 'item_breakdown',        label: tx('Item Breakdown') },
  { value: 'trend',                 label: tx('Trend Analysis') },
  { value: 'period_comparison',     label: tx('Period Comparison') },
  { value: 'min_avg_max',           label: tx('Min / Avg / Max & Outliers') },
]

const form = ref({
  report_type:  'category_breakdown',
  date_from:    props.minDate ?? '',
  date_to:      props.maxDate ?? '',
  category:     '',
  compare_from: '',
  compare_to:   '',
  compare_by:   'category',
  period:       'monthly',
})

const loading          = ref(false)
const result           = ref(null)
const totalExpense     = ref(0)
const totalRevenue     = ref(0)
const expandedCats     = ref(new Set())
const expandedOutliers = ref(new Set())
const chartCanvas      = ref(null)
let Chart              = null
let chartInst          = null

const showCategoryFilter = computed(() =>
  ['item_breakdown', 'trend', 'min_avg_max'].includes(form.value.report_type)
)

const currentReportLabel = computed(() =>
  reportTypes.find(r => r.value === form.value.report_type)?.label ?? ''
)

const compareByLabel = computed(() => ({
  category: tx('Expense Category'),
  sub_category: tx('Sub Category'),
  item: tx('Expense Item'),
})[form.value.compare_by] ?? 'Label')

const periodTotalChange = computed(() => {
  if (!result.value?.rows) return 0
  const t1 = result.value.rows.reduce((s, r) => s + (r.period1 ?? 0), 0)
  const t2 = result.value.rows.reduce((s, r) => s + (r.period2 ?? 0), 0)
  return t1 > 0 ? Math.round((t2 - t1) / t1 * 1000) / 10 : 0
})

// ─── GR% helpers for Trend table (calculated in Vue, not backend) ───
function getCatGR(cat, months, mi) {
  if (mi === 0) return 0
  const prev = cat.months[months[mi - 1]] || 0
  const curr = cat.months[months[mi]] || 0
  if (prev === 0) return 0
  return Math.round((curr - prev) / prev * 1000) / 10
}

function getItemGR(item, months, mi) {
  if (mi === 0) return 0
  const prev = item.months[months[mi - 1]] || 0
  const curr = item.months[months[mi]] || 0
  if (prev === 0) return 0
  return Math.round((curr - prev) / prev * 1000) / 10
}

async function ensureChart() {
  Chart ??= await loadChart()
}

// Render Period Comparison grouped bar chart — same style as Sales reports
watch(result, async (val) => {
  if (!val) { if (chartInst) { chartInst.destroy(); chartInst = null }; return }
  if (form.value.report_type !== 'period_comparison') return
  await nextTick()
  await ensureChart()
  await nextTick()
  renderComparisonChart(val)
})

// the chart follows a switch between the light and the dark theme
let stopThemeWatch = () => {}
onMounted(() => {
  stopThemeWatch = onThemeChange(() => {
    if (result.value && chartInst) renderComparisonChart(result.value)
  })
})
onBeforeUnmount(() => stopThemeWatch())

function renderComparisonChart(data) {
  if (chartInst) { chartInst.destroy(); chartInst = null }
  if (!chartCanvas.value) return
  const ctx  = chartCanvas.value.getContext('2d')
  const rows = data.rows.slice(0, 20)
  const c = chartColours()   // the colours of the ZAVERO tokens (zvChartColors.js)

  chartInst = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: rows.map(r => r.label),
      datasets: [
        {
          label: tx('Period 1 ({from} → {to})', { from: data.period1.from, to: data.period1.to }),
          data: rows.map(r => r.period1),
          backgroundColor: withAlpha(c.tone.blue, 0.75),
          borderColor: c.tone.blue,
          borderWidth: 1,
          borderRadius: 3,
        },
        {
          label: tx('Period 2 ({from} → {to})', { from: data.period2.from, to: data.period2.to }),
          data: rows.map(r => r.period2),
          backgroundColor: withAlpha(c.tone.green, 0.75),
          borderColor: c.tone.green,
          borderWidth: 1,
          borderRadius: 3,
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: c.text, font: { size: 11 } } },
        tooltip: {
          callbacks: {
            label: ctx => ' ' + ctx.dataset.label.split('(')[0].trim() + ': ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
          }
        }
      },
      scales: {
        x: { ticks: { color: c.text, font: { size: 10 } }, grid: { color: c.grid } },
        y: { ticks: { color: c.text, font: { size: 10 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: c.grid } }
      }
    }
  })
}

async function runReport() {
  loading.value = true
  expandedCats.value = new Set()
  expandedOutliers.value = new Set()
  result.value = null
  try {
    const res = await axios.post(`/companies/${props.company.id}/expenses/reports/run`, form.value)
    result.value       = res.data.result
    totalExpense.value = res.data.total_expense
    totalRevenue.value = res.data.total_revenue
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
}

function toggleCat(cat) {
  const s = new Set(expandedCats.value)
  s.has(cat) ? s.delete(cat) : s.add(cat)
  expandedCats.value = s
}

function toggleOutlier(i) {
  const s = new Set(expandedOutliers.value)
  s.has(i) ? s.delete(i) : s.add(i)
  expandedOutliers.value = s
}

async function exportReport() {
  const params = new URLSearchParams({ ...form.value })
  window.location.href = `/companies/${props.company.id}/expenses/export-report?${params}`
}

function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function formatMonth(m) {
  if (!m) return ''
  const [y, mo] = m.split('-')
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return months[parseInt(mo) - 1] + ' ' + y
}

// For trend: handle both YYYY-MM (monthly) and YYYY-Q1 (quarterly) etc.
function formatPeriod(p) {
  if (!p) return ''
  // Monthly: 2024-01 → Jan 2024
  if (/^\d{4}-\d{2}$/.test(p)) return formatMonth(p)
  // Already labelled (Q, H, year) → return as-is
  return p
}
</script>

<style scoped>
.ex-layout {
  display: grid;
  grid-template-columns: minmax(220px, 280px) minmax(0, 1fr);
  gap: var(--s4);
  align-items: start;
}

.ex-side .card {
  margin-bottom: var(--s3);
}

.ex-types {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.rp-type {
  width: 100%;
  padding: 9px 12px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  font-size: 13px;
  text-align: start;
  cursor: pointer;
  transition: border-color .12s, background-color .12s;
}

.rp-type:hover {
  border-color: var(--sec);
}

.rp-type.on {
  border-color: var(--sec);
  background: var(--sec-soft);
  color: var(--sec-ink);
  font-weight: 600;
}

.ex-run {
  width: 100%;
}

.ex-empty {
  max-width: none;
  align-items: center;
  padding: 56px 24px;
}

.ex-head {
  justify-content: space-between;
  margin-bottom: var(--s3);
}

.ex-ink {
  color: var(--ink);
}

.ex-share {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

/* the share of a row as a small bar */
.ex-bar {
  display: block;
  width: 64px;
  height: 6px;
  border-radius: 99px;
  background: var(--surface-3);
  overflow: hidden;
}

.ex-bar i {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: var(--sec);
}

/* the bar chart of the categories */
.ex-hrow {
  display: grid;
  grid-template-columns: minmax(80px, 150px) minmax(0, 1fr) auto 48px;
  align-items: center;
  gap: 10px;
  padding: 5px 0;
}

.ex-hname {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  text-align: end;
}

.ex-htrack {
  display: block;
  height: 18px;
  border-radius: 99px;
  background: var(--surface-2);
  overflow: hidden;
}

.ex-htrack i {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: var(--sec);
}

.ex-th-sub {
  font-weight: 400;
  font-size: 11px;
}

.ex-parent {
  cursor: pointer;
}

.ex-toggle {
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  font-weight: 700;
  cursor: pointer;
}

.ex-gr {
  display: block;
  font-size: 11px;
}

.ex-child {
  padding-inline-start: 30px;
}

.ex-canvas {
  position: relative;
  height: 360px;
}

/* the change of the total keeps its red / green over the colour of the total row */
tr.tot td.pos {
  color: var(--pos);
}

tr.tot td.neg {
  color: var(--neg);
}

.ex-avg {
  font-weight: 700;
}

.ex-out {
  border: 0;
  cursor: pointer;
}

.ex-wrap {
  max-width: none;
  white-space: normal;
}

.ex-wrap .badge {
  margin: 2px 4px 2px 0;
}

@media (max-width: 900px) {
  .ex-layout {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>

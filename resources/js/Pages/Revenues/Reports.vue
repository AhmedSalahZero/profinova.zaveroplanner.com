<template>
  <Head :title="tx('Revenues Reports — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <p class="eyebrow mt2">{{ tx('Revenues Analysis') }}</p>
        <h2>{{ tx('Revenues Reports') }}</h2>
        <p class="lead mb0">{{ tx('Build and run analytical reports on your revenues data') }}</p>
      </div>
      <Link :href="`/companies/${company.id}/revenues/upload`" class="btn btn-line">{{ tx('Upload Data') }}</Link>
    </div>

    <!-- no data yet -->
    <div v-if="!hasData" class="empty">
      <h3 class="mb0">{{ tx('No Revenues Data Yet') }}</h3>
      <p class="mute mb0">{{ tx('Upload your revenues data first before running reports') }}</p>
      <Link :href="`/companies/${company.id}/revenues/upload`" class="btn">{{ tx('Upload Data Now') }}</Link>
    </div>

    <template v-else>

      <!-- the report builder -->
      <section class="card">
        <p class="eyebrow">{{ tx('Report Builder') }}</p>

        <p class="fld-label mb2">{{ tx('Report Type') }}</p>
        <div class="rp-types" role="group" :aria-label="tx('Report Type')">
          <button v-for="rt in reportTypes" :key="rt.key" type="button" class="rp-type" :class="{ on: params.report_type === rt.key }"
            :aria-pressed="String(params.report_type === rt.key)" @click="params.report_type = rt.key">
            <strong>{{ tx(rt.label) }}</strong>
            <span v-if="rt.description" class="mute small">{{ tx(rt.description) }}</span>
          </button>
        </div>

        <div class="rp-grid mt3">
          <label class="fld">
            <span class="fld-label">{{ tx('Date From') }}</span>
            <input v-model="params.date_from" type="date" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Date To') }}</span>
            <input v-model="params.date_to" type="date" class="inp" />
          </label>
          <label v-if="showPeriodSelector" class="fld">
            <span class="fld-label">{{ tx('Period Group') }}</span>
            <select v-model="params.period" class="sel">
              <option value="monthly">{{ tx('Monthly') }}</option>
              <option value="quarterly">{{ tx('Quarterly (Q1–Q4)') }}</option>
              <option value="semi_annually">{{ tx('Semi-Annually (H1–H2)') }}</option>
              <option value="annually">{{ tx('Annually') }}</option>
            </select>
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Metric') }}</span>
            <select v-model="params.metric" class="sel">
              <option v-for="(label, key) in metricFields" :key="key" :value="key">{{ label }}</option>
            </select>
          </label>
        </div>

        <div v-if="showDimension1" class="rp-grid mt3">
          <label class="fld">
            <span class="fld-label">{{ dimension1Label }}</span>
            <select v-model="params.dimension1" class="sel">
              <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
            </select>
          </label>
          <label v-if="showDimension2" class="fld">
            <span class="fld-label">{{ dimension2Label }}</span>
            <select v-model="params.dimension2" class="sel">
              <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
            </select>
          </label>
        </div>

        <div v-if="params.report_type === 'period_comparison'" class="rp-grid mt3">
          <label class="fld">
            <span class="fld-label">{{ tx('Compare Period From') }}</span>
            <input v-model="params.compare_from" type="date" class="inp" />
          </label>
          <label class="fld">
            <span class="fld-label">{{ tx('Compare Period To') }}</span>
            <input v-model="params.compare_to" type="date" class="inp" />
          </label>
        </div>

        <label v-if="params.report_type === 'single_dimension'" class="fld rp-topn mt3">
          <span class="fld-label">{{ tx('Top N Results') }}</span>
          <input v-model.number="params.top_n" type="number" min="1" max="500" class="inp" />
        </label>

        <div class="row mt3">
          <button type="button" class="btn" :disabled="running || !params.report_type || !params.date_from || !params.date_to" @click="runReport">
            {{ running ? tx('Running...') : tx('Run Report') }}
          </button>
          <button v-if="result" type="button" class="btn btn-line" @click="result = null">{{ tx('Clear Results') }}</button>
        </div>
      </section>

      <!-- the result -->
      <section v-if="result" class="card">
        <div class="row rp-head">
          <div>
            <h3 class="mb0">{{ resultTitle }}</h3>
            <p class="mute small mb0">{{ params.date_from }} → {{ params.date_to }}</p>
          </div>
          <button type="button" class="btn btn-line" :disabled="exporting" @click="exportToExcel">
            <ZvIcon name="download" :size="16" />
            {{ exporting ? tx('Exporting...') : tx('Export to Excel') }}
          </button>
        </div>

        <div v-if="showChart" class="chart rp-chart mt3">
          <div class="rp-canvas" :class="{ 'rp-tall': result.type === 'single_dimension' }"><canvas ref="chartCanvas"></canvas></div>
        </div>

        <!-- single dimension -->
        <div v-if="result.type === 'single_dimension'" class="tw nomax mt3">
          <table class="sn">
            <thead>
              <tr>
                <th>#</th>
                <th>{{ fields[result.dimension] || result.dimension }}</th>
                <th class="num">{{ metricFields[result.metric] || result.metric }}</th>
                <th class="num">{{ tx('Records') }}</th>
                <th class="num">{{ tx('% Share') }}</th>
                <th>{{ tx('Bar') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, i) in result.rows" :key="i">
                <td>{{ i + 1 }}</td>
                <td class="name-cell">{{ tx(row.label) }}</td>
                <td class="num">{{ fmt(row.value) }}</td>
                <td class="num">{{ Number(row.transactions).toLocaleString() }}</td>
                <td class="num">{{ getShare(row.value, result.rows).toFixed(1) }}%</td>
                <td><span class="rp-bar"><i :style="{ width: `${getShare(row.value, result.rows)}%` }"></i></span></td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="tot">
                <td colspan="2">{{ tx('Total') }}</td>
                <td class="num">{{ fmt(result.rows.reduce((s,r)=>s+parseFloat(r.value||0),0)) }}</td>
                <td class="num">{{ result.rows.reduce((s,r)=>s+parseInt(r.transactions||0),0).toLocaleString() }}</td>
                <td colspan="2" class="num">100%</td>
              </tr>
            </tfoot>
          </table>
        </div>

        <!-- trend -->
        <div v-else-if="result.type === 'trend'" class="tw nomax mt3">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Period') }}</th>
                <th class="num">{{ metricFields[result.metric] || result.metric }}</th>
                <th class="num">{{ tx('vs Previous') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, i) in result.rows" :key="i">
                <td>{{ row.period }}</td>
                <td class="num">{{ fmt(row.value) }}</td>
                <td v-if="i > 0" class="num" :class="getTrendChange(result.rows, i) >= 0 ? 'pos' : 'neg'">
                  {{ getTrendChange(result.rows, i) >= 0 ? '▲' : '▼' }} {{ Math.abs(getTrendChange(result.rows, i)) }}%
                </td>
                <td v-else class="num dim">—</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- matrix -->
        <div v-else-if="result.type === 'matrix'" class="tw nomax mt3">
          <table>
            <thead>
              <tr>
                <th>{{ fields[result.dim1] || result.dim1 }}</th>
                <th v-for="col in result.columns" :key="col" class="num">{{ col }}</th>
                <th class="num">{{ tx('Total') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, i) in result.rows" :key="i">
                <td class="name-cell">{{ tx(row.label) }}</td>
                <td v-for="col in result.columns" :key="col" class="num">{{ fmt(row[col] || 0) }}</td>
                <td class="num rp-total">{{ fmt(result.columns.reduce((s,c)=>s+(row[c]||0), 0)) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- period comparison -->
        <div v-else-if="result.type === 'period_comparison'" class="tw nomax mt3">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Label') }}</th>
                <th class="num">{{ tx('Period 1') }}</th>
                <th class="num">{{ tx('Period 2') }}</th>
                <th class="num">{{ tx('Change %') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, i) in result.rows" :key="i">
                <td class="name-cell">{{ tx(row.label) }}</td>
                <td class="num">{{ fmt(row.period1) }}</td>
                <td class="num">{{ fmt(row.period2) }}</td>
                <td v-if="row.change !== null" class="num" :class="row.change >= 0 ? 'pos' : 'neg'">
                  {{ row.change >= 0 ? '▲' : '▼' }} {{ Math.abs(row.change) }}%
                </td>
                <td v-else class="num dim">{{ tx('N/A') }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- two factors trend -->
        <div v-else-if="result.type === 'two_factors_trend'" class="tw nomax mt3">
          <table>
            <thead>
              <tr>
                <th>{{ fields[result.dim1] || result.dim1 }} / {{ fields[result.dim2] || result.dim2 }}</th>
                <th v-for="p in result.periods" :key="p" class="num">{{ p }}</th>
                <th class="num">{{ tx('Total') }}</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(parent, pi) in result.rows" :key="pi">
                <tr class="sub rp-parent" @click="toggleExpand(parent.label)">
                  <td class="name-cell">
                    <button type="button" class="rp-toggle" :aria-expanded="String(expanded.has(parent.label))" @click.stop="toggleExpand(parent.label)">
                      <span aria-hidden="true">{{ expanded.has(parent.label) ? '▾' : '▸' }}</span> {{ tx(parent.label) }}
                    </button>
                  </td>
                  <td v-for="p in result.periods" :key="p" class="num">
                    {{ fmt(parent.cells[p]?.value || 0) }}
                    <small v-if="parent.cells[p]?.gr" class="rp-gr" :class="parent.cells[p].gr >= 0 ? 'pos' : 'neg'">
                      {{ parent.cells[p].gr >= 0 ? '▲' : '▼' }}{{ Math.abs(parent.cells[p].gr) }}%
                    </small>
                  </td>
                  <td class="num">{{ fmt(parent.total) }}</td>
                </tr>
                <template v-if="expanded.has(parent.label)">
                  <tr v-for="(child, ci) in parent.children" :key="ci">
                    <td class="name-cell rp-child">{{ tx(child.label) }}</td>
                    <td v-for="p in result.periods" :key="p" class="num">{{ fmt(child.cells[p]?.value || 0) }}</td>
                    <td class="num">{{ fmt(child.total) }}</td>
                  </tr>
                </template>
              </template>
            </tbody>
          </table>
        </div>
      </section>

    </template>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { loadChart } from '@/Utils/loadChart.js'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { chartColours, seriesColour, withAlpha, onThemeChange } from '@/Utils/zvChartColors.js'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:         Object,
  hasData:         Boolean,
  fields:          { type: Object, default: () => ({}) },
  dimensionFields: { type: Object, default: () => ({}) },
  metricFields:    { type: Object, default: () => ({}) },
  reportTypes:     { type: Array,  default: () => [] },
})

const running    = ref(false)
const exporting  = ref(false)
const result     = ref(null)
const expanded   = ref(new Set())
const chartCanvas= ref(null)
let chartInstance = null

let Chart = null
async function ensureChart() {
  Chart ??= await loadChart()
}


const showChart = computed(() => result.value && ['single_dimension','trend','matrix','period_comparison','two_factors_trend'].includes(result.value?.type))

watch(result, async (val) => {
  if (!val) { destroyChart(); return }
  await nextTick()
  await ensureChart()
  await nextTick()
  renderChart(val)
})

function destroyChart() { if (chartInstance) { chartInstance.destroy(); chartInstance = null } }

// the chart follows a switch between the light and the dark theme
let stopThemeWatch = () => {}
onMounted(() => { stopThemeWatch = onThemeChange(() => { if (result.value && chartInstance) renderChart(result.value) }) })
onBeforeUnmount(() => stopThemeWatch())

// c = the colours of the ZAVERO tokens (zvChartColors.js)
function chartDefaults(c) {
  return {
    responsive: true, maintainAspectRatio: false,
    plugins: {
      legend: { labels: { color: c.text, font: { size: 11 } } },
      tooltip: { callbacks: { label: ctx => ' ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 2 }) } }
    },
    scales: {
      x: { ticks: { color: c.text, font: { size: 12 } }, grid: { color: c.grid } },
      y: { ticks: { color: c.text, font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 }) }, grid: { color: c.grid } }
    }
  }
}

// bars that run across: the amounts are on the x axis and the names on the y axis
function horizontalScales(c) {
  const { x, y } = chartDefaults(c).scales
  return { x: y, y: { ...x, ticks: { ...x.ticks, autoSkip: false } } }   // every name, up to the 20 shown
}

function renderChart(data) {
  destroyChart()
  if (!chartCanvas.value) return
  const ctx = chartCanvas.value.getContext('2d')
  const c = chartColours()
  const col = (i) => seriesColour(c, i)

  if (data.type === 'single_dimension') {
    const rows = [...data.rows].slice(0, 20)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels: rows.map(r => r.label), datasets: [{ label: tx('Value'), data: rows.map(r => parseFloat(r.value)||0), backgroundColor: rows.map((_,i) => withAlpha(col(i), 0.85)), borderColor: rows.map((_,i) => col(i)), borderWidth:1, borderRadius:4 }] },
      options: { ...chartDefaults(c), indexAxis:'y', scales: horizontalScales(c), plugins:{ ...chartDefaults(c).plugins, legend:{display:false} } }
    })
  } else if (data.type === 'trend') {
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: { labels: data.rows.map(r => r.period), datasets: [{ label: props.metricFields[data.metric]||data.metric, data: data.rows.map(r => parseFloat(r.value)||0), borderColor:c.tone.blue, backgroundColor:withAlpha(c.tone.blue,0.1), pointBackgroundColor:c.tone.blue, pointBorderColor:c.card, pointRadius:5, fill:true, tension:0.3 }] },
      options: chartDefaults(c)
    })
  } else if (data.type === 'matrix') {
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels: data.rows.map(r=>r.label), datasets: (data.columns||[]).map((column,i) => ({ label:column, data:data.rows.map(r=>r[column]||0), backgroundColor:withAlpha(col(i),0.8), borderColor:col(i), borderWidth:1, borderRadius:2 })) },
      options: { ...chartDefaults(c), scales:{ x:{stacked:true,ticks:{color:c.text,font:{size:10}},grid:{color:c.grid}}, y:{stacked:true,ticks:{color:c.text,font:{size:10},callback:v=>Number(v).toLocaleString()},grid:{color:c.grid}} } }
    })
  } else if (data.type === 'two_factors_trend') {
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: { labels: data.periods||[], datasets: (data.rows||[]).map((row,i) => ({ label:row.label, data:(data.periods||[]).map(p=>row.cells[p]?.value||0), borderColor:col(i), backgroundColor:withAlpha(col(i),0.08), pointBackgroundColor:col(i), pointBorderColor:c.card, pointRadius:4, fill:false, tension:0.3 })) },
      options: chartDefaults(c)
    })
  } else if (data.type === 'period_comparison') {
    const rows = data.rows||[]
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels: rows.map(r=>r.label), datasets: [
        { label:tx('Period 1 ({from} → {to})', { from: data.period1.from, to: data.period1.to }), data:rows.map(r=>parseFloat(r.period1)||0), backgroundColor:withAlpha(c.tone.blue,0.8), borderColor:c.tone.blue, borderWidth:1, borderRadius:3 },
        { label:tx('Period 2 ({from} → {to})', { from: data.period2.from, to: data.period2.to }), data:rows.map(r=>parseFloat(r.period2)||0), backgroundColor:withAlpha(c.tone.green,0.8), borderColor:c.tone.green, borderWidth:1, borderRadius:3 }
      ]},
      options: chartDefaults(c)
    })
  }
}

const defaultDim = Object.keys(props.dimensionFields)[0] ?? 'revenue_stream'

const params = ref({
  report_type:  '',
  date_from:    '',
  date_to:      '',
  period:       'monthly',
  metric:       Object.keys(props.metricFields)[0] ?? 'interest_revenues_amount',
  dimension1:   defaultDim,
  dimension2:   Object.keys(props.dimensionFields)[1] ?? 'product_category',
  compare_from: '',
  compare_to:   '',
  top_n:        50,
})

const showPeriodSelector = computed(() => ['trend','two_factors_trend'].includes(params.value.report_type))
const showDimension1     = computed(() => ['single_dimension','matrix','period_comparison','two_factors_trend'].includes(params.value.report_type))
const showDimension2     = computed(() => ['matrix','two_factors_trend'].includes(params.value.report_type))
const dimension1Label    = computed(() => ({ matrix:tx('Dimension 1 (Rows)'), two_factors_trend:tx('Factor 1 (Parent Rows)') }[params.value.report_type] ?? 'Dimension'))
const dimension2Label    = computed(() => ({ matrix:tx('Dimension 2 (Columns)'), two_factors_trend:tx('Factor 2 (Sub Rows)') }[params.value.report_type] ?? tx('Dimension 2')))
const resultTitle        = computed(() => props.reportTypes.find(r => r.key === params.value.report_type)?.label ?? tx('Report Results'))

async function runReport() {
  running.value = true; result.value = null; expanded.value = new Set()
  try {
    const { data } = await axios.post(route('company.revenues.run-report', { company: props.company.id }), params.value)
    result.value = data
  } catch(e) { console.error(e) } finally { running.value = false }
}

async function exportToExcel() {
  exporting.value = true
  try {
    const url = route('company.revenues.export-report', { company: props.company.id })
    const qs  = new URLSearchParams()
    Object.entries(params.value).forEach(([k, v]) => { if (v !== '' && v !== null && v !== undefined) qs.append(k, v) })
    const response = await axios.get(`${url}?${qs.toString()}`, { responseType: 'blob' })
    const blob = new Blob([response.data], { type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    const urlObj = URL.createObjectURL(blob)
    const link   = document.createElement('a')
    link.href     = urlObj
    const rt      = props.reportTypes.find(r => r.key === params.value.report_type)
    link.download = `${props.company.name}_Revenues_${rt?.label??'report'}_${params.value.date_from}_${params.value.date_to}.xlsx`
    link.click()
    URL.revokeObjectURL(urlObj)
  } catch(e) { console.error(e) } finally { exporting.value = false }
}

function fmt(val)             { return (parseFloat(val)||0).toLocaleString('en-US', { minimumFractionDigits:0, maximumFractionDigits:0 }) }
function getShare(value, rows){ const t=rows.reduce((s,r)=>s+parseFloat(r.value||0),0); return t>0?(parseFloat(value)/t)*100:0 }
function getTrendChange(rows,i){ const p=parseFloat(rows[i-1]?.value||0),c=parseFloat(rows[i]?.value||0); if(p===0) return null; return parseFloat(((c-p)/p*100).toFixed(2)) }
function toggleExpand(label)  { const s=new Set(expanded.value); s.has(label)?s.delete(label):s.add(label); expanded.value=s }
</script>

<style scoped>
.rp-types {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 150px), 1fr));
  gap: var(--s2);
}

.rp-type {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 10px 12px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  font-size: 12.5px;
  text-align: center;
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
}

.rp-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
  gap: var(--s3);
}

.rp-topn {
  max-width: 240px;
}

.rp-head {
  justify-content: space-between;
}

.rp-canvas {
  position: relative;
  height: 280px;
}

.rp-tall {
  height: 400px;
}

/* the share of a row as a small bar */
.rp-bar {
  display: block;
  width: 110px;
  height: 8px;
  border-radius: 99px;
  background: var(--surface-3);
  overflow: hidden;
}

.rp-bar i {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: var(--sec);
}

.rp-total {
  font-weight: 700;
}

.rp-parent {
  cursor: pointer;
}

.rp-toggle {
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  font-weight: 700;
  cursor: pointer;
}

.rp-gr {
  display: block;
  font-size: 11px;
}

.rp-child {
  padding-inline-start: 30px;
}
</style>

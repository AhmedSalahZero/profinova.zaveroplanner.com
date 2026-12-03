<template>
  <Head :title="tx('Portfolio Reports — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <h2 class="mt2">{{ tx('Portfolio Reports') }}</h2>
        <p class="lead mb0">{{ tx('Build and run analytical reports on your loan portfolio data') }}</p>
      </div>
      <Link :href="`/companies/${company.id}/sales/upload`" class="btn btn-line">{{ tx('Upload Data') }}</Link>
    </div>

    <!-- no data yet -->
    <div v-if="!hasData" class="empty">
      <h3 class="mb0">{{ tx('No Loan Data Yet') }}</h3>
      <p class="mute mb0">{{ tx('Upload your loan data first before running reports') }}</p>
      <Link :href="`/companies/${company.id}/sales/upload`" class="btn">{{ tx('Upload Data Now') }}</Link>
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
              <option value="quarterly">{{ tx('Quarterly (Q1-Q4)') }}</option>
              <option value="semi_annually">{{ tx('Semi-Annually (H1-H2)') }}</option>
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
              <template v-if="params.report_type === 'ranking'">
                <option v-for="(label, key) in rankByFields" :key="key" :value="key">{{ label }}</option>
              </template>
              <template v-else>
                <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
              </template>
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

        <!-- single dimension -->
        <template v-if="result.type === 'single_dimension'">
          <div class="tw nomax mt3">
            <table class="sn">
              <thead>
                <tr>
                  <th>#</th>
                  <th>{{ fields[result.dimension] || result.dimension }}</th>
                  <th class="num">{{ metricFields[result.metric] || result.metric }}</th>
                  <th class="num">{{ tx('Transactions') }}</th>
                  <th class="num">{{ tx('% Share') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result.rows" :key="i">
                  <td>{{ i + 1 }}</td>
                  <td class="name-cell">{{ tx(row.label) }}</td>
                  <td class="num">{{ fmt(row.value) }}</td>
                  <td class="num">{{ row.transactions }}</td>
                  <td class="num">
                    <span class="rp-share">
                      <span class="rp-bar"><i :style="{ width: `${getShare(row.value, result.rows)}%` }"></i></span>
                      {{ getShare(row.value, result.rows).toFixed(1) }}%
                    </span>
                  </td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="tot">
                  <td colspan="2">{{ tx('Total') }}</td>
                  <td class="num">{{ fmt(result.rows.reduce((s,r) => s + parseFloat(r.value||0), 0)) }}</td>
                  <td class="num">{{ result.rows.reduce((s,r) => s + parseInt(r.transactions||0), 0) }}</td>
                  <td class="num">100%</td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div class="chart mt3">
            <p class="eyebrow">{{ tx('Chart View') }}</p>
            <div class="rp-canvas rp-tall"><canvas ref="chartCanvas"></canvas></div>
          </div>
        </template>

        <!-- matrix -->
        <template v-else-if="result.type === 'matrix'">
          <div class="tw nomax mt3">
            <table>
              <thead>
                <tr>
                  <th>{{ dimensionFields[result.dim1] || result.dim1 }}</th>
                  <th v-for="col in result.columns" :key="col" class="num">{{ col }}</th>
                  <th class="num">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in result.rows" :key="row.label">
                  <td class="name-cell">{{ tx(row.label) }}</td>
                  <td v-for="col in result.columns" :key="col" class="num" :class="{ dim: !(row[col] > 0) }">
                    {{ row[col] > 0 ? fmt(row[col]) : '—' }}
                  </td>
                  <td class="num rp-total">{{ fmt(result.columns.reduce((s,c) => s + (row[c] || 0), 0)) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="chart mt3">
            <p class="eyebrow">{{ tx('Chart View — Stacked Bar') }}</p>
            <div class="rp-canvas rp-tall"><canvas ref="chartCanvas"></canvas></div>
          </div>
        </template>

        <!-- branch product ranking -->
        <div v-else-if="result.type === 'ranking'" class="tw nomax mt3">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Branch') }}</th>
                <th v-for="r in result.num_ranks" :key="r" class="tc">{{ tx('Rank {r}', { r: r }) }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in result.rows" :key="row.branch">
                <td class="name-cell">{{ row.branch }}</td>
                <td v-for="r in result.num_ranks" :key="r" class="tc">
                  <button v-if="row.ranks[r] && row.ranks[r].count > 0" type="button" class="btn sm" @click="openRankPopup(row.branch, r, row.ranks[r])">
                    {{ row.ranks[r].count }}
                  </button>
                  <span v-else class="dim">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- customer nature -->
        <template v-else-if="result.type === 'customer_nature'">
          <div class="nat-grid mt3">
            <button v-for="(cat, key) in result.categories" :key="key" type="button" class="nat-card" :class="natureBg(cat.label)" @click="openNaturePopup(cat)">
              <span class="nat-label">{{ natureLabel(cat.label) }}</span>
              <b>{{ cat.count }}</b>
              <span class="nat-label">{{ fmt(cat.total_sales) }}</span>
              <span class="mute small">{{ tx('Click to view details') }}</span>
            </button>
          </div>
          <div class="chart mt3">
            <p class="eyebrow">{{ tx('Customer Distribution Chart') }}</p>
            <div class="rp-canvas rp-tall"><canvas ref="chartCanvas"></canvas></div>
          </div>
        </template>

        <!-- period comparison -->
        <template v-else-if="result.type === 'period_comparison'">
          <div class="tw nomax mt3">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('Label') }}</th>
                  <th class="num">{{ tx('Period 1') }}<br><span class="rp-th-sub">{{ result.period1.from }} → {{ result.period1.to }}</span></th>
                  <th class="num">{{ tx('Period 2') }}<br><span class="rp-th-sub">{{ result.period2.from }} → {{ result.period2.to }}</span></th>
                  <th class="num">{{ tx('Change %') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in result.rows" :key="row.label">
                  <td class="name-cell">{{ tx(row.label) }}</td>
                  <td class="num">{{ fmt(row.period1) }}</td>
                  <td class="num">{{ fmt(row.period2) }}</td>
                  <td v-if="row.change !== null" class="num" :class="row.change >= 0 ? 'pos' : 'neg'">
                    {{ row.change >= 0 ? '+' : '' }}{{ row.change }}%
                  </td>
                  <td v-else class="num dim">{{ tx('N/A') }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="chart mt3">
            <p class="eyebrow">{{ tx('Period Comparison Chart') }}</p>
            <div class="rp-canvas rp-tall"><canvas ref="chartCanvas"></canvas></div>
          </div>
        </template>

        <!-- trend -->
        <template v-else-if="result.type === 'trend'">
          <div class="tw nomax mt3">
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
                  <td v-if="i > 0 && getTrendChange(result.rows, i) !== null" class="num" :class="getTrendChange(result.rows, i) >= 0 ? 'pos' : 'neg'">
                    {{ getTrendChange(result.rows, i) >= 0 ? '+' : '' }}{{ getTrendChange(result.rows, i) }}%
                  </td>
                  <td v-else class="num dim">—</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="chart mt3">
            <p class="eyebrow">{{ tx('Trend Chart') }}</p>
            <div class="rp-canvas rp-tall"><canvas ref="chartCanvas"></canvas></div>
          </div>
        </template>

        <!-- two factors trend -->
        <template v-else-if="result.type === 'two_factors_trend'">
          <div class="tw nomax mt3">
            <table>
              <thead>
                <tr>
                  <th>{{ dimensionFields[result.dim1] }} / {{ dimensionFields[result.dim2] }}</th>
                  <th v-for="p in result.periods" :key="p" class="num">{{ p }}</th>
                  <th class="num">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="row in result.rows" :key="row.label">
                  <tr class="sub rp-parent" @click="toggleExpand(row.label)">
                    <td class="name-cell">
                      <button type="button" class="rp-toggle" :aria-expanded="String(expanded.has(row.label))" @click.stop="toggleExpand(row.label)">
                        <span aria-hidden="true">{{ expanded.has(row.label) ? '▾' : '▸' }}</span> {{ tx(row.label) }}
                      </button>
                    </td>
                    <td v-for="p in result.periods" :key="p" class="num">
                      {{ fmt(row.cells[p]?.value || 0) }}
                      <small class="rp-gr" :class="(row.cells[p]?.gr || 0) >= 0 ? 'pos' : 'neg'">
                        {{ tx('[GR {v}{v2}%]', { v: (row.cells[p]?.gr || 0) >= 0 ? '+' : '', v2: row.cells[p]?.gr || 0 }) }}
                      </small>
                    </td>
                    <td class="num">{{ fmt(row.total) }}</td>
                  </tr>
                  <template v-if="expanded.has(row.label)">
                    <tr v-for="child in row.children" :key="child.label">
                      <td class="name-cell rp-child">{{ tx(child.label) }}</td>
                      <td v-for="p in result.periods" :key="p" class="num">
                        <span :class="{ dim: !(child.cells[p]?.value > 0) }">{{ child.cells[p]?.value > 0 ? fmt(child.cells[p].value) : '—' }}</span>
                        <small v-if="child.cells[p]?.value > 0" class="rp-gr" :class="(child.cells[p]?.gr || 0) >= 0 ? 'pos' : 'neg'">
                          [{{ (child.cells[p]?.gr || 0) >= 0 ? '+' : '' }}{{ child.cells[p]?.gr || 0 }}%]
                        </small>
                      </td>
                      <td class="num">{{ fmt(child.total) }}</td>
                    </tr>
                  </template>
                </template>
              </tbody>
            </table>
          </div>
          <div class="chart mt3">
            <p class="eyebrow">{{ tx('Trend Chart — Parent Rows') }}</p>
            <div class="rp-canvas rp-tall"><canvas ref="chartCanvas"></canvas></div>
          </div>
        </template>
      </section>

    </template>

    <!-- the products of a branch rank -->
    <ZvModal :open="!!rankPopup" :title="rankPopup?.branch ?? ''"
      :subtitle="rankPopup ? tx('Rank {rank} — {count} product(s)', { rank: rankPopup.rank, count: rankPopup.count }) : ''" @close="rankPopup = null">
      <div v-if="rankPopup" class="tw nomax">
        <table>
          <thead>
            <tr>
              <th>{{ tx('Product') }}</th>
              <th class="num">{{ tx('Sales Value') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, i) in rankPopup.products" :key="i">
              <td class="name-cell">{{ item.product }}</td>
              <td class="num">{{ fmt(item.value) }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="tot">
              <td>{{ tx('Total') }}</td>
              <td class="num">{{ fmt(rankPopup.total) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </ZvModal>

    <!-- the customers of a nature -->
    <ZvModal :open="!!naturePopup" wide :title="naturePopup ? natureLabel(naturePopup.label) : ''"
      :subtitle="naturePopup ? tx('{count} customer(s) — Total: {fmt}', { count: naturePopup.count, fmt: fmt(naturePopup.total_sales) }) : ''" @close="naturePopup = null">
      <div v-if="naturePopup" class="tw nomax">
        <table class="sn">
          <thead>
            <tr>
              <th>#</th>
              <th>{{ tx('Customer Name') }}</th>
              <th class="num">{{ tx('Loan Amount') }}</th>
              <th class="num">{{ tx('% of Total') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(customer, i) in naturePopup.customers" :key="customer.name">
              <td>{{ i + 1 }}</td>
              <td class="name-cell">{{ customer.name }}</td>
              <td class="num">{{ fmt(customer.sales) }}</td>
              <td class="num">
                <span class="rp-share">
                  <span class="rp-bar"><i :style="{ width: `${customer.percentage}%` }"></i></span>
                  {{ customer.percentage }}%
                </span>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="tot">
              <td colspan="2">{{ tx('Total') }}</td>
              <td class="num">{{ fmt(naturePopup.total_sales) }}</td>
              <td class="num">{{ naturePopup.customers.reduce((s, c) => s + c.percentage, 0).toFixed(2) }}%</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { loadChart } from '@/Utils/loadChart.js'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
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

const running     = ref(false)
const exporting   = ref(false)
const result      = ref(null)
const rankPopup   = ref(null)
const naturePopup = ref(null)
const expanded    = ref(new Set())
const chartCanvas = ref(null)
let chartInstance = null

let Chart = null
async function ensureChart() {
  Chart ??= await loadChart()
}

// ── Render chart after result loads ──
watch(result, async (val) => {
  if (!val) { destroyChart(); return }
  await nextTick()
  await ensureChart()
  await nextTick()
  renderChart(val)
})

function destroyChart() {
  if (chartInstance) { chartInstance.destroy(); chartInstance = null }
}

// the chart follows a switch between the light and the dark theme
let stopThemeWatch = () => {}
onMounted(() => { stopThemeWatch = onThemeChange(() => { if (result.value && chartInstance) renderChart(result.value) }) })
onBeforeUnmount(() => stopThemeWatch())

// c = the colours of the ZAVERO tokens (zvChartColors.js)
function chartDefaults(c) {
  return {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { labels: { color: c.text, font: { size: 11 } } },
      tooltip: {
        callbacks: {
          label: ctx => ' ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 2 })
        }
      }
    },
    scales: {
      x: { ticks: { color: c.text, font: { size: 12 } }, grid: { color: c.grid } },
      y: {
        ticks: {
          color: c.text, font: { size: 12 },
          callback: v => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 })
        },
        grid: { color: c.grid }
      }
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
    // Top 20 horizontal bar
    const rows = [...data.rows].slice(0, 20)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: rows.map(r => r.label),
        datasets: [{
          label: props.metricFields[data.metric] || data.metric,
          data: rows.map(r => parseFloat(r.value) || 0),
          backgroundColor: rows.map((_, i) => withAlpha(col(i), 0.85)),
          borderColor: rows.map((_, i) => col(i)),
          borderWidth: 1,
          borderRadius: 4,
        }]
      },
      options: {
        ...chartDefaults(c),
        indexAxis: 'y',
        scales: horizontalScales(c),
        plugins: {
          ...chartDefaults(c).plugins,
          legend: { display: false },
        }
      }
    })

  } else if (data.type === 'matrix') {
    // Stacked bar: rows = dim1, stacks = dim2 columns
    const labels = data.rows.map(r => r.label)
    const datasets = (data.columns || []).map((column, i) => ({
      label: column,
      data: data.rows.map(r => r[column] || 0),
      backgroundColor: withAlpha(col(i), 0.8),
      borderColor: col(i),
      borderWidth: 1,
      borderRadius: 2,
    }))
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels, datasets },
      options: {
        ...chartDefaults(c),
        scales: {
          x: { stacked: true, ticks: { color: c.text, font: { size: 12 } }, grid: { color: c.grid } },
          y: { stacked: true, ticks: { color: c.text, font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US') }, grid: { color: c.grid } }
        }
      }
    })

  } else if (data.type === 'trend') {
    const labels = data.rows.map(r => r.period)
    const values = data.rows.map(r => parseFloat(r.value) || 0)
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: {
        labels,
        datasets: [{
          label: props.metricFields[data.metric] || data.metric,
          data: values,
          borderColor: c.tone.blue,
          backgroundColor: withAlpha(c.tone.blue, 0.1),
          pointBackgroundColor: c.tone.blue,
          pointBorderColor: c.card,
          pointRadius: 5,
          pointHoverRadius: 7,
          fill: true,
          tension: 0.3,
        }]
      },
      options: chartDefaults(c)
    })

  } else if (data.type === 'two_factors_trend') {
    // One line per parent row
    const labels = data.periods || []
    const datasets = (data.rows || []).map((row, i) => ({
      label: row.label,
      data: labels.map(p => row.cells[p]?.value || 0),
      borderColor: col(i),
      backgroundColor: withAlpha(col(i), 0.08),
      pointBackgroundColor: col(i),
      pointBorderColor: c.card,
      pointRadius: 4,
      fill: false,
      tension: 0.3,
    }))
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: { labels, datasets },
      options: chartDefaults(c)
    })

  } else if (data.type === 'period_comparison') {
    const rows = data.rows || []
    const labels = rows.map(r => r.label)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label: tx('Period 1 ({from} → {to})', { from: data.period1.from, to: data.period1.to }),
            data: rows.map(r => parseFloat(r.period1) || 0),
            backgroundColor: withAlpha(c.tone.blue, 0.8),
            borderColor: c.tone.blue,
            borderWidth: 1,
            borderRadius: 3,
          },
          {
            label: tx('Period 2 ({from} → {to})', { from: data.period2.from, to: data.period2.to }),
            data: rows.map(r => parseFloat(r.period2) || 0),
            backgroundColor: withAlpha(c.tone.green, 0.8),
            borderColor: c.tone.green,
            borderWidth: 1,
            borderRadius: 3,
          }
        ]
      },
      options: chartDefaults(c)
    })

  } else if (data.type === 'customer_nature') {
    const cats = Object.values(data.categories || {})
    // each nature in the tone of its card (NATURE_TONE below); an unknown one in the text colour
    const natureColour = (label) => c.tone[natureBg(label).slice('tone-'.length)] ?? c.text
    chartInstance = new Chart(ctx, {
      type: 'doughnut',
      data: {
        labels: cats.map(c => natureLabel(c.label)),
        datasets: [{
          data: cats.map(c => c.count),
          backgroundColor: cats.map(cat => withAlpha(natureColour(cat.label), 0.85)),
          borderColor: cats.map(cat => natureColour(cat.label)),
          borderWidth: 2,
          hoverOffset: 8,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'right', labels: { color: c.text, font: { size: 11 }, padding: 16 } },
          tooltip: {
            callbacks: {
              label: ctx => ` ${ctx.label}: ${ctx.raw} customers`
            }
          }
        }
      }
    })
  }
}

// ── For ranking: exclude branch and non-product fields from "Rank By" selector
const RANK_EXCLUDED = ['branch', 'loan_disbursement_date', 'installment_interval', 'age_range', 'gender', 'ab_segment']
const rankByFields = computed(() =>
  Object.fromEntries(Object.entries(props.dimensionFields).filter(([k]) => !RANK_EXCLUDED.includes(k)))
)

const defaultDim1    = Object.keys(props.dimensionFields)[0] ?? 'branch'
const defaultRankDim = computed(() => Object.keys(rankByFields.value)[0] ?? 'product_category')

const params = ref({
  report_type:  '',
  date_from:    '',
  date_to:      '',
  period:       'monthly',
  metric:       Object.keys(props.metricFields)[0] ?? 'loan_amount',
  dimension1:   defaultDim1,
  dimension2:   Object.keys(props.dimensionFields)[1] ?? 'product_category',
  compare_from: '',
  compare_to:   '',
})

// Auto-switch dimension1 when user selects ranking report type
watch(() => params.value.report_type, (newType) => {
  if (newType === 'ranking') {
    params.value.dimension1 = defaultRankDim.value
  } else if (params.value.dimension1 === defaultRankDim.value) {
    params.value.dimension1 = defaultDim1
  }
})

// ── Context-sensitive UI ──
const showPeriodSelector = computed(() =>
  ['trend', 'two_factors_trend'].includes(params.value.report_type)
)
const showDimension1 = computed(() =>
  ['single_dimension', 'matrix', 'ranking', 'period_comparison', 'two_factors_trend'].includes(params.value.report_type)
)
const showDimension2 = computed(() =>
  ['matrix', 'two_factors_trend'].includes(params.value.report_type)
)
const dimension1Label = computed(() => {
  const map = {
    matrix:            tx('Dimension 1 (Rows)'),
    two_factors_trend: tx('Factor 1 (Parent Rows)'),
    ranking:           tx('Rank By (Product/Category/Item)'),
  }
  return map[params.value.report_type] ?? 'Dimension'
})
const dimension2Label = computed(() => {
  const map = {
    matrix:            tx('Dimension 2 (Columns)'),
    two_factors_trend: tx('Factor 2 (Sub Rows)'),
  }
  return map[params.value.report_type] ?? tx('Dimension 2')
})

const resultTitle = computed(() => {
  const rt = props.reportTypes.find(r => r.key === params.value.report_type)
  return rt ? rt.label : tx('Report Results')
})

// ── Run report ──
async function runReport() {
  running.value = true
  result.value  = null
  expanded.value = new Set()
  try {
    const { data } = await axios.post(
      route('company.sales.store-report', { company: props.company.id }),
      params.value
    )
    result.value = data
  } catch (e) {
    console.error(e)
  } finally {
    running.value = false
  }
}

// ── Export to Excel ──
async function exportToExcel() {
  exporting.value = true
  try {
    const url = route('company.sales.export-report', { company: props.company.id })
    const qs  = new URLSearchParams()
    Object.entries(params.value).forEach(([k, v]) => { if (v !== '' && v !== null && v !== undefined) qs.append(k, v) })
    const response = await axios.get(`${url}?${qs.toString()}`, { responseType: 'blob' })
    const blob = new Blob([response.data], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    })
    const urlObj = URL.createObjectURL(blob)
    const link   = document.createElement('a')
    link.href     = urlObj
    const rt      = props.reportTypes.find(r => r.key === params.value.report_type)
    link.download = `${props.company.name}_${rt?.label ?? 'report'}_${params.value.date_from}_${params.value.date_to}.xlsx`
    link.click()
    URL.revokeObjectURL(urlObj)
  } catch (e) {
    console.error(e)
  } finally {
    exporting.value = false
  }
}

// ── Customer Nature popup ──
function openNaturePopup(cat) {
  naturePopup.value = cat
}

// ── Ranking popup ──
function openRankPopup(branch, rank, rankData) {
  rankPopup.value = {
    branch,
    rank,
    count:    rankData.count,
    products: rankData.products,
    total:    rankData.total,
  }
}

// ── Two factors expand/collapse ──
function toggleExpand(label) {
  const s = new Set(expanded.value)
  s.has(label) ? s.delete(label) : s.add(label)
  expanded.value = s
}

// ── Helpers ──
function fmt(val) {
  const n = parseFloat(val) || 0
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function getShare(value, rows) {
  const total = rows.reduce((s, r) => s + parseFloat(r.value || 0), 0)
  return total > 0 ? (parseFloat(value) / total) * 100 : 0
}

function getTrendChange(rows, i) {
  const prev = parseFloat(rows[i - 1]?.value || 0)
  const curr = parseFloat(rows[i]?.value || 0)
  if (prev === 0) return null
  return parseFloat(((curr - prev) / prev * 100).toFixed(2))
}

// the ZAVERO tone of each customer nature: its card, its text and its slice of the chart; an unknown one has none
const NATURE_TONE = { new: 'tone-blue', repeating: 'tone-green', active: 'tone-cyan', stop: 'tone-amber', dead: 'tone-red', stop_reactivated: 'tone-violet' }
function natureBg(label) {
  return NATURE_TONE[label] || ''
}
function natureText(label) {
  return NATURE_TONE[label] || ''
}
function natureLabel(label) {
  const map = { new: tx('New Customers'), repeating: 'Repeating', active: tx('Active (3+ yrs)'), stop: 'Stop', dead: 'Dead', stop_reactivated: tx('Stop Reactivated') }
  return map[label] || label
}
</script>

<style scoped>
.rp-types {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 140px), 1fr));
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

.rp-head {
  justify-content: space-between;
}

.rp-canvas {
  position: relative;
  height: 380px;
}

.rp-tall {
  height: 400px;
}

.rp-share {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

/* the share of a row as a small bar */
.rp-bar {
  display: block;
  width: 64px;
  height: 6px;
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

.rp-th-sub {
  font-weight: 400;
  font-size: 11px;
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

/* the customer natures: a card in the tone of each */
.nat-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: var(--s3);
}

.nat-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, var(--tone, var(--faint)) 35%, var(--line));
  border-top: 4px solid var(--tone, var(--faint));
  border-radius: var(--r-md);
  background: color-mix(in srgb, var(--tone, var(--faint)) 8%, var(--card));
  color: var(--ink);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.nat-card:hover {
  background: color-mix(in srgb, var(--tone, var(--faint)) 14%, var(--card));
}

.nat-card b {
  font-size: 30px;
  line-height: 1.1;
}

.nat-label {
  color: color-mix(in srgb, var(--tone, var(--faint)) 72%, var(--ink));
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .04em;
  text-transform: uppercase;
}
</style>

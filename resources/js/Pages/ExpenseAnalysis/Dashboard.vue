<template>
  <Head :title="tx('Expense Dashboard')" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('Expenses') }}</p>
        <h2>{{ tx('Expense Dashboard') }}</h2>
        <p class="lead mb0">{{ company.name }}</p>
        <div class="row mt3 db-dates">
          <input v-model="dateFrom" type="date" :min="minDate" :max="maxDate" class="inp" :aria-label="tx('From')" />
          <span class="mute" aria-hidden="true">→</span>
          <input v-model="dateTo" type="date" :min="minDate" :max="maxDate" class="inp" :aria-label="tx('To')" />
          <button type="button" class="btn sm" @click="refreshAll">{{ tx('Apply') }}</button>
          <span v-if="loading" class="mute small">{{ tx('Loading...') }}</span>
        </div>
      </div>
      <div class="actions">
        <span class="btn" aria-current="page">{{ tx('Dashboard') }}</span>
        <a :href="`/companies/${company.id}/expenses`" class="btn btn-line">{{ tx('↑ Upload') }}</a>
        <a :href="`/companies/${company.id}/expenses/reports`" class="btn btn-line">{{ tx('Full Reports') }}</a>
        <a :href="`/companies/${company.id}/expenses/breakeven`" class="btn btn-amber">{{ tx('📊 Breakeven') }}</a>
        <a :href="`/companies/${company.id}/profitability`" class="btn btn-line">{{ tx('Profitability') }}</a>
        <a :href="`/companies/${company.id}/sales`" class="btn btn-line">{{ tx('Sales Dashboard') }}</a>
        <a :href="`/companies/${company.id}/financial-statements`" class="btn btn-line">{{ tx('Financial Statements') }}</a>
      </div>
    </div>

    <template v-if="!loading">

      <!-- the figures -->
      <div class="tiles db-kpis">
        <div class="tile"><span>{{ tx('Total Expenses') }}</span><b>{{ fmt(kpis.total_expense) }}</b></div>
        <div class="tile"><span>{{ tx('Total Revenue') }}</span><b>{{ fmt(kpis.total_revenue) }}</b></div>
        <div class="tile" :class="kpis.expense_to_rev > 80 ? 'bad' : kpis.expense_to_rev > 60 ? 'warn' : 'ok'"><span>{{ tx('Expense / Revenue') }}</span><b>{{ kpis.expense_to_rev }}%</b></div>
        <div class="tile"><span>{{ tx('Avg Monthly') }}</span><b>{{ fmt(kpis.avg_monthly) }}</b></div>
        <div class="tile"><span>{{ tx('Categories') }}</span><b>{{ kpis.category_count }}</b></div>
        <div class="tile"><span>{{ tx('Expense Items') }}</span><b>{{ kpis.item_count }}</b></div>
      </div>

      <!-- the monthly trend and its growth -->
      <section class="chart">
        <div class="chart-head">
          <div class="chart-title">{{ tx('Monthly Expense Trend') }}</div>
          <div class="chart-leg">
            <span><i class="db-k1"></i>{{ tx('Total Expense') }}</span>
            <span><i class="dash db-k3"></i>{{ tx('MoM Growth %') }}</span>
          </div>
        </div>
        <div class="db-canvas"><canvas ref="trendChartCanvas"></canvas></div>
      </section>

      <!-- the category breakdown -->
      <section class="card">
        <div class="row db-head">
          <h3 class="mb0">{{ tx('Category Breakdown') }}</h3>
          <div class="seg" role="group" :aria-label="tx('Category breakdown view')">
            <button type="button" class="btn sm" :class="{ 'btn-line': breakdownTab !== 'chart' }" :aria-pressed="String(breakdownTab === 'chart')" @click="onBreakdownTabChange('chart')">{{ tx('Chart') }}</button>
            <button type="button" class="btn sm" :class="{ 'btn-line': breakdownTab !== 'table' }" :aria-pressed="String(breakdownTab === 'table')" @click="breakdownTab = 'table'">{{ tx('Table') }}</button>
          </div>
        </div>

        <div v-if="breakdownTab === 'chart'" class="db-donut mt3">
          <canvas id="breakdown-donut-chart"></canvas>
        </div>

        <div v-else class="tw nomax mt3 db-cats">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Category') }}</th>
                <th class="num">{{ tx('Total') }}</th>
                <th class="num">{{ tx('% Share') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(cat, i) in categoryBreakdown" :key="cat.category">
                <td class="name-cell"><i class="db-dot" :class="seriesClass(i)" aria-hidden="true"></i>{{ cat.category }}</td>
                <td class="num">{{ fmt(cat.total) }}</td>
                <td class="num">{{ cat.pct }}%</td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="tot">
                <td>{{ tx('Total') }}</td>
                <td class="num">{{ fmt(kpis.total_expense) }}</td>
                <td class="num">100%</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <!-- the top expense items -->
      <section class="card">
        <h3>{{ tx('Top 10 Expense Items') }}</h3>
        <ol class="db-items">
          <li v-for="item in topItems" :key="item.item">
            <span class="db-item-name"><span class="mute small">{{ item.category }}</span><span>{{ item.item }}</span></span>
            <span class="db-bar" aria-hidden="true"><span :style="{ width: Math.max(item.pct, 1) + '%' }"></span></span>
            <span class="db-item-fig"><span>{{ fmt(item.total) }}</span><span class="mute">{{ item.pct }}%</span></span>
          </li>
        </ol>
      </section>

      <!-- min / avg / max per category -->
      <section class="card">
        <h3>{{ tx('Min / Avg / Max per Category') }}</h3>
        <div class="tw nomax db-stats">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Category') }}</th>
                <th class="num">{{ tx('Total') }}</th>
                <th class="num">{{ tx('Min') }}</th>
                <th class="num">{{ tx('Avg') }}</th>
                <th class="num">{{ tx('Max') }}</th>
                <th>{{ tx('Distribution') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="s in statsPerCategory" :key="s.category">
                <td class="name-cell">{{ s.category }}</td>
                <td class="num">{{ fmt(s.total) }}</td>
                <td class="num pos">{{ fmt(s.min) }}</td>
                <td class="num"><strong>{{ fmt(s.avg) }}</strong></td>
                <td class="num neg">{{ fmt(s.max) }}</td>
                <td>
                  <span class="db-range" aria-hidden="true">
                    <span class="db-range-span" :style="{ left: minPct(s) + '%', width: rangePct(s) + '%' }"></span>
                    <span class="db-range-avg" :style="{ left: avgPct(s) + '%' }"></span>
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- the insights -->
      <template v-if="insights.length > 0">
        <p class="eyebrow">{{ tx('Auto Insights & Alerts') }}</p>
        <div class="db-insights">
          <div v-for="(insight, i) in insights" :key="i" class="note db-insight"
            :class="{ ok: insight.type === 'positive', bad: insight.type === 'danger', info: !['positive', 'warning', 'danger'].includes(insight.type) }">
            <span class="db-icon" aria-hidden="true">{{ insight.icon }}</span>
            <div>
              <strong>{{ tx(insight.title) }}</strong>
              <p class="mb0 mt1">{{ insight.body }}</p>
            </div>
          </div>
        </div>
      </template>

      <!-- the analyst notes -->
      <p class="eyebrow">{{ tx('Analyst Notes') }}</p>
      <section class="card">
        <p class="mute small">{{ tx('Saved per date range — {dateFrom} → {dateTo}', { dateFrom: dateFrom, dateTo: dateTo }) }}</p>

        <div v-for="(n, i) in notes" :key="n.id ?? i" class="db-note">
          <div class="row db-head">
            <div class="row gap2">
              <span class="db-avatar" aria-hidden="true">{{ (n.author ?? 'U').charAt(0).toUpperCase() }}</span>
              <div>
                <strong class="db-author">{{ n.author }}</strong>
                <span class="mute small">{{ n.updated_at ? new Date(n.updated_at).toLocaleDateString('en-GB', {day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}) : '' }}</span>
              </div>
            </div>
            <div class="row gap2">
              <button type="button" class="btn btn-line sm" @click="startEdit(n)">{{ tx('Edit') }}</button>
              <button type="button" class="btn btn-line sm dng" @click="deleteNote(n.id)">{{ tx('Delete') }}</button>
            </div>
          </div>
          <div class="prose-dark mt2" v-html="cleanHtml(n.note)"></div>
        </div>
        <p v-if="notes.length === 0" class="mute small">{{ tx('No notes saved for this date range yet. Write one below.') }}</p>

        <!-- the editor: a new note, or the note being edited -->
        <div class="db-editor">
          <div class="row db-ed-head">
            <strong class="small">{{ editingNoteId ? tx('✏️ Editing Note') : tx('+ New Note') }}</strong>
            <button v-if="editingNoteId" type="button" class="btn btn-line sm" @click="cancelEdit">{{ tx('Cancel') }}</button>
          </div>

          <div class="ed-bar" role="toolbar" :aria-label="tx('Text format')">
            <div class="ed-grp">
              <button type="button" class="ed-btn" :title="tx('Bold')" :aria-label="tx('Bold')" @click="editorCmd('bold')"><b>{{ tx('B') }}</b></button>
              <button type="button" class="ed-btn" :title="tx('Italic')" :aria-label="tx('Italic')" @click="editorCmd('italic')"><i>{{ tx('I') }}</i></button>
              <button type="button" class="ed-btn" :title="tx('Underline')" :aria-label="tx('Underline')" @click="editorCmd('underline')"><u>{{ tx('U') }}</u></button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn wide" :title="tx('Heading 1')" :aria-label="tx('Heading 1')" @click="editorCmd('h1')">{{ tx('H1') }}</button>
              <button type="button" class="ed-btn wide" :title="tx('Heading 2')" :aria-label="tx('Heading 2')" @click="editorCmd('h2')">{{ tx('H2') }}</button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn" :title="tx('Bullet List')" :aria-label="tx('Bullet List')" @click="editorCmd('insertUnorderedList')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
              </button>
              <button type="button" class="ed-btn" :title="tx('Numbered List')" :aria-label="tx('Numbered List')" @click="editorCmd('insertOrderedList')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h10M3 8h.01M3 12h.01M3 16h.01"/></svg>
              </button>
            </div>
            <div class="ed-grp">
              <!-- each swatch shows the colour the highlight writes into the note (noteEditorStyles.js) -->
              <button v-for="h in NOTE_HIGHLIGHTS" :key="h.name" type="button" class="ed-sw" :style="{ '--hl': h.colour }"
                :title="tx('Highlight {name}', { name: h.name })" :aria-label="tx('Highlight {name}', { name: h.name })" @click="editorCmd('highlight', h.colour)"></button>
              <button type="button" class="ed-sw none" :title="tx('Remove Highlight')" :aria-label="tx('Remove Highlight')" @click="editorCmd('removeHighlight')">✕</button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn" :title="tx('Undo')" :aria-label="tx('Undo')" @click="editorCmd('undo')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
              </button>
              <button type="button" class="ed-btn" :title="tx('Redo')" :aria-label="tx('Redo')" @click="editorCmd('redo')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a8 8 0 00-8 8v2M21 10l-6 6m6-6l-6-6"/></svg>
              </button>
            </div>
          </div>

          <div
            id="exp-rich-editor"
            ref="editorEl"
            contenteditable="true"
            role="textbox"
            aria-multiline="true"
            :aria-label="tx('Note')"
            class="editor-area"
            :data-placeholder="'Write your analysis, observations or action items for this period...'"
            @input="onEditorInput"
          ></div>

          <div class="row db-head mt3">
            <span class="mute small">{{ tx('Rich text — supports bold, lists, highlights') }}</span>
            <div class="row gap2">
              <span v-if="noteSaved" class="small pos">{{ tx('✓ Note saved') }}</span>
              <button type="button" class="btn" :disabled="savingNote" @click="saveNote">{{ savingNote ? tx('Saving...') : (editingNoteId ? tx('Update Note') : tx('Save Note')) }}</button>
            </div>
          </div>
        </div>
      </section>

    </template>

  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { ref, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { loadChart } from '@/Utils/loadChart.js'
import { chartColours, seriesColour, withAlpha, shade, onThemeChange } from '@/Utils/zvChartColors.js'
import { NOTE_HIGHLIGHTS } from '@/Utils/noteEditorStyles.js'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:     Object,
  defaultFrom: String,
  defaultTo:   String,
  minDate:     String,
  maxDate:     String,
})

const dateFrom      = ref(props.defaultFrom)
const dateTo        = ref(props.defaultTo)
const loading       = ref(true)
const insights      = ref([])
const notes         = ref([])
const savingNote    = ref(false)
const noteSaved     = ref(false)
const editingNoteId = ref(null)
const editorEl      = ref(null)

const kpis              = ref({ total_expense: 0, total_revenue: 0, expense_to_rev: 0, category_count: 0, item_count: 0, avg_monthly: 0 })
const categoryBreakdown = ref([])
const monthlyTrend      = ref([])
const topItems          = ref([])
const statsPerCategory  = ref([])
const breakdownTab      = ref('chart')

// ── Canvas refs ──
const trendChartCanvas = ref(null)

// ── Chart.js instances ──
let Chart         = null
let trendChart    = null
let donutChart    = null
let trendRows     = []

// ── Colours: the charts read the colours of the ZAVERO tokens each time they draw (zvChartColors.js) ──
// a see-through copy of a colour
const alpha = withAlpha
// a lighter and a darker shade, for the gradient of the biggest slice of the donut
const lighten = (colour, amt) => shade(colour, amt)
const darken = (colour, amt) => shade(colour, -amt)
// the dot of a category in the table, in the colour of its slice (series colours --c1..--c8)
const seriesClass = (i) => `sc${(i % 15) + 1}`

function compactNum(n) {
  if (n >= 1e9) return (n/1e9).toFixed(1) + 'B'
  if (n >= 1e6) return (n/1e6).toFixed(1) + 'M'
  if (n >= 1e3) return (n/1e3).toFixed(0) + 'K'
  return n.toFixed(0)
}

async function ensureChart() {
  Chart ??= await loadChart()
}

function destroyAllCharts() {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  if (donutChart) { donutChart.destroy(); donutChart = null }
}

// the charts follow a switch between the light and the dark theme
let stopThemeWatch = () => {}
onMounted(() => {
  stopThemeWatch = onThemeChange(() => {
    if (!trendChart && !donutChart) return
    renderTrendChart(trendRows)
    renderDonutChart()
  })
})
onBeforeUnmount(() => stopThemeWatch())

// ── TREND CHART — IDENTICAL to Sales Dashboard renderTrendChart ──
function renderTrendChart(rows) {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  const canvas = trendChartCanvas.value
  if (!canvas || !rows.length) return
  const ctx = canvas.getContext('2d')
  const c = chartColours()

  const labels = rows.map(r => r.period ?? r.month)
  const values = rows.map(r => r.value ?? r.expense)
  const growthRates = rows.map((r, i) => {
    if (i === 0) return null
    const curr = r.value ?? r.expense
    const prev = (rows[i-1].value ?? rows[i-1].expense)
    return prev > 0 ? parseFloat(((curr - prev)/prev*100).toFixed(1)) : null
  })

  trendChart = new Chart(ctx, {
    data: {
      labels,
      datasets: [
        {
          type: 'line',
          label: tx('Total Expense'),
          data: values,
          borderColor: c.tone.blue,
          backgroundColor: alpha(c.tone.blue, 0.08),
          pointBackgroundColor: c.tone.blue,
          pointBorderColor: c.card,
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: true,
          tension: 0.4,
          yAxisID: 'y',
        },
        {
          type: 'line',
          label: tx('MoM Growth %'),
          data: growthRates,
          borderColor: c.tone.green,
          backgroundColor: 'transparent',
          pointBackgroundColor: c.tone.green,
          pointBorderColor: c.card,
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: false,
          tension: 0.4,
          borderDash: [5, 3],
          yAxisID: 'y2',
          spanGaps: true,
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
            label: ctx => {
              if (ctx.datasetIndex === 0) return ' Total Expense: ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
              return ctx.raw !== null ? ` MoM Growth: ${ctx.raw}%` : ''
            }
          }
        }
      },
      scales: {
        x:  { ticks: { color: c.text, font: { size: 10 } }, grid: { color: c.grid } },
        y:  { position: 'left',  ticks: { color: c.text, font: { size: 10 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: c.grid } },
        y2: { position: 'right', ticks: { color: c.tone.green, font: { size: 10 }, callback: v => v + '%' }, grid: { drawOnChartArea: false } },
      }
    }
  })
}

// ── DONUT CHART — IDENTICAL to Sales Dashboard renderSingleBreakdownChart ──
let chartTimer = null
onBeforeUnmount(() => { if (chartTimer) clearTimeout(chartTimer) })

function renderDonutChart() {
  if (donutChart) { donutChart.destroy(); donutChart = null }
  const canvas = document.getElementById('breakdown-donut-chart')
  if (!canvas) return

  const ctx  = canvas.getContext('2d')
  const rows = categoryBreakdown.value.slice(0, 12)
  const total = rows.reduce((s, r) => s + r.total, 0)
  const c = chartColours()
  const col = (i) => seriesColour(c, i)

  // Build colors — dominant slice gets gradient for 3D feel
  const backgroundColors = rows.map((_, i) => {
    const baseColor = col(i)
    if (i === 0) {
      const grad = ctx.createLinearGradient(-150, -150, 150, 150)
      grad.addColorStop(0, lighten(baseColor, 0.35))
      grad.addColorStop(0.45, baseColor)
      grad.addColorStop(1, darken(baseColor, 0.25))
      return grad
    }
    return alpha(baseColor, 0.85)
  })

  donutChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: rows.map(r => r.category),
      datasets: [{
        data: rows.map(r => r.total),
        backgroundColor: backgroundColors,
        borderColor: rows.map((_, i) => col(i)),
        borderWidth: 1.5,
        hoverOffset: 12,
        hoverBorderWidth: 2,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '60%',
      plugins: {
        legend: {
          position: 'right',
          labels: {
            color: c.ink,
            font: { size: 11 },
            padding: 10,
            usePointStyle: true,
            pointStyleWidth: 10,
            generateLabels: (chart) => {
              return chart.data.labels.map((label, i) => {
                const val = chart.data.datasets[0].data[i]
                const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0
                return {
                  text: `${label}  ${pct}%`,
                  fillStyle: col(i),
                  strokeStyle: col(i),
                  fontColor: c.ink,
                  pointStyle: 'rect',
                  index: i,
                }
              })
            }
          }
        },
        tooltip: {
          callbacks: {
            label: ctx => {
              const val = ctx.raw
              const pct = total > 0 ? ((val/total)*100).toFixed(1) : 0
              return ` ${ctx.label}: ${Number(val).toLocaleString('en-US', { maximumFractionDigits: 0 })} (${pct}%)`
            }
          }
        }
      },
      animation: { animateRotate: true, animateScale: true, duration: 700, easing: 'easeOutQuart' }
    },
    plugins: [{
      id: 'centerText',
      afterDraw(chart) {
        const { ctx, chartArea } = chart
        if (!chartArea) return
        const cx = (chartArea.left + chartArea.right) / 2
        const cy = (chartArea.top + chartArea.bottom) / 2
        ctx.save()
        ctx.font = 'bold 10px sans-serif'
        ctx.fillStyle = c.text
        ctx.textAlign = 'center'
        ctx.textBaseline = 'middle'
        ctx.fillText('TOTAL', cx, cy - 9)
        ctx.font = 'bold 13px sans-serif'
        ctx.fillStyle = c.ink
        ctx.fillText(compactNum(total), cx, cy + 8)
        ctx.restore()
      }
    }]
  })
}

// When user switches breakdown back to chart tab
function onBreakdownTabChange(tab) {
  breakdownTab.value = tab
  if (tab === 'chart') {
    nextTick(() => {
      setTimeout(() => renderDonutChart(), 50)
    })
  }
}

async function loadData() {
  loading.value = true
  destroyAllCharts()
  try {
    const res = await axios.get(`/companies/${props.company.id}/expenses/dashboard-data`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    kpis.value              = res.data.kpis
    categoryBreakdown.value = res.data.category_breakdown
    monthlyTrend.value      = res.data.monthly_trend
    topItems.value          = res.data.top_items
    statsPerCategory.value  = res.data.stats_per_category

    loading.value = false
    await nextTick()
    await ensureChart()
    await nextTick()
    // Same pattern as Sales Dashboard
    trendRows = res.data.monthly_trend || []
    chartTimer = setTimeout(() => {
      renderTrendChart(trendRows)
      renderDonutChart()
    }, 100)
  } catch (e) {
    console.error(e)
    loading.value = false
  }
}

async function loadInsights() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/expenses/insights`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    insights.value = res.data.insights || []
  } catch(e) { console.error(e) }
}

async function loadNotes() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/expenses/notes`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    notes.value = res.data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => {
    if (editorEl.value) { editorEl.value.innerHTML = cleanHtml(n.note); editorEl.value.focus() }
    setTimeout(() => editorEl.value?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100)
  })
}

function cancelEdit() {
  editingNoteId.value = null
  if (editorEl.value) editorEl.value.innerHTML = ''
}

async function deleteNote(id) {
  if (!confirm(tx('Delete this note?'))) return
  try {
    await axios.delete(`/companies/${props.company.id}/expenses/notes/${id}`)
    await loadNotes()
  } catch(e) { console.error(e) }
}

async function saveNote() {
  const html = editorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true; noteSaved.value = false
  try {
    if (editingNoteId.value) {
      await axios.put(`/companies/${props.company.id}/expenses/notes/${editingNoteId.value}`, { note: html })
    } else {
      await axios.post(`/companies/${props.company.id}/expenses/notes`, { date_from: dateFrom.value, date_to: dateTo.value, note: html })
    }
    noteSaved.value = true; editingNoteId.value = null
    if (editorEl.value) editorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => { noteSaved.value = false }, 3000)
  } catch(e) { console.error(e) } finally { savingNote.value = false }
}

function onEditorInput() {}

function editorCmd(cmd, value = null) {
  const el = editorEl.value; if (!el) return; el.focus()
  if (cmd === 'h1') { document.execCommand('formatBlock', false, 'h1') }
  else if (cmd === 'h2') { document.execCommand('formatBlock', false, 'h2') }
  else if (cmd === 'highlight') { document.execCommand('hiliteColor', false, value) }
  else if (cmd === 'removeHighlight') { document.execCommand('hiliteColor', false, 'transparent') }
  else { document.execCommand(cmd, false, value) }
}

// Reload everything for the chosen dates: the figures, the insights AND the notes.
// (Used when the page opens and by the Apply button, so no part is left on the old period.)
async function refreshAll() {
  await loadData()
  await loadInsights()
  await loadNotes()
}

onMounted(refreshAll)

// ── MIN/AVG/MAX BAR HELPERS ──
function minPct(s) { return 0 }
function avgPct(s) {
  if (s.max === s.min) return 50
  return ((s.avg - s.min) / (s.max - s.min)) * 100
}
function rangePct(s) { return 100 }

function fmt(val) {
  if (!val && val !== 0) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>
<style scoped>
.db-dates .inp {
  width: 150px;
}

.db-head {
  justify-content: space-between;
}

/* the expense / revenue tile in its state: green up to 60%, amber up to 80%, red above
   (stronger than the tile colours by position, so the whole tile takes the state) */
.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.warn { --tc: var(--k2); }
.tiles > .tile.warn > b { color: var(--amber-ink); }
.tiles > .tile.bad { --tc: var(--red); }
.tiles > .tile.bad > b { color: var(--red-ink); }

.db-canvas {
  position: relative;
  height: 280px;
}

/* large numbers: three tiles to a row, so a number is not broken over two lines */
.db-kpis {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
}

.db-k1 { color: var(--k1); }
.db-k3 { color: var(--k3); }

.db-donut {
  position: relative;
  height: 300px;
}

/* the dot of a category, in the colour of its slice */
.db-dot {
  display: inline-block;
  width: 10px;
  height: 10px;
  margin-inline-end: 8px;
  border-radius: 50%;
  background: currentColor;
  vertical-align: baseline;
}

.db-dot.sc1 { color: var(--c1); }
.db-dot.sc2 { color: var(--c2); }
.db-dot.sc3 { color: var(--c3); }
.db-dot.sc4 { color: var(--c4); }
.db-dot.sc5 { color: var(--c5); }
.db-dot.sc6 { color: var(--c6); }
.db-dot.sc7 { color: var(--c7); }
.db-dot.sc8 { color: var(--c8); }
.db-dot.sc9 { color: var(--c9); }
.db-dot.sc10 { color: var(--c10); }
.db-dot.sc11 { color: var(--c11); }
.db-dot.sc12 { color: var(--c12); }
.db-dot.sc13 { color: var(--c13); }
.db-dot.sc14 { color: var(--c14); }
.db-dot.sc15 { color: var(--c15); }

/* the top items, each with a bar as long as its share */
.db-items {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.db-items > li {
  display: grid;
  grid-template-columns: minmax(0, 180px) minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--s3);
}

.db-item-name {
  display: flex;
  flex-direction: column;
  min-width: 0;
  font-size: 13px;
  text-align: end;
}

.db-item-name > span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.db-bar {
  display: block;
  height: 14px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--surface-3);
}

.db-bar > span {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: linear-gradient(90deg, var(--sec-btn), var(--sec-2));
}

.db-item-fig {
  display: flex;
  justify-content: flex-end;
  gap: 6px;
  font-size: 12.5px;
  white-space: nowrap;
}

/* min / avg / max: the range of a category and its average */
.db-range {
  position: relative;
  display: block;
  min-width: 120px;
  height: 14px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--surface-3);
}

.db-range-span {
  position: absolute;
  top: 0;
  height: 100%;
  border-radius: 99px;
  background: color-mix(in srgb, var(--blue) 35%, transparent);
}

.db-range-avg {
  position: absolute;
  top: 0;
  width: 4px;
  height: 100%;
  background: var(--blue);
}

.db-insights {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr));
  gap: var(--s3);
  margin-bottom: var(--s4);
}

.db-insight {
  display: flex;
  gap: var(--s3);
  margin-bottom: 0;
}

.db-icon {
  flex: none;
  font-size: 22px;
  line-height: 1;
}

/* the saved notes */
.db-note {
  padding: var(--s3) 0;
  border-bottom: 1px solid var(--line);
}

.db-avatar {
  display: grid;
  flex: none;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--sec-btn);
  color: white;
  font-size: 12px;
  font-weight: 700;
}

.db-author {
  display: block;
  font-size: 13.5px;
}

/* the editor under the notes */
.db-editor {
  margin-top: var(--s4);
}

.db-ed-head {
  gap: var(--s3);
  margin-bottom: var(--s2);
}

.ed-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 0;
  padding: 6px 8px;
  border: 1.5px solid var(--line-2);
  border-bottom: 0;
  border-radius: var(--r-sm) var(--r-sm) 0 0;
  background: var(--surface-2);
}

.ed-grp {
  display: flex;
  align-items: center;
  gap: 2px;
  padding: 0 8px;
  border-inline-end: 1px solid var(--line-2);
}

.ed-grp:first-child {
  padding-inline-start: 0;
}

.ed-grp:last-child {
  border-inline-end: 0;
}

.ed-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  min-width: 28px;
  height: 28px;
  padding: 0 4px;
  border: 0;
  border-radius: 6px;
  background: transparent;
  color: var(--mute);
  font: inherit;
  font-size: 13px;
  cursor: pointer;
}

.ed-btn.wide {
  padding: 0 8px;
  font-size: 12px;
}

.ed-btn svg {
  width: 16px;
  height: 16px;
}

.ed-btn:hover {
  background: var(--surface-3);
  color: var(--ink);
}

/* a highlight swatch, in the colour the highlight writes into the note */
.ed-sw {
  width: 20px;
  height: 20px;
  margin: 0 2px;
  border: 1px solid var(--line-2);
  border-radius: 5px;
  background: var(--hl);
  cursor: pointer;
}

.ed-sw:hover {
  transform: scale(1.1);
}

.ed-sw.none {
  display: inline-grid;
  place-items: center;
  background: var(--surface-3);
  color: var(--ink);
  font-size: 11px;
  line-height: 1;
}

.editor-area {
  min-height: 180px;
  padding: 12px 16px;
  border: 1.5px solid var(--line-2);
  border-radius: 0 0 var(--r-sm) var(--r-sm);
  background: var(--field);
  color: var(--ink);
  font-size: 13.5px;
  line-height: 1.6;
  outline: none;
}

.editor-area:focus {
  border-color: var(--blue);
}

.editor-area:empty::before {
  content: attr(data-placeholder);
  color: var(--faint);
  pointer-events: none;
}

/* the rich text of a saved note and of the editor (v-html content, so :deep) */
.prose-dark :deep(h1), .editor-area :deep(h1) { margin: 12px 0 6px; color: var(--ink); font-size: 1.4em; font-weight: 400; }
.prose-dark :deep(h2), .editor-area :deep(h2) { margin: 10px 0 4px; color: var(--ink); font-size: 1.2em; font-weight: 400; }
/* a heading inside a note is text, not a page heading: no ZAVERO heading bar */
.prose-dark :deep(h2)::before, .editor-area :deep(h2)::before { content: none; }
/* the ZAVERO cell is one line with "...": the text of a note's table wraps */
:is(.prose-dark, .editor-area) :deep(:is(td, th)) { max-width: none; overflow: visible; overflow-wrap: anywhere; white-space: normal; }
.prose-dark :deep(p), .editor-area :deep(p) { margin: 4px 0; }
.prose-dark :deep(ul), .editor-area :deep(ul) { margin: 6px 0; padding-inline-start: 1.5rem; list-style: disc; }
.prose-dark :deep(ol), .editor-area :deep(ol) { margin: 6px 0; padding-inline-start: 1.5rem; list-style: decimal; }
</style>

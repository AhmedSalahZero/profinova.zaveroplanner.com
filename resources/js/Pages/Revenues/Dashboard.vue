<template>
  <Head :title="tx('Revenues Dashboard — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <p class="eyebrow mt2">{{ tx('Revenues') }}</p>
        <h2>{{ tx('Revenues Dashboard') }}</h2>
        <p class="lead mb0">{{ tx('{name} — Revenue intelligence', { name: company.name }) }}</p>
        <div class="row mt3 db-dates">
          <input v-model="dateFrom" type="date" class="inp" :aria-label="tx('From')" @change="loadDashboard" />
          <span class="mute" aria-hidden="true">→</span>
          <input v-model="dateTo" type="date" class="inp" :aria-label="tx('To')" @change="loadDashboard" />
        </div>
      </div>
      <div class="actions">
        <Link :href="`/companies/${company.id}/revenues/reports`" class="btn">{{ tx('Full Reports') }}</Link>
        <Link :href="`/companies/${company.id}/sales`" class="btn btn-line">{{ tx('Sales Dashboard') }}</Link>
        <Link :href="`/companies/${company.id}/expenses`" class="btn btn-amber">{{ tx('Expenses') }}</Link>
        <Link :href="`/companies/${company.id}/revenues/upload`" class="btn btn-line">{{ tx('Upload Data') }}</Link>
      </div>
    </div>

    <p v-if="loading" class="note info">{{ tx('Loading dashboard data...') }}</p>

    <template v-else>

      <!-- the four types of revenue -->
      <p class="eyebrow">{{ tx('Revenue Breakdown by Type') }}</p>
      <div class="tiles">
        <div class="tile db-t1"><span>{{ tx('Interest Revenues') }}</span><b>{{ fmt(kpis.total_interest) }}</b><span>{{ tx('{v}% of total', { v: kpis.total_revenues > 0 ? ((kpis.total_interest / kpis.total_revenues) * 100).toFixed(1) : 0 }) }}</span></div>
        <div class="tile db-t4"><span>{{ tx('Admin Fees') }}</span><b>{{ fmt(kpis.total_admin_fees) }}</b><span>{{ tx('{v}% of total', { v: kpis.total_revenues > 0 ? ((kpis.total_admin_fees / kpis.total_revenues) * 100).toFixed(1) : 0 }) }}</span></div>
        <div class="tile db-t5"><span>{{ tx('Corridor Change') }}</span><b>{{ fmt(kpis.total_corridor) }}</b><span>{{ tx('{v}% of total', { v: kpis.total_revenues > 0 ? ((kpis.total_corridor / kpis.total_revenues) * 100).toFixed(1) : 0 }) }}</span></div>
        <div class="tile db-t6"><span>{{ tx('Other Revenues') }}</span><b>{{ fmt(kpis.total_other) }}</b><span>{{ tx('{v}% of total', { v: kpis.total_revenues > 0 ? ((kpis.total_other / kpis.total_revenues) * 100).toFixed(1) : 0 }) }}</span></div>
      </div>

      <!-- the period -->
      <p class="eyebrow">{{ tx('Period Performance') }}</p>
      <div class="tiles db-kpis">
        <div class="tile">
          <span>{{ tx('Last Month in Range · {current_month_label}', { current_month_label: kpis.current_month_label }) }}</span>
          <b>{{ fmt(kpis.current_month) }}</b>
          <span>{{ tx('Total Revenues') }}
            <span class="badge db-gr" :class="growthClass(kpis.current_month_gr)">{{ tx('{growthText} vs prior month', { growthText: growthText(kpis.current_month_gr) }) }}</span>
          </span>
        </div>
        <div class="tile">
          <span>{{ tx('Last 3 Months · {last_3_label}', { last_3_label: kpis.last_3_label }) }}</span>
          <b>{{ fmt(kpis.last_3_months) }}</b>
          <span>{{ tx('Total Revenues') }}
            <span class="badge db-gr" :class="growthClass(kpis.last_3_months_gr)">{{ tx('{growthText} vs prior 3M', { growthText: growthText(kpis.last_3_months_gr) }) }}</span>
          </span>
        </div>
        <div class="tile">
          <span>{{ tx('Year to Date · {ytd_label}', { ytd_label: kpis.ytd_label }) }}</span>
          <b>{{ fmt(kpis.ytd) }}</b>
          <span>{{ tx('Total Revenues') }}
            <span class="badge db-gr">{{ kpis.avg_monthly > 0 ? tx('{amount} / mo avg', { amount: fmt(kpis.avg_monthly) }) : '—' }}</span>
          </span>
        </div>
        <div class="tile"><span>{{ tx('Active Customers') }}</span><b>{{ kpis.active_customers?.toLocaleString() ?? '—' }}</b><span>{{ tx('Customers in period') }}</span></div>
        <div class="tile"><span>{{ tx('Revenue Streams') }}</span><b>{{ kpis.active_streams?.toLocaleString() ?? '—' }}</b><span>{{ tx('Active streams in period') }}</span></div>
        <div class="tile"><span>{{ tx('Best Revenue Month') }}</span><b class="t-sm">{{ kpis.best_month_label ?? '—' }}</b><span>{{ tx('{fmt} · Worst: {v}', { fmt: fmt(kpis.best_month_value), v: kpis.worst_month_label ?? '—' }) }}</span></div>
      </div>

      <!-- the monthly trend, stacked by type -->
      <section class="chart">
        <div class="chart-head">
          <div class="chart-title">{{ tx('Monthly Revenue Trend') }}</div>
          <div class="chart-leg">
            <span><i class="sq db-k1"></i>{{ tx('Interest') }}</span>
            <span><i class="sq db-k4"></i>{{ tx('Admin Fees') }}</span>
            <span><i class="sq db-k5"></i>{{ tx('Corridor') }}</span>
            <span><i class="sq db-k6"></i>{{ tx('Other') }}</span>
          </div>
        </div>
        <div class="db-canvas"><canvas ref="trendChartCanvas"></canvas></div>
      </section>

      <!-- the breakdowns -->
      <template v-if="breakdowns.length > 0">
        <p class="eyebrow">{{ tx('Revenue Breakdown Analysis') }}</p>
        <div class="dgrid">
          <section v-for="(bd, idx) in breakdowns" :key="bd.field" class="card">
            <div class="row db-head">
              <h3 class="mb0">{{ tx('{label} Breakdown', { label: bd.label }) }}</h3>
              <div class="seg" role="group" :aria-label="tx('{label} view', { label: bd.label })">
                <button type="button" class="btn sm" :class="{ 'btn-line': bd.tab !== 'chart' }" :aria-pressed="String(bd.tab === 'chart')" @click="onTabChange(bd, idx)">{{ tx('Chart') }}</button>
                <button type="button" class="btn sm" :class="{ 'btn-line': bd.tab !== 'table' }" :aria-pressed="String(bd.tab === 'table')" @click="bd.tab = 'table'">{{ tx('Table') }}</button>
              </div>
            </div>

            <div v-if="bd.tab === 'chart'" class="db-donut mt3">
              <canvas :id="`breakdown-chart-${idx}`"></canvas>
            </div>

            <div v-else class="tw nomax mt3">
              <table>
                <thead>
                  <tr>
                    <th>{{ tx(bd.label) }}</th>
                    <th class="num">{{ tx('Total Revenues') }}</th>
                    <th class="num">{{ tx('% Share') }}</th>
                    <th class="num">{{ tx('Accum %') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in bd.rows" :key="ri">
                    <td class="name-cell">{{ tx(row.label) }}</td>
                    <td class="num">{{ fmt(row.value) }}</td>
                    <td class="num">{{ row.pct }}%</td>
                    <td class="num">{{ row.accum }}%</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr class="tot">
                    <td>{{ tx('Total') }}</td>
                    <td class="num">{{ fmt(bd.rows.reduce((s,r) => s + r.value, 0)) }}</td>
                    <td class="num">100%</td>
                    <td class="num">100%</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </section>
        </div>
      </template>

      <!-- the top performers -->
      <template v-if="topAchievers.length > 0">
        <p class="eyebrow">{{ tx('Top Revenue Performers') }}</p>
        <div class="db-tops">
          <section v-for="achiever in topAchievers" :key="achiever.field" class="card">
            <div class="row db-head">
              <p class="eyebrow mb0">{{ tx('Top {label}', { label: achiever.label }) }}</p>
              <button type="button" class="btn btn-line sm" @click="openTakeaway(achiever)">{{ tx('Takeaways') }}</button>
            </div>
            <p class="db-top-name">{{ achiever.top_label }}</p>
            <p class="db-top-value">{{ fmt(achiever.top_value) }}</p>
            <span class="db-top-bar" aria-hidden="true"></span>
            <p class="mute small mb0">{{ tx('{total_items} total {toLowerCase}s', { total_items: achiever.total_items, toLowerCase: achiever.label.toLowerCase() }) }}</p>
          </section>
        </div>
      </template>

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
        <div v-for="note in notes" :key="note.id" class="db-note">
          <div class="row db-head">
            <span class="mute small">{{ note.author }} · {{ note.updated_at ? new Date(note.updated_at).toLocaleDateString() : '' }}</span>
            <div class="row gap2">
              <button type="button" class="btn btn-line sm" @click="startEdit(note)">{{ tx('Edit') }}</button>
              <button type="button" class="btn btn-line sm dng" @click="deleteNote(note.id)">{{ tx('Delete') }}</button>
            </div>
          </div>
          <div v-if="editingNoteId !== note.id" class="prose-dark" v-html="cleanHtml(note.note)"></div>
          <template v-else>
            <div :ref="setEditorEl" contenteditable="true" class="editor-area mt2"
              @input="onEditorInput" @keydown="onEditorKeydown" data-placeholder="Edit your note..."></div>
            <div class="row gap2 mt2">
              <button type="button" class="btn sm" :disabled="savingNote" @click="saveNote">{{ savingNote ? tx('Saving...') : tx('Save') }}</button>
              <button type="button" class="btn btn-line sm" @click="cancelEdit">{{ tx('Cancel') }}</button>
            </div>
          </template>
        </div>

        <div v-if="editingNoteId === null" :class="{ mt3: notes.length > 0 }">
          <p class="mute small">{{ tx('Add a new note for this period') }}</p>
          <div :ref="setEditorEl" contenteditable="true" class="editor-area"
            @input="onEditorInput" @keydown="onEditorKeydown" data-placeholder="Write your revenue analysis notes here..."></div>
          <div class="row mt3">
            <button type="button" class="btn" :disabled="savingNote" @click="saveNote">{{ savingNote ? tx('Saving...') : tx('Save Note') }}</button>
            <span v-if="noteSaved" class="small pos">{{ tx('✓ Saved') }}</span>
          </div>
        </div>
      </section>

    </template>

    <!-- the takeaway of a top performer -->
    <ZvModal :open="!!takeawayPopup" :title="takeawayPopup ? tx('Top {label}', { label: takeawayPopup.label }) : ''" @close="takeawayPopup = null">
      <p v-if="takeawayLoading" class="mute">{{ tx('Loading...') }}</p>
      <template v-else-if="takeawayData">
        <div class="db-tk">
          <p class="eyebrow">{{ takeawaySelected ?? takeawayData.selected_value }}</p>
          <div class="db-tk-stats">
            <div v-for="stat in takeawayData.stats" :key="stat.label" class="db-tk-stat">
              <span class="mute small">{{ tx(stat.label) }}</span>
              <strong>{{ stat.value }}</strong>
            </div>
          </div>
        </div>
        <p class="eyebrow mt3">{{ tx('All {label}s', { label: takeawayPopup.label }) }}</p>
        <div class="db-ranks">
          <button v-for="(r, i) in takeawayData.ranking" :key="i" type="button" class="db-rank"
            :class="{ on: r.label === (takeawaySelected ?? takeawayData.selected_value) }" @click="drillDown(r.label)">
            <span class="db-rank-no">{{ i + 1 }}</span>
            <span class="db-rank-name">{{ tx(r.label) }}</span>
            <span class="num">{{ fmt(r.value) }}</span>
            <span class="num mute">{{ r.pct }}%</span>
          </button>
        </div>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { ref, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { loadChart } from '@/Utils/loadChart.js'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { chartColours, seriesColour, withAlpha, onThemeChange } from '@/Utils/zvChartColors.js'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:         Object,
  defaultDateFrom: String,
  defaultDateTo:   String,
  dimensionFields: { type: Object, default: () => ({}) },
})

const loading          = ref(true)
const dateFrom         = ref(props.defaultDateFrom)
const dateTo           = ref(props.defaultDateTo)
const kpis             = ref({})
const breakdowns       = ref([])
const topAchievers     = ref([])
const insights         = ref([])
const notes            = ref([])
const savingNote       = ref(false)
const noteSaved        = ref(false)
const takeawayPopup    = ref(null)
const takeawayData     = ref(null)
const takeawayLoading  = ref(false)
const takeawaySelected = ref(null)
const trendChartCanvas = ref(null)

let Chart = null
let trendChart = null
let trendRows = []
const breakdownCharts = {}

// the change against the earlier period; the server sends null when that period has nothing to compare with
const growthClass = (gr) => (gr == null ? '' : gr >= 0 ? 'b-green' : 'b-red')
const growthText = (gr) => (gr == null ? '—' : `${gr >= 0 ? '▲' : '▼'} ${Math.abs(gr)}%`)

async function ensureChart() {
  Chart ??= await loadChart()
}

// a see-through copy of a colour (the colours come from the ZAVERO tokens, zvChartColors.js)
const alpha = withAlpha
function compactNum(n) {
  if (n >= 1e9) return (n/1e9).toFixed(1) + 'B'
  if (n >= 1e6) return (n/1e6).toFixed(1) + 'M'
  if (n >= 1e3) return (n/1e3).toFixed(0) + 'K'
  return n.toFixed(0)
}
function fmt(val) {
  return (parseFloat(val) || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

async function loadDashboard() {
  loading.value = true
  destroyAllCharts()
  try {
    const { data } = await axios.get(
      route('company.revenues.dashboard-data', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    kpis.value         = data.kpis
    breakdowns.value   = (data.breakdowns || []).map(bd => ({ ...bd, tab: 'chart' }))
    topAchievers.value = data.top_achievers || []
    insights.value     = data.insights || []
    loadNotes()

    loading.value = false
    await nextTick()
    await ensureChart()
    await nextTick()

    trendRows = data.monthly_trend || []
    setTimeout(() => {
      renderTrendChart(trendRows)
      renderAllBreakdownCharts()
    }, 100)

  } catch(e) {
    console.error(e)
    loading.value = false
  }
}

function destroyAllCharts() {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  Object.values(breakdownCharts).forEach(c => c?.destroy())
  Object.keys(breakdownCharts).forEach(k => delete breakdownCharts[k])
}

function onTabChange(bd, idx) {
  bd.tab = 'chart'
  nextTick(() => setTimeout(() => renderSingleBreakdownChart(bd, idx), 50))
}

// the charts follow a switch between the light and the dark theme
let stopThemeWatch = () => {}
onMounted(() => {
  stopThemeWatch = onThemeChange(() => {
    if (!trendChart && !Object.keys(breakdownCharts).length) return
    renderTrendChart(trendRows)
    renderAllBreakdownCharts()
  })
})
onBeforeUnmount(() => stopThemeWatch())

function renderTrendChart(rows) {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  const canvas = trendChartCanvas.value
  if (!canvas || !rows.length) return
  const ctx = canvas.getContext('2d')
  const c = chartColours()

  trendChart = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: rows.map(r => r.period),
      datasets: [
        { label: tx('Interest'),   data: rows.map(r => r.interest),   backgroundColor: alpha(c.tone.blue, 0.8),   borderRadius: 2 },
        { label: tx('Admin Fees'), data: rows.map(r => r.admin_fees), backgroundColor: alpha(c.tone.violet, 0.8), borderRadius: 2 },
        { label: tx('Corridor'),   data: rows.map(r => r.corridor),   backgroundColor: alpha(c.tone.pink, 0.8),   borderRadius: 2 },
        { label: tx('Other'),      data: rows.map(r => r.other),      backgroundColor: alpha(c.tone.cyan, 0.8),   borderRadius: 2 },
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: c.text, font: { size: 13 } } },
        tooltip: {
          callbacks: {
            label: ctx => ` ${ctx.dataset.label}: ${Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })}`
          }
        }
      },
      scales: {
        x: { stacked: true, ticks: { color: c.text, font: { size: 12 } }, grid: { color: c.grid } },
        y: { stacked: true, ticks: { color: c.text, font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: c.grid } },
      }
    }
  })
}

function renderAllBreakdownCharts() {
  breakdowns.value.forEach((bd, idx) => { if (bd.tab === 'chart') renderSingleBreakdownChart(bd, idx) })
}

function renderSingleBreakdownChart(bd, idx) {
  if (breakdownCharts[idx]) { breakdownCharts[idx].destroy(); delete breakdownCharts[idx] }
  const canvas = document.getElementById(`breakdown-chart-${idx}`)
  if (!canvas) return
  const ctx  = canvas.getContext('2d')
  const rows  = bd.rows.slice(0, 12)
  const total = rows.reduce((s, r) => s + r.value, 0)
  const c = chartColours()
  const col = (i) => seriesColour(c, i)

  breakdownCharts[idx] = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: rows.map(r => r.label),
      datasets: [{
        data: rows.map(r => r.value),
        backgroundColor: rows.map((_, i) => alpha(col(i), 0.85)),
        borderColor: rows.map((_, i) => col(i)),
        borderWidth: 1.5, hoverOffset: 12,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false, cutout: '62%',
      plugins: {
        legend: {
          position: 'right',
          labels: {
            color: c.ink, font: { size: 13 }, padding: 12,
            usePointStyle: true, pointStyleWidth: 10,
            generateLabels: (chart) => chart.data.labels.map((label, i) => {
              const val = chart.data.datasets[0].data[i]
              const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0
              return { text: `${label}  ${pct}%`, fillStyle: col(i), strokeStyle: col(i), fontColor: c.ink, pointStyle: 'rect', index: i }
            })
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
      animation: { animateRotate: true, animateScale: true, duration: 700 }
    },
    plugins: [{
      id: 'centerText',
      afterDraw(chart) {
        const { ctx, chartArea } = chart
        if (!chartArea) return
        const cx = (chartArea.left + chartArea.right) / 2
        const cy = (chartArea.top + chartArea.bottom) / 2
        ctx.save()
        ctx.font = 'normal 12px sans-serif'; ctx.fillStyle = c.text; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'
        ctx.fillText('TOTAL', cx, cy - 9)
        ctx.font = 'normal 13px sans-serif'; ctx.fillStyle = c.ink
        ctx.fillText(compactNum(total), cx, cy + 8)
        ctx.restore()
      }
    }]
  })
}

// ── Takeaway ──
async function openTakeaway(achiever) {
  takeawayPopup.value = achiever; takeawaySelected.value = null
  takeawayData.value = null; takeawayLoading.value = true
  await fetchTakeaway(achiever.field, null)
}
async function drillDown(itemLabel) {
  takeawaySelected.value = itemLabel; takeawayLoading.value = true
  await fetchTakeaway(takeawayPopup.value.field, itemLabel)
}
async function fetchTakeaway(field, selectedValue) {
  try {
    const { data } = await axios.get(
      route('company.revenues.takeaway', { company: props.company.id }),
      { params: { field, selected_value: selectedValue, date_from: dateFrom.value, date_to: dateTo.value } }
    )
    takeawayData.value = data
  } catch(e) { console.error(e) }
  finally { takeawayLoading.value = false }
}

// ── Notes ──
const editorEl      = ref(null)
// The inline editor sits inside the notes list (v-for). A plain ref there would turn into a LIST
// and clicking Edit would fail, so this function keeps editorEl pointing at the one real element.
function setEditorEl(el) { if (el) editorEl.value = el }
const editingNoteId = ref(null)

async function loadNotes() {
  try {
    const { data } = await axios.get(
      route('company.revenues.get-notes', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    notes.value = data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => { if (editorEl.value) { editorEl.value.innerHTML = cleanHtml(n.note); editorEl.value.focus() } })
}
function cancelEdit() {
  editingNoteId.value = null
  if (editorEl.value) editorEl.value.innerHTML = ''
}
async function deleteNote(id) {
  if (!confirm(tx('Delete this note?'))) return
  try {
    await axios.delete(route('company.revenues.destroy-note', { company: props.company.id, note: id }))
    await loadNotes()
  } catch(e) { console.error(e) }
}
async function saveNote() {
  const html = editorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true; noteSaved.value = false
  try {
    if (editingNoteId.value) {
      await axios.put(route('company.revenues.update-note', { company: props.company.id, note: editingNoteId.value }), { note: html })
    } else {
      await axios.post(route('company.revenues.store-note', { company: props.company.id }), { date_from: dateFrom.value, date_to: dateTo.value, note: html })
    }
    noteSaved.value = true; editingNoteId.value = null
    if (editorEl.value) editorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => noteSaved.value = false, 3000)
  } catch(e) { console.error(e) }
  finally { savingNote.value = false }
}

function onEditorInput() {}
function onEditorKeydown(e) {
  if (e.key === 'Tab') { e.preventDefault(); document.execCommand('insertHTML', false, '&nbsp;&nbsp;&nbsp;&nbsp;') }
}

onMounted(() => loadDashboard())
</script>

<style>
/* the note editor and the saved notes (rich text, so not scoped) */
.editor-area:empty:before { content: attr(data-placeholder); color: var(--faint); pointer-events: none; }
.prose-dark h1, .editor-area h1 { font-size:1.4em; font-weight:400; color:var(--ink); margin:12px 0 6px; }
.prose-dark h2, .editor-area h2 { font-size:1.2em; font-weight:400; color:var(--ink); margin:10px 0 4px; }
/* a heading inside a note is text, not a page heading: no ZAVERO heading bar */
.page .prose-dark h2::before, .page .editor-area h2::before { content: none; }
/* the ZAVERO cell is one line with "...": the text of a note's table wraps */
:is(.prose-dark, .editor-area) :is(td, th) { max-width:none; overflow:visible; overflow-wrap:anywhere; white-space:normal; }
.prose-dark p,  .editor-area p  { margin: 4px 0; }
.prose-dark ul, .editor-area ul { list-style:disc; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark ol, .editor-area ol { list-style:decimal; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark blockquote, .editor-area blockquote { border-left:3px solid var(--blue); padding-left:12px; color:var(--mute); font-style:italic; margin:8px 0; }
.editor-area:focus { outline: none; }
</style>

<style scoped>
.db-dates .inp {
  width: 150px;
}

.db-head {
  justify-content: space-between;
}

.db-canvas {
  position: relative;
  height: 280px;
}

/* the period figures are large numbers: three to a row, as before, so a number is not broken */
.db-kpis {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
}

/* a type of revenue has the same colour in its tile and in the trend chart under it */
.tiles > .tile.db-t1:nth-child(n) { --tc: var(--k1); }
.tiles > .tile.db-t4:nth-child(n) { --tc: var(--k4); }
.tiles > .tile.db-t5:nth-child(n) { --tc: var(--k5); }
.tiles > .tile.db-t6:nth-child(n) { --tc: var(--k6); }

.db-k1 { color: var(--k1); }
.db-k4 { color: var(--k4); }
.db-k5 { color: var(--k5); }
.db-k6 { color: var(--k6); }

.db-gr {
  margin-inline-start: 6px;
}

.db-donut {
  position: relative;
  height: 300px;
}

.db-tops {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
  gap: var(--s4);
}

.db-tops .card {
  margin-bottom: 0;
}

.db-top-name {
  margin: var(--s2) 0 0;
  overflow: hidden;
  font-size: 17px;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.db-top-value {
  margin: 2px 0 var(--s2);
  color: var(--sec-ink);
  font-size: 24px;
  font-weight: 700;
}

.db-top-bar {
  display: block;
  height: 6px;
  margin-bottom: 6px;
  border-radius: 99px;
  background: linear-gradient(90deg, var(--sec-btn), var(--sec-2));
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

.db-note {
  padding: var(--s3) 0;
  border-bottom: 1px solid var(--line);
}

.db-note:first-child {
  padding-top: 0;
}

.editor-area {
  min-height: 110px;
  padding: 10px 12px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--field);
  color: var(--ink);
  font-size: 13.5px;
}

.editor-area:focus {
  border-color: var(--blue);
}

.db-tk {
  padding: var(--s3);
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.db-tk-stats {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s2);
}

.db-tk-stat {
  display: flex;
  flex-direction: column;
  padding: 8px 10px;
  border-radius: var(--r-sm);
  background: var(--card);
}

.db-ranks {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.db-rank {
  display: flex;
  align-items: center;
  gap: var(--s3);
  width: 100%;
  padding: 8px 12px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  font-size: 13.5px;
  text-align: start;
  cursor: pointer;
}

.db-rank:hover {
  border-color: var(--sec);
}

.db-rank.on {
  border-color: var(--sec);
  background: var(--sec-soft);
}

.db-rank-no {
  width: 20px;
  color: var(--sec-ink);
  font-weight: 700;
}

.db-rank-name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>

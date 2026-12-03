<template>
  <Head :title="tx('Profitability — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <p class="eyebrow mt2">{{ tx('Profitability') }}</p>
        <h2>{{ tx('📈 Profitability Dashboard') }}</h2>
        <p class="lead mb0">{{ tx('{name} — P&L waterfall, margins & trends', { name: company.name }) }}</p>
        <div class="row mt3 db-dates">
          <input v-model="dateFrom" type="date" :min="minDate" :max="maxDate" class="inp" :aria-label="tx('From')" />
          <span class="mute" aria-hidden="true">→</span>
          <input v-model="dateTo" type="date" :min="minDate" :max="maxDate" class="inp" :aria-label="tx('To')" />
          <select v-model="periodType" class="sel" :aria-label="tx('Period')">
            <option value="month">{{ tx('Monthly') }}</option>
            <option value="quarter">{{ tx('Quarterly') }}</option>
            <option value="semi">{{ tx('Semi-Annual') }}</option>
            <option value="year">{{ tx('Annual') }}</option>
          </select>
          <button type="button" class="btn sm" :disabled="loading" @click="loadData">{{ loading ? tx('Loading...') : tx('Apply') }}</button>
        </div>
      </div>
      <div class="actions">
        <Link :href="`/companies/${company.id}/profitability/mapping`" class="btn btn-amber">{{ tx('P&L Mapping') }}</Link>
      </div>
    </div>

    <!-- no mapping yet -->
    <div v-if="!hasMappings" class="note db-nomap">
      {{ tx('P&L mapping not set up yet.') }}
      <Link :href="`/companies/${company.id}/profitability/mapping`">{{ tx('Set it up now →') }}</Link>
      {{ tx('All expenses will show under OpEx until mapped.') }}
    </div>

    <p v-if="loading" class="note info">{{ tx('Calculating P&L...') }}</p>

    <template v-else-if="data">

      <!-- the profit figures -->
      <p class="eyebrow">{{ tx('P&L Summary — {dateFrom} → {dateTo}', { dateFrom: dateFrom, dateTo: dateTo }) }}</p>
      <div class="tiles db-kpis">
        <div v-for="kpi in kpiCards" :key="kpi.key" class="tile">
          <span>{{ tx(kpi.label) }}</span>
          <b :class="{ neg: kpi.amount < 0 }">{{ fmt(kpi.amount) }}</b>
          <span><span class="badge" :class="marginBadge(kpi.margin)">{{ tx('{margin}% margin', { margin: kpi.margin }) }}</span></span>
        </div>
      </div>

      <!-- expenses with no P&L line -->
      <p v-if="data.kpis.unmapped > 0" class="note info db-unmapped">
        <strong>{{ fmt(data.kpis.unmapped) }}</strong> {{ tx('in expenses has no P&L mapping and is excluded from all metrics.') }}
        <Link :href="`/companies/${company.id}/profitability/mapping`">{{ tx('Fix mappings →') }}</Link>
      </p>

      <!-- the P&L waterfall -->
      <section class="card">
        <h3>{{ tx('P&L Waterfall') }}</h3>
        <div class="tw nomax pl-fall">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Line Item') }}</th>
                <th class="num">{{ tx('Amount') }}</th>
                <th class="num">{{ tx('% of Revenue') }}</th>
                <th>{{ tx('Visual') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in data.waterfall" :key="row.label" :class="waterfallRowClass(row)">
                <td>
                  <span v-if="row.type === 'deduct'" class="pl-mark mute" aria-hidden="true">−</span>
                  <span v-else-if="row.type === 'subtotal'" class="pl-mark pl-sub" aria-hidden="true">▶</span>
                  <span v-else-if="row.type === 'net'" class="pl-mark pos" aria-hidden="true">★</span>
                  {{ tx(row.label) }}
                </td>
                <td class="num" :class="amountClass(row)">{{ row.value < 0 ? '(' + fmt(Math.abs(row.value)) + ')' : fmt(row.value) }}</td>
                <td class="num" :class="marginClass(row)">{{ row.type !== 'deduct' ? row.margin + '%' : '' }}</td>
                <td>
                  <span v-if="row.type !== 'deduct'" class="pl-bar" aria-hidden="true">
                    <span :class="barTone(row)" :style="{ width: Math.min(Math.max(row.margin, 0), 100) + '%' }"></span>
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- the trend of every profit line -->
      <section class="card">
        <div class="row db-head">
          <h3 class="mb0">{{ tx('Profitability Trend — All Metrics') }}</h3>
          <div class="seg" role="group" :aria-label="tx('Trend figures')">
            <button type="button" class="btn sm" :class="{ 'btn-line': trendMode !== 'amount' }" :aria-pressed="String(trendMode === 'amount')" @click="trendMode = 'amount'; rerenderTrend()">{{ tx('Amount') }}</button>
            <button type="button" class="btn sm" :class="{ 'btn-line': trendMode !== 'margin' }" :aria-pressed="String(trendMode === 'margin')" @click="trendMode = 'margin'; rerenderTrend()">{{ tx('Margin %') }}</button>
          </div>
        </div>
        <div class="db-canvas tall mt3"><canvas ref="trendCanvas"></canvas></div>

        <div class="tw nomax mt3 pl-trend">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Metric') }}</th>
                <th v-for="p in data.trend.periods" :key="p" class="tc">{{ p }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="metricKey in trendMetricKeys" :key="metricKey">
                <td class="nowrap"><i class="pl-dot" :class="`tone-${metricTones[metricKey]}`" aria-hidden="true"></i>{{ metricLabels[metricKey] }}</td>
                <td v-for="p in data.trend.periods" :key="p" class="tc">
                  <div class="pl-val">
                    {{ trendMode === 'amount'
                        ? fmt(data.trend.metrics[metricKey]?.[p]?.value ?? 0)
                        : (data.trend.metrics[metricKey]?.[p]?.margin ?? 0) + '%' }}
                  </div>
                  <div v-if="data.trend.metrics[metricKey]?.[p]?.gr !== null && data.trend.metrics[metricKey]?.[p]?.gr !== undefined"
                    class="pl-gr small" :class="(data.trend.metrics[metricKey]?.[p]?.gr ?? 0) >= 0 ? 'pos' : 'neg'">
                    {{ tx('[GR {v}{v2}%]', { v: (data.trend.metrics[metricKey]?.[p]?.gr ?? 0) >= 0 ? '+' : '', v2: data.trend.metrics[metricKey]?.[p]?.gr ?? 0 }) }}
                  </div>
                  <div v-else class="small mute">—</div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- the figures that are not in the uploaded expenses -->
      <section class="card">
        <div class="row db-head">
          <div>
            <h3 class="mb0">{{ tx('Manual Inputs — D&A / Interest / Tax') }}</h3>
            <p class="mute small mb0">{{ tx('Enter amounts that are not in your uploaded expense data') }}</p>
          </div>
          <span class="mute small"><i>{{ tx('Saved per period with the Save button') }}</i></span>
        </div>
        <div class="tw nomax mt3 pl-manual">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Period') }}</th>
                <th class="num">{{ tx('D&A Amount') }}</th>
                <th class="num">{{ tx('Interest Amount') }}</th>
                <th class="num">{{ tx('Tax Amount') }}</th>
                <th class="tc">{{ tx('Action') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in manualInputs" :key="row.period_label">
                <td>{{ row.period_label }}</td>
                <td class="num"><input v-model.number="row.da_amount" type="number" min="0" step="1" class="inp pl-amount" placeholder="0" :aria-label="tx('D&A amount, {period_label}', { period_label: row.period_label })" /></td>
                <td class="num"><input v-model.number="row.interest_amount" type="number" min="0" step="1" class="inp pl-amount" placeholder="0" :aria-label="tx('Interest amount, {period_label}', { period_label: row.period_label })" /></td>
                <td class="num"><input v-model.number="row.tax_amount" type="number" min="0" step="1" class="inp pl-amount" placeholder="0" :aria-label="tx('Tax amount, {period_label}', { period_label: row.period_label })" /></td>
                <td class="tc">
                  <button type="button" class="btn sm" :class="{ 'btn-line pl-saved': row.saved }" :disabled="row.saving" @click="saveManual(row)">
                    {{ row.saving ? '...' : row.saved ? tx('✓ Saved') : tx('Save') }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="row mt3 pl-save-all">
          <button type="button" class="btn" :disabled="savingAll" @click="saveAllManuals">{{ savingAll ? tx('Saving all...') : tx('Save All & Recalculate') }}</button>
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
              <button type="button" class="btn btn-line sm dng" @click="deleteProfNote(n.id)">{{ tx('Delete') }}</button>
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
              <button type="button" class="ed-btn" :title="tx('Bold')" :aria-label="tx('Bold')" @click="profEditorCmd('bold')"><b>{{ tx('B') }}</b></button>
              <button type="button" class="ed-btn" :title="tx('Italic')" :aria-label="tx('Italic')" @click="profEditorCmd('italic')"><i>{{ tx('I') }}</i></button>
              <button type="button" class="ed-btn" :title="tx('Underline')" :aria-label="tx('Underline')" @click="profEditorCmd('underline')"><u>{{ tx('U') }}</u></button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn wide" :title="tx('Heading 1')" :aria-label="tx('Heading 1')" @click="profEditorCmd('h1')">{{ tx('H1') }}</button>
              <button type="button" class="ed-btn wide" :title="tx('Heading 2')" :aria-label="tx('Heading 2')" @click="profEditorCmd('h2')">{{ tx('H2') }}</button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn" :title="tx('Bullet List')" :aria-label="tx('Bullet List')" @click="profEditorCmd('insertUnorderedList')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
              </button>
              <button type="button" class="ed-btn" :title="tx('Numbered List')" :aria-label="tx('Numbered List')" @click="profEditorCmd('insertOrderedList')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h10M3 8h.01M3 12h.01M3 16h.01"/></svg>
              </button>
            </div>
            <div class="ed-grp">
              <!-- each swatch shows the colour the highlight writes into the note (noteEditorStyles.js); this page has no blue -->
              <button v-for="h in HIGHLIGHTS" :key="h.name" type="button" class="ed-sw" :style="{ '--hl': h.colour }"
                :title="tx('Highlight {name}', { name: h.name })" :aria-label="tx('Highlight {name}', { name: h.name })" @click="profEditorCmd('highlight', h.colour)"></button>
              <button type="button" class="ed-sw none" :title="tx('Remove Highlight')" :aria-label="tx('Remove Highlight')" @click="profEditorCmd('removeHighlight')">✕</button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn" :title="tx('Undo')" :aria-label="tx('Undo')" @click="profEditorCmd('undo')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
              </button>
              <button type="button" class="ed-btn" :title="tx('Redo')" :aria-label="tx('Redo')" @click="profEditorCmd('redo')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a8 8 0 00-8 8v2M21 10l-6 6m6-6l-6-6"/></svg>
              </button>
            </div>
          </div>

          <div ref="profEditorEl" contenteditable="true" role="textbox" aria-multiline="true" :aria-label="tx('Note')" class="editor-area"></div>

          <div class="row db-head mt3">
            <span class="mute small">{{ tx('Rich text — supports bold, lists, highlights') }}</span>
            <div class="row gap2">
              <span v-if="noteSaved" class="small pos">{{ tx('✓ Note saved') }}</span>
              <button type="button" class="btn" :disabled="savingNote" @click="saveProfNote">{{ savingNote ? tx('Saving...') : (editingNoteId ? tx('Update Note') : tx('Save Note')) }}</button>
            </div>
          </div>
        </div>
      </section>

    </template>

    <!-- the data could not be loaded -->
    <div v-else-if="errorMsg" class="note bad db-error">
      <strong>{{ tx('Could not load data') }}</strong>
      <p class="mb0 mt1">{{ errorMsg }}</p>
      <button type="button" class="btn btn-red sm mt3" @click="loadData">{{ tx('Try Again') }}</button>
    </div>

    <!-- nothing asked yet -->
    <div v-else class="empty">
      <strong>{{ tx('Select your date range and click Apply') }}</strong>
      <p v-if="expenseRange" class="mute small mb0">{{ tx('📅 Your expense data:') }} <strong>{{ rangeText(expenseRange) }}</strong></p>
      <p v-if="revenueRange" class="mute small mb0">{{ tx('📊 Your revenue data:') }} <strong>{{ rangeText(revenueRange) }}</strong></p>
      <p v-if="expenseRange && revenueRange" class="mute small mb0">{{ tx('For best results, choose a period where both datasets overlap') }}</p>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { ref, computed, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { loadChart } from '@/Utils/loadChart.js'
import { chartColours, withAlpha, onThemeChange } from '@/Utils/zvChartColors.js'
import { NOTE_HIGHLIGHTS } from '@/Utils/noteEditorStyles.js'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:     Object,
  defaultFrom: String,
  defaultTo:   String,
  minDate:     String,
  maxDate:     String,
  hasMappings: Boolean,
  expenseRange: { type: Object, default: null },   // { from, to }, null with no expense data
  revenueRange: { type: Object, default: null },
})

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const monthText = (date) => `${MONTHS[Number(date.slice(5, 7)) - 1]} ${date.slice(0, 4)}`
const rangeText = (range) => `${monthText(range.from)} – ${monthText(range.to)}`

// ── State ──
const loading       = ref(false)
const savingAll     = ref(false)
const data          = ref(null)
const errorMsg      = ref(null)
const insights      = ref([])
const notes         = ref([])
const savingNote    = ref(false)
const noteSaved     = ref(false)
const editingNoteId = ref(null)
const profEditorEl  = ref(null)
const dateFrom      = ref(props.defaultFrom)
const dateTo        = ref(props.defaultTo)
const periodType    = ref('month')
const trendMode     = ref('amount')
const manualInputs  = ref([])
const trendCanvas   = ref(null)

let Chart      = null
let trendChart = null

const trendMetricKeys = ['gross_profit', 'ebitda', 'ebit', 'ebt', 'net_profit']
const metricLabels = {
  gross_profit: tx('Gross Profit'),
  ebitda:       'EBITDA',
  ebit:         'EBIT',
  ebt:          'EBT',
  net_profit:   tx('Net Profit'),
}
// the tone of each profit line, in the chart (zvChartColors.js) and in the trend table (tone-* class)
const metricTones = {
  gross_profit: 'blue',
  ebitda:       'violet',
  ebit:         'green',
  ebt:          'amber',
  net_profit:   'cyan',
}

// the highlights of the note editor: the colours they write into the note (this page never had blue)
const HIGHLIGHTS = NOTE_HIGHLIGHTS.filter((h) => h.name !== 'Blue')

// the colours of the figures, as ZAVERO classes
// a margin: ≥ 20 green, ≥ 10 amber, ≥ 0 the plain (blue) badge, below 0 red
function marginBadge(margin) {
  if (margin >= 20) return 'b-green'
  if (margin >= 10) return 'b-amber'
  return margin >= 0 ? '' : 'b-red'
}
// a waterfall line: the sub-totals and the net profit stand out, the deductions step back
function waterfallRowClass(row) {
  return { subtotal: 'sub', net: 'tot', deduct: 'pl-deduct' }[row.type] ?? ''
}
function amountClass(row) {
  if (row.value < 0) return 'neg'
  if (row.type === 'deduct') return 'mute'
  return row.type === 'net' ? 'pos' : ''
}
function marginClass(row) {
  if (row.type === 'deduct') return 'mute'
  if (row.type === 'revenue') return 'pl-rev'
  if (row.margin < 0) return 'neg'
  if (row.margin >= 20) return 'pos'
  return row.margin >= 10 ? 't-amber' : ''
}
// the bar of a line: red below zero, then blue for the revenue, green for the net profit and a sub-total of 20% or more, amber under 20%
function barTone(row) {
  if (row.value < 0) return 'tone-red'
  if (row.type === 'revenue') return 'tone-blue'
  if (row.type === 'net' || row.margin >= 20) return 'tone-green'
  return 'tone-amber'
}

// ── KPI cards computed ──
const kpiCards = computed(() => {
  if (!data.value) return []
  const k = data.value.kpis
  return [
    { key: 'revenue',      label: tx('Revenue'),      amount: k.revenue.amount,      margin: k.revenue.margin },
    { key: 'gross_profit', label: tx('Gross Profit'),  amount: k.gross_profit.amount, margin: k.gross_profit.margin },
    { key: 'ebitda',       label: tx('EBITDA'),        amount: k.ebitda.amount,       margin: k.ebitda.margin },
    { key: 'ebit',         label: tx('EBIT'),          amount: k.ebit.amount,         margin: k.ebit.margin },
    { key: 'ebt',          label: tx('EBT'),           amount: k.ebt.amount,          margin: k.ebt.margin },
    { key: 'net_profit',   label: tx('Net Profit'),    amount: k.net_profit.amount,   margin: k.net_profit.margin },
  ]
})

async function ensureChart() {
  Chart ??= await loadChart()
}

// the chart follows a switch between the light and the dark theme
let stopThemeWatch = () => {}
onMounted(() => {
  stopThemeWatch = onThemeChange(() => { if (trendChart) renderTrend() })
})
onBeforeUnmount(() => stopThemeWatch())

// ── Render trend chart ──
function renderTrend() {
  if (!data.value || !trendCanvas.value || !Chart) return
  if (trendChart) { trendChart.destroy(); trendChart = null }

  const ctx     = trendCanvas.value.getContext('2d')
  const periods = data.value.trend.periods
  const metrics = data.value.trend.metrics
  const key     = trendMode.value
  const c       = chartColours()
  const alpha   = withAlpha
  const colourOf = (mk) => c.tone[metricTones[mk]]

  const datasets = trendMetricKeys.map((mk, i) => ({
    label:                metricLabels[mk],
    data:                 periods.map(p => key === 'amount' ? (metrics[mk]?.[p]?.value ?? 0) : (metrics[mk]?.[p]?.margin ?? 0)),
    borderColor:          colourOf(mk),
    backgroundColor:      alpha(colourOf(mk), 0.08),
    pointBackgroundColor: colourOf(mk),
    pointBorderColor:     c.card,
    pointRadius:          4,
    pointHoverRadius:     6,
    fill:                 i === 0,
    tension:              0.3,
    borderWidth:          2,
  }))

  trendChart = new Chart(ctx, {
    type: 'line',
    data: { labels: periods, datasets },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: c.text, font: { size: 11 }, usePointStyle: true } },
        tooltip: {
          callbacks: {
            label: ctx => {
              const raw = ctx.raw
              return ` ${ctx.dataset.label}: ${trendMode.value === 'amount'
                ? Number(raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
                : raw + '%'}`
            }
          }
        }
      },
      scales: {
        x: { ticks: { color: c.text, font: { size: 10 } }, grid: { color: c.grid } },
        y: {
          ticks: {
            color: c.text,
            font: { size: 10 },
            callback: v => trendMode.value === 'amount'
              ? Number(v).toLocaleString('en-US', { notation: 'compact' })
              : v + '%'
          },
          grid: { color: c.grid },
        }
      }
    }
  })
}

function rerenderTrend() {
  nextTick(() => renderTrend())
}

// ── Load dashboard data ──
async function loadData() {
  loading.value  = true
  errorMsg.value = null
  if (trendChart) { trendChart.destroy(); trendChart = null }
  data.value = null
  try {
    const res = await axios.get(`/companies/${props.company.id}/profitability/data`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value, period_type: periodType.value }
    })
    data.value = res.data
    manualInputs.value = (res.data.manual_list || []).map(row => ({
      ...row, saving: false, saved: false,
    }))
    loading.value = false
    await nextTick()
    await ensureChart()
    await nextTick()
    setTimeout(() => renderTrend(), 100)
    loadInsights()
    loadNotes()
  } catch (e) {
    console.error(e)
    errorMsg.value = e?.response?.data?.message ?? tx('Failed to load data. Check date range and try again.')
    loading.value = false
  }
}

// ── Manual inputs ──
async function saveManual(row) {
  row.saving = true; row.saved = false
  try {
    await axios.post(`/companies/${props.company.id}/profitability/manual-input`, {
      period_type: periodType.value, period_label: row.period_label,
      da_amount: row.da_amount || 0, interest_amount: row.interest_amount || 0, tax_amount: row.tax_amount || 0,
    })
    row.saved = true
    setTimeout(() => { row.saved = false }, 2500)
  } catch (e) { console.error(e) } finally { row.saving = false }
}

async function saveAllManuals() {
  savingAll.value = true
  try {
    await Promise.all(manualInputs.value.map(row =>
      axios.post(`/companies/${props.company.id}/profitability/manual-input`, {
        period_type: periodType.value, period_label: row.period_label,
        da_amount: row.da_amount || 0, interest_amount: row.interest_amount || 0, tax_amount: row.tax_amount || 0,
      })
    ))
    await loadData()
  } catch (e) { console.error(e) } finally { savingAll.value = false }
}

// ── Helpers ──
function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Insights ──
async function loadInsights() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/profitability/insights`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    insights.value = res.data.insights || []
  } catch(e) { console.error(e) }
}

// ── Notes ──
async function loadNotes() {
  try {
    const res = await axios.get(`/companies/${props.company.id}/profitability/notes`, {
      params: { date_from: dateFrom.value, date_to: dateTo.value }
    })
    notes.value = res.data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => {
    if (profEditorEl.value) { profEditorEl.value.innerHTML = cleanHtml(n.note); profEditorEl.value.focus() }
    setTimeout(() => profEditorEl.value?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100)
  })
}

function cancelEdit() {
  editingNoteId.value = null
  if (profEditorEl.value) profEditorEl.value.innerHTML = ''
}

async function deleteProfNote(id) {
  if (!confirm(tx('Delete this note?'))) return
  try {
    await axios.delete(`/companies/${props.company.id}/profitability/notes/${id}`)
    await loadNotes()
  } catch(e) { console.error(e) }
}

async function saveProfNote() {
  const html = profEditorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true; noteSaved.value = false
  try {
    if (editingNoteId.value) {
      await axios.put(`/companies/${props.company.id}/profitability/notes/${editingNoteId.value}`, { note: html })
    } else {
      await axios.post(`/companies/${props.company.id}/profitability/notes`, {
        date_from: dateFrom.value, date_to: dateTo.value, note: html
      })
    }
    noteSaved.value = true; editingNoteId.value = null
    if (profEditorEl.value) profEditorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => { noteSaved.value = false }, 3000)
  } catch(e) { console.error(e) } finally { savingNote.value = false }
}

function profEditorCmd(cmd, value = null) {
  const el = profEditorEl.value; if (!el) return; el.focus()
  if (cmd === 'h1') document.execCommand('formatBlock', false, 'h1')
  else if (cmd === 'h2') document.execCommand('formatBlock', false, 'h2')
  else if (cmd === 'highlight') document.execCommand('hiliteColor', false, value)
  else if (cmd === 'removeHighlight') document.execCommand('hiliteColor', false, 'transparent')
  else document.execCommand(cmd, false, value)
}
</script>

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

/* large numbers: three tiles to a row, so a number is not broken over two lines */
.db-kpis {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
}

.db-canvas.tall {
  height: 380px;
}

/* a negative profit figure in red (stronger than the colour of the tile) */
.tile > b.neg {
  color: var(--neg);
}

/* the P&L waterfall */
.pl-mark {
  display: inline-block;
  width: 14px;
  font-size: 11px;
}

.pl-sub {
  color: var(--blue);
}

.pl-rev {
  color: var(--blue-ink);
}

.pl-fall tbody tr:not(.pl-deduct) td.num {
  font-weight: 600;
}

.pl-deduct td:first-child {
  padding-inline-start: 24px;
  color: var(--mute);
  font-size: 12.5px;
}

/* the total row's own colour would hide the sign of the net profit */
.pl-fall tr.tot td.pos {
  color: var(--pos);
}

.pl-fall tr.tot td.neg {
  color: var(--neg);
}

.pl-bar {
  display: block;
  width: 128px;
  height: 8px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--surface-3);
}

.pl-bar > span {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: var(--tone, var(--faint));
}

/* the trend table: each metric with the dot of its line */
.pl-dot {
  display: inline-block;
  width: 10px;
  height: 10px;
  margin-inline-end: 8px;
  border-radius: 50%;
  background: var(--tone, var(--faint));
}

.pl-val {
  font-weight: 600;
}

/* the manual inputs */
.pl-amount {
  width: 140px;
  text-align: end;
}

.pl-saved {
  border-color: var(--green-ink);
  color: var(--green-ink);
}

.pl-save-all {
  justify-content: flex-end;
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

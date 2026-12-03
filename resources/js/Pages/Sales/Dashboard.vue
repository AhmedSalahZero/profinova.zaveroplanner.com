<template>
  <Head :title="tx('Loan Portfolio Dashboard — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('Sales') }}</p>
        <h2>{{ tx('Loan Portfolio Dashboard') }}</h2>
        <p class="lead mb0">{{ tx('{name} — Real-time portfolio intelligence', { name: company.name }) }}</p>
        <div class="row mt3 db-dates">
          <input v-model="dateFrom" type="date" class="inp" :aria-label="tx('From')" @change="loadDashboard" />
          <span class="mute" aria-hidden="true">→</span>
          <input v-model="dateTo" type="date" class="inp" :aria-label="tx('To')" @change="loadDashboard" />
        </div>
      </div>
      <div class="actions">
        <Link :href="`/companies/${company.id}/sales/reports`" class="btn">{{ tx('Full Reports') }}</Link>
        <Link :href="`/companies/${company.id}/profitability`" class="btn btn-line">{{ tx('Profitability') }}</Link>
        <Link :href="`/companies/${company.id}/expenses`" class="btn btn-amber">{{ tx('Expense') }}</Link>
        <Link :href="`/companies/${company.id}/sales/upload`" class="btn btn-line">{{ tx('Upload Data') }}</Link>
        <Link :href="`/companies/${company.id}/financial-statements`" class="btn btn-line">{{ tx('Financial Statements') }}</Link>
      </div>
    </div>

    <p v-if="loading" class="note info">{{ tx('Loading dashboard data...') }}</p>

    <template v-else>

      <!-- the disbursements -->
      <p class="eyebrow">{{ tx('Disbursement Update') }}</p>
      <div class="tiles db-kpis">
        <div class="tile">
          <span>{{ tx('Last Month in Range · {current_month_label}', { current_month_label: kpis.current_month_label }) }}</span>
          <b>{{ fmt(kpis.current_month) }}</b>
          <span>{{ tx('Total Loan Disbursements') }}
            <span class="badge db-gr" :class="growthClass(kpis.current_month_gr)">{{ tx('{growthText} vs prior month', { growthText: growthText(kpis.current_month_gr) }) }}</span>
          </span>
        </div>
        <div class="tile">
          <span>{{ tx('Last 3 Months in Range · {last_3_label}', { last_3_label: kpis.last_3_label }) }}</span>
          <b>{{ fmt(kpis.last_3_months) }}</b>
          <span>{{ tx('Total Loan Disbursements') }}
            <span class="badge db-gr" :class="growthClass(kpis.last_3_months_gr)">{{ tx('{growthText} vs prior 3M', { growthText: growthText(kpis.last_3_months_gr) }) }}</span>
          </span>
        </div>
        <div class="tile">
          <span>{{ tx('Year to Date · {ytd_label}', { ytd_label: kpis.ytd_label }) }}</span>
          <b>{{ fmt(kpis.ytd) }}</b>
          <span>{{ tx('Total Loan Disbursements') }}
            <span class="badge db-gr">{{ kpis.avg_monthly > 0 ? tx('{amount} / mo avg', { amount: fmt(kpis.avg_monthly) }) : '—' }}</span>
          </span>
        </div>
        <div class="tile"><span>{{ tx('Avg Loan Size') }}</span><b>{{ fmt(kpis.avg_loan_size) }}</b><span>{{ tx('Loan Amount ÷ Loan Count · {v} total loans', { v: kpis.total_loans?.toLocaleString() }) }}</span></div>
        <div class="tile"><span>{{ tx('Active Customers') }}</span><b>{{ kpis.active_customers?.toLocaleString() ?? '—' }}</b><span>{{ tx('Unique customers in period · {v} total ever', { v: kpis.total_customers?.toLocaleString() }) }}</span></div>
        <div class="tile"><span>{{ tx('Best Month') }}</span><b class="t-sm">{{ kpis.best_month_label ?? '—' }}</b><span>{{ tx('{fmt} · Worst: {v}', { fmt: fmt(kpis.best_month_value), v: kpis.worst_month_label ?? '—' }) }}</span></div>
      </div>

      <!-- the monthly trend and its growth -->
      <section class="chart">
        <div class="chart-head">
          <div class="chart-title">{{ tx('Monthly Loan Disbursements Trend') }}</div>
          <div class="chart-leg">
            <span><i class="db-k1"></i>{{ tx('Disbursements') }}</span>
            <span><i class="dash db-k3"></i>{{ tx('MoM Growth %') }}</span>
          </div>
        </div>
        <div class="db-canvas"><canvas ref="trendChartCanvas"></canvas></div>
      </section>

      <!-- the breakdowns -->
      <template v-if="breakdowns.length > 0">
        <p class="eyebrow">{{ tx('Portfolio Breakdown Analysis') }}</p>
        <div class="dgrid">
          <section v-for="(bd, idx) in breakdowns" :key="bd.field" class="card">
            <div class="row db-head">
              <h3 class="mb0">{{ tx('{label} Breakdown', { label: bd.label }) }}</h3>
              <div class="row gap2">
                <button type="button" class="btn btn-line sm" @click="exportBreakdown(bd)">{{ tx('Export') }}</button>
                <div class="seg" role="group" :aria-label="tx('{label} view', { label: bd.label })">
                  <button type="button" class="btn sm" :class="{ 'btn-line': bd.tab !== 'chart' }" :aria-pressed="String(bd.tab === 'chart')" @click="onTabChange(bd, idx)">{{ tx('Chart') }}</button>
                  <button type="button" class="btn sm" :class="{ 'btn-line': bd.tab !== 'table' }" :aria-pressed="String(bd.tab === 'table')" @click="bd.tab = 'table'">{{ tx('Table') }}</button>
                </div>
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
                    <th class="num">{{ tx('Loan Amount') }}</th>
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

      <!-- the top achievers -->
      <template v-if="topAchievers.length > 0">
        <p class="eyebrow">{{ tx('Top Achievers') }}</p>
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

      <!-- the nature of the borrowers -->
      <template v-if="customerNature">
        <p class="eyebrow">{{ tx('Borrower Nature Analysis') }}</p>
        <div class="nat-grid">
          <button v-for="(cat, key) in customerNature.categories" :key="key" type="button" class="nat-card" :class="natureBg(cat.label)" @click="openNaturePopup(cat)">
            <span class="nat-label">{{ natureLabel(cat.label) }}</span>
            <b>{{ cat.count }}</b>
            <span class="nat-label">{{ fmt(cat.total_sales) }}</span>
            <span class="mute small">{{ tx('Click for details') }}</span>
          </button>
        </div>
        <div class="card db-ret">
          <div><span class="mute small">{{ tx('Retention Rate') }}</span><b>{{ retentionRate }}%</b></div>
          <div><span class="mute small">{{ tx('Churn (Dead)') }}</span><b class="tone-red">{{ customerNature.categories?.dead?.count ?? 0 }}</b></div>
          <div><span class="mute small">{{ tx('Reactivated') }}</span><b class="tone-violet">{{ customerNature.categories?.stop_reactivated?.count ?? 0 }}</b></div>
          <div><span class="mute small">{{ tx('New This Year') }}</span><b class="tone-blue">{{ customerNature.categories?.new?.count ?? 0 }}</b></div>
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
              <button type="button" class="ed-btn" :class="{ on: isActive('bold') }" :title="tx('Bold')" :aria-label="tx('Bold')" @click="editorCmd('bold')"><b>{{ tx('B') }}</b></button>
              <button type="button" class="ed-btn" :class="{ on: isActive('italic') }" :title="tx('Italic')" :aria-label="tx('Italic')" @click="editorCmd('italic')"><i>{{ tx('I') }}</i></button>
              <button type="button" class="ed-btn" :class="{ on: isActive('underline') }" :title="tx('Underline')" :aria-label="tx('Underline')" @click="editorCmd('underline')"><u>{{ tx('U') }}</u></button>
              <button type="button" class="ed-btn" :class="{ on: isActive('strikethrough') }" :title="tx('Strikethrough')" :aria-label="tx('Strikethrough')" @click="editorCmd('strikethrough')"><s>{{ tx('S') }}</s></button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn wide" :class="{ on: isActive('h1') }" :title="tx('Heading 1')" :aria-label="tx('Heading 1')" @click="editorCmd('h1')">{{ tx('H1') }}</button>
              <button type="button" class="ed-btn wide" :class="{ on: isActive('h2') }" :title="tx('Heading 2')" :aria-label="tx('Heading 2')" @click="editorCmd('h2')">{{ tx('H2') }}</button>
              <button type="button" class="ed-btn wide" :class="{ on: isActive('h3') }" :title="tx('Heading 3')" :aria-label="tx('Heading 3')" @click="editorCmd('h3')">{{ tx('H3') }}</button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn" :class="{ on: isActive('bullet') }" :title="tx('Bullet List')" :aria-label="tx('Bullet List')" @click="editorCmd('bullet')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
              </button>
              <button type="button" class="ed-btn" :class="{ on: isActive('ordered') }" :title="tx('Numbered List')" :aria-label="tx('Numbered List')" @click="editorCmd('ordered')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h10M3 8h.01M3 12h.01M3 16h.01"/></svg>
              </button>
              <button type="button" class="ed-btn" :class="{ on: isActive('blockquote') }" :title="tx('Quote')" :aria-label="tx('Quote')" @click="editorCmd('blockquote')">"</button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn" :title="tx('Align Left')" :aria-label="tx('Align Left')" @click="editorCmd('alignLeft')">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 5h18v2H3zm0 4h12v2H3zm0 4h18v2H3zm0 4h12v2H3z"/></svg>
              </button>
              <button type="button" class="ed-btn" :title="tx('Align Center')" :aria-label="tx('Align Center')" @click="editorCmd('alignCenter')">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 5h18v2H3zm3 4h12v2H6zm-3 4h18v2H3zm3 4h12v2H6z"/></svg>
              </button>
              <button type="button" class="ed-btn" :title="tx('Align Right')" :aria-label="tx('Align Right')" @click="editorCmd('alignRight')">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 5h18v2H3zm6 4h12v2H9zm-6 4h18v2H3zm6 4h12v2H9z"/></svg>
              </button>
            </div>
            <div class="ed-grp">
              <button type="button" class="ed-btn wide" :title="tx('Insert Table')" :aria-label="tx('Insert Table')" @click="editorCmd('insertTable')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 3v18M6 3h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2z"/></svg>
                {{ tx('Table') }}
              </button>
              <button type="button" class="ed-btn" :title="tx('Add Column Before')" :aria-label="tx('Add Column Before')" @click="editorCmd('addColBefore')">{{ tx('C+') }}</button>
              <button type="button" class="ed-btn" :title="tx('Add Row After')" :aria-label="tx('Add Row After')" @click="editorCmd('addRowAfter')">{{ tx('R+') }}</button>
              <button type="button" class="ed-btn dng" :title="tx('Delete Table')" :aria-label="tx('Delete Table')" @click="editorCmd('deleteTable')">{{ tx('✕T') }}</button>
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
            id="rich-editor"
            ref="editorEl"
            contenteditable="true"
            role="textbox"
            aria-multiline="true"
            :aria-label="tx('Note')"
            class="editor-area"
            :data-placeholder="'Write your analysis, observations or action items for this period...'"
            @input="onEditorInput"
            @keydown="onEditorKeydown"
          ></div>

          <div class="row db-head mt3">
            <span class="mute small">{{ tx('Rich text — supports bold, tables, lists, highlights') }}</span>
            <div class="row gap2">
              <span v-if="noteSaved" class="small pos">{{ tx('✓ Note saved') }}</span>
              <button type="button" class="btn" :disabled="savingNote" @click="saveNote">{{ savingNote ? tx('Saving...') : (editingNoteId ? tx('Update Note') : tx('Save Note')) }}</button>
            </div>
          </div>
        </div>
      </section>

    </template>

    <!-- the takeaway of a top achiever, with a drill-down into one item -->
    <ZvModal
      :open="!!takeawayPopup"
      :title="takeawayPopup ? (takeawaySelected ? takeawaySelected : tx('Top {label}', { label: takeawayPopup.label })) : ''"
      :subtitle="takeawayPopup ? (takeawaySelected ? tx('{label} drill-down analysis', { label: takeawayPopup.label }) : takeawayPopup.top_label + ' — ' + fmt(takeawayPopup.top_value)) : ''"
      @close="takeawayPopup = null"
    >
      <p v-if="takeawayLoading" class="mute">{{ tx('Loading...') }}</p>
      <template v-else-if="takeawayData">
        <div v-if="takeawaySelected" class="row gap2 mb3">
          <button type="button" class="btn btn-line sm" @click="resetTakeaway">{{ tx('← All {label}s', { label: takeawayPopup.label }) }}</button>
          <span class="mute" aria-hidden="true">›</span>
          <strong class="small">{{ takeawaySelected }}</strong>
        </div>
        <div class="db-tk">
          <p class="eyebrow">{{ takeawaySelected ? tx('{label} — Key Stats', { label: takeawaySelected }) : tx('Top {label} — Key Stats', { label: takeawayPopup.label }) }}</p>
          <div class="db-tk-stats">
            <div v-for="stat in takeawayData.stats" :key="stat.label" class="db-tk-stat">
              <span class="mute small">{{ tx(stat.label) }}</span>
              <strong>{{ stat.value }}</strong>
            </div>
          </div>
        </div>
        <p class="eyebrow mt3">{{ takeawaySelected ? tx('Back to full ranking ↓') : tx('Click any row to drill down ↓') }}</p>
        <div class="db-ranks">
          <p class="db-rank-head small mute mb0">
            <span class="db-rank-no">#</span><span class="db-rank-name">{{ tx(takeawayPopup.label) }}</span><span>{{ tx('Loan Amount') }}</span><span>{{ tx('% Share') }}</span>
          </p>
          <button v-for="(row, i) in takeawayData.ranking" :key="i" type="button" class="db-rank"
            :class="{ on: takeawaySelected ? takeawaySelected === row.label : i === 0 }" @click="drillDown(row.label)">
            <span class="db-rank-no">{{ i + 1 }}</span>
            <span class="db-rank-name"><span v-if="i === 0 && !takeawaySelected" class="db-star" aria-hidden="true">★ </span>{{ tx(row.label) }}</span>
            <span class="num">{{ fmt(row.value) }}</span>
            <span class="num mute">{{ row.pct }}%</span>
          </button>
        </div>
      </template>
    </ZvModal>

    <!-- the borrowers of one nature -->
    <ZvModal
      :open="!!naturePopup"
      :title="naturePopup ? natureLabel(naturePopup.label) : ''"
      :subtitle="naturePopup ? tx('{count} borrower(s) — Total: {fmt}', { count: naturePopup.count, fmt: fmt(naturePopup.total_sales) }) : ''"
      @close="naturePopup = null"
    >
      <!-- a long list scrolls inside its frame, under a fixed head -->
      <div v-if="naturePopup" class="tw">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>{{ tx('Borrower Name') }}</th>
              <th class="num">{{ tx('Loan Amount') }}</th>
              <th class="num">{{ tx('% of Total') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(customer, i) in naturePopup.customers" :key="customer.name">
              <td class="mute">{{ i + 1 }}</td>
              <td class="name-cell">{{ customer.name }}</td>
              <td class="num">{{ fmt(customer.sales) }}</td>
              <td class="num">{{ customer.percentage }}%</td>
            </tr>
          </tbody>
        </table>
      </div>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { loadChart } from '@/Utils/loadChart.js'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { chartColours, seriesColour, withAlpha, shade, onThemeChange } from '@/Utils/zvChartColors.js'
import { NOTE_HIGHLIGHTS, NOTE_TABLE_HEAD, NOTE_TABLE_CELL } from '@/Utils/noteEditorStyles.js'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:          Object,
  defaultDateFrom:  String,
  defaultDateTo:    String,
  dimensionFields:  { type: Object, default: () => ({}) },
})

// ── State ──
const loading          = ref(true)
const dateFrom         = ref(props.defaultDateFrom)
const dateTo           = ref(props.defaultDateTo)
const kpis             = ref({})
const breakdowns       = ref([])
const topAchievers     = ref([])
const customerNature   = ref(null)
const insights         = ref([])
const notes            = ref([])
const savingNote       = ref(false)
const noteSaved        = ref(false)
const takeawayPopup    = ref(null)
const takeawayData     = ref(null)
const takeawayLoading  = ref(false)
const takeawaySelected = ref(null)   // which item is drilled into
const naturePopup      = ref(null)
const trendChartCanvas = ref(null)

// Chart.js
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

// SheetJS (XLSX export — loaded on demand)
async function loadSheetJs() {
  if (window.XLSX) return
  await new Promise((resolve, reject) => {
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js'
    s.onload = resolve
    s.onerror = reject
    document.head.appendChild(s)
  })
}

// ── Export breakdown table to Excel ──
async function exportBreakdown(bd) {
  await loadSheetJs()
  const XLSX = window.XLSX

  // Build rows: header + data + totals
  const dataRows = [
    [bd.label, tx('Loan Amount'), '% Share', tx('Accumulated %')],
    ...bd.rows.map(r => [r.label, r.value, r.pct + '%', r.accum + '%']),
    ['Total', bd.rows.reduce((s, r) => s + r.value, 0), '100%', '100%'],
  ]

  const ws = XLSX.utils.aoa_to_sheet(dataRows)

  // Column widths
  ws['!cols'] = [{ wch: 35 }, { wch: 20 }, { wch: 12 }, { wch: 16 }]

  // Number format for Loan Amount column (B2 to B last data row)
  const lastDataRow = bd.rows.length + 1
  for (let i = 2; i <= lastDataRow; i++) {
    if (ws[`B${i}`]) ws[`B${i}`].z = '#,##0.00'
  }

  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, bd.label.slice(0, 31))

  // Auto-named file
  const fileName = [
    props.company.name.replace(/\s+/g, '_'),
    bd.label.replace(/\s+/g, '_'),
    dateFrom.value,
    dateTo.value
  ].join('_') + '.xlsx'

  XLSX.writeFile(wb, fileName)
}

// ── Colours: the charts read the colours of the ZAVERO tokens each time they draw (zvChartColors.js) ──
// a see-through copy of a colour
const alpha = withAlpha
// a lighter and a darker shade, for the gradient of the biggest slice of a donut
const lighten = (colour, amt) => shade(colour, amt)
const darken = (colour, amt) => shade(colour, -amt)
function compactNum(n) {
  if (n >= 1e9) return (n/1e9).toFixed(1) + 'B'
  if (n >= 1e6) return (n/1e6).toFixed(1) + 'M'
  if (n >= 1e3) return (n/1e3).toFixed(0) + 'K'
  return n.toFixed(0)
}

// ── Load dashboard ──
async function loadDashboard() {
  loading.value = true
  destroyAllCharts()
  try {
    const { data } = await axios.get(
     route('company.sales.data', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    kpis.value           = data.kpis
    breakdowns.value     = (data.breakdowns || []).map(bd => ({ ...bd, tab: 'chart' }))
    topAchievers.value   = data.top_achievers || []
    customerNature.value = data.customer_nature || null
    insights.value       = data.insights || []

    // Load saved notes for this date range
    loadNotes()

    // Wait for loading=false + DOM to paint, then render charts
    loading.value = false
    await nextTick()
    await ensureChart()
    await nextTick()

    // Extra tick for v-if="!loading" to fully render canvas elements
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

// Re-render a single breakdown chart when user switches tab back to chart
function onTabChange(bd, idx) {
  bd.tab = 'chart'
  nextTick(() => {
    setTimeout(() => renderSingleBreakdownChart(bd, idx), 50)
  })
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

// ── Trend Line Chart ──
function renderTrendChart(rows) {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  const canvas = trendChartCanvas.value
  if (!canvas || !rows.length) return
  const ctx = canvas.getContext('2d')
  const c = chartColours()

  const labels = rows.map(r => r.period)
  const values = rows.map(r => r.value)
  const growthRates = rows.map((r, i) => {
    if (i === 0) return null
    const prev = rows[i-1].value
    return prev > 0 ? parseFloat(((r.value - prev)/prev*100).toFixed(1)) : null
  })

  trendChart = new Chart(ctx, {
    data: {
      labels,
      datasets: [
        {
          type: 'line',
          label: tx('Loan Disbursements'),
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
              if (ctx.datasetIndex === 0) return ' Disbursements: ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
              return ctx.raw !== null ? ` MoM Growth: ${ctx.raw}%` : ''
            }
          }
        }
      },
      scales: {
        x:  { ticks: { color: c.text, font: { size: 12 } }, grid: { color: c.grid } },
        y:  { position: 'left',  ticks: { color: c.text, font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: c.grid } },
        y2: { position: 'right', ticks: { color: c.tone.green, font: { size: 12 }, callback: v => v + '%' }, grid: { drawOnChartArea: false } },
      }
    }
  })
}

// ── Breakdown Donut Charts ──
function renderAllBreakdownCharts() {
  breakdowns.value.forEach((bd, idx) => {
    if (bd.tab === 'chart') renderSingleBreakdownChart(bd, idx)
  })
}

function renderSingleBreakdownChart(bd, idx) {
  // Destroy old if exists
  if (breakdownCharts[idx]) { breakdownCharts[idx].destroy(); delete breakdownCharts[idx] }

  const canvas = document.getElementById(`breakdown-chart-${idx}`)
  if (!canvas) return

  const ctx  = canvas.getContext('2d')
  const rows = bd.rows.slice(0, 12)
  const total = rows.reduce((s, r) => s + r.value, 0)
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

  breakdownCharts[idx] = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: rows.map(r => r.label),
      datasets: [{
        data: rows.map(r => r.value),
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
      cutout: '62%',
      plugins: {
        legend: {
          position: 'right',
          labels: {
            color: c.ink,
            font: { size: 11 },
            padding: 12,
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
        ctx.font = 'normal 12px sans-serif'
        ctx.fillStyle = c.text
        ctx.textAlign = 'center'
        ctx.textBaseline = 'middle'
        ctx.fillText('TOTAL', cx, cy - 9)
        ctx.font = 'normal 16px sans-serif'
        ctx.fillStyle = c.ink
        ctx.fillText(compactNum(total), cx, cy + 8)
        ctx.restore()
      }
    }]
  })
}

// ── Takeaway popup ──
async function openTakeaway(achiever) {
  takeawayPopup.value    = achiever
  takeawaySelected.value = null
  takeawayData.value     = null
  takeawayLoading.value  = true
  await fetchTakeaway(achiever.field, null)
}

// Drill-down: user clicks a row in the ranking list
async function drillDown(itemLabel) {
  takeawaySelected.value = itemLabel
  takeawayLoading.value  = true
  await fetchTakeaway(takeawayPopup.value.field, itemLabel)
}

// Reset back to top-level (all items)
async function resetTakeaway() {
  takeawaySelected.value = null
  takeawayLoading.value  = true
  await fetchTakeaway(takeawayPopup.value.field, null)
}

async function fetchTakeaway(field, selectedValue) {
  try {
    const { data } = await axios.get(
      route('company.sales.takeaway', { company: props.company.id }),
      {
        params: {
          field,
          selected_value: selectedValue,   // null = show top, string = drill into this value
          date_from: dateFrom.value,
          date_to:   dateTo.value
        }
      }
    )
    takeawayData.value = data
  } catch(e) {
    console.error(e)
  } finally {
    takeawayLoading.value = false
  }
}

// ── Nature popup ──
function openNaturePopup(cat) { naturePopup.value = cat }

// ── Computed ──
const retentionRate = computed(() => {
  if (!customerNature.value) return 0
  const cats = customerNature.value.categories || {}
  const retained = (cats.repeating?.count || 0) + (cats.active?.count || 0)
  const total = Object.values(cats).reduce((s, c) => s + (c.count || 0), 0)
  return total > 0 ? ((retained / total) * 100).toFixed(1) : 0
})

// ── Helpers ──
function fmt(val) {
  const n = parseFloat(val) || 0
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
// the tone of the card of each borrower nature; an unknown nature has none
const NATURE_TONE = { new: 'tone-blue', repeating: 'tone-green', active: 'tone-cyan', stop: 'tone-amber', dead: 'tone-red', stop_reactivated: 'tone-violet' }
function natureBg(label) {
  return NATURE_TONE[label] || ''
}
function natureLabel(label) {
  const map = { new: 'New', repeating: 'Repeating', active: tx('Active (3+ yrs)'), stop: 'Stop', dead: 'Dead', stop_reactivated: 'Reactivated' }
  return map[label] || label
}

// ── Notes & Rich Editor ──
const editorEl       = ref(null)
const editingNoteId  = ref(null)
const activeFormats  = ref({})

async function loadNotes() {
  try {
    const { data } = await axios.get(
      route('company.sales.get-notes', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    notes.value = data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => {
    if (editorEl.value) {
      editorEl.value.innerHTML = cleanHtml(n.note)
      editorEl.value.focus()
    }
  })
  // Scroll to editor
  setTimeout(() => editorEl.value?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100)
}

function cancelEdit() {
  editingNoteId.value = null
  if (editorEl.value) editorEl.value.innerHTML = ''
}

async function deleteNote(id) {
  if (!confirm(tx('Are you sure you want to delete this note?'))) return
  try {
    await axios.delete(route('company.sales.destroy-note', { company: props.company.id, noteId: id }))
    await loadNotes()
  } catch(e) { console.error(e) }
}

async function saveNote() {
  const html = editorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true
  noteSaved.value  = false
  try {
    if (editingNoteId.value) {
      await axios.put(
        route('company.sales.update-note', { company: props.company.id, noteId: editingNoteId.value }),
        { note: html }
      )
    } else {
      await axios.post(
        route('company.sales.store-note', { company: props.company.id }),
        { date_from: dateFrom.value, date_to: dateTo.value, note: html }
      )
    }
    noteSaved.value     = true
    editingNoteId.value = null
    if (editorEl.value) editorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => noteSaved.value = false, 3000)
  } catch(e) { console.error(e) }
  finally { savingNote.value = false }
}

// ── Rich Text Editor Commands ──
function editorCmd(cmd, value = null) {
  const el = editorEl.value
  if (!el) return
  el.focus()

  switch(cmd) {
    case 'bold':           document.execCommand('bold'); break
    case 'italic':         document.execCommand('italic'); break
    case 'underline':      document.execCommand('underline'); break
    case 'strikethrough':  document.execCommand('strikeThrough'); break
    case 'h1':             document.execCommand('formatBlock', false, isActive('h1') ? 'p' : 'h1'); break
    case 'h2':             document.execCommand('formatBlock', false, isActive('h2') ? 'p' : 'h2'); break
    case 'h3':             document.execCommand('formatBlock', false, isActive('h3') ? 'p' : 'h3'); break
    case 'bullet':         document.execCommand('insertUnorderedList'); break
    case 'ordered':        document.execCommand('insertOrderedList'); break
    case 'blockquote':     document.execCommand('formatBlock', false, isActive('blockquote') ? 'p' : 'blockquote'); break
    case 'alignLeft':      document.execCommand('justifyLeft'); break
    case 'alignCenter':    document.execCommand('justifyCenter'); break
    case 'alignRight':     document.execCommand('justifyRight'); break
    case 'undo':           document.execCommand('undo'); break
    case 'redo':           document.execCommand('redo'); break
    case 'highlight':
      document.execCommand('hiliteColor', false, value)
      break
    case 'removeHighlight':
      document.execCommand('hiliteColor', false, 'transparent')
      break
    case 'insertTable':
      insertTable()
      break
    case 'addColBefore':
      tableCmd('addCol')
      break
    case 'addRowAfter':
      tableCmd('addRow')
      break
    case 'deleteTable':
      tableCmd('deleteTable')
      break
  }
  updateActiveFormats()
}

function isActive(format) {
  try {
    switch(format) {
      case 'bold':       return document.queryCommandState('bold')
      case 'italic':     return document.queryCommandState('italic')
      case 'underline':  return document.queryCommandState('underline')
      case 'strikethrough': return document.queryCommandState('strikeThrough')
      case 'bullet':     return document.queryCommandState('insertUnorderedList')
      case 'ordered':    return document.queryCommandState('insertOrderedList')
      case 'blockquote': return !!getSelectionNode('blockquote')
      case 'h1':         return document.queryCommandValue('formatBlock') === 'h1'
      case 'h2':         return document.queryCommandValue('formatBlock') === 'h2'
      case 'h3':         return document.queryCommandValue('formatBlock') === 'h3'
    }
  } catch(e) {}
  return false
}

function getSelectionNode(tag) {
  let node = window.getSelection()?.anchorNode
  while (node && node !== editorEl.value) {
    if (node.nodeName?.toLowerCase() === tag) return node
    node = node.parentNode
  }
  return null
}

function updateActiveFormats() {
  activeFormats.value = {
    bold: isActive('normal'), italic: isActive('italic'),
    underline: isActive('underline'), h1: isActive('h1'),
    h2: isActive('h2'), h3: isActive('h3'),
  }
}

function onEditorInput() { updateActiveFormats() }
function onEditorKeydown(e) {
  if (e.key === 'Tab') {
    e.preventDefault()
    document.execCommand('insertHTML', false, '&nbsp;&nbsp;&nbsp;&nbsp;')
  }
  updateActiveFormats()
}

function insertTable() {
  const rows = 3, cols = 3
  let html = '<table style="border-collapse:collapse;width:100%;margin:8px 0"><tbody>'
  for (let r = 0; r < rows; r++) {
    html += '<tr>'
    for (let c = 0; c < cols; c++) {
      const tag = r === 0 ? 'th' : 'td'
      const style = r === 0
        ? NOTE_TABLE_HEAD + ';text-align:left'
        : NOTE_TABLE_CELL
      html += `<${tag} style="${style}">&nbsp;</${tag}>`
    }
    html += '</tr>'
  }
  html += '</tbody></table><p><br></p>'
  document.execCommand('insertHTML', false, html)
}

function tableCmd(action) {
  const sel = window.getSelection()
  if (!sel?.anchorNode) return
  let cell = sel.anchorNode
  while (cell && !['TD','TH'].includes(cell.nodeName)) cell = cell.parentNode
  if (!cell) return
  const row  = cell.parentNode
  const table = row?.parentNode?.parentNode

  if (action === 'deleteTable' && table) {
    table.remove()
    return
  }
  if (action === 'addRow' && row) {
    const newRow = document.createElement('tr')
    for (let i = 0; i < row.cells.length; i++) {
      const td = document.createElement('td')
      td.style.cssText = NOTE_TABLE_CELL
      td.innerHTML = '&nbsp;'
      newRow.appendChild(td)
    }
    row.parentNode.insertBefore(newRow, row.nextSibling)
  }
  if (action === 'addCol' && table) {
    Array.from(table.rows).forEach((r, ri) => {
      const cellIdx = Array.from(row.cells).indexOf(cell)
      const newCell = document.createElement(ri === 0 ? 'th' : 'td')
      newCell.style.cssText = ri === 0
        ? NOTE_TABLE_HEAD
        : NOTE_TABLE_CELL
      newCell.innerHTML = '&nbsp;'
      r.insertBefore(newCell, r.cells[cellIdx])
    })
  }
}

onMounted(() => loadDashboard())
</script>

<style>
/* Rich editor placeholder */
.editor-area:empty:before {
  content: attr(data-placeholder);
  color: var(--faint);
  pointer-events: none;
}

/* Prose styles inside rendered notes and editor */
.prose-dark h1, .editor-area h1 { font-size:1.4em; font-weight:400; color:var(--ink); margin:12px 0 6px; }
.prose-dark h2, .editor-area h2 { font-size:1.2em; font-weight:400; color:var(--ink); margin:10px 0 4px; }
/* a heading inside a note is text, not a page heading: no ZAVERO heading bar */
.page .prose-dark h2::before, .page .editor-area h2::before { content: none; }
.prose-dark h3, .editor-area h3 { font-size:1.05em; font-weight:400; color:var(--ink); margin:8px 0 4px; }
.prose-dark p,  .editor-area p  { margin: 4px 0; }
.prose-dark ul, .editor-area ul { list-style:disc; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark ol, .editor-area ol { list-style:decimal; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark blockquote, .editor-area blockquote {
  border-left:3px solid var(--blue); padding-left:12px;
  color:var(--mute); font-style:italic; margin:8px 0;
}
.prose-dark table, .editor-area table { border-collapse:collapse; width:100%; margin:8px 0; }
.prose-dark td, .prose-dark th,
.editor-area td, .editor-area th   { border:1px solid var(--line); padding:8px 12px; }
/* the ZAVERO cell is one line with "...": the text of a note's table wraps */
:is(.prose-dark, .editor-area) :is(td, th) { max-width:none; overflow:visible; overflow-wrap:anywhere; white-space:normal; }
.prose-dark th, .editor-area th    { background:var(--blue-soft); color:var(--blue-ink); font-weight:400; }
.prose-dark td, .editor-area td    { background:var(--card); color:var(--ink); }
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

.db-k1 { color: var(--k1); }
.db-k3 { color: var(--k3); }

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
  margin-bottom: var(--s4);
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

/* the borrower natures, each card in its tone */
.nat-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 160px), 1fr));
  gap: var(--s3);
  margin-bottom: var(--s3);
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

/* the retention figures under the cards */
.db-ret {
  display: flex;
  flex-wrap: wrap;
  gap: var(--s3) var(--s5);
}

.db-ret > div {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.db-ret b {
  color: color-mix(in srgb, var(--tone, var(--ink)) 72%, var(--ink));
  font-size: 20px;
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

.ed-btn.on {
  background: var(--sec-btn);
  color: white;
}

.ed-btn.dng {
  color: var(--red-ink);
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
}

.editor-area:focus {
  border-color: var(--blue);
}

/* the takeaway */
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

.db-rank-head {
  display: flex;
  gap: var(--s3);
  padding: 0 12px;
  font-weight: 600;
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

.db-star {
  color: var(--amber-ink);
}
</style>

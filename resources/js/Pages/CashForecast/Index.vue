<template>
  <Head :title="`Cash Forecast — ${company.name}`" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-statements`" class="small cf-back">← Back to Financial Statement</Link>
        <h2><span aria-hidden="true">💧</span> Cash Flow Forecast</h2>
        <p class="lead mb0">{{ company.name }} · 12-month outlook</p>
      </div>
      <div class="actions">
        <div class="fld cf-statement">
          <label for="cf-statement" class="small mute">Based on statement</label>
          <select id="cf-statement" v-model="selectedStatementId" class="sel" @change="changeStatement">
            <option v-for="s in allStatements" :key="s.id" :value="s.id">{{ s.label }}</option>
          </select>
        </div>
        <a :href="`/companies/${company.id}/sales`" class="btn btn-line">Sales Dashboard</a>
        <a :href="`/companies/${company.id}/expenses`" class="btn btn-line">Expenses Dashboard</a>
      </div>
    </div>

    <div class="cf-page">
      <div class="tiles cf-tiles">
        <div class="tile ok">
          <span>Total Cash In</span>
          <b class="num">{{ formatNum(kpis.totalIn) }}</b>
          <span>over 12 months</span>
        </div>
        <div class="tile bad">
          <span>Total Cash Out</span>
          <b class="num">{{ formatNum(kpis.totalOut) }}</b>
          <span>over 12 months</span>
        </div>
        <div class="tile" :class="kpis.netTotal >= 0 ? 'ok' : 'bad'">
          <span>Net Position</span>
          <b class="num">{{ kpis.netTotal >= 0 ? '+' : '' }}{{ formatNum(kpis.netTotal) }}</b>
          <span>12-month net</span>
        </div>
        <div class="tile" :class="kpis.accumulated >= 0 ? 'cf-blue' : 'bad'">
          <span>Accumulated End</span>
          <b class="num">{{ formatNum(kpis.accumulated) }}</b>
          <span>cumulative cash</span>
        </div>
      </div>

      <!-- the chart -->
      <section class="card">
        <div class="row cf-head">
          <h3 class="mb0"><span aria-hidden="true">📈</span> Net Cash &amp; Accumulated Balance</h3>
          <div class="chart-leg">
            <span class="cf-leg-net"><i aria-hidden="true"></i>Net Cash / Month</span>
            <span class="cf-leg-acc"><i aria-hidden="true"></i>Accumulated</span>
          </div>
        </div>
        <div class="cf-chart">
          <canvas ref="chartCanvas" role="img" aria-label="Net cash per month and the accumulated balance"></canvas>
        </div>
      </section>

      <!-- the months -->
      <section class="card">
        <h3><span aria-hidden="true">📋</span> Monthly Breakdown</h3>
        <div class="tw nomax cf-grid">
          <table>
            <thead>
              <tr>
                <th>Month</th>
                <th class="num">Cash In</th>
                <th class="num">Cash Out</th>
                <th class="num">Net</th>
                <th class="num">Accumulated</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in grid" :key="row.month">
                <td><strong>{{ row.label }}</strong></td>
                <td class="num pos">{{ row.cash_in > 0 ? formatNum(row.cash_in) : '—' }}</td>
                <td class="num neg">{{ row.cash_out > 0 ? formatNum(row.cash_out) : '—' }}</td>
                <td class="num cf-strong" :class="row.net >= 0 ? 'cf-blue' : 'neg'">{{ row.net >= 0 ? '+' : '' }}{{ formatNum(row.net) }}</td>
                <td class="num cf-strong" :class="row.accumulated >= 0 ? 'pos' : 'neg'">{{ formatNum(row.accumulated) }}</td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="tot">
                <td>Total</td>
                <td class="num pos">{{ formatNum(kpis.totalIn) }}</td>
                <td class="num neg">{{ formatNum(kpis.totalOut) }}</td>
                <td class="num" :class="kpis.netTotal >= 0 ? 'cf-blue' : 'neg'">{{ kpis.netTotal >= 0 ? '+' : '' }}{{ formatNum(kpis.netTotal) }}</td>
                <td class="num" :class="kpis.accumulated >= 0 ? 'pos' : 'neg'">{{ formatNum(kpis.accumulated) }}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <div class="cf-two">
        <!-- the settlements from the balance sheet -->
        <section class="card">
          <div class="row cf-head">
            <div>
              <h3 class="mb0"><span aria-hidden="true">🏦</span> Balance Sheet Settlements</h3>
              <p class="mute small mb0">From line item schedules on the financial statement</p>
            </div>
            <Link v-if="activeStatement" :href="`/companies/${company.id}/financial-statements/${activeStatement.id}/edit`" class="btn btn-line sm">Edit Schedules →</Link>
          </div>
          <div v-if="!settlementData.length" class="cf-empty">
            <p class="mute small mb0">No settlement schedules yet.</p>
            <p class="mute small mb0">Edit the financial statement and add monthly schedules to balance sheet line items.</p>
          </div>
          <ul v-else class="cf-list">
            <li v-for="item in settlementData" :key="item.line_item_id">
              <div class="row cf-item-head">
                <span><strong>{{ item.line_item_label }}</strong> <span class="small mute">{{ item.section_label }}</span></span>
                <span class="badge" :class="flowBadge(item.cash_direction)">{{ item.cash_direction === 'in' ? '↑ In' : '↓ Out' }}</span>
              </div>
              <div class="cf-chips">
                <span v-for="sch in item.schedules.filter(s => s.amount > 0)" :key="sch.month" class="cf-chip"><span class="mute">{{ formatMonthLabel(sch.month) }}:</span> <b class="num">{{ formatNum(sch.amount) }}</b></span>
              </div>
            </li>
          </ul>
        </section>

        <!-- the manual entries -->
        <section class="card">
          <div class="row cf-head">
            <div>
              <h3 class="mb0"><span aria-hidden="true">✏️</span> Manual Forecast Entries</h3>
              <p class="mute small mb0">Additional cash flows not in the balance sheet</p>
            </div>
            <button type="button" class="btn sm" @click="openNewEntry">+ Add Entry</button>
          </div>
          <p v-if="!localEntries.length" class="mute small tc mb0 cf-empty">No manual entries yet. Click "Add Entry" to add a forecast cash flow.</p>
          <ul v-else class="cf-list cf-entries">
            <li v-for="entry in localEntries" :key="entry.id" class="cf-entry">
              <div class="cf-entry-main">
                <div class="row gap2 cf-entry-tags">
                  <strong :class="flowClass(entry.type)">{{ entry.type === 'in' ? '↑' : '↓' }} {{ entry.description }}</strong>
                  <span class="badge cf-cat">{{ entry.category }}</span>
                  <span v-if="entry.is_recurring" class="badge cf-rec">🔁 recurring</span>
                </div>
                <p class="small mute mb0">{{ formatMonthLabel(entry.month) }}<span v-if="entry.is_recurring && entry.recurring_end_month"> → {{ formatMonthLabel(entry.recurring_end_month) }}</span> · <b class="cf-amount-text">{{ formatNum(entry.amount) }} {{ company.currency }}</b></p>
                <p v-if="entry.notes" class="small mute mb0 cf-notes">{{ entry.notes }}</p>
              </div>
              <div class="cf-tools">
                <button type="button" class="cf-ic" :aria-label="'Edit ' + entry.description" :title="'Edit ' + entry.description" @click="editEntry(entry)">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                </button>
                <button type="button" class="cf-ic dng" :aria-label="'Delete ' + entry.description" :title="'Delete ' + entry.description" @click="deleteEntry(entry.id)">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                </button>
              </div>
            </li>
          </ul>
        </section>
      </div>
    </div>

    <!-- add or edit an entry -->
    <ZvModal :open="entryModal.open" :title="entryModal.id ? 'Edit Entry' : 'New Forecast Entry'" dismiss="none" @close="entryModal.open = false">
      <div class="cf-form">
        <div class="fld">
          <span id="cf-direction-label" class="fld-label">Direction</span>
          <div class="cf-dirs" role="group" aria-labelledby="cf-direction-label">
            <button v-for="t in DIRECTIONS" :key="t.key" type="button" class="btn" :class="entryModal.form.type === t.key ? t.chosen : 'btn-line'" :aria-pressed="String(entryModal.form.type === t.key)" @click="entryModal.form.type = t.key">{{ t.label }}</button>
          </div>
        </div>
        <div class="fld">
          <label class="fld-label" for="cf-description">Description *</label>
          <input id="cf-description" v-model="entryModal.form.description" type="text" placeholder="e.g. Loan repayment to bank" class="inp" />
        </div>
        <div class="cf-pair">
          <div class="fld">
            <label class="fld-label" for="cf-amount">Amount * <span class="mute">({{ company.currency }})</span></label>
            <input id="cf-amount" v-model.number="entryModal.form.amount" type="number" min="0" step="0.01" class="inp" />
          </div>
          <div class="fld">
            <label class="fld-label" for="cf-category">Category *</label>
            <select id="cf-category" v-model="entryModal.form.category" class="sel">
              <option value="operating">Operating</option>
              <option value="investing">Investing</option>
              <option value="financing">Financing</option>
            </select>
          </div>
        </div>
        <div class="fld">
          <label class="fld-label" for="cf-month">Month *</label>
          <input id="cf-month" v-model="entryModal.form.month" type="month" class="inp" />
        </div>
        <div class="cf-recurring">
          <span class="row gap2">
            <input id="cf-recurring" v-model="entryModal.form.is_recurring" type="checkbox" role="switch" class="cf-switch" />
            <label for="cf-recurring" class="small"><span aria-hidden="true">🔁</span> Recurring monthly</label>
          </span>
          <div v-if="entryModal.form.is_recurring" class="fld">
            <label class="fld-label" for="cf-until">Repeat until (month)</label>
            <input id="cf-until" v-model="entryModal.form.recurring_end_month" type="month" class="inp" />
          </div>
        </div>
        <div class="fld">
          <label class="fld-label" for="cf-notes">Notes</label>
          <textarea id="cf-notes" v-model="entryModal.form.notes" rows="2" placeholder="Optional..." class="inp"></textarea>
        </div>
        <p v-if="entryModal.error" class="note bad small mb0">{{ entryModal.error }}</p>
      </div>
      <template #footer>
        <button type="button" class="btn btn-line" @click="entryModal.open = false">Cancel</button>
        <button type="button" class="btn" :disabled="entryModal.saving" @click="saveEntry">{{ entryModal.saving ? 'Saving...' : 'Save Entry' }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { chartColours, withAlpha, onThemeChange } from '@/Utils/zvChartColors.js'

const props = defineProps({
  company:         Object,
  allStatements:   Array,
  activeStatement: Object,
  forecastMonths:  Array,
  settlementData:  Array,
  manualEntries:   Array,
  grid:            Array,
})

const selectedStatementId = ref(props.activeStatement?.id ?? null)
const localEntries        = ref([...props.manualEntries])
watch(() => props.manualEntries, (newEntries) => {
  localEntries.value = [...newEntries]
}, { deep: true })
const chartCanvas         = ref(null)
let   chartInstance       = null

// ── KPIs ──
const kpis = computed(() => {
  const totalIn  = props.grid.reduce((s, r) => s + r.cash_in,  0)
  const totalOut = props.grid.reduce((s, r) => s + r.cash_out, 0)
  const last     = props.grid[props.grid.length - 1]
  return {
    totalIn,
    totalOut,
    netTotal:    totalIn - totalOut,
    accumulated: last?.accumulated ?? 0,
  }
})

// ── Change statement ──
function changeStatement() {
  router.visit(`/companies/${props.company.id}/cash-forecast/${selectedStatementId.value}`)
}

// ── Chart ──
// the chart follows the light and the dark theme
let stopThemeWatch = () => {}
onMounted(async () => {
  await nextTick()
  buildChart()
  stopThemeWatch = onThemeChange(() => { if (chartInstance) buildChart() })
})
onBeforeUnmount(() => stopThemeWatch())

watch(() => props.grid, async () => {
  await nextTick()
  buildChart()
}, { deep: true })

function buildChart() {
  if (!chartCanvas.value) return

  const labels  = props.grid.map(r => r.label)
  const netData = props.grid.map(r => r.net)
  const accData = props.grid.map(r => r.accumulated)

  // Destroy existing
  if (chartInstance) { chartInstance.destroy(); chartInstance = null }

  const ctx = chartCanvas.value.getContext('2d')

  // Use Chart.js from CDN (loaded globally in the app, or import)
  if (typeof Chart === 'undefined') {
    // Fallback: load Chart.js dynamically
    const script = document.createElement('script')
    script.src = 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js'
    script.onload = () => renderChart(ctx, labels, netData, accData)
    document.head.appendChild(script)
  } else {
    renderChart(ctx, labels, netData, accData)
  }
}

function renderChart(ctx, labels, netData, accData) {
  const c = chartColours()
  chartInstance = new Chart(ctx, {
    type: 'line',
    data: {
      labels,
      datasets: [
        {
          label:            'Net Cash / Month',
          data:             netData,
          borderColor:      c.tone.blue,
          backgroundColor:  withAlpha(c.tone.blue, 0.08),
          borderWidth:      2,
          pointRadius:      4,
          pointBackgroundColor: c.tone.blue,
          tension:          0.3,
          fill:             true,
          yAxisID:          'y',
        },
        {
          label:            'Accumulated Balance',
          data:             accData,
          borderColor:      c.tone.green,
          backgroundColor:  'transparent',
          borderWidth:      2.5,
          borderDash:       [5, 4],
          pointRadius:      4,
          pointBackgroundColor: c.tone.green,
          tension:          0.3,
          fill:             false,
          yAxisID:          'y',
        },
      ],
    },
    options: {
      responsive:          true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend:  { display: false },
        tooltip: {
          backgroundColor: c.card,
          borderColor:     c.grid,
          borderWidth:     1,
          titleColor:      c.ink,
          bodyColor:       c.text,
          callbacks: {
            label: ctx => ` ${ctx.dataset.label}: ${Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })}`,
          },
        },
      },
      scales: {
        x: {
          grid:  { color: c.grid },
          ticks: { color: c.text, font: { size: 11 } },
        },
        y: {
          grid:  { color: c.grid },
          ticks: { color: c.text, font: { size: 11 },
            callback: v => Number(v).toLocaleString('en-US', { notation: 'compact', maximumFractionDigits: 1 }),
          },
        },
      },
    },
  })
}

// ── Entry Modal ──
const entryModal = ref({
  open:  false,
  id:    null,
  saving: false,
  error: '',
  form: {
    type:                 'in',
    category:             'operating',
    description:          '',
    amount:               0,
    month:                '',
    is_recurring:         false,
    recurring_end_month:  '',
    notes:                '',
  },
})

function openNewEntry() {
  const firstMonth = props.forecastMonths?.[0] ?? ''
  entryModal.value = {
    open: true, id: null, saving: false, error: '',
    form: {
      type: 'in', category: 'operating', description: '',
      amount: 0, month: firstMonth, is_recurring: false,
      recurring_end_month: '', notes: '',
    },
  }
}

function editEntry(entry) {
  entryModal.value = {
    open: true, id: entry.id, saving: false, error: '',
    form: { ...entry },
  }
}

async function saveEntry() {
  const f = entryModal.value.form
  if (!f.description || !f.amount || !f.month) {
    entryModal.value.error = 'Description, amount and month are required.'
    return
  }
  entryModal.value.saving = true
  entryModal.value.error  = ''

  const xsrfToken = decodeURIComponent(
    (document.cookie.split(';').map(c => c.trim()).find(c => c.startsWith('XSRF-TOKEN=')) || '')
    .split('=').slice(1).join('=')
  )
  const isEdit = !!entryModal.value.id
  const url       = isEdit
    ? `/companies/${props.company.id}/cash-forecast/entries/${entryModal.value.id}`
    : `/companies/${props.company.id}/cash-forecast/entries`

  try {
    const res = await fetch(url, {
      method:  isEdit ? 'PUT' : 'POST',
      headers: {
        'Content-Type':    'application/json',
        'Accept':          'application/json',
        'X-XSRF-TOKEN':    xsrfToken,
        'X-Requested-With':'XMLHttpRequest',
      },
      body: JSON.stringify({
        ...f,
        amount: String(f.amount),
        financial_statement_id: props.activeStatement?.id ?? null,
      }),
    })

    if (res.ok) {
      const data = await res.json()
      entryModal.value.open = false
      // Reload page to recalculate grid
      router.reload({ only: ['grid', 'manualEntries'] })
    } else {
      entryModal.value.error = 'Failed to save. Please check your inputs.'
    }
  } finally {
    entryModal.value.saving = false
  }
}

async function deleteEntry(id) {
  if (!confirm('Delete this entry?')) return
  const xsrfToken2 = decodeURIComponent((document.cookie.split(';').map(c=>c.trim()).find(c=>c.startsWith('XSRF-TOKEN='))||'').split('=').slice(1).join('='))
  await fetch(`/companies/${props.company.id}/cash-forecast/entries/${id}`, {
    method: 'DELETE',
    headers: { 'X-XSRF-TOKEN': xsrfToken2, 'X-Requested-With': 'XMLHttpRequest' },
  })
  router.reload({ only: ['grid', 'manualEntries'] })
}

// ── Helpers ──
// cash coming in is green, cash going out red
const flowClass = dir => (dir === 'in' ? 'pos' : 'neg')
const flowBadge = dir => (dir === 'in' ? 'b-green' : 'b-red')
// the two directions of an entry, each with the look of its button when chosen
const DIRECTIONS = [
  { key: 'in',  label: '↑ Cash In',  chosen: 'cf-dir-in' },
  { key: 'out', label: '↓ Cash Out', chosen: 'btn-red' },
]

function formatMonthLabel(ym) {
  if (!ym) return ''
  const [y, m] = ym.split('-')
  return new Date(+y, +m - 1, 1).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
}

function formatNum(val) {
  if (val === null || val === undefined) return '—'
  return parseFloat(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
.cf-back {
  display: inline-block;
  margin-bottom: 4px;
  color: var(--mute);
}

.cf-back:hover {
  color: var(--ink);
}

.cf-statement {
  gap: 2px;
}

.cf-statement {
  min-width: 0;
  max-width: 100%;
}

.cf-statement .sel {
  width: 100%;
  min-width: 208px;
}

.cf-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.cf-page .card,
.cf-page .tiles {
  margin-bottom: 0;
}

.cf-tiles {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
}

.cf-tiles > .tile > b {
  font-size: 22px;
}

.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.bad { --tc: var(--red); }
.tiles > .tile.bad > b { color: var(--red-ink); }
.tiles > .tile.cf-blue { --tc: var(--k1); }

.cf-head {
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.cf-chart {
  position: relative;
  height: 256px;
}

.cf-leg-net i { color: var(--k1); }
.cf-leg-acc i { border-top-style: dashed; color: var(--k3); }

.cf-blue { color: var(--blue-ink); }
.cf-strong { font-weight: 700; }

/* the total row keeps the colours of its figures */
.cf-grid tr.tot td.pos { color: var(--pos); }
.cf-grid tr.tot td.neg { color: var(--neg); }
.cf-grid tr.tot td.cf-blue { color: var(--blue-ink); }

.cf-two {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: var(--s4);
}

.cf-empty {
  padding: var(--s5) 0;
  text-align: center;
}

.cf-list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.cf-list > li {
  padding: 12px 0;
  border-top: 1px solid var(--line);
}

.cf-list > li:first-child {
  border-top: 0;
}

.cf-item-head {
  justify-content: space-between;
  gap: var(--s2);
  margin-bottom: 6px;
}

.cf-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cf-chip {
  padding: 3px 8px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
  font-size: 12px;
}

.cf-entries {
  max-height: 384px;
  overflow-y: auto;
}

.cf-entry {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s3);
}

.cf-entry-main {
  min-width: 0;
}

.cf-entry-tags {
  flex-wrap: wrap;
}

.cf-cat {
  background: var(--surface-3);
  color: var(--mute);
}

.cf-rec {
  background: color-mix(in srgb, var(--k4) 14%, var(--card));
  color: color-mix(in srgb, var(--k4) 70%, var(--ink));
}

.cf-amount-text {
  color: var(--ink);
}

.cf-notes {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cf-tools {
  display: flex;
  flex-shrink: 0;
  gap: 4px;
}

.cf-ic {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
  color: var(--mute);
  cursor: pointer;
}

.cf-ic:hover {
  background: var(--surface-3);
  color: var(--ink);
}

.cf-ic.dng:hover {
  background: var(--red-soft);
  color: var(--red-ink);
}

.cf-ic svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

/* the entry form */
.cf-form {
  display: grid;
  gap: var(--s4);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.cf-dirs {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s2);
}

.cf-dirs .btn {
  justify-content: center;
}

.btn.cf-dir-in {
  border-color: var(--green);
  background: var(--green);
  color: var(--card);
}

.cf-pair {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--s3);
}

.cf-recurring {
  display: grid;
  gap: var(--s3);
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.cf-switch {
  position: relative;
  flex-shrink: 0;
  width: 36px;
  height: 20px;
  margin: 0;
  border-radius: 999px;
  background: var(--line-2);
  cursor: pointer;
  appearance: none;
}

.cf-switch::after {
  position: absolute;
  top: 2px;
  inset-inline-start: 2px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--card);
  content: "";
  transition: inset-inline-start 0.15s;
}

.cf-switch:checked {
  background: var(--k4);
}

.cf-switch:checked::after {
  inset-inline-start: 18px;
}

.cf-switch:focus-visible {
  outline: 2px solid var(--blue);
  outline-offset: 2px;
}
</style>

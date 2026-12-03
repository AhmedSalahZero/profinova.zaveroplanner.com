<template>
  <Head :title="tx('Securitization — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="securitization" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Securitization') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Securitization Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
      </div>
    </div>

    <div class="sec-page">

        <!-- ══ SECTION 1 — INPUT GRID ════════════════════════════════════════ -->
        <section class="card">
          <div class="row gap2">
            <h3 class="mb0">{{ tx('Section 1 — Securitization Entries') }}</h3>
            <span class="badge b-red">{{ tx('Last Step — Always') }}</span>
          </div>

          <!-- No streams warning -->
          <p v-if="eligibleStreams.length === 0" class="empty-state">
            {{ tx('No eligible revenue streams found for this study. Securitization is available for: Leasing, Ijara Mortgage, Portfolio Mortgage, Microfinance, Direct Factoring, Consumer Finance.') }}
          </p>

          <!-- Duplicate warning banner -->
          <div v-if="hasDuplicates" class="note dup-note mt3">
            <strong>{{ tx('Duplicate entries detected.') }}</strong>
            {{ tx('Two or more rows share the same Revenue Stream and Disbursement Month — this would cause double-counting in the calculation. Please change the stream or disbursement month on the highlighted rows before saving.') }}
          </div>

          <div class="tw nomax mt3">
            <table class="entry-table">
              <thead>
                <tr>
                  <th class="action-col"><span class="vh">{{ tx('Remove') }}</span></th>
                  <th>{{ tx('Revenue Stream') }}</th>
                  <th>{{ tx('Disbursement Date') }}</th>
                  <th>{{ tx('Securitization Date') }}</th>
                  <th class="num">{{ tx('Annual Discount Rate %') }}</th>
                  <th class="num">{{ tx('Collection Revenue Rate %') }}</th>
                  <th class="num">{{ tx('MTLs Early Settlement Rate %') }}</th>
                  <th class="num">{{ tx('Securitization Expense (EGP)') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, idx) in rows" :key="idx">
                  <tr :class="{ 'dup-row': duplicateWarnings[idx] }">
                    <!-- Delete -->
                    <td class="tc">
                      <button type="button" class="xbtn" :title="tx('Remove entry')" @click="askRemoveRow(idx)">✕</button>
                    </td>

                    <!-- Revenue Stream dropdown -->
                    <td>
                      <select v-model="row.revenue_stream" data-test="sec-stream" class="sel wide-select">
                        <option v-for="s in eligibleStreamOptions" :key="s.key" :value="s.key">{{ tx(s.label) }}</option>
                      </select>
                    </td>

                    <!-- Disbursement Date (month picker) -->
                    <td>
                      <select v-model="row.disbursement_date" class="sel wide-select">
                        <option value="">{{ tx('— Select month —') }}</option>
                        <option v-for="m in studyMonths" :key="m.value" :value="m.value" :disabled="m.beforeOperation" :title="m.beforeOperation ? beforeOperationTitle(study) : undefined">{{ tx(m.label) }}</option>
                      </select>
                    </td>

                    <!-- Securitization Date -->
                    <td>
                      <select v-model="row.securitization_date" class="sel wide-select">
                        <option value="">{{ tx('— Select month —') }}</option>
                        <option v-for="m in studyMonths" :key="m.value" :value="m.value + '-01'" :disabled="m.beforeOperation || soldBeforeLent(row, m)" :title="m.beforeOperation ? beforeOperationTitle(study) : (soldBeforeLent(row, m) ? tx('Loans are sold once they are lent: choose the disbursement month or a later one.') : undefined)">{{ tx(m.label) }}</option>
                      </select>
                    </td>

                    <td class="num">
                      <CopyInput v-model="row.annual_discount_rate" input-class="rate-input" :min="0" :max="100" step="0.01" suffix="%" :copy="false" />
                    </td>
                    <td class="num">
                      <CopyInput v-model="row.collection_revenue_rate" input-class="rate-input" :min="0" :max="100" step="0.01" suffix="%" :copy="false" />
                    </td>
                    <td class="num">
                      <CopyInput v-model="row.mtl_early_settlement_rate" input-class="rate-input" :min="0" :max="100" step="0.01" suffix="%" :copy="false" />
                    </td>

                    <!-- Securitization Expense -->
                    <td class="num">
                      <input type="number" v-model.number="row.securitization_expense" min="0" step="1" class="inp amount-input" />
                    </td>
                  </tr>

                  <!-- Inline duplicate warning for this row -->
                  <tr v-if="duplicateWarnings[idx]" class="dup-warning-row">
                    <td colspan="8">
                      {{ tx('⚠ Duplicate: another row already uses') }} <strong>{{ streamLabel(row.revenue_stream) }}</strong> {{ tx('with disbursement month') }}
                      <strong>{{ row.disbursement_date }}</strong>{{ tx('. Change the stream or disbursement month to resolve.') }}
                    </td>
                  </tr>
                </template>

                <!-- Empty state -->
                <tr v-if="rows.length === 0">
                  <td colspan="8" class="empty-state">
                    {{ tx('No securitization entries yet. Click "+ Add Stream" to begin.') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <button type="button" class="btn btn-line sm mt3" @click="addRow">{{ tx('+ Add Stream') }}</button>

          <!-- Info box -->
          <div class="note bad mt3">
            <strong>{{ tx('How securitization works:') }}</strong>
            {{ tx('Select a revenue stream and the month loans were disbursed. Enter the securitization date — all installments from that date onward will be discounted to NPV. Once calculated, the affected loans are virtually tagged: their future interest income, outstanding portfolio, and bank facility balances are zeroed in all financial statements. Deleting a row here fully reverts everything to normal.') }}
          </div>
        </section>

        <!-- ══ SECTION 2 — RESULTS TABLE ═════════════════════════════════════ -->
        <section v-if="hasResults" class="card">
          <h3>{{ tx('Section 2 — Securitization Calculation Results') }}</h3>
          <button type="button" class="btn btn-line sm mt2" @click="resultsVisible = !resultsVisible">
            {{ resultsVisible ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="resultsVisible" class="tw nomax mt3">
            <table class="results-table">
              <thead>
                <tr>
                  <th>{{ tx('Revenue Stream') }}</th>
                  <th class="tc">{{ tx('Disb. Month') }}</th>
                  <th class="num">{{ tx('Disbursement Amount') }}</th>
                  <th class="num">{{ tx('Schedule Amounts') }}</th>
                  <th class="tc">{{ tx('Sec. Date') }}</th>
                  <th class="num">{{ tx('Net Present Value') }}</th>
                  <th class="num">{{ tx('Profit / Loss') }}</th>
                  <th class="num">{{ tx('Collection Revenue') }}</th>
                  <th class="num">{{ tx('Settlement Expense') }}</th>
                  <th class="num">{{ tx('Sec. Expense') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(res, idx) in resultRows" :key="idx">
                  <tr>
                    <td>
                      <span class="badge stream-badge" :class="'s-' + res.revenue_stream">{{ streamLabel(res.revenue_stream) }}</span>
                    </td>
                    <td class="tc">{{ fmtYearMonth(res.disbursement_date) }}</td>
                    <td class="num">{{ fmt(res.disbursement_amount) }}</td>
                    <td class="num">{{ fmt(res.schedule_amounts) }}</td>
                    <td class="tc">{{ fmtDate(res.securitization_date) }}</td>
                    <td class="num npv">{{ fmt(res.net_present_value) }}</td>
                    <td class="num pl-cell" :class="res.profit_or_loss >= 0 ? 'pos' : 'neg'">
                      {{ res.profit_or_loss >= 0 ? '+' : '' }}{{ fmt(res.profit_or_loss) }}
                    </td>
                    <!-- Collection Revenue (with expand toggle) -->
                    <td class="num">
                      <span class="ink-amber">{{ fmt(res.collection_revenue_total) }}</span>
                      <button v-if="res.collection_revenue_total > 0" type="button" class="btn btn-line sm coll-toggle"
                        :aria-expanded="!!expandedColl[idx]" @click="toggleCollExpand(idx)">
                        {{ expandedColl[idx] ? '▲' : '▼' }}
                      </button>
                    </td>
                    <td class="num neg">{{ res.settlement_expense > 0 ? fmt(res.settlement_expense) : '—' }}</td>
                    <td class="num neg">{{ res.securitization_expense > 0 ? fmt(res.securitization_expense) : '—' }}</td>
                  </tr>

                  <!-- Monthly collection revenue breakdown (expandable) -->
                  <tr v-if="expandedColl[idx] && res.collection_revenue_total > 0" class="coll-row">
                    <td colspan="10">
                      <p class="eyebrow mb2">{{ tx('Monthly Collection Revenue Breakdown') }}</p>
                      <div class="coll-scroll">
                        <table class="coll-table">
                          <thead>
                            <tr>
                              <th v-for="(amt, ym) in res.collection_revenue_monthly" :key="ym" class="num">{{ fmtYearMonth(ym) }}</th>
                            </tr>
                          </thead>
                          <tbody>
                            <tr>
                              <td v-for="(amt, ym) in res.collection_revenue_monthly" :key="ym" class="num ink-amber">{{ fmtCompact(amt) }}</td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </td>
                  </tr>
                </template>

                <!-- Grand Total row -->
                <tr class="tot">
                  <td colspan="2">{{ tx('TOTAL') }}</td>
                  <td class="num">{{ fmt(totals.disbursement_amount) }}</td>
                  <td class="num">{{ fmt(totals.schedule_amounts) }}</td>
                  <td></td>
                  <td class="num npv">{{ fmt(totals.net_present_value) }}</td>
                  <td class="num pl-cell" :class="totals.profit_or_loss >= 0 ? 'pos' : 'neg'">
                    {{ totals.profit_or_loss >= 0 ? '+' : '' }}{{ fmt(totals.profit_or_loss) }}
                  </td>
                  <td class="num ink-amber">{{ fmt(totals.collection_revenue_total) }}</td>
                  <td class="num neg">{{ fmt(totals.settlement_expense) }}</td>
                  <td class="num neg">{{ fmt(totals.securitization_expense) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Impact Note -->
          <div v-show="resultsVisible" class="impact-grid mt3">
            <div class="note bad">
              <strong>{{ tx('Balance Sheet Impact') }}</strong>
              <p>{{ tx('Outstanding portfolio and bank facility balances are zeroed from the securitization date onward for all securitized cohorts.') }}</p>
            </div>
            <div class="note bad">
              <strong>{{ tx('Income Statement Impact') }}</strong>
              <p>{{ tx('All future interest income and bank interest expense for securitized loans are zeroed. Collection revenue and P&L gain/loss are recorded instead.') }}</p>
            </div>
            <div class="note bad">
              <strong>{{ tx('Early Settlement Cost') }}</strong>
              <p>{{ tx('MTL early settlement fees are expensed in full in the securitization month. This is a one-time P&L charge per facility settled.') }}</p>
            </div>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="busy || hasDuplicates" @click="saveRows">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="busy || rows.length === 0 || hasDuplicates" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <!-- Save & Next → Manpower (Securitization is always the last stream) -->
          <button type="button" class="btn" :disabled="busy || hasDuplicates" @click="saveAndNext">
            {{ tx('Save & Next') }}
            <span class="small">{{ tx(nextStream.label) }}</span>
          </button>
        </div>

    </div>

    <ZvModal :open="removeIndex !== null" :title="tx('Remove entry')" @close="removeIndex = null">
      <p class="mute">{{ tx('Remove this securitization entry?') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="removeIndex = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="confirmRemoveRow">{{ tx('Remove') }}</button>
      </template>
    </ZvModal>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import CopyInput from '@/Components/Zavero/CopyInput.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { operationStartIndex, beforeOperationTitle, studyTotalMonths } from '@/Utils/studyCalendar.js'
import { tx } from '@/i18n/tx'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:         { type: Object, required: true },
  study:           { type: Object, required: true },
  revenueStreams:  { type: Array,  default: () => [] },
  eligibleStreams: { type: Array,  default: () => [] },  // ['leasing','ijara_mortgage',...]
  configs:         { type: Array,  default: () => [] },
  results:         { type: Object, default: () => ({}) }, // keyed by config_id
  sectionStatuses: { type: Object, default: () => ({}) },
})

// ── Stream metadata ───────────────────────────────────────────────────────────
// each stream's badge colour is its class s-<key> (the style block); an unknown stream is a plain badge
const STREAM_META = {
  leasing:            { label: tx('Leasing') },
  ijara_mortgage:     { label: tx('Ijara Mortgage') },
  portfolio_mortgage: { label: tx('Portfolio Mortgage') },
  micro_finance:      { label: tx('Microfinance') },
  direct_factoring:   { label: tx('Direct Factoring') },
  consumer_finance:   { label: tx('Consumer Finance') },
}

const streamLabel = (key) => STREAM_META[key]?.label ?? key

// ── Eligible streams for the dropdown ────────────────────────────────────────
const eligibleStreamOptions = computed(() =>
  props.eligibleStreams.map(key => ({ key, label: streamLabel(key) }))
)

// ── Study months list ─────────────────────────────────────────────────────────
const studyMonths = computed(() => {
  const start       = new Date(props.study.study_start_date)
  const totalMonths = studyTotalMonths(props.study)   // to December of the last year (round 3, as Vero)
  const months      = []
  const monthNames  = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  for (let i = 0; i < totalMonths; i++) {
    const d = new Date(start.getFullYear(), start.getMonth() + i, 1)
    const value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
    // nothing is lent or securitized before the operation start (round 2, as Vero): those months cannot be picked
    months.push({ value, label: `${monthNames[d.getMonth()]} ${d.getFullYear()}`, beforeOperation: i < operationStartIndex(props.study) })
  }
  return months
})

// loans are sold once they are lent (2026-12-02): a sale month before the row's disbursement month cannot be picked
const soldBeforeLent = (row, m) => Boolean(row.disbursement_date) && m.value < row.disbursement_date

// ── Rows (input state) ────────────────────────────────────────────────────────
const defaultFirstStream = computed(() => props.eligibleStreams[0] ?? '')
const defaultDisb = computed(() => studyMonths.value[0]?.value ?? '')
const defaultSec  = computed(() => {
  const v = studyMonths.value[3] ?? studyMonths.value[0]
  return v ? v.value + '-01' : ''
})

function makeRow(saved = null) {
  if (saved) {
    return {
      id:                        saved.id ?? null,
      revenue_stream:            saved.revenue_stream,
      disbursement_date:         saved.disbursement_date,
      securitization_date:       saved.securitization_date,
      annual_discount_rate:      saved.annual_discount_rate,
      collection_revenue_rate:   saved.collection_revenue_rate,
      mtl_early_settlement_rate: saved.mtl_early_settlement_rate,
      securitization_expense:    saved.securitization_expense,
    }
  }
  return {
    id:                        null,
    revenue_stream:            defaultFirstStream.value,
    disbursement_date:         defaultDisb.value,
    securitization_date:       defaultSec.value,
    annual_discount_rate:      10.00,
    collection_revenue_rate:   1.00,
    mtl_early_settlement_rate: 1.00,
    securitization_expense:    0,
  }
}

const rows = ref(props.configs.length > 0 ? props.configs.map(c => makeRow(c)) : [])

function addRow() {
  rows.value.push(makeRow())
}

// An entry is removed only after the confirm box says so
const removeIndex = ref(null)
function askRemoveRow(idx) { removeIndex.value = idx }
function confirmRemoveRow() {
  if (removeIndex.value === null) return
  rows.value.splice(removeIndex.value, 1)
  removeIndex.value = null
}

// ── Status badge ─────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.securitization
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation) return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})

const statusLabel = computed(() => {
  const s = props.sectionStatuses?.securitization
  if (!s) return tx('Not Started')
  if (s.is_calculated && !s.needs_recalculation) return 'Calculated'
  if (s.needs_recalculation) return tx('Needs Recalculation')
  if (s.is_saved) return 'Saved'
  return tx('Not Started')
})

// ── Duplicate validation ──────────────────────────────────────────────────────
// Flag each row index that shares the same (revenue_stream + disbursement_date) with another row.
const duplicateWarnings = computed(() => {
  const seen = {}   // key → first index that used it
  const flags = {}  // index → true if duplicate
  rows.value.forEach((row, idx) => {
    if (!row.revenue_stream || !row.disbursement_date) return
    const key = `${row.revenue_stream}::${row.disbursement_date}`
    if (key in seen) {
      flags[seen[key]] = true
      flags[idx]       = true
    } else {
      seen[key] = idx
    }
  })
  return flags   // { 0: true, 2: true, … }
})

const hasDuplicates = computed(() => Object.keys(duplicateWarnings.value).length > 0)

// ── Results ───────────────────────────────────────────────────────────────────
const resultsVisible = ref(true)
const expandedColl   = reactive({})

const hasResults = computed(() => Object.keys(props.results).length > 0)

const resultRows = computed(() => {
  return rows.value
    .filter(r => r.id && props.results[r.id])
    .map(r => props.results[r.id])
})

const totals = computed(() => ({
  disbursement_amount:      resultRows.value.reduce((s, r) => s + r.disbursement_amount, 0),
  schedule_amounts:         resultRows.value.reduce((s, r) => s + r.schedule_amounts, 0),
  net_present_value:        resultRows.value.reduce((s, r) => s + r.net_present_value, 0),
  profit_or_loss:           resultRows.value.reduce((s, r) => s + r.profit_or_loss, 0),
  collection_revenue_total: resultRows.value.reduce((s, r) => s + r.collection_revenue_total, 0),
  settlement_expense:       resultRows.value.reduce((s, r) => s + r.settlement_expense, 0),
  securitization_expense:   resultRows.value.reduce((s, r) => s + r.securitization_expense, 0),
}))

function toggleCollExpand(idx) {
  expandedColl[idx] = !expandedColl[idx]
}

// ── Actions ───────────────────────────────────────────────────────────────────
const saving      = ref(false)
const calculating = ref(false)

// messages go to the layout toast
const { showToast } = useZvToast()
function showFlash(text, type = 'success') {
  showToast({ message: text, type })
}

function saveRows() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/securitization`,
    { rows: rows.value },
    {
      preserveScroll: true,
      // reloaded from the server when saved; kept as typed when the server refuses it (with false the page was rebuilt
      // from the saved rows and the rows typed were lost)
      preserveState:  'errors',
      onSuccess: () => showFlash(tx('Securitization configuration saved.')),
      onError:   (e) => showFlash(Object.values(e)[0] ?? tx('Save failed.'), 'error'),
      onFinish:  () => { saving.value = false },
    }
  )
}

const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'securitization', props.company.id, props.study.id))
const savingAndNext = ref(false)
// Save, Calculate and Save & Next are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || savingAndNext.value || calculating.value)
function saveAndNext() {
  savingAndNext.value = true
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/securitization`,
    { rows: rows.value },
    {
      preserveScroll: true,
      onSuccess: () => {
        leaving = true
        router.visit(nextStream.value.url, { onFinish: () => { savingAndNext.value = false } })
      },
      onError:   (e) => showFlash(Object.values(e)[0] ?? tx('Save failed.'), 'error'),
      onFinish:  () => { if (!leaving) savingAndNext.value = false },
    }
  )
}

function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/securitization/calculate`,
    {},
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => showFlash(tx('Securitization calculated successfully.')),
      onError:   (e) => showFlash(Object.values(e)[0] ?? tx('Calculation failed.'), 'error'),
      onFinish:  () => { calculating.value = false },
    }
  )
}

// ── Formatters ────────────────────────────────────────────────────────────────
function fmt(v) {
  if (v == null || v === '') return '—'
  return Number(v).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function fmtCompact(v) {
  if (!v) return '—'
  const n = Number(v)
  if (n >= 1_000_000) return (n / 1_000_000).toFixed(1) + 'M'
  if (n >= 1_000)     return (n / 1_000).toFixed(0) + 'K'
  return n.toFixed(0)
}

function fmtDate(d) {
  if (!d) return '—'
  const dt = new Date(d)
  const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return `${monthNames[dt.getMonth()]} ${dt.getFullYear()}`
}

function fmtYearMonth(ym) {
  if (!ym) return '—'
  const [y, m] = ym.split('-')
  const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return `${monthNames[parseInt(m) - 1]} ${y}`
}
</script>

<style scoped>
.sec-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.sec-page > .card {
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

.action-col {
  width: 44px;
  min-width: 44px;
}

.entry-table {
  min-width: 1100px;
}

.results-table {
  min-width: 1200px;
}

.wide-select {
  width: 100%;
  min-width: 150px;
}

/* CopyInput's own input: this page's scope reaches only CopyInput's root .cin, so :deep() */
.cin :deep(input.inp.rate-input) {
  flex: none;
  width: 80px;
  text-align: end;
}

.cin {
  justify-content: flex-end;
}

input.amount-input.inp {
  width: 130px;
  text-align: end;
}

/* two entries of one stream and month: amber ring and an amber note under them */
.dup-row > td {
  --row-bg: var(--amber-soft);
}

.dup-warning-row > td {
  --row-bg: var(--amber-soft);
  color: var(--amber-ink);
  white-space: normal;
  font-size: 12.5px;
}

.dup-note {
  margin-bottom: 0;
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}

.stream-badge {
  --tone: var(--k1);
  background: color-mix(in srgb, var(--tone) 15%, var(--card));
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
}

.stream-badge.s-ijara_mortgage { --tone: var(--k6); }
.stream-badge.s-portfolio_mortgage { --tone: var(--k2); }
.stream-badge.s-micro_finance { --tone: var(--k3); }
.stream-badge.s-direct_factoring { --tone: var(--k4); }
.stream-badge.s-consumer_finance { --tone: var(--k5); }

.npv {
  color: color-mix(in srgb, var(--k6) 72%, var(--ink));
}

.ink-amber {
  color: var(--amber-ink);
}

.coll-toggle {
  margin-inline-start: 6px;
  padding-inline: 8px;
}

.coll-row > td {
  white-space: normal;
}

/* every column here is a month: none is pinned as a name */
.coll-table :is(th, td):first-child {
  position: static;
  box-shadow: none;
}

.coll-table td:first-child {
  font-weight: 400;
}

.coll-scroll {
  overflow-x: auto;
}

.coll-table {
  min-width: 600px;
  font-size: 12px;
}

.impact-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--s3);
}

.impact-grid .note {
  margin-bottom: 0;
}

.impact-grid .note p {
  margin: 4px 0 0;
}

@media (max-width: 900px) {
  .impact-grid {
    grid-template-columns: 1fr;
  }
}
</style>

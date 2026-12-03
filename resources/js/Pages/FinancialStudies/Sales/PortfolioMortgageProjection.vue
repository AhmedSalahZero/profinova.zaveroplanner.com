<template>
  <Head :title="tx('Portfolio Mortgage — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="portfolio_mortgage" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Portfolio Mortgage Revenue Stream') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Portfolio Mortgage Sales Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="pm-page">

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — PORTFOLIO MORTGAGE REVENUE STREAMS (row config)
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Portfolio Mortgage Revenue Streams') }}</h3>
          <p class="mute small">
            {{ tx('Each row = one purchased check portfolio. The monthly check grid (Section 2) is auto-calculated as') }}
            <strong>{{ tx('Total Face Value ÷ Tenor Months') }}</strong>.
          </p>

          <div class="tw nomax mt3">
            <table class="config-table">
              <thead>
                <tr>
                  <th class="index-col">#</th>
                  <th class="name-col">{{ tx('Portfolio Name') }}</th>
                  <th class="tc">{{ tx('Total Face Value (EGP)') }}</th>
                  <th class="tc">{{ tx('Tenor (Months)') }}</th>
                  <th class="tc">{{ tx('Spread Rate (%)') }}</th>
                  <th class="tc">{{ tx('Purchase Month') }}</th>
                  <th class="num">{{ tx('Check / Month (auto)') }}</th>
                  <th class="right"><span class="vh">{{ tx('Remove') }}</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id">
                  <td class="tc">
                    <span class="chip row-chip">{{ ri + 1 }}</span>
                  </td>

                  <td>
                    <input type="text" v-model="row.portfolio_name"
                      class="inp name-input"
                      :placeholder="tx('e.g. Residential Portfolio A')"
                      @focus="$event.target.select()" />
                  </td>

                  <td class="tc">
                    <input
                      type="text"
                      :value="row._fvFocused ? row.total_face_value : fmtNumInput(row.total_face_value)"
                      @focus="row._fvFocused = true; $event.target.value = row.total_face_value || ''; $event.target.select()"
                      @blur="e => { row.total_face_value = parseFloat(String(e.target.value).replace(/,/g,'')) || 0; row._fvFocused = false; e.target.value = fmtNumInput(row.total_face_value) }"
                      @keydown.enter="$event.target.blur()"
                      class="inp amt-input"
                      placeholder="60,000,000" />
                  </td>

                  <td class="tc">
                    <input type="number" min="1" max="360" v-model.number="row.tenor_months"
                      class="inp compact-number" @focus="$event.target.select()" />
                  </td>

                  <td class="tc">
                    <CopyInput v-model="row.spread_rate" input-class="compact-number" :min="0" :max="20" step="0.01" suffix="%" :copy="false" />
                  </td>

                  <!-- Purchase Month (dropdown of study months) -->
                  <td class="tc">
                    <select v-model.number="row.purchase_month" class="sel">
                      <option v-for="(lbl, idx) in monthLabels" :key="idx" :value="idx" :disabled="idx < operationStart"
                        :title="idx < operationStart ? beforeOperationTitle(study) : undefined">
                        {{ lbl }}
                      </option>
                    </select>
                  </td>

                  <td class="num">
                    {{ row.tenor_months > 0 ? fmtNum(row.total_face_value / row.tenor_months) : '—' }}
                  </td>

                  <td class="right">
                    <button type="button" class="xbtn" :title="tx('Remove row')" @click="askRemoveRow(ri)">✕</button>
                  </td>
                </tr>

                <tr v-if="rows.length === 0">
                  <td colspan="8" class="empty-state">
                    {{ tx('No portfolios added yet. Click') }} <strong>{{ tx('Add Portfolio') }}</strong> {{ tx('to begin.') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <button type="button" class="btn btn-line sm mt3" @click="addRow">{{ tx('+ Add Portfolio') }}</button>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — MONTHLY CHECK SCHEDULE (read-only, auto-calculated)
        ═══════════════════════════════════════════════════════════════════ -->
        <section id="monthly-schedule" class="card">
          <h3>{{ tx('Portfolio Mortgage — Monthly Check Maturity Schedule') }}</h3>
          <p class="mute small">
            {{ tx('Auto-calculated: each cell =') }} <strong>{{ tx('Total Face Value ÷ Tenor') }}</strong>{{ tx('. Checks are distributed starting from the month after purchase. Read-only — edit in Section 1.') }}
          </p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.schedule = !sections.schedule">
            {{ sections.schedule ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.schedule" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="product-col">{{ tx('Portfolio') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`" class="tc month-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <th class="tc yt total-col">
                      {{ yr }}<br><span>{{ tx('Total') }}</span>
                    </th>
                  </template>
                  <th class="tc gt total-col">
                    {{ tx('Grand') }}<br><span>{{ tx('Total') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id">
                  <td class="product-col">
                    <div class="row product-label">
                      <span class="chip row-chip">{{ ri + 1 }}</span>
                      <div class="small">
                        <p><strong>{{ row.portfolio_name || tx('Portfolio {ri}{v}', { ri: ri, v: 1 }) }}</strong></p>
                        <p class="mute">{{ tx('{tenor_months}M · {spread_rate}% spread', { tenor_months: row.tenor_months, spread_rate: row.spread_rate }) }}</p>
                        <p class="dim">{{ tx('Purchased: {v}', { v: monthLabels[row.purchase_month] || '—' }) }}</p>
                      </div>
                    </div>
                  </td>

                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`"
                      class="tc num" :class="{ dim: checkAmount(row, yr, mni) <= 0 }">
                      {{ checkAmount(row, yr, mni) > 0 ? fmtNum(checkAmount(row, yr, mni)) : '—' }}
                    </td>
                    <td class="tc num yt">
                      {{ fmtNum(scheduleYearTotal(row, yr)) }}
                    </td>
                  </template>

                  <td class="tc num gt">
                    {{ fmtNum(row.total_face_value) }}
                  </td>
                </tr>

                <tr v-if="rows.length === 0">
                  <td :colspan="2 + totalMonths + studyYears.length" class="empty-state">
                    {{ tx('Add a portfolio in Section 1 to see the check schedule.') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Administration Fee Rate & ECL Rate') }}</h3>
          <p class="mute small">{{ tx('Applied monthly across all portfolios. Use') }} <strong>⋯</strong> {{ tx('to repeat to the end of the study.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.adminFee = !sections.adminFee">
            {{ sections.adminFee ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.adminFee" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`ra-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(gRow, ri) in globalRateRows" :key="ri">
                  <td class="name-cell">{{ tx(gRow.label) }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <CopyInput
                      v-model="globalRates[gRow.key][mi]"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.01"
                      suffix="%"
                      @copy="fillGlobalFrom(gRow.key, mi)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — PORTFOLIO FUNDING STRUCTURE
             3 rows: Equity % | Bank Debt % | Bank MTL Lending Rate %
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Portfolio New Funding Structure') }}</h3>
          <p class="mute small">{{ tx('Equity vs. bank debt split for each disbursement month. Use') }} <strong>⋯</strong> {{ tx('to repeat to the end of the study.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.funding = !sections.funding">
            {{ sections.funding ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.funding" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rf-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- ROW 1: Equity Funding % -->
                <tr>
                  <td class="name-cell">{{ tx('Equity Funding (%)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <CopyInput
                      v-model="funding.equity_pct[mi]"
                      input-class="compact-number"
                      :min="0"
                      :max="100"
                      step="0.1"
                      suffix="%"
                      @copy="fillFundingFrom('equity_pct', mi)"
                    />
                  </td>
                </tr>

                <!-- ROW 2: Bank Debt % — auto = 100 − Equity % -->
                <tr>
                  <td class="name-cell">
                    {{ tx('Bank Debt Funding (%)') }}
                    <span class="mute small">{{ tx('(auto = 100 − Equity %)') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num output-value">{{ (100 - (funding.equity_pct[mi] || 0)).toFixed(1) }}%</span>
                  </td>
                </tr>

                <!-- ROW 3: Bank MTL Lending Rate % — auto = Net Corridor + PM Margin (from GA) -->
                <tr>
                  <td class="name-cell">
                    {{ tx('Portfolio Bank MTL Lending Rate (% pa)') }}
                    <span class="mute small">{{ tx('(Net Corridor Rate + PM Margin)') }}</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <div class="output-stack">
                      <div class="chip">
                        <span class="num">{{ totalLendingRate[mi].toFixed(2) }}</span>
                        <span class="mute small">%</span>
                      </div>
                      <div class="dim small nowrap">
                        {{ netCorridorRate[mi].toFixed(2) }}% + {{ (parseFloat(props.gaMarginPM[mi] ?? 0)).toFixed(2) }}%
                      </div>
                    </div>
                  </td>
                </tr>

                <!-- Auto-calculated EGP value rows -->
                <tr>
                  <td class="name-cell">{{ tx('Equity Funding Value (auto)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(totalDisbursement(mi) * (funding.equity_pct[mi] || 0) / 100) }}</span>
                  </td>
                </tr>
                <tr>
                  <td class="name-cell">{{ tx('Bank Debt Funding Value (auto)') }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="tc">
                    <span class="num">{{ fmtNum(totalDisbursement(mi) * (funding.loans_pct[mi] || 0) / 100) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — RESULTS (shown only after calculation)
        ═══════════════════════════════════════════════════════════════════ -->
        <section v-if="results.length > 0" class="card">
          <h3>{{ tx('Portfolio Mortgage Revenue Projection By Category') }}</h3>
          <p class="mute small">{{ tx('Monthly results across all portfolios combined. Deferred Revenue is a B/S liability; Bank Interest Expense is a monthly P&L charge.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.results = !sections.results">
            {{ sections.results ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.results" class="tw nomax mt3">
            <table class="results-table">
              <thead>
                <tr>
                  <th class="metric-col">{{ tx('Metric') }}</th>
                  <th v-for="(result, ri) in results" :key="ri" class="tc result-col">
                    {{ formatResultMonth(result.month) }}
                  </th>
                  <th class="tc total-col">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi" :class="{ 'cost-row': metric.isNegativeHighlight }">
                  <td class="metric-col">
                    <span v-if="metric.badge">{{ tx(metric.badge) }}{{ ' ' }}</span>{{ tx(metric.label) }}
                    <p v-if="metric.note" class="mute small metric-note">{{ tx(metric.note) }}</p>
                  </td>
                  <td v-for="(result, ri) in results" :key="ri" class="tc">
                    <span class="num" :class="metricValueClass(metric, result[metric.key])">
                      {{ metric.isCount ? (result[metric.key] || 0) : fmtNum(result[metric.key]) }}
                    </span>
                  </td>
                  <td class="tc">
                    <span class="num output-value">
                      <template v-if="metric.isCount">
                        {{ Math.max(...results.map(r => r[metric.key] || 0)) }}
                      </template>
                      <template v-else>
                        {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                      </template>
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="busy" @click="saveRows">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="busy || rows.length === 0" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <button
            v-if="nextStream"
            type="button"
            class="btn"
            :disabled="busy"
            @click="saveAndNext"
          >
            {{ tx('Save & Next') }}
            <span class="small">{{ tx(nextStream.label) }}</span>
          </button>
        </div>

    </div><!-- /body -->

    <ZvModal :open="removeIndex !== null" :title="tx('Remove portfolio')" @close="removeIndex = null">
      <p class="mute">{{ tx('Remove this portfolio row?') }}</p>
      <template #footer>
        <button type="button" class="btn btn-line" @click="removeIndex = null">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" @click="confirmRemoveRow">{{ tx('Remove') }}</button>
      </template>
    </ZvModal>

    <!-- ══ WRITE-UP DRAWER ══════════════════════════════════════════════════ -->
    <ZvDrawer
      :open="writeupOpen"
      :title="tx('Portfolio Mortgage — Projection Notes')"
      :eyebrow="tx('Write-up')"
      @close="writeupOpen = false"
    >
      <h4>{{ tx('Portfolio Summary') }}</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>{{ tx('Portfolio') }}</th>
              <th class="tc">{{ tx('Tenor') }}</th>
              <th class="tc">{{ tx('Spread') }}</th>
              <th class="tc">{{ tx('Purchase') }}</th>
              <th class="num">{{ tx('Face Value') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, ri) in rows" :key="ri">
              <td>{{ row.portfolio_name || tx('Portfolio {ri}{v}', { ri: ri, v: 1 }) }}</td>
              <td class="tc">{{ tx('{tenor_months}m', { tenor_months: row.tenor_months }) }}</td>
              <td class="tc">{{ row.spread_rate }}%</td>
              <td class="tc">{{ monthLabels[row.purchase_month] || '—' }}</td>
              <td class="num output-value">{{ fmtNum(row.total_face_value) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="results.length > 0" class="mb3">
        <h4>{{ tx('Key Totals') }}</h4>
        <div class="tiles writeup-tiles">
          <div v-for="m in resultMetrics.filter(x => !x.isCount)" :key="m.key" class="tile">
            <span>{{ tx(m.label) }}</span>
            <b class="num">{{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[m.key]) || 0), 0)) }}</b>
          </div>
        </div>
      </div>

      <h4>{{ tx('Narrative Notes') }}</h4>
      <textarea
        v-model="writeupText"
        rows="8"
        :placeholder="tx('Add commentary about the portfolio composition, discount rate assumptions, CBE corridor sensitivity and expected cash collections…')"
        class="pin writeup-notes"
      ></textarea>

      <template #footer>
        <button type="button" class="btn" @click="writeupOpen = false">{{ tx('Done') }}</button>
      </template>
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import CopyInput from '@/Components/Zavero/CopyInput.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'
import { tx } from '@/i18n/tx'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          Object,
  study:            Object,
  revenueStreams:   Array,
  sectionStatuses:  Object,
  savedRows:        Array,
  savedResults:     Array,
  gaMarginPM:       Array,   // margin_portfolio_mortgage from GA
  cbeCorridor:      Array,
  cbeChanges:       Array,
})

// Round 2 (as Vero, whose pages show the operation months only): no portfolio is bought before the operation start, so
// those months cannot be picked, and the server refuses them (App\Support\OperationStart)
const operationStart = computed(() => operationStartIndex(props.study))

// ── Flash (layout-level toast) ────────────────────────────────────────────────
const { showToast } = useZvToast()
function showFlash(message, type = 'success') {
  showToast({ message, type })
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.portfolio_mortgage
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation)                     return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.portfolio_mortgage
  if (!s)                                        return tx('Not Started')
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale – Recalculate'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
})

// ── Constants ─────────────────────────────────────────────────────────────────
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']

// ── Study calendar ────────────────────────────────────────────────────────────
const totalMonths = computed(() => studyTotalMonths(props.study))
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
// the months of calendar year `yr` inside the study, [{ mn, mni, index }]
function monthsOf(yr) { return studyMonthsOfYear(props.study, yr) }
const monthIndexes = computed(() => Array.from({ length: totalMonths.value }, (_, i) => i))

// Full month labels for the study e.g. ["Jan 2026", "Feb 2026", …]: study month i is the start month + i
const monthLabels = computed(() =>
  Array.from({ length: totalMonths.value }, (_, i) => {
    const { name, year } = studyMonthAt(props.study?.study_start_date, i)
    return `${name} ${year}`
  })
)

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({ schedule: true, adminFee: true, funding: true, results: true })

// ── Global rates (Section 3) ──────────────────────────────────────────────────
const globalRateRows = [
  { key: 'admin_fee', label: tx('Administration Fee Rate (% pa)') },
  { key: 'ecl_rate',  label: tx('Expected Credit Loss Rate (% pa)') },
]
const globalRates = reactive({
  admin_fee: Array.from({ length: totalMonths.value }, () => 1),
  ecl_rate:  Array.from({ length: totalMonths.value }, () => 1),
})
function fillGlobalFrom(key, fromIdx) {
  const val = globalRates[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) globalRates[key][i] = val
}

// ── Funding structure (Section 4) ─────────────────────────────────────────────
const funding = reactive({
  equity_pct:  Array.from({ length: totalMonths.value }, () => 20),
  loans_pct:   Array.from({ length: totalMonths.value }, () => 80),
  loans_rate:  Array.from({ length: totalMonths.value }, () => 22),
})

// ── Corridor-derived rate arrays (read-only display) ─────────────────────────
// Net corridor rate per month = cbeCorridor[mi] + cbeChanges[mi]
const netCorridorRate = computed(() =>
  monthIndexes.value.map(mi =>
    (parseFloat(props.cbeCorridor?.[mi] ?? 22) + parseFloat(props.cbeChanges?.[mi] ?? 0))
  )
)

// Total bank MTL lending rate = Net Corridor + PM Margin from GA
const totalLendingRate = computed(() =>
  monthIndexes.value.map(mi =>
    netCorridorRate.value[mi] + parseFloat(props.gaMarginPM?.[mi] ?? 0)
  )
)

// Keep funding.loans_pct in sync with equity_pct (auto = 100 − equity_pct)
watch(
  () => [...funding.equity_pct],
  () => {
    for (let i = 0; i < totalMonths.value; i++) {
      funding.loans_pct[i] = parseFloat((100 - (funding.equity_pct[i] || 0)).toFixed(2))
    }
  },
  { immediate: true }
)

// Keep funding.loans_rate in sync with totalLendingRate
watch(
  totalLendingRate,
  (rates) => {
    for (let i = 0; i < totalMonths.value; i++) {
      funding.loans_rate[i] = parseFloat((rates[i] ?? 22).toFixed(4))
    }
  },
  { immediate: true }
)



function fillFundingFrom(key, fromIdx) {
  const val = funding[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    funding[key][i] = val
  }
}

// Total net disbursement across all rows for a given study month
// Used by Section 4 auto EGP rows
function totalDisbursement(mi) {
  return rows.value.reduce((s, r) => {
    const checkAmt = r.tenor_months > 0 ? r.total_face_value / r.tenor_months : 0
    // Only the purchase month contributes to "new" disbursement
    return s + (r.purchase_month === mi ? checkAmt * r.tenor_months : 0)
  }, 0)
}

// ── Rows ──────────────────────────────────────────────────────────────────────
let _uid = 1
function blankRow() {
  return {
    _id:              _uid++,
    _fvFocused:       false,
    portfolio_name:   '',
    total_face_value: 0,
    tenor_months:     60,
    spread_rate:      2,
    purchase_month:   operationStart.value,   // nothing is bought before the operation start (round 2)
  }
}

function restoreRow(r) {
  // Restore funding from first saved row
  if (r === props.savedRows?.[0]) {
    // Saved values are kept even when the study's length changed (resources/js/Utils/restoreSeries.js)
    const equityPct = Array.isArray(r.funding_equity_pct) ? restoreSeries(r.funding_equity_pct, totalMonths.value, 20) : [...funding.equity_pct]
    const loansPct = Array.isArray(r.funding_loans_pct) ? restoreSeries(r.funding_loans_pct, totalMonths.value, 80) : [...funding.loans_pct]
    const loansRate = Array.isArray(r.funding_loans_rate) ? restoreSeries(r.funding_loans_rate, totalMonths.value, 22) : [...funding.loans_rate]

    funding.equity_pct.splice(0, totalMonths.value, ...equityPct)
    funding.loans_pct.splice(0,  totalMonths.value, ...loansPct)
    funding.loans_rate.splice(0, totalMonths.value, ...loansRate)

    // Restore global rates
    if (Array.isArray(r.admin_fee_monthly) && r.admin_fee_monthly.length) {
      globalRates.admin_fee = restoreSeries(r.admin_fee_monthly, totalMonths.value, 1)
    }
    if (Array.isArray(r.ecl_rate_monthly) && r.ecl_rate_monthly.length) {
      globalRates.ecl_rate = restoreSeries(r.ecl_rate_monthly, totalMonths.value, 1)
    }
  }

  return {
    _id:              _uid++,
    _fvFocused:       false,
    portfolio_name:   r.portfolio_name   ?? '',
    total_face_value: (float => float)(parseFloat(r.total_face_value) || 0),
    tenor_months:     parseInt(r.tenor_months)   || 60,
    spread_rate:      parseFloat(r.spread_rate)  || 2,
    purchase_month:   parseInt(r.purchase_month) || 0,
  }
}

const rows = ref(
  props.savedRows?.length
    ? props.savedRows.map(restoreRow)
    : [blankRow()]
)

function addRow() { rows.value.push(blankRow()) }

// A row is removed only after the confirm box says so
const removeIndex = ref(null)
function askRemoveRow(i) { removeIndex.value = i }
function confirmRemoveRow() {
  if (removeIndex.value === null) return
  rows.value.splice(removeIndex.value, 1)
  removeIndex.value = null
}

// ── Section 2 — Check schedule helpers ───────────────────────────────────────
// Returns the check face value that matures in a given study month for a row.
// Checks start from purchase_month+1 and run for tenor_months.
function checkAmount(row, yr, mni) {
  const studyMonth = studyMonthIndex(props.study, yr, mni)   // calendar month mni of yr (round 3)
  const checkValue = row.tenor_months > 0 ? row.total_face_value / row.tenor_months : 0
  // Check i matures at purchase_month + i + 1 (i is 0-indexed)
  // So studyMonth has a check if: studyMonth > purchase_month AND studyMonth <= purchase_month + tenor_months
  if (
    studyMonth > row.purchase_month &&
    studyMonth <= row.purchase_month + row.tenor_months
  ) {
    return checkValue
  }
  return 0
}

function scheduleYearTotal(row, yr) {
  let sum = 0
  for (const { mni } of studyMonthsOfYear(props.study, yr)) sum += checkAmount(row, yr, mni)
  return sum
}

// ── Results ───────────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])

const resultMetrics = [
  {
    key:   'new_face_value',
    label: tx('New Portfolio Face Value'),
    note:  tx('Total face value of checks purchased this month'),
  },
  {
    key:   'new_disbursements',
    label: tx('New Disbursements (Net)'),
    note:  tx('Cash paid out after discounting'),
  },
  {
    key:   'outstanding_portfolio',
    label: tx('Outstanding Portfolio (Face)'),
    note:  tx('Total face value of open checks'),
  },
  {
    key:   'discount_fee_recognised',
    label: tx('Discount Fee Income (P&L)'),
    note:  tx('Deferred revenue amortised into P&L this month'),
  },
  {
    key:   'deferred_revenue',
    label: tx('Deferred Revenue (B/S)'),
    badge: '📋',
    note:  tx('Running unamortised discount fee — liability on B/S'),
    isPositiveHighlight: false,
  },
  {
    key:   'bank_interest_expense',
    label: tx('Bank Interest Expense'),
    badge: '⬇',
    note:  tx('Monthly MTL bank interest cost — P&L charge'),
    isNegativeHighlight: true,
  },
  {
    key:   'admin_fee_income',
    label: tx('Administration Fee Income'),
  },
  {
    key:   'ecl_provision',
    label: tx('ECL Provision'),
  },
  {
    key:      'active_contracts',
    label:    tx('Active Contracts (Open Checks)'),
    isCount:  true,
  },
]

// a month with a highlighted figure: a cost (bank interest) in the negative colour
function metricValueClass(metric, val) {
  const v = parseFloat(val) || 0
  if (metric.isPositiveHighlight && v > 0) return 'highlight-value'
  if (metric.isNegativeHighlight && v > 0) return 'neg strong-value'
  return ''
}

function formatResultMonth(dateStr) {
  if (!dateStr) return ''
  const d = new Date(dateStr)
  return monthNames[d.getMonth()] + ' ' + d.getFullYear()
}

// ── Format helpers ────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
function fmtNumInput(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return ''
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Write-up ──────────────────────────────────────────────────────────────────
const writeupOpen = ref(false)
const writeupText = ref('')

// ── Save ──────────────────────────────────────────────────────────────────────
const saving = ref(false)

function buildPayload() {
  return rows.value.map(r => ({
    portfolio_name:     r.portfolio_name,
    total_face_value:   r.total_face_value,
    tenor_months:       r.tenor_months,
    spread_rate:        r.spread_rate,
    purchase_month:     r.purchase_month,
    admin_fee_monthly:  [...globalRates.admin_fee],
    ecl_rate_monthly:   [...globalRates.ecl_rate],
    funding_equity_pct: [...funding.equity_pct],
    funding_loans_pct:  [...funding.loans_pct],
    funding_loans_rate: [...funding.loans_rate],
  }))
}

function saveRows() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/portfolio-mortgage`,
    { rows: buildPayload() },
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash(tx('Portfolio Mortgage rows saved successfully.')) },
      onError:   () => { saving.value = false; showFlash(tx('Save failed. Please try again.'), 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Save & Next ───────────────────────────────────────────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'portfolio_mortgage', props.company.id, props.study.id))

const savingAndNext = ref(false)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/portfolio-mortgage`,
    { rows: buildPayload() },
    {
      preserveScroll: true,
      onSuccess: () => {
        leaving = true
        router.visit(nextStream.value.url, { onFinish: () => { savingAndNext.value = false } })
      },
      onError: () => {
        savingAndNext.value = false
        showFlash(tx('Save failed — please try again.'), 'error')
      },
      onFinish: () => { if (!leaving) savingAndNext.value = false },
    }
  )
}

// ── Calculate ─────────────────────────────────────────────────────────────────
const calculating = ref(false)
// Save, Calculate and Save & Next are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || savingAndNext.value || calculating.value)
function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/portfolio-mortgage/calculate`,
    {},
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => {
        calculating.value = false
        showFlash(tx('Portfolio Mortgage projection calculated successfully.'))
      },
      onError: () => {
        calculating.value = false
        showFlash(tx('Calculation failed. Save rows first, then try again.'), 'error')
      },
      onFinish: () => { calculating.value = false },
    }
  )
}
</script>

<style scoped>
.pm-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.pm-page > .card {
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

.row-chip {
  justify-content: center;
  min-width: 26px;
  margin: 0;
  padding: 3px 7px;
}

.index-col {
  width: 42px;
  min-width: 42px;
}

.name-col {
  min-width: 220px;
}

.item-col,
.metric-col {
  min-width: 230px;
}

.product-col {
  min-width: 190px;
  max-width: 220px;
  white-space: normal;
}

.month-col,
.result-col {
  min-width: 90px;
}

.rate-col {
  min-width: 110px;
}

.total-col {
  min-width: 110px;
}

.config-table {
  min-width: 940px;
}

.grid-table,
.results-table {
  min-width: 100%;
}

input.name-input.inp {
  width: 100%;
  min-width: 200px;
}

input.inp.compact-number {
  width: 68px;
}

/* the face value cell (HEAD had w-36; .inp has no width of its own) */
input.amt-input.inp {
  width: 140px;
  text-align: end;
}

/* CopyInput's own input: this page's scope reaches only CopyInput's root .cin, so :deep() */
.cin :deep(input.inp.compact-number) {
  flex: none;
  width: 68px;
}

.cin {
  justify-content: center;
}

.product-label {
  align-items: flex-start;
  flex-wrap: nowrap;
}

.output-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--s1);
}

.output-value {
  color: var(--sec-ink);
  font-weight: 700;
}

/* the bank interest row: a cost, on a light red row */
.cost-row {
  --row-bg: color-mix(in srgb, var(--red) 7%, var(--card));
}

.metric-note {
  white-space: normal;
}

.strong-value,
.highlight-value {
  font-weight: 600;
}

.highlight-value {
  color: var(--amber-ink);
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}

.writeup-table {
  min-width: 520px;
}

.writeup-tiles {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.writeup-tiles .tile {
  padding: 12px 14px;
}

.writeup-tiles .tile b {
  font-size: 18px;
}

.writeup-notes {
  width: 100%;
  min-height: 180px;
  text-align: start;
  resize: vertical;
}

@media (max-width: 700px) {
  .writeup-tiles {
    grid-template-columns: 1fr;
  }
}
</style>

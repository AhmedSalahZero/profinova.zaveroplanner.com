<template>
  <Head :title="tx('Microfinance — Portfolio Funding Structure')" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="micro_finance" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`" class="backlink">{{ tx('← Back to New Branches') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Microfinance — Portfolio Funding') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Microfinance Portfolio Funding Structure') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
      </div>
    </div>

    <div class="fund-page">

        <!-- Aggregated disbursements notice -->
        <div class="note info">
          <strong>{{ tx('How this works:') }}</strong>
          {{ tx('The funding structure aggregates total monthly disbursements from') }} <strong>{{ tx('Existing Branches') }}</strong> + <strong>{{ tx('New Branches') }}</strong> {{ tx('per product. Products funded by ODAs use Table A below. Products funded by MTLs (Bank) use Table B. On Calculate, the engine runs the bank/ODA loan schedules.') }}
          <strong>{{ tx('CBE corridor changes affect only the bank/ODA funding loan rates — client loans are NOT recalculated.') }}</strong>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             TABLE A — ODA-FUNDED PRODUCTS
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Table A — ODA-Funded Products Funding Structure') }}</h3>
          <p class="mute small">
            {{ tx('For products funded by ODAs. ODA lending rate is from General Assumptions.') }}
            <strong>{{ tx('Equity % + ODA % must equal 100%.') }}</strong>
            {{ tx('ODA interest = Net CBE rate + ODA Lending Rate.') }}
          </p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.oda = !sections.oda">
            {{ sections.oda ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.oda" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Funding Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`oah-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="fRow in odaFundingRows" :key="fRow.key" :class="{ 'value-row': fRow.readOnly }">
                  <td :class="{ mute: fRow.readOnly }">
                    <template v-if="fRow.label.includes('\n')">
                      <strong>{{ fRow.label.split('\n')[0] }}</strong>
                      <p class="mute small row-note">{{ fRow.label.split('\n')[1] }}</p>
                    </template>
                    <strong v-else>{{ tx(fRow.label) }}</strong>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`oac-${yr}-${mni}`" class="tc">
                      <!-- EGP read-only computed values -->
                      <span v-if="fRow.readOnly" class="num">{{ fmtNum(computeOdaEgp(fRow.key, yr, mni)) }}</span>
                      <!-- Auto-calculated view-only display (ODA % and ODA Rate) -->
                      <span v-else-if="fRow.autoCalc" class="num output-value">{{ getOdaAutoVal(fRow.key, flatIdx(yr, mni)).toFixed(2) }}%</span>
                      <!-- Editable input (Equity % only) -->
                      <CopyInput
                        v-else
                        v-model="fundingOda[fRow.key][flatIdx(yr, mni)]"
                        data-test="oda-equity-pct"
                        input-class="compact-number"
                        :min="0"
                        :max="100"
                        step="0.01"
                        suffix="%"
                        @copy="fillFundingOdaFrom(fRow.key, flatIdx(yr, mni))"
                      />
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             TABLE B — MTL/BANK-FUNDED PRODUCTS
        ═══════════════════════════════════════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Table B — MTL / Bank-Funded Products Funding Structure') }}</h3>
          <p class="mute small">
            {{ tx('For products funded by Bank MTLs. Bank lending rate = CBE Corridor + Margin (from GA). Equity % + Bank Debt % must equal 100%.') }}
          </p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.mtl = !sections.mtl">
            {{ sections.mtl ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.mtl" class="tw nomax mt3">
            <table class="grid-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Funding Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`mbh-${yr}-${mn}`" class="tc rate-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="fRow in mtlFundingRows" :key="fRow.key" :class="{ 'value-row': fRow.readOnly }">
                  <td :class="{ mute: fRow.readOnly }">
                    <template v-if="fRow.label.includes('\n')">
                      <strong>{{ fRow.label.split('\n')[0] }}</strong>
                      <p class="mute small row-note">{{ fRow.label.split('\n')[1] }}</p>
                    </template>
                    <strong v-else>{{ tx(fRow.label) }}</strong>
                  </td>
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`mbc-${yr}-${mni}`" class="tc">
                      <!-- EGP read-only computed values -->
                      <span v-if="fRow.readOnly" class="num">{{ fmtNum(computeMtlEgp(fRow.key, yr, mni)) }}</span>
                      <!-- Auto-calculated view-only display (Bank Debt % and Bank Rate) -->
                      <span v-else-if="fRow.autoCalc" class="num output-value">{{ getMtlAutoVal(fRow.key, flatIdx(yr, mni)).toFixed(2) }}%</span>
                      <!-- Editable input (Equity % only) -->
                      <CopyInput
                        v-else
                        v-model="fundingMtl[fRow.key][flatIdx(yr, mni)]"
                        data-test="mtl-equity-pct"
                        input-class="compact-number"
                        :min="0"
                        :max="100"
                        step="0.01"
                        suffix="%"
                        @copy="fillFundingMtlFrom(fRow.key, flatIdx(yr, mni))"
                      />
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══════════════════════════════════════════════════════════════════
             RESULTS TABLE
        ═══════════════════════════════════════════════════════════════════ -->
        <section v-if="results.length > 0" class="card">
          <h3>{{ tx('Microfinance Revenue Projection By Category (Final)') }}</h3>
          <button type="button" class="btn btn-line sm mt2" @click="sections.results = !sections.results">
            {{ sections.results ? tx('Hide') : tx('Show') }}
          </button>

          <div v-show="sections.results" class="tw nomax mt3">
            <table class="results-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rh-${yr}-${mn}`" class="tc result-col">
                      {{ calMonth(yr, mn).name }}<br><span class="mute">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="tc total-col">{{ tx('Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi">
                  <td :class="metric.tone">{{ tx(metric.label) }}</td>
                  <td v-for="(result, ri2) in results" :key="ri2" class="tc">
                    <span class="num">{{ fmtNum(result[metric.key]) }}</span>
                  </td>
                  <td class="tc">
                    <span class="num output-value">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="toolbar">
          <Link :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/new-branches`" class="btn btn-line">
            {{ tx('← New Branches') }}
          </Link>
          <button type="button" class="btn btn-line" :disabled="busy" @click="saveData">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="busy" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <!-- Loan Report button — only shown after calculation -->
          <button
            v-if="results.length > 0"
            type="button"
            class="btn btn-line"
            :disabled="reportLoading"
            @click="openLoanReport"
          >
            <ZvIcon name="report" :size="15" /> {{ reportLoading ? tx('Loading…') : tx('Loan Report') }}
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

    <!-- ══ LOAN REPORT DRAWER ════════════════════════════════════════════ -->
    <ZvDrawer
      :open="reportOpen"
      :title="tx('All Disbursements — Client Loans & Funding Loans (Bank / ODA)')"
      :subtitle="tx('{n} loan group(s) · Click a row to expand its full amortisation schedule', { n: reportLoans.length })"
      :eyebrow="tx('Microfinance Loan Report')"
      wide
      @close="reportOpen = false"
    >
      <template #actions>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/microfinance/funding/report/export`"
          target="_blank"
          class="btn btn-line sm">
          <ZvIcon name="download" :size="15" /> {{ tx('Export to Excel') }}
        </a>
      </template>

      <p class="note">
        {{ tx('Indicative only. The ODA cost in the financial statements comes from the ODA Statement (Net CBE + ODA margin).') }}
      </p>

      <div class="legend report-legend">
        <span><i class="sw report-client"></i>{{ tx('Client Loan (Company → Borrower)') }}</span>
        <span><i class="sw report-bank"></i>{{ tx('Bank MTL Loan (Bank → Company)') }}</span>
        <span><i class="sw report-oda"></i>{{ tx('ODA Loan (ODA → Company)') }}</span>
        <span><i class="sw report-dot report-grace"></i>{{ tx('Grace period') }}</span>
        <span><i class="sw report-dot report-disb"></i>{{ tx('Disbursement') }}</span>
      </div>

      <div class="tw report-table-wrap">
        <table class="report-table">
          <thead>
            <tr>
              <th class="toggle-col"></th>
              <th>{{ tx('Product') }}</th>
              <th class="tc">{{ tx('Disb. Month') }}</th>
              <th class="tc">{{ tx('Funded By') }}</th>
              <th class="tc">{{ tx('Tenor') }}</th>
              <th class="tc">{{ tx('Loans #') }}</th>
              <th class="num client-col">{{ tx('Client Principal') }}</th>
              <th class="tc client-col">{{ tx('Client Rate %') }}</th>
              <th class="num client-col">{{ tx('Total Interest') }}</th>
              <th class="num client-col">{{ tx('Total Paid') }}</th>
              <th class="num funding-col">{{ tx('Funding Principal') }}</th>
              <th class="tc funding-col">{{ tx('Funding Rate %') }}</th>
              <th class="num funding-col">{{ tx('Funding Interest') }}</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="(loan, li) in reportLoans" :key="li">

              <tr class="report-summary" :class="{ expanded: expandedReportRows.has(li) }" @click="toggleReportRow(li)">
                <td class="tc dim">
                  <span class="report-caret" :class="{ open: expandedReportRows.has(li) }">›</span>
                </td>
                <td class="name-cell"><strong>{{ loan.product_name }}</strong></td>
                <td class="tc">{{ loan.disb_month_label }}</td>
                <td class="tc">
                  <span class="badge" :class="loan.funded_by === 'by_odas' ? 'b-amber' : 'b-green'">
                    {{ loan.funded_by === 'by_odas' ? tx('ODA') : tx('Bank MTL') }}
                  </span>
                </td>
                <td class="tc">{{ tx('{tenor_months}m', { tenor_months: loan.tenor_months }) }}</td>
                <td class="tc num">{{ loan.num_loans?.toLocaleString() }}</td>

                <!-- Client loan columns -->
                <td class="num client-col">{{ fmtNum(loan.client_principal) }}</td>
                <td class="tc num client-col">
                  <span>{{ loan.client_rate_pct?.toFixed(2) }}%</span>
                  <span class="mute small sub-note">{{ tx('(flat {v}%)', { v: loan.flat_rate_pct?.toFixed(2) }) }}</span>
                </td>
                <td class="num client-col">{{ fmtNum(loan.client_summary?.total_interest) }}</td>
                <td class="num client-col">{{ fmtNum(loan.client_summary?.total_paid) }}</td>

                <!-- Funding loan columns (bank or ODA) -->
                <td class="num funding-col" :class="fundingSide(loan)">{{ fmtNum(loan.funding_principal) }}</td>
                <td class="tc num funding-col" :class="fundingSide(loan)">{{ loan.funding_rate_pct?.toFixed(2) }}%</td>
                <td class="num funding-col" :class="fundingSide(loan)">{{ fmtNum(loan.funding_summary?.total_interest) }}</td>
              </tr>

              <!-- Expanded schedule -->
              <tr v-if="expandedReportRows.has(li)" class="schedule-detail">
                <td colspan="13" class="schedule-shell">
                  <div class="schedule-scroll">
                    <table class="schedule-table">
                      <thead>
                        <tr>
                          <td colspan="6" class="schedule-title client">
                            {{ tx('📋 CLIENT LOAN — {fmtNum} EGP @ {v}% (flat rate {v2}% → decreasing {v3}%) · {v4} loans', { fmtNum: fmtNum(loan.client_principal), v: loan.client_rate_pct?.toFixed(2), v2: loan.flat_rate_pct?.toFixed(2), v3: loan.client_rate_pct?.toFixed(2), v4: loan.num_loans?.toLocaleString() }) }}
                          </td>
                          <td class="schedule-gap"></td>
                          <td colspan="6" class="schedule-title" :class="fundingSide(loan)">
                            {{ tx('{v} — {fmtNum} EGP @ {v2}%', { v: loan.funded_by === 'by_odas' ? '🌍 ODA LOAN' : '🏦 BANK MTL LOAN', fmtNum: fmtNum(loan.funding_principal), v2: loan.funding_rate_pct?.toFixed(2) }) }}
                          </td>
                        </tr>
                        <tr>
                          <th>{{ tx('Period') }}</th>
                          <th class="tc">{{ tx('Date') }}</th>
                          <th class="num">{{ tx('Opening Bal') }}</th>
                          <th class="num">{{ tx('Interest') }}</th>
                          <th class="num">{{ tx('Installment') }}</th>
                          <th class="num">{{ tx('Closing Bal') }}</th>
                          <th class="schedule-gap"></th>
                          <th>{{ tx('Period') }}</th>
                          <th class="tc">{{ tx('Date') }}</th>
                          <th class="num">{{ tx('Opening Bal') }}</th>
                          <th class="num">{{ tx('Interest') }}</th>
                          <th class="num">{{ tx('Installment') }}</th>
                          <th class="num">{{ tx('Closing Bal') }}</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.funding_schedule?.length ?? 0))" :key="si"
                          :class="scheduleRowClass(loan, si)">

                          <!-- Client schedule columns -->
                          <template v-if="loan.client_schedule?.[si]">
                            <td :class="schedCellClass(loan.client_schedule[si], 'client')">
                              {{ loan.client_schedule[si].period ?? tx('D') }}
                            </td>
                            <td class="tc num loan-sched-cell client">
                              {{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}
                            </td>
                            <td class="num loan-sched-cell client">{{ fmtNum(loan.client_schedule[si].opening_balance) }}</td>
                            <td class="num loan-sched-cell client emphasis">
                              {{ fmtNum(loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}
                            </td>
                            <td class="num loan-sched-cell client">{{ fmtNum(loan.client_schedule[si].installment) }}</td>
                            <td class="num loan-sched-cell client" :class="{ paid: (loan.client_schedule[si].closing_balance ?? 0) < 1 }">
                              {{ fmtNum(loan.client_schedule[si].closing_balance) }}
                            </td>
                          </template>
                          <template v-else>
                            <td colspan="6" class="loan-sched-cell client loan-sched-empty"></td>
                          </template>

                          <td class="schedule-gap"></td>

                          <!-- Funding schedule columns (bank or ODA) -->
                          <template v-if="loan.funding_schedule?.[si]">
                            <td :class="schedCellClass(loan.funding_schedule[si], fundingSide(loan))">
                              {{ loan.funding_schedule[si].period ?? tx('D') }}
                            </td>
                            <td class="tc num loan-sched-cell" :class="fundingSide(loan)">
                              {{ (loan.funding_schedule[si].date ?? loan.funding_schedule[si].period_end ?? '').slice(0,7) }}
                            </td>
                            <td class="num loan-sched-cell" :class="fundingSide(loan)">{{ fmtNum(loan.funding_schedule[si].opening_balance) }}</td>
                            <td class="num loan-sched-cell emphasis" :class="fundingSide(loan)">
                              {{ fmtNum(loan.funding_schedule[si].interest ?? loan.funding_schedule[si].interest_payment) }}
                            </td>
                            <td class="num loan-sched-cell" :class="fundingSide(loan)">{{ fmtNum(loan.funding_schedule[si].installment) }}</td>
                            <td class="num loan-sched-cell" :class="[fundingSide(loan), { paid: (loan.funding_schedule[si].closing_balance ?? 0) < 1 }]">
                              {{ fmtNum(loan.funding_schedule[si].closing_balance) }}
                            </td>
                          </template>
                          <template v-else>
                            <td colspan="6" class="loan-sched-cell loan-sched-empty" :class="fundingSide(loan)"></td>
                          </template>

                        </tr>
                      </tbody>
                    </table>
                  </div>
                </td>
              </tr>

            </template>

            <tr v-if="reportLoans.length === 0">
              <td colspan="13" class="empty-state">
                {{ tx('No disbursements found. Please save and calculate first.') }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </ZvDrawer>

  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onBeforeUnmount } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import CopyInput from '@/Components/Zavero/CopyInput.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { studyMonthAt, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:          Object,
  study:            Object,
  revenueStreams:   Array,
  sectionStatuses:  Object,
  savedFunding:     Object,
  savedResults:     Array,
  gaMarginMf:       Array,
  gaOdaRate:        Array,
  gaCbeRates:       Array,
  aggregatedDisbursements: Array, // monthly totals passed from controller
  odaDisbursements:  Array,        // ODA-funded products only
  mtlDisbursements:  Array,        // MTL/Bank-funded products only
  totalMonths:      { type: Number, default: 12 },
})

// messages go to the layout toast
const { showToast } = useZvToast()
function showFlash(msg, type = 'success') {
  showToast({ message: msg, type })
}

const sections = reactive({ oda: true, mtl: true, results: true })

// Status badge
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.micro_finance
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation) return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.micro_finance
  if (!s) return tx('Not Started')
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation) return '● Stale – Recalculate'
  if (s.is_saved) return '● Saved'
  return '● Not Started'
})

// Calendar
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
const totalMonthsComp = computed(() => parseInt(props.totalMonths) || studyTotalMonths(props.study))   // the server's count (round 3)
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
function flatIdx(yr, mni) { return studyMonthIndex(props.study, yr, mni) }
function monthsOf(yr)          { return studyMonthsOfYear(props.study, yr) }   // the months of calendar year `yr` in the study

// Aggregated disbursements (for EGP value computation)
const totalDisbursements = computed(() =>
  props.aggregatedDisbursements?.length
    ? props.aggregatedDisbursements
    : Array.from({ length: totalMonthsComp.value }, () => 0)
)

// ODA-only disbursements (Table A)
const odaDisbursementsArr = computed(() =>
  props.odaDisbursements?.length
    ? props.odaDisbursements
    : Array.from({ length: totalMonthsComp.value }, () => 0)
)

// MTL/Bank-only disbursements (Table B)
const mtlDisbursementsArr = computed(() =>
  props.mtlDisbursements?.length
    ? props.mtlDisbursements
    : Array.from({ length: totalMonthsComp.value }, () => 0)
)

// ── ODA Funding ───────────────────────────────────────────────────────────────
const odaFundingRows = [
  { key: 'equity_pct', label: tx('Equity Funding %') },
  { key: 'oda_pct',    label: tx('ODA Funding % auto = 100 − Equity %'), amber: true, autoCalc: true },
  { key: 'oda_rate',   label: tx('ODA Lending Rate (% pa) Net CBE Corridor + ODA Banks Lending Margin Rate %'), amber: true, autoCalc: true },
  { key: 'equity_egp', label: tx('Equity Value (EGP)'), readOnly: true },
  { key: 'oda_egp',    label: tx('ODA Value (EGP)'), readOnly: true },
]

const fundingOda = reactive({
  // saved shares fitted to the study's months: a month it gained takes the last saved share, and a saved 0 % stays 0 %
  // (round 3; a gained month took 20 % and a saved 0 % became 20 %)
  equity_pct: restoreSeries(props.savedFunding?.oda_equity_pct, totalMonthsComp.value, 20),
  oda_pct: restoreSeries(props.savedFunding?.oda_oda_pct, totalMonthsComp.value, 80),
  oda_rate: Array.from({ length: totalMonthsComp.value }, (_, i) =>
    parseFloat(props.gaOdaRate?.[i] ?? props.savedFunding?.oda_rate?.[i] ?? 5) || 5),
})

function fillFundingOdaFrom(key, fromIdx) {
  const val = fundingOda[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonthsComp.value; i++) fundingOda[key][i] = val
}

// Auto-computed ODA values (view-only, derived from equity input + GA props)
function getOdaAutoVal(key, mi) {
  if (key === 'oda_pct')  return Math.max(0, 100 - (fundingOda.equity_pct[mi] || 0))
  if (key === 'oda_rate') {
    const corridor = parseFloat(props.gaCbeRates?.[mi] ?? 0) || 0
    const margin   = parseFloat(props.gaOdaRate?.[mi]  ?? 0) || 0
    return corridor + margin
  }
  return 0
}

function computeOdaEgp(key, yr, mni) {
  const mi  = flatIdx(yr, mni)
  const disb = parseFloat(odaDisbursementsArr.value[mi]) || 0
  if (key === 'equity_egp') return disb * (fundingOda.equity_pct[mi] || 0) / 100
  if (key === 'oda_egp')    return disb * (fundingOda.oda_pct[mi] || 0) / 100
  return 0
}

// ── MTL Funding ───────────────────────────────────────────────────────────────
const mtlFundingRows = [
  { key: 'equity_pct', label: tx('Equity Funding %') },
  { key: 'loans_pct',  label: tx('Bank Debt % auto = 100 − Equity %'), autoCalc: true },
  { key: 'loans_rate', label: tx('Bank MTL Lending Rate (% pa) Net CBE Corridor + MTL Banks Lending Margin Rate %'), autoCalc: true },
  { key: 'equity_egp', label: tx('Equity Value (EGP)'), readOnly: true },
  { key: 'bank_egp',   label: tx('Bank Debt Value (EGP)'), readOnly: true },
]

const fundingMtl = reactive({
  equity_pct: restoreSeries(props.savedFunding?.mtl_equity_pct, totalMonthsComp.value, 20),   // as the ODA table (round 3)
  loans_pct: restoreSeries(props.savedFunding?.mtl_loans_pct, totalMonthsComp.value, 80),
  loans_rate: Array.from({ length: totalMonthsComp.value }, (_, i) =>
    parseFloat(props.gaMarginMf?.[i] ?? props.savedFunding?.mtl_loans_rate?.[i] ?? 22) || 22),
})

function fillFundingMtlFrom(key, fromIdx) {
  const val = fundingMtl[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonthsComp.value; i++) fundingMtl[key][i] = val
}

// Auto-computed MTL values (view-only, derived from equity input + GA props)
function getMtlAutoVal(key, mi) {
  if (key === 'loans_pct')  return Math.max(0, 100 - (fundingMtl.equity_pct[mi] || 0))
  if (key === 'loans_rate') {
    const corridor = parseFloat(props.gaCbeRates?.[mi] ?? 0) || 0
    const margin   = parseFloat(props.gaMarginMf?.[mi]  ?? 0) || 0
    return corridor + margin
  }
  return 0
}

function computeMtlEgp(key, yr, mni) {
  const mi  = flatIdx(yr, mni)
  const disb = parseFloat(mtlDisbursementsArr.value[mi]) || 0
  if (key === 'equity_egp') return disb * (fundingMtl.equity_pct[mi] || 0) / 100
  if (key === 'bank_egp')   return disb * (fundingMtl.loans_pct[mi]  || 0) / 100
  return 0
}

// ── Results ───────────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])
const resultMetrics = [
  { key: 'new_disbursements',     label: tx('New Disbursements') },
  { key: 'outstanding_portfolio', label: tx('Outstanding Portfolio') },
  { key: 'interest_income',       label: tx('Interest Income') },
  { key: 'setup_fee_income',      label: tx('Setup Fee Income') },
  { key: 'admin_fee_income',      label: tx('Admin Fee Income') },
  // tone: the label colour (amber for the provision and the ODA cost, the negative colour for the other costs)
  { key: 'ecl_provision',         label: tx('ECL Provision'), tone: 'ink-amber' },
  { key: 'bank_funding_cost',     label: tx('Bank Funding Cost'), tone: 'neg' },
  { key: 'oda_funding_cost',      label: tx('ODA Funding Cost'),  tone: 'ink-amber' },
  { key: 'equity_funding_cost',   label: tx('Equity Funding Cost'), tone: 'neg' },
  { key: 'principal_collected',   label: tx('Principal Collected') },
  { key: 'active_contracts',      label: tx('Active Contracts') },
  { key: 'new_contracts',         label: tx('New Contracts') },
]

function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Loan Report ───────────────────────────────────────────────────────────────
const reportOpen         = ref(false)
const reportLoading      = ref(false)
const reportData         = ref(null)
const reportLoans        = computed(() => reportData.value?.loans ?? [])
const expandedReportRows = ref(new Set())

// The Loan Report is a plain fetch, so leaving the page does not cancel it: its late answer must not
// show a message (in the one layout toast) on the page the user went to.
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })

async function openLoanReport() {
  reportLoading.value = true
  try {
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/funding/report`
    const res = await fetch(url, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin',
    })
    if (!res.ok) {
      const errText = await res.text()
      throw new Error(`Server error ${res.status}: ${errText.slice(0, 300)}`)
    }
    const contentType = res.headers.get('content-type') ?? ''
    if (!contentType.includes('application/json')) {
      const text = await res.text()
      throw new Error('Server did not return JSON. Got: ' + text.slice(0, 150))
    }
    const json = await res.json()
    if (pageLeft) return   // the user left this page before the answer came
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash(tx('No disbursements found. Save and Calculate first.'), 'error')
      return
    }
    reportData.value = json
    expandedReportRows.value = new Set()
    reportOpen.value = true
  } catch (e) {
    if (pageLeft) return
    showFlash('Loan Report error: ' + e.message, 'error')
  } finally {
    reportLoading.value = false
  }
}

function toggleReportRow(li) {
  const s = new Set(expandedReportRows.value)
  if (s.has(li)) s.delete(li)
  else s.add(li)
  expandedReportRows.value = s
}

// the funding side of a loan: ODA (amber) or bank MTL (green)
function fundingSide(loan) {
  return loan.funded_by === 'by_odas' ? 'oda' : 'bank'
}

// a schedule row: the disbursement, a grace period and an adjusted period stand out, the others alternate
function scheduleRowClass(loan, si) {
  const c = loan.client_schedule?.[si]
  const f = loan.funding_schedule?.[si]
  const rowType = c?.row_type ?? f?.row_type ?? ''
  if (rowType === 'disbursement') return 'loan-sched-row is-disbursement'
  if (rowType === 'grace')        return 'loan-sched-row is-grace'
  if (c?.is_adjusted || f?.is_adjusted) return 'loan-sched-row is-adjusted'
  return si % 2 === 0 ? 'loan-sched-row' : 'loan-sched-row alternate'
}

// the period cell of one side: the disbursement in green, a grace period in amber
function schedCellClass(row, side) {
  const rowType = row?.row_type ?? ''
  const state = rowType === 'disbursement' ? 'is-disbursement' : rowType === 'grace' ? 'is-grace' : 'period'
  return ['loan-sched-cell', side, state]
}

// ── Save & Next ───────────────────────────────────────────────────────────────
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'micro_finance', props.company.id, props.study.id))

const saving      = ref(false)
const calculating = ref(false)
// Save, Calculate and Save & Next are Inertia visits, and a new visit cancels the one in flight: one at a time
const busy = computed(() => saving.value || calculating.value)

function buildPayload() {
  const n = totalMonthsComp.value
  return {
    funding: {
      oda_equity_pct:  [...fundingOda.equity_pct],
      oda_oda_pct:     Array.from({ length: n }, (_, i) => getOdaAutoVal('oda_pct', i)),
      oda_rate:        Array.from({ length: n }, (_, i) => getOdaAutoVal('oda_rate', i)),
      mtl_equity_pct:  [...fundingMtl.equity_pct],
      mtl_loans_pct:   Array.from({ length: n }, (_, i) => getMtlAutoVal('loans_pct', i)),
      mtl_loans_rate:  Array.from({ length: n }, (_, i) => getMtlAutoVal('loans_rate', i)),
    },
  }
}

const saveUrl = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/funding/save`
const calcUrl = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/microfinance/funding/calculate`

function saveData() {
  saving.value = true
  router.post(saveUrl, buildPayload(), {
    preserveScroll: true,
    onSuccess: () => showFlash(tx('Funding structure saved.')),
    onError: () => showFlash(tx('Save failed.'), 'error'),
    onFinish: () => { saving.value = false },
  })
}

function calculate() {
  calculating.value = true
  router.post(calcUrl, buildPayload(), {
    preserveScroll: false,
    preserveState: false,
    onSuccess: () => showFlash(tx('Calculation complete.')),
    onError: () => showFlash(tx('Calculation failed.'), 'error'),
    onFinish: () => { calculating.value = false },
  })
}

function saveAndNext() {
  if (!nextStream.value) return
  saving.value = true
  let leaving = false   // the save worked and the next page is loading: keep every action locked until it has
  router.post(saveUrl, buildPayload(), {
    preserveScroll: true,
    onSuccess: () => {
      leaving = true
      router.visit(nextStream.value.url, { onFinish: () => { saving.value = false } })
    },
    onError: () => { showFlash(tx('Save failed.'), 'error'); saving.value = false },
    onFinish: () => { if (!leaving) saving.value = false },
  })
}
</script>

<style scoped>
.fund-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.fund-page > .card,
.fund-page > .note {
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

.item-col {
  min-width: 260px;
}

.rate-col {
  min-width: 110px;
}

.result-col {
  min-width: 84px;
}

.total-col {
  min-width: 110px;
}

.toggle-col {
  width: 42px;
  min-width: 42px;
}

.grid-table,
.results-table {
  min-width: 100%;
}

.row-note {
  white-space: normal;
  font-weight: 400;
}

.value-row td {
  border-top: 1px solid var(--line-2);
}

/* CopyInput's own input: this page's scope reaches only CopyInput's root .cin, so :deep() */
.cin :deep(input.inp.compact-number) {
  flex: none;
  width: 68px;
}

.cin {
  justify-content: center;
}

.output-value {
  color: var(--sec-ink);
  font-weight: 700;
}

.ink-amber {
  color: var(--amber-ink);
}

.sub-note {
  margin-inline-start: 4px;
}

.empty-state {
  padding: var(--s6);
  color: var(--mute);
  text-align: center;
}

.report-legend {
  margin-bottom: var(--s3);
}

.report-client {
  --sw: var(--k1);
}

.report-bank {
  --sw: var(--k3);
}

.report-oda {
  --sw: var(--k2);
}

.report-dot {
  border-radius: 50%;
}

/* row-state dots look like the tinted rows (soft fill, dark ring), apart from the solid squares */
.report-grace {
  --sw: var(--amber-soft);
  border-color: var(--amber-ink);
  border-width: 2px;
}

.report-disb {
  --sw: var(--green-soft);
  border-color: var(--green-ink);
  border-width: 2px;
}

.report-table-wrap {
  border-radius: var(--r-sm);
}

.report-table {
  min-width: 1200px;
}

.client-col {
  background: color-mix(in srgb, var(--k1) 10%, var(--row-bg, var(--card)));
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.funding-col.bank {
  background: color-mix(in srgb, var(--k3) 10%, var(--row-bg, var(--card)));
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.funding-col.oda {
  background: color-mix(in srgb, var(--k2) 12%, var(--row-bg, var(--card)));
  color: var(--amber-ink);
}

.report-summary {
  cursor: pointer;
}

.report-summary.expanded {
  --row-bg: color-mix(in srgb, var(--sec) 13%, var(--card));
}

.report-caret {
  display: inline-block;
  font-size: 20px;
  line-height: 1;
  transition: transform .15s ease;
}

.report-caret.open {
  transform: rotate(90deg);
}

.schedule-detail {
  --row-bg: var(--surface-2);
}

.schedule-shell {
  padding: 0;
}

.schedule-scroll {
  overflow-x: auto;
}

.schedule-table {
  min-width: 1100px;
  font-size: 12px;
}

.schedule-title {
  padding: 8px 12px;
  border-bottom: 1px solid var(--line);
  font-weight: 700;
  letter-spacing: .03em;
  white-space: normal;
}

.schedule-title.client {
  background: color-mix(in srgb, var(--k1) 8%, var(--card));
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.schedule-title.bank {
  background: color-mix(in srgb, var(--k3) 8%, var(--card));
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.schedule-title.oda {
  background: color-mix(in srgb, var(--k2) 10%, var(--card));
  color: var(--amber-ink);
}

.loan-sched-cell.client {
  background: color-mix(in srgb, var(--k1) 8%, var(--row-bg, var(--card)));
}

.loan-sched-cell.bank {
  background: color-mix(in srgb, var(--k3) 8%, var(--row-bg, var(--card)));
}

.loan-sched-cell.oda {
  background: color-mix(in srgb, var(--k2) 10%, var(--row-bg, var(--card)));
}

.loan-sched-cell.client.emphasis {
  color: color-mix(in srgb, var(--k1) 72%, var(--ink));
}

.loan-sched-cell.bank.emphasis {
  color: color-mix(in srgb, var(--k3) 72%, var(--ink));
}

.loan-sched-cell.oda.emphasis {
  color: var(--amber-ink);
}

.loan-sched-cell.period {
  color: var(--mute);
}

.schedule-gap {
  width: 24px;
  min-width: 24px;
  background: var(--surface-3);
}

/* .schedule-table raises this above the global `.tw tbody tr:hover`, so no schedule row reacts to hover */
.schedule-table .loan-sched-row {
  --row-bg: var(--card);
}

.loan-sched-row.alternate {
  --row-bg: var(--surface-2);
}

.loan-sched-row.is-disbursement {
  --row-bg: var(--green-soft);
}

.loan-sched-row.is-grace {
  --row-bg: var(--amber-soft);
}

.loan-sched-row.is-adjusted {
  --row-bg: var(--cyan-soft);
}

.loan-sched-cell.is-disbursement,
.loan-sched-cell.paid {
  color: var(--green-ink);
  font-weight: 700;
}

.loan-sched-cell.is-grace {
  color: var(--amber-ink);
  font-weight: 700;
}

.loan-sched-cell.loan-sched-empty {
  opacity: .55;
}
</style>

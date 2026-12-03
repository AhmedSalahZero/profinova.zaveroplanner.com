<template>
  <Head :title="tx('General Assumptions — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="general_assumptions" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <h2 class="mt2">{{ tx('General Assumptions') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <div class="mt2">
          <!-- Write-up slide panel -->
          <StudyWriteup
            :study-name="study.name"
            step-key="general_assumptions"
            :step-label="tx('General Assumptions')"
            step-icon="📋"
            :saved-text="writeupText"
            :saved-lang="writeupLang"
            :summary-columns="writeupSummaryColumns"
            :summary-rows="writeupSummaryRows"
            :summary-pills="writeupSummaryPills"
            @update:saved-text="writeupText = $event"
            @update:saved-lang="writeupLang = $event"
          />
        </div>
      </div>
    </div>

    <div class="ga-page">

        <!-- the message the server sends after a save -->
        <div v-if="flashSuccess" class="note ok">{{ flashSuccess }}</div>

        <!-- ══ SECTION 1 — RESERVE ASSUMPTION ══════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Reserve Assumption') }}</h3>
          <p class="mute small">{{ tx('Statutory and FRA regulatory reserve rates applied to net profit.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.reserve = !sections.reserve">
            {{ sections.reserve ? tx('Hide') : tx('Show') }}
          </button>
          <div v-show="sections.reserve" class="reserve-grid mt3">
            <label v-for="f in reserveFields" :key="f.key" class="fld">
              <span>{{ tx(f.label) }}</span>
              <span class="cin">
                <input type="number" step="0.01" min="0" max="100" v-model="form.reserve[f.key]" class="inp wide-num" placeholder="0.00" />
                <span class="cin-suffix">%</span>
              </span>
              <small class="mute">{{ tx(f.hint) }}</small>
            </label>
          </div>
        </section>

        <!-- ══ SECTION 2 — PROFIT DISTRIBUTION ════════════════════════════════ -->
        <section class="card">
          <h3>{{ tx('Profit Distribution Assumption') }}</h3>
          <p class="mute small">{{ tx('Annual profit sharing between employees, board, and shareholders.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.profit = !sections.profit">
            {{ sections.profit ? tx('Hide') : tx('Show') }}
          </button>
          <div v-show="sections.profit" class="tw nomax mt3">
            <table class="ga-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <th v-for="yr in studyYears" :key="yr" class="tc year-col">{{ tx('Yr-{yr}', { yr: yr }) }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in profitRows" :key="row.key">
                  <td class="item-col"><strong>{{ tx(row.label) }}</strong></td>
                  <td v-for="(yr, yi) in studyYears" :key="yr" class="tc">
                    <div class="cell-stack">
                      <select v-if="row.type === 'select'" v-model="form.profit[row.key][yi]" class="sel wide-select">
                        <option value="cash">{{ tx('In Cash') }}</option>
                        <option value="shares">{{ tx('In Shares') }}</option>
                        <option value="mixed">{{ tx('Mixed') }}</option>
                      </select>
                      <!-- Mixed weights: shown inline below the select -->
                      <div v-if="row.type === 'select' && form.profit[row.key][yi] === 'mixed'" class="mix-box">
                        <div class="mix-inputs">
                          <label class="cin">
                            <span class="small mute">{{ tx('Cash') }}</span>
                            <input type="number" min="0" max="100" step="1"
                              v-model.number="form.profit.mixed_cash_pct[yi]"
                              :data-test="yi === 0 ? 'mixed-cash-pct' : undefined"
                              @input="form.profit.mixed_shares_pct[yi] = Math.max(0, 100 - (Number(form.profit.mixed_cash_pct[yi]) || 0))"
                              class="inp compact-number" placeholder="50" />
                            <span class="cin-suffix">%</span>
                          </label>
                          <label class="cin">
                            <span class="small mute">{{ tx('Shares') }}</span>
                            <input type="number" min="0" max="100" step="1"
                              v-model.number="form.profit.mixed_shares_pct[yi]"
                              @input="form.profit.mixed_cash_pct[yi] = Math.max(0, 100 - (Number(form.profit.mixed_shares_pct[yi]) || 0))"
                              class="inp compact-number" placeholder="50" />
                            <span class="cin-suffix">%</span>
                          </label>
                        </div>
                        <!-- Visual bar: the cash share -->
                        <div class="mix-bar">
                          <div class="mix-bar-cash" :style="{ width: `${form.profit.mixed_cash_pct[yi] || 50}%` }"></div>
                        </div>
                      </div>
                      <span v-else-if="row.type !== 'select'" class="cin">
                        <input type="number" step="0.01" min="0" max="100" v-model="form.profit[row.key][yi]" class="inp compact-number" placeholder="0.00" />
                        <span class="cin-suffix">%</span>
                      </span>
                      <!-- Copy to subsequent years -->
                      <button type="button" class="cin-dots" :title="tx('Copy this value to all following years')" @click="fillAcross('profit', row.key, yi)">⋯</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══ SECTION 3 — CBE CORRIDOR & LENDING MARGINS ═════════════════════ -->
        <section class="card">
          <h3>{{ tx('CBE Corridor & Banks Lending Margins & Interest Rates') }}</h3>
          <p class="mute small">{{ tx('Monthly CBE rates + product lending margins. Net CBE = Corridor + Changes (auto-calculated).') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.cbe = !sections.cbe">
            {{ sections.cbe ? tx('Hide') : tx('Show') }}
          </button>
          <div v-show="sections.cbe" class="tw nomax mt3">
            <table class="ga-table">
              <thead>
                <tr>
                  <th class="item-col wide-item">{{ tx('Item') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="(mo, mi) in monthsForYear(yr)" :key="`h-${yr}-${mi}`" class="tc month-col" :class="{ 'yr-start': mi === 0 }">{{ mo }}</th>
                    <th class="tc yt avg-col">{{ tx('Yr.{yr}', { yr: yr }) }}</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in cbeRows" :key="row.key" :class="{ 'computed-row': row.computed }">
                  <td class="item-col" :class="{ 'computed-label': row.computed }"><strong>{{ tx(row.label) }}</strong></td>
                  <template v-for="(yr, yi) in studyYears" :key="yr">
                    <td v-for="(mo, mi) in monthsForYear(yr)" :key="`${yr}-${mi}`" class="tc" :class="{ 'yr-start': mi === 0 }">
                      <!-- Computed: Net CBE -->
                      <span v-if="row.computed" class="num output-value">{{ fmtPct(computedCBE(yi, mi)) }}</span>
                      <!-- Editable -->
                      <div v-else class="cell-stack">
                        <span class="cin">
                          <input type="number" step="0.01" v-model="form.cbe[row.key][idx(yi, mi)]" class="inp compact-number" placeholder="0" />
                          <span class="cin-suffix">%</span>
                        </span>
                        <button type="button" class="cin-dots" :title="tx('Copy to all subsequent months')" @click="fillMonthsFrom('cbe', row.key, idx(yi, mi))">⋯</button>
                      </div>
                    </td>
                    <!-- Year average -->
                    <td class="tc num yt" :class="{ 'output-value': row.computed }">
                      {{ fmtPct(row.computed ? avgComputedCBE(yi) : yearAvg('cbe', row.key, yi)) }}
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══ SECTION 4 — MINIMUM CASH BALANCE POLICY ═══════════════════════ -->
        <section class="card">
          <h3>{{ tx('Minimum Cash Balance Policy') }}</h3>
          <p class="mute small">{{ tx('Monthly minimum cash reserves to maintain throughout the study period.') }}</p>
          <button type="button" class="btn btn-line sm mt2" @click="sections.cash = !sections.cash">
            {{ sections.cash ? tx('Hide') : tx('Show') }}
          </button>
          <div v-show="sections.cash" class="tw nomax mt3">
            <table class="ga-table">
              <thead>
                <tr>
                  <th class="item-col">{{ tx('Item') }}</th>
                  <th class="tc of-col">{{ tx('OF') }}</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="(mo, mi) in monthsForYear(yr)" :key="`ch-${yr}-${mi}`" class="tc month-col cash-col" :class="{ 'yr-start': mi === 0 }">{{ mo }}</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Rows 1 and 2: a share of the next months' disbursement / of all costs -->
                <tr v-for="r in CASH_SHARE_ROWS" :key="r.key">
                  <td class="item-col"><strong>{{ tx(r.label) }}</strong></td>
                  <td class="tc">
                    <select v-model="form.cash[r.of]" class="sel wide-select">
                      <option v-for="p in CASH_PERIODS" :key="p.value" :value="p.value">{{ tx(p.label) }}</option>
                    </select>
                  </td>
                  <template v-for="(yr, yi) in studyYears" :key="yr">
                    <td v-for="(mo, mi) in monthsForYear(yr)" :key="`${yr}-${mi}`" class="tc" :class="{ 'yr-start': mi === 0 }">
                      <div class="cell-stack">
                        <span class="cin">
                          <input type="number" step="0.01" min="0" v-model="form.cash[r.key][idx(yi, mi)]" class="inp compact-number" placeholder="0" />
                          <span class="cin-suffix">%</span>
                        </span>
                        <button type="button" class="cin-dots" :title="tx('Copy to all subsequent months')" @click="fillMonthsFrom('cash', r.key, idx(yi, mi))">⋯</button>
                      </div>
                    </td>
                  </template>
                </tr>

                <!-- Row 3: Fixed Amount -->
                <tr>
                  <td class="item-col"><strong>{{ tx('Fixed Amount') }}</strong></td>
                  <td class="tc mute">—</td>
                  <template v-for="(yr, yi) in studyYears" :key="yr">
                    <td v-for="(mo, mi) in monthsForYear(yr)" :key="`${yr}-${mi}`" class="tc" :class="{ 'yr-start': mi === 0 }">
                      <div class="cell-stack">
                        <input
                          type="text"
                          :value="fmtFixed(form.cash.fixed[idx(yi, mi)])"
                          @focus="e => e.target.value = form.cash.fixed[idx(yi, mi)] || ''"
                          @blur="e => { form.cash.fixed[idx(yi, mi)] = parseRaw(e.target.value); e.target.value = fmtFixed(form.cash.fixed[idx(yi, mi)]) }"
                          @input="e => form.cash.fixed[idx(yi, mi)] = parseRaw(e.target.value)"
                          class="inp amt-input" placeholder="0" />
                        <button type="button" class="cin-dots" :title="tx('Copy to all subsequent months')" @click="fillMonthsFrom('cash', 'fixed', idx(yi, mi))">⋯</button>
                      </div>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ── BOTTOM BAR ── -->
        <div class="toolbar">
          <span class="mute small toolbar-note">{{ tx('All assumptions can be updated at any time before generating results.') }}</span>
          <button type="button" class="btn btn-line" :disabled="saving" @click="submitForm('save')">
            {{ tx('Save & Exit') }}
          </button>
          <button type="button" class="btn" :disabled="saving" @click="submitForm('next')">
            {{ saving ? tx('Saving…') : tx('Save & Next →') }}
          </button>
        </div>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyWriteup from '@/Pages/FinancialStudies/StudyWriteup.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'
import { tx } from '@/i18n/tx'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:             { type: Object, required: true },
  study:               { type: Object, required: true },
  products:            { type: Array,  default: () => [] },
  existingAssumptions: { type: Object, default: () => ({}) },
  existingWriteup:     { type: Object, default: () => ({}) },
  currentStep:         { type: Number, default: 2 },
  sectionStatuses:     { type: Object, default: () => ({}) },
  revenueStreams:       { type: Array,  default: () => [] },
})

const page         = usePage()
const flashSuccess = computed(() => page.props.flash?.success)
const saving       = ref(false)

// ── Write-up state (drives StudyWriteup component) ───────────────────────────
const writeupText = ref(props.existingWriteup?.text ?? '')
const writeupLang = ref(props.existingWriteup?.lang ?? 'en')

// ── Write-up smart summary (auto-generated from form state) ──────────────────
const writeupSummaryColumns = [
  { key: 'item',  label: tx('Item') },
  { key: 'value', label: tx('Value') },
  { key: 'note',  label: tx('Note') },
]

const writeupSummaryRows = computed(() => {
  const rows = []
  const pct  = (v) => (v != null && v !== '') ? `${v}%` : '—'

  // ── Section 1: Reserve ───────────────────────────────────────────────────
  rows.push({ item: '— Reserve & Regulatory', value: '', note: '', _section: true })
  rows.push({ item: tx('Legal Reserve Rate'),  value: pct(form.reserve.legal_reserve_rate), note: tx('Max {v}%', { v: form.reserve.max_legal_reserve ?? '—' }) })
  rows.push({ item: tx('FRA Reserve Rate'),    value: pct(form.reserve.fra_reserve_rate),   note: tx('Max {v}%', { v: form.reserve.max_fra_reserve ?? '—' }) })

  // ── Section 2: Profit Distribution — Y1 snapshot ────────────────────────
  const y1 = studyYears.value[0]
  if (y1) {
    rows.push({ item: `— Profit Distribution (Y${y1})`, value: '', note: '', _section: true })
    rows.push({ item: tx('Employee Share'),  value: pct(form.profit.employee_share[0]),  note: '' })
    rows.push({ item: tx('BOD Share'),       value: pct(form.profit.bod_share[0]),       note: '' })
    rows.push({ item: tx('First Dividend'),  value: pct(form.profit.first_dividend[0]),  note: '' })
    const dtype = form.profit.dividend_type[0]
    rows.push({ item: tx('Dividend Payout'), value: pct(form.profit.dividend_payout[0]),
      note: dtype ? dtype.charAt(0).toUpperCase() + dtype.slice(1) : '—' })
  }

  // ── Section 3: CBE Corridor — M1 snapshot ───────────────────────────────
  const netCBE = (parseFloat(form.cbe.cbe_corridor[0]) || 0) + (parseFloat(form.cbe.cbe_changes[0]) || 0)
  rows.push({ item: '— CBE Rates (Month 1)', value: '', note: '', _section: true })
  rows.push({ item: tx('CBE Corridor'),    value: pct(form.cbe.cbe_corridor[0]), note: '' })
  rows.push({ item: tx('CBE Changes'),     value: pct(form.cbe.cbe_changes[0]),  note: '' })
  rows.push({ item: tx('Net CBE Rate'),    value: `${netCBE}%`,                  note: tx('Corridor + Changes') })

  // ── Section 4: MTLs Lending Margins — M1 per active product ─────────────
  const marginMap = {
    leasing:            { key: 'margin_leasing',            label: tx('Leasing') },
    direct_factoring:   { key: 'margin_direct_factoring',   label: tx('Direct Factoring') },
    reverse_factoring:  { key: 'margin_reverse_factoring',  label: tx('Reverse Factoring') },
    ijara_mortgage:     { key: 'margin_ijara_mortgage',     label: tx('Ijara Mortgage') },
    portfolio_mortgage: { key: 'margin_portfolio_mortgage', label: tx('Portfolio Mortgage') },
    micro_finance:      { key: 'margin_micro',              label: tx('Microfinance') },
    consumer_finance:   { key: 'margin_consumer',           label: tx('Consumer Finance') },
     sukuk:             { key: 'margin_sukuk', label: tx('Sukuk Purchase') },
//
//  (The issuance margin appears automatically in the CBE table rows already,
//   no extra writeup row needed — the table labels make it self-explanatory.)


    securitization:     { key: 'margin_securitization',     label: tx('Securitization') },
  }
  const activeMargins = props.products.filter(p => marginMap[p])
  if (activeMargins.length) {
    rows.push({ item: '— MTLs Banks Lending Margins (Month 1)', value: '', note: '', _section: true })
    activeMargins.forEach(p => {
      const m = marginMap[p]
      rows.push({ item: `${m.label} MTLs Margin`, value: pct(form.cbe[m.key]?.[0]), note: '' })
    })
  }

  // ── Section 5: ODAs + Credit Interest — M1 ──────────────────────────────
  rows.push({ item: '— Other Rates (Month 1)', value: '', note: '', _section: true })
  rows.push({ item: tx('ODAs Banks Lending Margin'),       value: pct(form.cbe.odas_margin?.[0]),    note: '' })
  rows.push({ item: tx('Credit Interest (Surplus Cash)'),  value: pct(form.cbe.credit_interest?.[0]), note: '' })

  // ── Section 6: Minimum Cash Balance — M1 ────────────────────────────────
  rows.push({ item: '— Minimum Cash Balance (Month 1)', value: '', note: '', _section: true })
  rows.push({ item: '% of Disbursement', value: pct(form.cash.disbursement[0]), note: cashPeriodLabel(form.cash.disbursement_of) })
  rows.push({ item: '% of Costs',        value: pct(form.cash.costs[0]),        note: cashPeriodLabel(form.cash.costs_of) })
  rows.push({ item: tx('Fixed Amount'),      value: form.cash.fixed[0] ? Number(form.cash.fixed[0]).toLocaleString() : '—', note: '' })

  return rows
})

const writeupSummaryPills = computed(() => {
  // Show active NBFS services
  // tone: the ZAVERO chart colour of the pill (StudyWriteup.vue)
  const serviceLabels = {
    leasing:            { label: tx('Leasing'),            tone: 'k1' },
    direct_factoring:   { label: tx('Direct Factoring'),   tone: 'k4' },
    reverse_factoring:  { label: tx('Reverse Factoring'),  tone: 'k5' },
    ijara_mortgage:     { label: tx('Ijara Mortgage'),     tone: 'k6' },
    portfolio_mortgage: { label: tx('Portfolio Mortgage'), tone: 'k2' },
    micro_finance:      { label: tx('Microfinance'),       tone: 'k3' },
    consumer_finance:   { label: tx('Consumer Finance'),   tone: 'k2' },
    sukuk:              { label: tx('Sukuk'),              tone: 'k4' },
    securitization:     { label: tx('Securitization'),     tone: 'red' },
  }
  return props.products
    .filter(p => serviceLabels[p])
    .map(p => serviceLabels[p])
})

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({ reserve: true, profit: true, cbe: true, cash: true })

// ── Study years  e.g. [2026, 2027, 2028] ─────────────────────────────────────
// Round 3 (the user's decision, as Vero): the study ends in December of its last year and the grid runs in calendar
// years, each with its average (resources/js/Utils/studyCalendar.js). A July 2026 study of 1 year: Jul–Dec 2026, then
// Jan–Dec 2027 (it was 12 months, July to June, in one block labelled 2026). A January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))

const totalMonths = computed(() => studyTotalMonths(props.study))

// Month labels of calendar year `yr` inside the study, e.g. ["Jul'2026", …, "Dec'2026"]
function monthsForYear(yr) {
  return studyMonthsOfYear(props.study, yr).map(({ mn }) => `${mn}'${yr}`)
}
// The study month of the mi-th month shown under calendar year number yi
function idx(yi, mi) {
  return Math.max(0, studyMonthIndex(props.study, studyYears.value[yi], 0)) + mi
}

// ── Field definitions ─────────────────────────────────────────────────────────
const reserveFields = [
  { key: 'legal_reserve_rate', label: tx('Legal Reserve Rate %'),
    hint: tx('Deducted annually until max is reached') },
  { key: 'max_legal_reserve',  label: tx('Max Legal Reserve % (From Paid Up Capital)'),
    hint: tx('Typically 50% of issued capital') },
  { key: 'fra_reserve_rate',   label: tx('Financial Regulatory Authority Reserve (FRA %)'),
    hint: tx('Mandatory for licensed NBFS entities') },
  { key: 'max_fra_reserve',    label: tx('Max FRA Reserve %'),
    hint: tx('Cap per FRA regulation (from paid-up capital)') },
]

// the two rows of the cash policy that are a share of the next months (their months are % inputs)
const CASH_SHARE_ROWS = [
  { key: 'disbursement', of: 'disbursement_of', label: tx('From Disbursement of') },
  { key: 'costs',        of: 'costs_of',        label: tx('As % of All Costs & Expenses') },
]
// how many months ahead those two rows cover; the write-up summary names the choice with the same words
const CASH_PERIODS = [
  { value: 'next_1', label: tx('Next Month') },
  { value: 'next_2', label: tx('Next 2 Months') },
  { value: 'next_3', label: tx('Next 3 Months') },
]
const cashPeriodLabel = (value) => CASH_PERIODS.find((p) => p.value === value)?.label ?? '—'

const profitRows = [
  { key: 'employee_share',  label: tx('Employee Profit Share Rate'),             type: 'pct'    },
  { key: 'bod_share',       label: tx('Board of Directors Profit Share Rate'),    type: 'pct'    },
  { key: 'first_dividend',  label: tx('Shareholders First Dividend Portion'),     type: 'pct'    },
  { key: 'dividend_payout', label: tx('Shareholders Dividend Payout Ratio %'),    type: 'pct'    },
  { key: 'dividend_type',   label: tx('Shareholders Dividend (In Cash or Shares)'), type: 'select' },
]

// CBE rows — each product gets its OWN separate margin row (not merged)
const cbeRows = computed(() => {
  const p = props.products
  const rows = [
    { key: 'cbe_corridor',     label: tx('CBE Lending Corridor %'),         computed: false },
    { key: 'cbe_changes',      label: tx('CBE Corridor Changes %'),          computed: false },
    { key: 'net_cbe',          label: tx('Net CBE Lending Corridor %'),      computed: true  },
  ]
  if (p.includes('leasing'))
    rows.push({ key: 'margin_leasing',          label: tx('Leasing MTLs Banks Lending Margin %'),                computed: false })
  if (p.includes('direct_factoring'))
    rows.push({ key: 'margin_direct_factoring', label: tx('Direct Factoring MTLs Banks Lending Margin %'),       computed: false })
  if (p.includes('reverse_factoring'))
    rows.push({ key: 'margin_reverse_factoring',label: tx('Reverse Factoring MTLs Banks Lending Margin %'),      computed: false })
  if (p.includes('ijara_mortgage'))
    rows.push({ key: 'margin_ijara_mortgage',   label: tx('Ijara Mortgage MTLs Banks Lending Margin %'),         computed: false })
  if (p.includes('portfolio_mortgage'))
    rows.push({ key: 'margin_portfolio_mortgage',label: tx('Portfolio Mortgage MTLs Banks Lending Margin %'),    computed: false })
  if (p.includes('micro_finance'))
    rows.push({ key: 'margin_micro',            label: tx('Microfinance MTLs Banks Lending Margin %'),           computed: false })
  if (p.includes('consumer_finance'))
    rows.push({ key: 'margin_consumer',         label: tx('Consumer Finance MTLs Banks Lending Margin %'),       computed: false })
  if (p.includes('sukuk')) {
    rows.push({ key: 'margin_sukuk',          label: tx('Sukuk Purchase MTLs Banks Lending Margin %'),         computed: false })
    rows.push({ key: 'margin_sukuk_issuance', label: tx('Sukuk Issuance Distribution Margin % (over CBE)'),    computed: false })
  }
  if (p.includes('securitization'))
    rows.push({ key: 'margin_securitization',   label: tx('Securitization MTLs Banks Lending Margin %'),         computed: false })
  rows.push({ key: 'odas_margin',      label: tx('ODAs Banks Lending Margin Rate %'),                 computed: false })
  rows.push({ key: 'credit_interest',  label: tx('Credit Interest Rate For Surplus Cash %'),          computed: false })
  return rows
})

// Net CBE computed = corridor + changes for that month index
function computedCBE(yi, mi) {
  const i = idx(yi, mi)
  return (parseFloat(form.cbe.cbe_corridor[i]) || 0)
       + (parseFloat(form.cbe.cbe_changes[i])  || 0)
}
// the average of the months of that calendar year in the study (a first year from July has 6)
function avgComputedCBE(yi) {
  const n = monthsForYear(studyYears.value[yi]).length
  let sum = 0
  for (let mi = 0; mi < n; mi++) sum += computedCBE(yi, mi)
  return n ? sum / n : 0
}
function yearAvg(section, key, yi) {
  const arr = form[section][key]
  if (!arr) return 0
  const n = monthsForYear(studyYears.value[yi]).length
  let sum = 0
  for (let mi = 0; mi < n; mi++) sum += parseFloat(arr[idx(yi, mi)]) || 0
  return n ? sum / n : 0
}
function fmtPct(v) {
  return (parseFloat(v) || 0).toFixed(2) + '%'
}

// Fixed amount formatting helpers
function fmtFixed(v) {
  const n = parseFloat(String(v).replace(/,/g, '')) || 0
  if (n === 0) return ''
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
function parseRaw(v) {
  return parseFloat(String(v).replace(/,/g, '')) || 0
}

// ── Array helpers ─────────────────────────────────────────────────────────────

const ea = props.existingAssumptions ?? {}

// A saved row is kept even when the study's length changed: saved months stay, new months take the last
// saved value, the standard value is used only when nothing was saved (resources/js/Utils/restoreSeries.js).
function restoreMonths(key, def = 0) {
  return restoreSeries(ea[key], totalMonths.value, def)
}
function restoreYears(key, def = 0) {
  const parse = typeof def === 'number' ? undefined : (v) => (v === null || v === undefined || v === '' ? def : v)
  return restoreSeries(ea[key], studyYears.value.length, def, parse ? { parse } : {})
}

// ── Reactive form data ────────────────────────────────────────────────────────
const form = reactive({
  reserve: {
    legal_reserve_rate: ea.reserve?.legal_reserve_rate ?? 0,
    max_legal_reserve:  ea.reserve?.max_legal_reserve  ?? 0,
    fra_reserve_rate:   ea.reserve?.fra_reserve_rate   ?? 0,
    max_fra_reserve:    ea.reserve?.max_fra_reserve    ?? 0,
  },
  profit: {
    employee_share:    restoreYears('profit_employee_share',  0),
    bod_share:         restoreYears('profit_bod_share',       0),
    first_dividend:    restoreYears('profit_first_dividend',  0),
    dividend_payout:   restoreYears('profit_dividend_payout', 0),
    dividend_type:     restoreYears('profit_dividend_type', 'cash'),
    mixed_cash_pct:    restoreYears('profit_mixed_cash_pct',   50),
    mixed_shares_pct:  restoreYears('profit_mixed_shares_pct', 50),
  },
  cbe: {
    cbe_corridor:                restoreMonths('cbe_corridor',                22),
    cbe_changes:                 restoreMonths('cbe_changes',                  0),
    margin_leasing:              restoreMonths('margin_leasing',               2),
    margin_direct_factoring:     restoreMonths('margin_direct_factoring',     2.5),
    margin_reverse_factoring:    restoreMonths('margin_reverse_factoring',    2.5),
    margin_ijara_mortgage:       restoreMonths('margin_ijara_mortgage',         3),
    margin_portfolio_mortgage:   restoreMonths('margin_portfolio_mortgage',     3),
    margin_micro:                restoreMonths('margin_micro',                  2),
    margin_consumer:             restoreMonths('margin_consumer',               2),
    margin_sukuk:                restoreMonths('margin_sukuk',                  2),
    margin_sukuk_issuance:       restoreMonths('margin_sukuk_issuance',  2),

    margin_securitization:       restoreMonths('margin_securitization',         2),
    odas_margin:                 restoreMonths('odas_margin',                2.75),
    credit_interest:             restoreMonths('credit_interest',              16),
  },
  cash: {
    disbursement_of: ea.cash?.disbursement_of ?? 'next_1',
    costs_of:        ea.cash?.costs_of        ?? 'next_1',
    disbursement:    restoreMonths('cash_disbursement', 0),
    costs:           restoreMonths('cash_costs',        0),
    fixed:           restoreMonths('cash_fixed',        1000000),
  },
})

// ── Fill-across helpers ───────────────────────────────────────────────────────
// For profit (year arrays)
function fillAcross(section, key, fromIdx) {
  const arr = form[section][key]
  const val = arr[fromIdx]
  for (let i = fromIdx + 1; i < arr.length; i++) arr[i] = val
}
// For CBE / cash (month arrays)
function fillMonthsFrom(section, key, fromIdx) {
  const arr = form[section][key]
  const val = arr[fromIdx]
  for (let i = fromIdx + 1; i < arr.length; i++) arr[i] = val
}

// ── Submit ────────────────────────────────────────────────────────────────────
function submitForm(button) {
  saving.value = true
  const payload = {
    reserve:                { ...form.reserve },
    profit_employee_share:  [...form.profit.employee_share],
    profit_bod_share:       [...form.profit.bod_share],
    profit_first_dividend:  [...form.profit.first_dividend],
    profit_dividend_payout: [...form.profit.dividend_payout],
    profit_dividend_type:   [...form.profit.dividend_type],
    profit_mixed_cash_pct:   [...form.profit.mixed_cash_pct],
    profit_mixed_shares_pct: [...form.profit.mixed_shares_pct],
    cbe_corridor:                [...form.cbe.cbe_corridor],
    cbe_changes:                 [...form.cbe.cbe_changes],
    margin_leasing:              [...form.cbe.margin_leasing],
    margin_direct_factoring:     [...form.cbe.margin_direct_factoring],
    margin_reverse_factoring:    [...form.cbe.margin_reverse_factoring],
    margin_ijara_mortgage:       [...form.cbe.margin_ijara_mortgage],
    margin_portfolio_mortgage:   [...form.cbe.margin_portfolio_mortgage],
    margin_micro:                [...form.cbe.margin_micro],
    margin_consumer:             [...form.cbe.margin_consumer],
    margin_sukuk:                [...form.cbe.margin_sukuk],
    margin_sukuk_issuance:       [...form.cbe.margin_sukuk_issuance],
    margin_securitization:       [...form.cbe.margin_securitization],
    odas_margin:                 [...form.cbe.odas_margin],
    credit_interest:             [...form.cbe.credit_interest],
    cash: { disbursement_of: form.cash.disbursement_of, costs_of: form.cash.costs_of },
    cash_disbursement:      [...form.cash.disbursement],
    cash_costs:             [...form.cash.costs],
    cash_fixed:             [...form.cash.fixed],
    general_assumptions_complete: true,
    writeup: { text: writeupText.value, lang: writeupLang.value },
  }

  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/general-assumptions`,
    { assumptions: payload, submit_button: button },
    {
      // preserveScroll must be false when navigating away so Inertia follows the redirect
      preserveScroll: button !== 'next',
      onSuccess: () => { saving.value = false },
      onError:   () => { saving.value = false },
      onFinish:  () => { saving.value = false },
    }
  )
}
</script>

<style scoped>
.ga-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.ga-page > .card,
.ga-page > .note {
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

.reserve-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: var(--s4);
}

input.wide-num.inp {
  width: 100%;
}

.reserve-grid .cin {
  width: 100%;
}

.ga-table {
  min-width: 100%;
}

.item-col {
  min-width: 240px;
}

/* the first column names a row: it wraps instead of being cut */
.ga-table td.item-col {
  max-width: 300px;
  white-space: normal;
}

.wide-item {
  min-width: 300px;
}

.year-col {
  min-width: 185px;
}

.month-col {
  min-width: 96px;
}

.cash-col {
  min-width: 140px;
}

.avg-col,
.of-col {
  min-width: 100px;
}

/* the first month of each year: a line before it */
.yr-start {
  border-inline-start: 2px solid var(--line-2);
}

.cell-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
}

input.inp.compact-number {
  width: 72px;
}

/* wide enough for "In Shares" and "Next 2 Months" next to the chevron */
select.sel.wide-select {
  min-width: 150px;
}

input.amt-input.inp {
  width: 120px;
  text-align: end;
}

/* the computed Net CBE row */
.computed-row {
  --row-bg: color-mix(in srgb, var(--sec) 6%, var(--card));
}

.computed-label,
.output-value {
  color: var(--sec-ink);
  font-weight: 700;
}

.mix-box {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin-top: 4px;
}

.mix-inputs {
  display: flex;
  gap: 6px;
}

.mix-bar {
  display: flex;
  height: 6px;
  overflow: hidden;
  border-radius: 999px;
  background: var(--surface-3);
}

.mix-bar-cash {
  height: 100%;
  background: var(--sec);
  transition: width .2s ease;
}

.toolbar-note {
  margin-inline-end: auto;
}
</style>

<template>
  <Head :title="tx('Loan Calculator')" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('Tools') }}</p>
        <h2>{{ tx('🧮 Loan Calculator') }}</h2>
        <p class="lead mb0">{{ tx('Day-count: Actual days / 360 · All schedule types · CBE corridor changes · Excel export') }}</p>
      </div>
      <div class="actions">
        <div class="seg le-modes" role="group" :aria-label="tx('Schedule type')">
          <button v-for="mode in modes" :key="mode.value" type="button" class="btn sm" :class="{ 'btn-line': form.schedule_type !== mode.value }" :aria-pressed="String(form.schedule_type === mode.value)" @click="form.schedule_type = mode.value; result = null">{{ tx(mode.label) }}</button>
        </div>
      </div>
    </div>

    <div class="le-grid">

      <!-- ══════════ the inputs ══════════ -->
      <div class="le-inputs">

        <section class="card">
          <h3>{{ tx('Loan Parameters') }}</h3>
          <div class="le-fields">
            <div class="fld">
              <label class="fld-label" for="le-principal">{{ tx('Principal (EGP)') }}</label>
              <input id="le-principal" v-model.number="form.principal" type="number" class="inp" placeholder="1,000,000" />
            </div>
            <div class="fld">
              <label class="fld-label" for="le-rate">{{ tx('Annual Rate (%)') }}</label>
              <span class="le-suffixed"><input id="le-rate" v-model.number="form.annual_rate" type="number" step="0.01" class="inp" placeholder="20" /><span class="le-suffix" aria-hidden="true">%</span></span>
            </div>
            <div class="fld">
              <label class="fld-label" for="le-term">{{ tx('Term (total months)') }}</label>
              <input id="le-term" v-model.number="form.term_months" type="number" class="inp" placeholder="36" />
            </div>
            <div class="fld">
              <label class="fld-label" for="le-date">{{ tx('Disbursement Date') }}</label>
              <input id="le-date" v-model="form.disbursement_date" type="date" class="inp" />
            </div>
            <div class="fld">
              <label class="fld-label" for="le-interval">{{ tx('Installment Interval') }}</label>
              <select id="le-interval" v-model="form.installment_interval" class="sel">
                <option value="monthly">{{ tx('Monthly') }}</option>
                <option value="quarterly">{{ tx('Quarterly (every 3 months)') }}</option>
                <option value="semi_annual">{{ tx('Semi-Annual (every 6 months)') }}</option>
              </select>
              <p class="small le-cyan mb0">{{ tx('{derivedPeriods} period{v} · {term_months} months ÷ {intervalMonths} mo/period', { derivedPeriods: derivedPeriods, v: derivedPeriods !== 1 ? 's' : '', term_months: form.term_months, intervalMonths: intervalMonths }) }}</p>
            </div>
            <div v-if="form.schedule_type !== 'variable'" class="fld">
              <label class="fld-label" for="le-timing">{{ tx('Payment Timing') }}</label>
              <select id="le-timing" v-model="form.payment_timing" class="sel">
                <option value="end">{{ tx('End of Period (Arrears)') }}</option>
                <option value="begin">{{ tx('Beginning of Period (Advance)') }}</option>
              </select>
            </div>
            <div v-if="!modeValues.includes(form.schedule_type)" class="fld">
              <label class="fld-label" for="le-type">{{ tx('Schedule Type') }}</label>
              <select id="le-type" v-model="form.schedule_type" class="sel">
                <option value="normal">{{ tx('Normal (Annuity / Flat Rate)') }}</option>
                <option value="variable">{{ tx('Variable (Fixed Principal + Actual Interest)') }}</option>
                <option value="step_up">{{ tx('Step-Up') }}</option>
                <option value="step_down">{{ tx('Step-Down') }}</option>
                <option value="grace_no_cap">{{ tx('Grace — Interest Paid (No Cap)') }}</option>
                <option value="grace_cap">{{ tx('Grace — Interest Capitalised') }}</option>
                <option value="step_up_grace">{{ tx('Step-Up + Grace (Capitalised)') }}</option>
                <option value="step_down_grace">{{ tx('Step-Down + Grace (Capitalised)') }}</option>
                <option value="step_up_grace_no_cap">{{ tx('Step-Up + Grace (Interest Paid)') }}</option>
                <option value="step_down_grace_no_cap">{{ tx('Step-Down + Grace (Interest Paid)') }}</option>
              </select>
            </div>
            <div v-if="hasGrace" class="fld">
              <label class="fld-label" for="le-grace">{{ tx('Grace Period (months)') }} <span class="mute">{{ tx('— multiple of {intervalMonths}', { intervalMonths: intervalMonths }) }}</span></label>
              <input id="le-grace" v-model.number="form.grace_months" type="number" min="0" :step="intervalMonths" class="inp" placeholder="6" />
            </div>
          </div>
        </section>

        <!-- the variable schedule -->
        <section v-if="form.schedule_type === 'variable'" class="card le-box tone-cyan">
          <h3>{{ tx('Variable Schedule Logic') }}</h3>
          <div class="small le-logic">
            <p><strong>{{ tx('Principal per period') }}</strong> {{ tx('= Total Principal ÷ {v} amort. periods', { v: derivedPeriods - gracePeriods }) }}</p>
            <p><strong>{{ tx('Interest per period') }}</strong> {{ tx('= Opening Balance × (Rate × Actual Days / 360)') }}</p>
            <p><strong>{{ tx('Installment') }}</strong> {{ tx('= Fixed Principal + Actual Interest') }}</p>
            <p class="t-amber">{{ tx('⚡ CBE corridor changes affect only the interest — principal per period stays fixed.') }}</p>
            <p v-if="form.principal > 0 && derivedPeriods > gracePeriods" class="le-fixed">{{ tx('Fixed principal / period: {fmtNum}', { fmtNum: fmtNum(form.principal / (derivedPeriods - gracePeriods)) }) }}</p>
          </div>
          <div class="fld mt3">
            <label class="fld-label" for="le-vgrace">{{ tx('Grace Period (months)') }}</label>
            <input id="le-vgrace" v-model.number="form.grace_months" type="number" min="0" :step="intervalMonths" class="inp" placeholder="0" />
            <p class="mute small mb0">{{ tx('During grace: interest only paid, principal deferred.') }}</p>
          </div>
        </section>

        <!-- the steps -->
        <section v-if="hasSteps" class="card">
          <h3>{{ tx('Step Parameters') }}</h3>
          <p class="mute small">{{ tx('The') }} <strong class="le-ink">{{ tx('installment amount') }}</strong> {{ tx('steps up or down by a fixed % at each interval. Interest rate stays constant.') }}</p>
          <div class="le-fields">
            <div class="fld">
              <label class="fld-label" for="le-step">{{ tx('Step %') }} <span class="mute">{{ tx('(per step)') }}</span></label>
              <span class="le-suffixed"><input id="le-step" v-model.number="form.step_pct" type="number" step="0.5" min="0" max="50" class="inp" placeholder="5" /><span class="le-suffix" aria-hidden="true">%</span></span>
            </div>
            <div class="fld">
              <label class="fld-label" for="le-step-interval">{{ tx('Step Interval') }}</label>
              <select id="le-step-interval" v-model="form.step_interval" class="sel">
                <option value="quarterly" :disabled="form.installment_interval === 'semi_annual'">{{ tx('Every 3 months (Quarterly)') }}</option>
                <option value="semi_annual">{{ tx('Every 6 months (Semi-Annual)') }}</option>
                <option value="annual">{{ tx('Every 12 months (Annual)') }}</option>
              </select>
            </div>
            <div v-if="form.step_pct > 0 && form.term_months > 0">
              <p class="mute small mb0">{{ tx('Installment groups:') }}</p>
              <div class="le-groups">
                <div v-for="(g, i) in stepGroupPreview" :key="i" class="le-group" :class="{ first: i === 0 }">
                  <span>{{ tx('Group {v} (p. {from}–{to})', { v: i + 1, from: g.from, to: g.to }) }}</span>
                  <strong>× {{ g.multiplier.toFixed(4) }}</strong>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- the CBE corridor changes -->
        <section class="card">
          <div class="row le-head">
            <h3 class="mb0">{{ tx('CBE Corridor Changes') }}</h3>
            <button type="button" class="btn sm" @click="addCorridorChange">{{ tx('+ Add') }}</button>
          </div>
          <p v-if="form.corridor_changes.length === 0" class="mute small mb0 mt2">{{ tx('No changes — base rate applies throughout.') }}</p>
          <div v-for="(change, i) in form.corridor_changes" :key="i" class="le-change">
            <div class="row le-head">
              <span class="mute small">{{ tx('Change {v}', { v: i + 1 }) }}</span>
              <button type="button" class="le-x" :aria-label="tx('Remove change {v}', { v: i + 1 })" @click="removeCorridorChange(i)">✕</button>
            </div>
            <div class="le-change-grid">
              <div class="fld le-wide"><label class="fld-label" :for="`le-c${i}-date`">{{ tx('Effective Date') }}</label><input :id="`le-c${i}-date`" v-model="change.date" type="date" class="inp" /></div>
              <div class="fld"><label class="fld-label" :for="`le-c${i}-rate`">{{ tx('Corridor (%)') }}</label><input :id="`le-c${i}-rate`" v-model.number="change.corridor_rate" type="number" step="0.25" class="inp" /></div>
              <div class="fld"><label class="fld-label" :for="`le-c${i}-margin`">{{ tx('Margin (%)') }}</label><input :id="`le-c${i}-margin`" v-model.number="change.margin" type="number" step="0.01" class="inp" /></div>
              <div class="fld"><span class="fld-label">{{ tx('Net Rate') }}</span><strong class="le-net le-cyan">{{ ((change.corridor_rate || 0) + (change.margin || 0)).toFixed(2) }}%</strong></div>
            </div>
          </div>
        </section>

        <button type="button" class="btn le-full" :disabled="loading" @click="calculate">{{ loading ? tx('Calculating…') : tx('⚡ Calculate Schedule') }}</button>
        <button v-if="result" type="button" class="btn btn-line le-full" :disabled="exporting" @click="exportExcel">{{ exporting ? tx('Preparing…') : tx('📥 Export to Excel') }}</button>
        <p v-if="error" class="note bad mb0">{{ error }}</p>
      </div>

      <!-- ══════════ the results ══════════ -->
      <div class="le-results">

        <div v-if="result" class="tiles">
          <div class="tile"><span>{{ tx('Principal') }}</span><b>{{ fmt(result.summary.original_principal) }}</b></div>
          <div class="tile"><span>{{ result.params.is_variable ? tx('Principal / Period') : (result.params.is_stepped ? tx('Base PMT (Grp 1)') : tx('PMT')) }} <span class="mute">({{ result.params.installment_interval }})</span></span><b>{{ fmt(result.params.pmt_base) }}</b></div>
          <div class="tile"><span>{{ tx('Total Interest') }}</span><b>{{ fmt(result.summary.total_interest) }}</b></div>
          <div class="tile"><span>{{ tx('Total Paid') }}</span><b>{{ fmt(result.summary.total_installments) }}</b></div>
        </div>

        <!-- what the schedule is -->
        <section v-if="result" class="card le-meta small">
          <span><span class="mute">{{ tx('Basis:') }}</span> {{ result.params.day_count_basis }}</span>
          <span><span class="mute">{{ tx('Interval:') }}</span> {{ tx('{installment_interval} ({months_per_period} mo/period)', { installment_interval: result.params.installment_interval, months_per_period: result.params.months_per_period }) }}</span>
          <span><span class="mute">{{ tx('Periods:') }}</span> {{ result.params.total_periods }}</span>
          <span><span class="mute">{{ tx('Grace:') }}</span> {{ tx('{grace_periods} periods', { grace_periods: result.params.grace_periods }) }}</span>
          <span v-if="!result.params.is_variable"><span class="mute">{{ tx('Timing:') }}</span> {{ result.params.payment_timing }}</span>
          <span><span class="mute">{{ tx('Type:') }}</span> {{ result.params.schedule_type }}</span>
          <strong v-if="result.params.is_variable" class="le-cyan">{{ tx('↳ Variable: fixed principal {fmt} / period · interest varies by actual days & rate', { fmt: fmt(result.params.principal_per_period) }) }}</strong>
          <span v-if="result.params.is_stepped">{{ tx('↳ Step: {n}% every {step_interval_periods} period(s) · Base PMT = {fmt}', { n: (result.params.step_pct * 100).toFixed(1), step_interval_periods: result.params.step_interval_periods, fmt: fmt(result.params.pmt_base) }) }}</span>
          <strong v-if="isExpanded" class="t-amber">{{ tx('↳ Expanded: accrual rows shown between payment rows') }}</strong>
        </section>

        <!-- the schedule -->
        <section v-if="result" class="card le-sched">
          <div class="row le-head">
            <div class="row gap2">
              <h3 class="mb0">{{ tx('Amortisation Schedule') }}</h3>
              <span class="badge">{{ tx('{n} rows', { n: result.schedule.length }) }}</span>
            </div>
            <button type="button" class="btn btn-line sm" :disabled="exporting" @click="exportExcel">{{ exporting ? tx('Preparing…') : tx('Export to Excel') }}</button>
          </div>
          <div class="tw mt3">
            <table>
              <thead>
                <tr>
                  <th>#</th>
                  <th>{{ tx('Date') }}</th>
                  <th class="num">{{ tx('Days') }}</th>
                  <th class="num">{{ tx('Annual Rate') }}</th>
                  <th class="num">{{ tx('Opening Balance') }}</th>
                  <th v-if="!isExpanded" class="num">{{ tx('Interest') }}</th>
                  <template v-else>
                    <th class="num">{{ tx('Monthly Interest') }}</th>
                    <th class="num">{{ tx('Interest Payment') }}</th>
                  </template>
                  <th class="num">{{ tx('Principal') }}</th>
                  <th class="num">{{ tx('Installment') }}</th>
                  <th class="num">{{ tx('Closing Balance') }}</th>
                  <th>{{ tx('Note') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, idx) in result.schedule" :key="idx" :class="rowClass(row)">
                  <td class="mute"><strong v-if="row.row_type === 'disbursement'" class="le-blue">{{ tx('D') }}</strong><span v-else>{{ row.month_num }}</span></td>
                  <td>{{ row.period_label }}</td>
                  <td class="num mute">{{ row.days_in_period || '—' }}</td>
                  <td class="num le-blue">{{ row.row_type === 'disbursement' ? '—' : row.annual_rate }}</td>
                  <td class="num">{{ fmt(row.opening_balance) }}</td>
                  <td v-if="!isExpanded" class="num t-amber">{{ row.row_type === 'disbursement' ? '—' : fmt(row.interest) }}</td>
                  <template v-else>
                    <td class="num" :class="row.row_type === 'accrual' ? 't-amber' : 'mute'">{{ row.row_type === 'disbursement' ? '—' : fmt(row.monthly_interest) }}</td>
                    <td class="num t-amber">{{ (row.row_type === 'payment' && !row.is_grace) ? fmt(row.interest_payment) : (row.row_type === 'disbursement' ? '—' : '0.00') }}</td>
                  </template>
                  <td class="num pos">{{ row.row_type === 'disbursement' ? '—' : fmt(row.principal) }}</td>
                  <td class="num le-strong" :class="row.row_type === 'disbursement' ? 'le-blue' : (row.is_adjusted ? 't-amber' : '')">{{ row.row_type === 'disbursement' ? fmt(row.disbursement) : fmt(row.installment) }}</td>
                  <td class="num" :class="{ 'pos le-strong': row.closing_balance < 1 && row.closing_balance >= 0 }">{{ fmt(row.closing_balance) }}</td>
                  <td :class="noteClass(row)">{{ tx(row.note) }}</td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="tot">
                  <td colspan="4">{{ tx('TOTALS') }}</td>
                  <td></td>
                  <td v-if="!isExpanded" class="num">{{ fmt(result.summary.total_interest) }}</td>
                  <template v-else>
                    <td></td>
                    <td class="num">{{ fmt(result.summary.total_interest) }}</td>
                  </template>
                  <td class="num">{{ fmt(result.summary.total_principal_paid) }}</td>
                  <td class="num">{{ fmt(result.summary.total_installments) }}</td>
                  <td></td>
                  <td></td>
                </tr>
              </tfoot>
            </table>
          </div>
        </section>

        <!-- before a calculation -->
        <section v-if="!result && !loading" class="card le-empty">
          <div class="le-empty-icon" aria-hidden="true">📊</div>
          <p class="mb0">{{ tx('Select a schedule type and click') }} <strong>{{ tx('Calculate Schedule') }}</strong></p>
          <p class="mute small">{{ tx('The full amortisation table will appear here') }}</p>
          <div class="le-types">
            <button v-for="t in typeReference" :key="t.value" type="button" class="le-type" @click="form.schedule_type = t.value; result = null">
              <strong :class="t.tone">{{ tx(t.label) }}</strong>
              <span class="mute small">{{ tx(t.desc) }}</span>
            </button>
          </div>
        </section>

      </div>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'
import { tx } from '@/i18n/tx'

// ── Quick mode tabs ──────────────────────────────────────────────────
const modes = [
  { value: 'normal',   label: tx('Annuity') },
  { value: 'variable', label: tx('Variable') },
  { value: 'step_up',  label: tx('Step-Up') },
  { value: 'step_down',label: tx('Step-Down') },
  { value: 'grace_cap',label: tx('Grace') },
]
const modeValues = modes.map(m => m.value)

// ── Type reference cards (empty state) ──────────────────────────────
// the name of each type in its tone (a ZAVERO tone class)
const typeReference = [
  { value: 'normal',       label: tx('Annuity'),             tone: 'tone-blue',   desc: tx('Fixed installment, PMT solved') },
  { value: 'variable',     label: tx('Variable'),            tone: 'tone-cyan',   desc: tx('Fixed principal + actual interest') },
  { value: 'step_up',      label: tx('Step-Up'),             tone: 'tone-green',  desc: tx('Installment grows each interval') },
  { value: 'step_down',    label: tx('Step-Down'),           tone: 'tone-violet', desc: tx('Installment shrinks each interval') },
  { value: 'grace_no_cap', label: tx('Grace (No Cap)'),      tone: 'tone-amber',  desc: tx('Interest paid, principal deferred') },
  { value: 'grace_cap',    label: tx('Grace (Capitalised)'), tone: 'tone-red',    desc: tx('Interest added to balance') },
  { value: 'step_up_grace',   label: tx('Step-Up + Grace'), tone: 'tone-green',  desc: tx('Grace then stepped-up PMT') },
  { value: 'step_down_grace', label: tx('Step-Down + Grace'),tone: 'tone-pink',   desc: tx('Grace then stepped-down PMT') },
  // round 3: Vero's "grace + step without capitalization": the grace interest is paid, then stepped installments
  { value: 'step_up_grace_no_cap',   label: tx('Step-Up + Grace (No Cap)'),   tone: 'tone-green', desc: tx('Interest paid in grace, then stepped-up PMT') },
  { value: 'step_down_grace_no_cap', label: tx('Step-Down + Grace (No Cap)'), tone: 'tone-pink',  desc: tx('Interest paid in grace, then stepped-down PMT') },
]

// ── Form State ───────────────────────────────────────────────────────
const form = ref({
  principal:            1000000,
  annual_rate:          20,
  term_months:          36,
  disbursement_date:    '2026-01-01',
  payment_timing:       'end',
  installment_interval: 'monthly',
  schedule_type:        'normal',
  grace_months:         0,
  step_pct:             5,
  step_interval:        'annual',
  corridor_changes:     [],
})

const result    = ref(null)
const loading   = ref(false)
const exporting = ref(false)
const error     = ref(null)

// ── Derived ──────────────────────────────────────────────────────────
const INTERVAL_MONTHS = { monthly: 1, quarterly: 3, semi_annual: 6 }

const intervalMonths = computed(() => INTERVAL_MONTHS[form.value.installment_interval] || 1)
const derivedPeriods = computed(() => Math.ceil(form.value.term_months / intervalMonths.value))
const isExpanded     = computed(() => result.value?.params?.is_expanded === true)

const gracePeriods   = computed(() =>
  Math.floor((form.value.grace_months || 0) / intervalMonths.value)
)

const hasGrace = computed(() =>
  ['grace_no_cap','grace_cap','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(form.value.schedule_type)
)
const hasSteps = computed(() =>
  ['step_up','step_down','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(form.value.schedule_type)
)

// Step group preview
const stepGroupPreview = computed(() => {
  if (!hasSteps.value || !form.value.step_pct || !form.value.term_months) return []
  const STEP_INTERVAL_MONTHS = { quarterly: 3, semi_annual: 6, annual: 12 }
  const stepIntervalMonths   = STEP_INTERVAL_MONTHS[form.value.step_interval] || 12
  const mpp                  = intervalMonths.value
  const stepIntervalPeriods  = Math.max(1, Math.round(stepIntervalMonths / mpp))
  const grace                = gracePeriods.value
  const amort                = derivedPeriods.value - grace
  const isUp                 = ['step_up','step_up_grace','step_up_grace_no_cap'].includes(form.value.schedule_type)
  const pct                  = form.value.step_pct / 100

  const groups = []
  let i = 0
  while (i < amort) {
    const groupIdx   = Math.floor(i / stepIntervalPeriods)
    const multiplier = Math.pow(1 + (isUp ? 1 : -1) * pct, groupIdx)
    const from       = grace + i + 1
    const to         = Math.min(grace + i + stepIntervalPeriods, derivedPeriods.value)
    groups.push({ from, to, multiplier })
    i += stepIntervalPeriods
  }
  return groups
})

// ── Corridor Changes ─────────────────────────────────────────────────
function addCorridorChange()     { form.value.corridor_changes.push({ date: '', corridor_rate: 0, margin: 0 }) }
function removeCorridorChange(i) { form.value.corridor_changes.splice(i, 1) }

// ── Payload ──────────────────────────────────────────────────────────
function buildPayload() {
  const p = { ...form.value }
  if (!hasGrace.value && form.value.schedule_type !== 'variable') p.grace_months = 0
  if (!hasSteps.value) { p.step_pct = 0; p.step_interval = 'annual' }
  if (form.value.schedule_type === 'variable') p.payment_timing = 'end' // variable always end
  return p
}

// ── Calculate ────────────────────────────────────────────────────────
async function calculate() {
  loading.value = true
  error.value   = null
  result.value  = null

  try {
    const res = await axios.post('/loan-engine/calculate', buildPayload())
    if (res.data.success) {
      result.value = res.data.data
    } else {
      error.value = res.data.error || tx('Calculation failed')
    }
  } catch (e) {
    const errs = e.response?.data?.errors
    error.value = errs
      ? Object.values(errs).flat().join(' | ')
      : (e.response?.data?.error || e.message || tx('Server error'))
  } finally {
    loading.value = false
  }
}

// ── Export ───────────────────────────────────────────────────────────
async function exportExcel() {
  exporting.value = true
  error.value     = null
  try {
    const res = await axios.post('/loan-engine/export', buildPayload(), { responseType: 'blob' })
    const blob = new Blob([res.data], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    })
    const url  = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href  = url
    const cd   = res.headers['content-disposition'] || ''
    const m    = cd.match(/filename="?([^"]+)"?/)
    link.download = m ? m[1] : 'LoanSchedule.xlsx'
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(url)
  } catch (e) {
    error.value = 'Export failed: ' + (e.message || tx('Unknown error'))
  } finally {
    exporting.value = false
  }
}

// ── Row Styling ───────────────────────────────────────────────────────
function rowClass(row) {
  if (row.row_type === 'disbursement') return 'disbursement-row'
  if (row.row_type === 'accrual')      return 'accrual-row'
  if (row.is_grace)                    return 'grace-row'
  if (row.is_last)                     return 'last-row'
  return 'normal-row'
}

// the note of a row, as ZAVERO classes: a disbursement blue, an accrual amber and slanted, grace or an adjusted row amber
function noteClass(row) {
  if (row.row_type === 'disbursement') return 'le-blue le-strong'
  if (row.row_type === 'accrual')      return 't-amber le-italic'
  if (row.is_grace)                    return 't-amber'
  if (row.is_adjusted)                 return 't-amber'
  return 'mute'
}

// ── Formatter ─────────────────────────────────────────────────────────
function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-EG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
function fmtNum(val) {
  return Number(val).toLocaleString('en-EG', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
/* the two columns: the inputs and the results */
.le-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

@media (min-width: 1200px) {
  .le-grid {
    grid-template-columns: minmax(280px, 1fr) minmax(0, 3fr);
  }
}

.le-inputs,
.le-results {
  display: flex;
  flex-direction: column;
  gap: var(--s3);
  min-width: 0;
}

.le-inputs .card,
.le-results .card,
.le-results .tiles {
  margin-bottom: 0;
}

/* the summary figures have two decimals: a smaller figure keeps them on one line */
.le-results .tile > b {
  font-size: 20px;
}

.le-fields {
  display: grid;
  gap: var(--s3);
}

.fld-label {
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
}

.le-suffixed {
  position: relative;
  display: block;
}

.le-suffixed .inp {
  width: 100%;
  padding-inline-end: 28px;
}

.le-suffix {
  position: absolute;
  top: 50%;
  inset-inline-end: 10px;
  color: var(--mute);
  font-size: 12px;
  font-weight: 700;
  transform: translateY(-50%);
  pointer-events: none;
}

.le-cyan { color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); }
.le-blue { color: var(--blue-ink); }
.le-ink { color: var(--ink); }
.le-strong { font-weight: 700; }
.le-italic { font-style: italic; }

.le-head {
  justify-content: space-between;
}

/* the variable schedule box, in the cyan tone */
.le-box {
  border-color: color-mix(in srgb, var(--tone) 35%, var(--line));
  background: color-mix(in srgb, var(--tone) 6%, var(--card));
}

.le-logic p {
  margin: 0 0 6px;
  color: var(--mute);
}

.le-logic strong {
  color: var(--ink);
}

.le-fixed {
  padding: 6px 8px;
  border-radius: var(--r-sm);
  background: color-mix(in srgb, var(--cyan) 12%, var(--card));
  color: color-mix(in srgb, var(--cyan) 72%, var(--ink)) !important;
  font-weight: 700;
}

/* the step groups */
.le-groups {
  display: flex;
  flex-direction: column;
  gap: 4px;
  max-height: 144px;
  margin-top: 4px;
  overflow-y: auto;
}

.le-group {
  display: flex;
  justify-content: space-between;
  padding: 4px 8px;
  border-radius: 6px;
  background: var(--surface-2);
  color: var(--mute);
  font-size: 12px;
}

.le-group.first {
  background: var(--blue-soft);
  color: var(--blue-ink);
}

/* a corridor change */
.le-change {
  margin-top: var(--s3);
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.le-change-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--s2);
  margin-top: 6px;
}

.le-wide {
  grid-column: 1 / -1;
}

.le-net {
  display: block;
  padding-top: 7px;
}

.le-x {
  padding: 0 4px;
  border: 0;
  background: transparent;
  color: var(--red-ink);
  cursor: pointer;
}

.le-full {
  width: 100%;
}

/* what the schedule is */
.le-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
}

/* the schedule: row kinds tinted (the .tw row colour) */
.le-sched .tw td {
  white-space: nowrap;
}

.disbursement-row { --row-bg: color-mix(in srgb, var(--blue) 8%, var(--card)); }
.accrual-row { --row-bg: color-mix(in srgb, var(--amber) 7%, var(--card)); }
.grace-row { --row-bg: color-mix(in srgb, var(--amber) 10%, var(--card)); }
.last-row { --row-bg: color-mix(in srgb, var(--green) 9%, var(--card)); }

/* before a calculation: the schedule types */
.le-empty {
  text-align: center;
}

.le-empty-icon {
  margin-bottom: var(--s2);
  font-size: 40px;
}

.le-types {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr));
  gap: var(--s2);
  max-width: 760px;
  margin: var(--s4) auto 0;
  text-align: start;
}

.le-type {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 10px 12px;
  border: 1.5px solid var(--line-2);
  border-radius: var(--r-sm);
  background: var(--surface-2);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.le-type:hover {
  border-color: var(--sec);
}

.le-type strong {
  color: color-mix(in srgb, var(--tone, var(--ink)) 72%, var(--ink));
  font-size: 12.5px;
}

/* the number boxes have no spinners */
input[type="number"]::-webkit-inner-spin-button,
input[type="number"]::-webkit-outer-spin-button { -webkit-appearance: none; }
input[type="number"] { -moz-appearance: textfield; }
</style>

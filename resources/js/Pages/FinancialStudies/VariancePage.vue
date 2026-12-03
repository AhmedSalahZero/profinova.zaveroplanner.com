<template>
  <Head :title="tx('Actual vs Budget — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="results" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/results`" class="backlink">{{ tx('← Back to Financial Results') }}</a>
        <h2 class="mt2">{{ tx('📊 Actual vs Budget') }}</h2>
        <p class="lead mb0">{{ tx('{name} · {name2} — variance analysis', { name: company.name, name2: study.name }) }}</p>
        <div class="row gap2 mt3">
          <!-- Granularity toggle -->
          <div class="seg" role="group" :aria-label="tx('Columns')">
            <button v-for="g in ['Monthly','Annual']" :key="g" type="button" class="btn sm" :class="{ 'btn-line': granularity !== g }"
              :aria-pressed="granularity === g" @click="granularity = g">{{ g }}</button>
          </div>
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/actuals`" class="btn sm">{{ tx('✏️ Edit Actuals') }}</a>
        </div>
      </div>
    </div>

    <div class="var-page">

        <!-- ── HOW-TO HINT ── -->
        <div class="note info">
          {{ tx('📝 Click') }} <strong>✎</strong> {{ tx('in any Var% cell to add a variance note and action. A') }} <strong>📝</strong> {{ tx('icon means a note already exists — click to edit it. Go to') }} <strong>{{ tx('✏️ Edit Actuals') }}</strong> {{ tx('to add or update actual figures.') }}
        </div>

        <!-- ── STATEMENT TABS ── -->
        <div class="subtabs" role="tablist" :aria-label="tx('Statements')">
          <button v-for="tab in statementTabs" :key="tab.key" type="button" role="tab"
            :class="{ on: activeStatement === tab.key }" :aria-selected="activeStatement === tab.key"
            @click="activeStatement = tab.key">{{ tx(tab.label) }}</button>
        </div>

        <section v-show="activeStatement==='income'" class="card">
          <div class="var-head">
            <div>
              <h3 class="mb0">{{ tx('Income Statement — Actual vs Budget') }}</h3>
              <p class="mute small mb0">{{ tx('{granularity} view · {study_currency}', { granularity: granularity, study_currency: study.study_currency }) }}</p>
            </div>
            <div class="row gap2">
              <span class="badge">{{ tx('Budget') }}</span>
              <span class="badge v-actual">{{ tx('Actual') }}</span>
              <span class="badge b-amber">{{ tx('Var %') }}</span>
            </div>
          </div>
          <div class="tw nomax">
            <table class="var-table" :class="{ 'var-wide': granularity === 'Monthly' }">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Line Item') }}</th>
                  <template v-for="col in displayColumns" :key="col.key">
                    <th class="num c-info col-head">{{ tx(col.label) }}</th>
                    <th class="num v-actual-ink col-head">{{ tx('Actual') }}</th>
                    <th class="num c-warn col-var">{{ tx('Var%') }}</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in incomeStatementRows" :key="ri">
                  <tr v-if="row.spacer" class="var-spacer"><td :colspan="1+displayColumns.length*3"></td></tr>
                  <tr v-else-if="row.section" class="sub">
                    <td class="label-col sec-cell">{{ row.section }}</td>
                    <td :colspan="displayColumns.length*3"></td>
                  </tr>
                  <tr v-else :class="{ tot: row.isTotal }">
                    <td class="label-col">{{ tx(row.label) }}</td>
                    <template v-for="col in displayColumns" :key="col.key+'avb'">
                      <!-- Budget -->
                      <td class="num c-info">{{ fmtCell(getVal(col.key, row.key)) }}</td>
                      <!-- Actual -->
                      <td class="num v-actual-ink">{{ fmtActual(col.key, row.key) }}</td>
                      <!-- Var% + note button -->
                      <td class="num">
                        <span class="var-cell">
                          <span class="var-pct" :class="varPctColor(col.key, row.key)">{{ fmtVariance(col.key, row.key) }}</span>
                          <button v-if="getActual(col.key, row.key) !== null" type="button" class="btn btn-line sm note-btn"
                            :class="{ 'is-set': hasNote(col.key, row.key) }"
                            :aria-label="hasNote(col.key, row.key) ? tx('Edit variance note') : tx('Add variance note')"
                            @click.stop="openNoteModal(col.key, row.key, row.label)">
                            {{ hasNote(col.key, row.key) ? '📝' : '✎' }}
                          </button>
                        </span>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

        <section v-show="activeStatement==='balance'" class="card">
          <div class="var-head">
            <div>
              <h3 class="mb0">{{ tx('Balance Sheet — Actual vs Budget') }}</h3>
              <p class="mute small mb0">{{ tx('End-of-month positions in {study_currency}', { study_currency: study.study_currency }) }}</p>
            </div>
          </div>
          <div class="tw nomax">
            <table class="var-table" :class="{ 'var-wide': granularity === 'Monthly' }">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Line Item') }}</th>
                  <template v-for="col in displayColumns" :key="col.key">
                    <th class="num c-info col-head">{{ tx(col.label) }}</th>
                    <th class="num v-actual-ink col-head">{{ tx('Actual') }}</th>
                    <th class="num c-warn col-var">{{ tx('Var%') }}</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in balanceSheetRows" :key="ri">
                  <tr v-if="row.spacer" class="var-spacer"><td :colspan="1+displayColumns.length*3"></td></tr>
                  <tr v-else-if="row.section" class="sub">
                    <td class="label-col sec-cell">{{ row.section }}</td>
                    <td :colspan="displayColumns.length*3"></td>
                  </tr>
                  <tr v-else :class="{ tot: row.isTotal }">
                    <td class="label-col">{{ tx(row.label) }}</td>
                    <template v-for="col in displayColumns" :key="col.key+'avb'">
                      <!-- Budget -->
                      <td class="num c-info">{{ fmtCell(getVal(col.key, row.key)) }}</td>
                      <!-- Actual -->
                      <td class="num v-actual-ink">{{ fmtActual(col.key, row.key) }}</td>
                      <!-- Var% + note button -->
                      <td class="num">
                        <span class="var-cell">
                          <span class="var-pct" :class="varPctColor(col.key, row.key)">{{ fmtVariance(col.key, row.key) }}</span>
                          <button v-if="getActual(col.key, row.key) !== null" type="button" class="btn btn-line sm note-btn"
                            :class="{ 'is-set': hasNote(col.key, row.key) }"
                            :aria-label="hasNote(col.key, row.key) ? tx('Edit variance note') : tx('Add variance note')"
                            @click.stop="openNoteModal(col.key, row.key, row.label)">
                            {{ hasNote(col.key, row.key) ? '📝' : '✎' }}
                          </button>
                        </span>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

        <section v-show="activeStatement==='cashflow'" class="card">
          <div class="var-head">
            <div>
              <h3 class="mb0">{{ tx('Cash Flow Statement — Actual vs Budget') }}</h3>
              <p class="mute small mb0">{{ tx('{granularity} view · {study_currency}', { granularity: granularity, study_currency: study.study_currency }) }}</p>
            </div>
            <div class="row gap2">
              <span class="badge">{{ tx('Budget') }}</span>
              <span class="badge v-actual">{{ tx('Actual') }}</span>
              <span class="badge b-amber">{{ tx('Var %') }}</span>
            </div>
          </div>
          <div class="tw nomax">
            <table class="var-table" :class="{ 'var-wide': granularity === 'Monthly' }">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Line Item') }}</th>
                  <template v-for="col in displayColumns" :key="col.key">
                    <th class="num c-info col-head">{{ tx(col.label) }}</th>
                    <th class="num v-actual-ink col-head">{{ tx('Actual') }}</th>
                    <th class="num c-warn col-var">{{ tx('Var%') }}</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in cashFlowRows" :key="ri">
                  <tr v-if="row.spacer" class="var-spacer"><td :colspan="1+displayColumns.length*3"></td></tr>
                  <tr v-else-if="row.section" class="sub">
                    <td class="label-col sec-cell">{{ row.section }}</td>
                    <td :colspan="displayColumns.length*3"></td>
                  </tr>
                  <tr v-else :class="{ tot: row.isTotal }">
                    <td class="label-col">{{ tx(row.label) }}</td>
                    <template v-for="col in displayColumns" :key="col.key+'cf'">
                      <!-- Budget -->
                      <td class="num c-info">{{ fmtCell(getVal(col.key, row.key)) }}</td>
                      <!-- Actual -->
                      <td class="num v-actual-ink">{{ fmtActual(col.key, row.key) }}</td>
                      <!-- Var% + note button -->
                      <td class="num">
                        <span class="var-cell">
                          <span class="var-pct" :class="varPctColor(col.key, row.key)">{{ fmtVariance(col.key, row.key) }}</span>
                          <button v-if="getActual(col.key, row.key) !== null" type="button" class="btn btn-line sm note-btn"
                            :class="{ 'is-set': hasNote(col.key, row.key) }"
                            :aria-label="hasNote(col.key, row.key) ? tx('Edit variance note') : tx('Add variance note')"
                            @click.stop="openNoteModal(col.key, row.key, row.label)">
                            {{ hasNote(col.key, row.key) ? '📝' : '✎' }}
                          </button>
                        </span>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

    </div>

    <!-- ══ VARIANCE NOTE DIALOG ══ -->
    <ZvModal :open="noteModalOpen" :title="tx('Variance Note')" :subtitle="`${company.name} · ${formatMonth(noteModal.month)}`" dismiss="none" @close="noteModalOpen = false">
      <p class="mb2"><strong>{{ noteModal.lineLabel }}</strong></p>
      <p class="row gap2 mb3">
        <span class="badge">{{ tx('Budget: {fmtNum}', { fmtNum: fmtNum(noteModal.budget) }) }}</span>
        <span class="badge v-actual">{{ tx('Actual: {fmtNum}', { fmtNum: fmtNum(noteModal.actual) }) }}</span>
        <span class="badge" :class="noteModal.variance >= 0 ? 'b-green' : 'b-red'">
          {{ tx('Var: {v}{fmtNum}', { v: noteModal.variance >= 0 ? '+' : '', fmtNum: fmtNum(noteModal.variance) }) }}
        </span>
      </p>

      <label class="fld mb3">
        <span class="fld-label">{{ tx('💬 Variance Comment') }}</span>
        <textarea v-model="noteForm.variance_comment" rows="3" :placeholder="tx('Explain the reason for this variance...')" class="pin"></textarea>
      </label>
      <label class="fld mb3">
        <span class="fld-label">{{ tx('⚡ Action To Be Taken') }}</span>
        <textarea v-model="noteForm.action_to_take" rows="3" :placeholder="tx('Describe the corrective action or next step...')" class="pin"></textarea>
      </label>
      <div class="fld">
        <span class="fld-label">{{ tx('Priority') }}</span>
        <div class="seg" role="group" :aria-label="tx('Priority')">
          <button v-for="p in [{ k: 'low', label: 'Low' }, { k: 'medium', label: 'Medium' }, { k: 'high', label: 'High' }]" :key="p.k"
            type="button" class="btn sm" :class="{ 'btn-line': noteForm.priority !== p.k }" :aria-pressed="noteForm.priority === p.k"
            @click="noteForm.priority = p.k">{{ tx(p.label) }}</button>
        </div>
      </div>
      <p v-if="noteSaved" class="small c-pos mt3 mb0">{{ tx('✓ Note saved') }}</p>

      <template #footer>
        <button type="button" class="btn btn-line" @click="noteModalOpen = false">{{ tx('Cancel') }}</button>
        <button type="button" class="btn" :disabled="savingNote" @click="saveVarianceNote">{{ savingNote ? tx('Saving…') : tx('Save Note') }}</button>
      </template>
    </ZvModal>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvModal from '@/Components/Zavero/ZvModal.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:           { type: Object, required: true },
  study:             { type: Object, required: true },
  revenueStreams:    { type: Array,  default: () => [] },
  sectionStatuses:   { type: Object, default: () => ({}) },
  studyMonths:       { type: Array,  default: () => [] },
  monthly:           { type: Object, default: () => ({}) },
  actuals:           { type: Object, default: () => ({}) },
  varianceNotes:     { type: Object, default: () => ({}) },
  expenseLines:      { type: Array,  default: () => [] },
  manpowerDeptLines: { type: Array,  default: () => [] },
})

// ── State ───────────────────────────────────────────────────────────────────
const granularity     = ref('Monthly')
const activeStatement = ref('income')

const localActuals = ref(JSON.parse(JSON.stringify(props.actuals ?? {})))
const localNotes   = ref(JSON.parse(JSON.stringify(props.varianceNotes ?? {})))

const noteModalOpen = ref(false)
const noteModal     = ref({ month: '', lineKey: '', lineLabel: '', budget: 0, actual: 0, variance: 0 })
const noteForm      = ref({ variance_comment: '', action_to_take: '', priority: 'medium' })
const savingNote    = ref(false)
const noteSaved     = ref(false)

const statementTabs = [
  { key: 'income',   label: tx('📊 Income Statement') },
  { key: 'balance',  label: tx('🏦 Balance Sheet') },
  { key: 'cashflow', label: tx('💸 Cash Flow') },
]

// ── Display columns ─────────────────────────────────────────────────────────
const displayColumns = computed(() => {
  if (granularity.value === 'Monthly') {
    return props.studyMonths.map(ym => ({ key: ym, label: formatMonth(ym) }))
  }
  const years = {}
  for (const ym of props.studyMonths) {
    const year = ym.substring(0, 4)
    years[year] = ym
  }
  return Object.entries(years).map(([year, lastYm]) => ({
    key: 'year_' + year, label: tx('FY {year}', { year: year }), year, lastYm,
  }))
})

// ── Value lookups ────────────────────────────────────────────────────────────
function getVal(colKey, rowKey) {
  if (!rowKey) return 0
  if (colKey.startsWith('year_')) {
    const year = colKey.substring(5)
    if (rowKey.startsWith('bs_')) {
      const lastYm = props.studyMonths.filter(ym => ym.startsWith(year)).at(-1)
      return lastYm ? (props.monthly[lastYm]?.[rowKey] ?? 0) : 0
    }
    let sum = 0
    for (const ym of props.studyMonths) {
      if (ym.startsWith(year)) sum += (props.monthly[ym]?.[rowKey] ?? 0)
    }
    return sum
  }
  return props.monthly[colKey]?.[rowKey] ?? 0
}

function getActual(colKey, rowKey) {
  if (!rowKey) return null
  if (colKey.startsWith('year_')) {
    const year = colKey.substring(5)
    // Balance sheet rows are stocks: the yearly actual is the year-END figure (same as the budget),
    // never the months added together.
    if (rowKey.startsWith('bs_')) {
      const lastYm = props.studyMonths.filter(ym => ym.startsWith(year)).at(-1)
      const last   = lastYm ? localActuals.value[lastYm]?.[rowKey]?.value : undefined
      return last !== undefined ? last : null
    }
    let sum = 0; let hasAny = false
    for (const ym of props.studyMonths) {
      if (ym.startsWith(year)) {
        const v = localActuals.value[ym]?.[rowKey]?.value
        if (v !== undefined) { sum += v; hasAny = true }
      }
    }
    return hasAny ? sum : null
  }
  const v = localActuals.value[colKey]?.[rowKey]?.value
  return v !== undefined ? v : null
}

function variancePct(colKey, rowKey) {
  const budget = getVal(colKey, rowKey)
  const actual = getActual(colKey, rowKey)
  if (actual === null || budget === 0) return null
  return ((actual - budget) / Math.abs(budget)) * 100
}

function fmtActual(colKey, rowKey) {
  const v = getActual(colKey, rowKey)
  return v === null ? '—' : fmtCell(v)
}

function fmtVariance(colKey, rowKey) {
  const pct = variancePct(colKey, rowKey)
  if (pct === null) return '—'
  return (pct >= 0 ? '+' : '') + pct.toFixed(1) + '%'
}

function varPctColor(colKey, rowKey) {
  const pct = variancePct(colKey, rowKey)
  // a tone class of this page (see the style): no variance muted, at or above budget green, below red
  if (pct === null) return 'c-dim'
  return pct >= 0 ? 'c-pos' : 'c-neg'
}

// ── Formatting ───────────────────────────────────────────────────────────────
function fmtNum(v) {
  if (v === null || v === undefined) return '0'
  return Math.round(v).toLocaleString('en-US')
}

function fmtCell(v) {
  if (v === null || v === undefined) return '—'
  const n = Math.round(v)
  if (n === 0) return '—'
  return n.toLocaleString('en-US')
}

function formatMonth(ym) {
  if (!ym) return ''
  const [y, m] = ym.split('-')
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return (months[parseInt(m)-1] ?? m) + ' ' + y
}

// ── Note helpers ─────────────────────────────────────────────────────────────
function hasNote(colKey, rowKey) {
  return !!(localNotes.value[colKey]?.[rowKey])
}

function openNoteModal(colKey, rowKey, rowLabel) {
  const budget   = getVal(colKey, rowKey)
  const actual   = getActual(colKey, rowKey) ?? 0
  const existing = localNotes.value[colKey]?.[rowKey]
  noteModal.value = { month: colKey, lineKey: rowKey, lineLabel: rowLabel, budget, actual, variance: actual - budget }
  noteForm.value  = {
    variance_comment: existing?.variance_comment ?? '',
    action_to_take:   existing?.action_to_take   ?? '',
    priority:         existing?.priority          ?? 'medium',
  }
  noteSaved.value     = false
  noteModalOpen.value = true
}


async function saveVarianceNote() {
  savingNote.value = true
  noteSaved.value  = false
  const payload = {
    month:            noteModal.value.month,
    line_key:         noteModal.value.lineKey,
    variance_comment: noteForm.value.variance_comment,
    action_to_take:   noteForm.value.action_to_take,
    priority:         noteForm.value.priority,
  }
  // Optimistic local update
  if (!localNotes.value[payload.month]) localNotes.value[payload.month] = {}
  localNotes.value[payload.month][payload.line_key] = {
    variance_comment: payload.variance_comment,
    action_to_take:   payload.action_to_take,
    priority:         payload.priority,
  }
  try {
    await window.axios.post(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/results/variance-notes`,
      payload
    )
    noteSaved.value = true
  } finally {
    savingNote.value = false
  }
}

// ── Stream / helper constants ─────────────────────────────────────────────────
const STREAM_LABELS = {
  leasing: 'Leasing', ijara_mortgage: tx('Ijara Mortgage'),
  direct_factoring: tx('Direct Factoring'), reverse_factoring: tx('Reverse Factoring'),
  portfolio_mortgage: tx('Portfolio Mortgage'), micro_finance: 'Microfinance',
  consumer_finance: tx('Consumer Finance'), sukuk: 'Sukuk',
}
const BS_STREAM_LABELS = { ...STREAM_LABELS }

const activeStreams = computed(() => (props.revenueStreams ?? []).filter(s => s !== 'securitization'))

function ccKey(cc) {
  return (cc ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
}

// ── Income Statement rows ─────────────────────────────────────────────────────
const incomeStatementRows = computed(() => {
  const streams   = activeStreams.value
  const hasSec    = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams = streams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  const rows = []

  rows.push({ section: tx('Revenue') })
  // Interest income group header + per-stream
  rows.push({ label: tx('Interest / Discount Income'), key: 'accrued_revenue', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_accrued_revenue` })
  rows.push({ spacer: true })
  rows.push({ label: tx('OB Portfolio Interest Income'),         key: 'ob_portfolio_interest_income' })
  rows.push({ label: tx('OB Corridor Change Gain / (Loss)'),     key: 'ob_corridor_change_gain_loss' })

  // Admin fee group header + per-stream
  rows.push({ label: tx('Administration Fee Income'), key: 'admin_fee_income', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_admin_fee_income` })
  rows.push({ spacer: true })

  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: tx('Microfinance Setup Fees'), key: 'micro_finance_setup_fee_income' })
  }
  rows.push({ label: tx('Collection Revenue'),           key: 'collection_revenue' })
  if (hasSec) {
    rows.push({ label: tx('Securitization Gain / (Loss)'), key: 'securitization_profit_loss' })
  }
  rows.push({ label: tx('Total Revenue'), key: 'total_revenue', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Cost of Service') })
  rows.push({ label: tx('Bank MTL Funding Cost'), key: 'bank_funding_cost', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_bank_funding_cost` })
  rows.push({ spacer: true })
  rows.push({ label: tx('OB Portfolio Loan Interest'), key: 'ob_portfolio_loan_interest' })

  // as the results page (round 3): the total whenever a stream draws on the ODA, a line for direct factoring and
  // microfinance only (consumer finance and sukuk draw on the study's ODA, whose interest is the total)
  if (odaStreams.length > 0) {
    rows.push({ label: tx('ODA Funding Cost'), key: 'oda_funding_cost', isTotal: true })
    for (const sk of odaStreams.filter(s => ['direct_factoring','micro_finance'].includes(s))) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_oda_funding_cost` })
    rows.push({ spacer: true })
  }

  if (hasSec) {
    rows.push({ label: tx('Securitization Expense'),    key: 'securitization_expense' })
    rows.push({ label: tx('MTL Early Settlement Exp.'), key: 'settlement_expense' })
  }
  if (streams.includes('sukuk')) {
    rows.push({ label: tx('Sukuk Custody Fee'), key: 'sukuk_custody_fee' })   // round 3, as the results page
  }

  // Cost-of-service manpower dept lines
  const cosMpLines = (props.manpowerDeptLines ?? []).filter(l => ccKey(l.cost_center) === 'cost_of_service')
  for (const ml of cosMpLines) {
    rows.push({ label: '  Salaries — ' + ml.dept_name, key: ml.key })
  }
  // the expenses of a cost-of-service category (phase 8)
  for (const el of (props.expenseLines ?? []).filter(l => l.cost_center === 'cost_of_service')) {
    rows.push({ label: '  ' + el.label, key: el.key })
  }

  rows.push({ label: tx('Gross Profit'), key: 'gross_profit', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Operating Expenses') })
  const opexMpLines = (props.manpowerDeptLines ?? []).filter(l => ccKey(l.cost_center) !== 'cost_of_service')
  for (const ml of opexMpLines) {
    rows.push({ label: '  Salaries — ' + ml.dept_name, key: ml.key })
  }
  for (const el of (props.expenseLines ?? []).filter(l => l.cost_center !== 'cost_of_service')) {
    rows.push({ label: '  ' + el.label, key: el.key })
  }
  rows.push({ label: tx('EBITDA'), key: 'ebitda', isTotal: true })
  rows.push({ spacer: true })

  // the ECL after EBITDA, with the depreciation and amortisation (phase 8, as Vero)
  rows.push({ section: tx('ECL, Depreciation & Amortisation') })
  rows.push({ label: tx('ECL Provision'), key: 'ecl_provision', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_ecl_provision` })
  rows.push({ label: tx('Opening Balance FA Dep.'), key: 'dep_existing_fa' })
  rows.push({ label: tx('New Assets Dep.'),          key: 'dep_new_fa' })
  rows.push({ label: tx('Total Depreciation'),       key: 'total_depreciation' })
  rows.push({ label: tx('Opening Balance — ROU Amortisation'), key: 'ob_rou_amortisation' })
  rows.push({ label: tx('EBIT'), key: 'ebit', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Other Items') })
  rows.push({ label: tx('Surplus Cash Interest Income'),           key: 'surplus_cash_interest_income' })
  rows.push({ label: tx('OB Dividend from Investment'),            key: 'ob_lt_invest_dividends' })
  rows.push({ label: tx('FA Bank Loan Interest'),                  key: 'fa_loan_interest_expense' })
  rows.push({ label: tx('OB Lease / ROU Interest'),               key: 'ob_lease_rent_interest' })
  rows.push({ label: tx('Sukuk Issuance Financing Cost'),          key: 'sukuk_issuance_net_financing_cost' })
  rows.push({ label: tx('EBT (Pre-Tax Profit)'), key: 'ebt', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: tx('Income Tax'), key: 'income_tax' })
  rows.push({ label: tx('NET PROFIT'),   key: 'net_profit', isTotal: true })

  return rows
})

// ── Balance Sheet rows ────────────────────────────────────────────────────────
const balanceSheetRows = computed(() => {
  const streams = activeStreams.value
  const rows = []

  rows.push({ section: tx('Non-Current Assets') })
  rows.push({ label: tx('Gross Fixed Assets'),        key: 'bs_gross_fa' })
  rows.push({ label: tx('Accumulated Depreciation'),  key: 'bs_accum_dep' })
  rows.push({ label: tx('Net Fixed Assets'),          key: 'bs_net_fa',          isTotal: true })
  rows.push({ label: tx('Long-Term Investments'),     key: 'bs_lt_investments' })
  rows.push({ label: tx('Other Long-Term Assets'),    key: 'bs_other_lt_assets' })
  rows.push({ label: tx('Right-of-Use Assets'),       key: 'bs_rou_assets' })
  rows.push({ spacer: true })

  rows.push({ section: tx('Loan Portfolio') })
  rows.push({ label: tx('Outstanding Portfolio'),     key: 'bs_portfolio' })
  rows.push({ label: tx('↳ OB Portfolio'),          key: 'bs_ob_portfolio' })
  for (const sk of streams) {
    if (BS_STREAM_LABELS[sk]) rows.push({ label: `    ↳ ${BS_STREAM_LABELS[sk]}`, key: `bs_portfolio_${sk}` })
  }
  rows.push({ label: tx('(ECL Reserve)'),             key: 'bs_ecl_reserve' })
  rows.push({ label: tx('Accrued Revenue'),           key: 'bs_accrued_revenue' })
  rows.push({ spacer: true })

  rows.push({ section: tx('Current Assets') })
  rows.push({ label: tx('Cash & Banks'),              key: 'bs_cash' })
  rows.push({ label: tx('Other Debtors'),             key: 'bs_other_debtors' })
  rows.push({ spacer: true })
  rows.push({ label: tx('TOTAL ASSETS'),               key: 'bs_total_assets',      isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Liabilities') })
  rows.push({ label: tx('Portfolio Funding Loans'),   key: 'bs_portfolio_loans' })
  rows.push({ label: tx('ODA Facilities'),            key: 'bs_oda' })
  rows.push({ label: tx('Deferred Revenue (DF+PM)'),  key: 'bs_deferred_revenue' })
  rows.push({ label: tx('Sukuk Issuance Liability'),  key: 'bs_sukuk_liability' })
  rows.push({ label: tx('Accrued Sukuk Distribution'),key: 'bs_accrued_sukuk_dist' })
  rows.push({ label: tx('FA Bank Loan'),              key: 'bs_fa_bank_loan' })
  rows.push({ label: tx('FA Supplier Payable'),       key: 'bs_fa_supplier_payable' })
  rows.push({ label: tx('LT Bank Loans (Opening)'),   key: 'bs_lt_bank_loans' })
  rows.push({ label: tx('Lease Rent Liabilities'),    key: 'bs_lease_rent_liabilities' })
  rows.push({ label: tx('Other LT Liabilities'),     key: 'bs_other_lt_liabilities' })
  rows.push({ label: tx('Corporate Tax Payable'),     key: 'bs_tax_payable' })
  rows.push({ label: tx('Salary Tax Payable'),        key: 'bs_salary_tax_payable' })
  rows.push({ label: tx('Social Ins. Payable'),       key: 'bs_social_ins_payable' })
  rows.push({ label: tx('Employee Profit Share Payable'),           key: 'bs_employee_profit_share_payable' })
  rows.push({ label: tx('Shareholders First Dividend Payable'),     key: 'bs_shareholders_first_div_payable' })
  rows.push({ label: tx('Board of Directors Profit Share Payable'), key: 'bs_board_profit_share_payable' })
  rows.push({ label: tx('Shareholders Dividend Payable'),           key: 'bs_shareholders_div_payable' })
  rows.push({ label: tx('Accrued Bank Interest'),     key: 'bs_accrued_expense' })
  rows.push({ label: tx('Other Creditors'),           key: 'bs_other_creditors' })
  rows.push({ label: tx('Total Liabilities'),           key: 'bs_total_liabilities', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Shareholders\' Equity') })
  rows.push({ label: tx('Paid-up Capital'),           key: 'bs_paid_up_capital' })
  rows.push({ label: tx('Extra Equity Injections'),   key: 'bs_extra_equity_injections' })
  rows.push({ label: tx('Legal Reserve'),             key: 'bs_legal_reserve' })
  rows.push({ label: tx('FRA Reserve'),               key: 'bs_fra_reserve' })
  rows.push({ label: tx('General Reserve'),           key: 'bs_general_reserve' })
  rows.push({ label: tx('Retained Earnings (B/F)'),   key: 'bs_retained_earnings' })
  rows.push({ label: tx('Net Profit (Period)'),        key: 'bs_net_profit_period' })
  rows.push({ label: tx('Total Equity'),                key: 'bs_total_equity',      isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: tx('TOTAL LIABILITIES & EQUITY'),  key: 'bs_total_liab_equity', isTotal: true })

  return rows
})

// ── Cash Flow rows ────────────────────────────────────────────────────────────
const cashFlowRows = computed(() => {
  const loanStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const hasSec     = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams  = loanStreams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  const rows = []

  rows.push({ section: tx('Operating Activities') })
  rows.push({ label: tx('Surplus Cash Interest Income'), key: 'cf_surplus_cash_interest' })

  for (const sk of loanStreams) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Collection (Face Value)'
      : sk === 'sukuk'
        ? '  Sukuk Distributions Received'   // round 3: the face value repaid is an investing cash flow
        : `  ${STREAM_LABELS[sk]??sk} Collection (Principal + Interest)`
    rows.push({ label, key: `cf_collection_${sk}` })
  }
  if (hasSec) {
    rows.push({ label: tx('Securitization Collections'), key: 'collection_revenue' })
  }
  rows.push({ label: tx('↳ Admin Fee Collections'), key: 'cf_admin_fee_collection' })

  for (const sk of loanStreams.filter(s => s !== 'sukuk')) {   // the sukuk bought is investing (round 3)
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Disbursement (Net)'
      : `  ${STREAM_LABELS[sk]??sk} Disbursements`
    rows.push({ label, key: `cf_disbursement_${sk}` })
  }
  for (const sk of loanStreams) {
    rows.push({ label: tx('{v} Bank Loan Received', { v: STREAM_LABELS[sk]??sk }), key: `cf_bank_received_${sk}` })
  }
  for (const sk of odaStreams) {
    rows.push({ label: tx('{v} ODA Received', { v: STREAM_LABELS[sk]??sk }), key: `cf_oda_received_${sk}` })
  }

  if (hasSec) {
    rows.push({ label: tx('Securitization NPV Proceeds'),          key: 'cf_securitization_npv' })
    rows.push({ label: tx('MTL Early Settlement Payment'),         key: 'cf_securitization_mtl_principal' })
    rows.push({ label: tx('MTL Early Settlement Expense Payment'), key: 'cf_securitization_settlement' })
    rows.push({ label: tx('Securitization Expense Paid'),          key: 'cf_securitization_expense' })
  }
  if (loanStreams.includes('sukuk')) {
    rows.push({ label: tx('Sukuk Custody Fee Paid'), key: 'cf_sukuk_custody_fee_paid' })
  }

  rows.push({ label: tx('Bank Funding Payment (Principal + Interest)'), key: 'cf_bank_funding_payment' })
  rows.push({ label: tx('ODA Withdrawal'),  key: 'cf_extra_oda_withdrawal' })
  rows.push({ label: tx('ODA Settlements'), key: 'cf_oda_settlements' })
  rows.push({ label: tx('Manpower — Net Salary Paid'),        key: 'cf_manpower_paid' })
  rows.push({ label: tx('Salary Tax Paid (Prior Month)'),     key: 'cf_salary_tax_paid' })
  rows.push({ label: tx('Social Insurance Paid (Prior Month)'), key: 'cf_social_ins_paid' })

  for (const el of (props.expenseLines ?? [])) {
    rows.push({ label: '  ' + el.label + ' (paid)', key: el.cf_key })
  }

  rows.push({ label: tx('Tax Paid'),                               key: 'cf_tax_paid' })
  rows.push({ label: tx('OB Other Debtors Collected'),             key: 'cf_ob_other_deb_settled' })
  rows.push({ label: tx('OB Other Creditors Paid'),                key: 'cf_ob_other_cred_paid' })
  rows.push({ label: tx('OB Portfolio Principal Collected'),       key: 'cf_ob_portfolio_principal_collected' })
  rows.push({ label: tx('OB Portfolio Interest Collected'),        key: 'cf_ob_portfolio_interest_collected' })
  rows.push({ label: tx('OB Corridor Change Gain / (Loss)'),       key: 'cf_ob_corridor_change' })
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: tx('Microfinance Setup Fees Collected'), key: 'cf_micro_finance_setup_fee' })
  }
  rows.push({ label: tx('Net Operating Cash Flow'), key: 'cf_net_operating', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Investing Activities') })
  rows.push({ label: tx('CAPEX — FA Supplier Pmts'),           key: 'cf_capex' })
  if (loanStreams.includes('sukuk')) {
    // round 3 (the user's decision): the sukuk bought and repaid are investing cash flows
    rows.push({ label: tx('Sukuk Purchased'),            key: 'cf_sukuk_purchase' })
    rows.push({ label: tx('Sukuk Matured (Face Value)'), key: 'cf_sukuk_matured' })
  }
  rows.push({ label: tx('OB LT Investments Settled'),          key: 'cf_ob_lt_invest_settled' })
  rows.push({ label: tx('OB LT Investment Dividends'),         key: 'cf_ob_lt_invest_dividends' })
  rows.push({ label: tx('OB Other LT Assets Settled'),         key: 'cf_ob_other_lt_settled' })
  rows.push({ label: tx('OB ROU Assets Settled'),              key: 'cf_ob_rou_settled' })
  rows.push({ label: tx('Net Investing Cash Flow'), key: 'cf_net_investing', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Financing Activities') })
  rows.push({ label: tx('FA Bank Loan Drawdown'),      key: 'cf_fa_loan_drawdown' })
  rows.push({ label: tx('FA Bank Loan Repayment'),     key: 'cf_fa_loan_repayment' })
  rows.push({ label: tx('FA Bank Loan Interest Paid'), key: 'cf_fa_loan_interest' })
  rows.push({ label: tx('Equity Injection (FA)'),       key: 'cf_fa_equity_injection' })
  for (const sk of loanStreams) {
    rows.push({ label: tx('{v} Equity Injection', { v: STREAM_LABELS[sk]??sk }), key: `cf_equity_injection_${sk}` })
  }
  rows.push({ label: tx('Total Portfolio Equity Injection'),  key: 'cf_total_portfolio_equity_injection' })
  rows.push({ label: tx('OB LT Bank Loan Principal Repaid'),  key: 'cf_ob_lt_bank_loan_paid' })
  rows.push({ label: tx('OB LT Bank Loan Interest Paid'),     key: 'cf_ob_lt_bank_interest_paid' })
  rows.push({ label: tx('OB Lease Rent Principal Paid'),      key: 'cf_ob_lease_rent_paid' })
  rows.push({ label: tx('OB Lease Rent Interest Paid'),       key: 'cf_ob_lease_interest_paid' })
  rows.push({ label: tx('OB Other LT Liabilities Paid'),      key: 'cf_ob_other_lt_liab_paid' })
  rows.push({ label: tx('OB Dividends Paid'),                 key: 'cf_ob_dividends_paid' })
  rows.push({ label: tx('Employee Profit Share Paid'),            key: 'cf_employee_profit_share_paid' })
  rows.push({ label: tx('Shareholders First Dividend Paid'),      key: 'cf_shareholders_first_div_paid' })
  rows.push({ label: tx('Board of Directors Profit Share Paid'),  key: 'cf_board_profit_share_paid' })
  rows.push({ label: tx('Shareholders Dividend Paid'),            key: 'cf_shareholders_div_paid' })
  rows.push({ label: tx('Sukuk Issuance — Proceeds Received'),  key: 'cf_sukuk_proceeds_received' })
  rows.push({ label: tx('Sukuk Issuance — Distribution Paid'),  key: 'cf_sukuk_distribution_paid' })
  rows.push({ label: tx('Sukuk Issuance — Principal Repaid'),   key: 'cf_sukuk_principal_repaid' })
  rows.push({ label: tx('Sukuk Issuance — Issuance Cost (Cash)'),key: 'cf_sukuk_issuance_cost_cash' })
  rows.push({ label: tx('Net Financing Cash Flow'), key: 'cf_net_financing', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ label: tx('Net Change in Cash'),          key: 'cf_net_change' })
  rows.push({ label: tx('Cumulative Cash Balance'),      key: 'cf_cumulative_cash', isTotal: true })

  return rows
})
</script>

<style scoped>
.var-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.var-page > .card,
.var-page > .note,
.var-page > .subtabs {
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

.var-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.var-table {
  min-width: 100%;
}

/* the monthly view: three columns a month */
.var-table.var-wide {
  min-width: 2400px;
}

.var-table th.label-col,
.var-table td.label-col {
  min-width: 280px;
  max-width: 320px;
  white-space: normal;
}

/* a section title stays in view when the months scroll, and wraps instead of being cut */
.var-table td.sec-cell {
  white-space: normal;
}

.var-table td.wide-cell {
  max-width: none;
}

.col-head {
  min-width: 90px;
}

.col-var {
  min-width: 80px;
}

.var-spacer td {
  height: 6px;
  padding: 0;
}

.var-cell {
  display: inline-flex;
  align-items: center;
  justify-content: flex-end;
  gap: 4px;
}

.var-pct {
  font-weight: 600;
}

.btn.note-btn {
  height: 24px;
  padding: 0 7px;
  font-size: 12px;
}

/* a cell that already has a note */
.btn.note-btn.is-set {
  border-color: var(--sec);
  background: var(--sec-soft);
}

.badge.v-actual {
  background: color-mix(in srgb, var(--k4) 15%, var(--card));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

.v-actual-ink {
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

/* the priority toggle keeps its own width inside the field */
.fld > .seg {
  align-self: flex-start;
}

.fld-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--ink);
}

/* the tone classes varPctColor returns */
.c-pos { color: var(--green-ink); }
.c-neg { color: var(--red-ink); }
.c-dim { color: var(--mute); }
.c-info { color: var(--blue-ink); }
.c-warn { color: var(--amber-ink); }
</style>

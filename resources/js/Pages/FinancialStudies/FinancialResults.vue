<template>
  <Head :title="tx('Financial Results — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="results" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/opening-balance`" class="backlink">{{ tx('← Back to Opening Balance') }}</a>
        <h2 class="mt2">{{ tx('📊 Financial Results') }}</h2>
        <p class="lead mb0">
          {{ tx('{name} · {name2} · {duration_years}-Year Projection · {study_currency}', { name: company.name, name2: study.name, duration_years: study.duration_years, study_currency: study.study_currency }) }}
        </p>
        <div class="row gap2 mt3">
          <!-- Granularity toggle -->
          <div class="seg" role="group" :aria-label="tx('Columns')">
            <button v-for="g in ['Monthly','Annual']" :key="g" type="button" class="btn sm" :class="{ 'btn-line': granularity !== g }"
              :aria-pressed="granularity === g" @click="granularity = g">{{ g }}</button>
          </div>
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/actuals`" class="btn sm">{{ tx('✏️ Enter Actuals') }}</a>
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/variance`" class="btn btn-line sm">{{ tx('📊 Actual vs Budget') }}</a>
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/results/export`" class="btn btn-line sm">
            <ZvIcon name="download" :size="15" /> {{ tx('Export') }}
          </a>
          <!-- Valuation — only for 3+ year studies -->
          <a v-if="study.duration_years >= 3" :href="`/companies/${company.id}/financial-studies/${study.id}/valuation`" class="btn btn-line sm">{{ tx('💎 Valuation') }}</a>
        </div>
      </div>
    </div>

    <div class="fr-page">

        <!-- ── EXECUTIVE SUMMARY TABLE ── -->
        <section class="card">
          <div class="fr-head">
            <div>
              <h3 class="mb0">{{ tx('Executive Summary') }}</h3>
              <p class="mute small mb0">{{ tx('All figures in {study_currency} · {duration_years}-Year Projection', { study_currency: study.study_currency, duration_years: study.duration_years }) }}</p>
            </div>
            <span class="badge b-na">{{ studyYearColumns.length }} {{ studyYearColumns.length === 1 ? tx('year') : tx('years') }}</span>
          </div>
          <div class="tw nomax">
            <table class="fr-table fr-exec">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Metric') }}</th>
                  <th v-for="yc in studyYearColumns" :key="yc.key" class="num col-head">{{ tx(yc.label) }}</th>
                  <th class="num total-col">{{ studyYearColumns.length === 1 ? tx('Total') : tx('Total / Avg') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="row in execSummaryRows" :key="row.key ?? row.section ?? row.spacerKey">
                  <!-- Band header -->
                  <tr v-if="row.isBand" class="sub">
                    <td :colspan="2 + studyYearColumns.length" class="wide-cell">{{ tx(row.label) }}</td>
                  </tr>
                  <!-- Spacer -->
                  <tr v-else-if="row.isSpacer" class="fr-spacer"><td :colspan="2 + studyYearColumns.length"></td></tr>
                  <!-- Data row -->
                  <tr v-else :class="{ tot: row.isTotal }">
                    <td class="label-col" :class="{ mute: !row.isTotal }">{{ tx(row.label) }}</td>
                    <!-- Per-year cells -->
                    <td v-for="(yc, yi) in studyYearColumns" :key="yc.key" class="num">
                      <span :class="execCellColor(yc.key, row)">{{ fmtCell(getExecVal(yc.key, row)) }}</span>
                      <!-- YoY badge — only if multi-year and not first year and growth makes sense -->
                      <span v-if="yi > 0 && !row.noYoY && studyYearColumns.length > 1" class="yoy" :class="yoyColor(yc.key, studyYearColumns[yi-1].key, row)">
                        {{ yoyBadge(yc.key, studyYearColumns[yi-1].key, row) }}
                      </span>
                    </td>
                    <!-- Total / Avg cell -->
                    <td class="num total-col" :class="execTotalColor(row)">{{ fmtCell(getExecTotal(row)) }}</td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ── STATEMENT TABS ── -->
        <div class="subtabs" role="tablist" :aria-label="tx('Statements')">
          <button v-for="tab in statementTabs" :key="tab.key" type="button" role="tab"
            :class="{ on: activeStatement === tab.key }" :aria-selected="activeStatement === tab.key"
            @click="activeStatement = tab.key">{{ tx(tab.label) }}</button>
        </div>

        <!-- ══ INCOME STATEMENT ══ -->
        <section v-show="activeStatement==='income'" class="card">
          <div class="fr-head">
            <div>
              <h3 class="mb0">{{ tx('Income Statement (P&L)') }}</h3>
              <p class="mute small mb0">{{ tx('All figures in {study_currency} — {granularity} view', { study_currency: study.study_currency, granularity: granularity }) }}</p>
            </div>
            <button type="button" class="btn btn-line sm" @click="expandAllStreams = !expandAllStreams">
              {{ expandAllStreams ? tx('▲ Collapse All') : tx('▼ Expand All') }}
            </button>
          </div>
          <div class="tw nomax">
            <table class="fr-table" :class="{ 'fr-wide': granularity === 'Monthly' }">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Line Item') }}</th>
                  <th v-for="col in displayColumns" :key="col.key" class="num col-head">{{ tx(col.label) }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in incomeStatementRows" :key="ri">
                  <tr v-if="row.spacer" class="fr-spacer"><td :colspan="1+displayColumns.length"></td></tr>
                  <tr v-else-if="row.section" class="sub">
                    <td class="label-col sec-cell">{{ row.section }}</td>
                    <td :colspan="displayColumns.length"></td>
                  </tr>
                  <tr v-else-if="row.groupHeader" class="fr-group" @click="toggleGroup(row.groupKey)">
                    <td class="label-col">
                      <span class="fr-caret" aria-hidden="true">{{ expandedGroups[row.groupKey] ? '▼' : '▶' }}</span>
                      {{ tx(row.label) }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" class="num c-info">
                      {{ fmtCell(getVal(col.key, row.totalKey)) }}
                    </td>
                  </tr>
                  <tr v-else-if="row.streamDetail" v-show="expandedGroups[row.groupKey]" class="fr-detail">
                    <td class="label-col fr-indent c-info">· {{ tx(row.label) }}</td>
                    <td v-for="col in displayColumns" :key="col.key" class="num">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>
                  <tr v-else :class="{ tot: row.isTotal, 'fr-small': row.isSubTotal }">
                    <td class="label-col">{{ tx(row.label) }}</td>
                    <td v-for="col in displayColumns" :key="col.key" class="num" :class="cellColor(col.key, row.key, row.isTotal)">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══ BALANCE SHEET ══ -->
        <section v-show="activeStatement==='balance'" class="card">
          <div class="fr-head">
            <div>
              <h3 class="mb0">{{ tx('Balance Sheet') }}</h3>
              <p class="mute small mb0">{{ tx('End-of-month positions in {study_currency}', { study_currency: study.study_currency }) }}</p>
            </div>
          </div>
          <div class="tw nomax">
            <table class="fr-table" :class="{ 'fr-wide': granularity === 'Monthly' }">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Line Item') }}</th>
                  <th v-for="col in displayColumns" :key="col.key" class="num col-head">{{ tx(col.label) }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in balanceSheetRows" :key="ri">
                  <tr v-if="row.spacer" class="fr-spacer"><td :colspan="1+displayColumns.length"></td></tr>
                  <tr v-else-if="row.section" class="sub">
                    <td class="label-col sec-cell">{{ row.section }}</td>
                    <td :colspan="displayColumns.length"></td>
                  </tr>

                  <!-- Collapsible group header (Other Debtors / Other Creditors) -->
                  <tr v-else-if="row.isBsGroup" class="fr-group" @click="toggleGroup(row.groupKey)">
                    <td class="label-col">
                      <span class="fr-caret" aria-hidden="true">{{ expandedGroups[row.groupKey] ? '▼' : '▶' }}</span>
                      {{ tx(row.label) }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" class="num" :class="bsCellColor(col.key, row.key, false)">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>

                  <!-- Regular / sub-stream / total rows -->
                  <tr v-else-if="row.isTotal || row.isSubStream || row.key === 'bs_check' || !allZero(row.key)"
                    :class="{ tot: row.isTotal }">
                    <td class="label-col" :class="{ 'fr-indent c-info fr-small-label': row.isSubStream }">{{ tx(row.label) }}</td>
                    <td v-for="col in displayColumns" :key="col.key" class="num"
                      :class="row.isSubStream ? 'c-info' : bsCellColor(col.key, row.key, row.isTotal)">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══ CASH FLOW ══ -->
        <section v-show="activeStatement==='cashflow'" class="card">
          <div class="fr-head">
            <div>
              <h3 class="mb0">{{ tx('Cash Flow Statement') }}</h3>
              <p class="mute small mb0">{{ tx('Monthly cash movements in {study_currency}', { study_currency: study.study_currency }) }}</p>
            </div>
            <button type="button" class="btn btn-line sm"
              @click="Object.keys(cfSectionOpen).forEach(k => { cfSectionOpen[k] = !Object.values(cfSectionOpen).every(v => v) })">
              {{ Object.values(cfSectionOpen).every(v => v) ? tx('▲ Collapse All') : tx('▼ Expand All') }}
            </button>
          </div>
          <div class="tw nomax">
            <table class="fr-table" :class="{ 'fr-wide': granularity === 'Monthly' }">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Line Item') }}</th>
                  <th v-for="col in displayColumns" :key="col.key" class="num col-head">{{ tx(col.label) }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in cashFlowRows" :key="ri">
                  <!-- Spacer — hidden when its section is collapsed -->
                  <tr v-if="row.spacer && (!row.cfSection || cfSectionOpen[row.cfSection])" class="fr-spacer">
                    <td :colspan="1+displayColumns.length"></td>
                  </tr>

                  <!-- Collapsible Section Header -->
                  <tr v-else-if="row.cfSectionHeader" class="sub fr-group" @click="cfSectionOpen[row.cfSectionKey] = !cfSectionOpen[row.cfSectionKey]">
                    <td class="label-col sec-cell">
                      <span class="fr-caret" aria-hidden="true">{{ cfSectionOpen[row.cfSectionKey] ? '▼' : '▶' }}</span>
                      {{ tx(row.label) }}
                    </td>
                    <td :colspan="displayColumns.length"></td>
                  </tr>

                  <!-- Editable row: Extra Equity Injection — only shown when section open + Monthly view -->
                  <tr v-else-if="row.isEditable && granularity === 'Monthly' && cfSectionOpen[row.cfSection ?? 'policy']" class="fr-edit">
                    <td class="label-col c-info">
                      {{ tx(row.label) }}
                      <span class="small mute fr-edit-tag">{{ tx('✏️ editable') }}</span>
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" class="num">
                      <input
                        type="text"
                        inputmode="numeric"
                        v-model="equityRaw[col.key]"
                        @blur="onEquityBlur(col.key, $event)"
                        @focus="onEquityFocus(col.key, $event)"
                        class="inp fr-equity-in"
                        placeholder="0"
                      />
                    </td>
                  </tr>

                  <!-- Editable row in Annual view: show as read-only summed value -->
                  <tr v-else-if="row.isEditable && granularity === 'Annual' && cfSectionOpen[row.cfSection ?? 'policy']">
                    <td class="label-col c-info">{{ tx(row.label) }}</td>
                    <td v-for="col in displayColumns" :key="col.key" class="num c-info">
                      {{ fmtCell(getEquityAnnual(col)) }}
                    </td>
                  </tr>

                  <!-- Regular row — hidden when section is collapsed or all-zero -->
                  <tr v-else-if="!row.spacer && !row.cfSectionHeader && (!row.cfSection || cfSectionOpen[row.cfSection]) && (row.isTotal || row.isPolicyBlock || row.isLiveODA || row.isLiveNet || row.isLiveCum || row.isLiveBegin || !allZero(row.key))"
                    :class="{ tot: row.isTotal, 'fr-policy': row.isPolicyBlock }">
                    <td class="label-col" :class="{ 'c-warn': row.isTotal, mute: row.isPolicyBlock, 'fr-indent': row.isIndented }">
                      {{ tx(row.label) }}
                    </td>
                    <!-- Live Extra ODA Withdrawal: recalculates as user types equity injection -->
                    <template v-if="row.isLiveODA">
                      <td v-for="col in displayColumns" :key="col.key" class="num" :class="cfCellColor(getLiveExtraODA(col.key))">
                        {{ fmtCell(getLiveExtraODA(col.key)) }}
                      </td>
                    </template>
                    <!-- Live Net Cash After Policy: recalculates as user types equity injection -->
                    <template v-else-if="row.isLiveNet">
                      <td v-for="col in displayColumns" :key="col.key" class="num fr-bold" :class="cfCellColor(getLiveNetAfterPolicy(col.key))">
                        {{ fmtCell(getLiveNetAfterPolicy(col.key)) }}
                      </td>
                    </template>
                    <!-- Live Cumulative Cash (Ending): chained month-by-month -->
                    <template v-else-if="row.isLiveCum">
                      <td v-for="col in displayColumns" :key="col.key" class="num fr-bold" :class="cfCellColor(getLiveCumulative(col.key))">
                        {{ fmtCell(getLiveCumulative(col.key)) }}
                      </td>
                    </template>
                    <!-- Live Beginning Balance: previous month's live ending cash -->
                    <template v-else-if="row.isLiveBegin">
                      <td v-for="col in displayColumns" :key="col.key" class="num" :class="cfCellColor(getLiveBeginBalance(col.key))">
                        {{ fmtCell(getLiveBeginBalance(col.key)) }}
                      </td>
                    </template>
                    <!-- All other rows: read from backend monthly data -->
                    <template v-else>
                      <td v-for="col in displayColumns" :key="col.key" class="num" :class="cfCellColor(cfDisplayVal(col.key, row.key, row.isOutflow))">
                        {{ fmtCell(cfDisplayVal(col.key, row.key, row.isOutflow)) }}
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>

          <!-- Save Extra Equity button (only meaningful in Monthly view) -->
          <div v-if="granularity === 'Monthly'" class="row gap2 mt3">
            <button type="button" class="btn btn-line" :disabled="equitySaving" @click="saveEquityInjections">
              {{ equitySaving ? tx('Saving…') : tx('💾 Save Equity Injections') }}
            </button>
            <span v-if="equitySaveMsg" class="small" :class="equitySaveMsg.startsWith('✓') ? 'c-pos' : 'c-neg'" data-test="equity-msg">{{ equitySaveMsg }}</span>
          </div>
        </section>

        <!-- ══ ODA STATEMENT ══ -->
        <section v-show="activeStatement==='oda'" class="card">
          <div class="fr-head">
            <div>
              <h3 class="mb0">{{ tx('ODAs Statement') }}</h3>
              <p class="mute small mb0">{{ tx('ODA facility movements in {study_currency}', { study_currency: study.study_currency }) }}</p>
            </div>
          </div>
          <div class="tw nomax">
            <table class="fr-table" :class="{ 'fr-wide': granularity === 'Monthly' }">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Line Item') }}</th>
                  <th v-for="col in displayColumns" :key="col.key" class="num col-head">{{ tx(col.label) }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in odaStatementRows" :key="ri">
                  <tr v-if="row.spacer" class="fr-spacer"><td :colspan="1+displayColumns.length"></td></tr>
                  <tr v-else :class="{ tot: row.isTotal }">
                    <td class="label-col">{{ tx(row.label) }}</td>
                    <td v-for="col in displayColumns" :key="col.key" class="num" :class="cfCellColor(cfDisplayVal(col.key, row.key, row.isOutflow))">
                      {{ fmtCell(cfDisplayVal(col.key, row.key, row.isOutflow)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══ RATIO ANALYSIS ══ -->
        <div v-show="activeStatement==='ratios'" class="fr-ratios">

          <!-- Summary cards with sparklines -->
          <div class="fr-cards">
            <div v-for="rc in ratioCards" :key="rc.key" class="card fr-ratio-card">
              <div class="fr-head">
                <div>
                  <p class="eyebrow mb0">{{ rc.category }}</p>
                  <p class="small mb0">{{ tx(rc.label) }}</p>
                </div>
                <span class="badge" :class="rc.badgeTone">{{ tx(rc.badge) }}</span>
              </div>
              <p class="fr-ratio-val num" :class="rc.valueTone">{{ rc.displayVal }}</p>
              <!-- Sparkline — only for multi-year studies -->
              <div v-if="studyYearColumns.length > 1" class="fr-spark" aria-hidden="true">
                <div v-for="yc in studyYearColumns" :key="yc.key" class="fr-spark-bar" :class="rc.sparkTone"
                  :style="{ height: `${ratioSparkHeight(rc.key, yc.key)}%` }"></div>
              </div>
              <p v-if="rc.hint" class="small mute mt2 mb0">{{ tx(rc.hint) }}</p>
            </div>
          </div>

          <!-- Detail table -->
          <section class="card">
            <div class="fr-head">
              <div>
                <h3 class="mb0">{{ tx('Year-by-Year Ratio Detail') }}</h3>
                <p class="mute small mb0">{{ tx('All percentages are annualised · % figures shown to 1 decimal') }}</p>
              </div>
            </div>
            <div class="tw nomax">
              <table class="fr-table">
                <thead>
                  <tr>
                    <th class="label-col">{{ tx('Ratio') }}</th>
                    <th v-for="yc in studyYearColumns" :key="yc.key" class="num col-head">{{ tx(yc.label) }}</th>
                    <th class="num total-col">{{ tx('Benchmark') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="row in ratioTableRows" :key="row.key ?? row.band ?? row.spacerKey">
                    <tr v-if="row.isBand" class="sub">
                      <td :colspan="2 + studyYearColumns.length" class="wide-cell">{{ tx(row.label) }}</td>
                    </tr>
                    <tr v-else-if="row.isSpacer" class="fr-spacer">
                      <td :colspan="2 + studyYearColumns.length"></td>
                    </tr>
                    <tr v-else>
                      <td class="label-col">{{ tx(row.label) }}</td>
                      <td v-for="yc in studyYearColumns" :key="yc.key" class="num" :class="ratioDetailColor(row, yc.key)">
                        {{ fmtRatio(getRatioVal(row, yc.key), row.fmt) }}
                      </td>
                      <td class="num total-col small mute">{{ row.benchmark ?? '—' }}</td>
                    </tr>
                  </template>
                </tbody>
              </table>
            </div>
          </section>

        </div><!-- /ratios -->

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:                { type: Object, required: true },
  study:                  { type: Object, required: true },
  revenueStreams:         { type: Array,  default: () => [] },
  sectionStatuses:        { type: Object, default: () => ({}) },
  studyMonths:            { type: Array,  default: () => [] },
  monthly:                { type: Object, default: () => ({}) },
  kpis:                   { type: Object, default: () => ({}) },
  expenseLines:           { type: Array,  default: () => [] },
  manpowerDeptLines:      { type: Array,  default: () => [] },
  extraEquityInjections:  { type: Object, default: () => ({}) },  // { 'YYYY-MM': amount }
})

// ── State ─────────────────────────────────────────────────────────────────────
const granularity      = ref('Monthly')
const activeStatement  = ref('income')
const expandAllStreams  = ref(false)
const equitySaving     = ref(false)
const equitySaveMsg    = ref('')

// Local copy of equity injections so user can edit without re-fetching
const equityInjections = reactive({ ...props.extraEquityInjections })

// Per-group expanded state
const expandedGroups = reactive({})
function toggleGroup(key) { expandedGroups[key] = !expandedGroups[key] }

// Cash Flow section collapse state — all open by default
const cfSectionOpen = reactive({
  operating:  true,
  investing:  true,
  financing:  true,
  policy:     true,
})

watch(expandAllStreams, (val) => {
  for (const key of Object.keys(expandedGroups)) expandedGroups[key] = val
})

const statementTabs = [
  { key: 'income',   label: tx('📊 Income Statement') },
  { key: 'balance',  label: tx('🏦 Balance Sheet') },
  { key: 'cashflow', label: tx('💸 Cash Flow') },
  { key: 'oda',      label: tx('🏦 ODAs Statement') },
  { key: 'ratios',   label: tx('📐 Ratio Analysis') },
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

// ── Value lookup ────────────────────────────────────────────────────────────
function getVal(colKey, rowKey) {
  if (!rowKey) return 0
  if (colKey.startsWith('year_')) {
    const year = colKey.substring(5)
    if (rowKey.startsWith('bs_') || rowKey.startsWith('oda_')) {
      // B/S and ODA Statement rows: take last month of year (stock value)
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

// Annual sum of user-entered equity injections
function getEquityAnnual(col) {
  if (!col.year) return 0
  let sum = 0
  for (const ym of props.studyMonths) {
    if (ym.startsWith(col.year)) sum += (equityInjections[ym] ?? 0)
  }
  return sum
}

// ── Equity injection editing ─────────────────────────────────────────────────

// equityRaw:        what v-model binds to — the string the user sees while typing
//                   (can be "71640300" while typing, "71,640,300" after blur)
// equityInjections: parsed numeric values used for calculation + saving
const equityRaw = reactive({})

// Initialise from props
for (const ym of props.studyMonths) {
  const v = props.extraEquityInjections[ym] ?? 0
  equityInjections[ym] = v
  equityRaw[ym]        = v > 0 ? Math.round(v).toLocaleString('en-US') : ''
}

function onEquityFocus(ym, event) {
  // Strip commas so user can type a plain number
  const v = equityInjections[ym] || 0
  equityRaw[ym]      = v > 0 ? String(Math.round(v)) : ''
  event.target.value = equityRaw[ym]
  event.target.select()
}

function onEquityBlur(ym) {
  // Parse whatever the user typed, store numeric, reformat display
  const raw = String(equityRaw[ym] ?? '').replace(/,/g, '').replace(/[^0-9]/g, '')
  const v   = parseInt(raw, 10) || 0
  equityInjections[ym] = v
  equityRaw[ym]        = v > 0 ? Math.round(v).toLocaleString('en-US') : ''
}

// ── Single unified live cash chain ───────────────────────────────────────────
// ALL policy-related rows (beginning balance, extra ODA, net after policy,
// cumulative ending) derive from ONE computed that walks months in order.
// This guarantees that month N's beginning balance is always month N-1's
// correct ending balance — no stale backend values anywhere in the chain.
//
// Per month the logic is:
//   beginBal          = previous month's endingCash (or opening cash for month 1)
//   pureBase          = beginBal + cf_net_change - backendEquity - backendODA + settlement - interest
//                       cf_net_change already includes backendEquity (inside cf_net_financing),
//                       backendODA, the ODA settlement and the surplus interest (inside cf_net_operating).
//                       We strip them so the user's live equity input replaces them cleanly.
//   userEquity        = equityInjections[ym] (user-entered, reactive)
//   settlement        = min(max(0, pureBase + userEquity - minCash), ODA owed)
//   shortfall         = max(0, minCash - (pureBase + userEquity - settlement + interest))
//   liveODA           = shortfall  (ODA covers whatever equity didn't cover)
//   endingCash        = pureBase + userEquity - settlement + interest + liveODA

const liveChain = computed(() => {
  const cumulative   = {}   // ending cash per month
  const beginBalance = {}   // beginning cash per month
  const extraODA     = {}   // live extra ODA withdrawal per month

  let runningCash = null

  for (const ym of props.studyMonths) {
    const r = props.monthly[ym]
    if (!r) {
      cumulative[ym] = 0; beginBalance[ym] = 0; extraODA[ym] = 0
      runningCash = 0
      continue
    }

    // Beginning balance
    const beginBal = runningCash !== null
      ? runningCash
      : (r['cf_cash_beginning_balance'] ?? 0)
    beginBalance[ym] = beginBal

    // Strip backend injections → pure CF base (operating + investing + financing)
    const backendEquity = r['cf_extra_equity_injection'] ?? 0
    const backendODA    = r['cf_extra_oda_withdrawal']   ?? 0
    // Also strip backend ODA settlement outflow (it reduces netChange)
    const backendOdaSettlement = Math.abs(r['cf_oda_settlements'] ?? 0)  // stored negative
    // and the surplus cash interest: the server works it out after the settlement (phase 5)
    const backendInterest = r['cf_surplus_cash_interest'] ?? 0
    const netChange     = r['cf_net_change']             ?? 0
    const pureBase      = beginBal + netChange - backendEquity - backendODA + backendOdaSettlement - backendInterest

    // Policy — mirrors CashFlowBuilder logic exactly:
    //   1. Always add user equity
    //   2. Surplus above minCash → settles ODA (cash is clamped back to minCash)
    //   3. The month's surplus cash interest (the server's figure: the page does not work it out again)
    //   4. Shortfall below minCash → extra ODA withdrawal at the month end covers the gap
    const minCash       = r['cf_min_cash_balance'] ?? 0
    // What is owed on the ODA, as CashFlowBuilder settles it: the balance at the START of the month and this month's
    // drawdowns for the ODA-funded disbursements (phase 5, as Vero). Before, the drawdowns of the month were kept.
    const odaOwed = (r['oda_beginning_balance'] ?? 0)
      + (r['direct_factoring_oda_received'] ?? 0)
      + (r['consumer_finance_oda_received'] ?? 0)
      + (r['micro_finance_oda_received'] ?? 0)
    const userEquity    = equityInjections[ym] || 0
    const netWithEquity = pureBase + userEquity

    let liveODA      = 0
    let endingCash   = netWithEquity

    if (netWithEquity > minCash && odaOwed > 0) {
      // Surplus → settle ODA, cash drops back toward minCash
      const surplus      = netWithEquity - minCash
      const odaSettled   = Math.min(surplus, odaOwed)
      endingCash         = netWithEquity - odaSettled
    }
    endingCash += backendInterest
    if (endingCash < minCash) {
      // Shortfall → extra ODA covers the gap
      liveODA    = minCash - endingCash
      endingCash = minCash
    }

    extraODA[ym]   = liveODA
    cumulative[ym] = endingCash
    runningCash    = endingCash
  }

  return { cumulative, beginBalance, extraODA }
})

function getLiveExtraODA(ym)      { return liveChain.value.extraODA[ym]     ?? 0 }
function getLiveCumulative(ym)    { return liveChain.value.cumulative[ym]   ?? 0 }
function getLiveNetAfterPolicy(ym){ return liveChain.value.cumulative[ym]   ?? 0 }
function getLiveBeginBalance(ym)  { return liveChain.value.beginBalance[ym] ?? 0 }

function saveEquityInjections() {
  equitySaving.value  = true
  equitySaveMsg.value = ''

  router.post(
    route('company.financial-studies.results.extra-equity', {
      company: props.company.id,
      study:   props.study.id,
    }),
    { injections: { ...equityInjections } },
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => {
        equitySaveMsg.value = tx('✓ Saved')
        equitySaving.value  = false
      },
      onError: (errors) => {
        equitySaveMsg.value = tx('✗ Save failed — check console')
        console.error('saveEquityInjections errors:', errors)
        equitySaving.value  = false
      },
      onFinish: () => {
        equitySaving.value = false
      },
    }
  )
}

// ── Formatting ──────────────────────────────────────────────────────────────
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
  return (months[parseInt(m)-1] ?? m) + ' \'' + y.substring(2)
}

// ── Cell colors ─────────────────────────────────────────────────────────────
// The colour functions return a tone class of this page (see the style): c-pos green, c-neg red, c-plain the text
// colour, c-hi orange (total revenue), c-dim muted, c-info blue, c-warn amber.
function cellColor(colKey, rowKey, isTotal) {
  const v = getVal(colKey, rowKey)
  if (!isTotal) return v < 0 ? 'c-neg' : 'c-plain'
  if (['net_profit','gross_profit','ebitda','ebit','ebt'].includes(rowKey)) {
    return v >= 0 ? 'c-pos' : 'c-neg'
  }
  if (rowKey === 'total_revenue') return 'c-hi'
  return 'c-plain'
}
function bsCellColor(colKey, rowKey, isTotal) {
  const v = getVal(colKey, rowKey)
  if (rowKey === 'bs_check') return Math.abs(v) < 1 ? 'c-pos' : 'c-neg'
  if (isTotal) return 'c-plain'
  return 'c-plain'
}
function cfDisplayVal(colKey, rowKey, isOutflow) {
  const v = getVal(colKey, rowKey)
  return isOutflow ? -Math.abs(v) : v
}
function cfCellColor(displayVal) {
  if (!displayVal || displayVal === 0) return 'c-dim'
  return displayVal < 0 ? 'c-neg' : 'c-pos'
}

// Returns true if a data row has zero value across every display column.
// Used to hide clutter rows on CF and BS — spacers, headers, totals are never hidden.
function allZero(rowKey) {
  if (!rowKey) return false
  return displayColumns.value.every(col => {
    const v = getVal(col.key, rowKey)
    return !v || Math.round(v) === 0
  })
}

// ── Study year columns (used by exec summary + ratio tables) ─────────────────
const studyYearColumns = computed(() => {
  const years = {}
  for (const ym of props.studyMonths) {
    const year = ym.substring(0, 4)
    if (!years[year]) years[year] = []
    years[year].push(ym)
  }
  return Object.entries(years).map(([year, months]) => ({
    key:    'year_' + year,
    label:  tx('FY {year}', { year: year }),
    year,
    months,
    lastYm: months.at(-1),
  }))
})

// ── Helpers: sum a P&L key over a year's months ───────────────────────────────
function yearSum(yearKey, rowKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc) return 0
  return yc.months.reduce((s, ym) => s + (props.monthly[ym]?.[rowKey] ?? 0), 0)
}
// Last month of year value (for stock/B/S rows)
function yearLast(yearKey, rowKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc) return 0
  return props.monthly[yc.lastYm]?.[rowKey] ?? 0
}
// Average portfolio across a year's months
function yearAvgPortfolio(yearKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc || yc.months.length === 0) return 0
  const s = yc.months.reduce((acc, ym) => acc + (props.monthly[ym]?.['bs_portfolio'] ?? 0), 0)
  return s / yc.months.length
}
// Average equity across a year's months
function yearAvgEquity(yearKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc || yc.months.length === 0) return 0
  const s = yc.months.reduce((acc, ym) => {
    const ta = props.monthly[ym]?.['bs_total_assets']      ?? 0
    const tl = props.monthly[ym]?.['bs_total_liabilities'] ?? 0
    return acc + (ta - tl)
  }, 0)
  return s / yc.months.length
}
// Average total assets across a year's months
function yearAvgAssets(yearKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc || yc.months.length === 0) return 0
  const s = yc.months.reduce((acc, ym) => acc + (props.monthly[ym]?.['bs_total_assets'] ?? 0), 0)
  return s / yc.months.length
}

// ── Executive Summary Table ───────────────────────────────────────────────────
const execSummaryRows = [
  { isBand: true, label: tx('Profitability (EGP)') },
  { label: tx('Total Revenue'),    key: 'total_revenue',    sumKey: 'total_revenue',    isTotal: false },
  { label: tx('Gross Profit'),     key: 'gross_profit',     sumKey: 'gross_profit',     isTotal: false, signColor: true },
  { label: tx('EBITDA'),           key: 'ebitda',           sumKey: 'ebitda',           isTotal: false, signColor: true },
  { label: tx('Net Profit'),       key: 'net_profit',       sumKey: 'net_profit',       isTotal: true,  signColor: true },
  { isSpacer: true, spacerKey: 'sp1' },
  { isBand: true, label: tx('Portfolio & Risk (EGP)') },
  { label: tx('Peak Portfolio'),   key: 'peak_portfolio',   bsKey: 'bs_portfolio',      isStock: true,  noYoY: false },
  { label: tx('ECL Charge'),       key: 'ecl_provision',    sumKey: 'ecl_provision',    isNegative: true },
  { label: tx('Bank Funding Cost'),key: 'bank_funding_cost',sumKey: 'bank_funding_cost',isNegative: true },
  { label: tx('New Disbursements'),key: 'new_disb',         sumKey: 'new_disbursements' },
  { isSpacer: true, spacerKey: 'sp2' },
  { isBand: true, label: tx('Returns (%)') },
  { label: tx('Net Margin'),       key: 'net_margin_pct',   isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
  { label: tx('EBITDA Margin'),    key: 'ebitda_margin_pct',isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
  { label: tx('ROE'),              key: 'roe_pct',          isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
  { label: tx('ROA'),              key: 'roa_pct',          isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
]

function getExecVal(yearKey, row) {
  if (row.isRatio) return calcRatioPct(row.key, yearKey)
  if (row.isStock)  return yearLast(yearKey, row.bsKey ?? 'bs_portfolio')
  if (row.sumKey)   return yearSum(yearKey, row.sumKey)
  return 0
}
function calcRatioPct(key, yearKey) {
  const rev = yearSum(yearKey, 'total_revenue')
  const np  = yearSum(yearKey, 'net_profit')
  const eb  = yearSum(yearKey, 'ebitda')
  const avg = yearAvgAssets(yearKey)
  const eq  = yearAvgEquity(yearKey)
  if (key === 'net_margin_pct')   return rev  ? (np / rev  * 100) : 0
  if (key === 'ebitda_margin_pct')return rev  ? (eb / rev  * 100) : 0
  if (key === 'roe_pct')          return eq   ? (np / eq   * 100) : 0
  if (key === 'roa_pct')          return avg  ? (np / avg  * 100) : 0
  return 0
}
function getExecTotal(row) {
  if (row.isRatio) {
    // Average across all years for ratios
    const vals = studyYearColumns.value.map(yc => calcRatioPct(row.key, yc.key))
    return vals.reduce((s, v) => s + v, 0) / (vals.length || 1)
  }
  if (row.isStock) {
    return yearLast(studyYearColumns.value.at(-1)?.key, row.bsKey ?? 'bs_portfolio')
  }
  if (row.sumKey) {
    return props.studyMonths.reduce((s, ym) => s + (props.monthly[ym]?.[row.sumKey] ?? 0), 0)
  }
  return 0
}
function execCellColor(yearKey, row) {
  const v = getExecVal(yearKey, row)
  if (row.isNegative) return 'c-neg'
  if (row.signColor)  return v >= 0 ? 'c-pos' : 'c-neg'
  if (row.key === 'total_revenue' || row.key === 'new_disb') return 'c-info'
  if (row.key === 'peak_portfolio') return 'c-warn'
  return 'c-plain'
}
function execTotalColor(row) {
  const v = getExecTotal(row)
  if (row.isNegative) return 'c-neg'
  if (row.signColor)  return v >= 0 ? 'c-pos' : 'c-neg'
  if (row.key === 'total_revenue' || row.key === 'new_disb') return 'c-info'
  if (row.key === 'peak_portfolio') return 'c-warn'
  return 'c-dim'
}
function yoyBadge(thisKey, prevKey, row) {
  const curr = getExecVal(thisKey, row)
  const prev = getExecVal(prevKey, row)
  if (!prev || prev === 0) return ''
  const pct = Math.round((curr - prev) / Math.abs(prev) * 100)
  return (pct >= 0 ? '+' : '') + pct + '%'
}
function yoyColor(thisKey, prevKey, row) {
  const curr = getExecVal(thisKey, row)
  const prev = getExecVal(prevKey, row)
  if (!prev) return 'c-dim'
  const up = curr >= prev
  // For cost rows, going up is bad
  if (row.isNegative) return up ? 'c-neg' : 'c-pos'
  return up ? 'c-pos' : 'c-neg'
}

// ── Ratio Analysis ────────────────────────────────────────────────────────────
// Compute a ratio value for a given year column key
function getRatioVal(row, yearKey) {
  const rev   = yearSum(yearKey, 'total_revenue')
  const np    = yearSum(yearKey, 'net_profit')
  const gp    = yearSum(yearKey, 'gross_profit')
  const eb    = yearSum(yearKey, 'ebitda')
  const cos   = yearSum(yearKey, 'bank_funding_cost') + yearSum(yearKey, 'ecl_provision')
  const opex  = rev - gp  // gross_profit = rev - cos, so cos = rev - gp
  const ecl   = yearSum(yearKey, 'ecl_provision')
  const fund  = yearSum(yearKey, 'bank_funding_cost')
  const mp    = yearSum(yearKey, 'manpower_cost')
  const dep   = yearSum(yearKey, 'total_depreciation')
  const disb  = yearSum(yearKey, 'new_disbursements')
  const avgP  = yearAvgPortfolio(yearKey)
  const avgA  = yearAvgAssets(yearKey)
  const avgEq = yearAvgEquity(yearKey)
  const cash  = yearLast(yearKey, 'bs_cash')
  const oda   = yearLast(yearKey, 'bs_oda')
  const tl    = yearLast(yearKey, 'bs_total_liabilities')
  const eq    = yearLast(yearKey, 'bs_total_assets') - tl
  const eclRes= yearLast(yearKey, 'bs_ecl_reserve')
  const portf = yearLast(yearKey, 'bs_portfolio')
  const intInc= yearSum(yearKey, 'accrued_revenue')

  const safe = (n, d) => d && d !== 0 ? n / d : 0

  switch (row.key) {
    // Profitability
    case 'nim':           return safe(intInc, avgP) * 100
    case 'net_margin':    return safe(np,  rev)  * 100
    case 'ebitda_margin': return safe(eb,  rev)  * 100
    case 'gross_margin':  return safe(gp,  rev)  * 100
    case 'roe':           return safe(np,  avgEq) * 100
    case 'roa':           return safe(np,  avgA)  * 100
    // Portfolio quality
    case 'yield_portfolio': return safe(intInc, avgP) * 100
    case 'ecl_coverage':    return safe(eclRes, portf) * 100
    case 'ecl_to_revenue':  return safe(ecl, rev)  * 100
    case 'funding_spread':  return avgP ? (safe(intInc, avgP) - safe(fund, avgP)) * 100 : 0
    // Efficiency
    case 'cost_income':     return safe(opex, rev) * 100
    case 'mp_to_revenue':   return safe(mp,   rev) * 100
    case 'dep_to_revenue':  return safe(dep,  rev) * 100
    case 'cost_per_disb':   return disb ? ((mp + dep) / disb * 100) : 0  // bps
    // Liquidity
    case 'cash_ratio':      return safe(cash, oda > 0 ? oda : (tl || 1))
    case 'oda_utilisation': return safe(oda, avgP) * 100
    case 'cash_to_disb':    return disb ? (cash / (disb / 12)) : 0  // months of disbursements
    // Leverage
    case 'debt_equity':     return safe(tl,  eq > 0 ? eq : 1)
    case 'equity_mult':     return safe(avgA, avgEq > 0 ? avgEq : 1)
    case 'portf_equity':    return safe(portf, eq > 0 ? eq : 1)
    default: return 0
  }
}

// Format a ratio value
function fmtRatio(v, fmt) {
  if (v === null || v === undefined) return '—'
  const n = parseFloat(v)
  if (isNaN(n)) return '—'
  if (fmt === 'pct1')  return n.toFixed(1) + '%'
  if (fmt === 'x1')    return n.toFixed(1) + 'x'
  if (fmt === 'x2')    return n.toFixed(2) + 'x'
  if (fmt === 'mo')    return n.toFixed(1) + ' mo'
  if (fmt === 'bps')   return Math.round(n) + '%'
  return n.toFixed(1)
}

// Color logic for ratio detail cells
function ratioDetailColor(row, yearKey) {
  const v = getRatioVal(row, yearKey)
  if (!row.goodUp && !row.goodDown) return 'c-plain'
  if (row.goodUp)   return v >= 0 ? 'c-pos' : 'c-neg'
  if (row.goodDown) return v <= (row.goodThreshold ?? 50) ? 'c-pos' : 'c-warn'
  return 'c-plain'
}

// Sparkline height for ratio cards (% of max across years)
function ratioSparkHeight(ratioKey, yearKey) {
  const row = ratioTableRows.find(r => r.key === ratioKey)
  if (!row) return 20
  const vals = studyYearColumns.value.map(yc => Math.abs(getRatioVal(row, yc.key)))
  const mx = Math.max(...vals, 0.001)
  const v  = Math.abs(getRatioVal(row, yearKey))
  return Math.max(10, Math.round(v / mx * 100))
}

// Get value for the last year — shown as headline in the ratio card
function ratioCardVal(ratioKey) {
  const row = ratioTableRows.find(r => r.key === ratioKey)
  if (!row) return 0
  const lastYc = studyYearColumns.value.at(-1)
  return lastYc ? getRatioVal(row, lastYc.key) : 0
}

const ratioTableRows = [
  { isBand: true, label: tx('Profitability'), band: 'b1' },
  { key: 'nim',           label: tx('Net Interest Margin (NIM)'),     fmt: 'pct1', benchmark: '> 4%',   goodUp: true  },
  { key: 'gross_margin',  label: tx('Gross Profit Margin'),           fmt: 'pct1', benchmark: '> 30%',  goodUp: true  },
  { key: 'ebitda_margin', label: tx('EBITDA Margin'),                 fmt: 'pct1', benchmark: '> 20%',  goodUp: true  },
  { key: 'net_margin',    label: tx('Net Profit Margin'),             fmt: 'pct1', benchmark: '> 10%',  goodUp: true  },
  { key: 'roe',           label: tx('Return on Equity (ROE)'),        fmt: 'pct1', benchmark: '> 12%',  goodUp: true  },
  { key: 'roa',           label: tx('Return on Assets (ROA)'),        fmt: 'pct1', benchmark: '> 2%',   goodUp: true  },
  { isSpacer: true, spacerKey: 'rs1' },
  { isBand: true, label: tx('Portfolio Quality'), band: 'b2' },
  { key: 'yield_portfolio',label: tx('Yield on Portfolio'),           fmt: 'pct1', benchmark: '> 12%',  goodUp: true  },
  { key: 'ecl_coverage',  label: tx('ECL Reserve Coverage'),         fmt: 'pct1', benchmark: '1–3%',              },
  { key: 'ecl_to_revenue',label: tx('ECL Cost / Revenue'),           fmt: 'pct1', benchmark: '< 8%',   goodDown: true, goodThreshold: 8 },
  { key: 'funding_spread',label: tx('Interest Spread (NIM − Fund)'), fmt: 'pct1', benchmark: '> 3%',   goodUp: true  },
  { isSpacer: true, spacerKey: 'rs2' },
  { isBand: true, label: tx('Efficiency'), band: 'b3' },
  { key: 'cost_income',   label: tx('Cost-to-Income Ratio'),         fmt: 'pct1', benchmark: '< 60%',  goodDown: true, goodThreshold: 60 },
  { key: 'mp_to_revenue', label: tx('Manpower Cost / Revenue'),      fmt: 'pct1', benchmark: '< 25%',  goodDown: true, goodThreshold: 25 },
  { key: 'dep_to_revenue',label: tx('Depreciation / Revenue'),       fmt: 'pct1', benchmark: '< 5%',   goodDown: true, goodThreshold: 5  },
  { isSpacer: true, spacerKey: 'rs3' },
  { isBand: true, label: tx('Liquidity'), band: 'b4' },
  { key: 'cash_ratio',    label: tx('Cash Ratio (Cash / ST Liab)'),  fmt: 'x2',   benchmark: '> 1.0x', goodUp: true  },
  { key: 'oda_utilisation',label: tx('ODA Utilisation / Portfolio'), fmt: 'pct1', benchmark: '< 30%',  goodDown: true, goodThreshold: 30 },
  { key: 'cash_to_disb',  label: tx('Cash Cover (months disb.)'),    fmt: 'mo',   benchmark: '> 1 mo', goodUp: true  },
  { isSpacer: true, spacerKey: 'rs4' },
  { isBand: true, label: tx('Leverage & Capital'), band: 'b5' },
  { key: 'debt_equity',   label: tx('Debt-to-Equity'),               fmt: 'x1',   benchmark: '< 4x'               },
  { key: 'equity_mult',   label: tx('Equity Multiplier'),            fmt: 'x1',   benchmark: '< 5x'               },
  { key: 'portf_equity',  label: tx('Portfolio-to-Equity'),          fmt: 'x1',   benchmark: '< 6x'               },
]

// Ratio summary cards (shown as header cards above the detail table)
const ratioCards = computed(() => {
  const lastYc = studyYearColumns.value.at(-1)
  if (!lastYc) return []

  // sparkTone: the class of the card's bars (spark-k1 … spark-k6, spark-red: the ZAVERO chart colours)
  const mk = (key, label, category, sparkTone, benchmark, goodUp) => {
    const row = ratioTableRows.find(r => r.key === key)
    if (!row) return null
    const v = getRatioVal(row, lastYc.key)
    const fmt = row.fmt
    const displayVal = fmtRatio(v, fmt)

    // Badge logic
    let badge = 'N/A', badgeTone = 'b-na'
    if (benchmark) {
      // Simple heuristic: goodUp → green if positive
      const isGood = goodUp ? v > 0 : true
      badge = isGood ? '✓ On track' : '⚠ Review'
      badgeTone = isGood ? 'b-green' : 'b-amber'
    }

    const valueTone = goodUp
      ? (v >= 0 ? 'c-pos' : 'c-neg')
      : 'c-plain'

    return { key, label, category, displayVal, valueTone, badge, badgeTone, sparkTone, hint: row.benchmark }
  }

  return [
    mk('nim',           tx('Net Interest Margin'),    'Profitability',      'spark-k1', true, true),
    mk('cost_income',   'Cost-to-Income',         'Efficiency',         'spark-k2', true, false),
    mk('ecl_coverage',  tx('ECL Coverage'),           tx('Portfolio Quality'),  'spark-red', false, false),
    mk('debt_equity',   'Debt-to-Equity',         'Leverage',          'spark-k4', false, false),
    mk('yield_portfolio',tx('Yield on Portfolio'),    tx('Portfolio Quality'),  'spark-k3', true, true),
    mk('cash_ratio',    tx('Cash Ratio'),             'Liquidity',          'spark-k6', true, true),
  ].filter(Boolean)
})

// ── Cost-center key helper ────────────────────────────────────────────────────
function ccKey(cc) {
  return (cc ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
}

// ── Stream label map ─────────────────────────────────────────────────────────
const STREAM_LABELS = {
  leasing: 'Leasing', ijara_mortgage: tx('Ijara Mortgage'),
  direct_factoring: tx('Direct Factoring'), reverse_factoring: tx('Reverse Factoring'),
  portfolio_mortgage: tx('Portfolio Mortgage'), micro_finance: 'Microfinance',
  consumer_finance: tx('Consumer Finance'), sukuk: 'Sukuk',
}

// ── Income Statement rows ────────────────────────────────────────────────────
const incomeStatementRows = computed(() => {
  const streams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const hasSec  = (props.revenueStreams ?? []).includes('securitization')
  const rows = []

  function streamGroup(groupKey, totalKey, totalLabel, getStreamKey) {
    if (!(groupKey in expandedGroups)) expandedGroups[groupKey] = false
    rows.push({ groupHeader: true, groupKey, label: totalLabel, totalKey })
    for (const sk of streams) {
      rows.push({ streamDetail: true, groupKey, label: STREAM_LABELS[sk] ?? sk, key: getStreamKey(sk) })
    }
    rows.push({ spacer: true })
  }

  rows.push({ section: tx('Revenue') })
  streamGroup('interest_income',  'accrued_revenue',  tx('Interest / Discount Income'), sk => `${sk}_accrued_revenue`)
  rows.push({ label: tx('Opening Balance — Portfolio Interest Income'), key: 'ob_portfolio_interest_income' })
  rows.push({ label: tx('Opening Balance — Corridor Change Gain / (Loss)'), key: 'ob_corridor_change_gain_loss' })
  streamGroup('admin_fee_income', 'admin_fee_income', tx('Administration Fee Income'),  sk => `${sk}_admin_fee_income`)
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: tx('Microfinance Setup Fees'), key: 'micro_finance_setup_fee_income' })
  }
  rows.push({ label: tx('Collection Revenue'),           key: 'collection_revenue' })
  if (hasSec) {
    rows.push({ label: tx('Securitization Gain / (Loss)'), key: 'securitization_profit_loss' })
  }
  rows.push({ label: tx('Total Revenue'),                  key: 'total_revenue', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Cost of Service') })
  streamGroup('bank_funding_cost', 'bank_funding_cost', tx('Bank MTL Funding Cost'), sk => `${sk}_bank_funding_cost`)
  rows.push({ label: tx('Opening Balance — Portfolio Loan Interest'),  key: 'ob_portfolio_loan_interest' })
  rows.push({ label: tx('Opening Balance — Portfolio Loans Corridor Change (Gain) / Loss'), key: 'ob_portfolio_loan_corridor_change' })

  // ODA cost: the group shows whenever a stream draws on the study's ODA (consumer finance and sukuk too), but only
  // direct factoring and microfinance have a line of their own. Round 3: consumer finance's line showed a schedule at
  // the page's rate, which did not add up to the total (the ODA's interest), so it is not shown.
  const odaStreams = streams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  if (odaStreams.length > 0) {
    if (!('oda_funding_cost' in expandedGroups)) expandedGroups['oda_funding_cost'] = false
    rows.push({ groupHeader: true, groupKey: 'oda_funding_cost', label: tx('ODA Funding Cost'), totalKey: 'oda_funding_cost' })
    for (const sk of odaStreams.filter(s => ['direct_factoring','micro_finance'].includes(s))) {
      rows.push({ streamDetail: true, groupKey: 'oda_funding_cost', label: STREAM_LABELS[sk] ?? sk, key: `${sk}_oda_funding_cost` })
    }
    rows.push({ spacer: true })
  }

  if (hasSec) {
    rows.push({ label: tx('Securitization Expense'),     key: 'securitization_expense' })
    rows.push({ label: tx('MTL Early Settlement Exp.'),  key: 'settlement_expense' })
  }
  if (streams.includes('sukuk')) {
    rows.push({ label: tx('Sukuk Custody Fee'),          key: 'sukuk_custody_fee' })   // round 3: it was not booked
  }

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

  // ECL, depreciation and amortisation come after EBITDA (phase 8, the presentation both systems share)
  rows.push({ section: tx('ECL, Depreciation & Amortisation') })
  streamGroup('ecl_provision', 'ecl_provision', tx('ECL Provision'), sk => `${sk}_ecl_provision`)
  if (hasSec) {
    rows.push({ label: tx('ECL Release — Securitization'), key: 'ecl_release_securitization' })
  }
  rows.push({ label: tx('Opening Balance FA Dep.'), key: 'dep_existing_fa' })
  rows.push({ label: tx('New Assets Dep.'),          key: 'dep_new_fa' })
  rows.push({ label: tx('Total Depreciation'),       key: 'total_depreciation' })
  rows.push({ label: tx('Opening Balance — ROU Amortisation'), key: 'ob_rou_amortisation' })
  rows.push({ label: tx('EBIT'),                       key: 'ebit', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: tx('Other Items') })
  rows.push({ label: tx('Surplus Cash Interest Income'),               key: 'surplus_cash_interest_income' })
  rows.push({ label: tx('Opening Balance — Dividend from Investment'), key: 'ob_lt_invest_dividends' })
  rows.push({ label: tx('FA Bank Loan Interest'),                      key: 'fa_loan_interest_expense' })
  rows.push({ label: tx('Opening Balance — Lease / ROU Interest'),     key: 'ob_lease_rent_interest' })
  rows.push({ label: tx('Sukuk Issuance Financing Cost'),              key: 'sukuk_issuance_net_financing_cost' })
  rows.push({ label: tx('EBT (Pre-Tax Profit)'),         key: 'ebt', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: tx('Income Tax'),   key: 'income_tax' })
  rows.push({ label: tx('NET PROFIT'),     key: 'net_profit', isTotal: true })

  return rows
})

// ── Balance Sheet rows ───────────────────────────────────────────────────────
// Dynamically built so that the Loan Portfolio section shows a per-stream
// breakdown of outstanding portfolio (only for active streams).
const BS_STREAM_LABELS = {
  leasing:            'Leasing',
  ijara_mortgage:     tx('Ijara Mortgage'),
  direct_factoring:   tx('Direct Factoring'),
  reverse_factoring:  tx('Reverse Factoring'),
  portfolio_mortgage: tx('Portfolio Mortgage'),
  consumer_finance:   tx('Consumer Finance'),
  sukuk:              'Sukuk',
  micro_finance:      'Microfinance',
}

const balanceSheetRows = computed(() => {
  const activeStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')

  // Build per-stream portfolio sub-rows for active streams only
  const streamPortfolioRows = activeStreams
    .filter(sk => BS_STREAM_LABELS[sk])
    .map(sk => ({
      label:       `    ↳ ${BS_STREAM_LABELS[sk]}`,
      key:         `bs_portfolio_${sk}`,
      isSubStream: true,
    }))

  // ── Other Debtors: collapsible group — per-expense prepaid sub-rows ──
  if (!('bs_other_debtors' in expandedGroups)) expandedGroups['bs_other_debtors'] = false
  const otherDebtorSubRows = (props.expenseLines ?? [])
    .filter(el => el.bs_deb_key)
    .map(el => ({
      label:       `    ↳ ${el.label}`,
      key:         el.bs_deb_key,
      isSubStream: true,
    }))

  const otherDebtorRows = [
    {
      label:       tx('Other Debtors (Prepaid Expenses)'),
      key:         'bs_other_debtors',
      isBsGroup:   true,
      groupKey:    'bs_other_debtors',
    },
    ...( expandedGroups['bs_other_debtors'] ? [
      { label: tx('↳ Opening Balance Other Debtors'), key: 'bs_ob_other_debtors', isSubStream: true },
      ...otherDebtorSubRows,
    ] : [] ),
  ]

  // ── Other Creditors: collapsible group — per-expense accrued sub-rows ──
  if (!('bs_other_creditors' in expandedGroups)) expandedGroups['bs_other_creditors'] = false
  const otherCreditorSubRows = (props.expenseLines ?? [])
    .filter(el => el.bs_cred_key)
    .map(el => ({
      label:       `    ↳ ${el.label}`,
      key:         el.bs_cred_key,
      isSubStream: true,
    }))

  const otherCreditorRows = [
    {
      label:       tx('Other Creditors (Accrued Expenses)'),
      key:         'bs_other_creditors',
      isBsGroup:   true,
      groupKey:    'bs_other_creditors',
    },
    ...( expandedGroups['bs_other_creditors'] ? [
      { label: tx('↳ Opening Balance Other Creditors'), key: 'bs_ob_other_creditors', isSubStream: true },
      ...otherCreditorSubRows,
    ] : [] ),
  ]

  return [
    { section: tx('Non-Current Assets') },
    { label: tx('Gross Fixed Assets'),        key: 'bs_gross_fa' },
    { label: tx('Accumulated Depreciation'),  key: 'bs_accum_dep' },
    { label: tx('Net Fixed Assets'),          key: 'bs_net_fa' },
    { label: tx('Long-Term Investments'),     key: 'bs_lt_investments' },
    { label: tx('Other Long-Term Assets'),    key: 'bs_other_lt_assets' },
    { label: tx('Right-of-Use Assets'),       key: 'bs_rou_assets' },
    { spacer: true },
    { section: tx('Loan Portfolio') },
    { label: tx('Outstanding Portfolio'),                      key: 'bs_portfolio' },
    { label: tx('↳ Opening Balance — Portfolio Outstanding'), key: 'bs_ob_portfolio', isSubStream: true },
    // Per-stream breakdown (indented sub-rows, shown only when streams are active)
    ...streamPortfolioRows,
    { label: tx('(ECL Reserve)'),             key: 'bs_ecl_reserve' },
    { label: tx('Accrued Revenue (Non-Monthly Streams)'),  key: 'bs_accrued_revenue' },
    { spacer: true },
    { section: tx('Current Assets') },
    { label: tx('Cash & Banks'),              key: 'bs_cash' },
    // Other Debtors — collapsible with per-expense sub-rows
    ...otherDebtorRows,
    { label: tx('Recoverable VAT (Expenses)'),  key: 'bs_vat_recoverable' },
    { spacer: true },
    { label: tx('TOTAL ASSETS'),               key: 'bs_total_assets',      isTotal: true },
    { spacer: true },
    { section: tx('Liabilities') },
    { label: tx('Portfolio Funding Loans'),   key: 'bs_portfolio_loans' },
    { label: tx('ODA Facilities'),            key: 'bs_oda' },
    { label: tx('Deferred Revenue (DF+PM)'),     key: 'bs_deferred_revenue' },
    { label: tx('Sukuk Issuance Liability'),  key: 'bs_sukuk_liability' },
    { label: tx('Accrued Sukuk Distribution'), key: 'bs_accrued_sukuk_dist' },
    { label: tx('FA Bank Loan'),              key: 'bs_fa_bank_loan' },
    { label: tx('FA Supplier Payable'),       key: 'bs_fa_supplier_payable' },
    { label: tx('LT Bank Loans (Opening)'),   key: 'bs_lt_bank_loans' },
    { label: tx('Lease Rent Liabilities'),    key: 'bs_lease_rent_liabilities' },
    { label: tx('Other LT Liabilities'),     key: 'bs_other_lt_liabilities' },
    { label: tx('Corporate Tax Payable'),     key: 'bs_tax_payable' },
    { label: tx('Salary Tax Payable'),        key: 'bs_salary_tax_payable' },
    { label: tx('Social Ins. Payable'),       key: 'bs_social_ins_payable' },
    { label: tx('Withholding Tax Payable (Expenses)'), key: 'bs_withhold_tax_payable' },
    { label: tx('Employee Profit Share Payable'),           key: 'bs_employee_profit_share_payable' },
    { label: tx('Shareholders First Dividend Payable'),     key: 'bs_shareholders_first_div_payable' },
    { label: tx('Board of Directors Profit Share Payable'), key: 'bs_board_profit_share_payable' },
    { label: tx('Shareholders Dividend Payable'),           key: 'bs_shareholders_div_payable' },
    { label: tx('Accrued Bank Interest Payable'),  key: 'bs_accrued_expense' },
   
    // Other Creditors — collapsible with per-expense sub-rows
    ...otherCreditorRows,
    { label: tx('Total Liabilities'),           key: 'bs_total_liabilities', isTotal: true },
    { spacer: true },
    { section: tx('Shareholders Equity') },
    { label: tx('Paid-up Capital'),           key: 'bs_paid_up_capital' },
    { label: tx('Extra Equity Injections'),   key: 'bs_extra_equity_injections' },
    { label: tx('Legal Reserve'),             key: 'bs_legal_reserve' },
    { label: tx('FRA Reserve'),               key: 'bs_fra_reserve' },
    { label: tx('General Reserve'),           key: 'bs_general_reserve' },
    { label: tx('Retained Earnings (B/F)'),   key: 'bs_retained_earnings' },
    { label: tx('Net Profit (Period)'),        key: 'bs_net_profit_period' },
    { label: tx('Total Equity'),                key: 'bs_total_equity',      isTotal: true },
    { spacer: true },
    { label: tx('TOTAL LIABILITIES & EQUITY'),  key: 'bs_total_liab_equity', isTotal: true },
    { spacer: true },
    { label: tx('✓ Balance Check (should = 0)'), key: 'bs_check' },
  ]
})

// ── Cash Flow rows ───────────────────────────────────────────────────────────
const cashFlowRows = computed(() => {
  const loanStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const hasSec      = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams   = loanStreams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  const hasSukuk     = loanStreams.includes('sukuk')

  const rows = []

  // ── Cash Beginning Balance ────────────────────────────────────────────
  rows.push({ label: tx('Cash & Bank — Beginning Balance'), key: 'cf_cash_beginning_balance', isLiveBegin: true })
  rows.push({ spacer: true })

  // ── OPERATING ACTIVITIES ─────────────────────────────────────────────
  rows.push({ cfSectionHeader: true, cfSectionKey: 'operating', label: tx('Operating Activities') })

  // Surplus cash interest income — cash inflow
  rows.push({ label: tx('Surplus Cash Interest Income'), key: 'cf_surplus_cash_interest', cfSection: 'operating' })
  rows.push({ spacer: true, cfSection: 'operating' })

  // Collections — principal + interest per stream (admin fees split into a separate row below)
  // Direct Factoring: cash collected = face value only (discount fee is P&L accrual, not cash)
  // All other streams: principal repaid + interest cash collected
  for (const sk of loanStreams) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Collection (Face Value)'
      : sk === 'sukuk'
        ? '  Sukuk Distributions Received'   // round 3: the face value repaid is an investing cash flow
        : `  ${STREAM_LABELS[sk] ?? sk} Collection (Principal + Interest)`
    rows.push({ label, key: `cf_collection_${sk}`, cfSection: 'operating' })
  }
  if (hasSec) {
    rows.push({ label: tx('Securitization Collections'), key: 'collection_revenue', cfSection: 'operating' })
  }
  // Admin fees — all products combined into one summary row
  rows.push({ label: tx('↳ Admin Fee Collections (All Products)'), key: 'cf_admin_fee_collection', cfSection: 'operating', isIndented: true })
  rows.push({ spacer: true, cfSection: 'operating' })

  // Disbursements (stored negative)
  // Direct Factoring: disbursement = net amount paid to client (face value minus discount fee)
  // (the sukuk bought is an investing cash flow, round 3)
  for (const sk of loanStreams.filter(s => s !== 'sukuk')) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Disbursement (Net of Discount Fee)'
      : `  ${STREAM_LABELS[sk] ?? sk} Disbursements`
    rows.push({ label, key: `cf_disbursement_${sk}`, cfSection: 'operating' })
  }
  rows.push({ spacer: true, cfSection: 'operating' })

  // Bank funding received
  for (const sk of loanStreams) {
    rows.push({ label: tx('{v} Bank Loan Received', { v: STREAM_LABELS[sk] ?? sk }), key: `cf_bank_received_${sk}`, cfSection: 'operating' })
  }

  // ODA drawdowns received (stream)
  if (odaStreams.length > 0) {
    for (const sk of odaStreams) {
      rows.push({ label: tx('{v} ODA Received', { v: STREAM_LABELS[sk] ?? sk }), key: `cf_oda_received_${sk}`, cfSection: 'operating' })
    }
  }
  rows.push({ spacer: true, cfSection: 'operating' })

  if (hasSec) {
    rows.push({ label: tx('Securitization NPV Proceeds'),              key: 'cf_securitization_npv',           cfSection: 'operating' })
    rows.push({ label: tx('MTL Early Settlement Payment'),             key: 'cf_securitization_mtl_principal', cfSection: 'operating' })
    rows.push({ label: tx('MTL Early Settlement Expense Payment'),     key: 'cf_securitization_settlement',    cfSection: 'operating' })
    rows.push({ label: tx('Securitization Expense Paid'),              key: 'cf_securitization_expense',       cfSection: 'operating' })
  }
  if (hasSukuk) {
    rows.push({ label: tx('Sukuk Custody Fee Paid'),                   key: 'cf_sukuk_custody_fee_paid',       cfSection: 'operating' })
  }

  // Bank funding payment (stored negative)
  rows.push({ label: tx('Bank Funding Payment (Principal + Interest)'), key: 'cf_bank_funding_payment', cfSection: 'operating' })

  // ODA Withdrawal — inflow (cash received from ODA facility drawdown)
  rows.push({ label: tx('ODA Withdrawal'), key: 'cf_extra_oda_withdrawal', cfSection: 'operating' })

  // ODA Settlements — outflow (stored negative)
  rows.push({ label: tx('ODA Settlements'), key: 'cf_oda_settlements', cfSection: 'operating' })

  rows.push({ label: tx('Manpower — Net Salary Paid'),          key: 'cf_manpower_paid',   cfSection: 'operating' })
  rows.push({ label: tx('Salary Tax Paid (Prior Month)'),       key: 'cf_salary_tax_paid', cfSection: 'operating' })
  rows.push({ label: tx('Social Insurance Paid (Prior Month)'), key: 'cf_social_ins_paid', cfSection: 'operating' })

  for (const el of (props.expenseLines ?? [])) {
    rows.push({ label: '  ' + el.label + ' (paid)', key: el.cf_key, cfSection: 'operating' })
  }
  rows.push({ label: tx('Withholding Tax Paid (Expenses)'), key: 'cf_withhold_tax_paid', cfSection: 'operating' })

  rows.push({ label: tx('Tax Paid'), key: 'cf_tax_paid', cfSection: 'operating' })
  rows.push({ label: tx('OB Other Debtors Collected'),          key: 'cf_ob_other_deb_settled',              cfSection: 'operating' })
  rows.push({ label: tx('OB Other Creditors Paid'),             key: 'cf_ob_other_cred_paid',    isOutflow: true, cfSection: 'operating' })
  rows.push({ label: tx('Opening Balance — Portfolio Principal Collected'), key: 'cf_ob_portfolio_principal_collected', cfSection: 'operating' })
  rows.push({ label: tx('Opening Balance — Portfolio Interest Collected'),  key: 'cf_ob_portfolio_interest_collected',  cfSection: 'operating' })
  rows.push({ label: tx('Opening Balance — Corridor Change Gain / (Loss)'), key: 'cf_ob_corridor_change',              cfSection: 'operating' })
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: tx('Microfinance Setup Fees Collected'), key: 'cf_micro_finance_setup_fee', cfSection: 'operating' })
  }
  rows.push({ label: tx('Net Operating Cash Flow'), key: 'cf_net_operating', isTotal: true })
  rows.push({ spacer: true })

  // ── INVESTING ACTIVITIES ─────────────────────────────────────────────
  rows.push({ cfSectionHeader: true, cfSectionKey: 'investing', label: tx('Investing Activities') })
  rows.push({ label: tx('CAPEX — FA Supplier Pmts'),            key: 'cf_capex',                  cfSection: 'investing' })
  if (hasSukuk) {
    // round 3 (the user's decision): the sukuk bought and repaid are investing cash flows
    rows.push({ label: tx('Sukuk Purchased'),                     key: 'cf_sukuk_purchase',         cfSection: 'investing' })
    rows.push({ label: tx('Sukuk Matured (Face Value)'),          key: 'cf_sukuk_matured',          cfSection: 'investing' })
  }
  rows.push({ label: tx('OB LT Investments Settled'),           key: 'cf_ob_lt_invest_settled',   cfSection: 'investing' })
  rows.push({ label: tx('Opening Balance — LT Investment Dividends'), key: 'cf_ob_lt_invest_dividends', cfSection: 'investing' })
  rows.push({ label: tx('OB Other LT Assets Settled'),          key: 'cf_ob_other_lt_settled',    cfSection: 'investing' })
  rows.push({ label: tx('OB ROU Assets Settled'),               key: 'cf_ob_rou_settled',         cfSection: 'investing' })
  rows.push({ label: tx('Net Investing Cash Flow'),               key: 'cf_net_investing',           isTotal: true })
  rows.push({ spacer: true })

  // ── FINANCING ACTIVITIES ─────────────────────────────────────────────
  rows.push({ cfSectionHeader: true, cfSectionKey: 'financing', label: tx('Financing Activities') })
  rows.push({ label: tx('FA Bank Loan Drawdown'),      key: 'cf_fa_loan_drawdown',   cfSection: 'financing' })
  rows.push({ label: tx('FA Bank Loan Repayment'),     key: 'cf_fa_loan_repayment',  isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('FA Bank Loan Interest Paid'), key: 'cf_fa_loan_interest',   isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Equity Injection (FA)'),       key: 'cf_fa_equity_injection', cfSection: 'financing' })
  // Portfolio equity injections — one line per active stream (equity-funded share of disbursements)
  loanStreams.forEach(sk => {
    rows.push({ label: tx('{v} Equity Injection', { v: STREAM_LABELS[sk] ?? sk }), key: `cf_equity_injection_${sk}`, cfSection: 'financing' })
  })
  rows.push({ label: tx('Total Portfolio Equity Injection'), key: 'cf_total_portfolio_equity_injection', cfSection: 'financing' })
  rows.push({ label: tx('OB LT Bank Loan Principal Repaid'), key: 'cf_ob_lt_bank_loan_paid',    isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('OB LT Bank Loan Interest Paid'),    key: 'cf_ob_lt_bank_interest_paid', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('OB Lease Rent Paid'),               key: 'cf_ob_lease_rent_paid',       isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('OB Other LT Liabilities Paid'),    key: 'cf_ob_other_lt_liab_paid', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('OB Dividends Paid'),               key: 'cf_ob_dividends_paid',     isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Employee Profit Share Paid'),              key: 'cf_employee_profit_share_paid',  isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Shareholders First Dividend Paid'),        key: 'cf_shareholders_first_div_paid', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Board of Directors Profit Share Paid'),    key: 'cf_board_profit_share_paid',     isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Shareholders Dividend Paid'),              key: 'cf_shareholders_div_paid',       isOutflow: true, cfSection: 'financing' })
  // ── Sukuk Issuance CF ──────────────────────────────────────────────────
  rows.push({ label: tx('Sukuk Issuance — Proceeds Received'),      key: 'cf_sukuk_proceeds_received',  cfSection: 'financing' })
  rows.push({ label: tx('Sukuk Issuance — Distribution Paid'),      key: 'cf_sukuk_distribution_paid',  isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Sukuk Issuance — Principal Repaid'),       key: 'cf_sukuk_principal_repaid',   isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Sukuk Issuance — Issuance Cost (Cash)'),   key: 'cf_sukuk_issuance_cost_cash', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: tx('Net Financing Cash Flow'),       key: 'cf_net_financing', isTotal: true })
  rows.push({ spacer: true })

  // ── Net Cash & Policy ────────────────────────────────────────────────
  rows.push({ label: tx('Net Cash Before Minimum Cash Balance Policy'), key: 'cf_net_change', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ cfSectionHeader: true, cfSectionKey: 'policy', label: tx('Minimum Cash Balance Policy') })
  rows.push({ label: tx('Minimum Cash Balance Required'), key: 'cf_min_cash_balance', isPolicyBlock: true, cfSection: 'policy' })
  rows.push({ spacer: true, cfSection: 'policy' })
  rows.push({ label: tx('Extra Cash Injections Required'), key: null, isPolicyBlock: true, cfSection: 'policy' })  // header label only
  rows.push({
    label: tx('Extra Equity Injection'),
    key: 'cf_extra_equity_injection',
    isPolicyBlock: true,
    isIndented: true,
    isEditable: true,
    cfSection: 'policy',
  })
  rows.push({
    label: tx('Extra ODA Withdrawal'),
    key: 'cf_extra_oda_withdrawal',
    isPolicyBlock: true,
    isIndented: true,
    isLiveODA: true,
    cfSection: 'policy',
  })
  rows.push({ spacer: true, cfSection: 'policy' })

  rows.push({ label: tx('Net Cash After Minimum Cash Balance Policy'), key: 'cf_net_after_policy', isTotal: true, isLiveNet: true })
  rows.push({ spacer: true })
  rows.push({ label: tx('Cumulative Cash Balance (Ending)'), key: 'cf_cumulative_cash', isTotal: true, isLiveCum: true })

  return rows
})

// ── ODA Statement rows ───────────────────────────────────────────────────────
const odaStatementRows = [
  { label: tx('ODAs Beginning Balance'),  key: 'oda_beginning_balance' },
  { label: tx('ODAs Withdrawals'),        key: 'oda_withdrawals' },
  { label: tx('ODAs Settlements'),        key: 'oda_settlements', isOutflow: true },
  { label: tx('ODAs Total Dues'),         key: 'oda_total_dues',  isTotal: true },
  { spacer: true },
  { label: tx('ODAs Interest Expenses'),  key: 'oda_interest_expense' },
  { spacer: true },
  { label: tx('Extra ODA Withdrawal'),    key: 'oda_extra_withdrawal' },
  { spacer: true },
  { label: tx('ODAs End Balance'),        key: 'oda_end_balance', isTotal: true },
]
</script>

<style scoped>
.fr-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.fr-page > .card,
.fr-page > .subtabs,
.fr-ratios > .card {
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

.fr-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.fr-table {
  min-width: 100%;
}

/* the monthly view: one column a month */
.fr-table.fr-wide {
  min-width: 1800px;
}

.fr-table th.label-col,
.fr-table td.label-col {
  min-width: 260px;
  max-width: 320px;
  white-space: normal;
}

.col-head {
  min-width: 110px;
}

.fr-table .total-col {
  border-inline-start: 1px solid var(--line);
}

/* a section title stays in view when the months scroll, and wraps instead of being cut */
.fr-table td.sec-cell {
  white-space: normal;
}

/* a cell across the whole row (a band): not cut at the first column's width */
.fr-table td.wide-cell {
  max-width: none;
  white-space: normal;
}

.fr-spacer td {
  height: 6px;
  padding: 0;
}

.fr-group {
  cursor: pointer;
}

.fr-caret {
  margin-inline-end: 6px;
  color: var(--faint);
  font-size: 10px;
}

.fr-table td.fr-indent {
  padding-inline-start: 36px;
}

.fr-small td,
.fr-small-label {
  font-size: 12px;
}

.fr-bold {
  font-weight: 700;
}

.fr-policy {
  --row-bg: var(--surface-2);
}

.fr-edit-tag {
  margin-inline-start: 6px;
}

input.inp.fr-equity-in {
  width: 100%;
  min-width: 90px;
  text-align: end;
}

.yoy {
  margin-inline-start: 4px;
  font-size: 10px;
}

/* the tone classes the colour functions return */
.c-pos { color: var(--green-ink); }
.c-neg { color: var(--red-ink); }
.c-plain { color: var(--ink); }
.c-hi { color: var(--amber-ink); font-weight: 700; }
.c-dim { color: var(--mute); }
.c-info { color: var(--blue-ink); }
.c-warn { color: var(--amber-ink); }

.badge.b-na {
  background: var(--surface-3);
  color: var(--mute);
}

/* ratio cards */
.fr-ratios {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.fr-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: var(--s3);
}

.fr-ratio-card {
  margin-bottom: 0;
}

.fr-ratio-val {
  margin: 4px 0 6px;
  font-size: 22px;
  font-weight: 700;
}

.fr-spark {
  display: flex;
  align-items: flex-end;
  gap: 3px;
  height: 24px;
  margin-top: 6px;
}

.fr-spark-bar {
  flex: 1;
  min-height: 3px;
  border-radius: 2px 2px 0 0;
  opacity: .7;
  background: var(--k1);
}

.fr-spark-bar.spark-k2 { background: var(--k2); }
.fr-spark-bar.spark-k3 { background: var(--k3); }
.fr-spark-bar.spark-k4 { background: var(--k4); }
.fr-spark-bar.spark-k6 { background: var(--k6); }
.fr-spark-bar.spark-red { background: var(--red); }
</style>

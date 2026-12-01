<template>
  <Head :title="`Enter Actuals — ${study.name}`" />
  <ZaveroLayout accent="violet">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="results" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <a :href="`/companies/${company.id}/financial-studies/${study.id}/results`" class="backlink">← Back to Financial Results</a>
        <h2 class="mt2">✏️ Enter Actual Results</h2>
        <p class="lead mb0">
          {{ company.name }} · {{ study.name }} · {{ study.duration_years }}-Year Study · {{ study.study_currency }}
        </p>
        <div class="row gap2 mt3">
          <!-- Legend -->
          <div class="act-legend small">
            <span><i class="act-sw sw-budget" aria-hidden="true"></i>Budget (hint)</span>
            <span><i class="act-sw sw-saved" aria-hidden="true"></i>Saved actual</span>
            <span><i class="act-sw sw-dirty" aria-hidden="true"></i>Unsaved change</span>
          </div>
          <!-- Expand/collapse streams — only relevant on income tab -->
          <button v-if="activeTab === 'income'" type="button" class="btn btn-line sm" @click="expandAll = !expandAll; syncExpand()">
            {{ expandAll ? '▲ Collapse Streams' : '▼ Expand Streams' }}
          </button>
        </div>
      </div>
    </div>

    <div class="act-page">

        <!-- Status messages -->
        <div v-if="savedMsg || errorMsg" class="note" :class="savedMsg ? 'ok' : 'bad'">{{ savedMsg || errorMsg }}</div>

        <!-- ── STATEMENT TABS ── -->
        <div class="subtabs" role="tablist" aria-label="Statements">
          <button v-for="tab in tabs" :key="tab.key" type="button" role="tab"
            :class="{ on: activeTab === tab.key }" :aria-selected="activeTab === tab.key" @click="activeTab = tab.key">
            {{ tab.label }}
            <span v-if="tabPendingCount(tab.key) > 0" class="badge b-amber tab-count">{{ tabPendingCount(tab.key) }}</span>
          </button>
        </div>

        <!-- ── SPREADSHEET TABLE ── -->
        <section class="card">
          <div class="tw nomax">
            <table class="act-table" :style="{ minWidth: `${Math.max(1200, 280 + studyMonths.length * 130)}px` }">
              <thead>
                <tr>
                  <th class="label-col">Line Item</th>
                  <th v-for="ym in studyMonths" :key="ym" class="tc month-col">
                    <div>{{ formatMonth(ym) }}</div>
                    <div class="small mute">Budget | Actual</div>
                  </th>
                </tr>
              </thead>

              <tbody>
                <template v-for="(row, ri) in activeRows" :key="ri">

                  <!-- Section header -->
                  <tr v-if="row.type === 'section'" class="sub">
                    <td :colspan="1 + studyMonths.length" class="wide-cell">{{ row.label }}</td>
                  </tr>

                  <!-- Stream group toggle row -->
                  <tr v-else-if="row.type === 'stream-toggle'" class="act-toggle" :class="{ 'is-open': expandedStreams[row.key] }" @click="toggleStream(row.key)">
                    <td class="label-col">
                      <span class="act-caret" aria-hidden="true">{{ expandedStreams[row.key] ? '▼' : '▶' }}</span>
                      {{ row.label }}
                    </td>
                    <td v-for="ym in studyMonths" :key="ym" class="tc mute">—</td>
                  </tr>

                  <!-- Stream child row (shown/hidden by toggle) -->
                  <tr v-else-if="row.type === 'stream-row'" v-show="expandedStreams[row.parentKey]" class="act-stream">
                    <td class="label-col act-indent" :title="row.label">· {{ row.label }}</td>
                    <td v-for="ym in studyMonths" :key="ym" class="act-cell">
                      <input type="number"
                        :value="getCellValue(ym, row.key)"
                        :placeholder="getBudget(ym, row.key)"
                        @change="onCellChange(ym, row.key, $event.target.value)"
                        @focus="$event.target.select()"
                        class="inp act-in" :class="inputClass(ym, row.key, false)"
                      />
                    </td>
                  </tr>

                  <!-- Stream sub-total row -->
                  <tr v-else-if="row.type === 'stream-total'" v-show="expandedStreams[row.parentKey]" class="yt">
                    <td class="label-col">{{ row.label }}</td>
                    <td v-for="ym in studyMonths" :key="ym" class="act-cell">
                      <input type="number"
                        :value="getCellValue(ym, row.key)"
                        :placeholder="getBudget(ym, row.key)"
                        @change="onCellChange(ym, row.key, $event.target.value)"
                        @focus="$event.target.select()"
                        class="inp act-in" :class="inputClass(ym, row.key, true)"
                      />
                    </td>
                  </tr>

                  <!-- Regular data row -->
                  <tr v-else-if="row.type === 'row'" :class="{ yt: row.bold }">
                    <td class="label-col" :title="row.label">{{ row.label }}</td>
                    <td v-for="ym in studyMonths" :key="ym" class="act-cell">
                      <input type="number"
                        :value="getCellValue(ym, row.key)"
                        :placeholder="getBudget(ym, row.key)"
                        @change="onCellChange(ym, row.key, $event.target.value)"
                        @focus="$event.target.select()"
                        class="inp act-in" :class="inputClass(ym, row.key, row.bold)"
                      />
                    </td>
                  </tr>

                  <!-- Spacer -->
                  <tr v-else-if="row.type === 'spacer'" class="act-spacer">
                    <td :colspan="1 + studyMonths.length"></td>
                  </tr>

                </template>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ── STICKY BOTTOM SAVE BAR ── -->
        <div class="toolbar act-bar">
          <button type="button" class="btn" :disabled="saving || pendingCount === 0" @click="saveAll">
            <template v-if="saving">⏳ Saving…</template>
            <template v-else-if="pendingCount > 0">💾 Save {{ pendingCount }} Change{{ pendingCount !== 1 ? 's' : '' }}</template>
            <template v-else>✓ All Saved</template>
          </button>
          <span v-if="pendingCount > 0" class="small c-warn">
            <i class="act-sw sw-dirty" aria-hidden="true"></i>
            {{ pendingCount }} unsaved change{{ pendingCount !== 1 ? 's' : '' }}
          </span>
          <span v-if="savedMsg" class="small c-pos">✓ {{ savedMsg }}</span>
          <span v-if="errorMsg" class="small c-neg">{{ errorMsg }}</span>
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/variance`" class="btn btn-line act-link">📊 View Actual vs Budget →</a>
        </div>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'

const props = defineProps({
  company:           { type: Object, required: true },
  study:             { type: Object, required: true },
  revenueStreams:    { type: Array,  default: () => [] },
  sectionStatuses:   { type: Object, default: () => ({}) },
  studyMonths:       { type: Array,  default: () => [] },
  monthly:           { type: Object, default: () => ({}) },
  actuals:           { type: Object, default: () => ({}) },
  expenseLines:      { type: Array,  default: () => [] },
  manpowerDeptLines: { type: Array,  default: () => [] },
})

// ── Tabs ──────────────────────────────────────────────────────────────────────
const tabs = [
  { key: 'income',   label: 'Income Statement' },
  { key: 'balance',  label: 'Balance Sheet' },
  { key: 'cashflow', label: 'Cash Flow' },
]
const activeTab = ref('income')

// ── State ─────────────────────────────────────────────────────────────────────
const dirty    = reactive({})   // { 'YYYY-MM:line_key' → Number } unsaved
const saved    = reactive({})   // { 'YYYY-MM:line_key' → Number } in DB
const saving   = ref(false)
const savedMsg = ref('')
const errorMsg = ref('')

// Pre-fill saved from props.actuals  shape: { month: { line_key: { value, notes } } }
for (const [month, keys] of Object.entries(props.actuals ?? {})) {
  for (const [key, entry] of Object.entries(keys)) {
    const v = typeof entry === 'object' ? entry.value : entry
    saved[`${month}:${key}`] = Number(v)
  }
}

// ── Streams ───────────────────────────────────────────────────────────────────
const STREAM_LABELS = {
  leasing:            'Leasing',
  ijara_mortgage:     'Ijara Mortgage',
  direct_factoring:   'Direct Factoring',
  reverse_factoring:  'Reverse Factoring',
  portfolio_mortgage: 'Portfolio Mortgage',
  micro_finance:      'Microfinance',
  consumer_finance:   'Consumer Finance',
  sukuk:              'Sukuk',
}
const activeStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')

// ── Row builders ──────────────────────────────────────────────────────────────
function streamBlock(toggleKey, toggleLabel, streamKeyFn, totalKey, totalLabel, streams = activeStreams) {
  const rows = []
  rows.push({ type: 'stream-toggle', key: toggleKey, label: toggleLabel })
  streams.forEach(sk => {
    rows.push({ type: 'stream-row', key: streamKeyFn(sk), label: STREAM_LABELS[sk] ?? sk, parentKey: toggleKey })
  })
  rows.push({ type: 'stream-total', key: totalKey, label: totalLabel, parentKey: toggleKey })
  return rows
}

function ccKey(cc) {
  return (cc ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
}

function buildIncomeRows() {
  const hasSec = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams = activeStreams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))

  const rows = []

  // ── Revenue ────────────────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Revenue' })
  rows.push(...streamBlock('sg_interest',  'Interest / Discount Income — by Stream',
    sk => `${sk}_accrued_revenue`, 'accrued_revenue', 'Total Interest / Discount Income'))
  rows.push({ type: 'row', key: 'ob_portfolio_interest_income',     label: '  OB Portfolio Interest Income' })
  rows.push({ type: 'row', key: 'ob_corridor_change_gain_loss',      label: '  OB Corridor Change Gain / (Loss)' })
  rows.push(...streamBlock('sg_admin_fee', 'Administration Fee Income — by Stream',
    sk => `${sk}_admin_fee_income`, 'admin_fee_income', 'Total Administration Fee Income'))
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ type: 'row', key: 'micro_finance_setup_fee_income', label: '  Microfinance Setup Fees' })
  }
  rows.push({ type: 'row', key: 'collection_revenue',         label: '  Collection Revenue' })
  if (hasSec) {
    rows.push({ type: 'row', key: 'securitization_profit_loss', label: '  Securitization Gain / (Loss)' })
  }
  rows.push({ type: 'row', key: 'total_revenue', label: 'Total Revenue', bold: true })
  rows.push({ type: 'spacer' })

  // ── Cost of Service ────────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Cost of Service' })
  rows.push(...streamBlock('sg_bank_cost', 'Bank MTL Funding Cost — by Stream',
    sk => `${sk}_bank_funding_cost`, 'bank_funding_cost', 'Total Bank MTL Funding Cost'))
  rows.push({ type: 'row', key: 'ob_portfolio_loan_interest', label: '  OB Portfolio Loan Interest' })
  // as the results page (round 3): the group whenever a stream draws on the ODA, a line for direct factoring and
  // microfinance only (consumer finance and sukuk draw on the study's ODA, whose interest is the total)
  if (odaStreams.length > 0) {
    rows.push(...streamBlock('sg_oda_cost', 'ODA Funding Cost — by Stream',
      sk => `${sk}_oda_funding_cost`, 'oda_funding_cost', 'Total ODA Funding Cost', odaStreams.filter(s => ['direct_factoring','micro_finance'].includes(s))))
  }
  if (hasSec) {
    rows.push({ type: 'row', key: 'securitization_expense', label: '  Securitization Expense' })
    rows.push({ type: 'row', key: 'settlement_expense',     label: '  MTL Early Settlement Exp.' })
  }
  if (activeStreams.includes('sukuk')) {
    rows.push({ type: 'row', key: 'sukuk_custody_fee', label: '  Sukuk Custody Fee' })   // round 3, as the results page
  }
  // Cost-of-service manpower dept lines
  const cosMpLines = (props.manpowerDeptLines ?? []).filter(l => ccKey(l.cost_center) === 'cost_of_service')
  for (const ml of cosMpLines) {
    rows.push({ type: 'row', key: ml.key, label: '  Salaries — ' + ml.dept_name })
  }
  // the expenses of a cost-of-service category (phase 8)
  for (const el of (props.expenseLines ?? []).filter(l => l.cost_center === 'cost_of_service')) {
    rows.push({ type: 'row', key: el.key, label: '  ' + el.label })
  }

  rows.push({ type: 'row', key: 'gross_profit', label: 'Gross Profit', bold: true })
  rows.push({ type: 'spacer' })

  // ── Operating Expenses ─────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Operating Expenses' })

  // OpEx manpower dept lines
  const opexMpLines = (props.manpowerDeptLines ?? []).filter(l => ccKey(l.cost_center) !== 'cost_of_service')
  for (const ml of opexMpLines) {
    rows.push({ type: 'row', key: ml.key, label: '  Salaries — ' + ml.dept_name })
  }

  // Dynamic expense lines (the cost-of-service ones are above Gross Profit)
  for (const el of (props.expenseLines ?? []).filter(l => l.cost_center !== 'cost_of_service')) {
    rows.push({ type: 'row', key: el.key, label: '  ' + el.label })
  }

  rows.push({ type: 'row', key: 'ebitda', label: 'EBITDA', bold: true })
  rows.push({ type: 'spacer' })

  // ── ECL, depreciation & amortisation (the ECL after EBITDA: phase 8, as Vero) ──
  rows.push({ type: 'section', label: 'ECL, Depreciation & Amortisation' })
  rows.push(...streamBlock('sg_ecl', 'ECL Provision — by Stream',
    sk => `${sk}_ecl_provision`, 'ecl_provision', 'Total ECL Provision'))
  rows.push({ type: 'row', key: 'dep_existing_fa',    label: '  Opening Balance FA Dep.' })
  rows.push({ type: 'row', key: 'dep_new_fa',         label: '  New Assets Dep.' })
  rows.push({ type: 'row', key: 'total_depreciation', label: '  Total Depreciation' })
  rows.push({ type: 'row', key: 'ob_rou_amortisation', label: '  Opening Balance — ROU Amortisation' })
  rows.push({ type: 'row', key: 'ebit', label: 'EBIT', bold: true })
  rows.push({ type: 'spacer' })

  // ── Other Items ────────────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Other Items' })
  rows.push({ type: 'row', key: 'surplus_cash_interest_income', label: '  Surplus Cash Interest Income' })
  rows.push({ type: 'row', key: 'ob_lt_invest_dividends',       label: '  OB Dividend from Investment' })
  rows.push({ type: 'row', key: 'fa_loan_interest_expense',     label: '  FA Bank Loan Interest' })
  rows.push({ type: 'row', key: 'ob_lease_rent_interest',       label: '  OB Lease / ROU Interest' })
  rows.push({ type: 'row', key: 'sukuk_issuance_net_financing_cost', label: '  Sukuk Issuance Financing Cost' })
  rows.push({ type: 'row', key: 'ebt',        label: 'EBT (Pre-Tax Profit)', bold: true })
  rows.push({ type: 'spacer' })
  rows.push({ type: 'row', key: 'income_tax', label: '  Income Tax' })
  rows.push({ type: 'row', key: 'net_profit', label: 'NET PROFIT', bold: true })

  return rows
}

function buildBalanceRows() {
  const activeStreamKeys = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const BS_STREAM_LABELS = {
    leasing: 'Leasing', ijara_mortgage: 'Ijara Mortgage',
    direct_factoring: 'Direct Factoring', reverse_factoring: 'Reverse Factoring',
    portfolio_mortgage: 'Portfolio Mortgage', consumer_finance: 'Consumer Finance',
    sukuk: 'Sukuk', micro_finance: 'Microfinance',
  }

  const rows = []

  // ── Non-Current Assets ─────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Non-Current Assets' })
  rows.push({ type: 'row', key: 'bs_gross_fa',        label: '  Gross Fixed Assets' })
  rows.push({ type: 'row', key: 'bs_accum_dep',       label: '  Accumulated Depreciation' })
  rows.push({ type: 'row', key: 'bs_net_fa',          label: '  Net Fixed Assets',    bold: true })
  rows.push({ type: 'row', key: 'bs_lt_investments',  label: '  Long-Term Investments' })
  rows.push({ type: 'row', key: 'bs_other_lt_assets', label: '  Other Long-Term Assets' })
  rows.push({ type: 'row', key: 'bs_rou_assets',      label: '  Right-of-Use Assets' })
  rows.push({ type: 'spacer' })

  // ── Loan Portfolio ─────────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Loan Portfolio' })
  rows.push({ type: 'row', key: 'bs_portfolio',    label: '  Outstanding Portfolio' })
  rows.push({ type: 'row', key: 'bs_ob_portfolio', label: '    ↳ OB Portfolio Outstanding' })
  // Per-stream breakdown
  for (const sk of activeStreamKeys) {
    if (BS_STREAM_LABELS[sk]) {
      rows.push({ type: 'row', key: `bs_portfolio_${sk}`, label: `    ↳ ${BS_STREAM_LABELS[sk]}` })
    }
  }
  rows.push({ type: 'row', key: 'bs_ecl_reserve',     label: '  (ECL Reserve)' })
  rows.push({ type: 'row', key: 'bs_accrued_revenue',  label: '  Accrued Revenue (Non-Monthly)' })
  rows.push({ type: 'spacer' })

  // ── Current Assets ─────────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Current Assets' })
  rows.push({ type: 'row', key: 'bs_cash',          label: '  Cash & Banks' })
  rows.push({ type: 'row', key: 'bs_other_debtors', label: '  Other Debtors (Prepaid Expenses)' })
  rows.push({ type: 'spacer' })
  rows.push({ type: 'row', key: 'bs_total_assets',  label: 'TOTAL ASSETS', bold: true })
  rows.push({ type: 'spacer' })

  // ── Liabilities ────────────────────────────────────────────────────────────
  rows.push({ type: 'section', label: 'Liabilities' })
  rows.push({ type: 'row', key: 'bs_portfolio_loans',       label: '  Portfolio Funding Loans' })
  rows.push({ type: 'row', key: 'bs_oda',                   label: '  ODA Facilities' })
  rows.push({ type: 'row', key: 'bs_deferred_revenue',      label: '  Deferred Revenue (DF+PM)' })
  rows.push({ type: 'row', key: 'bs_sukuk_liability',       label: '  Sukuk Issuance Liability' })
  rows.push({ type: 'row', key: 'bs_accrued_sukuk_dist',    label: '  Accrued Sukuk Distribution' })
  rows.push({ type: 'row', key: 'bs_fa_bank_loan',          label: '  FA Bank Loan' })
  rows.push({ type: 'row', key: 'bs_fa_supplier_payable',   label: '  FA Supplier Payable' })
  rows.push({ type: 'row', key: 'bs_lt_bank_loans',         label: '  LT Bank Loans (Opening)' })
  rows.push({ type: 'row', key: 'bs_lease_rent_liabilities',label: '  Lease Rent Liabilities' })
  rows.push({ type: 'row', key: 'bs_other_lt_liabilities',  label: '  Other LT Liabilities' })
  rows.push({ type: 'row', key: 'bs_tax_payable',           label: '  Corporate Tax Payable' })
  rows.push({ type: 'row', key: 'bs_salary_tax_payable',    label: '  Salary Tax Payable' })
  rows.push({ type: 'row', key: 'bs_social_ins_payable',    label: '  Social Ins. Payable' })
  rows.push({ type: 'row', key: 'bs_employee_profit_share_payable',  label: '  Employee Profit Share Payable' })
  rows.push({ type: 'row', key: 'bs_shareholders_first_div_payable', label: '  Shareholders First Dividend Payable' })
  rows.push({ type: 'row', key: 'bs_board_profit_share_payable',     label: '  Board of Directors Profit Share Payable' })
  rows.push({ type: 'row', key: 'bs_shareholders_div_payable',       label: '  Shareholders Dividend Payable' })
  rows.push({ type: 'row', key: 'bs_accrued_expense',       label: '  Accrued Bank Interest Payable' })
  rows.push({ type: 'row', key: 'bs_other_creditors',       label: '  Other Creditors (Accrued Expenses)' })
  rows.push({ type: 'row', key: 'bs_total_liabilities',     label: 'Total Liabilities', bold: true })
  rows.push({ type: 'spacer' })

  // ── Shareholders Equity ────────────────────────────────────────────────────
  rows.push({ type: 'section', label: "Shareholders' Equity" })
  rows.push({ type: 'row', key: 'bs_paid_up_capital',         label: '  Paid-up Capital' })
  rows.push({ type: 'row', key: 'bs_extra_equity_injections', label: '  Extra Equity Injections' })
  rows.push({ type: 'row', key: 'bs_legal_reserve',           label: '  Legal Reserve' })
  rows.push({ type: 'row', key: 'bs_fra_reserve',             label: '  FRA Reserve' })
  rows.push({ type: 'row', key: 'bs_general_reserve',         label: '  General Reserve' })
  rows.push({ type: 'row', key: 'bs_retained_earnings',       label: '  Retained Earnings (B/F)' })
  rows.push({ type: 'row', key: 'bs_net_profit_period',       label: '  Net Profit (Period)' })
  rows.push({ type: 'row', key: 'bs_total_equity',            label: 'Total Equity', bold: true })
  rows.push({ type: 'spacer' })
  rows.push({ type: 'row', key: 'bs_total_liab_equity',       label: 'TOTAL LIABILITIES & EQUITY', bold: true })

  return rows
}

function buildCashFlowRows() {
  const loanStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const hasSec     = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams  = loanStreams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))

  const rows = []

  rows.push({ type: 'section', label: 'Operating Activities' })
  rows.push({ type: 'row', key: 'cf_surplus_cash_interest', label: '  Surplus Cash Interest Income' })

  // Collections per stream
  for (const sk of loanStreams) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Collection (Face Value)'
      : sk === 'sukuk'
        ? '  Sukuk Distributions Received'   // round 3: the face value repaid is an investing cash flow
        : `  ${STREAM_LABELS[sk] ?? sk} Collection (Principal + Interest)`
    rows.push({ type: 'row', key: `cf_collection_${sk}`, label })
  }
  if (hasSec) {
    rows.push({ type: 'row', key: 'collection_revenue', label: '  Securitization Collections' })
  }
  rows.push({ type: 'row', key: 'cf_admin_fee_collection', label: '  ↳ Admin Fee Collections (All Products)' })

  // Disbursements per stream (the sukuk bought is an investing cash flow, round 3)
  for (const sk of loanStreams.filter(s => s !== 'sukuk')) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Disbursement (Net of Discount Fee)'
      : `  ${STREAM_LABELS[sk] ?? sk} Disbursements`
    rows.push({ type: 'row', key: `cf_disbursement_${sk}`, label })
  }

  // Bank funding received per stream
  for (const sk of loanStreams) {
    rows.push({ type: 'row', key: `cf_bank_received_${sk}`, label: `  ${STREAM_LABELS[sk] ?? sk} Bank Loan Received` })
  }

  // ODA drawdowns per stream
  for (const sk of odaStreams) {
    rows.push({ type: 'row', key: `cf_oda_received_${sk}`, label: `  ${STREAM_LABELS[sk] ?? sk} ODA Received` })
  }

  if (hasSec) {
    rows.push({ type: 'row', key: 'cf_securitization_npv',           label: '  Securitization NPV Proceeds' })
    rows.push({ type: 'row', key: 'cf_securitization_mtl_principal', label: '  MTL Early Settlement Payment' })
    rows.push({ type: 'row', key: 'cf_securitization_settlement',    label: '  MTL Early Settlement Expense Payment' })
    rows.push({ type: 'row', key: 'cf_securitization_expense',       label: '  Securitization Expense Paid' })
  }
  if (loanStreams.includes('sukuk')) {
    rows.push({ type: 'row', key: 'cf_sukuk_custody_fee_paid', label: '  Sukuk Custody Fee Paid' })
  }

  rows.push({ type: 'row', key: 'cf_bank_funding_payment', label: '  Bank Funding Payment (Principal + Interest)' })
  rows.push({ type: 'row', key: 'cf_extra_oda_withdrawal', label: '  ODA Withdrawal' })
  rows.push({ type: 'row', key: 'cf_oda_settlements',      label: '  ODA Settlements' })
  rows.push({ type: 'row', key: 'cf_manpower_paid',        label: '  Manpower — Net Salary Paid' })
  rows.push({ type: 'row', key: 'cf_salary_tax_paid',      label: '  Salary Tax Paid (Prior Month)' })
  rows.push({ type: 'row', key: 'cf_social_ins_paid',      label: '  Social Insurance Paid (Prior Month)' })

  // Dynamic expense CF lines
  for (const el of (props.expenseLines ?? [])) {
    rows.push({ type: 'row', key: el.cf_key, label: '  ' + el.label + ' (paid)' })
  }

  rows.push({ type: 'row', key: 'cf_tax_paid',                          label: '  Tax Paid' })
  rows.push({ type: 'row', key: 'cf_ob_other_deb_settled',              label: '  OB Other Debtors Collected' })
  rows.push({ type: 'row', key: 'cf_ob_other_cred_paid',                label: '  OB Other Creditors Paid' })
  rows.push({ type: 'row', key: 'cf_ob_portfolio_principal_collected',  label: '  OB Portfolio Principal Collected' })
  rows.push({ type: 'row', key: 'cf_ob_portfolio_interest_collected',   label: '  OB Portfolio Interest Collected' })
  rows.push({ type: 'row', key: 'cf_ob_corridor_change',                label: '  OB Corridor Change Gain / (Loss)' })
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ type: 'row', key: 'cf_micro_finance_setup_fee',         label: '  Microfinance Setup Fees Collected' })
  }
  rows.push({ type: 'row', key: 'cf_net_operating', label: 'Net Operating Cash Flow', bold: true })
  rows.push({ type: 'spacer' })

  rows.push({ type: 'section', label: 'Investing Activities' })
  rows.push({ type: 'row', key: 'cf_capex',               label: '  CAPEX — FA Supplier Pmts' })
  if (loanStreams.includes('sukuk')) {
    // round 3 (the user's decision): the sukuk bought and repaid are investing cash flows
    rows.push({ type: 'row', key: 'cf_sukuk_purchase', label: '  Sukuk Purchased' })
    rows.push({ type: 'row', key: 'cf_sukuk_matured',  label: '  Sukuk Matured (Face Value)' })
  }
  rows.push({ type: 'row', key: 'cf_ob_lt_invest_settled', label: '  OB LT Investments Settled' })
  rows.push({ type: 'row', key: 'cf_ob_lt_invest_dividends',label: '  OB LT Investment Dividends' })
  rows.push({ type: 'row', key: 'cf_ob_other_lt_settled',  label: '  OB Other LT Assets Settled' })
  rows.push({ type: 'row', key: 'cf_ob_rou_settled',       label: '  OB ROU Assets Settled' })
  rows.push({ type: 'row', key: 'cf_net_investing', label: 'Net Investing Cash Flow', bold: true })
  rows.push({ type: 'spacer' })

  rows.push({ type: 'section', label: 'Financing Activities' })
  rows.push({ type: 'row', key: 'cf_fa_loan_drawdown',    label: '  FA Bank Loan Drawdown' })
  rows.push({ type: 'row', key: 'cf_fa_loan_repayment',   label: '  FA Bank Loan Repayment' })
  rows.push({ type: 'row', key: 'cf_fa_loan_interest',    label: '  FA Bank Loan Interest Paid' })
  rows.push({ type: 'row', key: 'cf_fa_equity_injection', label: '  Equity Injection (FA)' })
  for (const sk of loanStreams) {
    rows.push({ type: 'row', key: `cf_equity_injection_${sk}`, label: `  ${STREAM_LABELS[sk] ?? sk} Equity Injection` })
  }
  rows.push({ type: 'row', key: 'cf_total_portfolio_equity_injection', label: '  Total Portfolio Equity Injection' })
  rows.push({ type: 'row', key: 'cf_ob_lt_bank_loan_paid',     label: '  OB LT Bank Loan Principal Repaid' })
  rows.push({ type: 'row', key: 'cf_ob_lt_bank_interest_paid', label: '  OB LT Bank Loan Interest Paid' })
  rows.push({ type: 'row', key: 'cf_ob_lease_rent_paid',       label: '  OB Lease Rent Principal Paid' })
  rows.push({ type: 'row', key: 'cf_ob_lease_interest_paid',   label: '  OB Lease Rent Interest Paid' })
  rows.push({ type: 'row', key: 'cf_ob_other_lt_liab_paid',    label: '  OB Other LT Liabilities Paid' })
  rows.push({ type: 'row', key: 'cf_ob_dividends_paid',        label: '  OB Dividends Paid' })
  rows.push({ type: 'row', key: 'cf_employee_profit_share_paid',  label: '  Employee Profit Share Paid' })
  rows.push({ type: 'row', key: 'cf_shareholders_first_div_paid', label: '  Shareholders First Dividend Paid' })
  rows.push({ type: 'row', key: 'cf_board_profit_share_paid',     label: '  Board of Directors Profit Share Paid' })
  rows.push({ type: 'row', key: 'cf_shareholders_div_paid',       label: '  Shareholders Dividend Paid' })
  rows.push({ type: 'row', key: 'cf_sukuk_proceeds_received',  label: '  Sukuk Issuance — Proceeds Received' })
  rows.push({ type: 'row', key: 'cf_sukuk_distribution_paid',  label: '  Sukuk Issuance — Distribution Paid' })
  rows.push({ type: 'row', key: 'cf_sukuk_principal_repaid',   label: '  Sukuk Issuance — Principal Repaid' })
  rows.push({ type: 'row', key: 'cf_sukuk_issuance_cost_cash', label: '  Sukuk Issuance — Issuance Cost (Cash)' })
  rows.push({ type: 'row', key: 'cf_net_financing', label: 'Net Financing Cash Flow', bold: true })
  rows.push({ type: 'spacer' })

  rows.push({ type: 'row', key: 'cf_net_change',      label: 'Net Change in Cash' })
  rows.push({ type: 'row', key: 'cf_cumulative_cash', label: 'Cumulative Cash Balance', bold: true })

  return rows
}

const allRows = computed(() => ({
  income:   buildIncomeRows(),
  balance:  buildBalanceRows(),
  cashflow: buildCashFlowRows(),
}))

const activeRows = computed(() => allRows.value[activeTab.value] ?? [])

// Index of line_keys per tab for pending badge counts
function tabPendingCount(tabKey) {
  const rows = allRows.value[tabKey] ?? []
  const keys = new Set(rows.filter(r => r.key).map(r => r.key))
  return Object.keys(dirty).filter(k => {
    const lineKey = k.slice(k.indexOf(':') + 1)
    return keys.has(lineKey)
  }).length
}

// ── Stream expand / collapse ──────────────────────────────────────────────────
const expandAll = ref(false)
const expandedStreams = reactive({})
const STREAM_TOGGLES = ['sg_interest','sg_admin_fee','sg_bank_cost','sg_oda_cost','sg_ecl']

function toggleStream(key) {
  expandedStreams[key] = !expandedStreams[key]
}
function syncExpand() {
  STREAM_TOGGLES.forEach(k => { expandedStreams[k] = expandAll.value })
}

// ── Cell helpers ──────────────────────────────────────────────────────────────
function ck(ym, lineKey)       { return `${ym}:${lineKey}` }
function hasSaved(ym, lineKey) { return saved[ck(ym, lineKey)] !== undefined }
function isDirty(ym, lineKey)  { return dirty[ck(ym, lineKey)] !== undefined }

function getCellValue(ym, lineKey) {
  const k = ck(ym, lineKey)
  if (dirty[k] !== undefined) return dirty[k]
  if (saved[k] !== undefined) return saved[k]
  return ''
}

function getBudget(ym, lineKey) {
  const v = props.monthly?.[ym]?.[lineKey]
  if (v === null || v === undefined) return '0'
  return Math.round(v).toLocaleString('en-US')
}

function onCellChange(ym, lineKey, raw) {
  const k = ck(ym, lineKey)
  if (raw === '' || raw === null || raw === undefined) {
    delete dirty[k]; return
  }
  const num = Number(raw)
  if (isNaN(num)) return
  if (saved[k] !== undefined && saved[k] === num) {
    delete dirty[k]
  } else {
    dirty[k] = num
  }
}

// The state of a box as classes (see the style): an unsaved change amber, a saved actual violet, else plain.
// The focus ring is the ZAVERO .inp one.
function inputClass(ym, lineKey, isBold) {
  const s = hasSaved(ym, lineKey)
  const d = isDirty(ym, lineKey)
  return [d ? 'is-dirty' : s ? 'is-saved' : 'is-plain', isBold ? 'is-bold' : '']
}

// ── Pending counts ────────────────────────────────────────────────────────────
const pendingCount = computed(() => Object.keys(dirty).length)


// ── Save all ──────────────────────────────────────────────────────────────────
async function saveAll() {
  if (saving.value || pendingCount.value === 0) return
  saving.value = true
  savedMsg.value = ''
  errorMsg.value = ''

  const payload = Object.entries(dirty).map(([k, value]) => {
    const idx     = k.indexOf(':')
    const month   = k.slice(0, idx)
    const lineKey = k.slice(idx + 1)
    return { month, key: lineKey, value: Number(value), notes: null }
  })

  try {
    await window.axios.post(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/results/actuals`,
      { actuals: payload }
    )
    for (const [k, value] of Object.entries(dirty)) { saved[k] = value }
    for (const k of Object.keys(dirty))             { delete dirty[k] }
    savedMsg.value = `${payload.length} value${payload.length !== 1 ? 's' : ''} saved`
    setTimeout(() => { savedMsg.value = '' }, 3500)
  } catch (e) {
    errorMsg.value = e?.response?.data?.message ?? 'Save failed — please try again.'
    setTimeout(() => { errorMsg.value = '' }, 5000)
  } finally {
    saving.value = false
  }
}

// ── Formatter ─────────────────────────────────────────────────────────────────
function formatMonth(ym) {
  if (!ym) return ''
  const [y, m] = ym.split('-')
  const names = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return (names[parseInt(m) - 1] ?? m) + ' ' + y
}
</script>

<style scoped>
.act-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.act-page > .card,
.act-page > .note,
.act-page > .subtabs {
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

/* the legend: what the colour of a box means */
.act-legend {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--s3);
  padding: 6px 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--card);
}

.act-sw {
  display: inline-block;
  width: 10px;
  height: 10px;
  margin-inline-end: 5px;
  border-radius: 2px;
  vertical-align: -1px;
}

.act-sw.sw-budget {
  border: 1px solid var(--line-2);
}

.act-sw.sw-saved {
  border: 1.5px solid var(--k4);
  background: color-mix(in srgb, var(--k4) 14%, var(--card));
}

.act-sw.sw-dirty {
  border-radius: 50%;
  background: var(--amber);
}

.tab-count {
  margin-inline-start: 6px;
}

.act-table th.label-col,
.act-table td.label-col {
  min-width: 280px;
  max-width: 280px;
}

/* a stream group has no tooltip: its name wraps */
.act-table .act-toggle td.label-col {
  white-space: normal;
}

.act-table td.wide-cell {
  max-width: none;
}

.month-col {
  min-width: 125px;
}

.act-cell {
  padding: 4px 5px;
}

.act-toggle {
  cursor: pointer;
}

.act-toggle.is-open {
  --row-bg: color-mix(in srgb, var(--sec) 6%, var(--card));
}

.act-caret {
  margin-inline-end: 8px;
  color: var(--mute);
  font-size: 11px;
}

.act-table td.act-indent {
  padding-inline-start: 40px;
}

.act-spacer td {
  height: 5px;
  padding: 0;
}

/* a box: budget hint as placeholder; a saved actual violet; an unsaved change amber */
input.inp.act-in {
  width: 100%;
  height: 30px;
  padding: 0 8px;
  font-size: 13px;
  font-weight: 500;
  text-align: end;
}

input.inp.act-in.is-bold {
  font-size: 14px;
  font-weight: 700;
}

input.inp.act-in.is-saved {
  border-color: var(--k4);
  background-color: color-mix(in srgb, var(--k4) 10%, var(--field));
  color: color-mix(in srgb, var(--k4) 72%, var(--ink));
}

input.inp.act-in.is-dirty {
  border-color: var(--amber);
  color: var(--amber-ink);
}

/* the save bar stays at the bottom of the screen */
.act-bar {
  position: sticky;
  bottom: 0;
  z-index: 15;
  margin-bottom: 0;
  padding-inline: var(--s3);
  border-top: 1px solid var(--line);
  background: var(--bg);
}

.btn.act-link {
  margin-inline-start: auto;
}

.c-pos { color: var(--green-ink); }
.c-neg { color: var(--red-ink); }
.c-warn { color: var(--amber-ink); }
</style>

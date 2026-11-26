<template>
  <Head :title="`Enter Actuals — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="results" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>


    <div class="min-h-screen" style="background:var(--bg); color:var(--ink);">

      <!-- ── HEADER ── -->
      <div style="background:var(--surface-2); border-bottom:1px solid var(--line);">
        <div class="max-w-full mx-auto px-6 py-5">
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/results`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--mute);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--ink)'" onmouseout="this.style.color='var(--mute)'">
            ← Back to Financial Results
          </a>
          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <h1 style="font-size:22px;font-weight:700;color:var(--ink);">✏️ Enter Actual Results</h1>
              <p style="color:var(--mute);font-size:14px;margin-top:4px;">
                {{ company.name }} · {{ study.name }} · {{ study.duration_years }}-Year Study · {{ study.study_currency }}
              </p>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">

              <!-- Legend -->
              <div style="display:flex;align-items:center;gap:14px;font-size:13px;color:var(--ink);background:var(--blue-soft);border:1px solid var(--line);border-radius:8px;padding:8px 14px;">
                <span style="display:flex;align-items:center;gap:5px;">
                  <span style="width:10px;height:10px;border-radius:2px;background:transparent;border:1px solid var(--line);display:inline-block;"></span>
                  Budget (hint)
                </span>
                <span style="display:flex;align-items:center;gap:5px;">
                  <span style="width:10px;height:10px;border-radius:2px;background:var(--card);border:1px solid #7c3aed;display:inline-block;"></span>
                  Saved actual
                </span>
                <span style="display:flex;align-items:center;gap:5px;">
                  <span style="width:10px;height:10px;border-radius:50%;background:#fbbf24;display:inline-block;"></span>
                  Unsaved change
                </span>
              </div>

              <!-- Expand/collapse streams — only relevant on income tab -->
              <button v-if="activeTab === 'income'" @click="expandAll = !expandAll; syncExpand()"
                style="font-size:13px;color:var(--ink);background:var(--blue-soft);border:1px solid var(--line);border-radius:8px;padding:8px 16px;cursor:pointer;">
                {{ expandAll ? '▲ Collapse Streams' : '▼ Expand Streams' }}
              </button>

              <!-- Save -->
              <button @click="saveAll" :disabled="saving || pendingCount === 0"
                :style="`display:flex;align-items:center;gap:8px;padding:9px 22px;border-radius:8px;border:none;
                  font-size:13px;font-weight:700;cursor:pointer;transition:all .15s;
                  background:${pendingCount>0?'#6d28d9':'var(--blue-soft)'};color:${pendingCount>0?'#fff':'var(--faint)'};`">
                <span v-if="saving">⏳ Saving…</span>
                <span v-else-if="pendingCount > 0">💾 Save {{ pendingCount }} Change{{ pendingCount !== 1 ? 's' : '' }}</span>
                <span v-else>✓ All Saved</span>
              </button>

              <!-- Variance -->
              <a :href="`/companies/${company.id}/financial-studies/${study.id}/variance`"
                style="display:flex;align-items:center;gap:6px;background:#1d4ed8;color:#fff;border-radius:8px;padding:9px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                📊 Variance →
              </a>
            </div>
          </div>

          <!-- Status messages -->
          <div v-if="savedMsg || errorMsg"
            style="margin-top:10px;padding:8px 16px;border-radius:8px;display:inline-flex;align-items:center;gap:8px;"
            :style="`background:${savedMsg?'var(--green-soft)':'#7f1d1d'};border:1px solid ${savedMsg?'color-mix(in srgb, var(--green-ink) 35%, var(--line))':'#991b1b'};`">
            <span style="font-size:13px;" :style="`color:${savedMsg?'var(--green-ink)':'var(--red-ink)'};`">
              {{ savedMsg || errorMsg }}
            </span>
          </div>
        </div>
      </div>

      <!-- ── STATEMENT TABS ── -->
      <div style="background:var(--surface-2);border-bottom:1px solid var(--line);padding:0 24px;display:flex;gap:4px;">
        <button v-for="tab in tabs" :key="tab.key" @click="activeTab = tab.key"
          :style="`padding:13px 26px;font-size:15px;font-weight:600;border:none;cursor:pointer;
            border-bottom:2px solid ${activeTab===tab.key?'#22d3ee':'transparent'};
            background:transparent;color:${activeTab===tab.key?'color-mix(in srgb, var(--cyan) 72%, var(--ink))':'var(--mute)'};transition:all .15s;`">
          {{ tab.label }}
          <span v-if="tabPendingCount(tab.key) > 0"
            style="margin-left:6px;background:#d97706;color:#fff;font-size:11px;font-weight:700;padding:2px 7px;border-radius:10px;">
            {{ tabPendingCount(tab.key) }}
          </span>
        </button>
      </div>

      <!-- ── SPREADSHEET TABLE ── -->
      <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;"
          :style="`min-width:${Math.max(1200, 280 + studyMonths.length * 130)}px;`">

          <!-- Sticky header row -->
          <thead style="position:sticky;top:0;z-index:20;">
            <tr style="background:var(--field);">
              <th style="text-align:left;font-size:13px;font-weight:700;color:var(--ink);padding:14px 20px;
                position:sticky;left:0;background:var(--field);z-index:30;
                width:280px;min-width:280px;border-right:1px solid var(--line);border-bottom:2px solid #22d3ee;">
                Line Item
              </th>
              <th v-for="ym in studyMonths" :key="ym"
                style="text-align:center;padding:10px 6px;white-space:nowrap;min-width:125px;
                  border-bottom:2px solid #22d3ee;border-right:1px solid var(--line);">
                <div style="font-size:13px;color:var(--amber-ink);font-weight:700;">{{ formatMonth(ym) }}</div>
                <div style="font-size:11px;color:var(--mute);font-weight:500;margin-top:3px;">Budget | Actual</div>
              </th>
            </tr>
          </thead>

          <tbody>
            <template v-for="(row, ri) in activeRows" :key="ri">

              <!-- Section header -->
              <tr v-if="row.type === 'section'" style="background:var(--blue-soft);">
                <td :colspan="1 + studyMonths.length"
                  style="padding:10px 20px;font-size:12px;font-weight:800;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));
                    text-transform:uppercase;letter-spacing:.1em;
                    position:sticky;left:0;background:var(--blue-soft);z-index:5;">
                  {{ row.label }}
                </td>
              </tr>

              <!-- Stream group toggle row -->
              <tr v-else-if="row.type === 'stream-toggle'"
                @click="toggleStream(row.key)"
                style="cursor:pointer;"
                :style="`background:${expandedStreams[row.key]?'var(--blue-soft)':'var(--surface-2)'};`"
                onmouseover="this.style.background='var(--blue-soft)'" onmouseout="this.style.background=''">
                <td style="padding:10px 20px 10px 32px;font-size:14px;font-weight:700;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));
                  position:sticky;left:0;z-index:5;border-right:1px solid var(--line);"
                  :style="`background:${expandedStreams[row.key]?'var(--blue-soft)':'var(--surface-2)'};`">
                  <span style="font-size:11px;color:var(--mute);margin-right:8px;">{{ expandedStreams[row.key] ? '▼' : '▶' }}</span>
                  {{ row.label }}
                </td>
                <td v-for="ym in studyMonths" :key="ym"
                  style="padding:10px 6px;font-size:13px;color:var(--faint);text-align:center;border-right:1px solid var(--line);">
                  —
                </td>
              </tr>

              <!-- Stream child row (shown/hidden by toggle) -->
              <tr v-else-if="row.type === 'stream-row'"
                v-show="expandedStreams[row.parentKey]"
                style="background:var(--surface-2);">
                <td style="padding:8px 20px 8px 48px;font-size:13px;color:var(--ink);
                  position:sticky;left:0;background:var(--surface-2);z-index:5;border-right:1px solid var(--line);
                  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:280px;"
                  :title="row.label">
                  · {{ row.label }}
                </td>
                <td v-for="ym in studyMonths" :key="ym"
                  style="padding:4px 5px;border-right:1px solid var(--line);">
                  <input type="number"
                    :value="getCellValue(ym, row.key)"
                    :placeholder="getBudget(ym, row.key)"
                    @change="onCellChange(ym, row.key, $event.target.value)"
                    @focus="$event.target.select()"
                    :style="inputStyle(ym, row.key, false)"
                    @focus.capture="onFocus($event)"
                    @blur.capture="onBlur($event, ym, row.key, false)"
                  />
                </td>
              </tr>

              <!-- Stream sub-total row -->
              <tr v-else-if="row.type === 'stream-total'"
                v-show="expandedStreams[row.parentKey]"
                style="background:var(--blue-soft);">
                <td style="padding:8px 20px 8px 32px;font-size:14px;font-weight:700;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));
                  position:sticky;left:0;background:var(--blue-soft);z-index:5;
                  border-right:1px solid var(--line);border-top:1px solid var(--line);">
                  {{ row.label }}
                </td>
                <td v-for="ym in studyMonths" :key="ym"
                  style="padding:4px 5px;border-right:1px solid var(--line);border-top:1px solid var(--line);">
                  <input type="number"
                    :value="getCellValue(ym, row.key)"
                    :placeholder="getBudget(ym, row.key)"
                    @change="onCellChange(ym, row.key, $event.target.value)"
                    @focus="$event.target.select()"
                    :style="inputStyle(ym, row.key, true)"
                    @focus.capture="onFocus($event)"
                    @blur.capture="onBlur($event, ym, row.key, true)"
                  />
                </td>
              </tr>

              <!-- Regular data row -->
              <tr v-else-if="row.type === 'row'"
                :style="`background:${row.bold?'var(--blue-soft)':'var(--surface-2)'};`"
                onmouseover="this.style.background='var(--blue-soft)'" onmouseout="this.style.background=''">
                <td style="position:sticky;left:0;z-index:5;border-right:1px solid var(--line);
                  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:280px;"
                  :style="`padding:${row.bold?'10px':'8px'} 20px;
                    font-size:${row.bold?'15px':'14px'};font-weight:${row.bold?'700':'400'};
                    color:${row.bold?'var(--ink)':'var(--ink)'};
                    background:${row.bold?'var(--blue-soft)':'var(--surface-2)'};`"
                  :title="row.label">
                  {{ row.label }}
                </td>
                <td v-for="ym in studyMonths" :key="ym"
                  style="padding:4px 5px;border-right:1px solid var(--line);"
                  :style="row.bold?'border-top:1px solid var(--line);':''">
                  <input type="number"
                    :value="getCellValue(ym, row.key)"
                    :placeholder="getBudget(ym, row.key)"
                    @change="onCellChange(ym, row.key, $event.target.value)"
                    @focus="$event.target.select()"
                    :style="inputStyle(ym, row.key, row.bold)"
                    @focus.capture="onFocus($event)"
                    @blur.capture="onBlur($event, ym, row.key, row.bold)"
                  />
                </td>
              </tr>

              <!-- Spacer -->
              <tr v-else-if="row.type === 'spacer'" style="height:5px;background:var(--bg);">
                <td :colspan="1 + studyMonths.length"></td>
              </tr>

            </template>
          </tbody>
        </table>
      </div>

      <!-- ── STICKY BOTTOM SAVE BAR ── -->
      <div style="position:sticky;bottom:0;z-index:15;background:var(--surface-2);border-top:1px solid var(--line);
        padding:14px 24px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
        <button @click="saveAll" :disabled="saving || pendingCount === 0"
          :style="`padding:11px 32px;border-radius:8px;border:none;font-size:14px;font-weight:700;
            cursor:pointer;transition:all .2s;min-width:220px;
            background:${pendingCount>0?'#6d28d9':'var(--blue-soft)'};color:${pendingCount>0?'#fff':'var(--faint)'};`">
          <span v-if="saving">⏳ Saving…</span>
          <span v-else-if="pendingCount > 0">💾 Save {{ pendingCount }} Change{{ pendingCount !== 1 ? 's' : '' }}</span>
          <span v-else>✓ All Saved</span>
        </button>

        <span v-if="pendingCount > 0" style="font-size:12px;color:var(--amber-ink);display:flex;align-items:center;gap:6px;">
          <span style="width:8px;height:8px;border-radius:50%;background:#fbbf24;display:inline-block;"></span>
          {{ pendingCount }} unsaved change{{ pendingCount !== 1 ? 's' : '' }}
        </span>
        <span v-if="savedMsg" style="font-size:13px;color:var(--green-ink);">✓ {{ savedMsg }}</span>
        <span v-if="errorMsg" style="font-size:13px;color:var(--red-ink);">{{ errorMsg }}</span>

        <a :href="`/companies/${company.id}/financial-studies/${study.id}/variance`"
          style="margin-left:auto;display:flex;align-items:center;gap:6px;background:#1d4ed8;color:#fff;
            border-radius:8px;padding:10px 20px;font-size:13px;font-weight:600;text-decoration:none;">
          📊 View Actual vs Budget →
        </a>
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

function inputStyle(ym, lineKey, isBold) {
  const s = hasSaved(ym, lineKey)
  const d = isDirty(ym, lineKey)
  const border = d ? '#fbbf24' : s ? '#5b21b6' : '#1e3a5f'
  const bg     = s ? '#1a1a2e' : 'transparent'
  const color  = d ? '#fbbf24' : s ? '#c4b5fd' : isBold ? '#f1f5f9' : '#e2e8f0'
  return `width:100%;background:${bg};border:1px solid ${border};color:${color};
    padding:6px 8px;border-radius:6px;font-size:${isBold?'14px':'13px'};text-align:right;outline:none;
    box-sizing:border-box;font-family:monospace;font-weight:${isBold ? '700' : '500'};`
}

function onFocus(event) {
  event.target.style.borderColor = '#22d3ee'
  event.target.style.background  = '#0f2744'
  event.target.style.color       = '#ffffff'
}
function onBlur(event, ym, lineKey, isBold) {
  const s = hasSaved(ym, lineKey)
  const d = isDirty(ym, lineKey)
  event.target.style.borderColor = d ? '#fbbf24' : s ? '#5b21b6' : '#1e3a5f'
  event.target.style.background  = s ? '#1a1a2e' : 'transparent'
  event.target.style.color       = d ? '#fbbf24' : s ? '#c4b5fd' : isBold ? '#f1f5f9' : '#e2e8f0'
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
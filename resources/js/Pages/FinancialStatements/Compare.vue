<template>
  <Head :title="tx('Multi-Period View — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-statements`" class="backlink">{{ tx('← Back to Statements') }}</Link>
        <p class="eyebrow mt2">{{ tx('Financial Statements') }}</p>
        <h2>{{ tx('📊 Multi-Period Financial View') }}</h2>
        <p class="lead mb0">{{ company.name }}</p>
      </div>
    </div>

    <!-- the mode, the years and the view switches -->
    <div class="row cmp-bar">
      <div class="seg cmp-modes" role="group" :aria-label="tx('Mode')">
        <button v-for="m in modes" :key="m.key" type="button" class="btn sm" :class="{ 'btn-line': currentMode !== m.key }" :aria-pressed="String(currentMode === m.key)" @click="switchMode(m.key)">{{ tx(m.label) }}</button>
      </div>

      <template v-if="currentMode === 'monthly' || currentMode === 'yoy'">
        <select v-model="selectedYearA" class="sel" :aria-label="tx('Year')" @change="reloadData">
          <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
        </select>
        <template v-if="currentMode === 'yoy'">
          <span class="mute small">{{ tx('vs') }}</span>
          <select v-model="selectedYearB" class="sel" :aria-label="tx('Compare with')" @change="reloadData">
            <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
          </select>
        </template>
      </template>

      <button type="button" class="btn btn-line sm" @click="toggleAllSections">{{ allExpanded ? tx('Collapse All') : tx('Expand All') }}</button>

      <label v-if="currentMode !== 'yoy'" class="row gap2 cmp-switch-label">
        <span class="small">{{ tx('Common-Size %') }}</span>
        <input v-model="showCommonSize" type="checkbox" role="switch" class="cmp-switch" />
      </label>
      <label v-if="currentMode === 'yoy'" class="row gap2 cmp-switch-label">
        <span class="small">{{ tx('Show Δ%') }}</span>
        <input v-model="showPctChange" type="checkbox" role="switch" class="cmp-switch" />
      </label>
    </div>

    <!-- the statements -->
    <nav class="subtabs" :aria-label="tx('Statements')">
      <button v-for="tab in statementTabs" :key="tab.key" type="button" :class="{ on: activeTab === tab.key }" :aria-pressed="String(activeTab === tab.key)" @click="setTab(tab.key)">
        {{ tab.icon }} {{ tx(tab.label) }}
      </button>
    </nav>

    <div v-if="activeTab !== 'ratios' && !filteredRows.length" class="empty">{{ tx('No data available for the selected period and statement type.') }}</div>

    <!-- ── MONTHLY MODE ── -->
    <template v-else-if="currentMode === 'monthly' && activeTab !== 'ratios'">
      <div class="tw nomax cmp-table">
        <table>
          <thead>
            <tr>
              <th>{{ tx('Description') }}</th>
              <th v-for="col in columnsA" :key="col.label" class="num" :class="colTypeClass(col)">
                <div>{{ tx(col.label) }}</div>
                <div v-if="col.col_type === 'quarter'" class="cmp-sub">{{ tx('Quarterly') }}</div>
                <div v-if="col.col_type === 'ytd'" class="cmp-sub">{{ tx('Year-to-Date') }}</div>
              </th>
            </tr>
          </thead>
          <tbody>
            <template v-for="row in filteredRows" :key="row.key">
              <tr :class="row.is_computed ? 'sub' : 'cmp-sec'" @click="!row.is_computed && toggleSection(row.key)">
                <td class="name-cell">
                  <button v-if="!row.is_computed && (row.line_item_labels?.length ?? 0) > 0" type="button" class="cmp-toggle" :aria-expanded="String(expandedSections.has(row.key))" @click.stop="toggleSection(row.key)">
                    <span class="cmp-chev" :class="{ 'cmp-open': expandedSections.has(row.key) }" aria-hidden="true">›</span>{{ tx(row.label) }}<span class="mute small cmp-count">({{ row.line_item_labels.length }})</span>
                  </button>
                  <span v-else class="cmp-label"><span v-if="row.is_computed" class="badge cmp-auto">{{ tx('AUTO') }}</span>{{ tx(row.label) }}</span>
                </td>
                <td v-for="col in columnsA" :key="col.label" class="num" :class="colTypeClass(col)">
                  <div class="cmp-v" :class="totalClass(getVal(col, row.key), col, row)">{{ formatNum(getVal(col, row.key)) }}</div>
                  <div v-if="showCommonSize && getCommonBase(col, row.statement_type) !== 0" class="cmp-cs">{{ commonSizePct(col, row) }}%</div>
                </td>
              </tr>

              <template v-if="!row.is_computed && expandedSections.has(row.key)">
                <tr v-for="label in row.line_item_labels" :key="label" class="cmp-li">
                  <td class="name-cell"><span class="cmp-dot" aria-hidden="true"></span>{{ label }}</td>
                  <td v-for="col in columnsA" :key="col.label" class="num" :class="colTypeClass(col)">
                    <span class="cmp-lv" :class="lineClass(getLineItemVal(col, row.key, label))">{{ getLineItemVal(col, row.key, label) !== 0 ? formatNum(getLineItemVal(col, row.key, label)) : '—' }}</span>
                  </td>
                </tr>
              </template>
            </template>
          </tbody>
        </table>
      </div>

      <div class="chart-leg cmp-leg">
        <span><i class="sq cmp-k-m"></i>{{ tx('Monthly') }}</span>
        <span><i class="sq cmp-k-q"></i>{{ tx('Quarterly total') }}</span>
        <span><i class="sq cmp-k-y"></i>{{ tx('Year-to-Date') }}</span>
        <span class="mute">{{ tx('› Click a section row to expand/collapse sub-items') }}</span>
      </div>
    </template>

    <!-- ── YEAR-ON-YEAR MODE ── -->
    <template v-else-if="currentMode === 'yoy' && activeTab !== 'ratios'">

      <p v-if="yoyYtd?.months === 'none'" class="note">{{ tx('{yearA} and {yearB} have no month in common, so there is no year to date to compare.', { yearA: yearA, yearB: yearB }) }}</p>
      <div v-if="yoySummaryKpis.length" class="tiles">
        <div v-for="kpi in yoySummaryKpis" :key="kpi.label" class="tile">
          <span>{{ tx(kpi.label) }}</span>
          <b>{{ kpi.valueA }}</b>
          <span>{{ kpi.valueB }} <span v-if="kpi.valueB !== '—'" class="badge cmp-chg" :class="kpi.positive ? 'b-green' : 'b-red'">{{ tx('{v} {pct}% vs {yearB}', { v: kpi.positive ? '▲' : '▼', pct: kpi.pct, yearB: yearB }) }}</span></span>
        </div>
      </div>

      <div class="tw nomax cmp-table">
        <table>
          <thead>
            <tr>
              <th></th>
              <th v-for="monthNum in yoyMonths" :key="'yh'+monthNum" :colspan="showPctChange ? 3 : 2" class="tc cmp-month">{{ monthName(monthNum) }}</th>
              <th :colspan="showPctChange ? 3 : 2" class="tc cmp-month cmp-ytd">{{ ytdTitle }}</th>
            </tr>
            <tr>
              <th>{{ tx('Description') }}</th>
              <template v-for="monthNum in yoyMonths" :key="'mh'+monthNum">
                <th class="num cmp-month">{{ yearA }}</th>
                <th class="num cmp-b">{{ yearB }}</th>
                <th v-if="showPctChange" class="num cmp-d">Δ%</th>
              </template>
              <th class="num cmp-month cmp-ytd">{{ yearA }}</th>
              <th class="num cmp-b">{{ yearB }}</th>
              <th v-if="showPctChange" class="num cmp-d">Δ%</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="row in filteredRows" :key="row.key">
              <tr :class="row.is_computed ? 'sub' : 'cmp-sec'" @click="!row.is_computed && toggleSection(row.key)">
                <td class="name-cell">
                  <button v-if="!row.is_computed && (row.line_item_labels?.length ?? 0) > 0" type="button" class="cmp-toggle" :aria-expanded="String(expandedSections.has(row.key))" @click.stop="toggleSection(row.key)">
                    <span class="cmp-chev" :class="{ 'cmp-open': expandedSections.has(row.key) }" aria-hidden="true">›</span>{{ tx(row.label) }}<span class="mute small cmp-count">({{ row.line_item_labels.length }})</span>
                  </button>
                  <span v-else class="cmp-label"><span v-if="row.is_computed" class="badge cmp-auto">{{ tx('AUTO') }}</span>{{ tx(row.label) }}</span>
                </td>

                <template v-for="monthNum in yoyMonths" :key="'mv'+monthNum">
                  <td class="num cmp-month"><span class="cmp-v" :class="rowTotalClass(yoyGetVal(monthNum,'A',row.key), row)">{{ formatNum(yoyGetVal(monthNum, 'A', row.key)) }}</span></td>
                  <td class="num cmp-b"><span class="cmp-v">{{ formatNum(yoyGetVal(monthNum, 'B', row.key)) }}</span></td>
                  <td v-if="showPctChange" class="num">
                    <span v-if="hasMonthA(monthNum) && yoyGetVal(monthNum,'B',row.key) !== 0" class="small" :class="changePctColor(row.key, yoyPct(monthNum,row))">{{ yoyPct(monthNum,row) >= 0 ? '+' : '' }}{{ yoyPct(monthNum,row).toFixed(1) }}%</span>
                    <span v-else class="small mute">—</span>
                  </td>
                </template>

                <td class="num cmp-month cmp-ytd"><span class="cmp-v" :class="ytdClass(ytdVal('A',row.key))">{{ formatNum(ytdVal('A', row.key)) }}</span></td>
                <td class="num cmp-b"><span class="cmp-v">{{ formatNum(ytdVal('B', row.key)) }}</span></td>
                <td v-if="showPctChange" class="num">
                  <span v-if="hasYtdA && ytdVal('B',row.key) !== 0" class="small" :class="changePctColor(row.key, ytdPct(row))">{{ ytdPct(row) >= 0 ? '+' : '' }}{{ ytdPct(row).toFixed(1) }}%</span>
                  <span v-else class="small mute">—</span>
                </td>
              </tr>

              <template v-if="!row.is_computed && expandedSections.has(row.key)">
                <tr v-for="label in row.line_item_labels" :key="label" class="cmp-li">
                  <td class="name-cell"><span class="cmp-dot" aria-hidden="true"></span>{{ label }}</td>

                  <template v-for="monthNum in yoyMonths" :key="'sli'+monthNum">
                    <td class="num cmp-month"><span class="cmp-lv" :class="{ neg: yoyGetLineItemVal(monthNum,'A',row.key,label) < 0 }">{{ yoyGetLineItemVal(monthNum,'A',row.key,label) !== 0 ? formatNum(yoyGetLineItemVal(monthNum,'A',row.key,label)) : '—' }}</span></td>
                    <td class="num cmp-b"><span class="cmp-lv">{{ yoyGetLineItemVal(monthNum,'B',row.key,label) !== 0 ? formatNum(yoyGetLineItemVal(monthNum,'B',row.key,label)) : '—' }}</span></td>
                    <td v-if="showPctChange" class="num">
                      <span v-if="hasMonthA(monthNum) && yoyGetLineItemVal(monthNum,'B',row.key,label) !== 0" class="small" :class="changePctColor(row.key, yoyLinePct(monthNum,row,label))">{{ yoyLinePct(monthNum,row,label) >= 0 ? '+' : '' }}{{ yoyLinePct(monthNum,row,label).toFixed(1) }}%</span>
                      <span v-else class="small mute">—</span>
                    </td>
                  </template>

                  <td class="num cmp-month cmp-ytd"><span class="cmp-lv" :class="{ neg: ytdLineItemVal('A',row.key,label) < 0 }">{{ ytdLineItemVal('A',row.key,label) !== 0 ? formatNum(ytdLineItemVal('A',row.key,label)) : '—' }}</span></td>
                  <td class="num cmp-b"><span class="cmp-lv">{{ ytdLineItemVal('B',row.key,label) !== 0 ? formatNum(ytdLineItemVal('B',row.key,label)) : '—' }}</span></td>
                  <td v-if="showPctChange" class="num">
                    <span v-if="hasYtdA && ytdLineItemVal('B',row.key,label) !== 0" class="small" :class="changePctColor(row.key, ytdLinePct(row,label))">{{ ytdLinePct(row,label) >= 0 ? '+' : '' }}{{ ytdLinePct(row,label).toFixed(1) }}%</span>
                    <span v-else class="small mute">—</span>
                  </td>
                </tr>
              </template>
            </template>
          </tbody>
        </table>
      </div>

      <div class="chart-leg cmp-leg">
        <span><i class="sq cmp-k-m"></i><b>{{ yearA }}</b>{{ tx('(current)') }}</span>
        <span><i class="sq cmp-k-b"></i>{{ tx('{yearB} (comparison)', { yearB: yearB }) }}</span>
        <span v-if="showPctChange"><i class="sq cmp-k-d"></i>{{ tx('% Change') }}</span>
        <span><span class="pos">{{ tx('▲ green') }}</span> {{ tx('= improvement ·') }} <span class="neg">{{ tx('▼ red') }}</span> {{ tx('= decline') }}</span>
      </div>
    </template>

    <!-- ── CUSTOM MODE (with chosen periods) ── -->
    <template v-else-if="currentMode === 'custom' && customColumns.length > 0 && activeTab !== 'ratios'">
      <div class="row cmp-custom-head">
        <p class="mb0">{{ tx('Comparing') }} <strong>{{ customColumns.length }}</strong> {{ tx('selected period(s)') }}</p>
        <Link :href="`/companies/${company.id}/financial-statements`" class="btn btn-line sm">{{ tx('Change periods') }}</Link>
      </div>
      <div class="tw nomax cmp-table">
        <table>
          <thead>
            <tr>
              <th>{{ tx('Description') }}</th>
              <th v-for="col in customColumns" :key="col.id || col.label" class="num">{{ tx(col.label) }}</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="row in filteredRows" :key="row.key">
              <tr :class="row.is_computed ? 'sub' : 'cmp-sec'" @click="!row.is_computed && toggleSection(row.key)">
                <td class="name-cell">
                  <button v-if="!row.is_computed && (row.line_item_labels?.length ?? 0) > 0" type="button" class="cmp-toggle" :aria-expanded="String(expandedSections.has(row.key))" @click.stop="toggleSection(row.key)">
                    <span class="cmp-chev" :class="{ 'cmp-open': expandedSections.has(row.key) }" aria-hidden="true">›</span>{{ tx(row.label) }}<span class="mute small cmp-count">({{ row.line_item_labels.length }})</span>
                  </button>
                  <span v-else class="cmp-label"><span v-if="row.is_computed" class="badge cmp-auto">{{ tx('AUTO') }}</span>{{ tx(row.label) }}</span>
                </td>
                <td v-for="col in customColumns" :key="col.id || col.label" class="num">
                  <div class="cmp-v" :class="rowTotalClass(getVal(col, row.key), row)">{{ formatNum(getVal(col, row.key)) }}</div>
                  <div v-if="showCommonSize && getCommonBase(col, row.statement_type) !== 0" class="cmp-cs">{{ commonSizePct(col, row) }}%</div>
                </td>
              </tr>

              <template v-if="!row.is_computed && expandedSections.has(row.key)">
                <tr v-for="label in row.line_item_labels" :key="label" class="cmp-li">
                  <td class="name-cell"><span class="cmp-dot" aria-hidden="true"></span>{{ label }}</td>
                  <td v-for="col in customColumns" :key="col.id || col.label" class="num">
                    <span class="cmp-lv" :class="lineClass(getLineItemVal(col, row.key, label))">{{ getLineItemVal(col, row.key, label) !== 0 ? formatNum(getLineItemVal(col, row.key, label)) : '—' }}</span>
                  </td>
                </tr>
              </template>
            </template>
          </tbody>
        </table>
      </div>

      <div class="chart-leg cmp-leg">
        <span><i class="sq cmp-k-c"></i>{{ tx('Custom periods') }}</span>
        <span class="mute">{{ tx('› Click a section row to expand/collapse line items') }}</span>
        <Link :href="`/companies/${company.id}/financial-statements`">{{ tx('← Back to Statements') }}</Link>
      </div>
    </template>

    <!-- ── RATIOS (monthly and custom) ── -->
    <template v-else-if="activeTab === 'ratios' && (currentMode === 'monthly' || currentMode === 'custom')">
      <div class="note info">
        <strong>{{ tx('📐 Ratio Analysis — Computed from Statement Totals') }}</strong>
        <p class="mb0 mt1 small">{{ tx('Ratios are derived from the P&L and Balance Sheet figures in each period column. Color thresholds are indicative benchmarks.') }}</p>
      </div>

      <div v-for="group in ratioGroups" :key="group.key" class="tw nomax cmp-ratio">
        <table>
          <thead>
            <tr>
              <th :class="groupColorClass(group.color, 'header')">{{ tx(group.label) }}</th>
              <th v-for="col in ratioColumns" :key="col.label ?? col.id" class="num" :class="colTypeClass(col)">{{ tx(col.label) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="ratio in group.ratios" :key="ratio.key">
              <td class="name-cell">
                <span class="badge cmp-fmt" :class="groupColorClass(group.color, 'badge')">{{ ratio.format === 'pct' ? '%' : ratio.format === 'x' ? '×' : ratio.format === 'days' ? tx('d') : '#' }}</span>
                {{ tx(ratio.label) }}
                <span class="mute small">({{ ratio.higherBetter ? tx('↑ better') : tx('↓ better') }})</span>
              </td>
              <td v-for="col in ratioColumns" :key="col.label ?? col.id" class="num" :class="colTypeClass(col)">
                <span class="num" :class="ratioColor(calcRatio(ratio.fn, col), ratio.higherBetter, ratio.format)">{{ formatRatioVal(calcRatio(ratio.fn, col), ratio.format) }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="chart-leg cmp-leg">
        <span><i class="sq cmp-k-good"></i>{{ tx('Strong') }}</span>
        <span><i class="sq cmp-k-mid"></i>{{ tx('Moderate') }}</span>
        <span><i class="sq cmp-k-bad"></i>{{ tx('Weak') }}</span>
        <span><span class="mute">—</span> {{ tx('Insufficient data for this period') }}</span>
        <span class="mute cmp-leg-note"><em>{{ tx('Ratios requiring Balance Sheet data (liquidity, leverage) will show — for periods without BS entries.') }}</em></span>
      </div>
    </template>

    <!-- ── RATIOS — not in year against year ── -->
    <div v-else-if="activeTab === 'ratios' && currentMode === 'yoy'" class="empty">
      <strong>{{ tx('📐 Ratio Analysis') }}</strong>
      <p class="mute small mb0">{{ tx('Switch to') }} <strong>{{ tx('Monthly') }}</strong> {{ tx('or') }} <strong>{{ tx('Custom') }}</strong> {{ tx('mode to view ratio trends across periods.') }}</p>
    </div>

    <!-- ── CUSTOM MODE with no periods ── -->
    <div v-else-if="currentMode === 'custom'" class="empty">
      <strong>{{ tx('Custom Period Comparison') }}</strong>
      <p class="mute small mb0">{{ tx('Go back to the statements list, tick the checkboxes on the periods you want, then click "Compare".') }}</p>
      <Link :href="`/companies/${company.id}/financial-statements`" class="btn">{{ tx('← Back to Statements') }}</Link>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:        Object,
  mode:           String,
  rows:           Array,
  columns:        { type: Array, default: () => [] },
  columnsA:       { type: Array, default: () => [] },
  columnsB:       { type: Array, default: () => [] },
  yearA:          Number,
  yearB:          Number,
  availableYears: { type: Array, default: () => [] },
  // the year to date of the months both years have: { a, b, months: 'all' | 'some' | 'none' }, null with one year only
  yoyYtd:         { type: Object, default: null },
})

// ── State ──
const currentMode     = ref(props.mode ?? 'monthly')
const selectedYearA   = ref(props.yearA ?? props.availableYears?.[props.availableYears.length - 1])
const selectedYearB   = ref(props.yearB ?? props.availableYears?.[props.availableYears.length - 2] ?? props.availableYears?.[0])
const activeTab       = ref('income')
const showCommonSize  = ref(false)
const showPctChange   = ref(true)

// Sections start collapsed (only computed/total rows visible by default)
const expandedSections = ref(new Set())

const modes = [
  { key: 'monthly', label: tx('📅 Monthly') },
  { key: 'yoy',     label: tx('🔁 Year vs Year') },
  { key: 'custom',  label: tx('⚙️ Custom') },
]
const statementTabs = [
  { key: 'income',        label: tx('Income Statement'), icon: '📊' },
  { key: 'balance_sheet', label: tx('Balance Sheet'),    icon: '⚖️' },
  { key: 'cashflow',      label: tx('Cash Flow'),        icon: '💧' },
  { key: 'ratios',        label: tx('Ratio Analysis'),   icon: '📐' },
]

const filteredRows = computed(() => {
  if (activeTab.value === 'ratios') return []  // ratios tab uses its own template
  return (props.rows ?? []).filter(r => r.statement_type === activeTab.value)
})

// In custom mode, columns to display (from compare?mode=custom&ids[]=...)
const customColumns = computed(() => props.columnsA?.length ? props.columnsA : (props.columns ?? []))

// ── Expand / Collapse ──
function toggleSection(key) {
  const s = new Set(expandedSections.value)
  s.has(key) ? s.delete(key) : s.add(key)
  expandedSections.value = s
}

const allExpanded = computed(() => {
  const expandable = filteredRows.value.filter(r => !r.is_computed && (r.line_item_labels?.length ?? 0) > 0)
  return expandable.length > 0 && expandable.every(r => expandedSections.value.has(r.key))
})

function toggleAllSections() {
  const expandable = filteredRows.value.filter(r => !r.is_computed && (r.line_item_labels?.length ?? 0) > 0)
  if (allExpanded.value) {
    expandedSections.value = new Set()
  } else {
    expandedSections.value = new Set(expandable.map(r => r.key))
  }
}

// Reset expanded state when changing tabs
function setTab(key) {
  activeTab.value = key
  expandedSections.value = new Set()
}

// ── Navigation ──
function switchMode(m) {
  currentMode.value = m
  expandedSections.value = new Set()
  if (m === 'custom') return
  reloadData()
}

function reloadData() {
  const params = new URLSearchParams({ mode: currentMode.value })
  if (selectedYearA.value) params.set('year_a', selectedYearA.value)
  if (currentMode.value === 'yoy' && selectedYearB.value) params.set('year_b', selectedYearB.value)
  router.visit(
    `/companies/${props.company.id}/financial-statements/compare?${params.toString()}`,
    { preserveState: false, preserveScroll: true }
  )
}

// ── Monthly value helpers ──
function getVal(col, key) {
  return col?.totals?.[key] ?? 0
}

function getLineItemVal(col, sectionKey, label) {
  return col?.line_items?.[sectionKey]?.[label] ?? 0
}

function getCommonBase(col, type) {
  if (type === 'income')        return col?.totals?.['sales_revenue'] ?? 0
  if (type === 'balance_sheet') return col?.totals?.['total_assets']  ?? 0
  return 0
}

function commonSizePct(col, row) {
  const base = getCommonBase(col, row.statement_type)
  if (base === 0) return '—'
  return ((getVal(col, row.key) / base) * 100).toFixed(1)
}

// ── YoY helpers ──
// the months a statement covers: 1 for January, '1-3' for a quarter. Only statements of the same months are compared
function periodKey(col) {
  return col.month_to && col.month_to !== col.month_num ? `${col.month_num}-${col.month_to}` : col.month_num
}
const yoyMapA = computed(() => {
  const m = {}
  ;(props.columnsA ?? []).filter(c => c.col_type === 'month').forEach(c => { m[periodKey(c)] = c })
  return m
})
const yoyMapB = computed(() => {
  const m = {}
  ;(props.columnsB ?? []).filter(c => c.col_type === 'month').forEach(c => { m[periodKey(c)] = c })
  return m
})
const ytdColA = computed(() => (props.yoyYtd ? props.yoyYtd.a : (props.columnsA ?? []).find(c => c.col_type === 'ytd')))
const ytdColB = computed(() => (props.yoyYtd ? props.yoyYtd.b : (props.columnsB ?? []).find(c => c.col_type === 'ytd')))
const ytdTitle = computed(() => ({ some: tx('YTD (same months)'), none: 'YTD' })[props.yoyYtd?.months] ?? tx('Full YTD'))

const yoyMonths = computed(() => {
  const keys = new Set([...Object.keys(yoyMapA.value), ...Object.keys(yoyMapB.value)])
  const months = (key) => key.split('-').map(Number)
  const order = (key) => months(key)[0] * 100 + months(key).at(-1)   // by the first month, then by the last
  return [...keys].sort((a, b) => order(a) - order(b)).map(key => (key.includes('-') ? key : Number(key)))
})

function yoyGetVal(monthNum, year, key) {
  const map = year === 'A' ? yoyMapA.value : yoyMapB.value
  return map[monthNum]?.totals?.[key] ?? 0
}

function yoyGetLineItemVal(monthNum, year, sectionKey, label) {
  const map = year === 'A' ? yoyMapA.value : yoyMapB.value
  return map[monthNum]?.line_items?.[sectionKey]?.[label] ?? 0
}

function yoyPct(monthNum, row) {
  return pctChange(yoyGetVal(monthNum, 'B', row.key), yoyGetVal(monthNum, 'A', row.key))
}

function ytdVal(year, key) {
  const col = year === 'A' ? ytdColA.value : ytdColB.value
  return col?.totals?.[key] ?? 0
}

function ytdLineItemVal(year, sectionKey, label) {
  const col = year === 'A' ? ytdColA.value : ytdColB.value
  return col?.line_items?.[sectionKey]?.[label] ?? 0
}

function ytdPct(row) {
  return pctChange(ytdVal('B', row.key), ytdVal('A', row.key))
}

// the change of a line item, for a month and for the year to date
function yoyLinePct(monthNum, row, label) {
  return pctChange(yoyGetLineItemVal(monthNum, 'B', row.key, label), yoyGetLineItemVal(monthNum, 'A', row.key, label))
}

function ytdLinePct(row, label) {
  return pctChange(ytdLineItemVal('B', row.key, label), ytdLineItemVal('A', row.key, label))
}

// a change needs a statement of the current year: a month it has not reached, or years with no
// year to date to compare, show no change instead of -100%
function hasMonthA(monthNum) {
  return Boolean(yoyMapA.value[monthNum])
}
const hasYtdA = computed(() => Boolean(ytdColA.value))

// Expense-aware color logic — keys where an increase is bad (costs / liabilities / credit risk)
const expenseKeys = [
  'cogs', 'marketing_expenses', 'ga_expenses', 'depreciation', 'taxes',
  'funding_loans', 'lease_rent_liabilities', 'lt_bank_loans',
  'other_lt_liabilities', 'other_creditors', 'total_liabilities',
  'portfolio_non_performing', 'ecl_reserve',
]

function changePctColor(key, val) {
  const isExpense = expenseKeys.includes(key)
  const good = isExpense ? val <= 0 : val >= 0
  return good ? 'pos' : 'neg'
}

// ── The colours of the figures, as ZAVERO classes ──
// the tone of a quarter or a year-to-date column
function colTypeClass(col) {
  return col?.col_type === 'quarter' ? 'cmp-q' : col?.col_type === 'ytd' ? 'cmp-ytd' : ''
}
// a section total in the monthly table: red below zero, then the tone of its column, then blue for a computed one
function totalClass(value, col, row) {
  if (value < 0) return 'neg'
  if (col?.col_type === 'ytd') return 'cmp-ytd-v'
  if (col?.col_type === 'quarter') return 'cmp-q-v'
  return row.is_computed ? 'st-auto' : ''
}
// a section total with no column tone (year against year, custom periods): red below zero, blue for a computed one
function rowTotalClass(value, row) {
  if (value < 0) return 'neg'
  return row.is_computed ? 'st-auto' : ''
}
// a year-to-date total of year A: red below zero, green otherwise
function ytdClass(value) {
  return value < 0 ? 'neg' : 'cmp-ytd-v'
}
// a line item: red below zero, faint for nothing
function lineClass(value) {
  if (value < 0) return 'neg'
  return value === 0 ? 'mute' : ''
}

// KPI summary cards
const yoySummaryKpis = computed(() => {
  return [
    { key: 'sales_revenue', label: tx('Revenue') },
    { key: 'gross_profit',  label: tx('Gross Profit') },
    { key: 'ebitda',        label: tx('EBITDA') },
    { key: 'net_profit',    label: tx('Net Profit') },
  ].map(k => {
    const va = ytdVal('A', k.key)
    const vb = ytdVal('B', k.key)
    const p  = pctChange(vb, va)
    return { label: k.label + ' YTD', valueA: formatNum(va), valueB: vb ? formatNum(vb) : '—', pct: Math.abs(p).toFixed(1), positive: p >= 0 }
  }).filter(k => k.valueA !== '—')
})


// ── Ratio Analysis — NBFS sector ──
const ratioGroups = [
  {
    key: 'profitability',
    label: tx('Profitability'),
    color: 'blue',
    ratios: [
      { key: 'gross_margin_pct',  label: tx('Gross Profit Margin'),   format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.gross_profit, t.sales_revenue) * 100 },
      { key: 'ebitda_margin_pct', label: tx('EBITDA Margin'),         format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.ebitda, t.sales_revenue) * 100 },
      { key: 'net_margin_pct',    label: tx('Net Profit Margin'),     format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.net_profit, t.sales_revenue) * 100 },
      { key: 'roa',               label: tx('Return on Assets (ROA)'),format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.net_profit, t.total_assets) * 100 },
      { key: 'roe',               label: tx('Return on Equity (ROE)'),format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.net_profit, t.total_equity) * 100 },
    ],
  },
  {
    key: 'portfolio',
    label: tx('Portfolio Quality'),
    color: 'emerald',
    ratios: [
      { key: 'portfolio_yield',   label: tx('Portfolio Yield %'),           format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.sales_revenue, (t.portfolio_performing ?? 0) + (t.portfolio_non_performing ?? 0)) * 100 },
      { key: 'nim',               label: tx('Net Interest Margin (NIM) %'), format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.gross_profit, (t.portfolio_performing ?? 0) + (t.portfolio_non_performing ?? 0)) * 100 },
      { key: 'funding_cost_ratio',label: tx('Funding Cost / Revenue %'),    format: 'pct', higherBetter: false,
        fn: t => safeDiv(Math.abs(t.finance_income_expense ?? 0), t.sales_revenue) * 100 },
      { key: 'ecl_coverage',      label: tx('ECL Reserve Coverage %'),      format: 'pct', higherBetter: false,
        fn: t => safeDiv(t.ecl_reserve ?? 0, (t.portfolio_performing ?? 0) + (t.portfolio_non_performing ?? 0)) * 100 },
      { key: 'portfolio_to_equity',label: tx('Portfolio-to-Equity'),        format: 'x',   higherBetter: false,
        fn: t => safeDiv((t.portfolio_performing ?? 0) + (t.portfolio_non_performing ?? 0), t.total_equity) },
      { key: 'funding_ratio',     label: tx('Funding Loans / Portfolio %'), format: 'pct', higherBetter: false,
        fn: t => safeDiv(t.funding_loans ?? 0, (t.portfolio_performing ?? 0) + (t.portfolio_non_performing ?? 0)) * 100 },
    ],
  },
  {
    key: 'efficiency',
    label: tx('Efficiency'),
    color: 'orange',
    ratios: [
      { key: 'cost_income_ratio', label: tx('Cost-to-Income Ratio %'),   format: 'pct', higherBetter: false,
        fn: t => safeDiv((t.marketing_expenses ?? 0) + (t.ga_expenses ?? 0) + (t.depreciation ?? 0), t.sales_revenue) * 100 },
      { key: 'opex_ratio',        label: tx('OpEx / Revenue %'),          format: 'pct', higherBetter: false,
        fn: t => safeDiv((t.marketing_expenses ?? 0) + (t.ga_expenses ?? 0), t.sales_revenue) * 100 },
      { key: 'dep_revenue_ratio', label: tx('Depreciation / Revenue %'),  format: 'pct', higherBetter: false,
        fn: t => safeDiv(t.depreciation ?? 0, t.sales_revenue) * 100 },
    ],
  },
  {
    key: 'liquidity',
    label: tx('Liquidity'),
    color: 'purple',
    ratios: [
      { key: 'cash_to_st_liab',    label: tx('Cash / Short-Term Liabilities'), format: 'x',   higherBetter: true,
        fn: t => safeDiv(t.cash_banks ?? 0, t.other_creditors ?? 0) },
      { key: 'liquid_assets_ratio',label: tx('Liquid Assets / Total Assets %'),format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.cash_banks ?? 0, t.total_assets) * 100 },
    ],
  },
  {
    key: 'leverage',
    label: tx('Leverage & Capital'),
    color: 'red',
    ratios: [
      { key: 'debt_to_equity',    label: tx('Debt-to-Equity'),                 format: 'x',   higherBetter: false,
        fn: t => safeDiv(t.total_liabilities, t.total_equity) },
      { key: 'equity_ratio',      label: tx('Equity Ratio %'),                 format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.total_equity, t.total_assets) * 100 },
      { key: 'interest_coverage', label: tx('Interest Coverage'),              format: 'x',   higherBetter: true,
        fn: t => safeDiv(t.ebit ?? 0, Math.abs(t.finance_income_expense ?? 0)) },
      { key: 'capital_adequacy',  label: tx('Capital Adequacy (Equity/Portfolio) %'), format: 'pct', higherBetter: true,
        fn: t => safeDiv(t.total_equity ?? 0, (t.portfolio_performing ?? 0) + (t.portfolio_non_performing ?? 0)) * 100 },
    ],
  },
]
function safeDiv(num, den) {
  if (!den || den === 0) return null
  return num / den
}

function calcRatio(fn, col) {
  if (!col?.totals) return null
  return fn(col.totals)
}

function formatRatioVal(val, fmt) {
  if (val === null || val === undefined || isNaN(val) || !isFinite(val)) return '—'
  if (fmt === 'pct')  return val.toFixed(1) + '%'
  if (fmt === 'x')    return val.toFixed(2) + 'x'
  if (fmt === 'days') return Math.round(val) + 'd'
  if (fmt === 'num')  return formatNum(val)
  return val.toFixed(2)
}

// the colour of a ratio as a ZAVERO class: strong (pos), moderate (t-amber), weak (neg), no data (mute), plain ('')
function ratioColor(val, higherBetter, fmt) {
  if (val === null || val === undefined || isNaN(val) || !isFinite(val)) return 'mute'
  const n = parseFloat(val)
  if (fmt === 'num') return ''
  if (fmt === 'pct') {
    if (higherBetter) return n >= 15 ? 'pos' : n >= 6  ? 't-amber' : 'neg'
    // lower is better (costs, ratios): NBFS benchmarks — cost-to-income <50%, funding cost <40%
    return n <= 40 ? 'pos' : n <= 60 ? 't-amber' : 'neg'
  }
  if (fmt === 'x') {
    if (higherBetter) return n >= 1.5 ? 'pos' : n >= 0.8 ? 't-amber' : 'neg'
    // lower is better: portfolio-to-equity <5x good, debt-to-equity <4x good
    return n <= 4 ? 'pos' : n <= 7 ? 't-amber' : 'neg'
  }
  return ''
}

// the tone of a ratio group (its head and its format badges); the same tone for every part
function groupColorClass(color, type) {
  const map = { blue: 'tone-blue', emerald: 'tone-green', orange: 'tone-amber', purple: 'tone-violet', red: 'tone-red' }
  return ['header', 'badge', 'label'].includes(type) ? (map[color] ?? '') : ''
}

// Which columns to use for ratio tab (same logic as monthly/custom table)
const ratioColumns = computed(() => {
  if (currentMode.value === 'custom') return customColumns.value
  return props.columnsA ?? []
})

// ── Utilities ──
function pctChange(base, curr) {
  if (base === 0) return 0
  return ((curr - base) / Math.abs(base)) * 100
}

// 1 → Jan, '1-3' → Jan–Mar
function monthName(key) {
  return String(key).split('-').map(num => new Date(2000, num - 1, 1).toLocaleDateString('en-US', { month: 'short' })).join('–')
}

function formatNum(val) {
  if (val === null || val === undefined || val === 0) return '—'
  return parseFloat(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
.cmp-bar {
  margin-bottom: var(--s4);
}

/* a year select sizes to its text: room for the chevron */
.cmp-bar .sel {
  min-width: 96px;
}

.cmp-switch-label {
  cursor: pointer;
}

/* a ZAVERO switch: a checkbox drawn as a sliding switch */
.cmp-switch {
  position: relative;
  width: 38px;
  height: 22px;
  margin: 0;
  border-radius: 999px;
  background: var(--surface-3);
  box-shadow: inset 0 0 0 1.5px var(--line-2);
  cursor: pointer;
  appearance: none;
}

.cmp-switch::after {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--card);
  box-shadow: 0 1px 3px color-mix(in srgb, var(--ink) 25%, transparent);
  content: "";
  transition: transform .15s;
}

.cmp-switch:checked {
  background: var(--sec-btn);
  box-shadow: none;
}

.cmp-switch:checked::after {
  transform: translateX(16px);
}

.cmp-switch:focus-visible {
  outline: 2px solid var(--sec);
  outline-offset: 2px;
}

/* the quarter and year-to-date columns, each in its tone */
.cmp-table th.cmp-q,
.cmp-table td.cmp-q,
.cmp-ratio th.cmp-q,
.cmp-ratio td.cmp-q {
  border-inline-start: 1px solid color-mix(in srgb, var(--k4) 30%, var(--line));
  background: color-mix(in srgb, var(--k4) 7%, var(--row-bg, var(--card)));
}

.cmp-table th.cmp-ytd,
.cmp-table td.cmp-ytd,
.cmp-ratio th.cmp-ytd,
.cmp-ratio td.cmp-ytd {
  border-inline-start: 1px solid color-mix(in srgb, var(--k3) 30%, var(--line));
  background: color-mix(in srgb, var(--k3) 7%, var(--row-bg, var(--card)));
}

.cmp-sub {
  font-size: 11px;
  font-weight: 500;
  text-transform: none;
}

.cmp-q-v { color: color-mix(in srgb, var(--k4) 75%, var(--ink)); }
.cmp-ytd-v { color: color-mix(in srgb, var(--k3) 75%, var(--ink)); }
.st-auto { color: var(--blue-ink); }

/* a sub-total row's own colour would hide the sign and the tones of its figures */
.cmp-table tr.sub .neg { color: var(--neg); }
.cmp-table tr.sub .st-auto { color: var(--blue-ink); }
.cmp-table tr.sub .cmp-q-v { color: color-mix(in srgb, var(--k4) 75%, var(--ink)); }
.cmp-table tr.sub .cmp-ytd-v { color: color-mix(in srgb, var(--k3) 75%, var(--ink)); }

.cmp-v {
  font-weight: 700;
}

.cmp-cs {
  margin-top: 2px;
  color: var(--mute);
  font-size: 11.5px;
}

/* a section: its label folds its line items */
.cmp-sec {
  cursor: pointer;
}

.cmp-toggle,
.cmp-label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 700;
}

.cmp-toggle {
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--ink);
  font: inherit;
  font-weight: 700;
  cursor: pointer;
}

.cmp-chev {
  display: inline-block;
  width: 12px;
  color: var(--mute);
  font-size: 16px;
  line-height: 1;
  transition: transform .15s;
}

.cmp-chev.cmp-open {
  transform: rotate(90deg);
}

.cmp-label {
  padding-inline-start: 18px;
}

.cmp-count {
  font-weight: 400;
}

.cmp-auto {
  height: 18px;
  padding: 0 6px;
  font-size: 10.5px;
}

.cmp-li td {
  font-size: 12.5px;
}

.cmp-li td:first-child {
  padding-inline-start: 40px;
}

.cmp-dot {
  display: inline-block;
  width: 4px;
  height: 4px;
  margin-inline-end: 8px;
  border-radius: 50%;
  background: var(--faint);
  vertical-align: middle;
}

/* year against year: the earlier year steps back */
.cmp-month {
  border-inline-start: 1px solid var(--line);
}

.cmp-b,
.cmp-b .cmp-v,
.cmp-b .cmp-lv {
  color: var(--mute);
  font-weight: 600;
}

.cmp-chg {
  margin-inline-start: 6px;
}

.cmp-custom-head {
  justify-content: space-between;
  margin-bottom: var(--s3);
}

/* the ratio tables: the group head and the format badges in the tone of the group */
.cmp-ratio {
  margin-bottom: var(--s4);
}

.cmp-ratio th:first-child {
  color: color-mix(in srgb, var(--tone, var(--faint)) 55%, var(--ink));
  letter-spacing: .04em;
  text-transform: uppercase;
}

.cmp-fmt {
  min-width: 22px;
  height: 18px;
  margin-inline-end: 6px;
  padding: 0 5px;
  background: color-mix(in srgb, var(--tone, var(--faint)) 16%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--faint)) 55%, var(--ink));
  font-family: ui-monospace, monospace;
  font-size: 11px;
}

/* the legends */
.cmp-leg {
  margin: var(--s3) 0 var(--s4);
}

/* a long legend note wraps (the legend items do not) */
.cmp-leg-note {
  margin-inline-start: auto;
  white-space: normal;
}

.cmp-k-m { color: var(--k1); }
.cmp-k-q { color: var(--k4); }
.cmp-k-y { color: var(--k3); }
.cmp-k-b { color: var(--faint); }
.cmp-k-d { color: var(--k4); }
.cmp-k-c { color: var(--k4); }
.cmp-k-good { color: var(--pos); }
.cmp-k-mid { color: var(--amber); }
.cmp-k-bad { color: var(--neg); }
</style>

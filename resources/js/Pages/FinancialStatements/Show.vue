<template>
  <Head :title="`Financial Analysis — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen bg-[#0c203d] text-white">

      <!-- HEADER -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <Link :href="`/companies/${company.id}/financial-statements`"
            class="flex items-center gap-2 text-sm text-gray-400 hover:text-white transition-colors mb-3 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Statements
          </Link>
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <h1 class="text-2xl font-bold text-white">📊 Financial Analysis</h1>
              <p class="text-gray-400 text-sm mt-0.5">
                {{ company.name }} ·
                <span class="text-white">{{ formatDate(statement.period_from) }}</span>
                <span class="text-gray-600 mx-1">→</span>
                <span class="text-white">{{ formatDate(statement.period_to) }}</span>
                <span class="ml-2 text-xs px-2 py-0.5 rounded-full font-semibold"
                  :class="statement.status === 'final' ? 'bg-green-900 text-green-400' : 'bg-yellow-900 text-yellow-400'">
                  {{ statement.status === 'final' ? '✓ Final' : '✏ Draft' }}
                </span>
              </p>
            </div>
            <div class="flex items-center gap-2">
              <!-- Cash Forecast button -->
              <Link :href="`/companies/${company.id}/financial-statements/${statement.id}/cash-forecast`"
                class="flex items-center gap-2 bg-cyan-700 hover:bg-cyan-600 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                💧 Cash Forecast
              </Link>
              <Link :href="`/companies/${company.id}/financial-statements/${statement.id}/edit`"
                class="flex items-center gap-2 bg-[#0C1829] hover:bg-gray-700 text-gray-300 hover:text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                Edit
              </Link>
              <a :href="`/companies/${company.id}/financial-statements/${statement.id}/export`"
                class="flex items-center gap-2 bg-emerald-700 hover:bg-emerald-600 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Export Excel
              </a>
            </div>
          </div>
        </div>

        <!-- Tabs -->
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div class="flex gap-1 border-b border-[#1490A8] -mb-[1px]">
            <button v-for="tab in viewTabs" :key="tab.key"
              @click="activeTab = tab.key"
              :class="[
                'px-5 py-2.5 text-sm font-medium rounded-t-lg border-b-2 transition-colors',
                activeTab === tab.key
                  ? 'border-blue-500 text-blue-400 bg-blue-950/20'
                  : 'border-transparent text-gray-400 hover:text-white'
              ]">
              {{ tab.icon }} {{ tab.label }}
            </button>
          </div>
        </div>
      </div>

      <!-- CONTENT -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <!-- Balance sheet alert -->
        <div v-if="bsBalance && activeTab === 'balance_sheet'" :class="[
          'flex items-center gap-3 px-4 py-3 rounded-lg mb-6 text-sm',
          bsBalance.balanced
            ? 'bg-green-900/40 border border-green-700 text-green-300'
            : 'bg-red-900/40 border border-red-700 text-red-300'
        ]">
          <span>{{ bsBalance.balanced ? '✅' : '⚠️' }}</span>
          <span v-if="bsBalance.balanced">Balance sheet is balanced — Total Assets = Total Liabilities & Equity</span>
          <span v-else>
            Out of balance by <strong>{{ formatNum(bsBalance.difference) }} {{ statement.currency }}</strong>.
            Total Assets must equal Total Liabilities + Equity.
          </span>
        </div>

        <!-- Common-size toggle -->
        <div class="flex items-center justify-between mb-4"
          v-if="activeTab === 'income' || activeTab === 'balance_sheet'">
          <p class="text-xs text-gray-500">
            <span v-if="activeTab === 'income'">% column = each line as % of Sales Revenue</span>
            <span v-else>% column = each section as % of Total Assets</span>
          </p>
          <label class="flex items-center gap-2 cursor-pointer select-none">
            <span class="text-xs text-gray-400">Show Common-Size %</span>
            <div @click="showCommonSize = !showCommonSize"
              :class="showCommonSize ? 'bg-blue-600' : 'bg-gray-700'"
              class="relative w-10 h-5 rounded-full transition-colors cursor-pointer">
              <div :class="showCommonSize ? 'translate-x-5' : 'translate-x-0.5'"
                class="absolute top-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform"></div>
            </div>
          </label>
        </div>

        <!-- ── INCOME STATEMENT ── -->
        <div v-if="activeTab === 'income'">
          <div v-if="!sections.income || !sections.income.length"
            class="text-center py-16 text-gray-500 bg-[#0C1829] rounded-xl border border-[#1490A8]">
            No income statement data entered yet.
          </div>
          <div v-else class="bg-[#0C1829] rounded-xl border border-[#1490A8] overflow-hidden">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8] bg-[#0C1829]/60">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Description</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">
                    Amount ({{ statement.currency }})
                  </th>
                  <th v-if="showCommonSize"
                    class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-4 py-3 w-20">%</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="sec in sections.income" :key="sec.section_key">
                  <!-- Section row -->
                  <tr :class="sec.is_computed
                    ? 'bg-blue-950/20 border-t-2 border-blue-800/40'
                    : 'bg-[#0C1829]/30 border-t border-blue-700/50'">
                    <td class="px-6 py-3">
                      <div class="flex items-center gap-2">
                        <span v-if="sec.is_computed"
                          class="text-xs bg-blue-800 text-blue-200 px-1.5 py-0.5 rounded font-semibold flex-shrink-0">AUTO</span>
                        <span :class="sec.is_computed ? 'text-blue-300 font-bold' : 'text-white font-semibold'">
                          {{ sec.display_name }}
                        </span>
                      </div>
                    </td>
                    <td class="px-6 py-3 text-right font-bold"
                      :class="sec.total < 0 ? 'text-red-400' : sec.is_computed ? 'text-blue-300' : 'text-green-400'">
                      {{ formatNum(sec.total) }}
                    </td>
                    <td v-if="showCommonSize" class="px-4 py-3 text-right text-gray-400 text-xs">
                      {{ sec.common_size !== null ? sec.common_size + '%' : '—' }}
                    </td>
                  </tr>
                  <!-- Line item sub-rows -->
                  <tr v-for="li in sec.line_items" :key="li.label"
                    class="border-t border-[#1490A8]/40 hover:bg-[#0C1829]/20 transition-colors">
                    <td class="px-6 py-2 text-gray-400 pl-14 text-xs">→ {{ li.label }}</td>
                    <td class="px-6 py-2 text-right text-gray-300 text-xs">{{ formatNum(li.amount) }}</td>
                    <td v-if="showCommonSize" class="px-4 py-2"></td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ── BALANCE SHEET ── -->
        <div v-if="activeTab === 'balance_sheet'">
          <div v-if="!sections.balance_sheet || !sections.balance_sheet.length"
            class="text-center py-16 text-gray-500 bg-[#0C1829] rounded-xl border border-[#1490A8]">
            No balance sheet data entered yet.
          </div>
          <div v-else class="bg-[#0C1829] rounded-xl border border-[#1490A8] overflow-hidden">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8] bg-[#0C1829]/60">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Description</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">
                    Amount ({{ statement.currency }})
                  </th>
                  <th v-if="showCommonSize"
                    class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-4 py-3 w-20">%</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="sec in sections.balance_sheet" :key="sec.section_key">
                  <tr :class="sec.is_computed
                    ? 'bg-blue-950/20 border-t-2 border-blue-800/40'
                    : 'bg-[#0C1829]/30 border-t border-blue-700/50'">
                    <td class="px-6 py-3">
                      <div class="flex items-center gap-2">
                        <span v-if="sec.is_computed"
                          class="text-xs bg-blue-800 text-blue-200 px-1.5 py-0.5 rounded font-semibold flex-shrink-0">AUTO</span>
                        <span :class="sec.is_computed ? 'text-blue-300 font-bold' : 'text-white font-semibold'">
                          {{ sec.display_name }}
                        </span>
                      </div>
                    </td>
                    <td class="px-6 py-3 text-right font-bold"
                      :class="sec.total < 0 ? 'text-red-400' : sec.is_computed ? 'text-blue-300' : 'text-green-400'">
                      {{ formatNum(sec.total) }}
                    </td>
                    <td v-if="showCommonSize" class="px-4 py-3 text-right text-gray-400 text-xs">
                      {{ sec.common_size !== null ? sec.common_size + '%' : '—' }}
                    </td>
                  </tr>
                  <tr v-for="li in sec.line_items" :key="li.label"
                    class="border-t border-[#1490A8]/40 hover:bg-[#0C1829]/20 transition-colors">
                    <td class="px-6 py-2 text-gray-400 pl-14 text-xs">→ {{ li.label }}</td>
                    <td class="px-6 py-2 text-right text-gray-300 text-xs">{{ formatNum(li.amount) }}</td>
                    <td v-if="showCommonSize" class="px-4 py-2"></td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ── CASH FLOW ── -->
        <div v-if="activeTab === 'cashflow'">
          <div v-if="!sections.cashflow || !sections.cashflow.length"
            class="text-center py-16 text-gray-500 bg-[#0C1829] rounded-xl border border-[#1490A8]">
            No cash flow data entered yet.
          </div>
          <div v-else class="bg-[#0C1829] rounded-xl border border-[#1490A8] overflow-hidden">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8] bg-[#0C1829]/60">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Description</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">
                    Amount ({{ statement.currency }})
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="sec in sections.cashflow" :key="sec.section_key">
                  <tr :class="sec.is_computed
                    ? 'bg-blue-950/20 border-t-2 border-blue-800/40'
                    : 'bg-[#0C1829]/30 border-t border-blue-700/50'">
                    <td class="px-6 py-3">
                      <div class="flex items-center gap-2">
                        <span v-if="sec.is_computed"
                          class="text-xs bg-blue-800 text-blue-200 px-1.5 py-0.5 rounded font-semibold flex-shrink-0">AUTO</span>
                        <span :class="sec.is_computed ? 'text-blue-300 font-bold' : 'text-white font-semibold'">
                          {{ sec.display_name }}
                        </span>
                      </div>
                    </td>
                    <td class="px-6 py-3 text-right font-bold"
                      :class="sec.total < 0 ? 'text-red-400' : sec.is_computed ? 'text-blue-300' : 'text-green-400'">
                      {{ formatNum(sec.total) }}
                    </td>
                  </tr>
                  <tr v-for="li in sec.line_items" :key="li.label"
                    class="border-t border-[#1490A8]/40 hover:bg-[#0C1829]/20 transition-colors">
                    <td class="px-6 py-2 text-gray-400 pl-14 text-xs">→ {{ li.label }}</td>
                    <td class="px-6 py-2 text-right text-gray-300 text-xs">{{ formatNum(li.amount) }}</td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ── RATIOS & ANALYSIS ── -->
        <div v-if="activeTab === 'ratios'">
          <div v-if="!ratios || !Object.keys(ratios).length"
            class="text-center text-gray-500 py-12 bg-[#0C1829] rounded-xl border border-[#1490A8]">
            Ratios appear once Income Statement and Balance Sheet data are saved.
          </div>
          <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div v-for="(groupRatios, groupName) in ratios" :key="groupName"
              class="bg-[#0C1829] rounded-xl border border-[#1490A8] overflow-hidden">
              <div class="px-5 py-3 border-b border-[#1490A8] flex items-center gap-2">
                <span class="text-lg">{{ groupIcon(groupName) }}</span>
                <h3 class="font-semibold text-white text-sm capitalize">{{ groupName }} Ratios</h3>
              </div>
              <div class="divide-y divide-gray-800">
                <div v-for="ratio in groupRatios" :key="ratio.key"
                  class="flex items-center justify-between px-5 py-3">
                  <div>
                    <p class="text-sm text-gray-300">{{ ratio.label }}</p>
                    <p class="text-xs text-gray-600 mt-0.5">{{ ratioHint(ratio.key) }}</p>
                  </div>
                  <div class="text-right">
                    <span v-if="ratio.value !== null"
                      :class="ratioColor(ratio.key, ratio.value)"
                      class="text-base font-bold">
                      
                      {{ formatRatio(ratio.key, ratio.value) }}
                    </span>
                    <span v-else class="text-gray-600 text-xs italic">Need data</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- NBFS ratio methodology note -->
          <div class="mt-4 bg-blue-950/20 border border-blue-800/40 rounded-lg px-4 py-3 text-xs text-blue-300 leading-relaxed">
            💡 <strong>NBFS Ratios</strong> are computed from your Income Statement and Balance Sheet totals.
            Portfolio metrics use <em>Gross Portfolio</em> (Performing + Non-Performing before ECL).
            NIM = Gross Profit ÷ Gross Portfolio · Capital Adequacy = Equity ÷ Gross Portfolio.
          </div>

          <!-- Analyst notes -->
          <div v-if="statement.notes" class="mt-6 bg-[#0C1829] rounded-xl border border-[#1490A8] p-5">
            <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Analyst Notes</p>
            <p class="text-gray-300 text-sm">{{ statement.notes }}</p>
          </div>
        </div>

      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company:   Object,
  statement: Object,
  sections:  Object,
  ratios:    Object,
  bsBalance: Object,
})

const activeTab      = ref('income')
const showCommonSize = ref(true)

const viewTabs = [
  { key: 'income',        label: 'Income Statement', icon: '📊' },
  { key: 'balance_sheet', label: 'Balance Sheet',    icon: '⚖️' },
  { key: 'cashflow',      label: 'Cash Flow',        icon: '💧' },
  { key: 'ratios',        label: 'Ratios & Analysis',icon: '📐' },
]

function groupIcon(group) {
  const map = {
    profitability: '💰',
    portfolio:     '📈',
    efficiency:    '⚙️',
    liquidity:     '💧',
    leverage:      '⚖️',
  }
  return map[group] ?? '📐'
}

function ratioHint(key) {
  const hints = {
    // Profitability
    gross_margin_pct:     'Gross Profit ÷ Revenue',
    ebitda_margin_pct:    'EBITDA ÷ Revenue',
    net_margin_pct:       'Net Profit ÷ Revenue',
    roa:                  'Net Profit ÷ Total Assets',
    roe:                  'Net Profit ÷ Total Equity',
    // Portfolio Quality (NBFS)
    portfolio_yield:      'Revenue ÷ Gross Portfolio',
    nim:                  'Gross Profit ÷ Gross Portfolio',
    funding_cost_ratio:   'Finance Expenses ÷ Revenue',
    ecl_coverage:         'ECL Reserve ÷ Gross Portfolio',
    portfolio_to_equity:  'Gross Portfolio ÷ Total Equity',
    funding_ratio:        'Funding Loans ÷ Gross Portfolio',
    // Efficiency
    cost_income_ratio:    '(OpEx + Dep) ÷ Revenue',
    opex_ratio:           'Operating Expenses ÷ Revenue',
    dep_revenue_ratio:    'Depreciation ÷ Revenue',
    // Liquidity
    cash_to_st_liab:      'Cash & Banks ÷ Other Creditors',
    liquid_assets_ratio:  'Cash & Banks ÷ Total Assets',
    // Leverage
    debt_to_equity:       'Total Liabilities ÷ Total Equity',
    equity_ratio:         'Total Equity ÷ Total Assets',
    interest_coverage:    'EBIT ÷ Finance Expenses',
    capital_adequacy:     'Total Equity ÷ Gross Portfolio',
  }
  return hints[key] ?? ''
}

function formatRatio(key, value) {
  const pctKeys = [
    'gross_margin_pct','ebitda_margin_pct','net_margin_pct','roa','roe',
    'portfolio_yield','nim','funding_cost_ratio','ecl_coverage','funding_ratio',
    'cost_income_ratio','opex_ratio','dep_revenue_ratio','liquid_assets_ratio',
    'equity_ratio','capital_adequacy',
  ]
  const xKeys = [
    'portfolio_to_equity','debt_to_equity','interest_coverage','cash_to_st_liab',
  ]
  if (pctKeys.includes(key)) return value.toFixed(2) + '%'
  if (xKeys.includes(key))   return value.toFixed(2) + 'x'
  return value.toFixed(2)
}

function ratioColor(key, value) {
  // Profitability
  if (['gross_margin_pct','ebitda_margin_pct','net_margin_pct'].includes(key))
    return value >= 20 ? 'text-green-400' : value >= 8 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'roa')
    return value >= 3  ? 'text-green-400' : value >= 1 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'roe')
    return value >= 12 ? 'text-green-400' : value >= 6 ? 'text-yellow-400' : 'text-red-400'
  // Portfolio Quality
  if (key === 'portfolio_yield')
    return value >= 12 ? 'text-green-400' : value >= 8 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'nim')
    return value >= 4  ? 'text-green-400' : value >= 2 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'funding_cost_ratio')
    return value <= 30 ? 'text-green-400' : value <= 50 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'ecl_coverage')
    return value >= 1 && value <= 5 ? 'text-green-400' : value <= 10 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'funding_ratio')
    return value <= 70 ? 'text-green-400' : value <= 85 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'portfolio_to_equity')
    return value <= 5  ? 'text-green-400' : value <= 8  ? 'text-yellow-400' : 'text-red-400'
  // Efficiency
  if (key === 'cost_income_ratio')
    return value <= 40 ? 'text-green-400' : value <= 60 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'opex_ratio')
    return value <= 25 ? 'text-green-400' : value <= 40 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'dep_revenue_ratio')
    return value <= 5  ? 'text-green-400' : value <= 10 ? 'text-yellow-400' : 'text-red-400'
  // Liquidity
  if (key === 'cash_to_st_liab')
    return value >= 1.5 ? 'text-green-400' : value >= 1 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'liquid_assets_ratio')
    return value >= 10 ? 'text-green-400' : value >= 5 ? 'text-yellow-400' : 'text-red-400'
  // Leverage
  if (key === 'debt_to_equity')
    return value <= 3  ? 'text-green-400' : value <= 6  ? 'text-yellow-400' : 'text-red-400'
  if (key === 'equity_ratio')
    return value >= 15 ? 'text-green-400' : value >= 8  ? 'text-yellow-400' : 'text-red-400'
  if (key === 'interest_coverage')
    return value >= 3  ? 'text-green-400' : value >= 1.5 ? 'text-yellow-400' : 'text-red-400'
  if (key === 'capital_adequacy')
    return value >= 15 ? 'text-green-400' : value >= 10 ? 'text-yellow-400' : 'text-red-400'
  return 'text-blue-300'
}

function formatDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' })
}

function formatNum(val) {
  if (val === null || val === undefined) return '—'
  return parseFloat(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })
}
</script>
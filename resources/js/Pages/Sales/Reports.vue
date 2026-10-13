<template>
  <Head :title="`Portfolio Reports — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen bg-[#0c203d] text-white">

      <!-- HEADER -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <Link :href="`/portfolio-companies/${company.id}`"
            class="flex items-center gap-2 text-sm text-white hover:text-white transition-colors mb-2 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
            Back to {{ company.name }}
          </Link>
          <div class="flex items-center justify-between">
            <div>
              <h1 class="text-2xl font-bold text-white">Portfolio Reports</h1>
              <p class="text-white text-sm mt-1">Build and run analytical reports on your loan portfolio data</p>
            </div>
            <Link :href="`/companies/${company.id}/sales/upload`"
              class="flex items-center gap-2 bg-[#0C1829] hover:bg-blue-700 text-cyan-300 text-sm font-medium px-4 py-2 rounded-lg border border-[#1490A8] transition-colors">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
              </svg>
              Upload Data
            </Link>
          </div>
        </div>
      </div>

      <!-- No data -->
      <div v-if="!hasData" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="bg-yellow-950/30 border border-yellow-800/50 rounded-xl p-6 text-center">
          <svg class="w-10 h-10 text-yellow-500 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
          <p class="text-yellow-400 font-medium mb-1">No Loan Data Yet</p>
          <p class="text-yellow-600 text-sm mb-4">Upload your loan data first before running reports</p>
          <Link :href="`/companies/${company.id}/sales/upload`"
            class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-6 py-2.5 rounded-lg transition-colors inline-block">
            Upload Data Now
          </Link>
        </div>
      </div>

      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- REPORT BUILDER -->
        <div class="bg-[#0C1829] rounded-xl border border-[#1490A8] p-6">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-6">Report Builder</p>

          <div class="space-y-5">

            <!-- Report Type -->
            <div>
              <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-3">Report Type</label>
              <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-2">
                <button v-for="rt in reportTypes" :key="rt.key"
                  type="button" @click="params.report_type = rt.key"
                  :class="params.report_type === rt.key
                    ? 'border-blue-500 bg-blue-600/20 text-white'
                    : 'border-[#1490A8] bg-[#0C1829] text-white hover:border-blue-600'"
                  class="flex flex-col items-center gap-1.5 p-3 rounded-xl border-2 transition-all cursor-pointer text-center">
                  <span class="text-xs font-normal leading-tight">{{ rt.label }}</span>
                </button>
              </div>
            </div>

            <!-- Dates + Period -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
              <div>
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">Date From</label>
                <input v-model="params.date_from" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
              <div>
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">Date To</label>
                <input v-model="params.date_to" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
              <div v-if="showPeriodSelector">
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">Period Group</label>
                <select v-model="params.period"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly (Q1-Q4)</option>
                  <option value="semi_annually">Semi-Annually (H1-H2)</option>
                  <option value="annually">Annually</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">Metric</label>
                <select v-model="params.metric"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option v-for="(label, key) in metricFields" :key="key" :value="key">{{ label }}</option>
                </select>
              </div>
            </div>

            <!-- Dimension selectors (context-sensitive) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4" v-if="showDimension1">
              <div>
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">
                  {{ dimension1Label }}
                </label>
                <select v-model="params.dimension1"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <template v-if="params.report_type === 'ranking'">
                    <option v-for="(label, key) in rankByFields" :key="key" :value="key">{{ label }}</option>
                  </template>
                  <template v-else>
                    <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
                  </template>
                </select>
              </div>
              <div v-if="showDimension2">
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">
                  {{ dimension2Label }}
                </label>
                <select v-model="params.dimension2"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
                </select>
              </div>
            </div>

            <!-- Period Comparison extra dates -->
            <div v-if="params.report_type === 'period_comparison'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">Compare Period From</label>
                <input v-model="params.compare_from" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
              <div>
                <label class="block text-xs font-normal text-blue-400 uppercase tracking-widest mb-2">Compare Period To</label>
                <input v-model="params.compare_to" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
            </div>

            <!-- Run button -->
            <div class="flex items-center gap-3 pt-2">
              <button @click="runReport"
                :disabled="running || !params.report_type || !params.date_from || !params.date_to"
                class="flex items-center gap-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium px-8 py-3 rounded-lg transition-colors">
                <svg v-if="running" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                {{ running ? 'Running...' : 'Run Report' }}
              </button>
              <button v-if="result" @click="result = null" class="text-sm text-cyan-400 hover:text-cyan-300 transition-colors">
                Clear Results
              </button>
            </div>

          </div>
        </div>

        <!-- ── RESULTS ── -->
        <div v-if="result" class="bg-[#0C1829] rounded-xl border border-[#1490A8] overflow-hidden">

          <div class="flex items-center justify-between px-6 py-4 border-b border-[#1490A8]">
            <div>
              <p class="text-white font-normal">{{ resultTitle }}</p>
              <p class="text-cyan-400 text-xs mt-0.5">{{ params.date_from }} → {{ params.date_to }}</p>
            </div>
            <!-- Export to Excel button -->
            <button @click="exportToExcel"
              :disabled="exporting"
              class="flex items-center gap-2 bg-green-700 hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
              <svg v-if="exporting" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
              <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
              </svg>
              {{ exporting ? 'Exporting...' : 'Export to Excel' }}
            </button>
          </div>

          <!-- Single Dimension -->
          <div v-if="result.type === 'single_dimension'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="border-b border-[#1490A8]">
                    <th class="text-left text-xs font-normal text-blue-400 uppercase tracking-widest px-6 py-3">#</th>
                    <th class="text-left text-xs font-normal text-blue-400 uppercase tracking-widest px-6 py-3">{{ fields[result.dimension] || result.dimension }}</th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase tracking-widest px-6 py-3">{{ metricFields[result.metric] || result.metric }}</th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase tracking-widest px-6 py-3">Transactions</th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase tracking-widest px-6 py-3">% Share</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-blue-800/50">
                  <tr v-for="(row, i) in result.rows" :key="i" class="hover:bg-[#0C1829]/50 transition-colors">
                    <td class="px-6 py-3 text-cyan-400 text-xs">{{ i + 1 }}</td>
                    <td class="px-6 py-3 text-white font-medium">{{ row.label }}</td>
                    <td class="px-6 py-3 text-right text-green-400 font-normal">{{ fmt(row.value) }}</td>
                    <td class="px-6 py-3 text-right text-white">{{ row.transactions }}</td>
                    <td class="px-6 py-3 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <div class="w-16 h-1.5 bg-[#0C1829] rounded-full overflow-hidden">
                          <div class="h-full bg-blue-500 rounded-full" :style="`width:${getShare(row.value, result.rows)}%`"></div>
                        </div>
                        <span class="text-white text-xs w-10 text-right">{{ getShare(row.value, result.rows).toFixed(1) }}%</span>
                      </div>
                    </td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr class="border-t-2 border-[#1490A8] bg-[#0C1829]/50">
                    <td colspan="2" class="px-6 py-3 text-white font-bold">Total</td>
                    <td class="px-6 py-3 text-right text-white font-bold">{{ fmt(result.rows.reduce((s,r) => s + parseFloat(r.value||0), 0)) }}</td>
                    <td class="px-6 py-3 text-right text-white font-bold">{{ result.rows.reduce((s,r) => s + parseInt(r.transactions||0), 0) }}</td>
                    <td class="px-6 py-3 text-right text-white">100%</td>
                  </tr>
                </tfoot>
              </table>
            </div>
            <!-- Chart -->
            <div class="px-6 py-6 border-t border-[#1490A8]">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Chart View</p>
              <div class="bg-[#0C1829] rounded-xl p-4" style="height:400px">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- Matrix -->
          <div v-else-if="result.type === 'matrix'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="border-b border-[#1490A8]">
                    <th class="text-left text-xs font-normal text-blue-400 uppercase px-4 py-3 sticky left-0 bg-[#0C1829] min-w-32">{{ dimensionFields[result.dim1] || result.dim1 }}</th>
                    <th v-for="col in result.columns" :key="col" class="text-right text-xs font-normal text-blue-400 uppercase px-4 py-3 whitespace-nowrap">{{ col }}</th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase px-4 py-3">Total</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-blue-800/50">
                  <tr v-for="row in result.rows" :key="row.label" class="hover:bg-[#0C1829]/50">
                    <td class="px-4 py-3 text-white font-medium sticky left-0 bg-[#0C1829]">{{ row.label }}</td>
                    <td v-for="col in result.columns" :key="col" class="px-4 py-3 text-right"
                      :class="row[col] > 0 ? 'text-green-400' : 'text-cyan-400'">
                      {{ row[col] > 0 ? fmt(row[col]) : '—' }}
                    </td>
                    <td class="px-4 py-3 text-right text-white font-bold">
                      {{ fmt(result.columns.reduce((s,c) => s + (row[c] || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- Chart -->
            <div class="px-6 py-6 border-t border-[#1490A8]">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Chart View — Stacked Bar</p>
              <div class="bg-[#0C1829] rounded-xl p-4" style="height:420px">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- Branch Product Ranking -->
          <div v-else-if="result.type === 'ranking'" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3 sticky left-0 bg-[#0C1829]">Branch</th>
                  <th v-for="r in result.num_ranks" :key="r"
                    class="text-center text-xs font-normal text-blue-400 uppercase px-4 py-3 whitespace-nowrap">
                    Rank {{ r }}
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-blue-800/50">
                <tr v-for="row in result.rows" :key="row.branch" class="hover:bg-[#0C1829]/50">
                  <td class="px-6 py-3 text-white font-medium sticky left-0 bg-[#0C1829]">{{ row.branch }}</td>
                  <td v-for="r in result.num_ranks" :key="r" class="px-4 py-3 text-center">
                    <button v-if="row.ranks[r] && row.ranks[r].count > 0"
                      @click="openRankPopup(row.branch, r, row.ranks[r])"
                      class="bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold px-3 py-1.5 rounded-lg transition-colors">
                      {{ row.ranks[r].count }}
                    </button>
                    <span v-else class="text-cyan-400">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Customer Nature -->
          <div v-else-if="result.type === 'customer_nature'">
            <div class="p-6">
              <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                <div v-for="(cat, key) in result.categories" :key="key"
                  :class="natureBg(cat.label)"
                  class="rounded-xl border p-4 cursor-pointer hover:opacity-90 transition-opacity"
                  @click="openNaturePopup(cat)">
                  <p class="text-xs font-normal uppercase tracking-widest mb-1" :class="natureText(cat.label)">
                    {{ natureLabel(cat.label) }}
                  </p>
                  <p class="text-4xl font-bold text-white">{{ cat.count }}</p>
                  <p class="text-xs mt-2" :class="natureText(cat.label)">
                    {{ fmt(cat.total_sales) }}
                  </p>
                  <p class="text-xs text-cyan-400 mt-1">Click to view details</p>
                </div>
              </div>
            </div>
            <!-- Donut Chart -->
            <div class="px-6 py-6 border-t border-[#1490A8]">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Customer Distribution Chart</p>
              <div class="bg-[#0C1829] rounded-xl p-4 flex items-center justify-center" style="height:380px">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- Period Comparison -->
          <div v-else-if="result.type === 'period_comparison'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="border-b border-[#1490A8]">
                    <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3">Label</th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">Period 1<br><span class="font-normal text-cyan-400">{{ result.period1.from }} → {{ result.period1.to }}</span></th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">Period 2<br><span class="font-normal text-cyan-400">{{ result.period2.from }} → {{ result.period2.to }}</span></th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">Change %</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-blue-800/50">
                  <tr v-for="row in result.rows" :key="row.label" class="hover:bg-[#0C1829]/50">
                    <td class="px-6 py-3 text-white font-medium">{{ row.label }}</td>
                    <td class="px-6 py-3 text-right text-cyan-300">{{ fmt(row.period1) }}</td>
                    <td class="px-6 py-3 text-right text-cyan-300">{{ fmt(row.period2) }}</td>
                    <td class="px-6 py-3 text-right">
                      <span v-if="row.change !== null" :class="row.change >= 0 ? 'text-green-400' : 'text-red-400'" class="font-normal">
                        {{ row.change >= 0 ? '+' : '' }}{{ row.change }}%
                      </span>
                      <span v-else class="text-white">N/A</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- Chart -->
            <div class="px-6 py-6 border-t border-[#1490A8]">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Period Comparison Chart</p>
              <div class="bg-[#0C1829] rounded-xl p-4" style="height:420px">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- Trend -->
          <div v-else-if="result.type === 'trend'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="border-b border-[#1490A8]">
                    <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3">Period</th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">{{ metricFields[result.metric] || result.metric }}</th>
                    <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">vs Previous</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-blue-800/50">
                  <tr v-for="(row, i) in result.rows" :key="i" class="hover:bg-[#0C1829]/50">
                    <td class="px-6 py-3 text-white font-medium">{{ row.period }}</td>
                    <td class="px-6 py-3 text-right text-green-400 font-normal">{{ fmt(row.value) }}</td>
                    <td class="px-6 py-3 text-right">
                      <span v-if="i > 0 && getTrendChange(result.rows, i) !== null"
                        :class="getTrendChange(result.rows, i) >= 0 ? 'text-green-400' : 'text-red-400'" class="font-normal">
                        {{ getTrendChange(result.rows, i) >= 0 ? '+' : '' }}{{ getTrendChange(result.rows, i) }}%
                      </span>
                      <span v-else class="text-white">—</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <!-- Line Chart -->
            <div class="px-6 py-6 border-t border-[#1490A8]">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Trend Chart</p>
              <div class="bg-[#0C1829] rounded-xl p-4" style="height:380px">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

          <!-- Two Factors Trend -->
          <div v-else-if="result.type === 'two_factors_trend'">
            <div class="overflow-x-auto">
              <table class="w-full text-sm border-collapse">
                <thead>
                  <tr class="border-b border-[#1490A8] bg-[#0C1829]/50">
                    <th class="text-left text-xs font-normal text-white uppercase px-4 py-3 sticky left-0 bg-[#0C1829] min-w-48">
                      {{ dimensionFields[result.dim1] }} / {{ dimensionFields[result.dim2] }}
                    </th>
                    <th v-for="p in result.periods" :key="p"
                      class="text-center text-xs font-normal text-white uppercase px-3 py-3 whitespace-nowrap min-w-28">
                      {{ p }}
                    </th>
                    <th class="text-right text-xs font-normal text-white uppercase px-4 py-3">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="row in result.rows" :key="row.label">
                    <!-- Parent row (collapsible) -->
                    <tr class="border-b border-[#1490A8] bg-[#0c203d] cursor-pointer hover:bg-blue-950/50 transition-colors"
                      @click="toggleExpand(row.label)">
                      <td class="px-4 py-2.5 sticky left-0 bg-[#0c203d]">
                        <div class="flex items-center gap-2">
                          <svg class="w-3 h-3 text-blue-400 transition-transform flex-shrink-0"
                            :class="expanded.has(row.label) ? 'rotate-90' : ''"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                          </svg>
                          <span class="text-white font-normal text-xs">{{ row.label }}</span>
                        </div>
                      </td>
                      <td v-for="p in result.periods" :key="p" class="px-3 py-2.5 text-center">
                        <div class="text-white text-xs font-normal">{{ fmt(row.cells[p]?.value || 0) }}</div>
                        <div class="text-xs mt-0.5" :class="(row.cells[p]?.gr || 0) >= 0 ? 'text-green-400' : 'text-red-400'">
                          [GR {{ (row.cells[p]?.gr || 0) >= 0 ? '+' : '' }}{{ row.cells[p]?.gr || 0 }}%]
                        </div>
                      </td>
                      <td class="px-4 py-2.5 text-right text-white font-bold text-xs">{{ fmt(row.total) }}</td>
                    </tr>

                    <!-- Child rows (expanded) -->
                    <template v-if="expanded.has(row.label)">
                      <tr v-for="child in row.children" :key="child.label"
                        class="border-b border-[#1490A8] hover:bg-[#0C1829]/30 transition-colors">
                        <td class="px-4 py-2 pl-10 sticky left-0 bg-[#0C1829] text-cyan-300 text-xs">{{ child.label }}</td>
                        <td v-for="p in result.periods" :key="p" class="px-3 py-2 text-center">
                          <div class="text-cyan-300 text-xs">{{ child.cells[p]?.value > 0 ? fmt(child.cells[p].value) : '—' }}</div>
                          <div v-if="child.cells[p]?.value > 0" class="text-xs mt-0.5"
                            :class="(child.cells[p]?.gr || 0) >= 0 ? 'text-green-500' : 'text-red-500'">
                            [{{ (child.cells[p]?.gr || 0) >= 0 ? '+' : '' }}{{ child.cells[p]?.gr || 0 }}%]
                          </div>
                        </td>
                        <td class="px-4 py-2 text-right text-cyan-300 text-xs font-normal">{{ fmt(child.total) }}</td>
                      </tr>
                    </template>
                  </template>
                </tbody>
              </table>
            </div>
            <!-- Line chart per parent -->
            <div class="px-6 py-6 border-t border-[#1490A8]">
              <p class="text-xs font-normal text-white uppercase tracking-widest mb-4">Trend Chart — Parent Rows</p>
              <div class="bg-[#0C1829] rounded-xl p-4" style="height:420px">
                <canvas ref="chartCanvas"></canvas>
              </div>
            </div>
          </div>

        </div>

      </div>
    </div>

    <!-- ── Ranking Popup Modal ── -->
    <Teleport to="body">
      <div v-if="rankPopup" class="fixed inset-0 bg-black/70 flex items-center justify-center z-50 p-4" @click.self="rankPopup = null">
        <div class="bg-[#0C1829] border border-[#1490A8] rounded-2xl w-full max-w-lg shadow-2xl">
          <div class="flex items-center justify-between px-6 py-4 border-b border-[#1490A8]">
            <div>
              <p class="text-white font-normal">{{ rankPopup.branch }}</p>
              <p class="text-blue-400 text-xs">Rank {{ rankPopup.rank }} — {{ rankPopup.count }} product(s)</p>
            </div>
            <button @click="rankPopup = null" class="w-8 h-8 flex items-center justify-center rounded-lg bg-[#0C1829] hover:bg-gray-700 text-white transition-colors">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
          <div class="overflow-y-auto max-h-96">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3">Product</th>
                  <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">Sales Value</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-blue-800/50">
                <tr v-for="(item, i) in rankPopup.products" :key="i" class="hover:bg-[#0C1829]/50">
                  <td class="px-6 py-3 text-white">{{ item.product }}</td>
                  <td class="px-6 py-3 text-right text-green-400 font-normal">{{ fmt(item.value) }}</td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="border-t-2 border-[#1490A8] bg-[#0C1829]/50">
                  <td class="px-6 py-3 text-white font-bold">Total</td>
                  <td class="px-6 py-3 text-right text-white font-bold">{{ fmt(rankPopup.total) }}</td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ── Customer Nature Popup Modal ── -->
    <Teleport to="body">
      <div v-if="naturePopup" class="fixed inset-0 bg-black/70 flex items-center justify-center z-50 p-4" @click.self="naturePopup = null">
        <div class="bg-[#0C1829] border border-[#1490A8] rounded-2xl w-full max-w-2xl shadow-2xl flex flex-col max-h-[80vh]">
          <!-- Header -->
          <div class="flex items-center justify-between px-6 py-4 border-b border-[#1490A8] flex-shrink-0">
            <div>
              <p class="text-white font-normal text-lg">{{ natureLabel(naturePopup.label) }}</p>
              <p class="text-xs mt-0.5" :class="natureText(naturePopup.label)">
                {{ naturePopup.count }} customer(s) — Total: {{ fmt(naturePopup.total_sales) }}
              </p>
            </div>
            <button @click="naturePopup = null"
              class="w-8 h-8 flex items-center justify-center rounded-lg bg-[#0C1829] hover:bg-gray-700 text-white transition-colors">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
          <!-- Table -->
          <div class="overflow-y-auto flex-1">
            <table class="w-full text-sm">
              <thead class="sticky top-0 bg-[#0C1829]">
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3">#</th>
                  <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3">Customer Name</th>
                  <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">Loan Amount</th>
                  <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">% of Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-blue-800/50">
                <tr v-for="(customer, i) in naturePopup.customers" :key="customer.name" class="hover:bg-[#0C1829]/50">
                  <td class="px-6 py-3 text-cyan-400 text-xs">{{ i + 1 }}</td>
                  <td class="px-6 py-3 text-white">{{ customer.name }}</td>
                  <td class="px-6 py-3 text-right text-green-400 font-normal">{{ fmt(customer.sales) }}</td>
                  <td class="px-6 py-3 text-right">
                    <div class="flex items-center justify-end gap-2">
                      <div class="w-12 h-1.5 bg-[#0C1829] rounded-full overflow-hidden">
                        <div class="h-full bg-blue-500 rounded-full" :style="`width:${customer.percentage}%`"></div>
                      </div>
                      <span class="text-white text-xs w-12 text-right">{{ customer.percentage }}%</span>
                    </div>
                  </td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="border-t-2 border-[#1490A8] bg-[#0C1829]/60">
                  <td colspan="2" class="px-6 py-3 text-white font-bold">Total</td>
                  <td class="px-6 py-3 text-right text-white font-bold">{{ fmt(naturePopup.total_sales) }}</td>
                  <td class="px-6 py-3 text-right text-white font-normal">
                    {{ naturePopup.customers.reduce((s, c) => s + c.percentage, 0).toFixed(2) }}%
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:         Object,
  hasData:         Boolean,
  fields:          { type: Object, default: () => ({}) },
  dimensionFields: { type: Object, default: () => ({}) },
  metricFields:    { type: Object, default: () => ({}) },
  reportTypes:     { type: Array,  default: () => [] },
})

const running     = ref(false)
const exporting   = ref(false)
const result      = ref(null)
const rankPopup   = ref(null)
const naturePopup = ref(null)
const expanded    = ref(new Set())
const chartCanvas = ref(null)
let chartInstance = null

// Chart.js loaded from CDN
let Chart = null
async function loadChart() {
  if (Chart) return Chart
  await new Promise((resolve, reject) => {
    if (window.Chart) { Chart = window.Chart; resolve(); return }
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'
    s.onload = () => { Chart = window.Chart; resolve() }
    s.onerror = reject
    document.head.appendChild(s)
  })
  return Chart
}

// ── Palette ──
const COLORS = [
  '#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6',
  '#06b6d4','#ec4899','#84cc16','#f97316','#6366f1',
  '#14b8a6','#a855f7','#fb923c','#22d3ee','#e879f9',
]
function alpha(hex, a) {
  const r = parseInt(hex.slice(1,3),16)
  const g = parseInt(hex.slice(3,5),16)
  const b = parseInt(hex.slice(5,7),16)
  return `rgba(${r},${g},${b},${a})`
}

// ── Render chart after result loads ──
watch(result, async (val) => {
  if (!val) { destroyChart(); return }
  await nextTick()
  await loadChart()
  await nextTick()
  renderChart(val)
})

function destroyChart() {
  if (chartInstance) { chartInstance.destroy(); chartInstance = null }
}

function chartDefaults() {
  return {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { labels: { color: '#9ca3af', font: { size: 11 } } },
      tooltip: {
        callbacks: {
          label: ctx => ' ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 2 })
        }
      }
    },
    scales: {
      x: { ticks: { color: '#ffffff', font: { size: 12 } }, grid: { color: '#1f2937' } },
      y: {
        ticks: {
          color: '#ffffff', font: { size: 12 },
          callback: v => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 })
        },
        grid: { color: '#1f2937' }
      }
    }
  }
}

function renderChart(data) {
  destroyChart()
  if (!chartCanvas.value) return
  const ctx = chartCanvas.value.getContext('2d')

  if (data.type === 'single_dimension') {
    // Top 20 horizontal bar
    const rows = [...data.rows].slice(0, 20)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: rows.map(r => r.label),
        datasets: [{
          label: props.metricFields[data.metric] || data.metric,
          data: rows.map(r => parseFloat(r.value) || 0),
          backgroundColor: rows.map((_, i) => alpha(COLORS[i % COLORS.length], 0.85)),
          borderColor: rows.map((_, i) => COLORS[i % COLORS.length]),
          borderWidth: 1,
          borderRadius: 4,
        }]
      },
      options: {
        ...chartDefaults(),
        indexAxis: 'y',
        plugins: {
          ...chartDefaults().plugins,
          legend: { display: false },
        }
      }
    })

  } else if (data.type === 'matrix') {
    // Stacked bar: rows = dim1, stacks = dim2 columns
    const labels = data.rows.map(r => r.label)
    const datasets = (data.columns || []).map((col, i) => ({
      label: col,
      data: data.rows.map(r => r[col] || 0),
      backgroundColor: alpha(COLORS[i % COLORS.length], 0.8),
      borderColor: COLORS[i % COLORS.length],
      borderWidth: 1,
      borderRadius: 2,
    }))
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels, datasets },
      options: {
        ...chartDefaults(),
        scales: {
          x: { stacked: true, ticks: { color: '#ffffff', font: { size: 12 } }, grid: { color: '#1f2937' } },
          y: { stacked: true, ticks: { color: '#ffffff', font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US') }, grid: { color: '#1f2937' } }
        }
      }
    })

  } else if (data.type === 'trend') {
    const labels = data.rows.map(r => r.period)
    const values = data.rows.map(r => parseFloat(r.value) || 0)
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: {
        labels,
        datasets: [{
          label: props.metricFields[data.metric] || data.metric,
          data: values,
          borderColor: '#3b82f6',
          backgroundColor: alpha('#3b82f6', 0.1),
          pointBackgroundColor: '#3b82f6',
          pointBorderColor: '#fff',
          pointRadius: 5,
          pointHoverRadius: 7,
          fill: true,
          tension: 0.3,
        }]
      },
      options: chartDefaults()
    })

  } else if (data.type === 'two_factors_trend') {
    // One line per parent row
    const labels = data.periods || []
    const datasets = (data.rows || []).map((row, i) => ({
      label: row.label,
      data: labels.map(p => row.cells[p]?.value || 0),
      borderColor: COLORS[i % COLORS.length],
      backgroundColor: alpha(COLORS[i % COLORS.length], 0.08),
      pointBackgroundColor: COLORS[i % COLORS.length],
      pointBorderColor: '#fff',
      pointRadius: 4,
      fill: false,
      tension: 0.3,
    }))
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: { labels, datasets },
      options: chartDefaults()
    })

  } else if (data.type === 'period_comparison') {
    const rows = data.rows || []
    const labels = rows.map(r => r.label)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label: `Period 1 (${data.period1.from} → ${data.period1.to})`,
            data: rows.map(r => parseFloat(r.period1) || 0),
            backgroundColor: alpha('#3b82f6', 0.8),
            borderColor: '#3b82f6',
            borderWidth: 1,
            borderRadius: 3,
          },
          {
            label: `Period 2 (${data.period2.from} → ${data.period2.to})`,
            data: rows.map(r => parseFloat(r.period2) || 0),
            backgroundColor: alpha('#10b981', 0.8),
            borderColor: '#10b981',
            borderWidth: 1,
            borderRadius: 3,
          }
        ]
      },
      options: chartDefaults()
    })

  } else if (data.type === 'customer_nature') {
    const cats = Object.values(data.categories || {})
    const natureColors = {
      new: '#3b82f6', repeating: '#10b981', active: '#34d399',
      stop: '#f59e0b', dead: '#ef4444', stop_reactivated: '#a855f7'
    }
    chartInstance = new Chart(ctx, {
      type: 'doughnut',
      data: {
        labels: cats.map(c => natureLabel(c.label)),
        datasets: [{
          data: cats.map(c => c.count),
          backgroundColor: cats.map(c => alpha(natureColors[c.label] || '#ffffff', 0.85)),
          borderColor: cats.map(c => natureColors[c.label] || '#ffffff'),
          borderWidth: 2,
          hoverOffset: 8,
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'right', labels: { color: '#9ca3af', font: { size: 11 }, padding: 16 } },
          tooltip: {
            callbacks: {
              label: ctx => ` ${ctx.label}: ${ctx.raw} customers`
            }
          }
        }
      }
    })
  }
}

// ── For ranking: exclude branch and non-product fields from "Rank By" selector
const RANK_EXCLUDED = ['branch', 'loan_disbursement_date', 'installment_interval', 'age_range', 'gender', 'ab_segment']
const rankByFields = computed(() =>
  Object.fromEntries(Object.entries(props.dimensionFields).filter(([k]) => !RANK_EXCLUDED.includes(k)))
)

const defaultDim1    = Object.keys(props.dimensionFields)[0] ?? 'branch'
const defaultRankDim = computed(() => Object.keys(rankByFields.value)[0] ?? 'product_category')

const params = ref({
  report_type:  '',
  date_from:    '',
  date_to:      '',
  period:       'monthly',
  metric:       Object.keys(props.metricFields)[0] ?? 'loan_amount',
  dimension1:   defaultDim1,
  dimension2:   Object.keys(props.dimensionFields)[1] ?? 'product_category',
  compare_from: '',
  compare_to:   '',
})

// Auto-switch dimension1 when user selects ranking report type
watch(() => params.value.report_type, (newType) => {
  if (newType === 'ranking') {
    params.value.dimension1 = defaultRankDim.value
  } else if (params.value.dimension1 === defaultRankDim.value) {
    params.value.dimension1 = defaultDim1
  }
})

// ── Context-sensitive UI ──
const showPeriodSelector = computed(() =>
  ['trend', 'two_factors_trend'].includes(params.value.report_type)
)
const showDimension1 = computed(() =>
  ['single_dimension', 'matrix', 'ranking', 'period_comparison', 'two_factors_trend'].includes(params.value.report_type)
)
const showDimension2 = computed(() =>
  ['matrix', 'two_factors_trend'].includes(params.value.report_type)
)
const dimension1Label = computed(() => {
  const map = {
    matrix:            'Dimension 1 (Rows)',
    two_factors_trend: 'Factor 1 (Parent Rows)',
    ranking:           'Rank By (Product/Category/Item)',
  }
  return map[params.value.report_type] ?? 'Dimension'
})
const dimension2Label = computed(() => {
  const map = {
    matrix:            'Dimension 2 (Columns)',
    two_factors_trend: 'Factor 2 (Sub Rows)',
  }
  return map[params.value.report_type] ?? 'Dimension 2'
})

const resultTitle = computed(() => {
  const rt = props.reportTypes.find(r => r.key === params.value.report_type)
  return rt ? rt.label : 'Report Results'
})

// ── Run report ──
async function runReport() {
  running.value = true
  result.value  = null
  expanded.value = new Set()
  try {
    const { data } = await axios.post(
      route('company.sales.store-report', { company: props.company.id }),
      params.value
    )
    result.value = data
  } catch (e) {
    console.error(e)
  } finally {
    running.value = false
  }
}

// ── Export to Excel ──
async function exportToExcel() {
  exporting.value = true
  try {
    const url = route('company.sales.export-report', { company: props.company.id })
    const qs  = new URLSearchParams()
    Object.entries(params.value).forEach(([k, v]) => { if (v !== '' && v !== null && v !== undefined) qs.append(k, v) })
    const response = await axios.get(`${url}?${qs.toString()}`, { responseType: 'blob' })
    const blob = new Blob([response.data], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    })
    const urlObj = URL.createObjectURL(blob)
    const link   = document.createElement('a')
    link.href     = urlObj
    const rt      = props.reportTypes.find(r => r.key === params.value.report_type)
    link.download = `${props.company.name}_${rt?.label ?? 'report'}_${params.value.date_from}_${params.value.date_to}.xlsx`
    link.click()
    URL.revokeObjectURL(urlObj)
  } catch (e) {
    console.error(e)
  } finally {
    exporting.value = false
  }
}

// ── Customer Nature popup ──
function openNaturePopup(cat) {
  naturePopup.value = cat
}

// ── Ranking popup ──
function openRankPopup(branch, rank, rankData) {
  rankPopup.value = {
    branch,
    rank,
    count:    rankData.count,
    products: rankData.products,
    total:    rankData.total,
  }
}

// ── Two factors expand/collapse ──
function toggleExpand(label) {
  const s = new Set(expanded.value)
  s.has(label) ? s.delete(label) : s.add(label)
  expanded.value = s
}

// ── Helpers ──
function fmt(val) {
  const n = parseFloat(val) || 0
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function getShare(value, rows) {
  const total = rows.reduce((s, r) => s + parseFloat(r.value || 0), 0)
  return total > 0 ? (parseFloat(value) / total) * 100 : 0
}

function getTrendChange(rows, i) {
  const prev = parseFloat(rows[i - 1]?.value || 0)
  const curr = parseFloat(rows[i]?.value || 0)
  if (prev === 0) return null
  return parseFloat(((curr - prev) / prev * 100).toFixed(2))
}

function natureBg(label) {
  const map = { new: 'bg-blue-950/30 border-blue-800', repeating: 'bg-green-950/30 border-green-800', active: 'bg-emerald-950/30 border-emerald-800', stop: 'bg-yellow-950/30 border-yellow-800', dead: 'bg-red-950/30 border-red-800', stop_reactivated: 'bg-purple-950/30 border-purple-800' }
  return map[label] || 'bg-[#0C1829] border-[#1490A8]'
}
function natureText(label) {
  const map = { new: 'text-blue-400', repeating: 'text-green-400', active: 'text-emerald-400', stop: 'text-yellow-400', dead: 'text-red-400', stop_reactivated: 'text-purple-400' }
  return map[label] || 'text-white'
}
function natureLabel(label) {
  const map = { new: 'New Customers', repeating: 'Repeating', active: 'Active (3+ yrs)', stop: 'Stop', dead: 'Dead', stop_reactivated: 'Stop Reactivated' }
  return map[label] || label
}
</script>
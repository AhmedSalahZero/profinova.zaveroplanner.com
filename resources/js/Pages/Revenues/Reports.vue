<template>
  <Head :title="`Revenues Reports — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen bg-[#0c203d] text-white">

      <!-- HEADER -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <Link :href="`/companies/${company.id}`"
            class="flex items-center gap-2 text-sm text-gray-400 hover:text-white transition-colors mb-2 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
            Back to {{ company.name }}
          </Link>
          <div class="flex items-center justify-between">
            <div>
              <div class="flex items-center gap-3 mb-1">
                <span class="text-xs font-semibold text-blue-400 uppercase tracking-widest bg-blue-900/40 border border-blue-700/50 px-2.5 py-1 rounded-full">
                  Revenues Analysis
                </span>
              </div>
              <h1 class="text-2xl font-bold text-white">Revenues Reports</h1>
              <p class="text-gray-400 text-sm mt-1">Build and run analytical reports on your revenues data</p>
            </div>
            <Link :href="`/companies/${company.id}/revenues/upload`"
              class="flex items-center gap-2 bg-[#0C1829] hover:bg-gray-700 text-gray-300 text-sm font-medium px-4 py-2 rounded-lg border border-blue-700/50 transition-colors">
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
          <p class="text-yellow-400 font-medium mb-1">No Revenues Data Yet</p>
          <p class="text-yellow-600 text-sm mb-4">Upload your revenues data first before running reports</p>
          <Link :href="`/companies/${company.id}/revenues/upload`"
            class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-6 py-2.5 rounded-lg transition-colors inline-block">
            Upload Data Now
          </Link>
        </div>
      </div>

      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <!-- REPORT BUILDER -->
        <div class="bg-[#0C1829] rounded-xl border border-[#1490A8] p-6">
          <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-6">Report Builder</p>

          <div class="space-y-5">

            <!-- Report Type -->
            <div>
              <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-3">Report Type</label>
              <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-2">
                <button v-for="rt in reportTypes" :key="rt.key"
                  type="button" @click="params.report_type = rt.key"
                  :class="params.report_type === rt.key
                    ? 'border-blue-500 bg-blue-700/20 text-white'
                    : 'border-[#1490A8] bg-[#0C1829] text-gray-400 hover:border-gray-600'"
                  class="flex flex-col items-center gap-1.5 p-3 rounded-xl border-2 transition-all cursor-pointer text-center">
                  <span class="text-xs font-semibold leading-tight">{{ rt.label }}</span>
                  <span class="text-xs text-gray-500 leading-tight hidden sm:block">{{ rt.description }}</span>
                </button>
              </div>
            </div>

            <!-- Dates + Period -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Date From</label>
                <input v-model="params.date_from" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Date To</label>
                <input v-model="params.date_to" type="date"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
              <div v-if="showPeriodSelector">
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Period Group</label>
                <select v-model="params.period"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly (Q1–Q4)</option>
                  <option value="semi_annually">Semi-Annually (H1–H2)</option>
                  <option value="annually">Annually</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Metric</label>
                <select v-model="params.metric"
                  class="w-full bg-[#0C1829] border border-[#1490A8] rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option v-for="(label, key) in metricFields" :key="key" :value="key">{{ label }}</option>
                </select>
              </div>
            </div>

            <!-- Dimension selectors -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4" v-if="showDimension1">
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">
                  {{ dimension1Label }}
                </label>
                <select v-model="params.dimension1"
                  class="w-full bg-[#0C1829] border border-blue-700/50 rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
                </select>
              </div>
              <div v-if="showDimension2">
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">
                  {{ dimension2Label }}
                </label>
                <select v-model="params.dimension2"
                  class="w-full bg-[#0C1829] border border-blue-700/50 rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                  <option v-for="(label, key) in dimensionFields" :key="key" :value="key">{{ label }}</option>
                </select>
              </div>
            </div>

            <!-- Period Comparison extra dates -->
            <div v-if="params.report_type === 'period_comparison'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Compare Period From</label>
                <input v-model="params.compare_from" type="date"
                  class="w-full bg-[#0C1829] border border-blue-700/50 rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
              <div>
                <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Compare Period To</label>
                <input v-model="params.compare_to" type="date"
                  class="w-full bg-[#0C1829] border border-blue-700/50 rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
              </div>
            </div>

            <!-- Top N -->
            <div v-if="params.report_type === 'single_dimension'" class="max-w-xs">
              <label class="block text-xs font-semibold text-blue-400 uppercase tracking-widest mb-2">Top N Results</label>
              <input v-model.number="params.top_n" type="number" min="1" max="500"
                class="w-full bg-[#0C1829] border border-blue-700/50 rounded-lg px-3 py-2.5 text-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
            </div>

            <!-- Run button -->
            <div class="flex items-center gap-3 pt-2">
              <button @click="runReport"
                :disabled="running || !params.report_type || !params.date_from || !params.date_to"
                class="flex items-center gap-2 bg-blue-700 hover:bg-blue-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium px-8 py-3 rounded-lg transition-colors">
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
              <button v-if="result" @click="result = null" class="text-sm text-gray-500 hover:text-gray-300 transition-colors">
                Clear Results
              </button>
            </div>

          </div>
        </div>

        <!-- ── RESULTS ── -->
        <div v-if="result" class="bg-[#0C1829] rounded-xl border border-[#1490A8] overflow-hidden">

          <div class="flex items-center justify-between px-6 py-4 border-b border-[#1490A8]">
            <div>
              <p class="text-white font-semibold">{{ resultTitle }}</p>
              <p class="text-gray-500 text-xs mt-0.5">{{ params.date_from }} → {{ params.date_to }}</p>
            </div>
            <button @click="exportToExcel" :disabled="exporting"
              class="flex items-center gap-2 bg-green-700 hover:bg-green-600 disabled:opacity-50 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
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

          <!-- Chart canvas -->
          <div v-if="showChart" class="px-6 pt-6 pb-2">
            <div class="bg-[#0C1829]/40 rounded-xl p-4" style="height:280px;">
              <canvas ref="chartCanvas"></canvas>
            </div>
          </div>

          <!-- Single Dimension -->
          <div v-if="result.type === 'single_dimension'" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">#</th>
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">{{ fields[result.dimension] || result.dimension }}</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">{{ metricFields[result.metric] || result.metric }}</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Records</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">% Share</th>
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Bar</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result.rows" :key="i" class="border-b border-[#1490A8]/50 hover:bg-[#0C1829]/30 transition-colors">
                  <td class="px-6 py-3 text-gray-500 text-xs">{{ i + 1 }}</td>
                  <td class="px-6 py-3 text-white font-medium">{{ row.label }}</td>
                  <td class="px-6 py-3 text-right text-blue-300 font-mono text-xs">{{ fmt(row.value) }}</td>
                  <td class="px-6 py-3 text-right text-gray-400 text-xs">{{ Number(row.transactions).toLocaleString() }}</td>
                  <td class="px-6 py-3 text-right text-gray-400 text-xs">{{ getShare(row.value, result.rows).toFixed(1) }}%</td>
                  <td class="px-6 py-3 w-32">
                    <div class="h-2 bg-gray-700 rounded-full overflow-hidden">
                      <div class="h-full rounded-full bg-blue-500" :style="`width:${getShare(row.value, result.rows)}%`"></div>
                    </div>
                  </td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="border-t-2 border-blue-700/50 bg-[#0C1829]/60">
                  <td colspan="2" class="px-6 py-3 text-white font-bold text-xs">Total</td>
                  <td class="px-6 py-3 text-right text-white font-bold text-xs">{{ fmt(result.rows.reduce((s,r)=>s+parseFloat(r.value||0),0)) }}</td>
                  <td class="px-6 py-3 text-right text-gray-300 font-bold text-xs">{{ result.rows.reduce((s,r)=>s+parseInt(r.transactions||0),0).toLocaleString() }}</td>
                  <td colspan="2" class="px-6 py-3 text-right text-gray-500 text-xs">100%</td>
                </tr>
              </tfoot>
            </table>
          </div>

          <!-- Trend -->
          <div v-else-if="result.type === 'trend'" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Period</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">{{ metricFields[result.metric] || result.metric }}</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">vs Previous</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result.rows" :key="i" class="border-b border-[#1490A8]/50 hover:bg-[#0C1829]/30 transition-colors">
                  <td class="px-6 py-3 text-white font-mono text-xs">{{ row.period }}</td>
                  <td class="px-6 py-3 text-right text-blue-300 font-mono text-xs">{{ fmt(row.value) }}</td>
                  <td class="px-6 py-3 text-right text-xs">
                    <span v-if="i > 0" :class="getTrendChange(result.rows, i) >= 0 ? 'text-green-400' : 'text-red-400'">
                      {{ getTrendChange(result.rows, i) >= 0 ? '▲' : '▼' }} {{ Math.abs(getTrendChange(result.rows, i)) }}%
                    </span>
                    <span v-else class="text-gray-600">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Matrix -->
          <div v-else-if="result.type === 'matrix'" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-4 py-3 sticky left-0 bg-[#0C1829]">
                    {{ fields[result.dim1] || result.dim1 }}
                  </th>
                  <th v-for="col in result.columns" :key="col" class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-4 py-3 whitespace-nowrap">
                    {{ col }}
                  </th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-4 py-3">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result.rows" :key="i" class="border-b border-[#1490A8]/50 hover:bg-[#0C1829]/30 transition-colors">
                  <td class="px-4 py-2.5 text-white font-medium text-xs sticky left-0 bg-[#0C1829]">{{ row.label }}</td>
                  <td v-for="col in result.columns" :key="col" class="px-4 py-2.5 text-right text-gray-300 font-mono text-xs">
                    {{ fmt(row[col] || 0) }}
                  </td>
                  <td class="px-4 py-2.5 text-right text-blue-300 font-bold font-mono text-xs">
                    {{ fmt(result.columns.reduce((s,c)=>s+(row[c]||0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Period Comparison -->
          <div v-else-if="result.type === 'period_comparison'" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Label</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Period 1</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Period 2</th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-6 py-3">Change %</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result.rows" :key="i" class="border-b border-[#1490A8]/50 hover:bg-[#0C1829]/30 transition-colors">
                  <td class="px-6 py-3 text-white font-medium">{{ row.label }}</td>
                  <td class="px-6 py-3 text-right text-blue-300 font-mono text-xs">{{ fmt(row.period1) }}</td>
                  <td class="px-6 py-3 text-right text-indigo-300 font-mono text-xs">{{ fmt(row.period2) }}</td>
                  <td class="px-6 py-3 text-right text-xs">
                    <span v-if="row.change !== null" :class="row.change >= 0 ? 'text-green-400' : 'text-red-400'">
                      {{ row.change >= 0 ? '▲' : '▼' }} {{ Math.abs(row.change) }}%
                    </span>
                    <span v-else class="text-gray-600">N/A</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Two Factors Trend -->
          <div v-else-if="result.type === 'two_factors_trend'" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-semibold text-blue-400 uppercase tracking-widest px-4 py-3 sticky left-0 bg-[#0C1829]">
                    {{ fields[result.dim1] || result.dim1 }} / {{ fields[result.dim2] || result.dim2 }}
                  </th>
                  <th v-for="p in result.periods" :key="p" class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-3 py-3 whitespace-nowrap">
                    {{ p }}
                  </th>
                  <th class="text-right text-xs font-semibold text-blue-400 uppercase tracking-widest px-4 py-3">Total</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(parent, pi) in result.rows" :key="pi">
                  <tr class="border-b border-blue-700/50 bg-[#0C1829]/50 cursor-pointer hover:bg-gray-700/50 transition-colors"
                    @click="toggleExpand(parent.label)">
                    <td class="px-4 py-2.5 text-white font-bold text-xs sticky left-0 bg-[#0C1829]">
                      <span class="mr-1">{{ expanded.has(parent.label) ? '▾' : '▸' }}</span>
                      {{ parent.label }}
                    </td>
                    <td v-for="p in result.periods" :key="p" class="px-3 py-2.5 text-right font-bold font-mono text-xs">
                      <span class="text-white">{{ fmt(parent.cells[p]?.value || 0) }}</span>
                      <span v-if="parent.cells[p]?.gr" :class="parent.cells[p].gr >= 0 ? 'text-green-400' : 'text-red-400'" class="block text-xs">
                        {{ parent.cells[p].gr >= 0 ? '▲' : '▼' }}{{ Math.abs(parent.cells[p].gr) }}%
                      </span>
                    </td>
                    <td class="px-4 py-2.5 text-right text-blue-300 font-bold font-mono text-xs">{{ fmt(parent.total) }}</td>
                  </tr>
                  <template v-if="expanded.has(parent.label)">
                    <tr v-for="(child, ci) in parent.children" :key="ci"
                      class="border-b border-[#1490A8]/50 hover:bg-[#0C1829]/20 transition-colors">
                      <td class="px-4 py-2 text-gray-300 text-xs sticky left-0 bg-[#0C1829] pl-8">{{ child.label }}</td>
                      <td v-for="p in result.periods" :key="p" class="px-3 py-2 text-right text-gray-400 font-mono text-xs">
                        {{ fmt(child.cells[p]?.value || 0) }}
                      </td>
                      <td class="px-4 py-2 text-right text-gray-400 font-mono text-xs">{{ fmt(child.total) }}</td>
                    </tr>
                  </template>
                </template>
              </tbody>
            </table>
          </div>

        </div>
      </div>
    </div>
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

const running    = ref(false)
const exporting  = ref(false)
const result     = ref(null)
const expanded   = ref(new Set())
const chartCanvas= ref(null)
let chartInstance = null

let Chart = null
async function loadChart() {
  if (Chart) return
  await new Promise((res, rej) => {
    if (window.Chart) { Chart = window.Chart; res(); return }
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'
    s.onload = () => { Chart = window.Chart; res() }
    s.onerror = rej
    document.head.appendChild(s)
  })
}

const COLORS = ['#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#ec4899','#84cc16','#f97316','#6366f1','#14b8a6','#a855f7','#fb923c','#22d3ee','#e879f9']
function alpha(hex, a) {
  const r = parseInt(hex.slice(1,3),16), g = parseInt(hex.slice(3,5),16), b = parseInt(hex.slice(5,7),16)
  return `rgba(${r},${g},${b},${a})`
}

const showChart = computed(() => result.value && ['single_dimension','trend','matrix','period_comparison','two_factors_trend'].includes(result.value?.type))

watch(result, async (val) => {
  if (!val) { destroyChart(); return }
  await nextTick()
  await loadChart()
  await nextTick()
  renderChart(val)
})

function destroyChart() { if (chartInstance) { chartInstance.destroy(); chartInstance = null } }

function chartDefaults() {
  return {
    responsive: true, maintainAspectRatio: false,
    plugins: {
      legend: { labels: { color: '#9ca3af', font: { size: 11 } } },
      tooltip: { callbacks: { label: ctx => ' ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 2 }) } }
    },
    scales: {
      x: { ticks: { color: '#ffffff', font: { size: 12 } }, grid: { color: '#1f2937' } },
      y: { ticks: { color: '#ffffff', font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US', { maximumFractionDigits: 0 }) }, grid: { color: '#1f2937' } }
    }
  }
}

function renderChart(data) {
  destroyChart()
  if (!chartCanvas.value) return
  const ctx = chartCanvas.value.getContext('2d')

  if (data.type === 'single_dimension') {
    const rows = [...data.rows].slice(0, 20)
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels: rows.map(r => r.label), datasets: [{ label: 'Value', data: rows.map(r => parseFloat(r.value)||0), backgroundColor: rows.map((_,i) => alpha(COLORS[i%COLORS.length], 0.85)), borderColor: rows.map((_,i) => COLORS[i%COLORS.length]), borderWidth:1, borderRadius:4 }] },
      options: { ...chartDefaults(), indexAxis:'y', plugins:{ ...chartDefaults().plugins, legend:{display:false} } }
    })
  } else if (data.type === 'trend') {
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: { labels: data.rows.map(r => r.period), datasets: [{ label: props.metricFields[data.metric]||data.metric, data: data.rows.map(r => parseFloat(r.value)||0), borderColor:'#3b82f6', backgroundColor:alpha('#3b82f6',0.1), pointBackgroundColor:'#3b82f6', pointBorderColor:'#fff', pointRadius:5, fill:true, tension:0.3 }] },
      options: chartDefaults()
    })
  } else if (data.type === 'matrix') {
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels: data.rows.map(r=>r.label), datasets: (data.columns||[]).map((col,i) => ({ label:col, data:data.rows.map(r=>r[col]||0), backgroundColor:alpha(COLORS[i%COLORS.length],0.8), borderColor:COLORS[i%COLORS.length], borderWidth:1, borderRadius:2 })) },
      options: { ...chartDefaults(), scales:{ x:{stacked:true,ticks:{color:'#6b7280',font:{size:10}},grid:{color:'#1f2937'}}, y:{stacked:true,ticks:{color:'#6b7280',font:{size:10},callback:v=>Number(v).toLocaleString()},grid:{color:'#1f2937'}} } }
    })
  } else if (data.type === 'two_factors_trend') {
    chartInstance = new Chart(ctx, {
      type: 'line',
      data: { labels: data.periods||[], datasets: (data.rows||[]).map((row,i) => ({ label:row.label, data:(data.periods||[]).map(p=>row.cells[p]?.value||0), borderColor:COLORS[i%COLORS.length], backgroundColor:alpha(COLORS[i%COLORS.length],0.08), pointBackgroundColor:COLORS[i%COLORS.length], pointBorderColor:'#fff', pointRadius:4, fill:false, tension:0.3 })) },
      options: chartDefaults()
    })
  } else if (data.type === 'period_comparison') {
    const rows = data.rows||[]
    chartInstance = new Chart(ctx, {
      type: 'bar',
      data: { labels: rows.map(r=>r.label), datasets: [
        { label:`Period 1 (${data.period1.from} → ${data.period1.to})`, data:rows.map(r=>parseFloat(r.period1)||0), backgroundColor:alpha('#3b82f6',0.8), borderColor:'#3b82f6', borderWidth:1, borderRadius:3 },
        { label:`Period 2 (${data.period2.from} → ${data.period2.to})`, data:rows.map(r=>parseFloat(r.period2)||0), backgroundColor:alpha('#10b981',0.8), borderColor:'#10b981', borderWidth:1, borderRadius:3 }
      ]},
      options: chartDefaults()
    })
  }
}

const defaultDim = Object.keys(props.dimensionFields)[0] ?? 'revenue_stream'

const params = ref({
  report_type:  '',
  date_from:    '',
  date_to:      '',
  period:       'monthly',
  metric:       Object.keys(props.metricFields)[0] ?? 'interest_revenues_amount',
  dimension1:   defaultDim,
  dimension2:   Object.keys(props.dimensionFields)[1] ?? 'product_category',
  compare_from: '',
  compare_to:   '',
  top_n:        50,
})

const showPeriodSelector = computed(() => ['trend','two_factors_trend'].includes(params.value.report_type))
const showDimension1     = computed(() => ['single_dimension','matrix','period_comparison','two_factors_trend'].includes(params.value.report_type))
const showDimension2     = computed(() => ['matrix','two_factors_trend'].includes(params.value.report_type))
const dimension1Label    = computed(() => ({ matrix:'Dimension 1 (Rows)', two_factors_trend:'Factor 1 (Parent Rows)' }[params.value.report_type] ?? 'Dimension'))
const dimension2Label    = computed(() => ({ matrix:'Dimension 2 (Columns)', two_factors_trend:'Factor 2 (Sub Rows)' }[params.value.report_type] ?? 'Dimension 2'))
const resultTitle        = computed(() => props.reportTypes.find(r => r.key === params.value.report_type)?.label ?? 'Report Results')

async function runReport() {
  running.value = true; result.value = null; expanded.value = new Set()
  try {
    const { data } = await axios.post(route('company.revenues.run-report', { company: props.company.id }), params.value)
    result.value = data
  } catch(e) { console.error(e) } finally { running.value = false }
}

async function exportToExcel() {
  exporting.value = true
  try {
    const url = route('company.revenues.export-report', { company: props.company.id })
    const qs  = new URLSearchParams()
    Object.entries(params.value).forEach(([k, v]) => { if (v !== '' && v !== null && v !== undefined) qs.append(k, v) })
    const response = await axios.get(`${url}?${qs.toString()}`, { responseType: 'blob' })
    const blob = new Blob([response.data], { type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    const urlObj = URL.createObjectURL(blob)
    const link   = document.createElement('a')
    link.href     = urlObj
    const rt      = props.reportTypes.find(r => r.key === params.value.report_type)
    link.download = `${props.company.name}_Revenues_${rt?.label??'report'}_${params.value.date_from}_${params.value.date_to}.xlsx`
    link.click()
    URL.revokeObjectURL(urlObj)
  } catch(e) { console.error(e) } finally { exporting.value = false }
}

function fmt(val)             { return (parseFloat(val)||0).toLocaleString('en-US', { minimumFractionDigits:0, maximumFractionDigits:0 }) }
function getShare(value, rows){ const t=rows.reduce((s,r)=>s+parseFloat(r.value||0),0); return t>0?(parseFloat(value)/t)*100:0 }
function getTrendChange(rows,i){ const p=parseFloat(rows[i-1]?.value||0),c=parseFloat(rows[i]?.value||0); if(p===0) return null; return parseFloat(((c-p)/p*100).toFixed(2)) }
function toggleExpand(label)  { const s=new Set(expanded.value); s.has(label)?s.delete(label):s.add(label); expanded.value=s }
</script>
<template>
  <Head :title="`Revenues Dashboard — ${company.name}`" />
  <ZaveroLayout legacy>
    <div class="min-h-screen bg-[#0c203d] text-white">

      <!-- ── HEADER ── -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-7xl mx-auto px-1 sm:px-6 lg:px-2 py-3">
          <Link :href="`/companies/${company.id}`"
            class="flex items-center gap-2 text-sm text-white hover:text-white transition-colors mb-3 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
            Back to {{ company.name }}
          </Link>
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-3">
                <h1 class="text-2xl font-normal text-white">Revenues Dashboard</h1>
                <span class="text-xs font-normal bg-blue-700 text-blue-100 px-2.5 py-1 rounded-full uppercase tracking-widest">Revenues</span>
              </div>
              <p class="text-white text-sm mt-0.5">{{ company.name }} — Revenue intelligence</p>
              <!-- Date Range -->
              <div class="flex items-center gap-2 mt-2 bg-[#0C1829] border border-blue-400/50 rounded-lg px-3 py-2">
                <svg class="w-4 h-4 text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <input v-model="dateFrom" type="date" @change="loadDashboard"
                  class="bg-transparent text-white text-sm focus:outline-none w-32" />
                <span class="text-white text-xs">→</span>
                <input v-model="dateTo" type="date" @change="loadDashboard"
                  class="bg-transparent text-white text-sm focus:outline-none w-32" />
              </div>
            </div>

            <!-- Action buttons -->
            <div class="flex items-center gap-3 flex-wrap">
              <Link :href="`/companies/${company.id}/revenues/reports`"
                class="flex items-center gap-2 bg-blue-700 hover:bg-blue-600 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Full Reports
              </Link>
              <Link :href="`/companies/${company.id}/sales`"
                class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                Sales Dashboard
              </Link>
              <Link :href="`/companies/${company.id}/expenses`"
                class="flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm bg-amber-700 hover:bg-amber-600 text-white font-medium transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Expenses
              </Link>
              <Link :href="`/companies/${company.id}/revenues/upload`"
                class="flex items-center gap-2 bg-[#0C1829] hover:bg-gray-700 border border-blue-400/50 text-gray-300 text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Upload Data
              </Link>
            </div>
          </div>
        </div>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 text-center">
        <svg class="animate-spin w-10 h-10 text-blue-500 mx-auto mb-4" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
        </svg>
        <p class="text-white text-sm">Loading dashboard data...</p>
      </div>

      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-8">

        <!-- ══ SECTION 1 — REVENUE TYPE BREAKDOWN ══ -->
        <div>
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Revenue Breakdown by Type</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">

            <!-- Interest Revenues -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-blue-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-1">Interest Revenues</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.total_interest) }}</p>
              <p class="text-xs text-white mt-2">
                {{ kpis.total_revenues > 0 ? ((kpis.total_interest / kpis.total_revenues) * 100).toFixed(1) : 0 }}% of total
              </p>
            </div>

            <!-- Admin Fees -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-indigo-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-indigo-400 uppercase tracking-widest mb-1">Admin Fees</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.total_admin_fees) }}</p>
              <p class="text-xs text-white mt-2">
                {{ kpis.total_revenues > 0 ? ((kpis.total_admin_fees / kpis.total_revenues) * 100).toFixed(1) : 0 }}% of total
              </p>
            </div>

            <!-- Corridor Change -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-violet-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-violet-400 uppercase tracking-widest mb-1">Corridor Change</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.total_corridor) }}</p>
              <p class="text-xs text-white mt-2">
                {{ kpis.total_revenues > 0 ? ((kpis.total_corridor / kpis.total_revenues) * 100).toFixed(1) : 0 }}% of total
              </p>
            </div>

            <!-- Other Revenues -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-cyan-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-cyan-400 uppercase tracking-widest mb-1">Other Revenues</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.total_other) }}</p>
              <p class="text-xs text-white mt-2">
                {{ kpis.total_revenues > 0 ? ((kpis.total_other / kpis.total_revenues) * 100).toFixed(1) : 0 }}% of total
              </p>
            </div>

          </div>
        </div>

        <!-- ══ SECTION 2 — PERIOD KPI CARDS ══ -->
        <div>
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Period Performance</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">

            <!-- Last Month -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-1">Last Month in Range</p>
              <p class="text-xs text-white mb-2">{{ kpis.current_month_label }}</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.current_month) }}</p>
              <p class="text-xs text-white mt-1">Total Revenues</p>
              <div class="mt-3">
                <span :class="kpis.current_month_gr >= 0 ? 'text-green-400 bg-green-950/50' : 'text-red-400 bg-red-950/50'"
                  class="text-xs font-normal px-2 py-0.5 rounded-full">
                  {{ kpis.current_month_gr >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.current_month_gr) }}% vs prior month
                </span>
              </div>
            </div>

            <!-- Last 3 Months -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <p class="text-xs font-normal text-indigo-400 uppercase tracking-widest mb-1">Last 3 Months</p>
              <p class="text-xs text-white mb-2">{{ kpis.last_3_label }}</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.last_3_months) }}</p>
              <p class="text-xs text-white mt-1">Total Revenues</p>
              <div class="mt-3">
                <span :class="kpis.last_3_months_gr >= 0 ? 'text-green-400 bg-green-950/50' : 'text-red-400 bg-red-950/50'"
                  class="text-xs font-normal px-2 py-0.5 rounded-full">
                  {{ kpis.last_3_months_gr >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.last_3_months_gr) }}% vs prior 3M
                </span>
              </div>
            </div>

            <!-- YTD -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <p class="text-xs font-normal text-cyan-400 uppercase tracking-widest mb-1">Year to Date</p>
              <p class="text-xs text-white mb-2">{{ kpis.ytd_label }}</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.ytd) }}</p>
              <p class="text-xs text-white mt-1">Total Revenues</p>
              <div class="mt-3">
                <span class="text-xs font-normal px-2 py-0.5 rounded-full text-blue-400 bg-blue-950/50">
                  {{ kpis.avg_monthly > 0 ? fmt(kpis.avg_monthly) + ' / mo avg' : '—' }}
                </span>
              </div>
            </div>

            <!-- Active Customers -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5">
              <p class="text-xs font-normal text-amber-400 uppercase tracking-widest mb-3">Active Customers</p>
              <p class="text-3xl font-normal text-white">{{ kpis.active_customers?.toLocaleString() ?? '—' }}</p>
              <p class="text-xs text-white mt-1">Customers in period</p>
            </div>

            <!-- Revenue Streams -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5">
              <p class="text-xs font-normal text-emerald-400 uppercase tracking-widest mb-3">Revenue Streams</p>
              <p class="text-3xl font-normal text-white">{{ kpis.active_streams?.toLocaleString() ?? '—' }}</p>
              <p class="text-xs text-white mt-1">Active streams in period</p>
            </div>

            <!-- Best Month -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5">
              <p class="text-xs font-normal text-rose-400 uppercase tracking-widest mb-3">Best Revenue Month</p>
              <p class="text-3xl font-normal text-white">{{ kpis.best_month_label ?? '—' }}</p>
              <p class="text-xs text-white mt-1">{{ fmt(kpis.best_month_value) }}</p>
              <p class="text-xs text-white mt-2">Worst: {{ kpis.worst_month_label ?? '—' }}</p>
            </div>

          </div>

          <!-- Stacked Monthly Trend Chart -->
          <div class="mt-4 bg-[#0C1829] border border-[#1490A8] rounded-xl p-6">
            <div class="flex items-center justify-between mb-4">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest">Monthly Revenue Trend</p>
              <div class="flex items-center gap-4 text-xs text-white">
                <span class="flex items-center gap-1.5"><span class="w-3 h-1 bg-blue-500 inline-block rounded"></span> Interest</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-1 bg-indigo-400 inline-block rounded"></span> Admin Fees</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-1 bg-violet-400 inline-block rounded"></span> Corridor</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-1 bg-cyan-400 inline-block rounded"></span> Other</span>
              </div>
            </div>
            <div style="height:280px">
              <canvas ref="trendChartCanvas"></canvas>
            </div>
          </div>
        </div>

        <!-- ══ SECTION 3 — BREAKDOWN ANALYSIS ══ -->
        <div v-if="breakdowns.length > 0">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Revenue Breakdown Analysis</p>
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div v-for="(bd, idx) in breakdowns" :key="bd.field"
              class="bg-[#0C1829] border border-[#1490A8] rounded-xl overflow-hidden">
              <div class="px-6 py-4 border-b border-[#1490A8] flex items-center justify-between">
                <p class="text-sm font-normal text-white">{{ bd.label }} Breakdown</p>
                <div class="flex items-center bg-[#0C1829] rounded-lg p-0.5">
                  <button @click="onTabChange(bd, idx)"
                    :class="bd.tab === 'chart' ? 'bg-gray-700 text-white' : 'text-white hover:text-gray-300'"
                    class="flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                    Chart
                  </button>
                  <button @click="bd.tab = 'table'"
                    :class="bd.tab === 'table' ? 'bg-gray-700 text-white' : 'text-white hover:text-gray-300'"
                    class="flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                    Table
                  </button>
                </div>
              </div>

              <div v-if="bd.tab === 'chart'" class="p-6">
                <div style="height:300px" class="flex items-center justify-center">
                  <canvas :id="`breakdown-chart-${idx}`"></canvas>
                </div>
              </div>

              <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="border-b border-[#1490A8]">
                      <th class="text-left text-xs font-normal text-blue-400 uppercase px-5 py-3">{{ bd.label }}</th>
                      <th class="text-right text-xs font-normal text-blue-400 uppercase px-5 py-3">Total Revenues</th>
                      <th class="text-right text-xs font-normal text-blue-400 uppercase px-5 py-3">% Share</th>
                      <th class="text-right text-xs font-normal text-blue-400 uppercase px-5 py-3">Accum %</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-800">
                    <tr v-for="(row, ri) in bd.rows" :key="ri" class="hover:bg-[#0C1829]/50 transition-colors">
                      <td class="px-5 py-2.5 text-white text-sm">{{ row.label }}</td>
                      <td class="px-5 py-2.5 text-right text-blue-400 font-normal text-sm">{{ fmt(row.value) }}</td>
                      <td class="px-5 py-2.5 text-right text-white text-xs">{{ row.pct }}%</td>
                      <td class="px-5 py-2.5 text-right text-xs">
                        <span class="text-blue-400 font-normal">{{ row.accum }}%</span>
                      </td>
                    </tr>
                  </tbody>
                  <tfoot>
                    <tr class="border-t-2 border-blue-400/50 bg-[#0C1829]/50">
                      <td class="px-5 py-2.5 text-white font-normal text-sm">Total</td>
                      <td class="px-5 py-2.5 text-right text-white font-normal text-sm">{{ fmt(bd.rows.reduce((s,r) => s + r.value, 0)) }}</td>
                      <td class="px-5 py-2.5 text-right text-white text-xs">100%</td>
                      <td class="px-5 py-2.5 text-right text-blue-400 font-normal text-xs">100%</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- ══ SECTION 4 — TOP PERFORMERS ══ -->
        <div v-if="topAchievers.length > 0">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Top Revenue Performers</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <div v-for="achiever in topAchievers" :key="achiever.field"
              class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 hover:border-blue-800/50 transition-all">
              <div class="flex items-start justify-between mb-3">
                <p class="text-xs font-normal text-white uppercase tracking-widest">Top {{ achiever.label }}</p>
                <button @click="openTakeaway(achiever)"
                  class="flex items-center gap-1 text-xs font-normal bg-blue-600/20 hover:bg-blue-600/40 text-blue-400 px-2.5 py-1 rounded-lg transition-colors">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  Takeaways
                </button>
              </div>
              <p class="text-lg font-normal text-white truncate">{{ achiever.top_label }}</p>
              <p class="text-2xl font-normal text-blue-400 mt-1">{{ fmt(achiever.top_value) }}</p>
              <div class="mt-3 w-full h-1.5 bg-[#0C1829] rounded-full overflow-hidden">
                <div class="h-full rounded-full" style="width:100%; background: linear-gradient(90deg, #1d4ed8, #60a5fa)"></div>
              </div>
              <p class="text-xs text-white mt-1.5">{{ achiever.total_items }} total {{ achiever.label.toLowerCase() }}s</p>
            </div>
          </div>
        </div>

        <!-- ══ SECTION 5 — AUTO INSIGHTS ══ -->
        <div v-if="insights.length > 0">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Auto Insights & Alerts</p>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div v-for="(insight, i) in insights" :key="i"
              :class="{
                'bg-green-950/30 border-green-800/60':   insight.type === 'positive',
                'bg-yellow-950/30 border-yellow-800/60': insight.type === 'warning',
                'bg-red-950/30 border-red-800/60':       insight.type === 'danger',
              }"
              class="rounded-xl border p-4 flex gap-3">
              <span class="text-2xl flex-shrink-0 mt-0.5">{{ insight.icon }}</span>
              <div>
                <p class="text-sm font-normal text-white">{{ insight.title }}</p>
                <p class="text-xs text-white mt-1 leading-relaxed">{{ insight.body }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- ══ SECTION 6 — ANALYST NOTES ══ -->
        <div>
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Analyst Notes</p>
          <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-6">

            <!-- Existing notes -->
            <div v-if="notes.length > 0" class="space-y-4 mb-6">
              <div v-for="note in notes" :key="note.id"
                class="bg-[#0C1829] rounded-xl border border-blue-400/50 p-4">
                <div class="flex items-center justify-between mb-2">
                  <span class="text-xs text-white">{{ note.author }} · {{ note.updated_at ? new Date(note.updated_at).toLocaleDateString() : '' }}</span>
                  <div class="flex items-center gap-2">
                    <button @click="startEdit(note)" class="text-xs text-blue-400 hover:text-blue-300 transition-colors">Edit</button>
                    <button @click="deleteNote(note.id)" class="text-xs text-red-400 hover:text-red-300 transition-colors">Delete</button>
                  </div>
                </div>
                <div v-if="editingNoteId !== note.id" class="prose-dark text-sm text-gray-300" v-html="cleanHtml(note.note)"></div>
                <template v-else>
                  <div :ref="setEditorEl" contenteditable="true"
                    class="editor-area min-h-[100px] text-sm text-gray-100 bg-[#0C1829] rounded-lg p-3 border border-blue-400/50 focus:border-blue-500 focus:outline-none"
                    @input="onEditorInput" @keydown="onEditorKeydown"
                    data-placeholder="Edit your note...">
                  </div>
                  <div class="flex gap-2 mt-2">
                    <button @click="saveNote" :disabled="savingNote"
                      class="text-xs bg-blue-700 hover:bg-blue-600 text-white px-4 py-1.5 rounded-lg transition-colors disabled:opacity-50">
                      {{ savingNote ? 'Saving...' : 'Save' }}
                    </button>
                    <button @click="cancelEdit" class="text-xs bg-gray-700 hover:bg-gray-600 text-gray-300 px-4 py-1.5 rounded-lg transition-colors">
                      Cancel
                    </button>
                  </div>
                </template>
              </div>
            </div>

            <!-- New note editor -->
            <div v-if="editingNoteId === null">
              <p class="text-xs text-white mb-3">Add a new note for this period</p>
              <div :ref="setEditorEl" contenteditable="true"
                class="editor-area min-h-[120px] text-sm text-gray-100 bg-[#0C1829] rounded-lg p-4 border border-blue-400/50 focus:border-blue-500 focus:outline-none mb-3"
                @input="onEditorInput" @keydown="onEditorKeydown"
                data-placeholder="Write your revenue analysis notes here...">
              </div>
              <div class="flex items-center gap-3">
                <button @click="saveNote" :disabled="savingNote"
                  class="flex items-center gap-2 bg-blue-700 hover:bg-blue-600 disabled:opacity-50 text-white text-sm font-medium px-6 py-2.5 rounded-lg transition-colors">
                  {{ savingNote ? 'Saving...' : 'Save Note' }}
                </button>
                <span v-if="noteSaved" class="text-xs text-green-400">✓ Saved</span>
              </div>
            </div>

          </div>
        </div>

      </div>

      <!-- ── TAKEAWAY POPUP ── -->
      <Teleport to="body">
        <div v-if="takeawayPopup" class="fixed inset-0 bg-black/75 flex items-center justify-center z-50 p-4" @click.self="takeawayPopup = null">
          <div class="bg-[#0c203d] border border-blue-400/50 rounded-2xl w-full max-w-lg shadow-2xl overflow-hidden" style="max-height:85vh">
            <div class="flex items-center justify-between px-5 py-4 border-b border-[#1490A8]">
              <p class="text-white font-normal text-sm">Top {{ takeawayPopup.label }}</p>
              <button @click="takeawayPopup = null" class="text-white hover:text-white transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
              </button>
            </div>

            <div v-if="takeawayLoading" class="flex items-center justify-center py-12">
              <svg class="animate-spin w-8 h-8 text-cyan-400" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
            </div>

            <div v-else-if="takeawayData" class="overflow-y-auto p-5 space-y-4" style="max-height:calc(85vh - 60px)">
              <!-- Stats -->
              <div class="bg-blue-950/30 border border-blue-800/50 rounded-xl p-4">
                <p class="text-xs font-normal text-cyan-400 uppercase tracking-widest mb-3">
                  {{ takeawaySelected ?? takeawayData.selected_value }}
                </p>
                <div class="grid grid-cols-2 gap-2">
                  <div v-for="stat in takeawayData.stats" :key="stat.label"
                    class="bg-[#0C1829]/60 rounded-lg px-3 py-2">
                    <p class="text-xs text-white">{{ stat.label }}</p>
                    <p class="text-sm font-normal text-white">{{ stat.value }}</p>
                  </div>
                </div>
              </div>
              <!-- Ranking -->
              <div>
                <p class="text-xs font-normal text-white uppercase tracking-widest mb-2">All {{ takeawayPopup.label }}s</p>
                <div class="space-y-1.5">
                  <button v-for="(r, i) in takeawayData.ranking" :key="i"
                    @click="drillDown(r.label)"
                    :class="r.label === (takeawaySelected ?? takeawayData.selected_value)
                      ? 'border-blue-600 bg-blue-900/30'
                      : 'border-[#1490A8] hover:border-blue-400/50'"
                    class="w-full text-left flex items-center gap-3 px-3 py-2 rounded-lg border transition-colors">
                    <span class="text-xs font-normal text-blue-400 w-5">{{ i + 1 }}</span>
                    <span class="flex-1 text-white text-sm truncate">{{ r.label }}</span>
                    <span class="text-white font-mono text-sm">{{ fmt(r.value) }}</span>
                    <span class="text-white text-sm">{{ r.pct }}%</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </Teleport>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { ref, onMounted, nextTick } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:         Object,
  defaultDateFrom: String,
  defaultDateTo:   String,
  dimensionFields: { type: Object, default: () => ({}) },
})

const loading          = ref(true)
const dateFrom         = ref(props.defaultDateFrom)
const dateTo           = ref(props.defaultDateTo)
const kpis             = ref({})
const breakdowns       = ref([])
const topAchievers     = ref([])
const insights         = ref([])
const notes            = ref([])
const savingNote       = ref(false)
const noteSaved        = ref(false)
const takeawayPopup    = ref(null)
const takeawayData     = ref(null)
const takeawayLoading  = ref(false)
const takeawaySelected = ref(null)
const trendChartCanvas = ref(null)

let Chart = null
let trendChart = null
const breakdownCharts = {}

const PALETTE = ['#3b82f6','#6366f1','#8b5cf6','#06b6d4','#10b981','#f59e0b','#ef4444','#ec4899','#84cc16','#f97316','#14b8a6','#a855f7','#fb923c','#22d3ee','#e879f9']

async function loadChartJs() {
  if (Chart) return
  await new Promise((resolve, reject) => {
    if (window.Chart) { Chart = window.Chart; resolve(); return }
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'
    s.onload = () => { Chart = window.Chart; resolve() }
    s.onerror = reject
    document.head.appendChild(s)
  })
}

function alpha(hex, a) {
  const r = parseInt(hex.slice(1,3),16), g = parseInt(hex.slice(3,5),16), b = parseInt(hex.slice(5,7),16)
  return `rgba(${r},${g},${b},${a})`
}
function compactNum(n) {
  if (n >= 1e9) return (n/1e9).toFixed(1) + 'B'
  if (n >= 1e6) return (n/1e6).toFixed(1) + 'M'
  if (n >= 1e3) return (n/1e3).toFixed(0) + 'K'
  return n.toFixed(0)
}
function fmt(val) {
  return (parseFloat(val) || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

async function loadDashboard() {
  loading.value = true
  destroyAllCharts()
  try {
    const { data } = await axios.get(
      route('company.revenues.dashboard-data', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    kpis.value         = data.kpis
    breakdowns.value   = (data.breakdowns || []).map(bd => ({ ...bd, tab: 'chart' }))
    topAchievers.value = data.top_achievers || []
    insights.value     = data.insights || []
    loadNotes()

    loading.value = false
    await nextTick()
    await loadChartJs()
    await nextTick()

    setTimeout(() => {
      renderTrendChart(data.monthly_trend || [])
      renderAllBreakdownCharts()
    }, 100)

  } catch(e) {
    console.error(e)
    loading.value = false
  }
}

function destroyAllCharts() {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  Object.values(breakdownCharts).forEach(c => c?.destroy())
  Object.keys(breakdownCharts).forEach(k => delete breakdownCharts[k])
}

function onTabChange(bd, idx) {
  bd.tab = 'chart'
  nextTick(() => setTimeout(() => renderSingleBreakdownChart(bd, idx), 50))
}

function renderTrendChart(rows) {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  const canvas = trendChartCanvas.value
  if (!canvas || !rows.length) return
  const ctx = canvas.getContext('2d')

  trendChart = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: rows.map(r => r.period),
      datasets: [
        { label: 'Interest',   data: rows.map(r => r.interest),   backgroundColor: alpha('#3b82f6', 0.8), borderRadius: 2 },
        { label: 'Admin Fees', data: rows.map(r => r.admin_fees), backgroundColor: alpha('#6366f1', 0.8), borderRadius: 2 },
        { label: 'Corridor',   data: rows.map(r => r.corridor),   backgroundColor: alpha('#8b5cf6', 0.8), borderRadius: 2 },
        { label: 'Other',      data: rows.map(r => r.other),      backgroundColor: alpha('#06b6d4', 0.8), borderRadius: 2 },
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: '#9ca3af', font: { size: 13 } } },
        tooltip: {
          callbacks: {
            label: ctx => ` ${ctx.dataset.label}: ${Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })}`
          }
        }
      },
      scales: {
        x: { stacked: true, ticks: { color: '#ffffff', font: { size: 12 } }, grid: { color: '#1f2937' } },
        y: { stacked: true, ticks: { color: '#ffffff', font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: '#1f2937' } },
      }
    }
  })
}

function renderAllBreakdownCharts() {
  breakdowns.value.forEach((bd, idx) => { if (bd.tab === 'chart') renderSingleBreakdownChart(bd, idx) })
}

function renderSingleBreakdownChart(bd, idx) {
  if (breakdownCharts[idx]) { breakdownCharts[idx].destroy(); delete breakdownCharts[idx] }
  const canvas = document.getElementById(`breakdown-chart-${idx}`)
  if (!canvas) return
  const ctx  = canvas.getContext('2d')
  const rows  = bd.rows.slice(0, 12)
  const total = rows.reduce((s, r) => s + r.value, 0)

  breakdownCharts[idx] = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: rows.map(r => r.label),
      datasets: [{
        data: rows.map(r => r.value),
        backgroundColor: rows.map((_, i) => alpha(PALETTE[i % PALETTE.length], 0.85)),
        borderColor: rows.map((_, i) => PALETTE[i % PALETTE.length]),
        borderWidth: 1.5, hoverOffset: 12,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false, cutout: '62%',
      plugins: {
        legend: {
          position: 'right',
          labels: {
            color: '#ffffff', font: { size: 13 }, padding: 12,
            usePointStyle: true, pointStyleWidth: 10,
            generateLabels: (chart) => chart.data.labels.map((label, i) => {
              const val = chart.data.datasets[0].data[i]
              const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0
              return { text: `${label}  ${pct}%`, fillStyle: PALETTE[i % PALETTE.length], strokeStyle: PALETTE[i % PALETTE.length], fontColor: '#ffffff', pointStyle: 'rect', index: i }
            })
          }
        },
        tooltip: {
          callbacks: {
            label: ctx => {
              const val = ctx.raw
              const pct = total > 0 ? ((val/total)*100).toFixed(1) : 0
              return ` ${ctx.label}: ${Number(val).toLocaleString('en-US', { maximumFractionDigits: 0 })} (${pct}%)`
            }
          }
        }
      },
      animation: { animateRotate: true, animateScale: true, duration: 700 }
    },
    plugins: [{
      id: 'centerText',
      afterDraw(chart) {
        const { ctx, chartArea } = chart
        if (!chartArea) return
        const cx = (chartArea.left + chartArea.right) / 2
        const cy = (chartArea.top + chartArea.bottom) / 2
        ctx.save()
        ctx.font = 'normal 12px sans-serif'; ctx.fillStyle = '#6b7280'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'
        ctx.fillText('TOTAL', cx, cy - 9)
        ctx.font = 'normal 13px sans-serif'; ctx.fillStyle = '#ffffff'
        ctx.fillText(compactNum(total), cx, cy + 8)
        ctx.restore()
      }
    }]
  })
}

// ── Takeaway ──
async function openTakeaway(achiever) {
  takeawayPopup.value = achiever; takeawaySelected.value = null
  takeawayData.value = null; takeawayLoading.value = true
  await fetchTakeaway(achiever.field, null)
}
async function drillDown(itemLabel) {
  takeawaySelected.value = itemLabel; takeawayLoading.value = true
  await fetchTakeaway(takeawayPopup.value.field, itemLabel)
}
async function fetchTakeaway(field, selectedValue) {
  try {
    const { data } = await axios.get(
      route('company.revenues.takeaway', { company: props.company.id }),
      { params: { field, selected_value: selectedValue, date_from: dateFrom.value, date_to: dateTo.value } }
    )
    takeawayData.value = data
  } catch(e) { console.error(e) }
  finally { takeawayLoading.value = false }
}

// ── Notes ──
const editorEl      = ref(null)
// The inline editor sits inside the notes list (v-for). A plain ref there would turn into a LIST
// and clicking Edit would fail, so this function keeps editorEl pointing at the one real element.
function setEditorEl(el) { if (el) editorEl.value = el }
const editingNoteId = ref(null)

async function loadNotes() {
  try {
    const { data } = await axios.get(
      route('company.revenues.get-notes', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    notes.value = data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => { if (editorEl.value) { editorEl.value.innerHTML = cleanHtml(n.note); editorEl.value.focus() } })
}
function cancelEdit() {
  editingNoteId.value = null
  if (editorEl.value) editorEl.value.innerHTML = ''
}
async function deleteNote(id) {
  if (!confirm('Delete this note?')) return
  try {
    await axios.delete(route('company.revenues.destroy-note', { company: props.company.id, note: id }))
    await loadNotes()
  } catch(e) { console.error(e) }
}
async function saveNote() {
  const html = editorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true; noteSaved.value = false
  try {
    if (editingNoteId.value) {
      await axios.put(route('company.revenues.update-note', { company: props.company.id, note: editingNoteId.value }), { note: html })
    } else {
      await axios.post(route('company.revenues.store-note', { company: props.company.id }), { date_from: dateFrom.value, date_to: dateTo.value, note: html })
    }
    noteSaved.value = true; editingNoteId.value = null
    if (editorEl.value) editorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => noteSaved.value = false, 3000)
  } catch(e) { console.error(e) }
  finally { savingNote.value = false }
}

function onEditorInput() {}
function onEditorKeydown(e) {
  if (e.key === 'Tab') { e.preventDefault(); document.execCommand('insertHTML', false, '&nbsp;&nbsp;&nbsp;&nbsp;') }
}

onMounted(() => loadDashboard())
</script>

<style>
.editor-area:empty:before { content: attr(data-placeholder); color: var(--faint); pointer-events: none; }
.prose-dark h1, .editor-area h1 { font-size:1.4em; font-weight:400; color:var(--ink); margin:12px 0 6px; }
.prose-dark h2, .editor-area h2 { font-size:1.2em; font-weight:400; color:var(--ink); margin:10px 0 4px; }
.prose-dark p,  .editor-area p  { margin: 4px 0; }
.prose-dark ul, .editor-area ul { list-style:disc; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark ol, .editor-area ol { list-style:decimal; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark blockquote, .editor-area blockquote { border-left:3px solid #3b82f6; padding-left:12px; color:var(--mute); font-style:italic; margin:8px 0; }
.editor-area:focus { outline: none; }
</style>
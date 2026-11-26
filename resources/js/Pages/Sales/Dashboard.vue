<template>
  <Head :title="`Loan Portfolio Dashboard — ${company.name}`" />
  <ZaveroLayout legacy>
    <div class="min-h-screen bg-[#0c203d] text-white">

      <!-- ── HEADER ── -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-7xl mx-auto px-1 sm:px-6 lg:px-2 py-3">
      <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <h1 class="text-2xl font-normal text-white">Loan Portfolio Dashboard</h1>
              <p class="text-gray-400 text-sm mt-0.5">{{ company.name }} — Real-time portfolio intelligence</p>
                  <!-- Date Range -->
              <div class="flex items-center gap-2 mt-2 bg-[#0C1829] border border-blue-700/50 rounded-lg px-3 py-2">
                <svg class="w-4 h-4 text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <input v-model="dateFrom" type="date" @change="loadDashboard"
                  class="bg-transparent text-white text-sm focus:outline-none w-32" />
                <span class="text-cyan-300 text-xs">→</span>
                <input v-model="dateTo" type="date" @change="loadDashboard"
                  class="bg-transparent text-white text-sm focus:outline-none w-32" />
              </div>
              
            </div>
            <!-- Action buttons -->
            
            <div class="flex items-center  gap-3 flex-wrap">
           
              <!-- Reports button -->
              <Link :href="`/companies/${company.id}/sales/reports`"
                class="flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Full Reports
              </Link>
              <!-- Profitability button -->
              <Link :href="`/companies/${company.id}/profitability`"
                class="flex items-center gap-2 bg-emerald-700 hover:bg-emerald-600 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Profitability
              </Link>
              <!-- Expense Dashboard -->
              <Link :href="`/companies/${company.id}/expenses`"
                class="flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm bg-amber-700 hover:bg-amber-600 text-white font-medium transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Expense
              </Link>
                <!-- <a :href="`/companies/${company.id}/profitability`"
                class="flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm bg-emerald-700 hover:bg-emerald-600 text-white font-medium transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                </svg>
                Profitability
              </a> -->
              <!-- Upload button -->
              <Link :href="`/companies/${company.id}/sales/upload`"
                class="flex items-center gap-2 bg-[#0C1829] hover:bg-blue-700 border border-blue-700/50 text-gray-300 text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Upload Data
              </Link>
                <Link :href="`/companies/${company.id}/financial-statements`"
                class="flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Financial Statements
              </Link>
            </div>
          </div>
        </div>
      </div>

      <!-- Loading overlay -->
      <div v-if="loading" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 text-center">
        <svg class="animate-spin w-10 h-10 text-blue-500 mx-auto mb-4" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
        </svg>
        <p class="text-gray-400 text-sm">Loading dashboard data...</p>
      </div>

      <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-8">

        <!-- ══════════════════════════════════════════
             SECTION 1 — SALES UPDATE KPI CARDS
        ═══════════════════════════════════════════ -->
        <div>
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Disbursement Update</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">

            <!-- Card: Current Month -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-blue-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-1">Last Month in Range</p>
              <p class="text-xs text-white mb-2">{{ kpis.current_month_label }}</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.current_month) }}</p>
              <p class="text-xs text-cyan-300 mt-1">Total Loan Disbursements</p>
              <div class="mt-3 flex items-center gap-2">
                <span :class="kpis.current_month_gr >= 0 ? 'text-green-400 bg-green-950/50' : 'text-red-400 bg-red-950/50'"
                  class="text-xs font-normal px-2 py-0.5 rounded-full">
                  {{ kpis.current_month_gr >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.current_month_gr) }}% vs prior month
                </span>
              </div>
            </div>

            <!-- Card: Last 3 Months -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-purple-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-purple-400 uppercase tracking-widest mb-1">Last 3 Months in Range</p>
              <p class="text-xs text-white mb-2">{{ kpis.last_3_label }}</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.last_3_months) }}</p>
              <p class="text-xs text-cyan-300 mt-1">Total Loan Disbursements</p>
              <div class="mt-3 flex items-center gap-2">
                <span :class="kpis.last_3_months_gr >= 0 ? 'text-green-400 bg-green-950/50' : 'text-red-400 bg-red-950/50'"
                  class="text-xs font-normal px-2 py-0.5 rounded-full">
                  {{ kpis.last_3_months_gr >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.last_3_months_gr) }}% vs prior 3M
                </span>
              </div>
            </div>

            <!-- Card: Year to Date -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-emerald-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-emerald-400 uppercase tracking-widest mb-1">Year to Date</p>
              <p class="text-xs text-white mb-2">{{ kpis.ytd_label }}</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.ytd) }}</p>
              <p class="text-xs text-cyan-300 mt-1">Total Loan Disbursements</p>
              <div class="mt-3 flex items-center gap-2">
                <span class="text-xs font-normal px-2 py-0.5 rounded-full text-blue-400 bg-blue-950/50">
                  {{ kpis.avg_monthly > 0 ? fmt(kpis.avg_monthly) + ' / mo avg' : '—' }}
                </span>
              </div>
            </div>

            <!-- Card: Avg Loan Size -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-amber-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-amber-400 uppercase tracking-widest mb-3">Avg Loan Size</p>
              <p class="text-3xl font-normal text-white">{{ fmt(kpis.avg_loan_size) }}</p>
              <p class="text-xs text-cyan-300 mt-1">Loan Amount ÷ Loan Count</p>
              <div class="mt-3">
                <span class="text-xs text-cyan-300">{{ kpis.total_loans?.toLocaleString() }} total loans</span>
              </div>
            </div>

            <!-- Card: Active Customers -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-cyan-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-cyan-400 uppercase tracking-widest mb-3">Active Customers</p>
              <p class="text-3xl font-normal text-white">{{ kpis.active_customers?.toLocaleString() ?? '—' }}</p>
              <p class="text-xs text-cyan-300 mt-1">Unique customers in period</p>
              <div class="mt-3">
                <span class="text-xs text-cyan-300">{{ kpis.total_customers?.toLocaleString() }} total ever</span>
              </div>
            </div>

            <!-- Card: Best Month -->
            <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 relative overflow-hidden">
              <div class="absolute top-0 right-0 w-24 h-24 bg-rose-600/5 rounded-full -translate-y-6 translate-x-6"></div>
              <p class="text-xs font-normal text-rose-400 uppercase tracking-widest mb-3">Best Month</p>
              <p class="text-3xl font-normal text-white">{{ kpis.best_month_label ?? '—' }}</p>
              <p class="text-xs text-cyan-300 mt-1">{{ fmt(kpis.best_month_value) }}</p>
              <div class="mt-3">
                <span class="text-xs text-cyan-300">Worst: {{ kpis.worst_month_label ?? '—' }}</span>
              </div>
            </div>

          </div>

          <!-- Monthly Trend Line Chart -->
          <div class="mt-4 bg-[#0C1829] border border-[#1490A8] rounded-xl p-6">
            <div class="flex items-center justify-between mb-4">
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest">Monthly Loan Disbursements Trend</p>
              <div class="flex items-center gap-4 text-xs text-cyan-300">
                <span class="flex items-center gap-1.5"><span class="w-3 h-0.5 bg-blue-400 inline-block rounded"></span> Disbursements</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-0.5 bg-emerald-400 inline-block rounded"></span> MoM Growth %</span>
              </div>
            </div>
            <div style="height:280px">
              <canvas ref="trendChartCanvas"></canvas>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════
             SECTION 2 — SALES BREAKDOWN ANALYSIS
        ═══════════════════════════════════════════ -->
        <div v-if="breakdowns.length > 0">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Portfolio Breakdown Analysis</p>
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div v-for="(bd, idx) in breakdowns" :key="bd.field"
              class="bg-[#0C1829] border border-[#1490A8] rounded-xl overflow-hidden">
              <div class="px-6 py-4 border-b border-[#1490A8] flex items-center justify-between">
                <p class="text-sm font-normal text-white">{{ bd.label }} Breakdown</p>
                <div class="flex items-center gap-2">
                  <!-- Export button -->
                  <button @click="exportBreakdown(bd)"
                    class="flex items-center gap-1.5 text-xs font-medium bg-emerald-700/30 hover:bg-emerald-700/60 text-emerald-400 px-3 py-1.5 rounded-lg transition-colors border border-emerald-800/50">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Export
                  </button>
                  <!-- Tab switcher -->
                  <div class="flex items-center bg-[#0C1829] rounded-lg p-0.5">
                  <button @click="onTabChange(bd, idx)"
                    :class="bd.tab === 'chart' ? 'bg-gray-700 text-white' : 'text-cyan-300 hover:text-gray-300'"
                    class="flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                    </svg>
                    Chart
                  </button>
                  <button @click="bd.tab = 'table'"
                    :class="bd.tab === 'table' ? 'bg-gray-700 text-white' : 'text-cyan-300 hover:text-gray-300'"
                    class="flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-md transition-all">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 4v16M6 4h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2z" />
                    </svg>
                    Table
                  </button>
                </div>
                </div><!-- end flex wrapper -->
              </div>

              <!-- Chart view -->
              <div v-if="bd.tab === 'chart'" class="p-6">
                <div style="height:300px" class="flex items-center justify-center">
                  <canvas :id="`breakdown-chart-${idx}`"></canvas>
                </div>
              </div>

              <!-- Table view -->
              <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="border-b border-[#1490A8]">
                      <th class="text-left text-xs font-normal text-blue-400 uppercase px-5 py-3">{{ bd.label }}</th>
                      <th class="text-right text-xs font-normal text-blue-400 uppercase px-5 py-3">Loan Amount</th>
                      <th class="text-right text-xs font-normal text-blue-400 uppercase px-5 py-3">% Share</th>
                      <th class="text-right text-xs font-normal text-blue-400 uppercase px-5 py-3">Accum %</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-800">
                    <tr v-for="(row, ri) in bd.rows" :key="ri" class="hover:bg-[#0C1829]/50 transition-colors">
                      <td class="px-5 py-2.5 text-white text-sm">{{ row.label }}</td>
                      <td class="px-5 py-2.5 text-right text-green-400 font-normal text-sm">{{ fmt(row.value) }}</td>
                      <td class="px-5 py-2.5 text-right text-gray-400 text-xs">{{ row.pct }}%</td>
                      <td class="px-5 py-2.5 text-right text-xs">
                        <span class="text-blue-400 font-normal">{{ row.accum }}%</span>
                      </td>
                    </tr>
                  </tbody>
                  <tfoot>
                    <tr class="border-t-2 border-blue-700/50 bg-[#0C1829]/50">
                      <td class="px-5 py-2.5 text-white font-normal text-sm">Total</td>
                      <td class="px-5 py-2.5 text-right text-white font-normal text-sm">{{ fmt(bd.rows.reduce((s,r) => s + r.value, 0)) }}</td>
                      <td class="px-5 py-2.5 text-right text-gray-400 text-xs">100%</td>
                      <td class="px-5 py-2.5 text-right text-blue-400 font-normal text-xs">100%</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════
             SECTION 3 — TOP ACHIEVERS
        ═══════════════════════════════════════════ -->
        <div v-if="topAchievers.length > 0">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Top Achievers</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <div v-for="achiever in topAchievers" :key="achiever.field"
              class="bg-[#0C1829] border border-[#1490A8] rounded-xl p-5 hover:border-blue-700/50 transition-all">
              <div class="flex items-start justify-between mb-3">
                <p class="text-xs font-normal text-cyan-300 uppercase tracking-widest">Top {{ achiever.label }}</p>
                <button @click="openTakeaway(achiever)"
                  class="flex items-center gap-1 text-xs font-normal bg-blue-600/20 hover:bg-blue-600/40 text-blue-400 px-2.5 py-1 rounded-lg transition-colors">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  Takeaways
                </button>
              </div>
              <p class="text-lg font-normal text-white truncate">{{ achiever.top_label }}</p>
              <p class="text-2xl font-normal text-green-400 mt-1">{{ fmt(achiever.top_value) }}</p>
              <!-- Progress bar -->
              <div class="mt-3 w-full h-1.5 bg-[#0C1829] rounded-full overflow-hidden">
                <div class="h-full rounded-full"
                  :style="`width:100%; background: linear-gradient(90deg, #3b82f6, #10b981)`">
                </div>
              </div>
              <p class="text-xs text-white mt-1.5">{{ achiever.total_items }} total {{ achiever.label.toLowerCase() }}s</p>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════
             SECTION 4 — CUSTOMER NATURE
        ═══════════════════════════════════════════ -->
        <div v-if="customerNature">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">Borrower Nature Analysis</p>
          <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
            <div v-for="(cat, key) in customerNature.categories" :key="key"
              :class="natureBg(cat.label)"
              class="rounded-xl border p-4 cursor-pointer hover:opacity-90 transition-opacity"
              @click="openNaturePopup(cat)">
              <p class="text-xs font-normal uppercase tracking-widest mb-2" :class="natureText(cat.label)">
                {{ natureLabel(cat.label) }}
              </p>
              <p class="text-3xl font-normal text-white">{{ cat.count }}</p>
              <p class="text-xs mt-2 font-normal" :class="natureText(cat.label)">
                {{ fmt(cat.total_sales) }}
              </p>
              <p class="text-xs text-white mt-1">Click for details</p>
            </div>
          </div>
          <!-- Retention metric -->
          <div v-if="customerNature" class="mt-3 bg-[#0C1829] border border-[#1490A8] rounded-xl px-6 py-4 flex flex-wrap gap-6">
            <div>
              <p class="text-xs text-cyan-300 uppercase tracking-widest">Retention Rate</p>
              <p class="text-xl font-normal text-white mt-0.5">{{ retentionRate }}%</p>
            </div>
            <div>
              <p class="text-xs text-cyan-300 uppercase tracking-widest">Churn (Dead)</p>
              <p class="text-xl font-normal text-red-400 mt-0.5">{{ customerNature.categories?.dead?.count ?? 0 }}</p>
            </div>
            <div>
              <p class="text-xs text-cyan-300 uppercase tracking-widest">Reactivated</p>
              <p class="text-xl font-normal text-purple-400 mt-0.5">{{ customerNature.categories?.stop_reactivated?.count ?? 0 }}</p>
            </div>
            <div>
              <p class="text-xs text-cyan-300 uppercase tracking-widest">New This Year</p>
              <p class="text-xl font-normal text-blue-400 mt-0.5">{{ customerNature.categories?.new?.count ?? 0 }}</p>
            </div>
          </div>
        </div>

        <!-- ══════════════════════════════════════════
             SECTION 5 — AUTO INSIGHTS & ALERTS
        ═══════════════════════════════════════════ -->
        <div v-if="insights.length > 0">
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">
            Auto Insights & Alerts
          </p>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div v-for="(insight, i) in insights" :key="i"
              :class="{
                'bg-green-950/30 border-green-800/60':  insight.type === 'positive',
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

        <!-- ══════════════════════════════════════════
             SECTION 6 — ANALYST NOTES (Rich Text)
        ═══════════════════════════════════════════ -->
        <div>
          <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-4">
            Analyst Notes
            <span class="text-white normal-case font-normal ml-2">
              Saved per date range — {{ dateFrom }} → {{ dateTo }}
            </span>
          </p>
          <div class="bg-[#0C1829] border border-[#1490A8] rounded-xl overflow-hidden">

            <!-- ── Saved Notes List ── -->
            <div v-if="notes.length > 0" class="divide-y divide-gray-800">
              <div v-for="(n, i) in notes" :key="n.id ?? i"
                class="p-5">
                <div class="flex items-center justify-between mb-3">
                  <div class="flex items-center gap-2">
                    <div class="w-7 h-7 rounded-full bg-blue-600 flex items-center justify-center text-xs font-normal text-white flex-shrink-0">
                      {{ (n.author ?? 'U').charAt(0).toUpperCase() }}
                    </div>
                    <div>
                      <p class="text-sm font-normal text-white">{{ n.author }}</p>
                      <p class="text-xs text-cyan-300">{{ n.updated_at ? new Date(n.updated_at).toLocaleDateString('en-GB', {day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}) : '' }}</p>
                    </div>
                  </div>
                  <!-- Edit / Delete buttons — only show for note owner -->
                  <div class="flex items-center gap-2">
                    <button @click="startEdit(n)"
                      class="flex items-center gap-1 text-xs text-blue-400 hover:text-blue-300 bg-blue-950/40 hover:bg-blue-950/70 px-3 py-1.5 rounded-lg transition-colors">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                      </svg>
                      Edit
                    </button>
                    <button @click="deleteNote(n.id)"
                      class="flex items-center gap-1 text-xs text-red-400 hover:text-red-300 bg-red-950/40 hover:bg-red-950/70 px-3 py-1.5 rounded-lg transition-colors">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                      </svg>
                      Delete
                    </button>
                  </div>
                </div>
                <!-- Rendered rich text content -->
                <div class="prose-dark text-sm text-gray-300 leading-relaxed"
                  v-html="cleanHtml(n.note)">
                </div>
              </div>
            </div>
            <div v-else class="px-6 py-4 text-xs text-white border-b border-[#1490A8]">
              No notes saved for this date range yet. Write one below.
            </div>

            <!-- ── Rich Text Editor ── -->
            <div class="p-5">
              <p class="text-xs font-normal text-cyan-300 uppercase tracking-widest mb-3">
                {{ editingNoteId ? '✏️ Editing Note' : '+ New Note' }}
                <button v-if="editingNoteId" @click="cancelEdit"
                  class="ml-3 text-white hover:text-gray-400 normal-case font-normal">Cancel</button>
              </p>

              <!-- Toolbar -->
              <div class="flex flex-wrap items-center gap-1 bg-[#0C1829] border border-blue-700/50 rounded-t-lg px-3 py-2">

                <!-- Text style -->
                <div class="flex items-center gap-0.5 pr-2 border-r border-blue-700/50">
                  <button @click="editorCmd('bold')" title="Bold"
                    :class="isActive('bold') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm font-normal transition-colors">B</button>
                  <button @click="editorCmd('italic')" title="Italic"
                    :class="isActive('italic') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm italic transition-colors">I</button>
                  <button @click="editorCmd('underline')" title="Underline"
                    :class="isActive('underline') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm underline transition-colors">U</button>
                  <button @click="editorCmd('strikethrough')" title="Strikethrough"
                    :class="isActive('strikethrough') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="w-7 h-7 rounded flex items-center justify-center text-sm line-through transition-colors">S</button>
                </div>

                <!-- Headings -->
                <div class="flex items-center gap-0.5 px-2 border-r border-blue-700/50">
                  <button @click="editorCmd('h1')" title="Heading 1"
                    :class="isActive('h1') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="px-2 h-7 rounded text-xs font-normal transition-colors">H1</button>
                  <button @click="editorCmd('h2')" title="Heading 2"
                    :class="isActive('h2') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="px-2 h-7 rounded text-xs font-normal transition-colors">H2</button>
                  <button @click="editorCmd('h3')" title="Heading 3"
                    :class="isActive('h3') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="px-2 h-7 rounded text-xs font-normal transition-colors">H3</button>
                </div>

                <!-- Lists -->
                <div class="flex items-center gap-0.5 px-2 border-r border-blue-700/50">
                  <button @click="editorCmd('bullet')" title="Bullet List"
                    :class="isActive('bullet') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="w-7 h-7 rounded flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                  </button>
                  <button @click="editorCmd('ordered')" title="Numbered List"
                    :class="isActive('ordered') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="w-7 h-7 rounded flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h10M7 16h10M3 8h.01M3 12h.01M3 16h.01"/></svg>
                  </button>
                  <button @click="editorCmd('blockquote')" title="Quote"
                    :class="isActive('blockquote') ? 'bg-blue-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-700'"
                    class="w-7 h-7 rounded flex items-center justify-center text-lg font-serif transition-colors">"</button>
                </div>

                <!-- Alignment -->
                <div class="flex items-center gap-0.5 px-2 border-r border-blue-700/50">
                  <button @click="editorCmd('alignLeft')" title="Align Left"
                    class="w-7 h-7 rounded text-gray-400 hover:text-white hover:bg-gray-700 flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M3 5h18v2H3zm0 4h12v2H3zm0 4h18v2H3zm0 4h12v2H3z"/></svg>
                  </button>
                  <button @click="editorCmd('alignCenter')" title="Align Center"
                    class="w-7 h-7 rounded text-gray-400 hover:text-white hover:bg-gray-700 flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M3 5h18v2H3zm3 4h12v2H6zm-3 4h18v2H3zm3 4h12v2H6z"/></svg>
                  </button>
                  <button @click="editorCmd('alignRight')" title="Align Right"
                    class="w-7 h-7 rounded text-gray-400 hover:text-white hover:bg-gray-700 flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M3 5h18v2H3zm6 4h12v2H9zm-6 4h18v2H3zm6 4h12v2H9z"/></svg>
                  </button>
                </div>

                <!-- Table -->
                <div class="flex items-center gap-0.5 px-2 border-r border-blue-700/50">
                  <button @click="editorCmd('insertTable')" title="Insert Table"
                    class="flex items-center gap-1 text-xs text-gray-400 hover:text-white hover:bg-gray-700 px-2 h-7 rounded transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 3v18M6 3h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2z"/></svg>
                    Table
                  </button>
                  <button @click="editorCmd('addColBefore')" title="Add Column Before"
                    class="w-7 h-7 rounded text-cyan-300 hover:text-white hover:bg-gray-700 flex items-center justify-center text-xs transition-colors">C+</button>
                  <button @click="editorCmd('addRowAfter')" title="Add Row After"
                    class="w-7 h-7 rounded text-cyan-300 hover:text-white hover:bg-gray-700 flex items-center justify-center text-xs transition-colors">R+</button>
                  <button @click="editorCmd('deleteTable')" title="Delete Table"
                    class="w-7 h-7 rounded text-red-500 hover:text-red-400 hover:bg-gray-700 flex items-center justify-center text-xs transition-colors">✕T</button>
                </div>

                <!-- Highlight color -->
                <div class="flex items-center gap-0.5 px-2 border-r border-blue-700/50">
                  <button @click="editorCmd('highlight', '#fef08a')" title="Highlight Yellow"
                    class="w-5 h-5 rounded bg-yellow-300 border border-gray-600 hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('highlight', '#bbf7d0')" title="Highlight Green"
                    class="w-5 h-5 rounded bg-green-300 border border-gray-600 hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('highlight', '#fecaca')" title="Highlight Red"
                    class="w-5 h-5 rounded bg-red-300 border border-gray-600 hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('highlight', '#bfdbfe')" title="Highlight Blue"
                    class="w-5 h-5 rounded bg-blue-300 border border-gray-600 hover:scale-110 transition-transform"></button>
                  <button @click="editorCmd('removeHighlight')" title="Remove Highlight"
                    class="w-5 h-5 rounded bg-gray-600 border border-gray-500 hover:scale-110 transition-transform text-white text-xs flex items-center justify-center">✕</button>
                </div>

                <!-- Undo / Redo -->
                <div class="flex items-center gap-0.5 pl-2">
                  <button @click="editorCmd('undo')" title="Undo"
                    class="w-7 h-7 rounded text-gray-400 hover:text-white hover:bg-gray-700 flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                  </button>
                  <button @click="editorCmd('redo')" title="Redo"
                    class="w-7 h-7 rounded text-gray-400 hover:text-white hover:bg-gray-700 flex items-center justify-center transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a8 8 0 00-8 8v2M21 10l-6 6m6-6l-6-6"/></svg>
                  </button>
                </div>

              </div>

              <!-- Editor content area -->
              <div
                id="rich-editor"
                ref="editorEl"
                contenteditable="true"
                @input="onEditorInput"
                @keydown="onEditorKeydown"
                class="min-h-[180px] bg-[#0C1829] border border-t-0 border-blue-700/50 rounded-b-lg px-5 py-4 text-white text-sm leading-relaxed focus:outline-none editor-area"
                :data-placeholder="'Write your analysis, observations or action items for this period...'"
              ></div>

              <div class="flex items-center justify-between mt-3">
                <p class="text-xs text-white">Rich text — supports bold, tables, lists, highlights</p>
                <div class="flex items-center gap-3">
                  <span v-if="noteSaved" class="text-xs text-green-400 font-normal">✓ Note saved</span>
                  <button @click="saveNote"
                    :disabled="savingNote"
                    class="flex items-center gap-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-medium px-5 py-2 rounded-lg transition-colors">
                    <svg v-if="savingNote" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                    </svg>
                    <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
                    </svg>
                    {{ savingNote ? 'Saving...' : (editingNoteId ? 'Update Note' : 'Save Note') }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- ── TAKEAWAY POPUP ── -->
    <Teleport to="body">
      <div v-if="takeawayPopup" class="fixed inset-0 bg-black/75 flex items-center justify-center z-50 p-4" @click.self="takeawayPopup = null">
        <div class="bg-[#0C1829] border border-blue-700/50 rounded-2xl w-full max-w-2xl shadow-2xl max-h-[85vh] flex flex-col">
          <div class="flex items-center justify-between px-6 py-4 border-b border-[#1490A8] flex-shrink-0">
            <div>
              <p class="text-white font-normal text-lg">
                {{ takeawaySelected ? takeawaySelected : 'Top ' + takeawayPopup.label }}
              </p>
              <p class="text-blue-400 text-sm mt-0.5">
                {{ takeawaySelected ? takeawayPopup.label + ' drill-down analysis' : takeawayPopup.top_label + ' — ' + fmt(takeawayPopup.top_value) }}
              </p>
            </div>
            <button @click="takeawayPopup = null"
              class="w-8 h-8 flex items-center justify-center rounded-lg bg-[#0C1829] hover:bg-gray-700 text-gray-400 transition-colors">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
          <!-- Takeaway stats -->
          <div class="p-6 overflow-y-auto flex-1">
            <div v-if="takeawayLoading" class="text-center py-8">
              <svg class="animate-spin w-8 h-8 text-blue-500 mx-auto" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
              </svg>
            </div>
            <div v-else-if="takeawayData">
              <!-- Breadcrumb if drilled down -->
              <div v-if="takeawaySelected" class="flex items-center gap-2 mb-4">
                <button @click="resetTakeaway"
                  class="flex items-center gap-1.5 text-xs text-blue-400 hover:text-blue-300 transition-colors">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                  </svg>
                  All {{ takeawayPopup.label }}s
                </button>
                <span class="text-white text-xs">›</span>
                <span class="text-white text-xs font-normal">{{ takeawaySelected }}</span>
              </div>

              <!-- Quick stats grid -->
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-3">
                {{ takeawaySelected ? takeawaySelected + ' — Key Stats' : 'Top ' + takeawayPopup.label + ' — Key Stats' }}
              </p>
              <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-6">
                <div v-for="stat in takeawayData.stats" :key="stat.label"
                  class="bg-[#0C1829] rounded-xl p-4">
                  <p class="text-xs text-cyan-300 uppercase tracking-widest">{{ stat.label }}</p>
                  <p class="text-lg font-normal text-white mt-1">{{ stat.value }}</p>
                </div>
              </div>

              <!-- Ranking list — clickable for drill-down -->
              <p class="text-xs font-normal text-blue-400 uppercase tracking-widest mb-3">
                {{ takeawaySelected ? 'Back to full ranking ↓' : 'Click any row to drill down ↓' }}
              </p>
              <table class="w-full text-sm">
                <thead>
                  <tr class="border-b border-[#1490A8]">
                    <th class="text-left text-xs font-normal text-cyan-300 uppercase px-3 py-2">#</th>
                    <th class="text-left text-xs font-normal text-cyan-300 uppercase px-3 py-2">{{ takeawayPopup.label }}</th>
                    <th class="text-right text-xs font-normal text-cyan-300 uppercase px-3 py-2">Loan Amount</th>
                    <th class="text-right text-xs font-normal text-cyan-300 uppercase px-3 py-2">% Share</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-800">
                  <tr v-for="(row, i) in takeawayData.ranking" :key="i"
                    @click="drillDown(row.label)"
                    :class="[
                      takeawaySelected === row.label ? 'bg-blue-900/40 border-l-2 border-blue-500' : '',
                      i === 0 && !takeawaySelected ? 'bg-blue-950/30' : '',
                      'hover:bg-[#0C1829]/70 cursor-pointer transition-colors'
                    ]">
                    <td class="px-3 py-2.5 text-cyan-300 text-xs">{{ i + 1 }}</td>
                    <td class="px-3 py-2.5 text-white font-medium">
                      <span v-if="i === 0 && !takeawaySelected" class="text-yellow-400 mr-1">★</span>
                      {{ row.label }}
                      <span class="text-white text-xs ml-1">→</span>
                    </td>
                    <td class="px-3 py-2.5 text-right text-green-400 font-normal">{{ fmt(row.value) }}</td>
                    <td class="px-3 py-2.5 text-right text-gray-400 text-xs">{{ row.pct }}%</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ── CUSTOMER NATURE POPUP ── -->
    <Teleport to="body">
      <div v-if="naturePopup" class="fixed inset-0 bg-black/75 flex items-center justify-center z-50 p-4" @click.self="naturePopup = null">
        <div class="bg-[#0C1829] border border-blue-700/50 rounded-2xl w-full max-w-2xl shadow-2xl flex flex-col max-h-[80vh]">
          <div class="flex items-center justify-between px-6 py-4 border-b border-[#1490A8] flex-shrink-0">
            <div>
              <p class="text-white font-normal text-lg">{{ natureLabel(naturePopup.label) }}</p>
              <p class="text-xs mt-0.5" :class="natureText(naturePopup.label)">
                {{ naturePopup.count }} borrower(s) — Total: {{ fmt(naturePopup.total_sales) }}
              </p>
            </div>
            <button @click="naturePopup = null"
              class="w-8 h-8 flex items-center justify-center rounded-lg bg-[#0C1829] hover:bg-gray-700 text-gray-400 transition-colors">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
          <div class="overflow-y-auto flex-1">
            <table class="w-full text-sm">
              <thead class="sticky top-0 bg-[#0C1829]">
                <tr class="border-b border-[#1490A8]">
                  <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3">#</th>
                  <th class="text-left text-xs font-normal text-blue-400 uppercase px-6 py-3">Borrower Name</th>
                  <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">Loan Amount</th>
                  <th class="text-right text-xs font-normal text-blue-400 uppercase px-6 py-3">% of Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-800">
                <tr v-for="(customer, i) in naturePopup.customers" :key="customer.name" class="hover:bg-[#0C1829]/50">
                  <td class="px-6 py-3 text-cyan-300 text-xs">{{ i + 1 }}</td>
                  <td class="px-6 py-3 text-white">{{ customer.name }}</td>
                  <td class="px-6 py-3 text-right text-green-400 font-normal">{{ fmt(customer.sales) }}</td>
                  <td class="px-6 py-3 text-right text-gray-400 text-xs">{{ customer.percentage }}%</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </Teleport>

  </ZaveroLayout>
</template>

<script setup>
import cleanHtml from '@/Utils/safeHtml.js'
import { ref, computed, onMounted, nextTick, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'

const props = defineProps({
  company:          Object,
  defaultDateFrom:  String,
  defaultDateTo:    String,
  dimensionFields:  { type: Object, default: () => ({}) },
})

// ── State ──
const loading          = ref(true)
const dateFrom         = ref(props.defaultDateFrom)
const dateTo           = ref(props.defaultDateTo)
const kpis             = ref({})
const breakdowns       = ref([])
const topAchievers     = ref([])
const customerNature   = ref(null)
const insights         = ref([])
const notes            = ref([])
const savingNote       = ref(false)
const noteSaved        = ref(false)
const takeawayPopup    = ref(null)
const takeawayData     = ref(null)
const takeawayLoading  = ref(false)
const takeawaySelected = ref(null)   // which item is drilled into
const naturePopup      = ref(null)
const trendChartCanvas = ref(null)

// Chart.js
let Chart = null
let trendChart = null
const breakdownCharts = {}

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

// SheetJS (XLSX export — loaded on demand)
async function loadSheetJs() {
  if (window.XLSX) return
  await new Promise((resolve, reject) => {
    const s = document.createElement('script')
    s.src = 'https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js'
    s.onload = resolve
    s.onerror = reject
    document.head.appendChild(s)
  })
}

// ── Export breakdown table to Excel ──
async function exportBreakdown(bd) {
  await loadSheetJs()
  const XLSX = window.XLSX

  // Build rows: header + data + totals
  const dataRows = [
    [bd.label, 'Loan Amount', '% Share', 'Accumulated %'],
    ...bd.rows.map(r => [r.label, r.value, r.pct + '%', r.accum + '%']),
    ['Total', bd.rows.reduce((s, r) => s + r.value, 0), '100%', '100%'],
  ]

  const ws = XLSX.utils.aoa_to_sheet(dataRows)

  // Column widths
  ws['!cols'] = [{ wch: 35 }, { wch: 20 }, { wch: 12 }, { wch: 16 }]

  // Number format for Loan Amount column (B2 to B last data row)
  const lastDataRow = bd.rows.length + 1
  for (let i = 2; i <= lastDataRow; i++) {
    if (ws[`B${i}`]) ws[`B${i}`].z = '#,##0.00'
  }

  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, bd.label.slice(0, 31))

  // Auto-named file
  const fileName = [
    props.company.name.replace(/\s+/g, '_'),
    bd.label.replace(/\s+/g, '_'),
    dateFrom.value,
    dateTo.value
  ].join('_') + '.xlsx'

  XLSX.writeFile(wb, fileName)
}

// ── Color palette ──
const PALETTE = [
  '#3b82f6','#8b5cf6','#06b6d4','#10b981','#f59e0b',
  '#ef4444','#ec4899','#84cc16','#f97316','#6366f1',
  '#14b8a6','#a855f7','#fb923c','#22d3ee','#e879f9',
]
function alpha(hex, a) {
  const r = parseInt(hex.slice(1,3),16)
  const g = parseInt(hex.slice(3,5),16)
  const b = parseInt(hex.slice(5,7),16)
  return `rgba(${r},${g},${b},${a})`
}
function lighten(hex, amt) {
  const r = Math.min(255, parseInt(hex.slice(1,3),16) + Math.round(255*amt))
  const g = Math.min(255, parseInt(hex.slice(3,5),16) + Math.round(255*amt))
  const b = Math.min(255, parseInt(hex.slice(5,7),16) + Math.round(255*amt))
  return `rgb(${r},${g},${b})`
}
function darken(hex, amt) {
  const r = Math.max(0, parseInt(hex.slice(1,3),16) - Math.round(255*amt))
  const g = Math.max(0, parseInt(hex.slice(3,5),16) - Math.round(255*amt))
  const b = Math.max(0, parseInt(hex.slice(5,7),16) - Math.round(255*amt))
  return `rgb(${r},${g},${b})`
}
function compactNum(n) {
  if (n >= 1e9) return (n/1e9).toFixed(1) + 'B'
  if (n >= 1e6) return (n/1e6).toFixed(1) + 'M'
  if (n >= 1e3) return (n/1e3).toFixed(0) + 'K'
  return n.toFixed(0)
}

// ── Load dashboard ──
async function loadDashboard() {
  loading.value = true
  destroyAllCharts()
  try {
    const { data } = await axios.get(
     route('company.sales.data', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    kpis.value           = data.kpis
    breakdowns.value     = (data.breakdowns || []).map(bd => ({ ...bd, tab: 'chart' }))
    topAchievers.value   = data.top_achievers || []
    customerNature.value = data.customer_nature || null
    insights.value       = data.insights || []

    // Load saved notes for this date range
    loadNotes()

    // Wait for loading=false + DOM to paint, then render charts
    loading.value = false
    await nextTick()
    await loadChartJs()
    await nextTick()

    // Extra tick for v-if="!loading" to fully render canvas elements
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

// Re-render a single breakdown chart when user switches tab back to chart
function onTabChange(bd, idx) {
  bd.tab = 'chart'
  nextTick(() => {
    setTimeout(() => renderSingleBreakdownChart(bd, idx), 50)
  })
}

// ── Trend Line Chart ──
function renderTrendChart(rows) {
  if (trendChart) { trendChart.destroy(); trendChart = null }
  const canvas = trendChartCanvas.value
  if (!canvas || !rows.length) return
  const ctx = canvas.getContext('2d')

  const labels = rows.map(r => r.period)
  const values = rows.map(r => r.value)
  const growthRates = rows.map((r, i) => {
    if (i === 0) return null
    const prev = rows[i-1].value
    return prev > 0 ? parseFloat(((r.value - prev)/prev*100).toFixed(1)) : null
  })

  trendChart = new Chart(ctx, {
    data: {
      labels,
      datasets: [
        {
          type: 'line',
          label: 'Loan Disbursements',
          data: values,
          borderColor: '#3b82f6',
          backgroundColor: alpha('#3b82f6', 0.08),
          pointBackgroundColor: '#3b82f6',
          pointBorderColor: '#1e3a5f',
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: true,
          tension: 0.4,
          yAxisID: 'y',
        },
        {
          type: 'line',
          label: 'MoM Growth %',
          data: growthRates,
          borderColor: '#10b981',
          backgroundColor: 'transparent',
          pointBackgroundColor: '#10b981',
          pointBorderColor: '#064e3b',
          pointRadius: 4,
          pointHoverRadius: 6,
          fill: false,
          tension: 0.4,
          borderDash: [5, 3],
          yAxisID: 'y2',
          spanGaps: true,
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { labels: { color: '#9ca3af', font: { size: 11 } } },
        tooltip: {
          callbacks: {
            label: ctx => {
              if (ctx.datasetIndex === 0) return ' Disbursements: ' + Number(ctx.raw).toLocaleString('en-US', { maximumFractionDigits: 0 })
              return ctx.raw !== null ? ` MoM Growth: ${ctx.raw}%` : ''
            }
          }
        }
      },
      scales: {
        x:  { ticks: { color: '#ffffff', font: { size: 12 } }, grid: { color: '#1f2937' } },
        y:  { position: 'left',  ticks: { color: '#ffffff', font: { size: 12 }, callback: v => Number(v).toLocaleString('en-US', { notation: 'compact' }) }, grid: { color: '#1f2937' } },
        y2: { position: 'right', ticks: { color: '#10b981', font: { size: 12 }, callback: v => v + '%' }, grid: { drawOnChartArea: false } },
      }
    }
  })
}

// ── Breakdown Donut Charts ──
function renderAllBreakdownCharts() {
  breakdowns.value.forEach((bd, idx) => {
    if (bd.tab === 'chart') renderSingleBreakdownChart(bd, idx)
  })
}

function renderSingleBreakdownChart(bd, idx) {
  // Destroy old if exists
  if (breakdownCharts[idx]) { breakdownCharts[idx].destroy(); delete breakdownCharts[idx] }

  const canvas = document.getElementById(`breakdown-chart-${idx}`)
  if (!canvas) return

  const ctx  = canvas.getContext('2d')
  const rows = bd.rows.slice(0, 12)
  const total = rows.reduce((s, r) => s + r.value, 0)

  // Build colors — dominant slice gets gradient for 3D feel
  const backgroundColors = rows.map((_, i) => {
    const baseColor = PALETTE[i % PALETTE.length]
    if (i === 0) {
      const grad = ctx.createLinearGradient(-150, -150, 150, 150)
      grad.addColorStop(0, lighten(baseColor, 0.35))
      grad.addColorStop(0.45, baseColor)
      grad.addColorStop(1, darken(baseColor, 0.25))
      return grad
    }
    return alpha(baseColor, 0.85)
  })

  breakdownCharts[idx] = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: rows.map(r => r.label),
      datasets: [{
        data: rows.map(r => r.value),
        backgroundColor: backgroundColors,
        borderColor: rows.map((_, i) => PALETTE[i % PALETTE.length]),
        borderWidth: 1.5,
        hoverOffset: 12,
        hoverBorderWidth: 2,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '62%',
      plugins: {
        legend: {
          position: 'right',
          labels: {
            color: '#ffffff',
            font: { size: 11 },
            padding: 12,
            usePointStyle: true,
            pointStyleWidth: 10,
            generateLabels: (chart) => {
              return chart.data.labels.map((label, i) => {
                const val = chart.data.datasets[0].data[i]
                const pct = total > 0 ? ((val / total) * 100).toFixed(1) : 0
                return {
                  text: `${label}  ${pct}%`,
                  fillStyle: PALETTE[i % PALETTE.length],
                  strokeStyle: PALETTE[i % PALETTE.length],
                  fontColor: '#ffffff',
                  pointStyle: 'rect',
                  index: i,
                }
              })
            }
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
      animation: { animateRotate: true, animateScale: true, duration: 700, easing: 'easeOutQuart' }
    },
    plugins: [{
      id: 'centerText',
      afterDraw(chart) {
        const { ctx, chartArea } = chart
        if (!chartArea) return
        const cx = (chartArea.left + chartArea.right) / 2
        const cy = (chartArea.top + chartArea.bottom) / 2
        ctx.save()
        ctx.font = 'normal 12px sans-serif'
        ctx.fillStyle = '#ffffff'
        ctx.textAlign = 'center'
        ctx.textBaseline = 'middle'
        ctx.fillText('TOTAL', cx, cy - 9)
        ctx.font = 'normal 16px sans-serif'
        ctx.fillStyle = '#ffffff'
        ctx.fillText(compactNum(total), cx, cy + 8)
        ctx.restore()
      }
    }]
  })
}

// ── Takeaway popup ──
async function openTakeaway(achiever) {
  takeawayPopup.value    = achiever
  takeawaySelected.value = null
  takeawayData.value     = null
  takeawayLoading.value  = true
  await fetchTakeaway(achiever.field, null)
}

// Drill-down: user clicks a row in the ranking list
async function drillDown(itemLabel) {
  takeawaySelected.value = itemLabel
  takeawayLoading.value  = true
  await fetchTakeaway(takeawayPopup.value.field, itemLabel)
}

// Reset back to top-level (all items)
async function resetTakeaway() {
  takeawaySelected.value = null
  takeawayLoading.value  = true
  await fetchTakeaway(takeawayPopup.value.field, null)
}

async function fetchTakeaway(field, selectedValue) {
  try {
    const { data } = await axios.get(
      route('company.sales.takeaway', { company: props.company.id }),
      {
        params: {
          field,
          selected_value: selectedValue,   // null = show top, string = drill into this value
          date_from: dateFrom.value,
          date_to:   dateTo.value
        }
      }
    )
    takeawayData.value = data
  } catch(e) {
    console.error(e)
  } finally {
    takeawayLoading.value = false
  }
}

// ── Nature popup ──
function openNaturePopup(cat) { naturePopup.value = cat }

// ── Computed ──
const retentionRate = computed(() => {
  if (!customerNature.value) return 0
  const cats = customerNature.value.categories || {}
  const retained = (cats.repeating?.count || 0) + (cats.active?.count || 0)
  const total = Object.values(cats).reduce((s, c) => s + (c.count || 0), 0)
  return total > 0 ? ((retained / total) * 100).toFixed(1) : 0
})

// ── Helpers ──
function fmt(val) {
  const n = parseFloat(val) || 0
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
function natureBg(label) {
  const map = { new: 'bg-blue-950/40 border-blue-800', repeating: 'bg-green-950/40 border-green-800', active: 'bg-emerald-950/40 border-emerald-800', stop: 'bg-yellow-950/40 border-yellow-800', dead: 'bg-red-950/40 border-red-800', stop_reactivated: 'bg-purple-950/40 border-purple-800' }
  return map[label] || 'bg-[#0C1829] border-blue-700/50'
}
function natureText(label) {
  const map = { new: 'text-blue-400', repeating: 'text-green-400', active: 'text-emerald-400', stop: 'text-yellow-400', dead: 'text-red-400', stop_reactivated: 'text-purple-400' }
  return map[label] || 'text-gray-400'
}
function natureLabel(label) {
  const map = { new: 'New', repeating: 'Repeating', active: 'Active (3+ yrs)', stop: 'Stop', dead: 'Dead', stop_reactivated: 'Reactivated' }
  return map[label] || label
}

// ── Notes & Rich Editor ──
const editorEl       = ref(null)
const editingNoteId  = ref(null)
const activeFormats  = ref({})

async function loadNotes() {
  try {
    const { data } = await axios.get(
      route('company.sales.get-notes', { company: props.company.id }),
      { params: { date_from: dateFrom.value, date_to: dateTo.value } }
    )
    notes.value = data.notes || []
  } catch(e) { console.error(e) }
}

function startEdit(n) {
  editingNoteId.value = n.id
  nextTick(() => {
    if (editorEl.value) {
      editorEl.value.innerHTML = cleanHtml(n.note)
      editorEl.value.focus()
    }
  })
  // Scroll to editor
  setTimeout(() => editorEl.value?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100)
}

function cancelEdit() {
  editingNoteId.value = null
  if (editorEl.value) editorEl.value.innerHTML = ''
}

async function deleteNote(id) {
  if (!confirm('Are you sure you want to delete this note?')) return
  try {
    await axios.delete(route('company.sales.destroy-note', { company: props.company.id, noteId: id }))
    await loadNotes()
  } catch(e) { console.error(e) }
}

async function saveNote() {
  const html = editorEl.value?.innerHTML?.trim()
  if (!html || html === '<br>') return
  savingNote.value = true
  noteSaved.value  = false
  try {
    if (editingNoteId.value) {
      await axios.put(
        route('company.sales.update-note', { company: props.company.id, noteId: editingNoteId.value }),
        { note: html }
      )
    } else {
      await axios.post(
        route('company.sales.store-note', { company: props.company.id }),
        { date_from: dateFrom.value, date_to: dateTo.value, note: html }
      )
    }
    noteSaved.value     = true
    editingNoteId.value = null
    if (editorEl.value) editorEl.value.innerHTML = ''
    await loadNotes()
    setTimeout(() => noteSaved.value = false, 3000)
  } catch(e) { console.error(e) }
  finally { savingNote.value = false }
}

// ── Rich Text Editor Commands ──
function editorCmd(cmd, value = null) {
  const el = editorEl.value
  if (!el) return
  el.focus()

  switch(cmd) {
    case 'bold':           document.execCommand('bold'); break
    case 'italic':         document.execCommand('italic'); break
    case 'underline':      document.execCommand('underline'); break
    case 'strikethrough':  document.execCommand('strikeThrough'); break
    case 'h1':             document.execCommand('formatBlock', false, isActive('h1') ? 'p' : 'h1'); break
    case 'h2':             document.execCommand('formatBlock', false, isActive('h2') ? 'p' : 'h2'); break
    case 'h3':             document.execCommand('formatBlock', false, isActive('h3') ? 'p' : 'h3'); break
    case 'bullet':         document.execCommand('insertUnorderedList'); break
    case 'ordered':        document.execCommand('insertOrderedList'); break
    case 'blockquote':     document.execCommand('formatBlock', false, isActive('blockquote') ? 'p' : 'blockquote'); break
    case 'alignLeft':      document.execCommand('justifyLeft'); break
    case 'alignCenter':    document.execCommand('justifyCenter'); break
    case 'alignRight':     document.execCommand('justifyRight'); break
    case 'undo':           document.execCommand('undo'); break
    case 'redo':           document.execCommand('redo'); break
    case 'highlight':
      document.execCommand('hiliteColor', false, value)
      break
    case 'removeHighlight':
      document.execCommand('hiliteColor', false, 'transparent')
      break
    case 'insertTable':
      insertTable()
      break
    case 'addColBefore':
      tableCmd('addCol')
      break
    case 'addRowAfter':
      tableCmd('addRow')
      break
    case 'deleteTable':
      tableCmd('deleteTable')
      break
  }
  updateActiveFormats()
}

function isActive(format) {
  try {
    switch(format) {
      case 'bold':       return document.queryCommandState('bold')
      case 'italic':     return document.queryCommandState('italic')
      case 'underline':  return document.queryCommandState('underline')
      case 'strikethrough': return document.queryCommandState('strikeThrough')
      case 'bullet':     return document.queryCommandState('insertUnorderedList')
      case 'ordered':    return document.queryCommandState('insertOrderedList')
      case 'blockquote': return !!getSelectionNode('blockquote')
      case 'h1':         return document.queryCommandValue('formatBlock') === 'h1'
      case 'h2':         return document.queryCommandValue('formatBlock') === 'h2'
      case 'h3':         return document.queryCommandValue('formatBlock') === 'h3'
    }
  } catch(e) {}
  return false
}

function getSelectionNode(tag) {
  let node = window.getSelection()?.anchorNode
  while (node && node !== editorEl.value) {
    if (node.nodeName?.toLowerCase() === tag) return node
    node = node.parentNode
  }
  return null
}

function updateActiveFormats() {
  activeFormats.value = {
    bold: isActive('normal'), italic: isActive('italic'),
    underline: isActive('underline'), h1: isActive('h1'),
    h2: isActive('h2'), h3: isActive('h3'),
  }
}

function onEditorInput() { updateActiveFormats() }
function onEditorKeydown(e) {
  if (e.key === 'Tab') {
    e.preventDefault()
    document.execCommand('insertHTML', false, '&nbsp;&nbsp;&nbsp;&nbsp;')
  }
  updateActiveFormats()
}

function insertTable() {
  const rows = 3, cols = 3
  let html = '<table style="border-collapse:collapse;width:100%;margin:8px 0"><tbody>'
  for (let r = 0; r < rows; r++) {
    html += '<tr>'
    for (let c = 0; c < cols; c++) {
      const tag = r === 0 ? 'th' : 'td'
      const style = r === 0
        ? 'border:1px solid #4b5563;padding:8px 12px;background:#1e3a5f;color:#93c5fd;font-weight:400;text-align:left'
        : 'border:1px solid #374151;padding:8px 12px;background:#1f2937;color:#d1d5db'
      html += `<${tag} style="${style}">&nbsp;</${tag}>`
    }
    html += '</tr>'
  }
  html += '</tbody></table><p><br></p>'
  document.execCommand('insertHTML', false, html)
}

function tableCmd(action) {
  const sel = window.getSelection()
  if (!sel?.anchorNode) return
  let cell = sel.anchorNode
  while (cell && !['TD','TH'].includes(cell.nodeName)) cell = cell.parentNode
  if (!cell) return
  const row  = cell.parentNode
  const table = row?.parentNode?.parentNode

  if (action === 'deleteTable' && table) {
    table.remove()
    return
  }
  if (action === 'addRow' && row) {
    const newRow = document.createElement('tr')
    for (let i = 0; i < row.cells.length; i++) {
      const td = document.createElement('td')
      td.style.cssText = 'border:1px solid #374151;padding:8px 12px;background:#1f2937;color:#d1d5db'
      td.innerHTML = '&nbsp;'
      newRow.appendChild(td)
    }
    row.parentNode.insertBefore(newRow, row.nextSibling)
  }
  if (action === 'addCol' && table) {
    Array.from(table.rows).forEach((r, ri) => {
      const cellIdx = Array.from(row.cells).indexOf(cell)
      const newCell = document.createElement(ri === 0 ? 'th' : 'td')
      newCell.style.cssText = ri === 0
        ? 'border:1px solid #4b5563;padding:8px 12px;background:#1e3a5f;color:#93c5fd;font-weight:400'
        : 'border:1px solid #374151;padding:8px 12px;background:#1f2937;color:#d1d5db'
      newCell.innerHTML = '&nbsp;'
      r.insertBefore(newCell, r.cells[cellIdx])
    })
  }
}

onMounted(() => loadDashboard())
</script>

<style>
/* Rich editor placeholder */
.editor-area:empty:before {
  content: attr(data-placeholder);
  color: var(--faint);
  pointer-events: none;
}

/* Prose styles inside rendered notes and editor */
.prose-dark h1, .editor-area h1 { font-size:1.4em; font-weight:400; color:var(--ink); margin:12px 0 6px; }
.prose-dark h2, .editor-area h2 { font-size:1.2em; font-weight:400; color:var(--ink); margin:10px 0 4px; }
.prose-dark h3, .editor-area h3 { font-size:1.05em; font-weight:400; color:var(--ink); margin:8px 0 4px; }
.prose-dark p,  .editor-area p  { margin: 4px 0; }
.prose-dark ul, .editor-area ul { list-style:disc; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark ol, .editor-area ol { list-style:decimal; padding-left:1.5rem; margin:6px 0; color:var(--ink); }
.prose-dark blockquote, .editor-area blockquote {
  border-left:3px solid #3b82f6; padding-left:12px;
  color:var(--mute); font-style:italic; margin:8px 0;
}
.prose-dark table, .editor-area table { border-collapse:collapse; width:100%; margin:8px 0; }
.prose-dark td, .prose-dark th,
.editor-area td, .editor-area th   { border:1px solid var(--line); padding:8px 12px; }
.prose-dark th, .editor-area th    { background:var(--blue-soft); color:var(--blue-ink); font-weight:400; }
.prose-dark td, .editor-area td    { background:var(--card); color:var(--ink); }
.editor-area:focus { outline: none; }
</style>
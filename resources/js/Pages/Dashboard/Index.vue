<template>
  <Head title="Command Center — FinVero NBFS" />
  <ZaveroLayout legacy>
    <div class="dash-root">

      <!-- ══ HEADER ══════════════════════════════════════════════════════════ -->
      <div class="dash-header">
        <div class="dash-header-inner">
          <div class="flex flex-col gap-1">
            <span class="dash-eyebrow">ProFinova NBFS · Command Center</span>
            <h1 class="dash-title">{{ currentCompany ? currentCompany.name : 'Welcome' }}</h1>
            <p class="dash-subtitle">{{ todayFormatted }} · {{ user.name }}</p>
          </div>

          <div class="header-right">
            <template v-if="isSuperAdmin">
              <select v-model="selectedCompanyId" @change="switchCompany" class="dash-select">
                <option value="">— All Companies —</option>
                <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
              </select>
              <Link :href="route('companies.create')" class="btn-add-company">
                <span>+</span> Add Company
              </Link>
            </template>
            <div v-if="currentCompany" class="period-pill">
              <span class="period-dot"></span>
              {{ currentMonth }}
            </div>
          </div>
        </div>
      </div>

      <!-- ══ NO COMPANY ════════════════════════════════════════════════════ -->
      <div v-if="!currentCompany && !isSuperAdmin" class="empty-state">
        <div class="empty-icon">🏢</div>
        <h2>No Company Assigned</h2>
        <p>You haven't been assigned to a company yet. Contact your administrator.</p>
      </div>

      <!-- ══ MAIN DASHBOARD ════════════════════════════════════════════════ -->
      <div v-else class="dash-body">

        <!-- NAV TABS -->
        <div class="dash-tabs">
          <button v-for="tab in tabs" :key="tab.key"
            class="dash-tab" :class="{ active: activeTab === tab.key }"
            @click="activeTab = tab.key">
            <span class="tab-icon">{{ tab.icon }}</span>
            <span>{{ tab.label }}</span>
          </button>
        </div>

        <!-- ─────────────────────────────────────────────────────────────────
             TAB 1 — PERFORMANCE OVERVIEW
        ───────────────────────────────────────────────────────────────────── -->
        <div v-if="activeTab === 'performance'" class="tab-content">

          <div class="section-header">
            <div>
              <h2 class="section-title">Performance Overview</h2>
              <p class="section-sub">Current month · Last 3 months · Year-to-date<span v-if="perf.as_of_label"> · as of <strong>{{ perf.as_of_label }}</strong></span></p>
            </div>
            <div v-if="currentCompany" class="section-actions">
              <Link :href="route('company.sales.index', currentCompany.id)" class="action-link">Sales →</Link>
              <Link :href="route('company.revenues.index', currentCompany.id)" class="action-link">Revenues →</Link>
              <Link :href="route('company.expenses.index', currentCompany.id)" class="action-link">Expenses →</Link>
              <Link :href="route('company.profitability.index', currentCompany.id)" class="action-link">Profitability →</Link>
            </div>
          </div>

          <!-- 2×2 performance grid -->
          <div class="perf-grid">

            <!-- SALES -->
            <div class="perf-card perf-sales">
              <div class="perf-card-top">
                <div>
                  <p class="perf-card-label">Sales / Disbursements</p>
                  <div v-if="perf.sales?.has_data" class="perf-main-val">
                    {{ fmt(perf.sales.current) }}
                    <span class="mom-badge" :class="momClass(perf.sales.mom_pct)">
                      {{ momLabel(perf.sales.mom_pct) }}
                    </span>
                  </div>
                  <p v-else class="no-data-label">No sales data uploaded yet</p>
                </div>
                <div class="perf-icon perf-icon-blue">📤</div>
              </div>
              <div v-if="perf.sales?.has_data" class="perf-trio">
                <div class="trio-item">
                  <span class="trio-label">Current Month</span>
                  <span class="trio-val blue">{{ fmt(perf.sales.current) }}</span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Last 3 Months</span>
                  <span class="trio-val blue">{{ fmt(perf.sales.l3) }}</span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Year-to-Date</span>
                  <span class="trio-val blue">{{ fmt(perf.sales.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.sales?.has_data && Object.keys(perf.sales.monthly ?? {}).length" class="mini-chart">
                <div v-for="(val, lbl) in perf.sales.monthly" :key="lbl" class="mini-bar-wrap">
                  <div class="mini-bar blue" :style="{ height: barH(val, perf.sales.monthly) + '%' }">
                    <span class="mini-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="mini-x">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

            <!-- REVENUES -->
            <div class="perf-card perf-revenues">
              <div class="perf-card-top">
                <div>
                  <p class="perf-card-label">Revenues Analysis</p>
                  <div v-if="perf.revenues?.has_data" class="perf-main-val">
                    {{ fmt(perf.revenues.current) }}
                    <span class="mom-badge" :class="momClass(perf.revenues.mom_pct)">
                      {{ momLabel(perf.revenues.mom_pct) }}
                    </span>
                  </div>
                  <p v-else class="no-data-label">No revenues data uploaded yet</p>
                </div>
                <div class="perf-icon perf-icon-cyan">💰</div>
              </div>
              <div v-if="perf.revenues?.has_data" class="perf-trio">
                <div class="trio-item">
                  <span class="trio-label">Current Month</span>
                  <span class="trio-val cyan">{{ fmt(perf.revenues.current) }}</span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Last 3 Months</span>
                  <span class="trio-val cyan">{{ fmt(perf.revenues.l3) }}</span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Year-to-Date</span>
                  <span class="trio-val cyan">{{ fmt(perf.revenues.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.revenues?.has_data && Object.keys(perf.revenues.monthly ?? {}).length" class="mini-chart">
                <div v-for="(val, lbl) in perf.revenues.monthly" :key="lbl" class="mini-bar-wrap">
                  <div class="mini-bar cyan" :style="{ height: barH(val, perf.revenues.monthly) + '%' }">
                    <span class="mini-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="mini-x">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

            <!-- EXPENSES -->
            <div class="perf-card perf-expenses">
              <div class="perf-card-top">
                <div>
                  <p class="perf-card-label">Expenses Analysis</p>
                  <div v-if="perf.expenses?.has_data" class="perf-main-val">
                    {{ fmt(perf.expenses.current) }}
                    <span class="mom-badge" :class="momClass(perf.expenses.mom_pct, true)">
                      {{ momLabel(perf.expenses.mom_pct) }}
                    </span>
                  </div>
                  <p v-else class="no-data-label">No expenses data uploaded yet</p>
                </div>
                <div class="perf-icon perf-icon-amber">💸</div>
              </div>
              <div v-if="perf.expenses?.has_data" class="perf-trio">
                <div class="trio-item">
                  <span class="trio-label">Current Month</span>
                  <span class="trio-val amber">{{ fmt(perf.expenses.current) }}</span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Last 3 Months</span>
                  <span class="trio-val amber">{{ fmt(perf.expenses.l3) }}</span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Year-to-Date</span>
                  <span class="trio-val amber">{{ fmt(perf.expenses.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.expenses?.has_data && Object.keys(perf.expenses.monthly ?? {}).length" class="mini-chart">
                <div v-for="(val, lbl) in perf.expenses.monthly" :key="lbl" class="mini-bar-wrap">
                  <div class="mini-bar amber" :style="{ height: barH(val, perf.expenses.monthly) + '%' }">
                    <span class="mini-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="mini-x">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

            <!-- PROFITABILITY -->
            <div class="perf-card perf-profit">
              <div class="perf-card-top">
                <div>
                  <p class="perf-card-label">Profitability Analysis</p>
                  <div v-if="perf.profitability?.has_data" class="perf-main-val"
                    :class="perf.profitability.current >= 0 ? 'text-emerald' : 'text-red'">
                    {{ fmt(perf.profitability.current) }}
                    <span class="mom-badge" :class="momClass(perf.profitability.mom_pct)">
                      {{ momLabel(perf.profitability.mom_pct) }}
                    </span>
                  </div>
                  <p v-else class="no-data-label">No financial statements yet</p>
                </div>
                <div class="perf-icon perf-icon-violet">📊</div>
              </div>
              <div v-if="perf.profitability?.has_data" class="perf-trio">
                <div class="trio-item">
                  <span class="trio-label">Net Profit (Latest)</span>
                  <span class="trio-val" :class="perf.profitability.current >= 0 ? 'emerald' : 'red'">
                    {{ fmt(perf.profitability.current) }}
                  </span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Last 3 Periods</span>
                  <span class="trio-val violet">{{ fmt(perf.profitability.l3) }}</span>
                </div>
                <div class="trio-item">
                  <span class="trio-label">Year-to-Date</span>
                  <span class="trio-val violet">{{ fmt(perf.profitability.ytd) }}</span>
                </div>
              </div>
              <div v-if="perf.profitability?.has_data && Object.keys(perf.profitability.monthly ?? {}).length" class="mini-chart">
                <div v-for="(val, lbl) in perf.profitability.monthly" :key="lbl" class="mini-bar-wrap">
                  <div class="mini-bar" :class="val >= 0 ? 'emerald' : 'red'"
                    :style="{ height: Math.max(10, barH(Math.abs(val), perf.profitability.monthly, true)) + '%' }">
                    <span class="mini-tip">{{ lbl }}: {{ fmt(val) }}</span>
                  </div>
                  <span class="mini-x">{{ lbl.split(' ')[0] }}</span>
                </div>
              </div>
            </div>

          </div><!-- /perf-grid -->
        </div><!-- /performance tab -->

        <!-- ─────────────────────────────────────────────────────────────────
             TAB 2 — ANNUAL PLANS & VARIANCE
        ───────────────────────────────────────────────────────────────────── -->
        <div v-if="activeTab === 'variance'" class="tab-content">

          <div class="section-header">
            <div>
              <h2 class="section-title">Annual Plans &amp; Variance Analysis</h2>
              <p class="section-sub">YTD Actuals vs Annual Budget from the active dashboard study</p>
            </div>
            <div v-if="currentCompany" class="section-actions">
              <Link :href="route('company.financial-studies.index', currentCompany.id)" class="action-link">All Studies →</Link>
            </div>
          </div>

          <!-- No active study -->
          <div v-if="!annualPlan" class="empty-panel">
            <div class="empty-panel-icon">📋</div>
            <h3>No Active Dashboard Study</h3>
            <p>Go to Financial Studies and click the 📊 radio button next to a study to activate it for the dashboard.</p>
            <Link v-if="currentCompany" :href="route('company.financial-studies.index', currentCompany.id)" class="btn-primary mt-4">
              Open Financial Studies →
            </Link>
          </div>

          <!-- Variance table -->
          <div v-else>
            <div class="var-study-badge">
              <span class="study-dot"></span>
              Active Plan: <strong>{{ annualPlan.study_name }}</strong>
              <span class="study-type-chip">{{ annualPlan.study_type }}</span>
            </div>

            <!-- YTD vs Annual summary table (InvestaWatch-inspired) -->
            <div class="var-table-wrap">
              <div class="var-table-colheads">
                <span>Metric</span>
                <span class="text-right col-budget">Annual Budget</span>
                <span class="text-right col-actual">YTD Actual</span>
                <span class="text-right col-var">Variance</span>
                <span class="text-right col-pct">Var %</span>
                <span class="col-status">Status</span>
              </div>
              <div class="var-rows">
                <div v-for="row in annualPlan.rows" :key="row.key" class="var-row-new"
                  :class="['gross_profit','ebitda','net_profit'].includes(row.key) ? 'var-row-bold' : ''">
                  <!-- Metric -->
                  <div class="var-row-label">
                    <span class="var-dot" :class="`var-dot-${row.color}`"></span>
                    <span>{{ row.label }}</span>
                  </div>
                  <!-- Budget -->
                  <div class="text-right col-budget">
                    <span class="num-cell col-budget-val">{{ fmt(row.budget) }}</span>
                  </div>
                  <!-- Actual -->
                  <div class="text-right col-actual">
                    <span class="num-cell" :class="row.actual !== 0 ? 'col-actual-val' : 'muted'">
                      {{ row.actual !== 0 ? fmt(row.actual) : '—' }}
                    </span>
                  </div>
                  <!-- Variance -->
                  <div class="text-right col-var">
                    <span class="num-cell" :class="row.var >= 0 ? 'text-emerald' : 'text-red'">
                      {{ row.var !== 0 ? (row.var >= 0 ? '+' : '') + fmt(row.var) : '—' }}
                    </span>
                  </div>
                  <!-- Var % pill -->
                  <div class="text-right col-pct">
                    <span v-if="row.var_pct != null"
                      class="var-pct-pill"
                      :class="row.var_pct >= 0 ? 'pill-pos' : 'pill-neg'">
                      {{ row.var_pct >= 0 ? '+' : '' }}{{ row.var_pct }}%
                    </span>
                    <span v-else class="muted">—</span>
                  </div>
                  <!-- Status chip -->
                  <div class="col-status">
                    <span v-if="row.actual === 0" class="status-chip no-data">No Data</span>
                    <span v-else-if="row.var >= 0" class="status-chip on-track">✓ On Track</span>
                    <span v-else class="status-chip off-track">✗ Behind</span>
                  </div>
                </div>
              </div>
            </div>

            <div v-if="currentCompany && annualPlan" class="var-actions">
              <Link :href="route('company.financial-studies.results.actuals', { company: currentCompany.id, study: annualPlan.study_id })"
                class="btn-var-action purple">✏️ Enter Actuals</Link>
              <Link :href="route('company.financial-studies.variance', { company: currentCompany.id, study: annualPlan.study_id })"
                class="btn-var-action blue">📊 Full Variance Report</Link>
            </div>
          </div>

        </div><!-- /variance tab -->

        <!-- ─────────────────────────────────────────────────────────────────
             TAB 3 — FINANCIAL STATEMENTS
        ───────────────────────────────────────────────────────────────────── -->
        <div v-if="activeTab === 'statements'" class="tab-content">

          <div class="section-header">
            <div>
              <h2 class="section-title">Financial Statements</h2>
              <p class="section-sub">Last 3 statements — key figures &amp; ratios</p>
            </div>
            <div v-if="currentCompany" class="section-actions">
              <Link :href="route('company.financial-statements.index', currentCompany.id)" class="action-link">All Statements →</Link>
              <Link :href="route('company.financial-statements.create', currentCompany.id)" class="action-link blue">+ New Statement</Link>
            </div>
          </div>

          <div v-if="!financialStatements.length" class="empty-panel">
            <div class="empty-panel-icon">📑</div>
            <h3>No Financial Statements Yet</h3>
            <p>Create your first financial statement to start tracking performance and ratios.</p>
            <Link v-if="currentCompany" :href="route('company.financial-statements.create', currentCompany.id)"
              class="btn-primary mt-4">Create First Statement →</Link>
          </div>

          <!-- Statements table (InvestaWatch style) -->
          <div v-else class="fs-table-wrap">
            <table class="fs-table">
              <thead>
                <tr>
                  <th class="text-left">Period</th>
                  <th class="text-right">Revenue</th>
                  <th class="text-right">Net Profit</th>
                  <th class="text-right">Total Assets</th>
                  <th class="text-right">Total Equity</th>
                  <th class="text-right">NIM %</th>
                  <th class="text-right">ROE %</th>
                  <th class="text-right">Net Margin %</th>
                  <th class="text-right">Cost/Inc %</th>
                  <th>Status</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(stmt, idx) in financialStatements" :key="stmt.id"
                  :class="idx < financialStatements.length - 1 ? 'fs-row-border' : ''"
                  class="fs-row">
                  <td class="fs-period-cell">
                    <p class="fs-period-label">{{ fmtPeriod(stmt.period_from, stmt.period_to) }}</p>
                    <p class="fs-period-sub">{{ stmt.label }}</p>
                  </td>
                  <td class="text-right">
                    <span class="num-val blue">{{ fmt(stmt.revenue) }}</span>
                  </td>
                  <td class="text-right">
                    <span class="num-val" :class="(stmt.net_profit ?? 0) >= 0 ? 'emerald' : 'red'">
                      {{ fmt(stmt.net_profit) }}
                    </span>
                    <p v-if="stmt.net_profit && stmt.revenue > 0" class="num-sub">
                      {{ ((stmt.net_profit / stmt.revenue) * 100).toFixed(1) }}%
                    </p>
                  </td>
                  <td class="text-right">
                    <span class="num-val cyan">{{ fmt(stmt.total_assets) }}</span>
                  </td>
                  <td class="text-right">
                    <span class="num-val violet">{{ fmt(stmt.total_equity) }}</span>
                  </td>
                  <td class="text-right">
                    <span class="ratio-val-cell">{{ stmt.nim?.toFixed(1) ?? '—' }}%</span>
                  </td>
                  <td class="text-right">
                    <span class="ratio-val-cell">{{ stmt.roe?.toFixed(1) ?? '—' }}%</span>
                  </td>
                  <td class="text-right">
                    <span class="ratio-val-cell">{{ stmt.net_margin?.toFixed(1) ?? '—' }}%</span>
                  </td>
                  <td class="text-right">
                    <span class="ratio-val-cell">{{ stmt.cost_income?.toFixed(1) ?? '—' }}%</span>
                  </td>
                  <td>
                    <span :class="stmt.status === 'final' ? 'chip-final' : 'chip-draft'"
                      class="fs-status-chip">
                      {{ stmt.status }}
                    </span>
                  </td>
                  <td>
                    <Link v-if="currentCompany"
                      :href="route('company.financial-statements.show', { company: currentCompany.id, statement: stmt.id })"
                      class="fs-view-link">View →</Link>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

        </div><!-- /statements tab -->

        <!-- ─────────────────────────────────────────────────────────────────
             TAB 4 — KPIs
        ───────────────────────────────────────────────────────────────────── -->
        <div v-if="activeTab === 'kpis'" class="tab-content">

          <div class="section-header">
            <div>
              <h2 class="section-title">KPI Dashboard</h2>
              <p class="section-sub">{{ currentMonth }} · Active metrics snapshot</p>
            </div>
            <div v-if="currentCompany" class="section-actions">
              <Link :href="route('company.kpis.index', currentCompany.id)" class="action-link">Full KPI Dashboard →</Link>
              <Link :href="route('company.kpis.entry', currentCompany.id)" class="action-link blue">Enter Values</Link>
            </div>
          </div>

          <div v-if="!kpiCards.length" class="empty-panel">
            <div class="empty-panel-icon">🎯</div>
            <h3>No KPI Data for {{ currentMonth }}</h3>
            <p>Enter KPI values for the current period or check your KPI library to ensure definitions are active.</p>
            <Link v-if="currentCompany" :href="route('company.kpis.entry', currentCompany.id)"
              class="btn-primary mt-4">Enter KPI Values →</Link>
          </div>

          <div v-else class="kpi-grid">
            <div v-for="kpi in kpiCards" :key="kpi.id" class="kpi-card">
              <div class="kpi-status-bar" :class="`kpi-bar-${kpi.status}`"></div>
              <div class="kpi-inner">
                <div class="kpi-top">
                  <p class="kpi-name">{{ kpi.name }}</p>
                  <span class="kpi-cat">{{ kpi.category }}</span>
                </div>
                <div class="kpi-val-row">
                  <span class="kpi-actual" :class="kpiValColor(kpi)">
                    {{ fmtKpi(kpi.actual, kpi.unit) }}
                  </span>
                  <span v-if="kpi.target != null" class="kpi-target">
                    / {{ fmtKpi(kpi.target, kpi.unit) }}
                  </span>
                </div>
                <div v-if="kpi.variance_pct != null" class="kpi-var" :class="kpiVarColor(kpi)">
                  {{ kpi.variance_pct >= 0 ? '+' : '' }}{{ kpi.variance_pct?.toFixed(1) }}% vs target
                </div>
                <div v-else class="kpi-var muted">No target set</div>
                <div v-if="kpi.trend?.some(v => v > 0)" class="kpi-spark">
                  <svg viewBox="0 0 80 30" preserveAspectRatio="none">
                    <polyline
                      :points="sparkPoints(kpi.trend)"
                      fill="none"
                      :stroke="kpiSparkColor(kpi)"
                      stroke-width="1.5"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                    />
                  </svg>
                </div>
              </div>
            </div>
          </div>

        </div><!-- /kpis tab -->

        <!-- SUPER ADMIN: All Companies -->
        <div v-if="isSuperAdmin && !currentCompany && companies.length" class="tab-content">
          <div class="section-header">
            <h2 class="section-title">All Companies</h2>
          </div>
          <div class="company-grid">
            <Link v-for="c in companies" :key="c.id" :href="route('companies.show', c.id)" class="company-card">
              <div class="company-avatar">{{ c.name.charAt(0) }}</div>
              <div>
                <p class="company-name">{{ c.name }}</p>
                <p class="company-sub">{{ c.legal_structure || 'NBFS Company' }}</p>
              </div>
              <span class="company-status" :class="c.is_active ? 'active' : 'inactive'">
                {{ c.is_active ? 'Active' : 'Inactive' }}
              </span>
            </Link>
          </div>
        </div>

      </div><!-- /dash-body -->
    </div><!-- /dash-root -->
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

const props = defineProps({
  companies:           { type: Array,  default: () => [] },
  currentCompany:      { type: Object, default: null },
  performance:         { type: Object, default: null },
  annualPlan:          { type: Object, default: null },
  financialStatements: { type: Array,  default: () => [] },
  kpiCards:            { type: Array,  default: () => [] },
  dateTo:              { type: String, default: null },
  dateFrom:            { type: String, default: null },
})

const page         = usePage()
const user         = computed(() => page.props.auth.user)
const isSuperAdmin = computed(() => !!user.value?.is_super_admin)

const activeTab         = ref('performance')
const selectedCompanyId = ref(props.currentCompany?.id || '')

const now            = new Date()
const todayFormatted = now.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })
const currentMonth   = now.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })

const tabs = [
  { key: 'performance', icon: '📈', label: 'Performance' },
  { key: 'variance',    icon: '📋', label: 'Annual Plans & Variance' },
  { key: 'statements',  icon: '🗂️', label: 'Financial Statements' },
  { key: 'kpis',        icon: '🎯', label: 'KPIs' },
]

const perf = computed(() => props.performance ?? {})

// ── Date picker state ────────────────────────────────────────────────────────
// Initialised from server props (latest data date) so the picker shows the
// correct period on first load, then user can change it.
const pickerDateTo   = ref(props.dateTo   ? props.dateTo.substring(0,7)   : '')
const pickerDateFrom = ref(props.dateFrom ? props.dateFrom.substring(0,7) : '')

function applyDates() {
  const params = {}
  if (selectedCompanyId.value) params.company_id = selectedCompanyId.value
  if (pickerDateTo.value)   params.date_to   = pickerDateTo.value + '-01'
  if (pickerDateFrom.value) params.date_from  = pickerDateFrom.value + '-01'
  router.get(route('dashboard'), params)
}

function switchCompany() {
  const params = { company_id: selectedCompanyId.value || undefined }
  if (pickerDateTo.value)   params.date_to   = pickerDateTo.value + '-01'
  if (pickerDateFrom.value) params.date_from  = pickerDateFrom.value + '-01'
  router.get(route('dashboard'), params)
}

// ── Formatters ────────────────────────────────────────────────────────────────
const currency = computed(() => props.currentCompany?.currency ?? 'EGP')

function fmt(val) {
  if (val == null || val === 0) return '—'
  const abs = Math.abs(val)
  let formatted
  if (abs >= 1_000_000_000)  formatted = (val / 1_000_000_000).toFixed(2) + 'B'
  else if (abs >= 1_000_000) formatted = (val / 1_000_000).toFixed(2) + 'M'
  else if (abs >= 1_000)     formatted = (val / 1_000).toFixed(1) + 'K'
  else                       formatted = val.toFixed(0)
  return currency.value + ' ' + formatted
}

function fmtKpi(val, unit) {
  if (val == null) return '—'
  if (unit === 'percentage') return val.toFixed(1) + '%'
  if (unit === 'ratio')      return val.toFixed(2) + 'x'
  if (unit === 'currency')   return fmt(val)
  return Number(val).toLocaleString()
}

function fmtPeriod(from, to) {
  const f = new Date(from).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
  const t = new Date(to).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
  return f === t ? f : f + ' – ' + t
}

// ── MoM helpers ───────────────────────────────────────────────────────────────
function momClass(pct, inverse = false) {
  if (pct == null) return 'neutral'
  if (inverse) return pct > 0 ? 'neg' : pct < 0 ? 'pos' : 'neutral'
  return pct > 0 ? 'pos' : pct < 0 ? 'neg' : 'neutral'
}
function momLabel(pct) {
  if (pct == null) return '—'
  return (pct >= 0 ? '+' : '') + pct + '%'
}

// ── Mini bar chart ────────────────────────────────────────────────────────────
function barH(val, monthly, abs = false) {
  const vals = Object.values(monthly).map(v => abs ? Math.abs(v) : v)
  const max  = Math.max(...vals, 1)
  return Math.max(8, Math.round((abs ? Math.abs(val) : val) / max * 90))
}

// ── KPI helpers ───────────────────────────────────────────────────────────────
function kpiValColor(kpi) {
  if (kpi.status === 'on_track')  return 'kpi-emerald'
  if (kpi.status === 'at_risk')   return 'kpi-amber'
  if (kpi.status === 'off_track') return 'kpi-red'
  return 'kpi-muted'
}
function kpiVarColor(kpi) {
  if (kpi.variance_pct == null) return 'muted'
  const good = kpi.variance_pct >= 0 ? kpi.higher_is_better : !kpi.higher_is_better
  return good ? 'text-emerald' : 'text-red'
}
function kpiSparkColor(kpi) {
  if (kpi.status === 'on_track')  return '#22c55e'
  if (kpi.status === 'at_risk')   return '#f59e0b'
  if (kpi.status === 'off_track') return '#ef4444'
  return '#4b6684'
}
function sparkPoints(trend) {
  const max   = Math.max(...trend, 1)
  const min   = Math.min(...trend, 0)
  const range = max - min || 1
  return trend.map((v, i) => {
    const x = (i / (trend.length - 1)) * 80
    const y = 28 - ((v - min) / range) * 24
    return `${x.toFixed(1)},${y.toFixed(1)}`
  }).join(' ')
}
</script>

<style scoped>
/* ═══════════════════════════════════════════════════════════════
   FINVERO NBFS DASHBOARD — Brighter palette, readable text
═══════════════════════════════════════════════════════════════ */

.dash-root {
  min-height: 100vh;
  background: var(--bg);
  color: var(--ink);
  font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

/* ── Header ───────────────────────────────────────────────── */
.dash-header {
  background: linear-gradient(135deg, var(--bg) 0%, var(--bg) 100%);
  border-bottom: 1px solid var(--line);
  position: sticky;
  top: 0;
  z-index: 40;
  backdrop-filter: blur(8px);
}
.dash-header-inner {
  max-width: 1400px;
  margin: 0 auto;
  padding: 16px 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}
.dash-eyebrow {
  font-size: 16px;
  font-weight: 400;
  letter-spacing: 0.15em;
  text-transform: uppercase;
  color: color-mix(in srgb, var(--cyan) 72%, var(--ink));
}
.dash-title {
  font-size: 30px;
  font-weight: 700;
  color: var(--ink);
  letter-spacing: -0.3px;
  margin: 2px 0;
}
.dash-subtitle { font-size: 16px; color: var(--mute); }
.header-right { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.dash-select {
  background: var(--bg);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 8px;
  padding: 7px 12px;
  font-size: 13px;
  cursor: pointer;
}
.btn-add-company {
  background: var(--bg);
  color: var(--blue-ink);
  border-radius: 8px;
  padding: 7px 14px;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
  transition: background 0.15s;
}
.btn-add-company:hover { background: #2563eb; }
.period-pill {
  display: flex;
  align-items: center;
  gap: 6px;
  background: var(--blue-soft);
  border: 1px solid var(--line);
  border-radius: 20px;
  padding: 5px 14px;
  font-size: 13px;
  color: var(--ink);
  font-weight: 500;
}
.period-dot {
  width: 7px; height: 7px;
  border-radius: 50%;
  background: #22c55e;
  box-shadow: 0 0 6px #22c55e;
  animation: pulse-dot 2s infinite;
}
@keyframes pulse-dot { 0%,100% { opacity:1; } 50% { opacity:0.4; } }

/* ── Body / Tabs ─────────────────────────────────────────── */
.dash-body {
  max-width: 1300px;
  margin: 0 auto;
  padding: 24px 24px 48px;
}
.dash-tabs {
  display: flex;
  gap: 4px;
  margin-bottom: 20px;
  border-bottom: 1px solid var(--line);
  overflow-x: auto;
}
.dash-tab {
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 10px 18px;
  font-size: 18px;
  font-weight: 500;
  color: var(--blue-ink);
  background: transparent;
  border: none;
  border-bottom: 2px solid transparent;
  cursor: pointer;
  transition: all 0.15s;
  white-space: nowrap;
  margin-bottom: -1px;
}
.dash-tab:hover { color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); }
.dash-tab.active { color: var(--ink); border-bottom-color: #ffffff; }
.tab-icon { font-size: 15px; }
.tab-content { animation: fadeIn 0.2s ease; }
@keyframes fadeIn { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:none; } }

/* ── Section Header ────────────────────────────────────── */
.section-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 20px;
  flex-wrap: wrap;
}
.section-title { font-size: 24px; font-weight: 700; color: var(--ink); margin: 0 0 4px; }
.section-sub   { font-size: 13px; color: var(--mute); margin: 0; }
.section-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.action-link {
  font-size: 13px;
  font-weight: 400;
  color: var(--ink);
  text-decoration: none;
  padding: 5px 12px;
  border: 1px solid #356db6;
  border-radius: 6px;
  transition: all 0.15s;
}
.action-link:hover { background: var(--blue-soft); border-color: #38bdf8; }
.action-link.blue { color: var(--blue-ink); border-color: #3730a3; }
.action-link.blue:hover { background: var(--blue-soft); }

/* ── Performance Grid ───────────────────────────────────── */
.perf-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 12px;
}
@media (max-width: 700px) { .perf-grid { grid-template-columns: 1fr; } }

.perf-card {
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 16px;
  padding: 12px;
  transition: border-color 0.2s;
  position: relative;
  overflow: hidden;
}
.perf-card::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
}
.perf-sales::before    { background: linear-gradient(90deg, #3b82f6, transparent); }
.perf-revenues::before { background: linear-gradient(90deg, #06b6d4, transparent); }
.perf-expenses::before { background: linear-gradient(90deg, #f59e0b, transparent); }
.perf-profit::before   { background: linear-gradient(90deg, #8b5cf6, transparent); }
.perf-card:hover { border-color: var(--line); }

.perf-card-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  margin-bottom: 18px;
}
.perf-card-label {
  font-size: 14px;
  font-weight: 400;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: color-mix(in srgb, var(--cyan) 72%, var(--ink));
  margin: 0 0 10px;
}
.perf-main-val {
  font-size: 20px;
  font-weight: 500;
  color: var(--ink);
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.perf-icon {
  width: 30px; height: 30px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  flex-shrink: 0;
}
.perf-icon-blue   { background: rgba(59,130,246,.15); border: 1px solid rgba(59,130,246,.3); }
.perf-icon-cyan   { background: rgba(6,182,212,.15);  border: 1px solid rgba(6,182,212,.3); }
.perf-icon-amber  { background: rgba(245,158,11,.15); border: 1px solid rgba(245,158,11,.3); }
.perf-icon-violet { background: rgba(139,92,246,.15); border: 1px solid rgba(139,92,246,.3); }

.no-data-label { font-size: 14px; color: var(--faint); font-style: italic; }

.mom-badge {
  font-size: 14px;
  font-weight: 500;
  padding: 2px 8px;
  border-radius: 20px;
}
.mom-badge.pos     { background: rgba(34,197,94,.18); color: var(--green-ink); }
.mom-badge.neg     { background: rgba(239,68,68,.18); color: var(--red-ink); }
.mom-badge.neutral { background: var(--blue-soft); color: var(--mute); }

.perf-trio {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 14px;
  margin-bottom: 18px;
}
.trio-item  { display: flex; flex-direction: column; gap: 4px; }
.trio-label { font-size: 14px; color: var(--ink); text-transform: uppercase; letter-spacing: 0.08em; }
.trio-val   { font-size: 22px; font-weight: 700; }
.trio-val.blue    { color: var(--blue-ink); }
.trio-val.cyan    { color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); }
.trio-val.amber   { color: var(--amber-ink); }
.trio-val.violet  { color: var(--k4); }
.trio-val.emerald { color: var(--green-ink); }
.trio-val.red     { color: var(--red-ink); }

.mini-chart {
  display: flex;
  align-items: flex-end;
  gap: 4px;
  height: 54px;
  padding-top: 8px;
  border-top: 1px solid var(--line);
}
.mini-bar-wrap {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3px;
  height: 100%;
  justify-content: flex-end;
  position: relative;
}
.mini-bar {
  width: 80%;
  border-radius: 3px 3px 0 0;
  min-height: 4px;
  transition: opacity 0.2s;
  position: relative;
  cursor: default;
}
.mini-bar:hover .mini-tip { display: block; }
.mini-tip {
  display: none;
  position: absolute;
  bottom: calc(100% + 4px);
  left: 50%;
  transform: translateX(-50%);
  background: var(--blue-soft);
  border: 1px solid var(--line);
  color: var(--ink);
  font-size: 16px;
  padding: 4px 7px;
  border-radius: 5px;
  white-space: nowrap;
  z-index: 10;
  pointer-events: none;
}
.mini-bar.blue    { background: rgba(59,130,246,.55); }
.mini-bar.cyan    { background: rgba(6,182,212,.55); }
.mini-bar.amber   { background: rgba(245,158,11,.55); }
.mini-bar.emerald { background: rgba(34,197,94,.55); }
.mini-bar.red     { background: rgba(239,68,68,.55); }
.mini-x { font-size: 14px; color: var(--ink); }

/* Color utilities */
.text-emerald { color: var(--green-ink); }
.text-red     { color: var(--red-ink); }
.muted        { color: var(--mute); }

/* ── Variance Table (new) ─────────────────────────────── */
.var-study-badge {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  color: var(--mute);
  margin-bottom: 16px;
}
.study-dot {
  width: 8px; height: 8px;
  border-radius: 50%;
  background: #22c55e;
  box-shadow: 0 0 6px #22c55e;
}
.study-type-chip {
  background: var(--blue-soft);
  color: var(--blue-ink);
  border-radius: 4px;
  padding: 2px 9px;
  font-size: 11px;
  font-weight: 700;
  text-transform: capitalize;
}

.var-table-wrap {
  border: 1px solid var(--line);
  border-radius: 14px;
  overflow: hidden;
}
.var-table-colheads {
  display: grid;
  grid-template-columns: 1fr 130px 130px 130px 100px 120px;
  padding: 10px 18px;
  background: var(--card);
  border-bottom: 1px solid var(--line);
  font-size: 11px;
  font-weight: 400;
  letter-spacing: 0.09em;
  text-transform: uppercase;
  color: var(--ink);
  gap: 8px;
}
.var-rows { background: var(--card); }
.var-row-new {
  display: grid;
  grid-template-columns: 1fr 130px 130px 130px 100px 120px;
  padding: 13px 18px;
  border-bottom: 1px solid var(--line);
  align-items: center;
  gap: 8px;
  transition: background 0.12s;
}
.var-row-new:last-child { border-bottom: none; }
.var-row-new:hover { background: #08408f; }
.var-row-bold {
  background: var(--surface-2);
  border-left: 2px solid var(--line);
  padding-left: 16px;
}
.var-row-bold:hover { background: var(--surface-2); }
.var-row-label {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 14px;
  font-weight: 500;
  color: var(--ink);
}
.var-row-bold .var-row-label { font-weight: 700; color: var(--ink); font-size: 15px; }

.col-budget     { }
.col-actual     { }
.col-var        { }
.col-pct        { }
.col-status     { }

.col-budget-val { color: var(--blue-ink); font-size: 14px; }
.col-actual-val { color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); font-size: 14px; }

.num-cell {
  font-size: 14px;
  color: var(--ink);
}

.var-pct-pill {
  display: inline-block;
  font-size: 12px;
  font-weight: 400;
  padding: 3px 9px;
  border-radius: 20px;
}
.pill-pos { background: rgba(34,197,94,.15); color: var(--green-ink); border: 1px solid rgba(34,197,94,.25); }
.pill-neg { background: rgba(239,68,68,.15); color: var(--red-ink); border: 1px solid rgba(239,68,68,.25); }

.var-dot {
  display: inline-block;
  width: 8px; height: 8px;
  border-radius: 50%;
  flex-shrink: 0;
}
.var-dot-blue    { background: #3b82f6; }
.var-dot-cyan    { background: #06b6d4; }
.var-dot-violet  { background: #8b5cf6; }
.var-dot-emerald { background: #22c55e; }
.var-dot-amber   { background: #f59e0b; }
.var-dot-rose    { background: #f43f5e; }

.status-chip {
  display: inline-block;
  border-radius: 20px;
  padding: 3px 10px;
  font-size: 11px;
  font-weight: 400;
}
.status-chip.on-track  { background: rgba(34,197,94,.12); color: var(--green-ink); }
.status-chip.off-track { background: rgba(239,68,68,.12); color: var(--red-ink); }
.status-chip.no-data   { background: var(--blue-soft); color: var(--mute); }

.var-actions { display: flex; gap: 10px; margin-top: 16px; flex-wrap: wrap; }
.btn-var-action {
  display: inline-block;
  border-radius: 8px;
  padding: 9px 18px;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.15s;
}
.btn-var-action.purple { background: #4c1d95; color: var(--k4); border: 1px solid #6d28d9; }
.btn-var-action.purple:hover { background: #5b21b6; }
.btn-var-action.blue   { background: var(--blue-soft); color: var(--blue-ink); border: 1px solid #2563eb; }
.btn-var-action.blue:hover { background: #1d4ed8; }

/* ── Financial Statements Table ─────────────────────────── */
.fs-table-wrap {
  overflow-x: auto;
  border: 1px solid var(--line);
  border-radius: 14px;
}
.fs-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
  min-width: 900px;
}
.fs-table thead tr {
  background: var(--card);
  border-bottom: 2px solid var(--line);
}
.fs-table th {
  padding: 12px 16px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--mute);
}
.fs-row {
  background: var(--blue-soft);
  transition: background 0.12s;
}
.fs-row:hover { background: var(--blue-soft); }
.fs-row-border { border-bottom: 1px solid var(--line); }
.fs-row td { padding: 14px 16px; vertical-align: middle; }

.fs-period-cell  { min-width: 140px; }
.fs-period-label { font-size: 14px; font-weight: 600; color: var(--ink); margin: 0 0 3px; }
.fs-period-sub   { font-size: 11px; color: var(--mute); }

.num-val { font-size: 14px; font-weight: 700; }
.num-val.blue    { color: var(--blue-ink); }
.num-val.emerald { color: var(--green-ink); }
.num-val.red     { color: var(--red-ink); }
.num-val.cyan    { color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); }
.num-val.violet  { color: var(--k4); }
.num-sub { font-size: 11px; color: var(--mute); margin-top: 2px; }

.ratio-val-cell {
  font-size: 14px;
  color: var(--ink);
  font-weight: 400;
}

.fs-status-chip {
  display: inline-block;
  font-size: 11px;
  font-weight: 400;
  border-radius: 20px;
  padding: 3px 10px;
  text-transform: capitalize;
  border: 1px solid;
}
.chip-final { background: rgba(34,197,94,.1); color: var(--green-ink); border-color: rgba(34,197,94,.3); }
.chip-draft { background: rgba(245,158,11,.1); color: var(--amber-ink); border-color: rgba(245,158,11,.3); }

.fs-view-link {
  font-size: 13px;
  font-weight: 600;
  color: color-mix(in srgb, var(--cyan) 72%, var(--ink));
  text-decoration: none;
  transition: color 0.12s;
  white-space: nowrap;
}
.fs-view-link:hover { color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); }

/* ── KPI Grid ────────────────────────────────────────────── */
.kpi-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
  gap: 14px;
}
.kpi-card {
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 14px;
  overflow: hidden;
  transition: border-color 0.2s;
}
.kpi-card:hover { border-color: var(--line); }
.kpi-status-bar { height: 3px; }
.kpi-bar-on_track  { background: linear-gradient(90deg, #22c55e, transparent); }
.kpi-bar-at_risk   { background: linear-gradient(90deg, #f59e0b, transparent); }
.kpi-bar-off_track { background: linear-gradient(90deg, #ef4444, transparent); }
.kpi-bar-no_data   { background: var(--blue-soft); }
.kpi-inner { padding: 16px; }
.kpi-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 6px;
  margin-bottom: 10px;
}
.kpi-name {
  font-size: 13px;
  font-weight: 400;
  color: var(--ink);
  line-height: 1.3;
  flex: 1;
}
.kpi-cat {
  font-size: 9px;
  font-weight: 400;
  text-transform: uppercase;
  letter-spacing: 0.1em;
  background: var(--bg);
  color: var(--ink);
  border-radius: 4px;
  padding: 2px 6px;
  flex-shrink: 0;
}
.kpi-val-row {
  display: flex;
  align-items: baseline;
  gap: 4px;
  margin-bottom: 4px;
}
.kpi-actual {
  font-size: 22px;
  font-weight: 800;
}
.kpi-actual.kpi-emerald { color: var(--green-ink); }
.kpi-actual.kpi-amber   { color: var(--amber-ink); }
.kpi-actual.kpi-red     { color: var(--red-ink); }
.kpi-actual.kpi-muted   { color: var(--mute); }
.kpi-target { font-size: 13px; color: var(--mute); }
.kpi-var { font-size: 12px; font-weight: 600; margin-bottom: 10px; }
.kpi-var.muted { color: var(--mute); }
.kpi-spark { height: 32px; margin-top: 8px; border-top: 1px solid var(--line); padding-top: 6px; }
.kpi-spark svg { width: 100%; height: 100%; }

/* ── Empty States ────────────────────────────────────────── */
.empty-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-height: 60vh;
  text-align: center;
  padding: 40px;
}
.empty-state .empty-icon { font-size: 48px; margin-bottom: 16px; }
.empty-state h2 { font-size: 20px; font-weight: 700; color: var(--mute); margin: 0 0 8px; }
.empty-state p  { font-size: 14px; color: var(--faint); max-width: 400px; }
.empty-panel {
  background: var(--card);
  border: 1px dashed var(--line);
  border-radius: 16px;
  padding: 52px 24px;
  text-align: center;
}
.empty-panel-icon { font-size: 40px; margin-bottom: 12px; }
.empty-panel h3 { font-size: 17px; font-weight: 700; color: var(--mute); margin: 0 0 8px; }
.empty-panel p  { font-size: 14px; color: var(--faint); max-width: 400px; margin: 0 auto; }
.btn-primary {
  display: inline-block;
  background: var(--card);
  border: 1px solid #6366f1;
  color: var(--blue-ink);
  border-radius: 8px;
  padding: 9px 18px;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.15s;
}
.btn-primary:hover { background: #2a4a7a; }
.mt-4 { margin-top: 16px; }

/* ── Company Grid (super admin) ──────────────────────────── */
.company-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 12px;
}
.company-card {
  display: flex;
  align-items: center;
  gap: 12px;
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 12px;
  padding: 16px;
  text-decoration: none;
  transition: all 0.15s;
}
.company-card:hover { border-color: var(--line); }
.company-avatar {
  width: 38px; height: 38px;
  border-radius: 10px;
  background: var(--card);
  color: var(--blue-ink);
  font-size: 16px;
  font-weight: 800;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.company-name { font-size: 14px; font-weight: 700; color: var(--ink); margin: 0 0 2px; }
.company-sub  { font-size: 11px; color: var(--faint); }
.company-status {
  margin-left: auto;
  font-size: 10px;
  font-weight: 700;
  border-radius: 20px;
  padding: 3px 9px;
  flex-shrink: 0;
}
.company-status.active   { background: rgba(34,197,94,.12); color: var(--green-ink); }
.company-status.inactive { background: var(--blue-soft); color: var(--faint); }

/* ── Utilities ────────────────────────────────────────────── */
.text-right   { text-align: right; }
.flex         { display: flex; }
.items-center { align-items: center; }
.gap-2        { gap: 8px; }

/* ── Date Range Bar ───────────────────────────────────────── */
.date-range-bar {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 10px;
  padding: 6px 14px;
  flex-wrap: wrap;
}
.date-range-label {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--mute);
}
.date-range-sep {
  font-size: 12px;
  color: var(--blue-ink);
}
.date-input {
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 6px;
  color: var(--ink);
  font-size: 13px;
  font-weight: 500;
  padding: 4px 8px;
  cursor: pointer;
  outline: none;
  width: 130px;
}
.date-input:focus {
  border-color: #38bdf8;
}
.date-input::-webkit-calendar-picker-indicator {
  filter: invert(0.6);
  cursor: pointer;
}
.date-apply-btn {
  background: var(--card);
  border: 1px solid #3b82f6;
  color: var(--blue-ink);
  border-radius: 6px;
  padding: 4px 12px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.15s;
  white-space: nowrap;
}
.date-apply-btn:hover {
  background: #2563eb;
  color: #fff;
}
.as-of-badge {
  font-size: 11px;
  font-weight: 700;
  color: color-mix(in srgb, var(--cyan) 72%, var(--ink));
  background: rgba(56,189,248,.1);
  border: 1px solid rgba(56,189,248,.2);
  border-radius: 20px;
  padding: 2px 9px;
  white-space: nowrap;
}
</style>
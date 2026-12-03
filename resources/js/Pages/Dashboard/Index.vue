<template>
  <Head :title="tx('Command Center')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <p class="eyebrow">{{ tx('ProFinova NBFS · Command Center') }}</p>
        <h2>{{ currentCompany ? currentCompany.name : tx('Welcome') }}</h2>
        <p class="lead mb0">{{ todayFormatted }} · {{ user.name }}</p>
      </div>
      <div class="actions">
        <template v-if="isSuperAdmin">
          <label for="hm-company" class="vh">{{ tx('Company') }}</label>
          <select id="hm-company" v-model="selectedCompanyId" class="sel" @change="switchCompany">
            <option value="">{{ tx('— All Companies —') }}</option>
            <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
          <Link :href="route('companies.create')" class="btn">{{ tx('+ Add Company') }}</Link>
        </template>
        <span v-if="currentCompany" class="badge hm-period"><i class="hm-live" aria-hidden="true"></i>{{ currentMonth }}</span>
      </div>
    </div>

    <div v-if="!currentCompany && !isSuperAdmin" class="empty hm-empty">
      <span class="hm-empty-ic" aria-hidden="true">🏢</span>
      <strong>{{ tx('No Company Assigned') }}</strong>
      <p class="mute small mb0">{{ tx('You haven\'t been assigned to a company yet. Contact your administrator.') }}</p>
    </div>

    <div v-else class="hm-body">
      <nav class="subtabs" :aria-label="tx('Dashboard')">
        <button v-for="tab in tabs" :key="tab.key" type="button" :class="{ on: activeTab === tab.key }" :aria-pressed="String(activeTab === tab.key)" @click="activeTab = tab.key"><span aria-hidden="true">{{ tab.icon }}</span> {{ tx(tab.label) }}</button>
      </nav>

      <!-- the performance of each module -->
      <section v-if="activeTab === 'performance'" class="hm-tab">
        <div class="row hm-head">
          <div>
            <h3 class="mb0">{{ tx('Performance Overview') }}</h3>
            <p class="mute small mb0">{{ tx('Current month · Last 3 months · Year-to-date') }}<span v-if="perf.as_of_label">{{ ' ' }}{{ tx('· as of') }} <strong>{{ perf.as_of_label }}</strong></span></p>
          </div>
          <div v-if="currentCompany" class="row gap2 hm-links">
            <Link :href="route('company.sales.index', currentCompany.id)" class="btn btn-line sm">{{ tx('Sales →') }}</Link>
            <Link :href="route('company.revenues.index', currentCompany.id)" class="btn btn-line sm">{{ tx('Revenues →') }}</Link>
            <Link :href="route('company.expenses.index', currentCompany.id)" class="btn btn-line sm">{{ tx('Expenses →') }}</Link>
            <Link :href="route('company.profitability.index', currentCompany.id)" class="btn btn-line sm">{{ tx('Profitability →') }}</Link>
          </div>
        </div>

        <div class="hm-perf">
          <article v-for="c in PERF_CARDS" :key="c.key" class="card hm-perf-card" :class="c.tone" :data-key="c.key">
            <div class="hm-perf-top">
              <div>
                <p class="hm-label mb0">{{ tx(c.label) }}</p>
                <p v-if="perf[c.key]?.has_data" class="mb0 hm-main"><b class="num" :class="c.signed ? signClass(perf[c.key].current) : 'hm-tone-text'">{{ fmt(perf[c.key].current) }}</b> <span class="badge num" :class="momBadge(perf[c.key].mom_pct, c.inverse)">{{ momLabel(perf[c.key].mom_pct) }}</span></p>
                <p v-else class="mute small mb0">{{ tx(c.empty) }}</p>
              </div>
              <span class="hm-perf-ic" aria-hidden="true">{{ c.icon }}</span>
            </div>
            <dl v-if="perf[c.key]?.has_data" class="hm-trio">
              <div><dt>{{ c.now }}</dt><dd class="num" :class="c.signed ? signClass(perf[c.key].current) : 'hm-tone-text'">{{ fmt(perf[c.key].current) }}</dd></div>
              <div><dt>{{ c.l3 }}</dt><dd class="num hm-tone-text">{{ fmt(perf[c.key].l3) }}</dd></div>
              <div><dt>{{ tx('Year-to-Date') }}</dt><dd class="num hm-tone-text">{{ fmt(perf[c.key].ytd) }}</dd></div>
            </dl>
            <div v-if="perf[c.key]?.has_data && Object.keys(perf[c.key].monthly ?? {}).length" class="hm-bars" role="img" :aria-label="tx('{label} by month', { label: c.label })">
              <div v-for="(val, lbl) in perf[c.key].monthly" :key="lbl" class="hm-bar-wrap" :title="lbl + ': ' + fmt(val)">
                <span class="hm-bar" :class="c.signed ? (val >= 0 ? 'tone-green' : 'tone-red') : ''" :style="{ height: (c.signed ? Math.max(10, barH(Math.abs(val), perf[c.key].monthly, true)) : barH(val, perf[c.key].monthly)) + '%' }"></span>
                <span class="hm-bar-x">{{ lbl.split(' ')[0] }}</span>
              </div>
            </div>
          </article>
        </div>
      </section>

      <!-- the annual plan against the actuals -->
      <section v-if="activeTab === 'variance'" class="hm-tab">
        <div class="row hm-head">
          <div>
            <h3 class="mb0">{{ tx('Annual Plans & Variance Analysis') }}</h3>
            <p class="mute small mb0">{{ tx('YTD Actuals vs Annual Budget from the active dashboard study') }}</p>
          </div>
          <Link v-if="currentCompany" :href="route('company.financial-studies.index', currentCompany.id)" class="btn btn-line sm">{{ tx('All Studies →') }}</Link>
        </div>

        <div v-if="!annualPlan" class="empty hm-empty">
          <span class="hm-empty-ic" aria-hidden="true">📋</span>
          <strong>{{ tx('No Active Dashboard Study') }}</strong>
          <p class="mute small mb0">{{ tx('Go to Financial Studies and click the 📊 radio button next to a study to activate it for the dashboard.') }}</p>
          <Link v-if="currentCompany" :href="route('company.financial-studies.index', currentCompany.id)" class="btn">{{ tx('Open Financial Studies →') }}</Link>
        </div>

        <template v-else>
          <p class="note info small hm-plan">{{ tx('Active Plan:') }} <strong>{{ annualPlan.study_name }}</strong> <span class="badge">{{ annualPlan.study_type }}</span></p>
          <div class="tw nomax hm-var">
            <table>
              <thead>
                <tr>
                  <th>{{ tx('Metric') }}</th>
                  <th class="num">{{ tx('Annual Budget') }}</th>
                  <th class="num">{{ tx('YTD Actual') }}</th>
                  <th class="num">{{ tx('Variance') }}</th>
                  <th class="num">{{ tx('Var %') }}</th>
                  <th>{{ tx('Status') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in annualPlan.rows" :key="row.key" :class="{ sub: ['gross_profit', 'ebitda', 'net_profit'].includes(row.key) }">
                  <td class="name-cell"><span class="row gap2"><i class="hm-dot" :class="VAR_TONE[row.color]" aria-hidden="true"></i>{{ tx(row.label) }}</span></td>
                  <td class="num mute">{{ fmt(row.budget) }}</td>
                  <td class="num" :class="row.actual !== 0 ? 'hm-strong' : 'mute'">{{ row.actual !== 0 ? fmt(row.actual) : '—' }}</td>
                  <td class="num" :class="row.var >= 0 ? 'pos' : 'neg'">{{ row.var !== 0 ? (row.var >= 0 ? '+' : '') + fmt(row.var) : '—' }}</td>
                  <td class="num"><span v-if="row.var_pct != null" class="badge num" :class="row.var_pct >= 0 ? 'b-green' : 'b-red'">{{ row.var_pct >= 0 ? '+' : '' }}{{ row.var_pct }}%</span><span v-else class="mute">—</span></td>
                  <td>
                    <span v-if="row.actual === 0" class="badge hm-flat">{{ tx('No Data') }}</span>
                    <span v-else-if="row.var >= 0" class="badge b-green">{{ tx('✓ On Track') }}</span>
                    <span v-else class="badge b-red">{{ tx('✗ Behind') }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="currentCompany && annualPlan" class="row gap2 hm-actions">
            <Link :href="route('company.financial-studies.results.actuals', { company: currentCompany.id, study: annualPlan.study_id })" class="btn btn-line">{{ tx('✏️ Enter Actuals') }}</Link>
            <Link :href="route('company.financial-studies.variance', { company: currentCompany.id, study: annualPlan.study_id })" class="btn">{{ tx('📊 Full Variance Report') }}</Link>
          </div>
        </template>
      </section>

      <!-- the last financial statements -->
      <section v-if="activeTab === 'statements'" class="hm-tab">
        <div class="row hm-head">
          <div>
            <h3 class="mb0">{{ tx('Financial Statements') }}</h3>
            <p class="mute small mb0">{{ tx('Last 3 statements — key figures & ratios') }}</p>
          </div>
          <div v-if="currentCompany" class="row gap2 hm-links">
            <Link :href="route('company.financial-statements.index', currentCompany.id)" class="btn btn-line sm">{{ tx('All Statements →') }}</Link>
            <Link :href="route('company.financial-statements.create', currentCompany.id)" class="btn sm">{{ tx('+ New Statement') }}</Link>
          </div>
        </div>

        <div v-if="!financialStatements.length" class="empty hm-empty">
          <span class="hm-empty-ic" aria-hidden="true">📑</span>
          <strong>{{ tx('No Financial Statements Yet') }}</strong>
          <p class="mute small mb0">{{ tx('Create your first financial statement to start tracking performance and ratios.') }}</p>
          <Link v-if="currentCompany" :href="route('company.financial-statements.create', currentCompany.id)" class="btn">{{ tx('Create First Statement →') }}</Link>
        </div>

        <div v-else class="tw nomax hm-fs">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Period') }}</th>
                <th class="num">{{ tx('Revenue') }}</th>
                <th class="num">{{ tx('Net Profit') }}</th>
                <th class="num">{{ tx('Total Assets') }}</th>
                <th class="num">{{ tx('Total Equity') }}</th>
                <th class="num">{{ tx('NIM %') }}</th>
                <th class="num">{{ tx('ROE %') }}</th>
                <th class="num">{{ tx('Net Margin %') }}</th>
                <th class="num">{{ tx('Cost/Inc %') }}</th>
                <th>{{ tx('Status') }}</th>
                <th><span class="vh">{{ tx('Open') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="stmt in financialStatements" :key="stmt.id">
                <td class="name-cell"><strong>{{ fmtPeriod(stmt.period_from, stmt.period_to) }}</strong><br><span class="small mute">{{ tx(stmt.label) }}</span></td>
                <td class="num hm-blue">{{ fmt(stmt.revenue) }}</td>
                <td class="num" :class="(stmt.net_profit ?? 0) >= 0 ? 'pos' : 'neg'">{{ fmt(stmt.net_profit) }}<template v-if="stmt.net_profit && stmt.revenue > 0"><br><span class="small mute">{{ ((stmt.net_profit / stmt.revenue) * 100).toFixed(1) }}%</span></template></td>
                <td class="num hm-cyan">{{ fmt(stmt.total_assets) }}</td>
                <td class="num hm-violet">{{ fmt(stmt.total_equity) }}</td>
                <td class="num">{{ stmt.nim?.toFixed(1) ?? '—' }}%</td>
                <td class="num">{{ stmt.roe?.toFixed(1) ?? '—' }}%</td>
                <td class="num">{{ stmt.net_margin?.toFixed(1) ?? '—' }}%</td>
                <td class="num">{{ stmt.cost_income?.toFixed(1) ?? '—' }}%</td>
                <td><span class="badge hm-status" :class="stmt.status === 'final' ? 'b-green' : 'b-amber'">{{ stmt.status }}</span></td>
                <td><Link v-if="currentCompany" :href="route('company.financial-statements.show', { company: currentCompany.id, statement: stmt.id })" class="small">{{ tx('View →') }}</Link></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- the KPIs of the month -->
      <section v-if="activeTab === 'kpis'" class="hm-tab">
        <div class="row hm-head">
          <div>
            <h3 class="mb0">{{ tx('KPI Dashboard') }}</h3>
            <p class="mute small mb0">{{ tx('{currentMonth} · Active metrics snapshot', { currentMonth: currentMonth }) }}</p>
          </div>
          <div v-if="currentCompany" class="row gap2 hm-links">
            <Link :href="route('company.kpis.index', currentCompany.id)" class="btn btn-line sm">{{ tx('Full KPI Dashboard →') }}</Link>
            <Link :href="route('company.kpis.entry', currentCompany.id)" class="btn sm">{{ tx('Enter Values') }}</Link>
          </div>
        </div>

        <div v-if="!kpiCards.length" class="empty hm-empty">
          <span class="hm-empty-ic" aria-hidden="true">🎯</span>
          <strong>{{ tx('No KPI Data for {currentMonth}', { currentMonth: currentMonth }) }}</strong>
          <p class="mute small mb0">{{ tx('Enter KPI values for the current period or check your KPI library to ensure definitions are active.') }}</p>
          <Link v-if="currentCompany" :href="route('company.kpis.entry', currentCompany.id)" class="btn">{{ tx('Enter KPI Values →') }}</Link>
        </div>

        <div v-else class="hm-kpis">
          <article v-for="kpi in kpiCards" :key="kpi.id" class="card hm-kpi" :class="kpiTone(kpi)">
            <div class="row hm-kpi-top">
              <p class="mb0 small"><strong>{{ kpi.name }}</strong></p>
              <span class="badge hm-flat">{{ kpi.category }}</span>
            </div>
            <p class="mb0"><b class="num hm-kpi-val" :class="kpiValColor(kpi)">{{ fmtKpi(kpi.actual, kpi.unit) }}</b><span v-if="kpi.target != null" class="small mute num"> / {{ fmtKpi(kpi.target, kpi.unit) }}</span></p>
            <p v-if="kpi.variance_pct != null" class="small mb0" :class="kpiVarColor(kpi)">{{ tx('{v}{v2}% vs target', { v: kpi.variance_pct >= 0 ? '+' : '', v2: kpi.variance_pct?.toFixed(1) }) }}</p>
            <p v-else class="small mute mb0">{{ tx('No target set') }}</p>
            <svg v-if="kpi.trend?.some(v => v > 0)" class="hm-spark" viewBox="0 0 80 30" preserveAspectRatio="none" aria-hidden="true">
              <polyline :points="sparkPoints(kpi.trend)" />
            </svg>
          </article>
        </div>
      </section>

      <!-- every company, for a super admin with none chosen -->
      <section v-if="isSuperAdmin && !currentCompany && companies.length" class="hm-tab">
        <h3>{{ tx('All Companies') }}</h3>
        <div class="hm-companies">
          <Link v-for="c in companies" :key="c.id" :href="route('companies.show', c.id)" class="card hm-company">
            <span class="hm-avatar" aria-hidden="true">{{ c.name.charAt(0) }}</span>
            <span class="hm-company-name">
              <strong>{{ c.name }}</strong>
              <span class="small mute">{{ c.legal_structure || tx('NBFS Company') }}</span>
            </span>
            <span class="badge" :class="c.is_active ? 'b-green' : 'hm-flat'">{{ c.is_active ? tx('Active') : tx('Inactive') }}</span>
          </Link>
        </div>
      </section>
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import { tx } from '@/i18n/tx'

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
  { key: 'performance', icon: '📈', label: tx('Performance') },
  { key: 'variance',    icon: '📋', label: tx('Annual Plans & Variance') },
  { key: 'statements',  icon: '🗂️', label: tx('Financial Statements') },
  { key: 'kpis',        icon: '🎯', label: tx('KPIs') },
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

// the badge of a month-on-month change (momClass gives pos / neg / neutral)
function momBadge(pct, inverse = false) {
  return { pos: 'b-green', neg: 'b-red', neutral: 'hm-flat' }[momClass(pct, inverse)]
}

// ── Performance cards ─────────────────────────────────────────────────────────
// each module in its tone; expenses read a rise as bad, profitability is coloured by its sign
// the figures of a card: the profit card counts financial statements, the others count months
const BY_MONTH = { now: tx('Current Month'), l3: tx('Last 3 Months') }
const PERF_CARDS = [
  { key: 'sales',         label: tx('Sales / Disbursements'),  icon: '📤', tone: 'tone-blue',   empty: tx('No sales data uploaded yet'), ...BY_MONTH },
  { key: 'revenues',      label: tx('Revenues Analysis'),      icon: '💰', tone: 'tone-cyan',   empty: tx('No revenues data uploaded yet'), ...BY_MONTH },
  { key: 'expenses',      label: tx('Expenses Analysis'),      icon: '💸', tone: 'tone-amber',  empty: tx('No expenses data uploaded yet'), inverse: true, ...BY_MONTH },
  { key: 'profitability', label: tx('Profitability Analysis'), icon: '📊', tone: 'tone-violet', empty: tx('No financial statements yet'), signed: true, now: tx('Net Profit (Latest)'), l3: tx('Last 3 Periods') },
]
const signClass = val => (val >= 0 ? 'pos' : 'neg')

// the tone of a variance row, by the colour name the server gives it
const VAR_TONE = { blue: 'tone-blue', cyan: 'tone-cyan', violet: 'tone-violet', emerald: 'tone-green', amber: 'tone-amber', rose: 'tone-red' }

// ── KPI helpers ───────────────────────────────────────────────────────────────
function kpiValColor(kpi) {
  if (kpi.status === 'on_track')  return 'pos'
  if (kpi.status === 'at_risk')   return 't-amber'
  if (kpi.status === 'off_track') return 'neg'
  return 'mute'
}
function kpiVarColor(kpi) {
  if (kpi.variance_pct == null) return 'mute'
  const good = kpi.variance_pct >= 0 ? kpi.higher_is_better : !kpi.higher_is_better
  return good ? 'pos' : 'neg'
}
// the tone of a KPI card: its top edge and its sparkline
function kpiTone(kpi) {
  if (kpi.status === 'on_track')  return 'tone-green'
  if (kpi.status === 'at_risk')   return 'tone-amber'
  if (kpi.status === 'off_track') return 'tone-red'
  return ''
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
.hm-period {
  gap: 6px;
}

/* the live dot of the current month */
.hm-live {
  display: inline-block;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--green);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--green) 25%, transparent);
}

.hm-empty {
  max-width: none;
  align-items: center;
  text-align: center;
}

.hm-empty-ic {
  font-size: 30px;
}

.hm-flat {
  background: var(--surface-3);
  color: var(--mute);
}

.hm-tab {
  display: grid;
  gap: var(--s4);
}

.hm-tab .card {
  margin-bottom: 0;
}

.hm-head {
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--s3);
}

.hm-links {
  flex-wrap: wrap;
}

/* the module cards, two to a row, each in its tone */
.hm-perf {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: var(--s4);
}

.hm-perf-card {
  display: grid;
  gap: var(--s3);
  border-top: 4px solid var(--tone, var(--line-2));
}

.hm-perf-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s3);
}

.hm-label {
  color: var(--mute);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.hm-main b {
  font-size: 26px;
  line-height: 1.3;
}

.hm-tone-text {
  color: color-mix(in srgb, var(--tone, var(--ink)) 70%, var(--ink));
}

.hm-perf-ic {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 42px;
  height: 42px;
  border: 1px solid color-mix(in srgb, var(--tone, var(--line)) 30%, var(--line));
  border-radius: var(--r-md);
  background: color-mix(in srgb, var(--tone, var(--line)) 12%, var(--card));
  font-size: 20px;
}

.hm-trio {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--s2);
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

.hm-trio dt {
  color: var(--mute);
  font-size: 11px;
}

.hm-trio dd {
  margin: 2px 0 0;
  font-weight: 700;
}

/* the monthly bars, drawn in the card tone (profit by its sign) */
.hm-bars {
  display: flex;
  align-items: flex-end;
  gap: 4px;
  height: 78px;
}

.hm-bar-wrap {
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
  justify-content: flex-end;
  gap: 3px;
  height: 100%;
}

.hm-bar {
  display: block;
  width: 100%;
  border-radius: 4px 4px 0 0;
  background: color-mix(in srgb, var(--tone, var(--blue)) 60%, var(--card));
}

.hm-bar-x {
  color: var(--mute);
  font-size: 10px;
}

.hm-plan {
  margin: 0;
}

.hm-dot {
  display: inline-block;
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--tone, var(--faint));
}

.hm-strong {
  font-weight: 700;
}

/* the sub-total rows keep the colours of their figures */
.hm-var tr.sub td.pos { color: var(--pos); }
.hm-var tr.sub td.neg { color: var(--neg); }
.hm-var tr.sub td.mute { color: var(--mute); }

.hm-actions {
  flex-wrap: wrap;
}

.hm-blue { color: var(--blue-ink); }
.hm-cyan { color: color-mix(in srgb, var(--k6) 70%, var(--ink)); }
.hm-violet { color: color-mix(in srgb, var(--k4) 70%, var(--ink)); }

.hm-status {
  text-transform: capitalize;
}

/* the KPI cards, each in the tone of its status */
.hm-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr));
  gap: var(--s3);
}

.hm-kpi {
  display: grid;
  gap: 6px;
  border-top: 4px solid var(--tone, var(--line-2));
}

.hm-kpi-top {
  justify-content: space-between;
  gap: var(--s2);
}

.hm-kpi-val {
  font-size: 22px;
}

.hm-spark {
  width: 100%;
  height: 30px;
}

.hm-spark polyline {
  fill: none;
  stroke: var(--tone, var(--faint));
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.5;
}

/* every company */
.hm-companies {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: var(--s3);
}

.hm-company {
  display: flex;
  align-items: center;
  gap: var(--s3);
  color: var(--ink);
  text-decoration: none;
}

.hm-company:hover {
  border-color: var(--blue);
}

.hm-avatar {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  border-radius: var(--r-md);
  background: var(--blue-soft);
  color: var(--blue-ink);
  font-weight: 800;
}

.hm-company-name {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
}
</style>

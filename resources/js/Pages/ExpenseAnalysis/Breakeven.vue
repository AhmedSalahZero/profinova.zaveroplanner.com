<template>
  <Head :title="tx('Breakeven Analysis — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <p class="eyebrow mt2">{{ tx('Expenses') }}</p>
        <h2>{{ tx('📊 Breakeven Analysis') }}</h2>
        <p class="lead mb0">{{ tx('{name} — Fixed vs Variable cost classification using correlation with revenue', { name: company.name }) }}</p>
        <div class="row mt3 be-dates">
          <input v-model="dateFrom" type="date" :min="minDate" :max="maxDate" class="inp" :aria-label="tx('From')" />
          <span class="mute" aria-hidden="true">→</span>
          <input v-model="dateTo" type="date" :min="minDate" :max="maxDate" class="inp" :aria-label="tx('To')" />
          <button type="button" class="btn" :disabled="loading" @click="calculate">{{ loading ? tx('Calculating...') : tx('Calculate Breakeven') }}</button>
        </div>
      </div>
      <div class="actions">
        <a :href="`/companies/${company.id}/expenses/dashboard`" class="btn btn-line">{{ tx('Dashboard') }}</a>
        <a :href="`/companies/${company.id}/expenses/reports`" class="btn btn-line">{{ tx('Reports') }}</a>
        <span class="btn btn-amber" aria-current="page">{{ tx('Breakeven') }}</span>
      </div>
    </div>

    <!-- no sales to compare with -->
    <div v-if="!hasRevenues" class="note be-warn">
      <strong>{{ tx('Sales data required for full breakeven calculation') }}</strong>
      <p class="small mb0 mt1">{{ tx('To classify expenses as Fixed vs Variable, the system computes the Pearson correlation between each expense item and monthly revenue. Without sales data, the correlation cannot be calculated and all expenses will be shown as Fixed. Please upload sales data first for accurate results.') }}</p>
    </div>

    <!-- how it works -->
    <section class="card">
      <h3>{{ tx('How Classification Works') }}</h3>
      <p class="mb0 be-how">
        {{ tx('The system computes the') }} <strong>{{ tx('Pearson correlation coefficient (r)') }}</strong> {{ tx('between each expense item\'s monthly spending and monthly revenue. If') }} <strong class="pos">{{ tx('r ≥ 0.65') }}</strong>{{ tx(', the expense moves with revenue → classified as') }} <strong class="be-var">{{ tx('Variable') }}</strong>{{ tx('. If') }} <strong class="neg">{{ tx('r < 0.65') }}</strong>{{ tx(', the expense is independent → classified as') }} <strong class="be-fix">{{ tx('Fixed') }}</strong>{{ tx('. Breakeven Revenue = Fixed Costs ÷ Contribution Margin Ratio, where CM Ratio = (Revenue − Variable Costs) ÷ Revenue.') }}
      </p>
    </section>

    <!-- before a calculation -->
    <div v-if="!result" class="empty">
      <p class="mb0">{{ tx('Select a date range and click') }} <strong>{{ tx('Calculate Breakeven') }}</strong></p>
      <p class="mute small mb0">{{ tx('The system will automatically classify each expense as Fixed or Variable using statistical correlation with revenue.') }}</p>
    </div>

    <template v-else>

      <!-- the summary -->
      <p class="eyebrow">{{ tx('Breakeven Summary') }}</p>
      <div class="tiles be-tiles">
        <div class="tile"><span>{{ tx('Total Revenue') }}</span><b>{{ fmt(result.total_revenue) }}</b></div>
        <div class="tile"><span>{{ tx('Fixed Costs') }}</span><b>{{ fmt(result.fixed_total) }}</b><span>{{ tx('{fixedPct}% of expenses', { fixedPct: fixedPct }) }}</span></div>
        <div class="tile"><span>{{ tx('Variable Costs') }}</span><b>{{ fmt(result.variable_total) }}</b><span>{{ tx('{variablePct}% of expenses', { variablePct: variablePct }) }}</span></div>
        <div class="tile"><span>{{ tx('CM Ratio') }}</span><b>{{ result.cm_ratio !== null ? result.cm_ratio + '%' : tx('N/A') }}</b><span>{{ tx('Contribution Margin') }}</span></div>
        <div class="tile" :class="statusTile"><span>{{ tx('Breakeven Revenue') }}</span><b>{{ result.breakeven_revenue !== null ? fmt(result.breakeven_revenue) : tx('N/A') }}</b><span>{{ result.breakeven_pct !== null ? tx('{pct}% of revenue', { pct: result.breakeven_pct }) : '' }}</span></div>
        <div class="tile"><span>{{ tx('Safety Margin') }}</span><b :class="(result.safety_margin ?? 0) >= 0 ? 'pos' : 'neg'">{{ result.safety_margin !== null ? fmt(result.safety_margin) : tx('N/A') }}</b><span>{{ result.safety_margin_pct !== null ? Math.abs(result.safety_margin_pct) + '%' + ((result.safety_margin_pct ?? 0) >= 0 ? ' above breakeven' : ' below breakeven') : '' }}</span></div>
      </div>

      <!-- revenue against the breakeven point -->
      <section v-if="result.breakeven_revenue !== null" class="card">
        <h3>{{ tx('Revenue vs Breakeven Point') }}</h3>
        <div class="be-bars">
          <div class="be-bar tone-blue">
            <div class="row be-bar-head"><span>{{ tx('Fixed Costs') }}</span><strong>{{ fmt(result.fixed_total) }}</strong></div>
            <div class="be-track"><span :style="{ width: Math.min(fixedPctOfRev, 100) + '%' }"></span><em>{{ tx('{fixedPctOfRev}% of revenue', { fixedPctOfRev: fixedPctOfRev }) }}</em></div>
          </div>
          <div class="be-bar tone-pink">
            <div class="row be-bar-head"><span>{{ tx('Variable Costs') }}</span><strong>{{ fmt(result.variable_total) }}</strong></div>
            <div class="be-track"><span :style="{ width: Math.min(variablePctOfRev, 100) + '%' }"></span><em>{{ tx('{variablePctOfRev}% of revenue', { variablePctOfRev: variablePctOfRev }) }}</em></div>
          </div>
          <div class="be-bar be-be" :class="breakEvenStatus === 'healthy' ? 'tone-amber' : 'tone-red'">
            <div class="row be-bar-head"><strong>{{ tx('Breakeven Revenue') }}</strong><strong>{{ fmt(result.breakeven_revenue) }}</strong></div>
            <div class="be-track"><span :style="{ width: Math.min(result.breakeven_pct, 100) + '%' }"></span><i class="be-mark" aria-hidden="true"></i><em>{{ tx('{breakeven_pct}% of revenue', { breakeven_pct: result.breakeven_pct }) }}</em></div>
          </div>
          <div class="be-bar be-actual tone-blue">
            <div class="row be-bar-head"><span>{{ tx('Actual Revenue') }}</span><strong>{{ fmt(result.total_revenue) }}</strong></div>
            <div class="be-track"><span class="be-full">100%</span></div>
          </div>
        </div>
        <div class="row gap2 mt3">
          <span class="badge" :class="{ 'b-green': breakEvenStatus === 'healthy', 'b-amber': breakEvenStatus === 'caution', 'b-red': breakEvenStatus === 'at_risk' }">
            {{ breakEvenStatus === 'healthy' ? tx('✅ Healthy — Revenue well above breakeven') : breakEvenStatus === 'caution' ? tx('⚠️ Caution — Close to breakeven point') : tx('🚨 At Risk — Revenue below breakeven') }}
          </span>
          <span v-if="result.safety_margin_pct !== null" class="mute small">{{ tx('Safety margin: {safety_margin_pct}%', { safety_margin_pct: result.safety_margin_pct }) }}</span>
        </div>
      </section>

      <!-- no breakeven -->
      <div v-else class="note be-warn tc">
        <strong>{{ tx('Cannot Calculate Breakeven') }}</strong>
        <p class="small mb0 mt1">{{ tx('The Contribution Margin Ratio is zero or negative — variable costs equal or exceed revenue. Check if sales data exists for this period.') }}</p>
      </div>

      <!-- each expense item and its class -->
      <section class="card">
        <div class="row be-head">
          <h3 class="mb0">{{ tx('Expense Item Classification') }}</h3>
          <div class="row gap2">
            <div class="seg be-filter" role="group" :aria-label="tx('Classification')">
              <button type="button" class="btn sm" :class="{ 'btn-line': filterNature !== 'all' }" :aria-pressed="String(filterNature === 'all')" @click="filterNature = 'all'">{{ tx('All ({n})', { n: result.items.length }) }}</button>
              <button type="button" class="btn sm" :class="{ 'btn-line': filterNature !== 'fixed' }" :aria-pressed="String(filterNature === 'fixed')" @click="filterNature = 'fixed'">{{ tx('Fixed ({fixedCount})', { fixedCount: fixedCount }) }}</button>
              <button type="button" class="btn sm" :class="{ 'btn-line': filterNature !== 'variable' }" :aria-pressed="String(filterNature === 'variable')" @click="filterNature = 'variable'">{{ tx('Variable ({variableCount})', { variableCount: variableCount }) }}</button>
            </div>
            <div class="chart-leg">
              <span><i class="sq be-fix"></i>{{ tx('Fixed') }}</span>
              <span><i class="sq be-var"></i>{{ tx('Variable') }}</span>
            </div>
          </div>
        </div>
        <div class="tw nomax mt3">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Category') }}</th>
                <th>{{ tx('Expense Item') }}</th>
                <th class="num">{{ tx('Total Amount') }}</th>
                <th class="tc">{{ tx('Correlation (r)') }}</th>
                <th class="tc">{{ tx('Classification') }}</th>
                <th class="num">{{ tx('% of Total Expense') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(item, i) in filteredItems" :key="i">
                <td class="name-cell mute small">{{ item.category }}</td>
                <td class="name-cell"><strong>{{ item.item }}</strong></td>
                <td class="num">{{ fmt(item.total) }}</td>
                <td class="tc">
                  <span v-if="item.correlation !== null" class="be-r num" :class="item.correlation >= 0.65 ? 'be-var' : item.correlation >= 0.3 ? 'be-fix' : 'mute'">{{ item.correlation >= 0 ? '+' : '' }}{{ item.correlation }}</span>
                  <span v-else class="mute small"><i>{{ tx('No sales data') }}</i></span>
                </td>
                <td class="tc"><span class="badge be-nature" :class="item.nature === 'variable' ? 'tone-pink' : 'tone-blue'">{{ item.nature === 'variable' ? tx('📈 Variable') : tx('📌 Fixed') }}</span></td>
                <td class="num">
                  <span class="be-mini" :class="item.nature === 'variable' ? 'tone-pink' : 'tone-blue'"><span :style="{ width: Math.min(result.total_expense > 0 ? (item.total/result.total_expense*100) : 0, 100) + '%' }"></span></span>
                  <span class="mute small">{{ result.total_expense > 0 ? (item.total/result.total_expense*100).toFixed(1) : 0 }}%</span>
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="tot">
                <td colspan="2">{{ tx('Total') }}</td>
                <td class="num">{{ fmt(result.total_expense) }}</td>
                <td colspan="3"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <!-- fixed against variable by category -->
      <section class="card">
        <h3>{{ tx('Fixed vs Variable by Category') }}</h3>
        <div class="tw nomax">
          <table>
            <thead>
              <tr>
                <th>{{ tx('Category') }}</th>
                <th class="num">{{ tx('Fixed') }}</th>
                <th class="num">{{ tx('Variable') }}</th>
                <th class="num">{{ tx('Total') }}</th>
                <th class="tc">{{ tx('Fixed %') }}</th>
                <th class="tc">{{ tx('Variable %') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="cat in categorySummary" :key="cat.category">
                <td class="name-cell"><strong>{{ cat.category }}</strong></td>
                <td class="num be-fix">{{ fmt(cat.fixed) }}</td>
                <td class="num be-var">{{ fmt(cat.variable) }}</td>
                <td class="num"><strong>{{ fmt(cat.total) }}</strong></td>
                <td class="tc"><span class="be-mini tone-blue"><span :style="{ width: (cat.total > 0 ? (cat.fixed/cat.total*100).toFixed(0) : 0) + '%' }"></span></span> <span class="small be-fix">{{ cat.total > 0 ? (cat.fixed/cat.total*100).toFixed(0) : 0 }}%</span></td>
                <td class="tc"><span class="be-mini tone-pink"><span :style="{ width: (cat.total > 0 ? (cat.variable/cat.total*100).toFixed(0) : 0) + '%' }"></span></span> <span class="small be-var">{{ cat.total > 0 ? (cat.variable/cat.total*100).toFixed(0) : 0 }}%</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- the formula, step by step -->
      <section class="card">
        <h3>{{ tx('Breakeven Formula Breakdown') }}</h3>
        <div class="be-steps">
          <div class="be-step">
            <p class="eyebrow mb0">{{ tx('Step 1') }}</p>
            <p class="mute small mb0">{{ tx('Contribution Margin') }}</p>
            <p class="be-formula">{{ tx('Revenue − Variable') }}</p>
            <p class="be-step-v be-cm">{{ fmt(result.total_revenue - result.variable_total) }}</p>
          </div>
          <div class="be-step">
            <p class="eyebrow mb0">{{ tx('Step 2') }}</p>
            <p class="mute small mb0">{{ tx('CM Ratio') }}</p>
            <p class="be-formula">{{ tx('CM ÷ Revenue') }}</p>
            <p class="be-step-v be-cm">{{ result.cm_ratio !== null ? result.cm_ratio + '%' : tx('N/A') }}</p>
          </div>
          <div class="be-step">
            <p class="eyebrow mb0">{{ tx('Step 3') }}</p>
            <p class="mute small mb0">{{ tx('Breakeven Revenue') }}</p>
            <p class="be-formula">{{ tx('Fixed ÷ CM Ratio') }}</p>
            <p class="be-step-v t-amber">{{ result.breakeven_revenue !== null ? fmt(result.breakeven_revenue) : tx('N/A') }}</p>
          </div>
          <div class="be-step">
            <p class="eyebrow mb0">{{ tx('Result') }}</p>
            <p class="mute small mb0">{{ tx('Safety Margin') }}</p>
            <p class="be-formula">{{ tx('Revenue − Breakeven') }}</p>
            <p class="be-step-v" :class="(result.safety_margin ?? 0) >= 0 ? 'pos' : 'neg'">{{ result.safety_margin !== null ? fmt(result.safety_margin) : tx('N/A') }}</p>
          </div>
        </div>
      </section>

    </template>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:     Object,
  defaultFrom: String,
  defaultTo:   String,
  minDate:     String,
  maxDate:     String,
  hasRevenues:    Boolean,
})

const loading     = ref(false)
const result      = ref(null)
const filterNature = ref('all')

const dateFrom = ref(props.defaultFrom ?? props.minDate ?? '')
const dateTo   = ref(props.defaultTo   ?? props.maxDate ?? '')

// ── Computed helpers ──

const breakEvenStatus = computed(() => {
  if (!result.value) return 'healthy'
  // No breakeven percentage means the business cannot break even in this period (no revenue, or the
  // variable costs use up all the revenue). That is NOT healthy, unless there is nothing to judge.
  if (result.value.breakeven_pct === null) return result.value.total_expense > 0 ? 'at_risk' : 'healthy'
  const pct = result.value.breakeven_pct
  if (pct <= 80) return 'healthy'
  if (pct <= 100) return 'caution'
  return 'at_risk'
})

// the breakeven tile in the state of the business: healthy green, caution amber, at risk red
const statusTile = computed(() => ({ healthy: 'ok', caution: 'warn', at_risk: 'bad' })[breakEvenStatus.value] ?? '')

const fixedPct = computed(() => {
  if (!result.value || result.value.total_expense === 0) return 0
  return Math.round(result.value.fixed_total / result.value.total_expense * 100)
})

const variablePct = computed(() => {
  if (!result.value || result.value.total_expense === 0) return 0
  return Math.round(result.value.variable_total / result.value.total_expense * 100)
})

const fixedPctOfRev = computed(() => {
  if (!result.value || result.value.total_revenue === 0) return 0
  return Math.round(result.value.fixed_total / result.value.total_revenue * 100)
})

const variablePctOfRev = computed(() => {
  if (!result.value || result.value.total_revenue === 0) return 0
  return Math.round(result.value.variable_total / result.value.total_revenue * 100)
})

const fixedCount = computed(() =>
  result.value ? result.value.items.filter(i => i.nature === 'fixed').length : 0
)
const variableCount = computed(() =>
  result.value ? result.value.items.filter(i => i.nature === 'variable').length : 0
)

const filteredItems = computed(() => {
  if (!result.value) return []
  if (filterNature.value === 'all') return result.value.items
  return result.value.items.filter(i => i.nature === filterNature.value)
})

// Build per-category summary from items list
const categorySummary = computed(() => {
  if (!result.value) return []
  const map = {}
  for (const item of result.value.items) {
    if (!map[item.category]) {
      map[item.category] = { category: item.category, fixed: 0, variable: 0, total: 0 }
    }
    map[item.category].total += item.total
    if (item.nature === 'fixed') map[item.category].fixed += item.total
    else map[item.category].variable += item.total
  }
  return Object.values(map).sort((a, b) => b.total - a.total)
})

// ── Calculate ──
async function calculate() {
  loading.value = true
  result.value  = null
  filterNature.value = 'all'
  try {
    const { data } = await axios.post(
      `/companies/${props.company.id}/expenses/breakeven/calculate`,
      { date_from: dateFrom.value, date_to: dateTo.value }
    )
    result.value = data
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
}

// ── Format number ──
function fmt(val) {
  if (val === null || val === undefined) return '—'
  return Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
</script>

<style scoped>
.be-dates .inp {
  width: 150px;
}

.be-head {
  justify-content: space-between;
}

/* the no-sales and no-breakeven warnings */
.be-warn {
  display: block;
}

.be-how {
  line-height: 1.6;
}

/* the colour of a fixed and of a variable cost */
.be-fix { color: color-mix(in srgb, var(--k1) 80%, var(--ink)); }
.be-var { color: color-mix(in srgb, var(--k5) 80%, var(--ink)); }
.be-cm { color: color-mix(in srgb, var(--k4) 80%, var(--ink)); }
.chart-leg i.be-fix { color: var(--k1); }
.chart-leg i.be-var { color: var(--k5); }

/* the summary tiles: three to a row (large numbers), the breakeven tile in its state */
.be-tiles {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
}

.tiles > .tile.ok { --tc: var(--k3); }
.tiles > .tile.warn { --tc: var(--k2); }
.tiles > .tile.warn > b { color: var(--amber-ink); }
.tiles > .tile.bad { --tc: var(--red); }
.tiles > .tile.bad > b { color: var(--red-ink); }
.tile > b.pos { color: var(--pos); }
.tile > b.neg { color: var(--neg); }

/* revenue against the breakeven point */
.be-bars {
  display: flex;
  flex-direction: column;
  gap: var(--s4);
}

.be-bar-head {
  justify-content: space-between;
  margin-bottom: 6px;
  font-size: 12.5px;
}

.be-be .be-bar-head {
  color: color-mix(in srgb, var(--tone) 70%, var(--ink));
}

.be-track {
  position: relative;
  height: 20px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--surface-3);
}

.be-track > span {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: var(--tone, var(--faint));
}

.be-be .be-track > span {
  background: color-mix(in srgb, var(--tone) 60%, transparent);
}

/* the share label sits on a small card-coloured pill, so it stays readable over a long bar */
.be-track > em {
  position: absolute;
  top: 2px;
  bottom: 2px;
  inset-inline-end: 6px;
  display: flex;
  align-items: center;
  padding: 0 7px;
  border-radius: 99px;
  background: color-mix(in srgb, var(--card) 88%, transparent);
  color: var(--ink);
  font-size: 11.5px;
  font-style: normal;
  font-weight: 600;
}

.be-mark {
  position: absolute;
  top: 0;
  inset-inline-end: 0;
  width: 1px;
  height: 100%;
  background: var(--ink);
  opacity: .5;
}

.be-actual .be-track > .be-full {
  display: flex;
  align-items: center;
  width: 100%;
  padding-inline-start: 10px;
  border: 1.5px solid var(--tone);
  background: color-mix(in srgb, var(--tone) 22%, var(--card));
  color: var(--blue-ink);
  font-size: 11.5px;
  font-weight: 600;
}

/* the classification table */
.be-r {
  font-family: ui-monospace, monospace;
  font-size: 12.5px;
}

.be-nature {
  background: color-mix(in srgb, var(--tone) 14%, var(--card));
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
}

.be-mini {
  display: inline-block;
  width: 64px;
  height: 6px;
  margin-inline-end: 6px;
  overflow: hidden;
  border-radius: 99px;
  background: var(--surface-3);
  vertical-align: middle;
}

.be-mini > span {
  display: block;
  height: 100%;
  border-radius: 99px;
  background: var(--tone, var(--faint));
}

/* the formula steps */
.be-steps {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: var(--s3);
  text-align: center;
}

.be-step {
  padding: var(--s3);
  border-radius: var(--r-md);
  background: var(--surface-2);
}

.be-formula {
  margin: 4px 0 0;
  font-family: ui-monospace, monospace;
  font-size: 13px;
}

.be-step-v {
  margin: var(--s2) 0 0;
  font-size: 18px;
  font-weight: 700;
}
</style>

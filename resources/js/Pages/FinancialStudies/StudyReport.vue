<template>
  <Head :title="tx('Report — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">

    <div class="pagehead rp-head">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <h2 class="mt2">{{ tx('📄 Study Report') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <div class="row gap2 mt3 rp-actions">
          <!-- Section jump nav -->
          <div class="row gap2 rp-jump">
            <button v-for="s in availableSections" :key="s.key" type="button" class="btn btn-line sm" @click="scrollTo(s.key)">
              {{ s.icon }} {{ tx(s.label) }}
            </button>
          </div>
          <!-- Download PDF -->
          <button type="button" class="btn sm" @click="downloadPdf">
            <ZvIcon name="download" :size="15" /> {{ tx('Download PDF') }}
          </button>
        </div>
      </div>
    </div>

    <!-- ── REPORT BODY ── -->
    <div class="rp-page" id="report-body">

        <!-- ── COVER BLOCK ── -->
        <section class="card">
          <div class="rp-cover">
            <div>
              <p class="eyebrow">{{ tx('Financial Feasibility Study') }}</p>
              <h2 class="mb0">{{ study.name }}</h2>
              <p class="lead mb0">{{ company.name }}</p>
            </div>
            <div class="rp-meta small">
              <p><span class="mute">{{ tx('Currency:') }}</span> {{ study.study_currency }}</p>
              <p><span class="mute">{{ tx('Duration:') }}</span> {{ tx('{duration_years} years', { duration_years: study.duration_years }) }}</p>
              <p><span class="mute">{{ tx('Period:') }}</span> {{ fmtDate(study.study_start_date) }} – {{ fmtDate(study.study_end_date) }}</p>
              <p><span class="mute">{{ tx('Type:') }}</span> {{ study.business_type || '—' }}</p>
              <p><span class="mute">{{ tx('Sector:') }}</span> {{ study.business_sector || '—' }}</p>
            </div>
          </div>

          <!-- Step completion overview -->
          <div class="rp-steps">
            <div v-for="s in allSections" :key="s.key" class="rp-step" :class="{ 'is-done': hasData(s.key) }">
              <p class="rp-step-icon">{{ s.icon }}</p>
              <p class="small rp-step-label">{{ tx(s.label) }}</p>
              <p class="small rp-step-state">
                {{ hasWriteup(s.key) ? tx('✓ Written') : hasData(s.key) ? tx('◎ Data only') : tx('Pending') }}
              </p>
            </div>
          </div>
        </section>

        <!-- ── SECTIONS ── -->
        <section v-for="section in availableSections" :key="section.key" :id="'section-' + section.key"
          class="card rp-sec" :class="`rp-tone-${section.tone}`">

          <!-- Section header -->
          <div class="rp-sec-head">
            <span class="rp-sec-icon" aria-hidden="true">{{ section.icon }}</span>
            <div>
              <p class="rp-step-no">{{ section.stepNumber }}</p>
              <h3 class="mb0">{{ tx(section.label) }}</h3>
            </div>
            <div v-if="writeups[section.key]?.updated_at" class="small mute rp-updated">
              {{ tx('Last updated: {slice}', { slice: writeups[section.key].updated_at.slice(0,10) }) }}
            </div>
          </div>

          <!-- Data summary table -->
          <div v-if="section.tableData && section.tableData.rows.length > 0" class="rp-block">
            <p class="eyebrow">{{ tx('📊 Data Summary') }}</p>
            <div class="tw nomax">
              <table class="rp-table">
                <thead>
                  <tr>
                    <th v-for="col in section.tableData.columns" :key="col.key" :class="{ num: col.align === 'right' }">
                      {{ tx(col.label) }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in section.tableData.rows" :key="ri">
                    <td v-for="col in section.tableData.columns" :key="col.key"
                      :class="[col.align === 'right' ? 'num' : '', col.highlight ? 'rp-strong' : 'rp-plain',
                        col.isNeg && Number(String(row[col.key]).replace(/,/g,'')) < 0 ? 'c-neg' : '']">
                      {{ row[col.key] }}
                    </td>
                  </tr>
                </tbody>
                <tfoot v-if="section.tableData.totals">
                  <tr class="tot">
                    <td v-for="col in section.tableData.columns" :key="col.key"
                      :class="[col.align === 'right' ? 'num' : '', col.totalTone || 'c-dim']">
                      {{ section.tableData.totals[col.key] ?? '' }}
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>

          <!-- Write-up text -->
          <div class="rp-block">
            <p class="eyebrow">{{ tx('✍️ Analysis') }}</p>
            <div v-if="writeups[section.key]?.text"
              :dir="writeups[section.key]?.lang === 'ar' ? 'rtl' : 'ltr'"
              class="rp-text">
              {{ tx(writeups[section.key].text) }}
            </div>
            <p v-else class="mute small rp-none mb0">
              {{ tx('No write-up added yet for this section.') }}
              <Link :href="sectionEditLink(section.key)" class="backlink">{{ tx('Go to {label} →', { label: section.label }) }}</Link>
            </p>
          </div>
        </section>

        <!-- Empty state -->
        <div v-if="availableSections.length === 0" class="empty">
          <span class="rp-empty-icon" aria-hidden="true">📝</span>
          <h3 class="mb0">{{ tx('No data yet') }}</h3>
          <p class="mute small mb0">{{ tx('Complete each study step to populate this report.') }}</p>
        </div>

        <!-- Footer -->
        <p class="small mute tc mb0">
          {{ tx('Generated by ProFinova · {toLocaleDateString}', { toLocaleDateString: new Date().toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' }) }) }}
        </p>

    </div><!-- /report-body -->
  </ZaveroLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { grossSalary } from '@/Utils/salaryGrossUp.js'
import { tx } from '@/i18n/tx'

// ── Props ──────────────────────────────────────────────────────────────────
const props = defineProps({
  company:         { type: Object, required: true },
  study:           { type: Object, required: true },
  writeups:        { type: Object, default: () => ({}) },
  products:        { type: Array,  default: () => [] },
  projections:     { type: Object, default: () => ({}) },   // { products: [...] }
  manpowerData:    { type: Array,  default: () => [] },
  expensesData:    { type: Array,  default: () => [] },
  fixedAssetsData: { type: Array,  default: () => [] },
  openingBalance:  { type: Object, default: null },
})

// ── Section definitions ────────────────────────────────────────────────────
// tone: the ZAVERO chart colour of the section's edge and step number (rp-tone-* in the style)
const allSections = [
  { key: 'setup',           label: tx('Study Setup'),       icon: '🏗️',  stepNumber: tx('Step 1'), tone: 'mute', step: 'edit' },
  { key: 'sales',           label: tx('Sales Projection'),  icon: '📈',  stepNumber: tx('Step 2'), tone: 'k1',   step: 'sales' },
  { key: 'manpower',        label: tx('Manpower Plan'),     icon: '👷',  stepNumber: tx('Step 3'), tone: 'k4',   step: 'manpower' },
  { key: 'expenses',        label: tx('Expenses Plan'),     icon: '💸',  stepNumber: tx('Step 4'), tone: 'k2',   step: 'expenses' },
  { key: 'fixed_assets',    label: tx('Fixed Assets'),      icon: '🏢',  stepNumber: tx('Step 5'), tone: 'k6',   step: 'fixed-assets' },
  { key: 'opening_balance', label: tx('Opening Balance'),   icon: '⚖️',  stepNumber: tx('Step 6'), tone: 'k3',   step: 'opening-balance' },
  { key: 'results',         label: tx('Financial Results'), icon: '📊',  stepNumber: tx('Step 7'), tone: 'red',  step: 'results' },
]

// ── Data presence checks ────────────────────────────────────────────────────
function hasWriteup(key) {
  return !!props.writeups[key]?.text?.trim()
}

function hasData(key) {
  if (key === 'sales')           return (props.projections?.products?.length ?? 0) > 0
  if (key === 'manpower')        return props.manpowerData.length > 0
  if (key === 'expenses')        return props.expensesData.length > 0
  if (key === 'fixed_assets')    return props.fixedAssetsData.length > 0
  if (key === 'opening_balance') return !!props.openingBalance?.sections
  if (key === 'setup')           return !!props.study?.name
  if (key === 'results')         return hasWriteup('results')
  return false
}

// Show a section if it has data OR a write-up
const availableSections = computed(() =>
  allSections
    .filter(s => hasData(s.key) || hasWriteup(s.key))
    .map(s => ({ ...s, tableData: buildTableData(s.key) }))
)

// ── Link back to each step ─────────────────────────────────────────────────
function sectionEditLink(key) {
  const s = allSections.find(x => x.key === key)
  if (!s) return '#'
  if (s.step === 'edit') return `/companies/${props.company.id}/financial-studies/${props.study.id}/edit`
  return `/companies/${props.company.id}/financial-studies/${props.study.id}/${s.step}`
}

// ── Build data summary tables per section ──────────────────────────────────
function buildTableData(key) {

  // ── STEP 1: Setup ─────────────────────────────────────────────────────────
  if (key === 'setup') {
    const rows = [
      { item: tx('Business Type'),    value: props.study.business_type   || '—' },
      { item: tx('Business Sector'),  value: props.study.business_sector || '—' },
      { item: tx('Study Duration'),   value: `${props.study.duration_years} years` },
      { item: tx('Study Currency'),   value: props.study.study_currency  || '—' },
      { item: tx('Start Date'),       value: fmtDate(props.study.study_start_date) },
      { item: tx('End Date'),         value: fmtDate(props.study.study_end_date) },
    ].filter(r => r.value && r.value !== '—')

    if (props.products.length > 0) {
      rows.push({ item: tx('Products / Services'), value: props.products.map(p => p.name).join(', ') })
    }

    return {
      columns: [
        { key: 'item',  label: tx('Parameter'), align: 'left' },
        { key: 'value', label: tx('Value'),     align: 'left', highlight: true },
      ],
      rows,
      totals: null,
    }
  }

  // ── STEP 2: Sales Projection ───────────────────────────────────────────────
  if (key === 'sales') {
    const salesProducts = props.projections?.products ?? []
    if (!salesProducts.length) return null

    const durationYears = props.study.duration_years ?? 1
    const startYear     = props.study.study_start_date
      ? new Date(props.study.study_start_date).getFullYear()
      : new Date().getFullYear()

    // Build columns: Product | Nature | Y1 | Y2 | ... | Yn | Local/Export
    const yearCols = []
    for (let y = 1; y <= Math.min(durationYears, 5); y++) {
      yearCols.push({ key: `y${y}`, label: tx('Y{y} ({v})', { y: y, v: startYear + y - 1 }), align: 'right', highlight: y === 1 })
    }

    const rows = salesProducts.map(prod => {
      const row = {
        product: prod.name || '—',
        nature:  prod.nature ? (prod.nature.charAt(0).toUpperCase() + prod.nature.slice(1)) : '—',
        split:   `${prod.market_split?.local_pct ?? 0}% / ${prod.market_split?.export_pct ?? 0}%`,
      }

      // Y1
      const y1Rev = (prod.year1_months ?? []).reduce((s, m) => s + (m.price || 0) * (m.volume || 0), 0)
      row.y1 = fmtNumber(y1Rev)

      // Y2
      if (durationYears >= 2) {
        const y2Rev = (prod.year2_months ?? []).reduce((s, m) => s + (m.price || 0) * (m.volume || 0), 0)
        row.y2 = fmtNumber(y2Rev)
      }

      // Y3+
      ;(prod.annual_years ?? []).forEach((yr, i) => {
        const yNum = i + 3
        if (yNum <= Math.min(durationYears, 5)) {
          row[`y${yNum}`] = fmtNumber((yr.price || 0) * (yr.volume || 0))
        }
      })

      return row
    })

    // Totals row
    const totals = { product: 'TOTAL', nature: '', split: '' }
    for (let y = 1; y <= Math.min(durationYears, 5); y++) {
      const sum = rows.reduce((s, r) => {
        const val = Number(String(r[`y${y}`] ?? '0').replace(/,/g, '')) || 0
        return s + val
      }, 0)
      totals[`y${y}`] = fmtNumber(sum)
    }

    const columns = [
      { key: 'product', label: tx('Product'),       align: 'left' },
      { key: 'nature',  label: tx('Type'),          align: 'left' },
      ...yearCols,
      { key: 'split',   label: tx('Local/Export'),  align: 'right' },
    ]

    return { columns, rows, totals }
  }

  // ── STEP 3: Manpower ──────────────────────────────────────────────────────
  if (key === 'manpower') {
    if (!props.manpowerData.length) return null

    const depts = [
      { key: 'direct_labor',    label: tx('Direct Labor') },
      { key: 'indirect_labor',  label: tx('Indirect Labor') },
      { key: 'admin_management',label: tx('Admin & Management') },
      { key: 'sales_marketing', label: tx('Sales & Marketing') },
    ]

    const rows = depts.map(d => {
      const dRows = props.manpowerData.filter(r => r.dept === d.key)
      if (!dRows.length) return null
      const monthlyCost = dRows.reduce((sum, r) => {
        const gross = grossSalary(r.net_salary, r.salary_taxes_pct, r.social_insurance_pct)
        const avgCount = (r.y1_count ?? []).reduce((a, b) => a + b, 0) / 12
        return sum + gross * avgCount
      }, 0)
      const annualCost = monthlyCost * 12
      return {
        dept:   d.label,
        count:  dRows.length,
        monthly: fmtNumber(monthlyCost),
        annual:  fmtNumber(annualCost),
      }
    }).filter(Boolean)

    const totalMonthly = props.manpowerData.reduce((sum, r) => {
      const gross = grossSalary(r.net_salary, r.salary_taxes_pct, r.social_insurance_pct)
      const avg   = (r.y1_count ?? []).reduce((a, b) => a + b, 0) / 12
      return sum + gross * avg
    }, 0)

    return {
      columns: [
        { key: 'dept',    label: tx('Department'),         align: 'left' },
        { key: 'count',   label: tx('Positions'),          align: 'right' },
        { key: 'monthly', label: tx('Monthly Cost Y1'),    align: 'right', highlight: true, totalTone: 'c-pos' },
        { key: 'annual',  label: tx('Annual Cost Y1'),     align: 'right', totalTone: 'c-pos' },
      ],
      rows,
      totals: {
        dept:    'TOTAL',
        count:   props.manpowerData.length,
        monthly: fmtNumber(totalMonthly),
        annual:  fmtNumber(totalMonthly * 12),
      },
    }
  }

  // ── STEP 4: Expenses ──────────────────────────────────────────────────────
  if (key === 'expenses') {
    if (!props.expensesData.length) return null

    const cats = [
      { key: 'sales',         label: tx('Sales Expenses') },
      { key: 'marketing',     label: tx('Marketing') },
      { key: 'general_admin', label: tx('General & Admin') },
      { key: 'finance',       label: tx('Finance Expenses') },
    ]

    const rows = cats.map(c => {
      const cRows = props.expensesData.filter(r => r.category === c.key)
      if (!cRows.length) return null

      const fixedAnnual = cRows.reduce((sum, r) => {
        if (r.expense_type === 'pct_revenue') return sum
        if (r.expense_type === 'one_time')    return sum + (r.amount || 0)
        return sum + (r.amount || 0) * 12
      }, 0)
      const pctItems = cRows.filter(r => r.expense_type === 'pct_revenue').length

      return {
        category: c.label,
        count:    cRows.length,
        annual:   fmtNumber(fixedAnnual),
        pct:      pctItems > 0 ? `+${pctItems} % items` : '—',
      }
    }).filter(Boolean)

    const totalAnnual = props.expensesData.reduce((sum, r) => {
      if (r.expense_type === 'pct_revenue') return sum
      if (r.expense_type === 'one_time')    return sum + (r.amount || 0)
      return sum + (r.amount || 0) * 12
    }, 0)

    return {
      columns: [
        { key: 'category', label: tx('Category'),            align: 'left' },
        { key: 'count',    label: tx('Items'),               align: 'right' },
        { key: 'annual',   label: tx('Annual Fixed (Y1)'),   align: 'right', highlight: true, totalTone: 'c-warn' },
        { key: 'pct',      label: tx('% Revenue Items'),     align: 'right' },
      ],
      rows,
      totals: {
        category: 'TOTAL',
        count:    props.expensesData.length,
        annual:   fmtNumber(totalAnnual),
        pct:      `${props.expensesData.filter(r => r.expense_type === 'pct_revenue').length} items`,
      },
    }
  }

  // ── STEP 5: Fixed Assets ──────────────────────────────────────────────────
  if (key === 'fixed_assets') {
    if (!props.fixedAssetsData.length) return null

    const rows = props.fixedAssetsData.map(a => {
      const depLabel = a.depreciation_duration > 0 ? `${a.depreciation_duration} yrs` : 'None'
      const funding  = a.equity_pct > 0
        ? `${a.equity_pct}% Equity / ${a.debt_pct ?? 0}% Debt`
        : tx('Full Debt')

      return {
        name:    a.name || '—',
        count:   a.count || 0,
        total:   fmtNumber(a.total || 0),
        dep:     depLabel,
        funding,
        term:    a.payment_term || 'cash',
      }
    })

    const totalCapex  = props.fixedAssetsData.reduce((s, a) => s + (a.total || 0), 0)
    const totalEquity = props.fixedAssetsData.reduce((s, a) => s + (a.total || 0) * ((a.equity_pct || 0) / 100), 0)
    const totalDebt   = totalCapex - totalEquity

    return {
      columns: [
        { key: 'name',    label: tx('Asset'),          align: 'left' },
        { key: 'count',   label: tx('Units'),          align: 'right' },
        { key: 'total',   label: tx('Total Cost ({study_currency})', { study_currency: props.study.study_currency }), align: 'right', highlight: true, totalTone: 'c-info' },
        { key: 'dep',     label: tx('Depreciation'),   align: 'right' },
        { key: 'funding', label: tx('Funding'),        align: 'left' },
        { key: 'term',    label: tx('Payment'),        align: 'left' },
      ],
      rows,
      totals: {
        name:    'TOTAL',
        count:   '',
        total:   fmtNumber(totalCapex),
        dep:     '',
        funding: `${fmtNumber(totalEquity)} equity / ${fmtNumber(totalDebt)} debt`,
        term:    '',
      },
    }
  }

  // ── STEP 6: Opening Balance ────────────────────────────────────────────────
  if (key === 'opening_balance') {
    const ob = props.openingBalance
    if (!ob?.sections) return null

    const sectionDefs = [
      { key: 'non_current_assets',      label: tx('Non-Current Assets'),      sign: +1 },
      { key: 'current_assets',          label: tx('Current Assets'),          sign: +1 },
      { key: 'non_current_liabilities', label: tx('Non-Current Liabilities'), sign: -1 },
      { key: 'current_liabilities',     label: tx('Current Liabilities'),     sign: -1 },
      { key: 'equity',                  label: tx('Equity'),                  sign: -1 },
    ]

    const rows = []
    let totalAssets = 0
    let totalLiabEq = 0

    for (const sec of sectionDefs) {
      const items = ob.sections[sec.key] ?? []
      if (!items.length) continue

      const total = items.reduce((s, r) => s + (Number(r.amount) || 0), 0)
      if (sec.sign === 1) totalAssets  += total
      else                totalLiabEq  += total

      rows.push({
        section: sec.label,
        items:   items.length,
        total:   fmtNumber(total),
        note:    sec.sign === 1 ? tx('Asset') : tx('L + E'),
      })
    }

    const asOfDate = ob.as_of_date
      ? new Date(ob.as_of_date).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
      : '—'

    return {
      columns: [
        { key: 'section', label: tx('Section (as of {asOfDate})', { asOfDate: asOfDate }), align: 'left' },
        { key: 'items',   label: tx('Line Items'), align: 'right' },
        { key: 'total',   label: tx('Total ({study_currency})', { study_currency: props.study.study_currency }), align: 'right', highlight: true, totalTone: 'c-pos' },
        { key: 'note',    label: tx('Type'), align: 'left' },
      ],
      rows,
      totals: {
        section: tx('Balance Check'),
        items:   '',
        total:   Math.abs(totalAssets - totalLiabEq) < 1 ? '✅ Balanced' : `⚠️ Diff: ${fmtNumber(Math.abs(totalAssets - totalLiabEq))}`,
        note:    tx('Assets: {fmtNumber}', { fmtNumber: fmtNumber(totalAssets) }),
      },
    }
  }

  // ── STEP 7: Results (write-up only — no table, numbers come from the engine) ─
  if (key === 'results') return null

  return null
}

// ── Helpers ────────────────────────────────────────────────────────────────
function fmtNumber(n) {
  if (n === null || n === undefined) return '—'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function fmtDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
}

function scrollTo(key) {
  document.getElementById('section-' + key)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function downloadPdf() {
  window.print()
}
</script>

<style scoped>
/* printing: ZAVERO's print rules (resources/css/zavero/print.css) give a light page and hide the buttons */
.rp-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--s4);
}

.rp-page > .card,
.rp-page > .empty {
  margin-bottom: 0;
}

.backlink {
  color: var(--sec-ink);
  font-size: 12.5px;
  font-weight: 600;
  text-decoration: none;
}

.backlink:hover {
  text-decoration: underline;
}

.rp-cover {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s4);
}

.rp-meta {
  text-align: end;
}

.rp-meta p {
  margin: 0 0 2px;
}

/* the seven steps: done ones green */
.rp-steps {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: var(--s2);
  margin-top: var(--s4);
  padding-top: var(--s4);
  border-top: 1px solid var(--line);
}

.rp-step {
  padding: var(--s2);
  border: 1px solid var(--line);
  border-radius: var(--r-md);
  text-align: center;
}

.rp-step p {
  margin: 0;
}

.rp-step-icon {
  font-size: 18px;
}

.rp-step-label,
.rp-step-state {
  color: var(--mute);
}

.rp-step.is-done {
  border-color: color-mix(in srgb, var(--green) 35%, var(--line));
  background: var(--green-soft);
}

.rp-step.is-done .rp-step-label,
.rp-step.is-done .rp-step-state {
  color: var(--green-ink);
}

/* a section: its step's colour on the edge and the step number */
.rp-sec {
  --rp: var(--mute);
  border-inline-start: 4px solid var(--rp);
}

.rp-tone-k1 { --rp: var(--k1); }
.rp-tone-k2 { --rp: var(--k2); }
.rp-tone-k3 { --rp: var(--k3); }
.rp-tone-k4 { --rp: var(--k4); }
.rp-tone-k6 { --rp: var(--k6); }
.rp-tone-red { --rp: var(--red); }

.rp-sec-head {
  display: flex;
  align-items: center;
  gap: var(--s3);
  padding-bottom: var(--s3);
  border-bottom: 1px solid var(--line);
}

.rp-sec-icon {
  font-size: 24px;
}

.rp-step-no {
  margin: 0 0 2px;
  color: color-mix(in srgb, var(--rp) 72%, var(--ink));
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
}

.rp-updated {
  margin-inline-start: auto;
}

.rp-block {
  padding-top: var(--s3);
}

.rp-table {
  min-width: 100%;
}

.rp-strong {
  font-weight: 700;
  color: var(--ink);
}

.rp-plain {
  color: var(--ink);
}

.rp-text {
  font-size: 14px;
  line-height: 1.7;
  white-space: pre-wrap;
  text-align: start;
}

.rp-none {
  font-style: italic;
}

.rp-none .backlink {
  font-style: normal;
}

.rp-empty-icon {
  font-size: 36px;
}

.c-pos { color: var(--green-ink); }
.c-neg { color: var(--red-ink); }
.c-warn { color: var(--amber-ink); }
.c-info { color: var(--blue-ink); }
.c-dim { color: var(--mute); }

@media print {
  .rp-head {
    display: none;
  }

  .rp-sec {
    break-inside: avoid;
  }
}
</style>

<template>
  <Head :title="tx('Manpower — {name}', { name: study.name })" />
  <ZaveroLayout accent="green">
    <template #subnav><StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="manpower" :streams="revenueStreams" :statuses="sectionStatuses" /></template>

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}/financial-studies`" class="backlink">{{ tx('← Back to Studies') }}</Link>
        <div class="row gap2 mt2">
          <p class="eyebrow">{{ tx('Manpower Plan') }}</p>
          <span :class="statusBadgeClass">{{ statusLabel }}</span>
        </div>
        <h2>{{ tx('Department Manpower Projection') }}</h2>
        <p class="lead mb0">{{ company.name }} · {{ study.name }}</p>
        <p v-if="rows.length > 0" class="small mute mt2 mb0">
          <bdi>{{ tx('Total Positions:') }} <b class="num">{{ rows.length }}</b></bdi> ·
          <bdi>{{ tx('Monthly Cost (Y1 avg):') }} <b class="num">{{ fmt(totalMonthlyCostY1) }}</b></bdi>
        </p>
        <button type="button" class="btn btn-line sm mt2" @click="writeupOpen = true">
          <ZvIcon name="report" :size="15" /> {{ tx('Write-up') }}
        </button>
      </div>
    </div>

    <div class="mp-page">

        <!-- ── no department titles set up ── -->
        <div v-if="allTitles.length === 0" class="note">
          <strong>{{ tx('No Department Titles Configured') }}</strong><br>
          {{ tx('Go to') }} <strong>{{ tx('Company Settings → Manpower') }}</strong> {{ tx('and add department titles (non-branch) first. Branch staff (Loan Officers, Branch Managers) are planned in the Microfinance Branches section.') }}
        </div>

        <!-- ══ SECTION 1 — Department Titles Grid ══════════════════════════════ -->
        <section v-if="allTitles.length > 0" class="card">
          <p class="eyebrow">{{ tx('Section 1') }}</p>
          <h3>{{ tx('Position Configuration') }}</h3>
          <p class="mute small">
            {{ tx('Titles from Company Settings — headcount entered per month below. Salary Tax ({defaultTaxRate}%) & Social Insurance ({defaultSocInsRate}%) pre-filled from study assumptions, editable per row.', { defaultTaxRate: defaultTaxRate, defaultSocInsRate: defaultSocInsRate }) }}
          </p>

          <!-- Department tabs -->
          <div class="subtabs mt3" role="tablist" :aria-label="tx('Departments')">
            <button v-for="dept in departmentData" :key="dept.id" type="button" role="tab"
              :class="{ on: activeDept === dept.id }" :aria-selected="activeDept === dept.id"
              @click="activeDept = dept.id">
              {{ dept.name }}
              <span class="tab-count">{{ rowsByDept(dept.id).length }}</span>
            </button>
            <button type="button" role="tab" :class="{ on: activeDept === null }" :aria-selected="activeDept === null"
              @click="activeDept = null">
              {{ tx('All Departments') }}
              <span class="tab-count">{{ rows.length }}</span>
            </button>
          </div>

          <!-- Config table — only non-branch titles from settings -->
          <div class="tw nomax">
            <table class="mp-table">
              <thead>
                <tr>
                  <th class="index-col">#</th>
                  <th class="dept-col">{{ tx('Department') }}</th>
                  <th class="title-col">{{ tx('Job Title') }}</th>
                  <th class="tc num-col">{{ tx('Net Salary ({study_currency})', { study_currency: study.study_currency }) }}</th>
                  <th class="tc num-col">{{ tx('Salary Tax %') }}</th>
                  <th class="tc num-col">{{ tx('Social Ins. %') }}</th>
                  <th class="tc num-col">{{ tx('Annual Incr. %') }}</th>
                  <th class="tc num-col"
                    :title="tx('Of the first month\'s headcount, how many were already employed when the study starts (they already have their per-employee assets). Empty: everyone for an existing company, nobody for a new one.')">{{ tx('Employed at Start') }}</th>
                  <th class="num num-col">{{ tx('Gross/month (auto)') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in visibleRows" :key="row._id">
                  <td class="index-col"><span class="chip row-chip">{{ ri + 1 }}</span></td>
                  <td><span class="mute">{{ row.department_name }}</span></td>
                  <td><strong>{{ row.title_name }}</strong></td>
                  <td class="tc">
                    <input type="number" min="0" step="1" v-model.number="row.net_salary" class="inp num-input" placeholder="0" />
                  </td>
                  <td class="tc">
                    <span class="cin">
                      <input type="number" min="0" max="100" step="0.01" v-model.number="row.salary_taxes_pct" class="inp pct-input" />
                      <span class="cin-suffix">%</span>
                    </span>
                  </td>
                  <td class="tc">
                    <span class="cin">
                      <input type="number" min="0" max="100" step="0.01" v-model.number="row.social_insurance_pct" class="inp pct-input" />
                      <span class="cin-suffix">%</span>
                    </span>
                  </td>
                  <td class="tc">
                    <span class="cin">
                      <input type="number" min="0" max="100" step="0.01" v-model.number="row.annual_increase_pct" class="inp pct-input" />
                      <span class="cin-suffix">%</span>
                    </span>
                  </td>
                  <!-- Employed at the start (phase 6: per-employee assets are bought for new hires only) -->
                  <td class="tc">
                    <input type="number" min="0" step="1" :max="row.y1_count[0] || 0" v-model.number="row.existing_count"
                      :disabled="operationStart > 0" :title="operationStart > 0 ? tx('{beforeOperationTitle}: the staff at the start are the first month', { beforeOperationTitle: beforeOperationTitle(study) }) : undefined"
                      data-test="existing-count" class="inp num-input" placeholder="—" />
                  </td>
                  <td class="num"><strong class="gross-value">{{ fmt(grossPerMonth(row)) }}</strong></td>
                </tr>

                <!-- Empty state -->
                <tr v-if="visibleRows.length === 0">
                  <td colspan="9" class="tc mute wide-cell">
                    {{ tx('No titles in this department. Add them in Company Settings → Manpower.') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- ══ SECTION 2 — Monthly Headcount Grid ══════════════════════════════ -->
        <section v-if="rows.length > 0" class="card">
          <p class="eyebrow">{{ tx('Section 2') }}</p>
          <h3>{{ tx('Headcount Plan') }}</h3>
          <p class="mute small">
            {{ tx('Enter number of employees per position per month. Y1 & Y2 are monthly. Y3+ are annual averages.') }}
          </p>

          <div class="tw nomax mt3">
            <table class="mp-table">
              <thead>
                <tr>
                  <th class="label-col">{{ tx('Position') }}</th>
                  <th v-for="(lbl, mi) in allMonthLabels.y1" :key="'h-y1-'+mi" class="tc hc-col">{{ lbl }}</th>
                  <th class="tc yt tot-col">{{ tx('Y1 Total') }}</th>
                  <th v-for="(lbl, mi) in allMonthLabels.y2" :key="'h-y2-'+mi" class="tc hc-col">{{ lbl }}</th>
                  <th v-if="allMonthLabels.y2.length > 0" class="tc yt tot-col">{{ tx('Y2 Total') }}</th>
                  <th v-for="(yr, yi) in allMonthLabels.annual" :key="'h-ya-'+yi" class="tc hc-col">{{ yr }}</th>
                  <th class="tc gt tot-col">{{ tx('Grand Total') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in rows" :key="row._id">
                  <td class="label-col">
                    <div class="pos-name">{{ row.title_name }}</div>
                    <div class="small mute">{{ row.department_name }}</div>
                  </td>

                  <!-- Y1 monthly headcount -->
                  <td v-for="(lbl, mi) in allMonthLabels.y1" :key="'r-y1-'+mi" class="tc">
                    <div class="cell-stack">
                      <input type="number" min="0" step="1" v-model.number="row.y1_count[mi]" :data-test="`y1-${mi}`"
                        :disabled="beforeOperation('y1', mi)" :title="beforeOperation('y1', mi) ? beforeOperationTitle(study) : undefined"
                        @change="mi === 0 && syncBeforeOperation(row)"
                        class="inp hc-input" />
                      <button v-if="mi < allMonthLabels.y1.length - 1" type="button" class="cin-dots"
                        :title="tx('Copy to all months →')" :aria-label="tx('Copy to all months')" @click="copyRight(row.y1_count, mi)">⋯</button>
                      <span v-else class="dots-gap" aria-hidden="true"></span>
                    </div>
                  </td>
                  <td class="tc num yt">{{ rowY1Total(row) }}</td>

                  <!-- Y2 monthly headcount -->
                  <td v-for="(lbl, mi) in allMonthLabels.y2" :key="'r-y2-'+mi" class="tc">
                    <div class="cell-stack">
                      <input type="number" min="0" step="1" v-model.number="row.y2_count[mi]"
                        :disabled="beforeOperation('y2', mi)" :title="beforeOperation('y2', mi) ? beforeOperationTitle(study) : undefined"
                        class="inp hc-input" />
                      <button v-if="mi < allMonthLabels.y2.length - 1" type="button" class="cin-dots"
                        :title="tx('Copy to all months →')" :aria-label="tx('Copy to all months')" @click="copyRight(row.y2_count, mi)">⋯</button>
                      <span v-else class="dots-gap" aria-hidden="true"></span>
                    </div>
                  </td>
                  <td v-if="allMonthLabels.y2.length > 0" class="tc num yt">{{ rowY2Total(row) }}</td>

                  <!-- Y3+ annual headcount -->
                  <td v-for="(yr, yi) in allMonthLabels.annual" :key="'r-ya-'+yi" class="tc">
                    <div class="cell-stack">
                      <input type="number" min="0" step="1" v-model.number="row.annual_count[yi]"
                        :disabled="beforeOperation('annual', yi)" :title="beforeOperation('annual', yi) ? beforeOperationTitle(study) : undefined"
                        class="inp hc-input wide-hc" />
                      <button v-if="yi < allMonthLabels.annual.length - 1" type="button" class="cin-dots"
                        :title="tx('Copy to all years →')" :aria-label="tx('Copy to all years')" @click="copyRight(row.annual_count, yi)">⋯</button>
                      <span v-else class="dots-gap" aria-hidden="true"></span>
                    </div>
                  </td>

                  <td class="tc num gt">{{ rowGrandTotal(row) }}</td>
                </tr>

                <!-- Totals row -->
                <tr class="tot">
                  <td class="label-col">{{ tx('Total Headcount') }}</td>
                  <td v-for="(lbl, mi) in allMonthLabels.y1" :key="'tot-y1-'+mi" class="tc num">{{ colTotalY1(mi) }}</td>
                  <td class="tc num yt">{{ grandColTotalY1 }}</td>
                  <td v-for="(lbl, mi) in allMonthLabels.y2" :key="'tot-y2-'+mi" class="tc num">{{ colTotalY2(mi) }}</td>
                  <td v-if="allMonthLabels.y2.length > 0" class="tc num yt">{{ grandColTotalY2 }}</td>
                  <td v-for="(yr, yi) in allMonthLabels.annual" :key="'tot-ya-'+yi" class="tc num">{{ colTotalAnnual(yi) }}</td>
                  <td class="tc num gt">{{ grandTotal }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="toolbar">
          <button type="button" class="btn btn-line" :disabled="saving || calculating" @click="saveRows">
            {{ saving ? tx('Saving…') : tx('Save') }}
          </button>
          <button type="button" class="btn" :disabled="calculating || saving || rows.length === 0" @click="calculate">
            <ZvIcon name="calculator" :size="15" /> {{ calculating ? tx('Calculating…') : tx('Calculate') }}
          </button>
          <button v-if="nextStep" type="button" class="btn" :disabled="saving || calculating" @click="saveAndNext">
            {{ tx('Save & Next → {label}', { label: nextStep.label }) }}
          </button>
        </div>

        <!-- ══ SECTION 3 — Results: Monthly Cost Schedule ══════════════════════ -->
        <section v-if="results.length > 0" class="card">
          <div class="section-head">
            <div>
              <p class="eyebrow">{{ tx('Section 3') }}</p>
              <h3>{{ tx('Manpower Cost Schedule — Calculated Results') }}</h3>
              <p class="mute small mb0">
                {{ tx('Salary taxes & social insurance for month M are') }} <strong class="lag-note">{{ tx('payable in month M+1') }}</strong> {{ tx('(one-month lag).') }}
              </p>
            </div>
            <button type="button" class="btn btn-line sm" @click="resultsExpanded = !resultsExpanded">
              {{ resultsExpanded ? tx('Hide') : tx('Show') }}
            </button>
          </div>

          <template v-if="resultsExpanded">
            <!-- Department breakdown toggle -->
            <div class="row gap2 mb3">
              <span class="small mute">{{ tx('Breakdown by:') }}</span>
              <div class="seg" role="group" :aria-label="tx('Breakdown')">
                <button type="button" class="btn sm" :class="{ 'btn-line': resultView !== 'total' }" :aria-pressed="resultView === 'total'" @click="resultView = 'total'">{{ tx('Total') }}</button>
                <button type="button" class="btn sm" :class="{ 'btn-line': resultView !== 'dept' }" :aria-pressed="resultView === 'dept'" @click="resultView = 'dept'">{{ tx('By Department') }}</button>
              </div>
            </div>

            <!-- Total view -->
            <div v-if="resultView === 'total'" class="tw nomax">
              <table class="mp-table">
                <thead>
                  <tr>
                    <th class="label-col">{{ tx('Row') }}</th>
                    <th v-for="r in results" :key="r.month_index" class="num res-col">{{ fmtMonth(r.month) }}</th>
                    <th class="num gt tot-col">{{ tx('Total') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="label-col">
                      {{ tx('Net Salary Cost') }}
                      <div class="small mute">{{ tx('Total take-home pay') }}</div>
                    </td>
                    <td v-for="r in results" :key="r.month_index" class="num">{{ fmt(r.net_salary_cost) }}</td>
                    <td class="num gt">{{ fmt(sumResults('net_salary_cost')) }}</td>
                  </tr>
                  <tr>
                    <td class="label-col">
                      {{ tx('Salary Taxes (P&L)') }}
                      <div class="small mute">{{ tx('Accrued this month → paid next month') }}</div>
                    </td>
                    <td v-for="r in results" :key="r.month_index" class="num">{{ fmt(r.salary_taxes_expense) }}</td>
                    <td class="num gt">{{ fmt(sumResults('salary_taxes_expense')) }}</td>
                  </tr>
                  <tr class="payable-row">
                    <td class="label-col">
                      <span class="pay-dot" aria-hidden="true"></span>{{ tx('Salary Taxes Payable (B/S)') }}
                      <div class="small mute">{{ tx('Balance sheet liability — cleared next month') }}</div>
                    </td>
                    <td v-for="r in results" :key="r.month_index" class="num">{{ fmt(r.salary_taxes_payable) }}</td>
                    <td class="num gt">—</td>
                  </tr>
                  <tr>
                    <td class="label-col">
                      {{ tx('Social Insurance (P&L)') }}
                      <div class="small mute">{{ tx('Accrued this month → paid next month') }}</div>
                    </td>
                    <td v-for="r in results" :key="r.month_index" class="num">{{ fmt(r.social_ins_expense) }}</td>
                    <td class="num gt">{{ fmt(sumResults('social_ins_expense')) }}</td>
                  </tr>
                  <tr class="payable-row">
                    <td class="label-col">
                      <span class="pay-dot" aria-hidden="true"></span>{{ tx('Social Insurance Payable (B/S)') }}
                      <div class="small mute">{{ tx('Balance sheet liability — cleared next month') }}</div>
                    </td>
                    <td v-for="r in results" :key="r.month_index" class="num">{{ fmt(r.social_ins_payable) }}</td>
                    <td class="num gt">—</td>
                  </tr>
                  <tr class="tot">
                    <td class="label-col">
                      {{ tx('Total Gross Cost') }}
                      <div class="small mute">{{ tx('Net + Tax + Social Insurance') }}</div>
                    </td>
                    <td v-for="r in results" :key="r.month_index" class="num">{{ fmt(r.gross_salary_cost) }}</td>
                    <td class="num gt">{{ fmt(sumResults('gross_salary_cost')) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Department breakdown view -->
            <div v-else class="tw nomax">
              <table class="mp-table">
                <tbody>
                  <template v-for="deptName in uniqueResultDepts" :key="deptName">
                    <tr class="sub">
                      <td :colspan="results.length + 2" class="wide-cell">{{ deptName }}</td>
                    </tr>
                    <tr>
                      <td class="label-col">{{ tx('Net Salary') }}</td>
                      <td v-for="r in results" :key="r.month_index" class="num res-col">
                        {{ fmt(r.department_breakdown?.[deptName]?.net ?? 0) }}
                      </td>
                      <td class="num gt tot-col">{{ fmt(sumDeptResults(deptName, 'net')) }}</td>
                    </tr>
                    <tr class="payable-row">
                      <td class="label-col">{{ tx('Taxes + Social Ins.') }}</td>
                      <td v-for="r in results" :key="r.month_index" class="num">
                        {{ fmt((r.department_breakdown?.[deptName]?.taxes ?? 0) + (r.department_breakdown?.[deptName]?.soc_ins ?? 0)) }}
                      </td>
                      <td class="num gt">{{ fmt(sumDeptResults(deptName, 'taxes') + sumDeptResults(deptName, 'soc_ins')) }}</td>
                    </tr>
                    <tr class="tot">
                      <td class="label-col">{{ tx('Gross Cost') }}</td>
                      <td v-for="r in results" :key="r.month_index" class="num">
                        {{ fmt(r.department_breakdown?.[deptName]?.gross ?? 0) }}
                      </td>
                      <td class="num gt">{{ fmt(sumDeptResults(deptName, 'gross')) }}</td>
                    </tr>
                  </template>
                </tbody>
              </table>
            </div>
          </template>
        </section>

        <!-- ── No titles warning ── -->
        <div v-if="rows.length === 0 && allTitles.length === 0" class="empty">
          <h3 class="mb0">{{ tx('No Department Manpower Titles Found') }}</h3>
          <p class="mute small mb0">{{ tx('Add titles in Company Settings → Manpower (non-branch positions)') }}</p>
        </div>

    </div>

    <!-- ══ WRITE-UP DRAWER ══════════════════════════════════════════════════ -->
    <ZvDrawer :open="writeupOpen" :title="tx('Department Manpower Plan')" :eyebrow="tx('Write-up')" @close="writeupOpen = false">
      <h4>{{ tx('Positions by Department') }}</h4>
      <div class="tw nomax mb3">
        <table class="writeup-table">
          <thead>
            <tr>
              <th>{{ tx('Department') }}</th>
              <th class="tc">{{ tx('Positions') }}</th>
              <th class="num">{{ tx('Monthly Cost (Y1 avg)') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="dept in departmentData" :key="dept.id">
              <td>{{ dept.name }}</td>
              <td class="tc">{{ rowsByDept(dept.id).length }}</td>
              <td class="num">{{ fmt(deptMonthlyCostY1(dept.id)) }}</td>
            </tr>
            <tr class="tot">
              <td>{{ tx('Total') }}</td>
              <td class="tc">{{ rows.length }}</td>
              <td class="num">{{ fmt(totalMonthlyCostY1) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Calculated totals — shown only after Calculate -->
      <template v-if="results.length > 0">
        <h4>{{ tx('Calculated Totals (Full Study)') }}</h4>
        <div class="tiles">
          <div class="tile"><span>{{ tx('Total Gross Cost') }}</span><b class="num t-sm">{{ fmt(sumResults('gross_salary_cost')) }}</b></div>
          <div class="tile"><span>{{ tx('Total Net Salary') }}</span><b class="num t-sm">{{ fmt(sumResults('net_salary_cost')) }}</b></div>
          <div class="tile"><span>{{ tx('Total Salary Taxes (P&L)') }}</span><b class="num t-sm">{{ fmt(sumResults('salary_taxes_expense')) }}</b></div>
          <div class="tile"><span>{{ tx('Total Social Insurance (P&L)') }}</span><b class="num t-sm">{{ fmt(sumResults('social_ins_expense')) }}</b></div>
        </div>
      </template>

      <h4>{{ tx('Narrative Notes') }}</h4>
      <textarea v-model="writeupText" rows="8"
        :placeholder="tx('Add commentary about staffing assumptions, hiring plan, cost drivers…')"
        class="pin writeup-notes"></textarea>

      <template #footer>
        <button type="button" class="btn btn-line" @click="writeupOpen = false">{{ tx('Close') }}</button>
        <button type="button" class="btn" :disabled="savingWriteup" @click="saveWriteup">
          {{ savingWriteup ? tx('Saving…') : tx('Save Write-up') }}
        </button>
      </template>
    </ZvDrawer>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed, onBeforeUnmount } from 'vue'
import { operationStartIndex, beforeOperationTitle, studyTotalMonths } from '@/Utils/studyCalendar.js'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { Head, Link, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { useZvToast } from '@/Utils/zvToast.js'
import { grossSalary } from '@/Utils/salaryGrossUp.js'
import { tx } from '@/i18n/tx'

// ── Props ──────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          { type: Object, required: true },
  study:            { type: Object, required: true },
  departmentData:   { type: Array, default: () => [] },
  savedRows:        { type: Array, default: () => [] },
  savedResults:     { type: Array, default: () => [] },
  defaultTaxRate:   { type: Number, default: 0 },
  defaultSocInsRate:{ type: Number, default: 0 },
  revenueStreams:   { type: Array, default: () => [] },
  sectionStatuses:  { type: Object, default: () => ({}) },
  writeupText:      { type: String, default: '' },
})

// ── Status badge ───────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.manpower
  if (s?.is_calculated && !s.needs_recalculation) return 'badge b-green'
  if (s?.needs_recalculation)                     return 'badge b-amber'
  return s?.is_saved ? 'badge' : 'badge b-na'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.manpower
  if (!s) return tx('Not Started')
  if (s.is_calculated && !s.needs_recalculation) return 'Calculated'
  if (s.needs_recalculation) return tx('Needs Recalculation')
  if (s.is_saved) return 'Saved'
  return tx('Not Started')
})

// ── Save & Next step ───────────────────────────────────────────────────────
const nextStep = computed(() => {
  // Manpower is always followed by Expenses (fixed, not stream-dependent)
  return { label: tx('Expenses'), href: `/companies/${props.company.id}/financial-studies/${props.study.id}/expenses` }
})

// ── All titles (flat list across all departments) ──────────────────────────
const allTitles = computed(() => {
  return props.departmentData.flatMap(d => d.titles)
})

// ── Rows state ─────────────────────────────────────────────────────────────
let _nextId = 1
// the study's months and the yearly headcounts after year 2 (round 3, see the month labels below)
const studyMonths = computed(() => studyTotalMonths({ ...props.study, start_date: props.study.start_date || '2026-01' }))
const annualSlots = computed(() => Math.max(0, Math.ceil(studyMonths.value / 12) - 2))
// months of the k-th yearly headcount (the last may be short)
function annualMonths(k) { return Math.max(0, Math.min(12, studyMonths.value - 24 - 12 * k)) }
function makeRow(t, dept, saved = null) {
  return {
    _id:                  _nextId++,
    manpower_title_id:    t.title_id,
    manpower_dept_id:     t.dept_id ?? dept.id,
    title_name:           t.title_name,
    department_name:      dept.name,
    net_salary:           saved?.net_salary           ?? 0,
    salary_taxes_pct:     saved?.salary_taxes_pct     ?? props.defaultTaxRate,
    social_insurance_pct: saved?.social_insurance_pct ?? props.defaultSocInsRate,
    annual_increase_pct:  saved?.annual_increase_pct  ?? 0,
    y1_count:             saved?.y1_count             ?? Array(12).fill(0),
    // a headcount stays until it changes: the slots a longer study gained take the last one (round 3)
    y2_count:             saved?.y2_count ? restoreSeries(saved.y2_count, 12, 0) : Array(12).fill(0),
    annual_count:         restoreSeries(saved?.annual_count, annualSlots.value, 0),
    existing_count:       saved?.existing_count       ?? null,
  }
}

// Build rows: one per title, merged with any saved data
const rows = reactive((() => {
  const savedMap = {}
  props.savedRows.forEach(r => { savedMap[r.manpower_title_id] = r })

  return props.departmentData.flatMap(dept =>
    dept.titles.map(t => makeRow(t, dept, savedMap[t.title_id] ?? null))
  )
})())

// ── Before the operation start (round 2, as Vero's manpower page, which shows the operation months only) ──
// Nobody is hired and nobody leaves before it: those months keep the first month's headcount (locked here), and the
// staff employed at the start are that whole headcount. The server refuses anything else (ManpowerProjectionController)
// and the calculation reads those months as the first one (ManpowerHeadcount::countAt).
// Example: operation from September (8) → months 1-7 show January's 5, and "employed at start" is 5.
const operationStart = computed(() => operationStartIndex(props.study))
// study month of a cell: y1 → mi, y2 → 12 + mi, annual → the whole year 24 + 12 × yi (locked only when it all comes before)
function beforeOperation(part, i) {
  if (part === 'y1') return i > 0 && i < operationStart.value
  if (part === 'y2') return 12 + i < operationStart.value
  return 24 + 12 * (i + 1) <= operationStart.value
}
function syncBeforeOperation(row) {
  if (!operationStart.value) return
  const first = row.y1_count[0] || 0
  for (let i = 1; i < 12; i++) if (beforeOperation('y1', i)) row.y1_count[i] = first
  for (let i = 0; i < 12; i++) if (beforeOperation('y2', i)) row.y2_count[i] = first
  for (let i = 0; i < row.annual_count.length; i++) if (beforeOperation('annual', i)) row.annual_count[i] = first
  row.existing_count = first
}
rows.forEach(syncBeforeOperation)

// ── Department tab ─────────────────────────────────────────────────────────
const activeDept = ref(props.departmentData[0]?.id ?? null)

function rowsByDept(deptId) {
  return rows.filter(r => r.manpower_dept_id === deptId)
}
const visibleRows = computed(() => {
  if (activeDept.value === null) return rows
  return rows.filter(r => r.manpower_dept_id === activeDept.value)
})

// ── Month labels ───────────────────────────────────────────────────────────
// The page keeps its 12-month blocks from the study start (year 1 month by month, year 2 month by month, one headcount
// for each year after). Round 3 (as Vero, the study ends in December of its last year): the blocks cover all the
// study's months, the last one may be short. A July 2026 study of 1 year has 18 months: year 1 (Jul'26–Jun'27) and
// 6 months of year 2 (it had year 1 only, so its last 6 months had no staff); a March 2026 study of 3 years has 46: years
// 1 and 2, and 2 yearly headcounts (12 + 10 months; it had 1). A January study is as before.
const allMonthLabels = computed(() => {
  const startStr = props.study.start_date || '2026-01'
  const [y, m] = startStr.split('-').map(Number)

  const y1 = Array.from({ length: Math.min(12, studyMonths.value) }, (_, i) => {
    const d = new Date(y, m - 1 + i)
    return d.toLocaleDateString('en-US', { month: 'short', year: '2-digit' })
  })
  const y2 = Array.from({ length: Math.max(0, Math.min(12, studyMonths.value - 12)) }, (_, i) => {
    const d = new Date(y, m - 1 + 12 + i)
    return d.toLocaleDateString('en-US', { month: 'short', year: '2-digit' })
  })
  const annual = Array.from({ length: annualSlots.value }, (_, i) => y + 2 + i)

  return { y1, y2, annual }
})

// ── Copy-right helper ──────────────────────────────────────────────────────
function copyRight(arr, fromIdx) {
  const val = arr[fromIdx] || 0
  for (let i = fromIdx + 1; i < arr.length; i++) arr[i] = val
}

// ── Gross per month per person (single row) ────────────────────────────────
function grossPerMonth(row) {
  return grossSalary(row.net_salary, row.salary_taxes_pct, row.social_insurance_pct)
}

// ── Row headcount totals ───────────────────────────────────────────────────
function rowY1Total(row) { return row.y1_count.reduce((a, b) => a + (b || 0), 0) }
function rowY2Total(row) { return row.y2_count.slice(0, allMonthLabels.value.y2.length).reduce((a, b) => a + (b || 0), 0) }
function rowGrandTotal(row) {
  // person-months: a yearly headcount counts for the months of its year in the study (the last may be short)
  const annualSum = row.annual_count.reduce((a, b, k) => a + (b || 0) * annualMonths(k), 0)
  return rowY1Total(row) + rowY2Total(row) + annualSum
}

// ── Column totals ──────────────────────────────────────────────────────────
function colTotalY1(mi) { return rows.reduce((s, r) => s + (r.y1_count[mi] || 0), 0) }
function colTotalY2(mi) { return rows.reduce((s, r) => s + (r.y2_count[mi] || 0), 0) }
function colTotalAnnual(yi) { return rows.reduce((s, r) => s + (r.annual_count[yi] || 0), 0) }
const grandColTotalY1 = computed(() => allMonthLabels.value.y1.reduce((s, _, mi) => s + colTotalY1(mi), 0))
const grandColTotalY2 = computed(() => allMonthLabels.value.y2.reduce((s, _, mi) => s + colTotalY2(mi), 0))
const grandTotal = computed(() => {
  const annual = allMonthLabels.value.annual.reduce((s, _, yi) => s + colTotalAnnual(yi) * annualMonths(yi), 0)
  return grandColTotalY1.value + grandColTotalY2.value + annual
})

// ── Y1 average monthly cost ────────────────────────────────────────────────
const totalMonthlyCostY1 = computed(() => {
  return rows.reduce((sum, row) => {
    const avgCount = rowY1Total(row) / 12
    return sum + grossPerMonth(row) * avgCount
  }, 0)
})

// ── Results state ──────────────────────────────────────────────────────────
const results = ref(props.savedResults || [])
const resultsExpanded = ref(true)
const resultView = ref('total')

const uniqueResultDepts = computed(() => {
  const depts = new Set()
  results.value.forEach(r => Object.keys(r.department_breakdown ?? {}).forEach(d => depts.add(d)))
  return Array.from(depts)
})

function sumResults(key) {
  return results.value.reduce((s, r) => s + (r[key] || 0), 0)
}
function sumDeptResults(deptName, key) {
  return results.value.reduce((s, r) => s + (r.department_breakdown?.[deptName]?.[key] ?? 0), 0)
}

// ── Flash message (the layout's toast) ─────────────────────────────────────
// The toast is shared by the whole app, and a save or calculate is a plain fetch that leaving the page does not
// cancel: an answer that comes after the user left must not show its message on the next page.
const { showToast } = useZvToast()
let pageLeft = false
onBeforeUnmount(() => { pageLeft = true })
function flash(text, type = 'success') {
  if (pageLeft) return
  showToast({ message: text, type })
}

// ── API helper ─────────────────────────────────────────────────────────────
function apiFetch(url, body) {
  const xsrf = document.cookie.split('; ')
    .find(r => r.startsWith('XSRF-TOKEN='))?.split('=')[1]
  return fetch(url, {
    method: 'POST',
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-XSRF-TOKEN': xsrf ? decodeURIComponent(xsrf) : '',
    },
    body: JSON.stringify(body),
  })
}

// ── Build payload ──────────────────────────────────────────────────────────
function buildPayload() {
  rows.forEach(syncBeforeOperation)
  return rows.map(({ _id, ...rest }) => rest)
}

// ── Save ───────────────────────────────────────────────────────────────────
const saving = ref(false)
async function saveRows() {
  saving.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower`,
      { rows: buildPayload() }
    )
    const json = await res.json()
    if (json.success) flash(tx('Saved successfully'))
    else flash(json.message || tx('Save failed'), 'error')
  } catch (e) {
    flash('Save failed: ' + e.message, 'error')
  } finally {
    saving.value = false
  }
}

// ── Calculate ──────────────────────────────────────────────────────────────
const calculating = ref(false)
async function calculate() {
  // First save, then calculate
  saving.value = true
  try {
    await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower`,
      { rows: buildPayload() }
    )
  } finally {
    saving.value = false
  }

  calculating.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower/calculate`,
      {}
    )
    const json = await res.json()
    if (json.success) {
      results.value = json.results
      flash(tx('Calculated successfully'))
    } else {
      flash(json.message || tx('Calculation failed'), 'error')
    }
  } catch (e) {
    flash('Calculation failed: ' + e.message, 'error')
  } finally {
    calculating.value = false
  }
}

// ── Save & Next ────────────────────────────────────────────────────────────
async function saveAndNext() {
  saving.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/manpower`,
      { rows: buildPayload() }
    )
    // Only move on when the server confirms the save (a refused save keeps the user here).
    const json = await res.json().catch(() => ({}))
    if (!res.ok || !json.success) {
      flash(json.message || tx('Save failed'), 'error')
      saving.value = false
      return
    }
    router.visit(nextStep.value.href)
  } catch (e) {
    flash('Save failed: ' + e.message, 'error')
    saving.value = false
  }
}

// ── Write-up ───────────────────────────────────────────────────────────────
const writeupOpen   = ref(false)
const writeupText   = ref(props.writeupText ?? '')
const savingWriteup = ref(false)

async function saveWriteup() {
  savingWriteup.value = true
  try {
    const res = await apiFetch(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/writeup`,
      { step: 'manpower', text: writeupText.value, lang: 'en' }
    )
    const json = await res.json()
    if (json.success) flash(tx('Write-up saved'))
    else flash(tx('Write-up save failed'), 'error')
  } catch (e) {
    flash('Write-up save failed: ' + e.message, 'error')
  } finally {
    savingWriteup.value = false
  }
}

// ── Dept monthly cost helper (used in write-up summary) ────────────────────
function deptMonthlyCostY1(deptId) {
  return rowsByDept(deptId).reduce((sum, row) => {
    const avgCount = rowY1Total(row) / 12
    return sum + grossPerMonth(row) * avgCount
  }, 0)
}

// ── Formatters ─────────────────────────────────────────────────────────────
function fmt(n) {
  if (!n && n !== 0) return '—'
  return Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
function fmtMonth(str) {
  if (!str) return ''
  const [y, m] = str.split('-')
  const d = new Date(parseInt(y), parseInt(m) - 1)
  return d.toLocaleDateString('en-US', { month: 'short', year: '2-digit' })
}
</script>

<style scoped>
.mp-page {
  display: grid;
  grid-template-columns: minmax(0, 1fr);   /* a wide table scrolls inside its .tw instead of widening the page */
  gap: var(--s4);
}

.mp-page > .card,
.mp-page > .note,
.mp-page > .toolbar {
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

.section-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--s3);
  margin-bottom: var(--s3);
}

.section-head > div {
  min-width: 0;
}

.tab-count {
  display: inline-block;
  min-width: 20px;
  margin-inline-start: 6px;
  padding: 0 6px;
  border-radius: 999px;
  background: var(--surface-3);
  color: var(--ink);
  font-size: 11.5px;
  font-weight: 700;
  text-align: center;
}

/* on the selected (filled) tab: a white bubble, the count in the section colour */
.subtabs button.on .tab-count {
  background: var(--card);
  color: var(--sec-ink);
}

.mp-table {
  min-width: 100%;
}

.row-chip {
  justify-content: center;
  min-width: 26px;
  margin: 0;
  padding: 3px 7px;
}

.index-col {
  width: 52px;
  min-width: 52px;
}

.dept-col {
  min-width: 160px;
}

.title-col {
  min-width: 200px;
}

.num-col {
  min-width: 110px;
}

.hc-col {
  min-width: 72px;
}

.tot-col,
.res-col {
  min-width: 96px;
}

/* the first column names a row: it may wrap instead of being cut (the ZAVERO table cuts a first cell at 150px) */
.mp-table td.label-col,
.mp-table th.label-col {
  min-width: 220px;
  max-width: 280px;
  white-space: normal;
}

/* a cell across the whole row: its text is not cut either */
.mp-table td.wide-cell {
  max-width: none;
  white-space: normal;
}

.pos-name {
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

input.inp.num-input {
  width: 110px;
  text-align: end;
}

input.inp.pct-input {
  width: 76px;
}

input.inp.hc-input {
  width: 60px;
  padding: 0 6px;
  text-align: center;
}

input.inp.hc-input.wide-hc {
  width: 76px;
}

.cell-stack {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
}

/* keeps the last input of a row level with the others, which have a ⋯ button under them */
.dots-gap {
  display: block;
  height: 27px;
}

.gross-value {
  color: var(--green-ink);
}

.lag-note {
  color: var(--amber-ink);
}

/* the balance sheet payables: a liability cleared the next month */
.payable-row td {
  color: var(--amber-ink);
}

.pay-dot {
  display: inline-block;
  width: 8px;
  height: 8px;
  margin-inline-end: 8px;
  border-radius: 50%;
  background: var(--amber);
  vertical-align: middle;
}

.writeup-table {
  min-width: 100%;
}

.writeup-notes {
  min-height: 180px;
}
</style>

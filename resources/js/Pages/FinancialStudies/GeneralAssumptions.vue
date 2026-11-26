<template>
  <Head :title="`General Assumptions — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="general_assumptions" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <div style="background:var(--bg); border-bottom:1px solid rgba(34, 211, 238, 0.5);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">

          <Link :href="`/companies/${company.id}/financial-studies`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Studies
          </Link>

          <!-- Title + buttons -->
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <h1 class="text-2xl font-bold text-white">General Assumptions</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>
            <div class="flex items-center gap-3">
              <!-- Write-up slide panel -->
              <StudyWriteup
                :study-name="study.name"
                step-key="general_assumptions"
                step-label="General Assumptions"
                step-icon="📋"
                accent-color="#22d3ee"
                :saved-text="writeupText"
                :saved-lang="writeupLang"
                :summary-columns="writeupSummaryColumns"
                :summary-rows="writeupSummaryRows"
                :summary-pills="writeupSummaryPills"
                @update:saved-text="writeupText = $event"
                @update:saved-lang="writeupLang = $event"
              />
              <button @click="submitForm('save')" :disabled="saving"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg transition-colors disabled:opacity-50"
                style="background:var(--card); border:1px solid #3b82f6; color:var(--ink);">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/>
                </svg>
                Save & Exit
              </button>
              <button @click="submitForm('next')" :disabled="saving"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save & Next →' }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ── BODY ───────────────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7 space-y-5">

        <!-- Flash -->
        <div v-if="flashSuccess"
          class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
          style="background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:var(--green-ink);">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          {{ flashSuccess }}
        </div>

        <!-- ══ SECTION 1 — RESERVE ASSUMPTION ══════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">Reserve Assumption</p>
              <p class="text-xs text-slate-300 mt-0.5">Statutory and FRA regulatory reserve rates applied to net profit.</p>
            </div>
            <button @click="sections.reserve = !sections.reserve"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.reserve ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.reserve" class="p-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
              <div v-for="f in reserveFields" :key="f.key">
                <label class="field-label">{{ f.label }}</label>
                <div class="relative">
                  <input type="number" step="0.01" min="0" max="100"
                    v-model="form.reserve[f.key]"
                    class="fv-num-input" placeholder="0.00" />
                  <span class="input-suffix">%</span>
                </div>
                <p class="text-xs text-slate-300 mt-1">{{ f.hint }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- ══ SECTION 2 — PROFIT DISTRIBUTION ════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">Profit Distribution Assumption</p>
              <p class="text-xs text-slate-300 mt-0.5">Annual profit sharing between employees, board, and shareholders.</p>
            </div>
            <button @click="sections.profit = !sections.profit"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.profit ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.profit" class="overflow-x-auto">
            <table class="w-full text-sm" style="min-width:max-content;">
              <thead>
                <tr style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                  <th class="text-left px-5 py-3 text-xs font-semibold text-cyan-400 uppercase tracking-wider"
                    style="min-width:240px;">Item</th>
                  <th v-for="yr in studyYears" :key="yr"
                    class="px-4 py-3 text-center text-xs font-semibold text-cyan-400 uppercase tracking-wider"
                    style="min-width:175px;">
                    Yr-{{ yr }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in profitRows" :key="row.key"
                  style="border-bottom:1px solid var(--line);">
                  <td class="px-5 py-3 text-sm font-semibold text-white" style="min-width:240px;">
                    {{ row.label }}
                  </td>
                  <td v-for="(yr, yi) in studyYears" :key="yr"
                    class="px-4 py-3 text-center" style="min-width:185px;">
                    <div class="flex flex-col items-center gap-1">
                      <select v-if="row.type === 'select'"
                        v-model="form.profit[row.key][yi]"
                        class="profit-select">
                        <option value="cash">In Cash</option>
                        <option value="shares">In Shares</option>
                        <option value="mixed">Mixed</option>
                      </select>
                      <!-- Mixed weights: shown inline below the select -->
                      <div v-if="row.type === 'select' && form.profit[row.key][yi] === 'mixed'"
                        class="w-full mt-1 rounded-lg overflow-hidden"
                        style="border:1px solid #22d3ee33; background:var(--surface-2);">
                        <div class="flex items-center">
                          <div class="flex-1 flex items-center gap-1 px-2 py-1.5 border-r" style="border-color:var(--line);">
                            <span class="text-xs text-slate-400 whitespace-nowrap">Cash</span>
                            <input type="number" min="0" max="100" step="1"
                              v-model.number="form.profit.mixed_cash_pct[yi]"
                              @input="form.profit.mixed_shares_pct[yi] = Math.max(0, 100 - (Number(form.profit.mixed_cash_pct[yi]) || 0))"
                              class="mixed-pct-input" placeholder="50" />
                            <span class="text-xs text-cyan-400 font-bold">%</span>
                          </div>
                          <div class="flex-1 flex items-center gap-1 px-2 py-1.5">
                            <span class="text-xs text-slate-400 whitespace-nowrap">Shares</span>
                            <input type="number" min="0" max="100" step="1"
                              v-model.number="form.profit.mixed_shares_pct[yi]"
                              @input="form.profit.mixed_cash_pct[yi] = Math.max(0, 100 - (Number(form.profit.mixed_shares_pct[yi]) || 0))"
                              class="mixed-pct-input" placeholder="50" />
                            <span class="text-xs text-cyan-400 font-bold">%</span>
                          </div>
                        </div>
                        <!-- Visual bar -->
                        <div class="h-1.5 flex">
                          <div class="h-full transition-all duration-200"
                            style="background:#22d3ee;"
                            :style="`width: ${form.profit.mixed_cash_pct[yi] || 50}%`"></div>
                          <div class="h-full flex-1" style="background:var(--surface-3);"></div>
                        </div>
                      </div>
                      <div v-else-if="row.type !== 'select'" class="relative">
                        <input type="number" step="0.01" min="0" max="100"
                          v-model="form.profit[row.key][yi]"
                          class="profit-num-input" placeholder="0.00" />
                        <span class="input-suffix-sm">%</span>
                      </div>
                      <!-- Copy to subsequent years -->
                      <button @click="fillAcross('profit', row.key, yi)"
                        class="copy-dots" title="Copy this value to all following years">···</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ SECTION 3 — CBE CORRIDOR & LENDING MARGINS ═════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">CBE Corridor & Banks Lending Margins & Interest Rates</p>
              <p class="text-xs text-slate-300 mt-0.5">Monthly CBE rates + product lending margins. Net CBE = Corridor + Changes (auto-calculated).</p>
            </div>
            <button @click="sections.cbe = !sections.cbe"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.cbe ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.cbe" class="overflow-x-auto">
            <table class="text-sm" style="min-width:max-content; width:100%;">
              <thead>
                <tr style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                  <th class="sticky left-0 z-10 text-left px-4 py-3 text-xs font-semibold text-cyan-400 uppercase tracking-wider"
                    style="background:var(--surface-2); min-width:260px; border-right:1px solid var(--line);">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="(mo, mi) in monthsForYear(yr)" :key="`h-${yr}-${mi}`"
                      class="px-1.5 py-3 text-center text-xs font-semibold"
                      style="min-width:88px;"
                      :style="mi === 0
                        ? 'border-left:2px solid #22d3ee; color:color-mix(in srgb, var(--cyan) 72%, var(--ink));'
                        : 'color:var(--mute);'">
                      {{ mo }}
                    </th>
                    <th class="px-2 py-3 text-center text-xs font-bold text-cyan-300"
                      style="min-width:82px; border-left:1px solid var(--line); background:var(--surface-2);">
                      Yr.{{ yr }}
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in cbeRows" :key="row.key"
                  style="border-bottom:1px solid var(--line);"
                  :class="row.computed ? 'bg-[#0d1a2e]/60' : ''">
                  <td class="sticky left-0 z-10 px-4 py-2.5 text-sm font-semibold"
                    style="background:var(--card); min-width:260px; border-right:1px solid var(--line);"
                    :class="row.computed ? 'text-cyan-300' : 'text-white'">
                    {{ row.label }}
                  </td>
                  <template v-for="(yr, yi) in studyYears" :key="yr">
                    <td v-for="(mo, mi) in monthsForYear(yr)" :key="`${yr}-${mi}`"
                      class="px-1.5 py-2 text-center"
                      :style="mi === 0 ? 'border-left:2px solid rgba(34,211,238,0.25)' : ''">
                      <!-- Computed: Net CBE -->
                      <div v-if="row.computed"
                        class="mx-auto text-xs font-bold text-cyan-300 rounded px-1 py-0.5"
                        style="background:rgba(34,211,238,0.08); min-width:68px;">
                        {{ fmtPct(computedCBE(yi, mi)) }}
                      </div>
                      <!-- Editable -->
                      <div v-else class="flex flex-col items-center gap-0.5">
                        <div class="relative">
                          <input type="number" step="0.01"
                            v-model="form.cbe[row.key][idx(yi, mi)]"
                            class="cbe-input" placeholder="0" />
                          <span class="cbe-suffix">%</span>
                        </div>
                        <button @click="fillMonthsFrom('cbe', row.key, idx(yi, mi))"
                          class="copy-dots-xs" title="Copy to all subsequent months">···</button>
                      </div>
                    </td>
                    <!-- Year average -->
                    <td class="px-2 py-2 text-center text-xs font-bold"
                      style="background:var(--surface-2); border-left:1px solid var(--line);"
                      :class="row.computed ? 'text-cyan-300' : 'text-white'">
                      {{ fmtPct(row.computed ? avgComputedCBE(yi) : yearAvg('cbe', row.key, yi)) }}
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ SECTION 4 — MINIMUM CASH BALANCE POLICY ═══════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid var(--line);">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">Minimum Cash Balance Policy</p>
              <p class="text-xs text-slate-300 mt-0.5">Monthly minimum cash reserves to maintain throughout the study period.</p>
            </div>
            <button @click="sections.cash = !sections.cash"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);">
              {{ sections.cash ? 'Hide' : 'Show' }}
            </button>
          </div>
          <div v-show="sections.cash" class="overflow-x-auto">
            <table class="text-sm" style="min-width:max-content; width:100%;">
              <thead>
                <tr style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                  <th class="sticky left-0 z-10 text-left px-4 py-3 text-xs font-semibold text-cyan-400 uppercase"
                    style="background:var(--surface-2); min-width:240px; border-right:1px solid var(--line);">Item</th>
                  <th class="px-4 py-3 text-center text-xs font-semibold text-cyan-400 uppercase"
                    style="min-width:140px;">OF</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="(mo, mi) in monthsForYear(yr)" :key="`ch-${yr}-${mi}`"
                      class="px-1.5 py-3 text-center text-xs font-semibold"
                      style="min-width:100px;"
                      :style="mi === 0 ? 'border-left:2px solid #22d3ee; color:color-mix(in srgb, var(--cyan) 72%, var(--ink));' : 'color:var(--mute);'">
                      {{ mo }}
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Row 1: From Disbursement -->
                <tr style="border-bottom:1px solid var(--line);">
                  <td class="sticky left-0 z-10 px-4 py-3 text-sm font-semibold text-white"
                    style="background:var(--card); min-width:240px; border-right:1px solid var(--line);">
                    From Disbursement of
                  </td>
                  <td class="px-4 py-3 text-center">
                    <select v-model="form.cash.disbursement_of" class="cash-select">
                      <option value="next_1">Next Month</option>
                      <option value="next_2">Next 2 Months</option>
                      <option value="next_3">Next 3 Months</option>
                    </select>
                  </td>
                  <template v-for="(yr, yi) in studyYears" :key="yr">
                    <td v-for="(mo, mi) in monthsForYear(yr)" :key="`${yr}-${mi}`"
                      class="px-1.5 py-2 text-center"
                      :style="mi === 0 ? 'border-left:2px solid rgba(34,211,238,0.25)' : ''">
                      <div class="flex flex-col items-center gap-0.5">
                        <div class="relative">
                          <input type="number" step="0.01" min="0"
                            v-model="form.cash.disbursement[idx(yi, mi)]"
                            class="cbe-input" placeholder="0" />
                          <span class="cbe-suffix">%</span>
                        </div>
                        <button @click="fillMonthsFrom('cash', 'disbursement', idx(yi, mi))"
                          class="copy-dots-xs">···</button>
                      </div>
                    </td>
                  </template>
                </tr>

                <!-- Row 2: As % of Costs -->
                <tr style="border-bottom:1px solid var(--line);">
                  <td class="sticky left-0 z-10 px-4 py-3 text-sm font-semibold text-white"
                    style="background:var(--card); min-width:240px; border-right:1px solid var(--line);">
                    As % of All Costs & Expenses
                  </td>
                  <td class="px-4 py-3 text-center">
                    <select v-model="form.cash.costs_of" class="cash-select">
                      <option value="next_1">Next Month</option>
                      <option value="next_2">Next 2 Months</option>
                      <option value="next_3">Next 3 Months</option>
                    </select>
                  </td>
                  <template v-for="(yr, yi) in studyYears" :key="yr">
                    <td v-for="(mo, mi) in monthsForYear(yr)" :key="`${yr}-${mi}`"
                      class="px-1.5 py-2 text-center"
                      :style="mi === 0 ? 'border-left:2px solid rgba(34,211,238,0.25)' : ''">
                      <div class="flex flex-col items-center gap-0.5">
                        <div class="relative">
                          <input type="number" step="0.01" min="0"
                            v-model="form.cash.costs[idx(yi, mi)]"
                            class="cbe-input" placeholder="0" />
                          <span class="cbe-suffix">%</span>
                        </div>
                        <button @click="fillMonthsFrom('cash', 'costs', idx(yi, mi))"
                          class="copy-dots-xs">···</button>
                      </div>
                    </td>
                  </template>
                </tr>

                <!-- Row 3: Fixed Amount -->
                <tr>
                  <td class="sticky left-0 z-10 px-4 py-3 text-sm font-semibold text-white"
                    style="background:var(--card); min-width:240px; border-right:1px solid var(--line);">
                    Fixed Amount
                  </td>
                  <td class="px-4 py-3 text-center text-slate-400 text-sm font-medium">—</td>
                  <template v-for="(yr, yi) in studyYears" :key="yr">
                    <td v-for="(mo, mi) in monthsForYear(yr)" :key="`${yr}-${mi}`"
                      class="px-1.5 py-2 text-center"
                      :style="mi === 0 ? 'border-left:2px solid rgba(34,211,238,0.25)' : ''">
                      <div class="flex flex-col items-center gap-0.5">
                        <input
                          type="text"
                          :value="fmtFixed(form.cash.fixed[idx(yi, mi)])"
                          @focus="e => e.target.value = form.cash.fixed[idx(yi, mi)] || ''"
                          @blur="e => { form.cash.fixed[idx(yi, mi)] = parseRaw(e.target.value); e.target.value = fmtFixed(form.cash.fixed[idx(yi, mi)]) }"
                          @input="e => form.cash.fixed[idx(yi, mi)] = parseRaw(e.target.value)"
                          class="amt-input" placeholder="0" />
                        <button @click="fillMonthsFrom('cash', 'fixed', idx(yi, mi))"
                          class="copy-dots-xs">···</button>
                      </div>
                    </td>
                  </template>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ── BOTTOM BAR ── -->
        <div class="flex items-center justify-between rounded-xl px-6 py-4"
          style="background:var(--card); border:1px solid rgba(34, 211, 238, 0.5);">
          <p class="text-xs text-slate-300 font-medium">All assumptions can be updated at any time before generating results.</p>
          <div class="flex items-center gap-3">
            <button @click="submitForm('save')" :disabled="saving"
              class="text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--mute);">
              Save & Exit
            </button>
            <button @click="submitForm('next')" :disabled="saving"
              class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
              style="background:#1d4ed8;">
              {{ saving ? 'Saving…' : 'Save & Next →' }}
            </button>
          </div>
        </div>

      </div>
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyWriteup from '@/Pages/FinancialStudies/StudyWriteup.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { restoreSeries } from '@/Utils/restoreSeries.js'
import { studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:             { type: Object, required: true },
  study:               { type: Object, required: true },
  products:            { type: Array,  default: () => [] },
  existingAssumptions: { type: Object, default: () => ({}) },
  existingWriteup:     { type: Object, default: () => ({}) },
  currentStep:         { type: Number, default: 2 },
  sectionStatuses:     { type: Object, default: () => ({}) },
  revenueStreams:       { type: Array,  default: () => [] },
})

const page         = usePage()
const flashSuccess = computed(() => page.props.flash?.success)
const saving       = ref(false)

// ── Write-up state (drives StudyWriteup component) ───────────────────────────
const writeupText = ref(props.existingWriteup?.text ?? '')
const writeupLang = ref(props.existingWriteup?.lang ?? 'en')

// ── Write-up smart summary (auto-generated from form state) ──────────────────
const writeupSummaryColumns = [
  { key: 'item',  label: 'Item',  color: '#64748b' },
  { key: 'value', label: 'Value', color: '#22d3ee' },
  { key: 'note',  label: 'Note',  color: '#64748b' },
]

const writeupSummaryRows = computed(() => {
  const rows = []
  const pct  = (v) => (v != null && v !== '') ? `${v}%` : '—'

  // ── Section 1: Reserve ───────────────────────────────────────────────────
  rows.push({ item: '— Reserve & Regulatory', value: '', note: '', _section: true })
  rows.push({ item: 'Legal Reserve Rate',  value: pct(form.reserve.legal_reserve_rate), note: `Max ${form.reserve.max_legal_reserve ?? '—'}%` })
  rows.push({ item: 'FRA Reserve Rate',    value: pct(form.reserve.fra_reserve_rate),   note: `Max ${form.reserve.max_fra_reserve ?? '—'}%` })

  // ── Section 2: Profit Distribution — Y1 snapshot ────────────────────────
  const y1 = studyYears.value[0]
  if (y1) {
    rows.push({ item: `— Profit Distribution (Y${y1})`, value: '', note: '', _section: true })
    rows.push({ item: 'Employee Share',  value: pct(form.profit.employee_share[0]),  note: '' })
    rows.push({ item: 'BOD Share',       value: pct(form.profit.bod_share[0]),       note: '' })
    rows.push({ item: 'First Dividend',  value: pct(form.profit.first_dividend[0]),  note: '' })
    const dtype = form.profit.dividend_type[0]
    rows.push({ item: 'Dividend Payout', value: pct(form.profit.dividend_payout[0]),
      note: dtype ? dtype.charAt(0).toUpperCase() + dtype.slice(1) : '—' })
  }

  // ── Section 3: CBE Corridor — M1 snapshot ───────────────────────────────
  const netCBE = (parseFloat(form.cbe.cbe_corridor[0]) || 0) + (parseFloat(form.cbe.cbe_changes[0]) || 0)
  rows.push({ item: '— CBE Rates (Month 1)', value: '', note: '', _section: true })
  rows.push({ item: 'CBE Corridor',    value: pct(form.cbe.cbe_corridor[0]), note: '' })
  rows.push({ item: 'CBE Changes',     value: pct(form.cbe.cbe_changes[0]),  note: '' })
  rows.push({ item: 'Net CBE Rate',    value: `${netCBE}%`,                  note: 'Corridor + Changes' })

  // ── Section 4: MTLs Lending Margins — M1 per active product ─────────────
  const marginMap = {
    leasing:            { key: 'margin_leasing',            label: 'Leasing' },
    direct_factoring:   { key: 'margin_direct_factoring',   label: 'Direct Factoring' },
    reverse_factoring:  { key: 'margin_reverse_factoring',  label: 'Reverse Factoring' },
    ijara_mortgage:     { key: 'margin_ijara_mortgage',     label: 'Ijara Mortgage' },
    portfolio_mortgage: { key: 'margin_portfolio_mortgage', label: 'Portfolio Mortgage' },
    micro_finance:      { key: 'margin_micro',              label: 'Microfinance' },
    consumer_finance:   { key: 'margin_consumer',           label: 'Consumer Finance' },
     sukuk:             { key: 'margin_sukuk', label: 'Sukuk Purchase' },
//
//  (The issuance margin appears automatically in the CBE table rows already,
//   no extra writeup row needed — the table labels make it self-explanatory.)


    securitization:     { key: 'margin_securitization',     label: 'Securitization' },
  }
  const activeMargins = props.products.filter(p => marginMap[p])
  if (activeMargins.length) {
    rows.push({ item: '— MTLs Banks Lending Margins (Month 1)', value: '', note: '', _section: true })
    activeMargins.forEach(p => {
      const m = marginMap[p]
      rows.push({ item: `${m.label} MTLs Margin`, value: pct(form.cbe[m.key]?.[0]), note: '' })
    })
  }

  // ── Section 5: ODAs + Credit Interest — M1 ──────────────────────────────
  rows.push({ item: '— Other Rates (Month 1)', value: '', note: '', _section: true })
  rows.push({ item: 'ODAs Banks Lending Margin',       value: pct(form.cbe.odas_margin?.[0]),    note: '' })
  rows.push({ item: 'Credit Interest (Surplus Cash)',  value: pct(form.cbe.credit_interest?.[0]), note: '' })

  // ── Section 6: Minimum Cash Balance — M1 ────────────────────────────────
  rows.push({ item: '— Minimum Cash Balance (Month 1)', value: '', note: '', _section: true })
  rows.push({ item: '% of Disbursement', value: pct(form.cash.disbursement[0]), note: `Next ${form.cash.disbursement_of ?? '—'} month(s)` })
  rows.push({ item: '% of Costs',        value: pct(form.cash.costs[0]),        note: `Next ${form.cash.costs_of ?? '—'} month(s)` })
  rows.push({ item: 'Fixed Amount',      value: form.cash.fixed[0] ? Number(form.cash.fixed[0]).toLocaleString() : '—', note: '' })

  return rows
})

const writeupSummaryPills = computed(() => {
  // Show active NBFS services
  const serviceLabels = {
    leasing:            { label: 'Leasing',            bg: 'rgba(59,130,246,0.15)', color: '#3b82f6', border: 'rgba(59,130,246,0.3)' },
    direct_factoring:   { label: 'Direct Factoring',   bg: 'rgba(168,85,247,0.15)', color: '#a855f7', border: 'rgba(168,85,247,0.3)' },
    reverse_factoring:  { label: 'Reverse Factoring',  bg: 'rgba(236,72,153,0.15)', color: '#ec4899', border: 'rgba(236,72,153,0.3)' },
    ijara_mortgage:     { label: 'Ijara Mortgage',     bg: 'rgba(20,184,166,0.15)', color: '#14b8a6', border: 'rgba(20,184,166,0.3)' },
    portfolio_mortgage: { label: 'Portfolio Mortgage', bg: 'rgba(245,158,11,0.15)', color: '#f59e0b', border: 'rgba(245,158,11,0.3)' },
    micro_finance:      { label: 'Microfinance',       bg: 'rgba(34,197,94,0.15)',  color: '#22c55e', border: 'rgba(34,197,94,0.3)'  },
    consumer_finance:   { label: 'Consumer Finance',   bg: 'rgba(251,146,60,0.15)', color: '#fb923c', border: 'rgba(251,146,60,0.3)' },
    sukuk:              { label: 'Sukuk',              bg: 'rgba(99,102,241,0.15)', color: '#6366f1', border: 'rgba(99,102,241,0.3)' },
    securitization:     { label: 'Securitization',     bg: 'rgba(239,68,68,0.15)',  color: '#ef4444', border: 'rgba(239,68,68,0.3)'  },
  }
  return props.products
    .filter(p => serviceLabels[p])
    .map(p => serviceLabels[p])
})

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({ reserve: true, profit: true, cbe: true, cash: true })

// ── Study years  e.g. [2026, 2027, 2028] ─────────────────────────────────────
// Round 3 (the user's decision, as Vero): the study ends in December of its last year and the grid runs in calendar
// years, each with its average (resources/js/Utils/studyCalendar.js). A July 2026 study of 1 year: Jul–Dec 2026, then
// Jan–Dec 2027 (it was 12 months, July to June, in one block labelled 2026). A January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))

const totalMonths = computed(() => studyTotalMonths(props.study))

// Month labels of calendar year `yr` inside the study, e.g. ["Jul'2026", …, "Dec'2026"]
function monthsForYear(yr) {
  return studyMonthsOfYear(props.study, yr).map(({ mn }) => `${mn}'${yr}`)
}
// The study month of the mi-th month shown under calendar year number yi
function idx(yi, mi) {
  return Math.max(0, studyMonthIndex(props.study, studyYears.value[yi], 0)) + mi
}

// ── Field definitions ─────────────────────────────────────────────────────────
const reserveFields = [
  { key: 'legal_reserve_rate', label: 'Legal Reserve Rate %',
    hint: 'Deducted annually until max is reached' },
  { key: 'max_legal_reserve',  label: 'Max Legal Reserve % (From Paid Up Capital)',
    hint: 'Typically 50% of issued capital' },
  { key: 'fra_reserve_rate',   label: 'Financial Regulatory Authority Reserve (FRA %)',
    hint: 'Mandatory for licensed NBFS entities' },
  { key: 'max_fra_reserve',    label: 'Max FRA Reserve %',
    hint: 'Cap per FRA regulation (from paid-up capital)' },
]

const profitRows = [
  { key: 'employee_share',  label: 'Employee Profit Share Rate',             type: 'pct'    },
  { key: 'bod_share',       label: 'Board of Directors Profit Share Rate',    type: 'pct'    },
  { key: 'first_dividend',  label: 'Shareholders First Dividend Portion',     type: 'pct'    },
  { key: 'dividend_payout', label: 'Shareholders Dividend Payout Ratio %',    type: 'pct'    },
  { key: 'dividend_type',   label: 'Shareholders Dividend (In Cash or Shares)', type: 'select' },
]

// CBE rows — each product gets its OWN separate margin row (not merged)
const cbeRows = computed(() => {
  const p = props.products
  const rows = [
    { key: 'cbe_corridor',     label: 'CBE Lending Corridor %',         computed: false },
    { key: 'cbe_changes',      label: 'CBE Corridor Changes %',          computed: false },
    { key: 'net_cbe',          label: 'Net CBE Lending Corridor %',      computed: true  },
  ]
  if (p.includes('leasing'))
    rows.push({ key: 'margin_leasing',          label: 'Leasing MTLs Banks Lending Margin %',                computed: false })
  if (p.includes('direct_factoring'))
    rows.push({ key: 'margin_direct_factoring', label: 'Direct Factoring MTLs Banks Lending Margin %',       computed: false })
  if (p.includes('reverse_factoring'))
    rows.push({ key: 'margin_reverse_factoring',label: 'Reverse Factoring MTLs Banks Lending Margin %',      computed: false })
  if (p.includes('ijara_mortgage'))
    rows.push({ key: 'margin_ijara_mortgage',   label: 'Ijara Mortgage MTLs Banks Lending Margin %',         computed: false })
  if (p.includes('portfolio_mortgage'))
    rows.push({ key: 'margin_portfolio_mortgage',label: 'Portfolio Mortgage MTLs Banks Lending Margin %',    computed: false })
  if (p.includes('micro_finance'))
    rows.push({ key: 'margin_micro',            label: 'Microfinance MTLs Banks Lending Margin %',           computed: false })
  if (p.includes('consumer_finance'))
    rows.push({ key: 'margin_consumer',         label: 'Consumer Finance MTLs Banks Lending Margin %',       computed: false })
  if (p.includes('sukuk')) {
    rows.push({ key: 'margin_sukuk',          label: 'Sukuk Purchase MTLs Banks Lending Margin %',         computed: false })
    rows.push({ key: 'margin_sukuk_issuance', label: 'Sukuk Issuance Distribution Margin % (over CBE)',    computed: false })
  }
  if (p.includes('securitization'))
    rows.push({ key: 'margin_securitization',   label: 'Securitization MTLs Banks Lending Margin %',         computed: false })
  rows.push({ key: 'odas_margin',      label: 'ODAs Banks Lending Margin Rate %',                 computed: false })
  rows.push({ key: 'credit_interest',  label: 'Credit Interest Rate For Surplus Cash %',          computed: false })
  return rows
})

// Net CBE computed = corridor + changes for that month index
function computedCBE(yi, mi) {
  const i = idx(yi, mi)
  return (parseFloat(form.cbe.cbe_corridor[i]) || 0)
       + (parseFloat(form.cbe.cbe_changes[i])  || 0)
}
// the average of the months of that calendar year in the study (a first year from July has 6)
function avgComputedCBE(yi) {
  const n = monthsForYear(studyYears.value[yi]).length
  let sum = 0
  for (let mi = 0; mi < n; mi++) sum += computedCBE(yi, mi)
  return n ? sum / n : 0
}
function yearAvg(section, key, yi) {
  const arr = form[section][key]
  if (!arr) return 0
  const n = monthsForYear(studyYears.value[yi]).length
  let sum = 0
  for (let mi = 0; mi < n; mi++) sum += parseFloat(arr[idx(yi, mi)]) || 0
  return n ? sum / n : 0
}
function fmtPct(v) {
  return (parseFloat(v) || 0).toFixed(2) + '%'
}

// Fixed amount formatting helpers
function fmtFixed(v) {
  const n = parseFloat(String(v).replace(/,/g, '')) || 0
  if (n === 0) return ''
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}
function parseRaw(v) {
  return parseFloat(String(v).replace(/,/g, '')) || 0
}

// ── Array helpers ─────────────────────────────────────────────────────────────

const ea = props.existingAssumptions ?? {}

// A saved row is kept even when the study's length changed: saved months stay, new months take the last
// saved value, the standard value is used only when nothing was saved (resources/js/Utils/restoreSeries.js).
function restoreMonths(key, def = 0) {
  return restoreSeries(ea[key], totalMonths.value, def)
}
function restoreYears(key, def = 0) {
  const parse = typeof def === 'number' ? undefined : (v) => (v === null || v === undefined || v === '' ? def : v)
  return restoreSeries(ea[key], studyYears.value.length, def, parse ? { parse } : {})
}

// ── Reactive form data ────────────────────────────────────────────────────────
const form = reactive({
  reserve: {
    legal_reserve_rate: ea.reserve?.legal_reserve_rate ?? 0,
    max_legal_reserve:  ea.reserve?.max_legal_reserve  ?? 0,
    fra_reserve_rate:   ea.reserve?.fra_reserve_rate   ?? 0,
    max_fra_reserve:    ea.reserve?.max_fra_reserve    ?? 0,
  },
  profit: {
    employee_share:    restoreYears('profit_employee_share',  0),
    bod_share:         restoreYears('profit_bod_share',       0),
    first_dividend:    restoreYears('profit_first_dividend',  0),
    dividend_payout:   restoreYears('profit_dividend_payout', 0),
    dividend_type:     restoreYears('profit_dividend_type', 'cash'),
    mixed_cash_pct:    restoreYears('profit_mixed_cash_pct',   50),
    mixed_shares_pct:  restoreYears('profit_mixed_shares_pct', 50),
  },
  cbe: {
    cbe_corridor:                restoreMonths('cbe_corridor',                22),
    cbe_changes:                 restoreMonths('cbe_changes',                  0),
    margin_leasing:              restoreMonths('margin_leasing',               2),
    margin_direct_factoring:     restoreMonths('margin_direct_factoring',     2.5),
    margin_reverse_factoring:    restoreMonths('margin_reverse_factoring',    2.5),
    margin_ijara_mortgage:       restoreMonths('margin_ijara_mortgage',         3),
    margin_portfolio_mortgage:   restoreMonths('margin_portfolio_mortgage',     3),
    margin_micro:                restoreMonths('margin_micro',                  2),
    margin_consumer:             restoreMonths('margin_consumer',               2),
    margin_sukuk:                restoreMonths('margin_sukuk',                  2),
    margin_sukuk_issuance:       restoreMonths('margin_sukuk_issuance',  2),

    margin_securitization:       restoreMonths('margin_securitization',         2),
    odas_margin:                 restoreMonths('odas_margin',                2.75),
    credit_interest:             restoreMonths('credit_interest',              16),
  },
  cash: {
    disbursement_of: ea.cash?.disbursement_of ?? 'next_1',
    costs_of:        ea.cash?.costs_of        ?? 'next_1',
    disbursement:    restoreMonths('cash_disbursement', 0),
    costs:           restoreMonths('cash_costs',        0),
    fixed:           restoreMonths('cash_fixed',        1000000),
  },
})

// ── Fill-across helpers ───────────────────────────────────────────────────────
// For profit (year arrays)
function fillAcross(section, key, fromIdx) {
  const arr = form[section][key]
  const val = arr[fromIdx]
  for (let i = fromIdx + 1; i < arr.length; i++) arr[i] = val
}
// For CBE / cash (month arrays)
function fillMonthsFrom(section, key, fromIdx) {
  const arr = form[section][key]
  const val = arr[fromIdx]
  for (let i = fromIdx + 1; i < arr.length; i++) arr[i] = val
}

// ── Submit ────────────────────────────────────────────────────────────────────
function submitForm(button) {
  saving.value = true
  const payload = {
    reserve:                { ...form.reserve },
    profit_employee_share:  [...form.profit.employee_share],
    profit_bod_share:       [...form.profit.bod_share],
    profit_first_dividend:  [...form.profit.first_dividend],
    profit_dividend_payout: [...form.profit.dividend_payout],
    profit_dividend_type:   [...form.profit.dividend_type],
    profit_mixed_cash_pct:   [...form.profit.mixed_cash_pct],
    profit_mixed_shares_pct: [...form.profit.mixed_shares_pct],
    cbe_corridor:                [...form.cbe.cbe_corridor],
    cbe_changes:                 [...form.cbe.cbe_changes],
    margin_leasing:              [...form.cbe.margin_leasing],
    margin_direct_factoring:     [...form.cbe.margin_direct_factoring],
    margin_reverse_factoring:    [...form.cbe.margin_reverse_factoring],
    margin_ijara_mortgage:       [...form.cbe.margin_ijara_mortgage],
    margin_portfolio_mortgage:   [...form.cbe.margin_portfolio_mortgage],
    margin_micro:                [...form.cbe.margin_micro],
    margin_consumer:             [...form.cbe.margin_consumer],
    margin_sukuk:                [...form.cbe.margin_sukuk],
    margin_sukuk_issuance:       [...form.cbe.margin_sukuk_issuance],
    margin_securitization:       [...form.cbe.margin_securitization],
    odas_margin:                 [...form.cbe.odas_margin],
    credit_interest:             [...form.cbe.credit_interest],
    cash: { disbursement_of: form.cash.disbursement_of, costs_of: form.cash.costs_of },
    cash_disbursement:      [...form.cash.disbursement],
    cash_costs:             [...form.cash.costs],
    cash_fixed:             [...form.cash.fixed],
    general_assumptions_complete: true,
    writeup: { text: writeupText.value, lang: writeupLang.value },
  }

  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/general-assumptions`,
    { assumptions: payload, submit_button: button },
    {
      // preserveScroll must be false when navigating away so Inertia follows the redirect
      preserveScroll: button !== 'next',
      onSuccess: () => { saving.value = false },
      onError:   () => { saving.value = false },
      onFinish:  () => { saving.value = false },
    }
  )
}
</script>

<style scoped>
/* ── Labels (cyan-400) ────────────────────────────────────────────────────── */
.field-label {
  display: block; font-size: 0.72rem; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.09em;
  color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); margin-bottom: 0.45rem;
}

/* ── Reserve section: full-width % inputs ───────────────────────────────── */
.fv-num-input {
  width: 100%;
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.5rem;
  padding: 0.6rem 2.4rem 0.6rem 0.9rem;
  font-size: 0.9rem;
  font-weight: 500;
  transition: border-color 0.15s, box-shadow 0.15s;
}
.fv-num-input:focus {
  outline: none;
  border-color: #22d3ee;
  box-shadow: 0 0 0 3px rgba(34,211,238,0.15);
}
.fv-num-input::placeholder { color: var(--faint); }

.input-suffix {
  position: absolute; right: 0.7rem; top: 50%; transform: translateY(-50%);
  font-size: 0.78rem; color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); font-weight: 600; pointer-events: none;
}
.input-suffix-sm {
  position: absolute; right: 0.45rem; top: 50%; transform: translateY(-50%);
  font-size: 0.72rem; color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); font-weight: 600; pointer-events: none;
}

/* ── Profit section: year-column inputs ─────────────────────────────────── */
.profit-num-input {
  width: 130px;
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.4rem;
  padding: 0.38rem 2rem 0.38rem 0.6rem;
  font-size: 0.85rem;
  font-weight: 500;
  text-align: center;
  transition: border-color 0.15s;
}
.profit-num-input:focus { outline: none; border-color: #22d3ee; box-shadow: 0 0 0 2px rgba(34,211,238,0.15); }
.profit-num-input::placeholder { color: var(--faint); }

.profit-select {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.4rem;
  padding: 0.38rem 0.6rem;
  font-size: 0.82rem;
  width: 140px;
  transition: border-color 0.15s;
}
.profit-select:focus { outline: none; border-color: #22d3ee; }
.profit-select option { background: var(--surface-2); color: var(--ink); }

/* ── CBE / cash: compact monthly cells ─────────────────────────────────── */
.cbe-input {
  width: 78px;
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.3rem;
  padding: 0.25rem 1.5rem 0.25rem 0.4rem;
  font-size: 0.78rem;
  font-weight: 500;
  text-align: center;
  transition: border-color 0.15s;
}
.cbe-input:focus { outline: none; border-color: #22d3ee; box-shadow: 0 0 0 2px rgba(34,211,238,0.12); }
.cbe-input::placeholder { color: var(--blue-ink); }

.cbe-suffix {
  position: absolute; right: 0.32rem; top: 50%; transform: translateY(-50%);
  font-size: 0.68rem; color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); font-weight: 700; pointer-events: none;
}

/* ── Fixed amount input ─────────────────────────────────────────────────── */
.amt-input {
  width: 105px;
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.3rem;
  padding: 0.25rem 0.5rem;
  font-size: 0.78rem;
  font-weight: 500;
  text-align: center;
  transition: border-color 0.15s;
}
.amt-input:focus { outline: none; border-color: #22d3ee; box-shadow: 0 0 0 2px rgba(34,211,238,0.12); }

/* ── Cash OF selects ────────────────────────────────────────────────────── */
.cash-select {
  background: var(--surface-2);
  border: 1px solid var(--line);
  color: var(--ink);
  border-radius: 0.4rem;
  padding: 0.32rem 0.5rem;
  font-size: 0.78rem;
  font-weight: 500;
  width: 130px;
  transition: border-color 0.15s;
}
.cash-select:focus { outline: none; border-color: #22d3ee; }
.cash-select option { background: var(--surface-2); color: var(--ink); }

/* ── Copy-forward dots (year columns) ───────────────────────────────────── */
.copy-dots {
  font-size: 0.68rem; color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); background: transparent;
  border: none; cursor: pointer; letter-spacing: 0.12em; line-height: 1;
  padding: 0 2px; opacity: 0.6; transition: opacity 0.15s;
}
.copy-dots:hover { opacity: 1; }

/* ── Copy-forward dots (monthly cells) ─────────────────────────────────── */
.copy-dots-xs {
  font-size: 0.62rem; color: color-mix(in srgb, var(--cyan) 72%, var(--ink)); background: transparent;
  border: none; cursor: pointer; letter-spacing: 0.08em; line-height: 1;
  padding: 0; opacity: 0.35; transition: opacity 0.15s;
}
.copy-dots-xs:hover { opacity: 1; }

/* ── Mixed dividend weight inputs ───────────────────────────────────────── */
.mixed-pct-input {
  width: 38px;
  background: transparent;
  border: none;
  color: var(--ink);
  font-size: 0.78rem;
  font-weight: 600;
  text-align: center;
  padding: 0;
}
.mixed-pct-input:focus { outline: none; }
.mixed-pct-input::placeholder { color: var(--faint); }

/* ── Remove number spinners ─────────────────────────────────────────────── */
input[type="number"]::-webkit-inner-spin-button,
input[type="number"]::-webkit-outer-spin-button { -webkit-appearance: none; }
input[type="number"] { -moz-appearance: textfield; }
</style>
<template>
  <Head :title="`Securitization — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="securitization" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>
    <div class="min-h-screen" style="background:var(--bg); color:var(--ink); position:relative; z-index:1;">


      <!-- ── HEADER ────────────────────────────────────────────────────────── -->
      <div style="background:var(--bg); border-bottom:1px solid var(--line);">
        <div class="w-full px-4 sm:px-6 lg:px-8 py-5">
          <Link :href="`/companies/${company.id}/financial-studies`"
            class="flex items-center gap-2 text-sm text-cyan-400 hover:text-white transition-colors mb-4 w-fit">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to Studies
          </Link>

          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="text-xs font-semibold uppercase tracking-widest text-red-400">Securitization</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Securitization Projection</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <!-- Save -->
              <button @click="saveRows" :disabled="saving || calculating || hasDuplicates"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <!-- Calculate -->
              <button @click="calculate" :disabled="calculating || saving || rows.length === 0 || hasDuplicates"
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Save & Next → Manpower (Securitization is always the last stream) -->
              <button @click="saveAndNext"
                :disabled="savingAndNext || saving || calculating || hasDuplicates"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:var(--blue-soft); border:1px solid #6366f1; color:var(--blue-ink);">
                <svg v-if="savingAndNext" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <template v-else>
                  Save &amp; Next
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                  </svg>
                </template>
                <span class="text-xs font-normal opacity-60 ml-0.5">{{ nextStream.label }}</span>
              </button>
            </div>
          </div>

          <!-- Flash -->
          <div v-if="flashMsg"
            class="mt-3 text-xs px-3 py-2 rounded-md"
            :style="flashMsg.type === 'error'
              ? 'background:rgba(239,68,68,0.15);border:1px solid rgba(239,68,68,0.3);color:var(--red-ink);'
              : 'background:rgba(34,197,94,0.12);border:1px solid rgba(34,197,94,0.3);color:var(--green-ink);'">
            {{ flashMsg.text }}
          </div>
        </div>
      </div>

      <!-- ── MAIN CONTENT ───────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-8 space-y-8">

        <!-- ══ SECTION 1 — INPUT GRID ════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:var(--surface-2); border:1px solid var(--line);">
          <!-- Section header -->
          <div class="flex items-center justify-between px-5 py-3"
            style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div class="flex items-center gap-3">
              <span class="text-xs font-bold uppercase tracking-widest text-red-400">Section 1</span>
              <span class="text-sm font-semibold text-white">Securitization Entries</span>
              <span class="text-xs px-2 py-0.5 rounded-full font-medium"
                style="background:rgba(239,68,68,0.15); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                Last Step — Always
              </span>
            </div>
            <button @click="addRow"
              class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg transition-colors"
              style="background:rgba(34,197,94,0.12); border:1px solid rgba(34,197,94,0.3); color:var(--green-ink);">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Stream
            </button>
          </div>

          <!-- No streams warning -->
          <div v-if="eligibleStreams.length === 0" class="px-5 py-8 text-center text-white text-sm">
            No eligible revenue streams found for this study.
            Securitization is available for: Leasing, Ijara Mortgage, Portfolio Mortgage, Microfinance, Direct Factoring, Consumer Finance.
          </div>

          <!-- Duplicate warning banner -->
          <div v-if="hasDuplicates"
            class="mx-5 mt-4 mb-1 flex items-start gap-3 rounded-lg px-4 py-3 text-xs leading-relaxed"
            style="background:rgba(251,191,36,0.10); border:1px solid rgba(251,191,36,0.35); color:var(--amber-ink);">
            <svg class="w-4 h-4 mt-0.5 shrink-0 text-amber-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
            </svg>
            <span>
              <strong class="text-amber-300">Duplicate entries detected.</strong>
              Two or more rows share the same Revenue Stream and Disbursement Month — this would cause double-counting in the calculation.
              Please change the stream or disbursement month on the highlighted rows before saving.
            </span>
          </div>

          <!-- Table -->
          <div class="overflow-x-auto">
            <table class="w-full text-xs" style="border-collapse:collapse;">
              <thead>
                <tr style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                  <th class="px-2 py-3 text-center text-white font-semibold w-8">+/−</th>
                  <th class="px-3 py-3 text-left text-white font-semibold" style="min-width:160px;">Revenue Stream</th>
                  <th class="px-3 py-3 text-left text-white font-semibold" style="min-width:140px;">Disbursement Date</th>
                  <th class="px-3 py-3 text-left text-white font-semibold" style="min-width:140px;">Securitization Date</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:130px;">Annual Discount Rate %</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:140px;">Collection Revenue Rate %</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:160px;">MTLs Early Settlement Rate %</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:150px;">Securitization Expense (EGP)</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, idx) in rows" :key="idx"
                  :style="[
                    idx % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);',
                    duplicateWarnings[idx] ? 'outline:1px solid rgba(251,191,36,0.5); outline-offset:-1px;' : ''
                  ]"
                  style="border-bottom:1px solid var(--line);">

                  <!-- Delete -->
                  <td class="px-2 py-2 text-center">
                    <button @click="removeRow(idx)"
                      class="w-6 h-6 rounded-full flex items-center justify-center mx-auto transition-colors"
                      style="background:rgba(239,68,68,0.12); border:1px solid rgba(239,68,68,0.3); color:var(--red-ink);">
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                    </button>
                  </td>

                  <!-- Revenue Stream dropdown -->
                  <td class="px-3 py-2">
                    <select v-model="row.revenue_stream"
                      class="w-full rounded-md text-xs px-2 py-1.5 focus:outline-none"
                      style="background:var(--card); border:1px solid var(--line); color:var(--ink);">
                      <option v-for="s in eligibleStreamOptions" :key="s.key" :value="s.key" style="background:var(--card); color:var(--ink);">{{ s.label }}</option>
                    </select>
                  </td>

                  <!-- Disbursement Date (month picker) -->
                  <td class="px-3 py-2">
                    <select v-model="row.disbursement_date"
                      class="w-full rounded-md text-xs px-2 py-1.5 focus:outline-none"
                      style="background:var(--card); border:1px solid var(--line); color:var(--ink);">
                      <option value="">— Select month —</option>
                      <option v-for="m in studyMonths" :key="m.value" :value="m.value" :disabled="m.beforeOperation" :title="m.beforeOperation ? beforeOperationTitle(study) : undefined" style="background:var(--card); color:var(--ink);">{{ m.label }}</option>
                    </select>
                  </td>

                  <!-- Securitization Date -->
                  <td class="px-3 py-2">
                    <select v-model="row.securitization_date"
                      class="w-full rounded-md text-xs px-2 py-1.5 focus:outline-none"
                      style="background:var(--card); border:1px solid var(--line); color:var(--ink);">
                      <option value="">— Select month —</option>
                      <option v-for="m in studyMonths" :key="m.value" :value="m.value + '-01'" :disabled="m.beforeOperation" :title="m.beforeOperation ? beforeOperationTitle(study) : undefined" style="background:var(--card); color:var(--ink);">{{ m.label }}</option>
                    </select>
                  </td>

                  <!-- Annual Discount Rate -->
                  <td class="px-3 py-2">
                    <div class="flex items-center gap-1 justify-end">
                      <input type="number" v-model.number="row.annual_discount_rate" min="0" max="100" step="0.01"
                        class="rounded-md text-xs px-2 py-1.5 text-right focus:outline-none"
                        style="background:var(--card); border:1px solid var(--line); color:var(--ink); width:80px;">
                      <span class="text-white">%</span>
                    </div>
                  </td>

                  <!-- Collection Revenue Rate -->
                  <td class="px-3 py-2">
                    <div class="flex items-center gap-1 justify-end">
                      <input type="number" v-model.number="row.collection_revenue_rate" min="0" max="100" step="0.01"
                        class="rounded-md text-xs px-2 py-1.5 text-right focus:outline-none"
                        style="background:var(--card); border:1px solid var(--line); color:var(--ink); width:80px;">
                      <span class="text-white">%</span>
                    </div>
                  </td>

                  <!-- MTL Early Settlement Rate -->
                  <td class="px-3 py-2">
                    <div class="flex items-center gap-1 justify-end">
                      <input type="number" v-model.number="row.mtl_early_settlement_rate" min="0" max="100" step="0.01"
                        class="rounded-md text-xs px-2 py-1.5 text-right focus:outline-none"
                        style="background:var(--card); border:1px solid var(--line); color:var(--ink); width:80px;">
                      <span class="text-white">%</span>
                    </div>
                  </td>

                  <!-- Securitization Expense -->
                  <td class="px-3 py-2">
                    <input type="number" v-model.number="row.securitization_expense" min="0" step="1"
                      class="w-full rounded-md text-xs px-2 py-1.5 text-right focus:outline-none"
                      style="background:var(--card); border:1px solid var(--line); color:var(--ink);">
                  </td>
                </tr>

                <!-- Inline duplicate warning for this row -->
                <tr v-if="duplicateWarnings[idx]" style="border-bottom:1px solid rgba(251,191,36,0.25);">
                  <td colspan="8" class="px-4 py-1.5">
                    <div class="flex items-center gap-2 text-xs" style="color:var(--amber-ink);">
                      <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                      </svg>
                      Duplicate: another row already uses <strong class="mx-1">{{ streamLabel(row.revenue_stream) }}</strong> with disbursement month <strong class="mx-1">{{ row.disbursement_date }}</strong>. Change the stream or disbursement month to resolve.
                    </div>
                  </td>
                </tr>

                <!-- Empty state -->
                <tr v-if="rows.length === 0">
                  <td colspan="8" class="px-5 py-8 text-center text-white text-sm">
                    No securitization entries yet. Click "+ Add Stream" to begin.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Info box -->
          <div class="px-5 py-4" style="border-top:1px solid var(--line);">
            <div class="rounded-lg px-4 py-3 text-xs leading-relaxed"
              style="background:rgba(239,68,68,0.07); border:1px solid rgba(239,68,68,0.2); color:var(--red-ink);">
              <strong class="text-red-300">How securitization works:</strong>
              Select a revenue stream and the month loans were disbursed. Enter the securitization date — all installments
              from that date onward will be discounted to NPV. Once calculated, the affected loans are virtually tagged:
              their future interest income, outstanding portfolio, and bank facility balances are zeroed in all financial
              statements. Deleting a row here fully reverts everything to normal.
            </div>
          </div>
        </div>

        <!-- ══ SECTION 2 — RESULTS TABLE ═════════════════════════════════════ -->
        <div v-if="hasResults" class="rounded-xl overflow-hidden" style="background:var(--surface-2); border:1px solid var(--line);">

          <!-- Section header -->
          <div class="flex items-center justify-between px-5 py-3"
            style="background:var(--surface-2); border-bottom:1px solid var(--line);">
            <div class="flex items-center gap-3">
              <span class="text-xs font-bold uppercase tracking-widest text-emerald-400">Section 2</span>
              <span class="text-sm font-semibold text-white">Securitization Calculation Results</span>
            </div>
            <button @click="resultsVisible = !resultsVisible"
              class="text-xs font-medium px-3 py-1.5 rounded-lg transition-colors"
              style="background:var(--card); border:1px solid var(--line); color:var(--mute);">
              {{ resultsVisible ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="resultsVisible" class="overflow-x-auto">
            <table class="w-full text-xs" style="border-collapse:collapse;">
              <thead>
                <tr style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                  <th class="px-3 py-3 text-left text-white font-semibold" style="min-width:140px;">Revenue Stream</th>
                  <th class="px-3 py-3 text-center text-white font-semibold" style="min-width:110px;">Disb. Month</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:130px;">Disbursement Amount</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:130px;">Schedule Amounts</th>
                  <th class="px-3 py-3 text-center text-white font-semibold" style="min-width:110px;">Sec. Date</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:130px;">Net Present Value</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:110px;">Profit / Loss</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:130px;">Collection Revenue</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:130px;">Settlement Expense</th>
                  <th class="px-3 py-3 text-right text-white font-semibold" style="min-width:130px;">Sec. Expense</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(res, idx) in resultRows" :key="idx">
                  <!-- Main result row -->
                  <tr :style="idx % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'"
                    style="border-bottom:1px solid var(--line);">

                    <!-- Stream label -->
                    <td class="px-3 py-2.5">
                      <span class="px-2 py-0.5 rounded-full text-xs font-medium"
                        :style="streamBadgeStyle(res.revenue_stream)">
                        {{ streamLabel(res.revenue_stream) }}
                      </span>
                    </td>

                    <!-- Disbursement Date -->
                    <td class="px-3 py-2.5 text-center text-slate-300">{{ fmtYearMonth(res.disbursement_date) }}</td>

                    <!-- Disbursement Amount -->
                    <td class="px-3 py-2.5 text-right text-slate-200 font-normal">{{ fmt(res.disbursement_amount) }}</td>

                    <!-- Schedule Amounts -->
                    <td class="px-3 py-2.5 text-right text-slate-200 font-normal">{{ fmt(res.schedule_amounts) }}</td>

                    <!-- Securitization Date -->
                    <td class="px-3 py-2.5 text-center text-slate-300">{{ fmtDate(res.securitization_date) }}</td>

                    <!-- NPV -->
                    <td class="px-3 py-2.5 text-right font-normal" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">{{ fmt(res.net_present_value) }}</td>

                    <!-- Profit / Loss -->
                    <td class="px-3 py-2.5 text-right font-normal "
                      :style="res.profit_or_loss >= 0 ? 'color:var(--green-ink);' : 'color:var(--red-ink);'">
                      {{ res.profit_or_loss >= 0 ? '+' : '' }}{{ fmt(res.profit_or_loss) }}
                    </td>

                    <!-- Collection Revenue (with expand toggle) -->
                    <td class="px-3 py-2.5 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <span class="font-normal" style="color:var(--amber-ink);">{{ fmt(res.collection_revenue_total) }}</span>
                        <button v-if="res.collection_revenue_total > 0"
                          @click="toggleCollExpand(idx)"
                          class="text-xs px-1.5 py-0.5 rounded font-medium transition-colors"
                          style="background:rgba(251,191,36,0.12); border:1px solid rgba(251,191,36,0.3); color:var(--amber-ink);">
                          {{ expandedColl[idx] ? '▲' : '▼' }}
                        </button>
                      </div>
                    </td>

                    <!-- Settlement Expense -->
                    <td class="px-3 py-2.5 text-right font-normal" style="color:var(--red-ink);">
                      {{ res.settlement_expense > 0 ? fmt(res.settlement_expense) : '—' }}
                    </td>

                    <!-- Sec Expense -->
                    <td class="px-3 py-2.5 text-right font-normal" style="color:var(--red-ink);">
                      {{ res.securitization_expense > 0 ? fmt(res.securitization_expense) : '—' }}
                    </td>
                  </tr>

                  <!-- Monthly collection revenue breakdown (expandable) -->
                  <tr v-if="expandedColl[idx] && res.collection_revenue_total > 0"
                    :style="idx % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'"
                    style="border-bottom:1px solid var(--line);">
                    <td colspan="10" class="px-6 py-0">
                      <div class="py-3">
                        <p class="text-xs font-semibold text-amber-400 mb-2 uppercase tracking-wider">
                          Monthly Collection Revenue Breakdown
                        </p>
                        <div class="overflow-x-auto">
                          <table class="text-xs" style="border-collapse:collapse; min-width:600px;">
                            <thead>
                              <tr>
                                <th v-for="(amt, ym) in res.collection_revenue_monthly" :key="ym"
                                  class="px-3 py-1.5 text-right font-semibold text-amber-300"
                                  style="background:rgba(251,191,36,0.08); border:1px solid rgba(251,191,36,0.15); min-width:90px;">
                                  {{ fmtYearMonth(ym) }}
                                </th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr>
                                <td v-for="(amt, ym) in res.collection_revenue_monthly" :key="ym"
                                  class="px-3 py-1.5 text-right font-normal"
                                  style="border:1px solid var(--line); color:var(--amber-ink);">
                                  {{ fmtCompact(amt) }}
                                </td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </div>
                    </td>
                  </tr>
                </template>

                <!-- Grand Total row -->
                <tr style="background:var(--surface-2); border-top:2px solid #3b82f6;">
                  <td class="px-3 py-3 font-bold text-white" colspan="2">TOTAL</td>
                  <td class="px-3 py-3 text-right  font-normal text-white">{{ fmt(totals.disbursement_amount) }}</td>
                  <td class="px-3 py-3 text-right  font-normal text-white">{{ fmt(totals.schedule_amounts) }}</td>
                  <td class="px-3 py-3"></td>
                  <td class="px-3 py-3 text-right  font-normal" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">{{ fmt(totals.net_present_value) }}</td>
                  <td class="px-3 py-3 text-right  font-normal"
                    :style="totals.profit_or_loss >= 0 ? 'color:var(--green-ink);' : 'color:var(--red-ink);'">
                    {{ totals.profit_or_loss >= 0 ? '+' : '' }}{{ fmt(totals.profit_or_loss) }}
                  </td>
                  <td class="px-3 py-3 text-right  font-normal" style="color:var(--amber-ink);">{{ fmt(totals.collection_revenue_total) }}</td>
                  <td class="px-3 py-3 text-right  font-normal" style="color:var(--red-ink);">{{ fmt(totals.settlement_expense) }}</td>
                  <td class="px-3 py-3 text-right  font-normal" style="color:var(--red-ink);">{{ fmt(totals.securitization_expense) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Impact Note -->
          <div v-show="resultsVisible" class="px-5 py-4" style="border-top:1px solid var(--line);">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div class="rounded-lg px-4 py-3" style="background:rgba(239,68,68,0.07); border:1px solid rgba(239,68,68,0.2);">
                <p class="text-xs font-bold text-red-300 uppercase tracking-wider mb-1">Balance Sheet Impact</p>
                <p class="text-xs text-slate-300">Outstanding portfolio and bank facility balances are zeroed from the securitization date onward for all securitized cohorts.</p>
              </div>
              <div class="rounded-lg px-4 py-3" style="background:rgba(239,68,68,0.07); border:1px solid rgba(239,68,68,0.2);">
                <p class="text-xs font-bold text-red-300 uppercase tracking-wider mb-1">Income Statement Impact</p>
                <p class="text-xs text-slate-300">All future interest income and bank interest expense for securitized loans are zeroed. Collection revenue and P&L gain/loss are recorded instead.</p>
              </div>
              <div class="rounded-lg px-4 py-3" style="background:rgba(239,68,68,0.07); border:1px solid rgba(239,68,68,0.2);">
                <p class="text-xs font-bold text-red-300 uppercase tracking-wider mb-1">Early Settlement Cost</p>
                <p class="text-xs text-slate-300">MTL early settlement fees are expensed in full in the securitization month. This is a one-time P&L charge per facility settled.</p>
              </div>
            </div>
          </div>
        </div>

      </div><!-- end main content -->
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { operationStartIndex, beforeOperationTitle, studyTotalMonths } from '@/Utils/studyCalendar.js'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:         { type: Object, required: true },
  study:           { type: Object, required: true },
  revenueStreams:  { type: Array,  default: () => [] },
  eligibleStreams: { type: Array,  default: () => [] },  // ['leasing','ijara_mortgage',...]
  configs:         { type: Array,  default: () => [] },
  results:         { type: Object, default: () => ({}) }, // keyed by config_id
  sectionStatuses: { type: Object, default: () => ({}) },
})

// ── Stream metadata ───────────────────────────────────────────────────────────
const STREAM_META = {
  leasing:            { label: 'Leasing',            color: '#3b82f6', bg: 'rgba(59,130,246,0.15)',  border: 'rgba(59,130,246,0.3)'  },
  ijara_mortgage:     { label: 'Ijara Mortgage',     color: '#14b8a6', bg: 'rgba(20,184,166,0.15)',  border: 'rgba(20,184,166,0.3)'  },
  portfolio_mortgage: { label: 'Portfolio Mortgage', color: '#f59e0b', bg: 'rgba(245,158,11,0.15)',  border: 'rgba(245,158,11,0.3)'  },
  micro_finance:      { label: 'Microfinance',       color: '#22c55e', bg: 'rgba(34,197,94,0.15)',   border: 'rgba(34,197,94,0.3)'   },
  direct_factoring:   { label: 'Direct Factoring',   color: '#a855f7', bg: 'rgba(168,85,247,0.15)',  border: 'rgba(168,85,247,0.3)'  },
  consumer_finance:   { label: 'Consumer Finance',   color: '#fb923c', bg: 'rgba(251,146,60,0.15)',  border: 'rgba(251,146,60,0.3)'  },
}

const streamLabel = (key) => STREAM_META[key]?.label ?? key
const streamBadgeStyle = (key) => {
  const m = STREAM_META[key] ?? { color: '#94a3b8', bg: 'rgba(148,163,184,0.15)', border: 'rgba(148,163,184,0.3)' }
  return `background:${m.bg}; border:1px solid ${m.border}; color:${m.color}; padding:2px 8px; border-radius:9999px;`
}

// ── Eligible streams for the dropdown ────────────────────────────────────────
const eligibleStreamOptions = computed(() =>
  props.eligibleStreams.map(key => ({ key, label: streamLabel(key) }))
)

// ── Study months list ─────────────────────────────────────────────────────────
const studyMonths = computed(() => {
  const start       = new Date(props.study.study_start_date)
  const totalMonths = studyTotalMonths(props.study)   // to December of the last year (round 3, as Vero)
  const months      = []
  const monthNames  = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  for (let i = 0; i < totalMonths; i++) {
    const d = new Date(start.getFullYear(), start.getMonth() + i, 1)
    const value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
    // nothing is lent or securitized before the operation start (round 2, as Vero): those months cannot be picked
    months.push({ value, label: `${monthNames[d.getMonth()]} ${d.getFullYear()}`, beforeOperation: i < operationStartIndex(props.study) })
  }
  return months
})

// ── Rows (input state) ────────────────────────────────────────────────────────
const defaultFirstStream = computed(() => props.eligibleStreams[0] ?? '')
const defaultDisb = computed(() => studyMonths.value[0]?.value ?? '')
const defaultSec  = computed(() => {
  const v = studyMonths.value[3] ?? studyMonths.value[0]
  return v ? v.value + '-01' : ''
})

function makeRow(saved = null) {
  if (saved) {
    return {
      id:                        saved.id ?? null,
      revenue_stream:            saved.revenue_stream,
      disbursement_date:         saved.disbursement_date,
      securitization_date:       saved.securitization_date,
      annual_discount_rate:      saved.annual_discount_rate,
      collection_revenue_rate:   saved.collection_revenue_rate,
      mtl_early_settlement_rate: saved.mtl_early_settlement_rate,
      securitization_expense:    saved.securitization_expense,
    }
  }
  return {
    id:                        null,
    revenue_stream:            defaultFirstStream.value,
    disbursement_date:         defaultDisb.value,
    securitization_date:       defaultSec.value,
    annual_discount_rate:      10.00,
    collection_revenue_rate:   1.00,
    mtl_early_settlement_rate: 1.00,
    securitization_expense:    0,
  }
}

const rows = ref(props.configs.length > 0 ? props.configs.map(c => makeRow(c)) : [])

function addRow() {
  rows.value.push(makeRow())
}

function removeRow(idx) {
  rows.value.splice(idx, 1)
}

// ── Status badge ─────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.securitization
  if (!s) return 'bg-slate-700 text-white'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-400'
  if (s.needs_recalculation) return 'bg-amber-900 text-amber-400'
  if (s.is_saved) return 'bg-blue-900 text-blue-400'
  return 'bg-slate-700 text-white'
})

const statusLabel = computed(() => {
  const s = props.sectionStatuses?.securitization
  if (!s) return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return 'Calculated'
  if (s.needs_recalculation) return 'Needs Recalculation'
  if (s.is_saved) return 'Saved'
  return 'Not Started'
})

// ── Duplicate validation ──────────────────────────────────────────────────────
// Flag each row index that shares the same (revenue_stream + disbursement_date) with another row.
const duplicateWarnings = computed(() => {
  const seen = {}   // key → first index that used it
  const flags = {}  // index → true if duplicate
  rows.value.forEach((row, idx) => {
    if (!row.revenue_stream || !row.disbursement_date) return
    const key = `${row.revenue_stream}::${row.disbursement_date}`
    if (key in seen) {
      flags[seen[key]] = true
      flags[idx]       = true
    } else {
      seen[key] = idx
    }
  })
  return flags   // { 0: true, 2: true, … }
})

const hasDuplicates = computed(() => Object.keys(duplicateWarnings.value).length > 0)

// ── Results ───────────────────────────────────────────────────────────────────
const resultsVisible = ref(true)
const expandedColl   = reactive({})

const hasResults = computed(() => Object.keys(props.results).length > 0)

const resultRows = computed(() => {
  return rows.value
    .filter(r => r.id && props.results[r.id])
    .map(r => props.results[r.id])
})

const totals = computed(() => ({
  disbursement_amount:      resultRows.value.reduce((s, r) => s + r.disbursement_amount, 0),
  schedule_amounts:         resultRows.value.reduce((s, r) => s + r.schedule_amounts, 0),
  net_present_value:        resultRows.value.reduce((s, r) => s + r.net_present_value, 0),
  profit_or_loss:           resultRows.value.reduce((s, r) => s + r.profit_or_loss, 0),
  collection_revenue_total: resultRows.value.reduce((s, r) => s + r.collection_revenue_total, 0),
  settlement_expense:       resultRows.value.reduce((s, r) => s + r.settlement_expense, 0),
  securitization_expense:   resultRows.value.reduce((s, r) => s + r.securitization_expense, 0),
}))

function toggleCollExpand(idx) {
  expandedColl[idx] = !expandedColl[idx]
}

// ── Actions ───────────────────────────────────────────────────────────────────
const saving      = ref(false)
const calculating = ref(false)
const flashMsg    = ref(null)

function showFlash(text, type = 'success') {
  flashMsg.value = { text, type }
  setTimeout(() => { flashMsg.value = null }, 4000)
}

function saveRows() {
  saving.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/securitization`,
    { rows: rows.value },
    {
      preserveScroll: true,
      preserveState:  false,
      onSuccess: () => showFlash('Securitization configuration saved.'),
      onError:   (e) => showFlash(Object.values(e)[0] ?? 'Save failed.', 'error'),
      onFinish:  () => { saving.value = false },
    }
  )
}

const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'securitization', props.company.id, props.study.id))
const savingAndNext = ref(false)
function saveAndNext() {
  savingAndNext.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/securitization`,
    { rows: rows.value },
    {
      preserveScroll: true,
      onSuccess: () => { router.visit(nextStream.value.url) },
      onError:   (e) => showFlash(Object.values(e)[0] ?? 'Save failed.', 'error'),
      onFinish:  () => { savingAndNext.value = false },
    }
  )
}

function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/securitization/calculate`,
    {},
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => showFlash('Securitization calculated successfully.'),
      onError:   (e) => showFlash(Object.values(e)[0] ?? 'Calculation failed.', 'error'),
      onFinish:  () => { calculating.value = false },
    }
  )
}

// ── Formatters ────────────────────────────────────────────────────────────────
function fmt(v) {
  if (v == null || v === '') return '—'
  return Number(v).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function fmtCompact(v) {
  if (!v) return '—'
  const n = Number(v)
  if (n >= 1_000_000) return (n / 1_000_000).toFixed(1) + 'M'
  if (n >= 1_000)     return (n / 1_000).toFixed(0) + 'K'
  return n.toFixed(0)
}

function fmtDate(d) {
  if (!d) return '—'
  const dt = new Date(d)
  const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return `${monthNames[dt.getMonth()]} ${dt.getFullYear()}`
}

function fmtYearMonth(ym) {
  if (!ym) return '—'
  const [y, m] = ym.split('-')
  const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return `${monthNames[parseInt(m) - 1]} ${y}`
}
</script>
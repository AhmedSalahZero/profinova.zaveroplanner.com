<template>
  <Head :title="`Leasing Projection — ${study.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen" style="background:#0c203d; color:#e2e8f0; position:relative; z-index:1;">

      <!-- ── STUDY NAV ──────────────────────────────────────────────────────── -->
      <StudyNav
        :company-id="company.id"
        :study-id="study.id"
        current-page="leasing"
        :streams="revenueStreams"
        :statuses="sectionStatuses"
      />

      <!-- ── HEADER ─────────────────────────────────────────────────────────── -->
      <div style="background:#0c203d; border-bottom:1px solid rgba(34, 211, 238, 0.5);">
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
                <span class="text-xs font-semibold uppercase tracking-widest text-blue-400">Leasing Revenue Stream</span>
                <span :class="statusBadgeClass" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ statusLabel }}</span>
              </div>
              <h1 class="text-2xl font-bold text-white">Leasing Sales Projection</h1>
              <p class="text-sm mt-0.5 text-slate-300">{{ company.name }} · {{ study.name }}</p>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
              <button @click="writeupOpen = true"
                class="flex items-center gap-2 text-xs font-semibold px-3 py-2 rounded-lg"
                style="background:#1e3a5f; border:1px solid #3b82f6; color:#93c5fd;">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                Write-up
              </button>

              <button @click="saveRows" :disabled="saving || savingAndNext"
                class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:#0C1829; border:1px solid #475569; color:#94a3b8;">
                <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ saving ? 'Saving…' : 'Save' }}
              </button>

              <button @click="calculate" :disabled="calculating || rows.length === 0"
                class="flex items-center gap-2 text-white text-sm font-semibold px-5 py-2 rounded-lg disabled:opacity-50"
                style="background:#1d4ed8;">
                <svg v-if="calculating" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                {{ calculating ? 'Calculating…' : 'Calculate' }}
              </button>

              <!-- Loan Report button — only shown after calculation -->
              <button v-if="results.length > 0"
                @click="openLoanReport"
                :disabled="reportLoading"
                class="flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:#0f3a2a; border:1px solid #10b981; color:#34d399;">
                <svg v-if="reportLoading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
                </svg>
                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                </svg>
                {{ reportLoading ? 'Loading…' : 'Loan Report' }}
              </button>

              <!-- ── Save & Next ──────────────────────────────────────────────
                   Only rendered when this study has at least one active stream
                   after Leasing. The label and URL are derived dynamically from
                   revenueStreams (the company's actual selected streams), so it
                   always points to the correct next stream regardless of which
                   services were enabled for this study.
              ─────────────────────────────────────────────────────────────── -->
              <button v-if="nextStream"
                @click="saveAndNext"
                :disabled="savingAndNext || saving"
                class="flex items-center gap-1.5 text-sm font-semibold px-4 py-2 rounded-lg disabled:opacity-50"
                style="background:#1e3a5f; border:1px solid #6366f1; color:#a5b4fc;">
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
        </div>
      </div>

      <!-- ── BODY ───────────────────────────────────────────────────────────── -->
      <div class="w-full px-4 sm:px-6 lg:px-8 py-7 space-y-6">

        <!-- Flash -->
        <div v-if="flash"
          class="flex items-center gap-3 rounded-lg px-4 py-3 text-sm"
          :style="flash.type === 'success'
            ? 'background:rgba(16,185,129,0.1); border:1px solid rgba(16,185,129,0.25); color:#34d399;'
            : 'background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.25); color:#f87171;'">
          {{ flash.message }}
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 1 — LEASING REVENUE STREAM (row config)
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">Leasing Revenue Stream</p>
              <p class="text-xs text-slate-400 mt-0.5">Each row = one lease product type. Click <strong class="text-cyan-400">Portfolio ▾</strong> to enter monthly disbursement amounts.</p>
            </div>
            <button @click="addRow"
              class="flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg"
              style="background:#1e3a5f; border:1px solid #3b82f6; color:#93c5fd;">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              Add Row
            </button>
          </div>

          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1100px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="w-7 px-2 py-2 text-cyan-300">#</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:130px;">Investing<br>Category</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:130px;">Loan<br>Nature</th>
                  <th class="px-2 py-2 text-left text-cyan-300 font-semibold" style="min-width:110px;">Loan<br>Type</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:70px;">Tenor<br>Months</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:60px;">Grace<br>Period</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">Spread<br>Rate (%)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:100px;">Installment<br>Interval</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:80px;">Step<br>Rate (%)</th>
                  <th class="px-2 py-2 text-center text-cyan-300 font-semibold" style="min-width:90px;">Step<br>Interval</th>
                  <th class="px-2 py-2 text-right text-cyan-300 font-semibold" style="min-width:110px;">Actions</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in rows" :key="row._id"
                  :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">

                  <td class="px-2 py-2 text-center">
                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold"
                      style="background:#1e3a5f; color:#60a5fa;">{{ ri + 1 }}</span>
                  </td>

                  <td class="px-2 py-2">
                    <select v-model="row.investing_category" class="cell-select w-full">
                      <option v-for="opt in investingCategories" :key="opt" :value="opt">{{ opt }}</option>
                    </select>
                  </td>

                  <td class="px-2 py-2">
                    <select v-model="row.loan_nature" class="cell-select w-full">
                      <option value="fixed_at_end">Fixed Annuity (End)</option>
                      <option value="fixed_at_beginning">Fixed Annuity (Begin)</option>
                      <option value="variable">Variable</option>
                      <option value="bullet">Bullet</option>
                    </select>
                  </td>

                  <td class="px-2 py-2">
                    <select v-model="row.loan_type" class="cell-select w-full" @change="onLoanTypeChange(row)">
                      <option value="normal">Normal</option>
                      <option value="step_up">Step Up</option>
                      <option value="step_down">Step Down</option>
                      <option value="grace_no_cap">Grace (No Cap)</option>
                      <option value="grace_cap">Grace (Capitalised)</option>
                      <option value="step_up_grace">Grace + Step Up</option>
                      <option value="step_down_grace">Grace + Step Down</option>
                      <option value="step_up_grace_no_cap">Grace (No Cap) + Step Up</option>
                      <option value="step_down_grace_no_cap">Grace (No Cap) + Step Down</option>
                    </select>
                  </td>

                  <td class="px-2 py-2 text-center">
                    <input type="number" min="1" max="240" v-model.number="row.tenor_months"
                      class="cell-input w-14 text-center" @focus="$event.target.select()" />
                  </td>

                  <td class="px-2 py-2 text-center">
                    <!-- only the Grace loan types have a grace period (a normal or step loan cannot, phase 4) -->
                    <input type="number" min="0" max="60" v-model.number="row.grace_months"
                      class="cell-input w-12 text-center" @focus="$event.target.select()"
                      :disabled="!hasGrace(row)" :class="!hasGrace(row) ? 'opacity-30' : ''"
                      :title="hasGrace(row) ? '' : 'Choose a Grace loan type to set a grace period'" />
                  </td>

                  <td class="px-2 py-2 text-center">
                    <div class="inline-flex items-center gap-0.5">
                      <input type="number" step="0.01" min="0" max="20" v-model.number="row.spread_rate"
                        class="cell-input w-12 text-center" @focus="$event.target.select()" />
                      <span class="text-slate-400">%</span>
                    </div>
                  </td>

                  <td class="px-2 py-2 text-center">
                    <select v-model="row.installment_interval" class="cell-select">
                      <option value="monthly">Monthly</option>
                      <option value="quarterly">Quarterly</option>
                      <option value="semi_annual">Semi-Annual</option>
                    </select>
                  </td>

                  <td class="px-2 py-2 text-center">
                    <div class="inline-flex items-center gap-0.5" :class="!hasStep(row) ? 'opacity-30' : ''">
                      <input type="number" step="0.1" min="0" max="50" v-model.number="row.step_pct"
                        class="cell-input w-12 text-center" :disabled="!hasStep(row)"
                        @focus="$event.target.select()" />
                      <span class="text-slate-400">%</span>
                    </div>
                  </td>

                  <td class="px-2 py-2 text-center">
                    <select v-model="row.installment_interval_step" class="cell-select"
                      :disabled="!hasStep(row)" :class="!hasStep(row) ? 'opacity-30' : ''">
                      <!-- round 3: as Vero, a step every quarter (not shorter than the installment period) -->
                      <option value="quarterly" :disabled="row.installment_interval === 'semi_annual'">Quarterly</option>
                      <option value="semi_annual">Semi-Annual</option>
                      <option value="annual">Annual</option>
                    </select>
                  </td>

                  <td class="px-2 py-2 text-right">
                    <div class="flex items-center justify-end gap-1.5">
                      <button @click="togglePortfolio(ri)"
                        class="text-xs px-2 py-1 rounded-md transition-all"
                        :style="expandedRow === ri
                          ? 'background:#1e3a5f; border:1px solid #3b82f6; color:#93c5fd;'
                          : 'background:#0f1d2e; border:1px solid #334155; color:#64748b;'">
                        Portfolio ▾
                      </button>
                      <button @click="removeRow(ri)"
                        class="text-xs px-2 py-1 rounded-md"
                        style="background:rgba(239,68,68,0.1); border:1px solid rgba(239,68,68,0.3); color:#f87171;">
                        ✕
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>

            <button @click="addRow"
              class="mt-3 text-xs px-4 py-2 rounded-lg"
              style="background:#0c1525; border:1px dashed #334155; color:#64748b;">
              + Add another row
            </button>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 2 — LEASING LOANS MONTHLY PROJECTION AMOUNTS
             All rows visible, one row per leasing product
        ═══════════════════════════════════════════════════════════════════ -->
        <div id="monthly-projection" class="rounded-xl overflow-hidden"
          style="background:#0C1829; border:1px solid #3b82f6;">

          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Leasing Loans Monthly Projection Amounts
              </p>
              <p class="text-xs text-slate-400 mt-0.5">
                Monthly new loan disbursements (EGP) per product. Numbers format automatically on exit. Use <strong class="text-cyan-400">•••</strong> to repeat across the rest of the year.
              </p>
            </div>
          </div>

          <div class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:1000px;">
              <thead>
                <!-- Header row: month columns + Year Total after each 12 months -->
                <tr style="background:#0c1525;">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold sticky left-0 z-10"
                    style="background:#0c1525; min-width:180px;">Leasing Product</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`h-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold"
                      style="min-width:110px;">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500 font-normal">{{ calMonth(yr, mn).year }}</span>
                    </th>
                    <!-- Year total column -->
                    <th class="text-center px-2 py-2 font-semibold"
                      style="min-width:100px; color:#34d399; background:#0a1f12; border-left:1px solid #1e4060;">
                      {{ yr }}<br><span class="font-normal" style="color:#6ee7b7;">Total</span>
                    </th>
                  </template>
                  <!-- Grand total -->
                  <th class="text-center px-2 py-2 font-semibold"
                    style="min-width:110px; color:#f59e0b; background:#1a1400; border-left:1px solid #3b3000;">
                    Grand<br><span class="font-normal" style="color:#fbbf24;">Total</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <!-- One row per leasing product row -->
                <tr v-for="(row, ri) in rows" :key="row._id"
                  :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">

                  <!-- Row label: number + category + nature + tenor -->
                  <td class="px-2 py-3 text-left font-medium sticky left-0 z-10"
                    style="min-width:180px; max-width:200px; vertical-align:middle;"
                    :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                    <div class="flex items-start gap-2">
                      <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-xs font-bold flex-shrink-0 mt-0.5"
                        style="background:#1e3a5f; color:#60a5fa;">{{ ri + 1 }}</span>
                      <div class="text-xs leading-tight">
                        <p class="text-white font-semibold">{{ row.investing_category }}</p>
                        <p class="text-slate-400">{{ loanNatureLabel(row.loan_nature) }}</p>
                        <p class="text-slate-500">{{ row.tenor_months }}M / {{ row.installment_interval }}</p>
                      </div>
                    </div>
                  </td>

                  <!-- Month cells -->
                  <template v-for="yr in studyYears" :key="yr">
                    <td v-for="{ mn, mni } in monthsOf(yr)" :key="`c-${ri}-${yr}-${mn}`"
                      class="px-1 py-2 text-center align-top">
                      <div class="flex flex-col items-center gap-1">
                        <input
                          type="text"
                          :value="getAmtDisplay(ri, yr, mni)" :disabled="beforeOperation(yr, mni)" :title="beforeOperation(yr, mni) ? beforeOperationTitle(study) : undefined" :class="{ 'opacity-30 cursor-not-allowed': beforeOperation(yr, mni) }"
                          @focus="onAmtFocus($event, ri, yr, mni)"
                          @blur="onAmtBlur($event, ri, yr, mni)"
                          @keydown.enter="$event.target.blur()"
                          class="amt-input"
                          placeholder="0"
                        />
                        <button
                          v-if="!beforeOperation(yr, mni)" @click="repeatInYear(ri, yr, mni)"
                          class="text-cyan-500 hover:text-cyan-300 font-bold"
                          style="font-size:1rem; line-height:1.2;"
                          title="Repeat this value for the rest of the year">
                          •••
                        </button>
                      </div>
                    </td>
                    <!-- Year total cell -->
                    <td class="px-2 py-2 text-center font-mono font-semibold"
                      style="background:#0a1f12; border-left:1px solid #1e4060; color:#34d399; vertical-align:middle;">
                      {{ fmtNum(yearTotal(ri, yr)) }}
                    </td>
                  </template>

                  <!-- Grand total cell -->
                  <td class="px-2 py-2 text-center font-mono font-bold"
                    style="background:#1a1400; border-left:1px solid #3b3000; color:#f59e0b; vertical-align:middle;">
                    {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 3 — ADMINISTRATION FEE RATE & ECL RATE
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">Administration Fee Rate &amp; ECL Rate</p>
              <p class="text-xs text-slate-400 mt-0.5">Applied monthly across all leasing rows. Use <strong class="text-cyan-400">•••</strong> to repeat across the rest of the year.</p>
            </div>
            <button @click="sections.adminFee = !sections.adminFee"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
              {{ sections.adminFee ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.adminFee" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-56">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`ra-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[64px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(gRow, ri) in globalRateRows" :key="ri"
                  :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                  <td class="px-3 py-2 text-slate-300 font-medium">{{ gRow.label }}</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="relative inline-flex items-center">
                        <input type="number" step="0.01" min="0" max="100"
                          v-model.number="globalRates[gRow.key][mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:#1e3a5f; border:1px solid #1e4060; color:#e2e8f0; outline:none;"
                          @focus="$event.target.select()" />
                        <span class="ml-0.5 text-slate-500 text-xs">%</span>
                      </div>
                      <button @click="fillGlobalFrom(gRow.key, mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;"
                        title="Repeat to end of study">•••</button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 4 — LEASING NEW PORTFOLIO FUNDING STRUCTURE
        ═══════════════════════════════════════════════════════════════════ -->
        <div class="rounded-xl overflow-hidden" style="background:#0C1829; border:1px solid rgba(34, 211, 238, 0.5);">
          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">Leasing New Portfolio Funding Structure</p>
              <p class="text-xs text-slate-400 mt-0.5">Equity vs. borrowed funds split for monthly new disbursements. Use <strong class="text-cyan-400">•••</strong> to repeat across the rest of the year.</p>
            </div>
            <button @click="sections.funding = !sections.funding"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
              {{ sections.funding ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.funding" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-56">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rf-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[72px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <!-- Equity Funding Rate % -->
                <tr style="background:#0f1d2e;">
                  <td class="px-3 py-2 text-slate-300 font-medium">Equity Funding Rate (%)</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <div class="relative inline-flex items-center">
                        <input type="number" step="0.1" min="0" max="100"
                          v-model.number="funding.equity_pct[mi]"
                          class="w-12 text-center text-xs rounded px-1 py-1"
                          style="background:#1e3a5f; border:1px solid #1e4060; color:#e2e8f0; outline:none;"
                          @focus="$event.target.select()" />
                        <span class="ml-0.5 text-slate-500 text-xs">%</span>
                      </div>
                      <button @click="fillFundingFrom('equity_pct', mi)"
                        class="text-cyan-500 hover:text-cyan-300 font-bold"
                        style="font-size:0.9rem; line-height:1.2;" title="Repeat to end">•••</button>
                    </div>
                  </td>
                </tr>
                <!-- Equity Funding Value (read-only, auto-calculated) -->
                <tr style="background:#111827;">
                  <td class="px-3 py-2 text-slate-300 font-medium">Equity Funding Value</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-mono text-xs">
                      {{ fmtNum(totalDisbursement(mi) * (funding.equity_pct[mi] || 0) / 100) }}
                    </span>
                  </td>
                </tr>
                <!-- New Loans Funding Rate % — auto-calculated as 100 − Equity % -->
                <tr style="background:#0f1d2e;">
                  <td class="px-3 py-2 text-slate-300 font-medium">
                    New Loans Funding Rate (%)
                    <span class="ml-1 text-xs text-slate-500">(= 100 − Equity %)</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-mono text-xs font-semibold">
                      {{ parseFloat((100 - (funding.equity_pct[mi] || 0)).toFixed(2)) }}%
                    </span>
                  </td>
                </tr>
                <!-- New Loans Funding Value (read-only, auto-calculated) -->
                <tr style="background:#111827;">
                  <td class="px-3 py-2 text-slate-300 font-medium">New Loans Funding Value</td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <span class="text-cyan-400 font-mono text-xs">
                      {{ fmtNum(totalDisbursement(mi) * (100 - (funding.equity_pct[mi] || 0)) / 100) }}
                    </span>
                  </td>
                </tr>
                <!-- Leasing Bank MTL Lending Rate — auto = Net Corridor + Leasing Margin (from GA) -->
                <tr style="background:#0f1d2e;">
                  <td class="px-3 py-2 text-slate-300 font-medium">
                    Leasing Bank MTL Lending Rate (% pa)
                    <span class="ml-1 text-xs text-slate-500">(Net Corridor Rate + Leasing Margin)</span>
                  </td>
                  <td v-for="mi in monthIndexes" :key="mi" class="px-1 py-1 text-center">
                    <div class="flex flex-col items-center gap-0.5">
                      <div class="inline-flex items-center justify-center gap-0.5 rounded px-2 py-1"
                        style="background:#1a1535; border:1px solid #2e2060;">
                        <span class="font-mono text-xs font-semibold" style="color:#a78bfa;">
                          {{ totalLendingRate[mi].toFixed(2) }}
                        </span>
                        <span class="text-slate-500 text-xs">%</span>
                      </div>
                      <div class="text-xs" style="color:#64748b; font-size:0.6rem; white-space:nowrap;">
                        {{ netCorridorRate[mi].toFixed(2) }}% + {{ (parseFloat(props.gaMarginLeasing?.[mi] ?? 0)).toFixed(2) }}%
                      </div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════
             SECTION 5 — LEASING REVENUE PROJECTION BY CATEGORY (Results)
        ═══════════════════════════════════════════════════════════════════ -->
        <div v-if="results.length > 0" class="rounded-xl overflow-hidden"
          style="background:#0C1829; border:1px solid rgba(34, 211, 238, 0.5);">

          <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
            <div>
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400">
                Leasing Revenue Projection By Category
              </p>
              <p class="text-xs text-slate-400 mt-0.5">Aggregated monthly output from LoanEngine calculation.</p>
            </div>
            <button @click="sections.results = !sections.results"
              class="text-xs px-3 py-1.5 rounded-lg"
              style="background:#0c1525; border:1px solid #1e4060; color:#e2e8f0;">
              {{ sections.results ? 'Hide' : 'Show' }}
            </button>
          </div>

          <div v-show="sections.results" class="p-4 overflow-x-auto">
            <table class="w-full text-xs" style="min-width:900px;">
              <thead>
                <tr style="background:#0c1525;">
                  <th class="text-left px-3 py-2 text-cyan-300 font-semibold w-52">Item</th>
                  <template v-for="yr in studyYears" :key="yr">
                    <th v-for="{ mn } in monthsOf(yr)" :key="`rr-${yr}-${mn}`"
                      class="text-center px-1 py-2 text-cyan-300 font-semibold min-w-[68px] text-xs">
                      {{ calMonth(yr, mn).name }}<br><span class="text-slate-500">{{ calMonth(yr, mn).year }}</span>
                    </th>
                  </template>
                  <th class="text-center px-3 py-2 text-cyan-300 font-semibold min-w-[90px]">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(metric, mi) in resultMetrics" :key="mi"
                  :style="mi % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                  <td class="px-3 py-2 text-white font-medium">{{ metric.label }}</td>
                  <td v-for="(result, ri) in results" :key="ri" class="px-1 py-1 text-center">
                    <span class="text-white text-xs font-mono">{{ fmtNum(result[metric.key]) }}</span>
                  </td>
                  <td class="px-3 py-1 text-center">
                    <span class="text-cyan-400 text-xs font-mono font-semibold">
                      {{ fmtNum(results.reduce((s, r) => s + (parseFloat(r[metric.key]) || 0), 0)) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /body -->

      <!-- ══ LOAN REPORT SLIDE PANEL ═════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="reportOpen" class="fixed inset-0 z-50 flex justify-end"
          style="background:rgba(0,0,0,0.65);">

          <!-- Clickable backdrop to close -->
          <div class="absolute inset-0" @click="reportOpen = false"></div>

          <!-- Panel — sits on top of backdrop -->
          <div class="relative h-full flex flex-col" style="width:min(98vw,1280px); background:#0b1120; border-left:2px solid #1e3a5a; z-index:1;">

            <!-- Panel header — always visible, never scrolls -->
            <div class="flex items-center justify-between px-6 py-3 flex-shrink-0"
              style="background:#111827; border-bottom:1px solid #1e3a5a;">
              <div>
                <p class="text-xs text-emerald-400 font-semibold uppercase tracking-widest">Leasing Loan Report</p>
                <p class="text-sm font-bold text-white mt-0.5">All Disbursements — Client Loan &amp; Bank Funding Loan</p>
                <p class="text-xs text-slate-400 mt-0.5">
                  {{ reportLoans.length }} loan(s) · Click a row to expand its full schedule
                </p>
              </div>
              <div class="flex items-center gap-3">
                <!-- Excel Export -->
                <a :href="`/companies/${company.id}/financial-studies/${study.id}/sales/leasing/report/export`"
                  target="_blank"
                  class="flex items-center gap-2 text-xs font-semibold px-4 py-2 rounded-lg"
                  style="background:#14532d; border:1px solid #16a34a; color:#4ade80;">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
                  </svg>
                  Export to Excel
                </a>
                <!-- Close button — always works -->
                <button @click="reportOpen = false"
                  class="flex items-center justify-center w-9 h-9 rounded-lg text-slate-300 hover:text-white hover:bg-slate-700 transition-colors"
                  title="Close report">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                  </svg>
                </button>
              </div>
            </div>

            <!-- Legend -->
            <div class="flex items-center gap-6 px-6 py-2 flex-shrink-0"
              style="background:#0d1520; border-bottom:1px solid #1e3a5a;">
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:#1E3A5F;"></div>
                <span class="text-xs text-slate-400">Client Loan (Full disbursement → Lessee)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 rounded" style="background:#0f3a2a;"></div>
                <span class="text-xs text-slate-400">Bank Loan (Bank → Company)</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full bg-amber-400"></div>
                <span class="text-xs text-slate-400">Grace period</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-2 h-2 rounded-full bg-emerald-400"></div>
                <span class="text-xs text-slate-400">Disbursement</span>
              </div>
            </div>

            <!-- Scrollable table body -->
            <div class="flex-1 overflow-y-auto overflow-x-auto">
              <table class="w-full text-xs" style="min-width:900px; border-collapse:collapse;">
                <thead class="sticky top-0 z-10">
                  <tr style="background:#0c1a2e;">
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold whitespace-nowrap w-8"></th>
                    <th class="text-left px-3 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Category</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Disb. Month</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Tenor</th>
                    <th class="text-center px-2 py-2.5 text-cyan-300 font-semibold whitespace-nowrap">Grace</th>
                    <!-- Full disbursement column -->
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#94a3b8; background:#0c1525;">Full Disbursement</th>
                    <!-- Client columns -->
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#fcd34d; background:#1a1200;">Equity %</th>
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#fcd34d; background:#1a1200;">Client Principal</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#fcd34d; background:#1a1200;">Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#fcd34d; background:#1a1200;">Total Interest</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#fcd34d; background:#1a1200;">Total Paid</th>
                    <!-- Bank columns -->
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#6ee7b7; background:#0d1e16;">Bank %</th>
                    <th class="text-right px-3 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#6ee7b7; background:#0d1e16;">Bank Principal</th>
                    <th class="text-center px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#6ee7b7; background:#0d1e16;">Rate %</th>
                    <th class="text-right px-2 py-2.5 font-semibold whitespace-nowrap"
                      style="color:#6ee7b7; background:#0d1e16;">Bank Interest</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="(loan, li) in reportLoans" :key="li">

                    <!-- ── Summary Row (clickable to expand) ── -->
                    <tr @click="toggleReportRow(li)"
                      class="cursor-pointer transition-colors"
                      :style="expandedReportRows.has(li)
                        ? 'background:#0f2240; border-left:3px solid #3b82f6;'
                        : (li % 2 === 0 ? 'background:#0f1a2e;' : 'background:#0b1520;')"
                      style="border-bottom:1px solid #1e3a5a;">

                      <!-- Expand toggle -->
                      <td class="px-3 py-2 text-center text-slate-400">
                        <svg class="w-3.5 h-3.5 inline transition-transform duration-200"
                          :style="expandedReportRows.has(li) ? 'transform:rotate(90deg)' : ''"
                          fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                      </td>

                      <td class="px-3 py-2 font-medium text-white whitespace-nowrap">{{ loan.investing_category }}</td>
                      <td class="px-2 py-2 text-center text-slate-300 whitespace-nowrap">{{ loan.disb_month_label }}</td>
                      <td class="px-2 py-2 text-center text-slate-400">{{ loan.tenor_months }}m</td>
                      <td class="px-2 py-2 text-center text-slate-400">{{ loan.grace_months > 0 ? loan.grace_months + 'm' : '—' }}</td>

                      <!-- Full disbursement -->
                      <td class="px-3 py-2 text-right font-mono text-slate-300 whitespace-nowrap"
                        style="background:rgba(15,25,40,0.5);">
                        {{ fmtNum(loan.full_disbursement) }}
                      </td>
                      <!-- Equity -->
                      <td class="px-2 py-2 text-center font-mono whitespace-nowrap"
                        style="background:rgba(26,18,0,0.5); color:#fcd34d;">
                        {{ loan.equity_pct?.toFixed(0) }}%
                      </td>
                      <td class="px-3 py-2 text-right font-mono whitespace-nowrap"
                        style="background:rgba(26,18,0,0.5); color:#fde68a;">
                        {{ fmtNum(loan.client_principal) }}
                      </td>
                      <td class="px-2 py-2 text-center font-mono whitespace-nowrap"
                        style="background:rgba(26,18,0,0.5);">
                        <span style="color:#fcd34d;">{{ loan.client_rate_pct?.toFixed(2) }}%</span>
                        <span class="text-slate-500 ml-1 text-xs">({{ loan.client_cbe_pct?.toFixed(2) }}+{{ loan.client_spread_pct?.toFixed(2) }})</span>
                      </td>
                      <td class="px-2 py-2 text-right font-mono whitespace-nowrap"
                        style="background:rgba(26,18,0,0.5); color:#fde68a;">
                        {{ fmtNum(loan.client_summary?.total_interest) }}
                      </td>
                      <td class="px-2 py-2 text-right font-mono whitespace-nowrap"
                        style="background:rgba(26,18,0,0.5); color:#fde68a;">
                        {{ fmtNum(loan.client_summary?.total_paid) }}
                      </td>
                      <!-- Bank -->
                      <td class="px-2 py-2 text-center text-emerald-400 font-mono whitespace-nowrap"
                        style="background:rgba(26,48,32,0.4);">
                        {{ loan.bank_loans_pct?.toFixed(0) }}%
                      </td>
                      <td class="px-3 py-2 text-right font-mono text-emerald-200 whitespace-nowrap"
                        style="background:rgba(26,48,32,0.4);">
                        {{ fmtNum(loan.bank_principal) }}
                      </td>
                      <td class="px-2 py-2 text-center font-mono whitespace-nowrap"
                        style="background:rgba(26,48,32,0.4);">
                        <span class="text-emerald-300">{{ loan.bank_rate_pct?.toFixed(2) }}%</span>
                        <span class="text-slate-500 ml-1 text-xs">(CBE+{{ loan.bank_margin_pct?.toFixed(2) }})</span>
                      </td>
                      <td class="px-2 py-2 text-right font-mono text-emerald-200 whitespace-nowrap"
                        style="background:rgba(26,48,32,0.4);">
                        {{ fmtNum(loan.bank_summary?.total_interest) }}
                      </td>
                    </tr>

                    <!-- ── Expanded: Side-by-Side Schedules ── -->
                    <tr v-if="expandedReportRows.has(li)"
                      style="background:#070e1a; border-bottom:2px solid #1e3a5a;">
                      <td colspan="16" class="p-0">
                        <div class="overflow-x-auto">
                          <table class="w-full text-xs" style="min-width:1100px; border-collapse:collapse;">

                            <!-- Sub-header: Client -->
                            <thead>
                              <tr>
                                <td colspan="7" class="px-3 py-1.5 font-semibold text-blue-300 text-xs uppercase tracking-wider"
                                  style="background:#0d1e38; border-bottom:1px solid #1e3a5a;">
                                  🏢 CLIENT LOAN (Full Disbursement → Lessee) — {{ fmtNum(loan.client_principal) }} {{ reportData?.currency }} @ {{ loan.client_rate_pct?.toFixed(2) }}%
                                  (CBE {{ loan.client_cbe_pct?.toFixed(2) }}% + Spread {{ loan.client_spread_pct?.toFixed(2) }}%)
                                </td>
                                <td class="px-2 py-1.5" style="background:#050a12; width:24px;"></td>
                                <td colspan="7" class="px-3 py-1.5 font-semibold text-emerald-300 text-xs uppercase tracking-wider"
                                  style="background:#0d1e16; border-bottom:1px solid #1e3a5a;">
                                  🏦 BANK LOAN — {{ fmtNum(loan.bank_principal) }} {{ reportData?.currency }} @ {{ loan.bank_rate_pct?.toFixed(2) }}%
                                  (Net CBE {{ loan.client_cbe_pct?.toFixed(2) }}% + MTLs Margin {{ loan.bank_margin_pct?.toFixed(2) }}%)
                                  · {{ loan.bank_loans_pct?.toFixed(0) }}% of disbursement
                                </td>
                              </tr>
                              <tr style="background:#0c1a2e;">
                                <!-- Client columns -->
                                <th class="px-2 py-1.5 text-left text-slate-400 font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-slate-400 font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-slate-400 font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right text-blue-300 font-medium">Interest</th>
                                <th class="px-2 py-1.5 text-right text-cyan-300 font-medium">Principal</th>
                                <th class="px-2 py-1.5 text-right text-slate-400 font-medium">Installment</th>
                                <th class="px-2 py-1.5 text-right text-slate-400 font-medium">Closing Bal</th>
                                <!-- Gap -->
                                <th style="background:#050a12; width:24px;"></th>
                                <!-- Bank columns -->
                                <th class="px-2 py-1.5 text-left text-slate-400 font-medium w-16">Period</th>
                                <th class="px-2 py-1.5 text-center text-slate-400 font-medium w-24">Date</th>
                                <th class="px-2 py-1.5 text-right text-slate-400 font-medium">Opening Bal</th>
                                <th class="px-2 py-1.5 text-right text-emerald-300 font-medium">Interest</th>
                                <th class="px-2 py-1.5 text-right text-cyan-300 font-medium">Principal</th>
                                <th class="px-2 py-1.5 text-right text-slate-400 font-medium">Installment</th>
                                <th class="px-2 py-1.5 text-right text-slate-400 font-medium">Closing Bal</th>
                              </tr>
                            </thead>

                            <tbody>
                              <tr v-for="(_, si) in Array(Math.max(loan.client_schedule?.length ?? 0, loan.bank_schedule?.length ?? 0))" :key="si"
                                :style="scheduleRowStyle(loan, si)">

                                <!-- Client row -->
                                <template v-if="loan.client_schedule?.[si]">
                                  <td class="px-2 py-1 font-mono" :style="schedCellStyle(loan.client_schedule[si], 'client')">
                                    {{ loan.client_schedule[si].period ?? 'D' }}
                                  </td>
                                  <td class="px-2 py-1 text-center font-mono text-slate-400"
                                    style="background:rgba(13,30,56,0.4);">
                                    {{ (loan.client_schedule[si].date ?? loan.client_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono text-slate-300"
                                    style="background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono font-semibold"
                                    style="color:#93c5fd; background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].monthly_interest ?? loan.client_schedule[si].interest ?? loan.client_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono"
                                    style="color:#67e8f9; background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].principal) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono text-slate-300"
                                    style="background:rgba(13,30,56,0.4);">
                                    {{ fmtNum(loan.client_schedule[si].installment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono"
                                    :style="(loan.client_schedule[si].closing_balance ?? 0) < 1
                                      ? 'color:#4ade80; background:rgba(13,30,56,0.4);'
                                      : 'color:#e2e8f0; background:rgba(13,30,56,0.4);'">
                                    {{ fmtNum(loan.client_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="7" style="background:rgba(13,30,56,0.2);"></td>
                                </template>

                                <!-- Gap column -->
                                <td style="background:#050a12;"></td>

                                <!-- Bank row -->
                                <template v-if="loan.bank_schedule?.[si]">
                                  <td class="px-2 py-1 font-mono" :style="schedCellStyle(loan.bank_schedule[si], 'bank')">
                                    {{ loan.bank_schedule[si].period ?? 'D' }}
                                  </td>
                                  <td class="px-2 py-1 text-center font-mono text-slate-400"
                                    style="background:rgba(13,30,32,0.4);">
                                    {{ (loan.bank_schedule[si].date ?? loan.bank_schedule[si].period_end ?? '').slice(0,7) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono text-slate-300"
                                    style="background:rgba(13,30,32,0.4);">
                                    {{ fmtNum(loan.bank_schedule[si].opening_balance) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono font-semibold"
                                    style="color:#6ee7b7; background:rgba(13,30,32,0.4);">
                                    {{ fmtNum(loan.bank_schedule[si].monthly_interest ?? loan.bank_schedule[si].interest ?? loan.bank_schedule[si].interest_payment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono"
                                    style="color:#67e8f9; background:rgba(13,30,32,0.4);">
                                    {{ fmtNum(loan.bank_schedule[si].principal) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono text-slate-300"
                                    style="background:rgba(13,30,32,0.4);">
                                    {{ fmtNum(loan.bank_schedule[si].installment) }}
                                  </td>
                                  <td class="px-2 py-1 text-right font-mono"
                                    :style="(loan.bank_schedule[si].closing_balance ?? 0) < 1
                                      ? 'color:#4ade80; background:rgba(13,30,32,0.4);'
                                      : 'color:#e2e8f0; background:rgba(13,30,32,0.4);'">
                                    {{ fmtNum(loan.bank_schedule[si].closing_balance) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td colspan="7" style="background:rgba(13,30,32,0.2);"></td>
                                </template>

                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </td>
                    </tr>

                  </template>

                  <!-- Empty state -->
                  <tr v-if="reportLoans.length === 0">
                    <td colspan="17" class="px-6 py-12 text-center text-slate-500">
                      No disbursements found. Please save and calculate first.
                    </td>
                  </tr>
                </tbody>
              </table>
          </div><!-- /scrollable -->

          </div><!-- /panel -->
        </div><!-- /transition outer -->
      </transition>

      <!-- ══ WRITE-UP SLIDE PANEL ══════════════════════════════════════════════ -->
      <transition name="slide">
        <div v-if="writeupOpen" class="fixed inset-0 z-50 flex justify-end"
          style="background:rgba(0,0,0,0.5);" @click.self="writeupOpen = false">
          <div class="h-full w-full max-w-lg flex flex-col" style="background:#0C1829; border-left:1px solid #334155;">

            <div class="flex items-center justify-between px-6 py-4" style="border-bottom:1px solid #334155;">
              <div>
                <p class="text-xs text-blue-400 font-semibold uppercase tracking-widest">Write-up</p>
                <p class="text-sm font-bold text-white mt-0.5">Leasing Sales Projection</p>
              </div>
              <button @click="writeupOpen = false" class="text-slate-400 hover:text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
              </button>
            </div>

            <div class="px-6 pt-5 pb-3 overflow-y-auto flex-1">
              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400 mb-3">Loan Rows Summary</p>
              <table class="w-full text-xs mb-5">
                <thead>
                  <tr style="background:#0c1525;">
                    <th class="text-left px-3 py-2 text-cyan-300">Row</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Tenor</th>
                    <th class="text-center px-2 py-2 text-cyan-300">Spread</th>
                    <th class="text-right px-3 py-2 text-cyan-300">Total Portfolio</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, ri) in rows" :key="ri"
                    :style="ri % 2 === 0 ? 'background:#0f1d2e;' : 'background:#111827;'">
                    <td class="px-3 py-2 text-white">{{ row.investing_category }}</td>
                    <td class="px-2 py-2 text-center text-slate-300">{{ row.tenor_months }}m</td>
                    <td class="px-2 py-2 text-center text-slate-300">{{ row.spread_rate }}%</td>
                    <td class="px-3 py-2 text-right text-cyan-400 font-semibold">
                      {{ fmtNum(row.monthly_amounts.reduce((s, v) => s + (v || 0), 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>

              <div v-if="results.length > 0" class="mb-5">
                <p class="text-xs font-semibold uppercase tracking-widest text-blue-400 mb-3">Key Totals</p>
                <div class="grid grid-cols-2 gap-3">
                  <div v-for="m in resultMetrics" :key="m.key"
                    class="rounded-lg p-3" style="background:#0c1525; border:1px solid #1e4060;">
                    <p class="text-xs text-slate-400 mb-1">{{ m.label }}</p>
                    <p class="text-sm font-bold text-white">
                      {{ fmtNum(aggregateMetric(m)) }}
                    </p>
                  </div>
                </div>
              </div>

              <p class="text-xs font-semibold uppercase tracking-widest text-blue-400 mb-2">Narrative Notes</p>
              <textarea v-model="writeupText" rows="8"
                placeholder="Add commentary about assumptions, concentrations, and expected performance…"
                class="w-full rounded-lg px-3 py-2 text-sm resize-y"
                style="background:#0c1525; border:1px solid #334155; color:#e2e8f0; outline:none;">
              </textarea>
            </div>

            <div class="px-6 py-4" style="border-top:1px solid #334155;">
              <button @click="writeupOpen = false"
                class="w-full text-white text-sm font-semibold py-2 rounded-lg"
                style="background:#1d4ed8;">Done</button>
            </div>
          </div>
        </div>
      </transition>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import StudyNav from '@/Components/Study/StudyNav.vue'
import { nextStepAfter } from '@/Utils/streamOrder.js'
import { restoreSeries, restoreMonthlyAmounts } from '@/Utils/restoreSeries.js'
import { studyMonthAt, operationStartIndex, beforeOperationTitle, studyTotalMonths, studyCalendarYears, studyMonthIndex, studyMonthsOfYear } from '@/Utils/studyCalendar.js'

// ── Props ─────────────────────────────────────────────────────────────────────
const props = defineProps({
  company:          Object,
  study:            Object,
  revenueStreams:   Array,
  sectionStatuses:  Object,
  savedRows:        Array,
  savedResults:     Array,
  gaMarginLeasing:  Array,
  cbeCorridor:      Array,
  cbeChanges:       Array,
})

// ── Flash ─────────────────────────────────────────────────────────────────────
const flash = ref(null)
function showFlash(message, type = 'success') {
  flash.value = { message, type }
  setTimeout(() => { flash.value = null }, 5000)
}

// ── Status badge ──────────────────────────────────────────────────────────────
const statusBadgeClass = computed(() => {
  const s = props.sectionStatuses?.leasing
  if (!s)                                        return 'bg-slate-700 text-slate-400'
  if (s.is_calculated && !s.needs_recalculation) return 'bg-emerald-900 text-emerald-300'
  if (s.needs_recalculation)                     return 'bg-amber-900 text-amber-300'
  if (s.is_saved)                                return 'bg-blue-900 text-blue-300'
  return 'bg-slate-700 text-slate-400'
})
const statusLabel = computed(() => {
  const s = props.sectionStatuses?.leasing
  if (!s)                                        return 'Not Started'
  if (s.is_calculated && !s.needs_recalculation) return '● Calculated'
  if (s.needs_recalculation)                     return '● Stale – Recalculate'
  if (s.is_saved)                                return '● Saved'
  return '● Not Started'
})

// ── Constants ─────────────────────────────────────────────────────────────────
const investingCategories = [
  'Real Estate', 'Commercial Vehicles', 'Urban Vehicles',
  'Equipment', 'Medical Equipment', 'Manufacturing', 'Agriculture', 'Other',
]
const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']

function loanNatureLabel(v) {
  const map = {
    fixed_at_end:       'Fixed Annuity (End)',
    fixed_at_beginning: 'Fixed Annuity (Begin)',
    variable:           'Variable',
    bullet:             'Bullet',
  }
  return map[v] ?? v
}

// ── Study calendar ────────────────────────────────────────────────────────────
const totalMonths = computed(() => studyTotalMonths(props.study))
// Study months (round 3, as Vero): the study ends in December of its last year and the grids run in calendar years
// (resources/js/Utils/studyCalendar.js); a January study is as before.
const studyYears = computed(() => studyCalendarYears(props.study))
// a month header cell: month `mn` of calendar year `yr` (the grids run in calendar years, round 3)
function calMonth(yr, mn) {
  return { name: mn, year: yr }   // the grids run in calendar years (round 3)
}
// Array of indexes — Vue 3 cannot v-for over a plain number
const monthIndexes = computed(() =>
  Array.from({ length: totalMonths.value }, (_, i) => i)
)

// ── Section toggles ───────────────────────────────────────────────────────────
const sections = reactive({ adminFee: true, funding: true, results: true })

// ── Global rates ──────────────────────────────────────────────────────────────
const globalRateRows = [
  { key: 'admin_fee', label: 'Administration Fee Rate (% pa)' },
  { key: 'ecl_rate',  label: 'Expected Credit Loss Rate (% pa)' },
]
const globalRates = reactive({
  admin_fee: Array.from({ length: totalMonths.value }, () => 1),
  ecl_rate:  Array.from({ length: totalMonths.value }, () => 1),
})
function fillGlobalFrom(key, fromIdx) {
  const val = globalRates[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) globalRates[key][i] = val
}

// ── Funding structure ─────────────────────────────────────────────────────────
const funding = reactive({
  equity_pct: Array.from({ length: totalMonths.value }, () => 20),
  loans_pct:  Array.from({ length: totalMonths.value }, () => 80),   // kept for save payload; always = 100 - equity_pct
  loans_rate: Array.from({ length: totalMonths.value }, () => 0),    // seeded by totalLendingRate watcher
})
function fillFundingFrom(key, fromIdx) {
  const val = funding[key][fromIdx]
  for (let i = fromIdx + 1; i < totalMonths.value; i++) {
    funding[key][i] = val
  }
}
// Keep loans_pct in sync whenever equity_pct changes (reactive watcher)
watch(
  () => [...funding.equity_pct],
  (newVals) => {
    newVals.forEach((eq, i) => {
      funding.loans_pct[i] = parseFloat((100 - (eq || 0)).toFixed(2))
    })
  },
  { deep: false }
)

// ── Corridor-derived rate arrays (read-only display) ─────────────────────────
// Net corridor rate per month = cbeCorridor[mi] + cbeChanges[mi]
const netCorridorRate = computed(() =>
  monthIndexes.value.map(mi =>
    (parseFloat(props.cbeCorridor?.[mi] ?? 22) + parseFloat(props.cbeChanges?.[mi] ?? 0))
  )
)

// Total bank MTL lending rate = Net Corridor + Leasing Margin from GA
const totalLendingRate = computed(() =>
  monthIndexes.value.map(mi =>
    netCorridorRate.value[mi] + parseFloat(props.gaMarginLeasing?.[mi] ?? 0)
  )
)

// Keep funding.loans_rate in sync with totalLendingRate
watch(
  totalLendingRate,
  (rates) => {
    for (let i = 0; i < totalMonths.value; i++) {
      funding.loans_rate[i] = parseFloat((rates[i] ?? 22).toFixed(4))
    }
  },
  { immediate: true }
)

function totalDisbursement(mi) {
  return rows.value.reduce((s, r) => s + (r.monthly_amounts[mi] || 0), 0)
}

// ── Rows ──────────────────────────────────────────────────────────────────────
let _uid = 1
function blankRow() {
  return {
    _id:                        _uid++,
    investing_category:         'Real Estate',
    loan_nature:                'fixed_at_end',
    loan_type:                  'normal',
    installment_interval:       'monthly',
    tenor_months:               60,
    grace_months:               0,
    spread_rate:                2,
    disbursement_month:         null,
    installment_interval_step:  'annual',
    step_pct:                   5,
    monthly_amounts:            Array.from({ length: totalMonths.value }, () => 0),
    admin_fee_monthly:          [...globalRates.admin_fee],
    ecl_rate_monthly:           [...globalRates.ecl_rate],
  }
}

function restoreRow(r) {
  // Saved values are kept even when the study's length changed (resources/js/Utils/restoreSeries.js);
  // old studies saved one total per year, spread evenly over its months.
  const monthly = restoreMonthlyAmounts(r.portfolio_by_year, totalMonths.value)

  // Restore funding structure — fall back to defaults if not saved yet
  const equityPct = restoreSeries(r.funding_equity_pct, totalMonths.value, 20)
  // loans_pct is always the complement of equity_pct — never stored independently
  const loansPct = equityPct.map(eq => parseFloat((100 - eq).toFixed(2)))
  const loansRate = Array.isArray(r.funding_loans_rate) && r.funding_loans_rate.length
    ? restoreSeries(r.funding_loans_rate, totalMonths.value, 2)
    : Array.from({ length: totalMonths.value }, (_, i) => parseFloat(props.gaMarginLeasing?.[i] ?? 2) || 2)

  // Restore funding reactive from the first saved row
  if (r === props.savedRows?.[0]) {
    funding.equity_pct.splice(0, totalMonths.value, ...equityPct)
    funding.loans_pct.splice(0, totalMonths.value, ...loansPct)
    funding.loans_rate.splice(0, totalMonths.value, ...loansRate)
  }

  return {
    ...r,
    _id:               _uid++,
    monthly_amounts:   monthly,
    admin_fee_monthly: Array.isArray(r.admin_fee_monthly) ? restoreSeries(r.admin_fee_monthly, totalMonths.value, 1) : [...globalRates.admin_fee],
    ecl_rate_monthly:  Array.isArray(r.ecl_rate_monthly)  ? restoreSeries(r.ecl_rate_monthly, totalMonths.value, 1)  : [...globalRates.ecl_rate],
    funding_equity_pct: equityPct,
    funding_loans_pct:  loansPct,
  }
}

const rows = ref(
  props.savedRows?.length
    ? props.savedRows.map(restoreRow)
    : [blankRow()]
)

if (props.savedRows?.length && props.savedRows[0].admin_fee_monthly?.length) {
  globalRates.admin_fee = restoreSeries(props.savedRows[0].admin_fee_monthly, totalMonths.value, 1)
  globalRates.ecl_rate  = props.savedRows[0].ecl_rate_monthly ? restoreSeries(props.savedRows[0].ecl_rate_monthly, totalMonths.value, 1) : globalRates.ecl_rate
}

function addRow()     { rows.value.push(blankRow()) }
function removeRow(i) { rows.value.splice(i, 1) }
function hasStep(row) {
  return ['step_up','step_down','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(row.loan_type)
}
// Only the Grace loan types have a grace period (LoanEngine::takesGrace on the server, which refuses the others).
function hasGrace(row) {
  return ['grace_no_cap','grace_cap','step_up_grace','step_down_grace','step_up_grace_no_cap','step_down_grace_no_cap'].includes(row.loan_type)
}
function onLoanTypeChange(row) {
  if (!hasGrace(row)) row.grace_months = 0
}

// ── Portfolio button — scrolls to the monthly amounts section ─────────────────
const expandedRow = ref(0)  // kept for button highlight only
function togglePortfolio(ri) {
  expandedRow.value = ri
  // Scroll smoothly to the monthly projection section
  document.getElementById('monthly-projection')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

// ── Monthly amount helpers ────────────────────────────────────────────────────
// Round 2 (as Vero, whose pages show the operation months only): nothing is lent before the operation start, so those
// months are locked here, sent as 0, and refused by the server (App\Support\OperationStart)
const operationStart = computed(() => operationStartIndex(props.study))
function beforeOperation(yr, mni) { return flatIdx(yr, mni) < operationStart.value }
function withoutMonthsBeforeOperation(list) { return (list ?? []).map((v, k) => (k < operationStart.value ? 0 : v)) }
function flatIdx(yr, mni) {
  return studyMonthIndex(props.study, yr, mni)
}
// the months of calendar year `yr` inside the study, [{ mn, mni, index }]
function monthsOf(yr) { return studyMonthsOfYear(props.study, yr) }
function getAmt(ri, yr, mni) {
  return rows.value[ri].monthly_amounts[flatIdx(yr, mni)] || 0
}
function setAmt(ri, yr, mni, rawVal) {
  const cleaned = String(rawVal).replace(/,/g, '').trim()
  rows.value[ri].monthly_amounts[flatIdx(yr, mni)] = parseFloat(cleaned) || 0
}
function repeatInYear(ri, yr, mni) {
  const val = getAmt(ri, yr, mni)
  for (const { mni: m, index } of monthsOf(yr)) if (m >= mni) rows.value[ri].monthly_amounts[index] = val
}
function yearTotal(ri, yr) {
  let sum = 0
  for (const { index } of monthsOf(yr)) sum += rows.value[ri].monthly_amounts[index] || 0
  return sum
}

// Display formatted (with commas) when not focused
function getAmtDisplay(ri, yr, mni) {
  const v = getAmt(ri, yr, mni)
  if (v === 0) return ''
  return v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}
// On focus: show raw number so user can type/edit freely
function onAmtFocus(event, ri, yr, mni) {
  const v = getAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : String(v)
  event.target.select()
}
// On blur: parse, store, reformat display
function onAmtBlur(event, ri, yr, mni) {
  setAmt(ri, yr, mni, event.target.value)
  const v = getAmt(ri, yr, mni)
  event.target.value = v === 0 ? '' : v.toLocaleString('en-US', { maximumFractionDigits: 0 })
}

// ── Results ───────────────────────────────────────────────────────────────────
const results = ref(props.savedResults ?? [])
const resultMetrics = [
  { key: 'new_disbursements',     label: 'New Disbursements',     agg: 'sum' },
  { key: 'outstanding_portfolio', label: 'Outstanding Portfolio', agg: 'last' },
  { key: 'interest_income',       label: 'Interest Income',       agg: 'sum' },
  { key: 'admin_fee_income',      label: 'Admin Fee Income',      agg: 'sum' },
  { key: 'ecl_provision',         label: 'ECL Provision (Gross)', agg: 'sumPositive' },
  { key: 'principal_collected',   label: 'Principal Collected',   agg: 'sum' },
  { key: 'active_contracts',      label: 'Peak Active Contracts', agg: 'max' },
]

/** Aggregate results array per metric agg rule */
function aggregateMetric(m) {
  if (!results.value.length) return 0
  const vals = results.value.map(r => parseFloat(r[m.key]) || 0)
  if (m.agg === 'sum')         return vals.reduce((s, v) => s + v, 0)
  if (m.agg === 'sumPositive') return vals.reduce((s, v) => s + Math.max(0, v), 0)
  if (m.agg === 'last')        return vals[vals.length - 1] ?? 0
  if (m.agg === 'max')         return Math.max(...vals)
  return vals.reduce((s, v) => s + v, 0)
}

// ── Format helpers ────────────────────────────────────────────────────────────
function fmtNum(v) {
  const n = parseFloat(v) || 0
  if (n === 0) return '—'
  return n.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

// ── Loan Report ───────────────────────────────────────────────────────────────
const reportOpen    = ref(false)
const reportLoading = ref(false)
const reportData    = ref(null)
const reportLoans   = computed(() => reportData.value?.loans ?? [])
const expandedReportRows = ref(new Set())

async function openLoanReport() {
  reportLoading.value = true
  try {
    const url = `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing/report`
    // IMPORTANT: Do NOT send X-Requested-With or X-Inertia headers.
    // Those headers cause Inertia's middleware to intercept and wrap the response
    // in its own format, destroying our JSON. A plain GET with Accept:application/json
    // is enough for Laravel to return raw JSON.
    const res = await fetch(url, {
      method: 'GET',
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin',
    })
    if (!res.ok) {
      const errText = await res.text()
      throw new Error(`Server error ${res.status}: ${errText.slice(0, 300)}`)
    }
    const contentType = res.headers.get('content-type') ?? ''
    if (!contentType.includes('application/json')) {
      const text = await res.text()
      throw new Error('Server did not return JSON. Got: ' + text.slice(0, 150))
    }
    const json = await res.json()
    if (json.error) throw new Error(json.error)
    if (!json.loans?.length) {
      showFlash('No disbursements found in saved rows. Enter monthly amounts, Save, then Calculate first.', 'error')
      return
    }
    reportData.value = json
    expandedReportRows.value = new Set()
    reportOpen.value = true
  } catch (e) {
    showFlash('Loan Report error: ' + e.message, 'error')
  } finally {
    reportLoading.value = false
  }
}

function toggleReportRow(li) {
  const s = new Set(expandedReportRows.value)
  if (s.has(li)) s.delete(li)
  else s.add(li)
  expandedReportRows.value = s
}

function scheduleRowStyle(loan, si) {
  const c = loan.client_schedule?.[si]
  const b = loan.bank_schedule?.[si]
  const type = c?.type ?? b?.type ?? ''
  const rowType = c?.row_type ?? b?.row_type ?? ''
  if (type === 'disbursement') return 'background:#0a1f0a; border-bottom:1px solid #1e3a5a;'
  if (type === 'grace' || rowType === 'grace') return 'background:#1a180a; border-bottom:1px solid #1e3a5a;'
  if (c?.is_adjusted || b?.is_adjusted) return 'background:#0a1f14; border-bottom:1px solid #1e3a5a;'
  return si % 2 === 0
    ? 'background:#0b1323; border-bottom:1px solid #0f2040;'
    : 'background:#08101c; border-bottom:1px solid #0f2040;'
}

function schedCellStyle(row, side) {
  const type = row?.type ?? ''
  if (type === 'disbursement') return side === 'client'
    ? 'color:#4ade80; font-weight:600; background:rgba(13,30,56,0.4);'
    : 'color:#4ade80; font-weight:600; background:rgba(13,30,32,0.4);'
  if (type === 'grace' || row?.row_type === 'grace') return side === 'client'
    ? 'color:#fbbf24; background:rgba(13,30,56,0.4);'
    : 'color:#fbbf24; background:rgba(13,30,32,0.4);'
  return side === 'client'
    ? 'color:#94a3b8; background:rgba(13,30,56,0.4);'
    : 'color:#94a3b8; background:rgba(13,30,32,0.4);'
}


const writeupOpen = ref(false)
const writeupText  = ref('')

// ── Save ──────────────────────────────────────────────────────────────────────

// Route map — same canonical order as StudyNav's allStreams.
// We look up label + route from revenueStreams which is ALREADY the company's
// filtered & ordered list of active streams (from json_decode($study->products)).
// Where Save & Next leads: the next stream in business order, then Manpower.
// (One shared rule for every stream screen: resources/js/Utils/streamOrder.js)
const nextStream = computed(() => nextStepAfter(props.revenueStreams, 'leasing', props.company.id, props.study.id))

const saving = ref(false)
function saveRows() {
  saving.value = true
  rows.value.forEach(r => {
    r.admin_fee_monthly = [...globalRates.admin_fee]
    r.ecl_rate_monthly  = [...globalRates.ecl_rate]
  })

  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing`,
    {
      rows: rows.value.map(r => ({
        investing_category:        r.investing_category,
        loan_nature:               r.loan_nature,
        loan_type:                 r.loan_type,
        installment_interval:      r.installment_interval,
        tenor_months:              r.tenor_months,
        grace_months:              hasGrace(r) ? r.grace_months : 0,   // a grace saved on a normal or step row is dropped
        spread_rate:               r.spread_rate,
        disbursement_month:        r.disbursement_month,
        installment_interval_step: r.installment_interval_step,
        step_pct:                  r.step_pct,
        // flat monthly array stored in portfolio_by_year column
        portfolio_by_year: withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0
        admin_fee_monthly:         r.admin_fee_monthly,
        ecl_rate_monthly:          r.ecl_rate_monthly,
        funding_equity_pct:        [...funding.equity_pct],
        funding_loans_pct:         [...funding.loans_pct],
        funding_loans_rate:        [...funding.loans_rate],
      })),
    },
    {
      preserveScroll: true,
      onSuccess: () => { saving.value = false; showFlash('Rows saved successfully.') },
      onError:   () => { saving.value = false; showFlash('Save failed. Please try again.', 'error') },
      onFinish:  () => { saving.value = false },
    }
  )
}

// ── Save & Next ───────────────────────────────────────────────────────────────
const savingAndNext = ref(false)
function saveAndNext() {
  if (!nextStream.value) return
  savingAndNext.value = true

  rows.value.forEach(r => {
    r.admin_fee_monthly = [...globalRates.admin_fee]
    r.ecl_rate_monthly  = [...globalRates.ecl_rate]
  })

  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing`,
    {
      rows: rows.value.map(r => ({
        investing_category:        r.investing_category,
        loan_nature:               r.loan_nature,
        loan_type:                 r.loan_type,
        installment_interval:      r.installment_interval,
        tenor_months:              r.tenor_months,
        grace_months:              hasGrace(r) ? r.grace_months : 0,   // a grace saved on a normal or step row is dropped
        spread_rate:               r.spread_rate,
        disbursement_month:        r.disbursement_month,
        installment_interval_step: r.installment_interval_step,
        step_pct:                  r.step_pct,
        portfolio_by_year: withoutMonthsBeforeOperation(r.monthly_amounts),   // the months before the operation start are 0
        admin_fee_monthly:         r.admin_fee_monthly,
        ecl_rate_monthly:          r.ecl_rate_monthly,
        funding_equity_pct:        [...funding.equity_pct],
        funding_loans_pct:         [...funding.loans_pct],
        funding_loans_rate:        [...funding.loans_rate],
      })),
    },
    {
      preserveScroll: true,
      onSuccess: () => {
        savingAndNext.value = false
        router.visit(nextStream.value.url)
      },
      onError: () => {
        savingAndNext.value = false
        showFlash('Save failed — please try again.', 'error')
      },
      onFinish: () => { savingAndNext.value = false },
    }
  )
}

// ── Calculate ─────────────────────────────────────────────────────────────────
const calculating = ref(false)
function calculate() {
  calculating.value = true
  router.post(
    `/companies/${props.company.id}/financial-studies/${props.study.id}/sales/leasing/calculate`,
    {},
    {
      // preserveScroll MUST be false — otherwise Inertia doesn't re-render the page
      // and savedResults never comes back from leasingIndex. The controller does
      // return back() which redirects to leasingIndex, which returns savedResults.
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => {
        calculating.value = false
        showFlash('Leasing projection calculated successfully.')
      },
      onError: () => {
        calculating.value = false
        showFlash('Calculation failed. Save rows first, then try again.', 'error')
      },
      onFinish: () => { calculating.value = false },
    }
  )
}
</script>

<style scoped>
.cell-select {
  background: #1e3a5f;
  border: 1px solid #1e4060;
  color: #e2e8f0;
  border-radius: 6px;
  padding: 3px 6px;
  font-size: 0.7rem;
  outline: none;
  cursor: pointer;
}
.cell-select:focus    { border-color: #3b82f6; }
.cell-select:disabled { opacity: 0.35; cursor: not-allowed; }

.cell-input {
  background: #1e3a5f;
  border: 1px solid #1e4060;
  color: #e2e8f0;
  border-radius: 6px;
  padding: 3px 6px;
  font-size: 0.7rem;
  outline: none;
}
.cell-input:focus    { border-color: #3b82f6; }
.cell-input:disabled { opacity: 0.35; cursor: not-allowed; }

/* Monthly amount input — expands on focus so full number is visible */
.amt-input {
  background: #1e3a5f;
  border: 1px solid #1e4060;
  color: #e2e8f0;
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 0.72rem;
  outline: none;
  text-align: right;
  width: 88px;
  transition: width 0.15s ease, border-color 0.15s ease;
  -moz-appearance: textfield;
}
.amt-input:focus {
  border-color: #3b82f6;
  width: 130px;
}
.amt-input::placeholder { color: #475569; }
.amt-input::-webkit-outer-spin-button,
.amt-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

.slide-enter-active, .slide-leave-active { transition: transform 0.3s ease; }
.slide-enter-from, .slide-leave-to       { transform: translateX(100%); }
</style>